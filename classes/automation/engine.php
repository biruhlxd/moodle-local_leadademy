<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_leadademy\automation;

use local_leadademy\activity;
use local_leadademy\automations;
use local_leadademy\campaign\mailer;
use local_leadademy\campaign\renderer;
use local_leadademy\campaigns;
use local_leadademy\contacts;
use local_leadademy\deals;
use local_leadademy\fields;
use local_leadademy\lists;
use local_leadademy\pipelines;
use local_leadademy\segments;
use local_leadademy\tags;
use local_leadademy\tasks;
use stdClass;

/**
 * Runs automations: lets contacts in when a trigger fires, and moves each contact through the steps.
 *
 * Triggers only add a run row; the scheduled task does the steps, so nothing slow happens inside a Moodle event.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class engine {
    /** @var string Going through the steps. */
    public const RUN_ACTIVE = 'active';
    /** @var string Went through every step. */
    public const RUN_DONE = 'done';
    /** @var string Reached the goal. */
    public const RUN_GOAL = 'goal';
    /** @var string Did not meet a condition step. */
    public const RUN_EXITED = 'exited';
    /** @var string Taken out by staff, or the contact was archived or deleted. */
    public const RUN_STOPPED = 'stopped';

    /** @var int Runs fetched at a time. */
    private const BATCH = 200;
    /** @var int Steps one run may take in one pass, so a loop of automations cannot hold up the task. */
    private const MAX_STEPS = 50;
    /** @var int How often a "wait until" checks its condition. */
    private const CHECK_EVERY = 900;
    /** @var int Days a date trigger still lets contacts in after the day has passed (for cron gaps). */
    private const DATE_WINDOW = 2;
    /** @var string[] Steps that act on the contact's Moodle account. */
    private const NEEDS_ACCOUNT = ['message', 'enrol', 'unenrol', 'cohort', 'group', 'setprofile'];
    /** @var int What run_step() returns when the contact leaves at a condition. */
    private const EXIT = -1;

    /** @var array|null Active automations by trigger type, for this request. */
    private static ?array $bytrigger = null;

    /**
     * Forget the active automations read in this request.
     */
    public static function reset_cache(): void {
        self::$bytrigger = null;
    }

    /**
     * Something happened to a contact: let them into the active automations with this trigger.
     *
     * @param int $contactid
     * @param string $type A timeline entry type, or a trigger another plugin added.
     * @param array $data The entry's data; ids such as courseid, tagid or listid are matched against the trigger.
     * @return int How many automations they entered.
     */
    public static function trigger(int $contactid, string $type, array $data = []): int {
        global $DB;
        $type = automations::TRIGGER_ALIASES[$type] ?? $type;
        if (self::$bytrigger === null) {
            self::$bytrigger = [];
            if (!$DB->get_manager()->table_exists('local_leadademy_automation')) {
                // During the upgrade that adds automations.
                return 0;
            }
            foreach ($DB->get_records('local_leadademy_automation', ['status' => automations::ACTIVE]) as $automation) {
                self::$bytrigger[$automation->triggertype][] = $automation;
            }
        }
        $entered = 0;
        foreach (self::$bytrigger[$type] ?? [] as $automation) {
            $kind = automations::EVENT_TRIGGERS[$type] ?? '';
            if ($kind && $automation->triggerid && (int) ($data[$kind . 'id'] ?? 0) !== (int) $automation->triggerid) {
                continue;
            }
            $entered += (int) self::enter($automation, $contactid);
        }
        return $entered;
    }

    /**
     * Why a contact cannot enter an automation now.
     *
     * @param stdClass $automation
     * @param stdClass|null $contact
     * @return string A string id, or '' when they can.
     */
    public static function cannot_enter(stdClass $automation, ?stdClass $contact): string {
        global $DB;
        if ($automation->status !== automations::ACTIVE) {
            return 'entry_notactive';
        }
        if (!$contact || $contact->status === 'archived') {
            return 'entry_archived';
        }
        if (!automations::first_step((int) $automation->id)) {
            return 'entry_nosteps';
        }
        $last = $DB->get_records(
            'local_leadademy_automation_run',
            ['automationid' => $automation->id, 'contactid' => $contact->id],
            'id DESC',
            '*',
            0,
            1
        );
        if ($last = reset($last)) {
            if ($last->status === self::RUN_ACTIVE) {
                return 'entry_inside';
            }
            if (!$automation->reentry) {
                return 'entry_once';
            }
            if ($last->timecreated > time() - $automation->mingap) {
                return 'entry_gap';
            }
        }
        return '';
    }

    /**
     * Let a contact into an automation, if the entry rules allow it.
     *
     * @param stdClass $automation
     * @param int $contactid
     * @return bool Whether they entered.
     */
    public static function enter(stdClass $automation, int $contactid): bool {
        global $DB;
        $contact = contacts::get($contactid, IGNORE_MISSING);
        if (self::cannot_enter($automation, $contact) !== '') {
            return false;
        }
        $now = time();
        $DB->insert_record('local_leadademy_automation_run', (object) [
            'automationid' => $automation->id,
            'contactid' => $contactid,
            'stepid' => automations::first_step((int) $automation->id)->id,
            'status' => self::RUN_ACTIVE,
            'nextrun' => $now,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        activity::add($contactid, 'automationentered', ['automation' => format_string($automation->name),
            'automationid' => (int) $automation->id], 0);
        return true;
    }

    /**
     * Take a contact out of an automation.
     *
     * @param int $runid
     */
    public static function stop(int $runid): void {
        global $DB;
        $run = $DB->get_record('local_leadademy_automation_run', ['id' => $runid, 'status' => self::RUN_ACTIVE]);
        if ($run) {
            self::finish($run, self::RUN_STOPPED);
        }
    }

    /**
     * The WHERE fragment (contacts as c) of who a time trigger lets in now.
     *
     * @param stdClass $automation
     * @return array [sql, params]
     */
    public static function time_trigger_sql(stdClass $automation): array {
        global $DB;
        $now = time();
        $days = (int) $automation->triggervalue;
        $params = ['ttaid' => $automation->id, 'ttactive' => self::RUN_ACTIVE, 'ttonce' => (int) !$automation->reentry,
            'ttgap' => $now - $automation->mingap, 'ttarchived' => 'archived'];
        $where = "c.status <> :ttarchived
                  AND NOT EXISTS (SELECT 1 FROM {local_leadademy_automation_run} r
                                   WHERE r.automationid = :ttaid AND r.contactid = c.id
                                     AND (r.status = :ttactive OR :ttonce = 1 OR r.timecreated > :ttgap))";
        if ($automation->triggertype === 'inactive') {
            $where .= " AND c.userid <> 0 AND EXISTS (SELECT 1 FROM {user} u
                                                       WHERE u.id = c.userid AND u.deleted = 0 AND u.suspended = 0
                                                         AND u.lastaccess > 0 AND u.lastaccess < :ttsince)";
            $params['ttsince'] = $now - max(1, $days) * DAYSECS;
        } else if ($automation->triggertype === 'date') {
            // The day (date + offset) has come, within a short window so old dates do not all fire at once.
            // The CASE keeps the cast to rows of the date field: other fields hold text, and databases may test the
            // conditions in any order.
            $value = fn(string $param) => "CASE WHEN fv.fieldid = :$param THEN " . $DB->sql_cast_char2int('fv.value')
                . ' ELSE 0 END';
            $where .= " AND EXISTS (SELECT 1 FROM {local_leadademy_fieldvalue} fv
                                     WHERE fv.objectid = c.id AND fv.fieldid = :ttfield
                                       AND {$value('ttfield2')} + :ttoffset <= :ttnow
                                       AND {$value('ttfield3')} + :ttoffset2 > :ttfrom)";
            $fieldid = (int) $automation->triggerid;
            $params += ['ttfield' => $fieldid, 'ttfield2' => $fieldid, 'ttfield3' => $fieldid, 'ttoffset' => $days * DAYSECS,
                'ttoffset2' => $days * DAYSECS, 'ttnow' => $now, 'ttfrom' => $now - self::DATE_WINDOW * DAYSECS];
        } else {
            $where .= ' AND 1 = 0';
        }
        return [$where, $params];
    }

    /**
     * Let contacts into active automations with time triggers.
     *
     * @param int $limit Contacts per automation in one pass.
     * @return int How many entered.
     */
    public static function scan_time_triggers(int $limit = 1000): int {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(automations::TIME_TRIGGERS);
        $entered = 0;
        $active = $DB->get_records_select(
            'local_leadademy_automation',
            "status = ? AND triggertype $insql",
            array_merge([automations::ACTIVE], $params)
        );
        foreach ($active as $automation) {
            [$where, $params] = self::time_trigger_sql($automation);
            $sql = "SELECT c.id FROM {local_leadademy_contact} c WHERE $where ORDER BY c.id";
            $ids = $DB->get_records_sql($sql, $params, 0, $limit);
            foreach (array_keys($ids) as $id) {
                $entered += (int) self::enter($automation, (int) $id);
            }
        }
        return $entered;
    }

    /**
     * Run the steps that are due.
     *
     * @param int $until Stop starting new runs at this time.
     * @return int How many runs were processed.
     */
    public static function run_due(int $until): int {
        global $DB;
        $done = 0;
        $seen = [];
        do {
            $runs = $DB->get_records_sql(
                "SELECT r.*
                   FROM {local_leadademy_automation_run} r
                   JOIN {local_leadademy_automation} a ON a.id = r.automationid AND a.status = :active
                  WHERE r.status = :runactive AND r.nextrun <= :now
               ORDER BY r.nextrun, r.id",
                ['active' => automations::ACTIVE, 'runactive' => self::RUN_ACTIVE, 'now' => time()],
                0,
                self::BATCH
            );
            $new = array_diff_key($runs, $seen);
            foreach ($new as $run) {
                $seen[$run->id] = true;
                self::process($run);
                $done++;
                if (time() >= $until) {
                    break 2;
                }
            }
        } while ($new);
        mailer::close();
        return $done;
    }

    /**
     * Move one contact on as far as they can go now.
     *
     * @param stdClass $run
     */
    public static function process(stdClass $run): void {
        global $DB;
        $automation = automations::get((int) $run->automationid, IGNORE_MISSING);
        $contact = contacts::get((int) $run->contactid, IGNORE_MISSING);
        if (!$automation || !$contact || $contact->status === 'archived') {
            self::finish($run, self::RUN_STOPPED);
            return;
        }
        $goal = automations::goal($automation);
        for ($i = 0; $i < self::MAX_STEPS; $i++) {
            if ($goal && self::matches($goal, $contact)) {
                self::finish($run, self::RUN_GOAL);
                return;
            }
            $step = automations::step((int) $run->stepid, IGNORE_MISSING);
            if (!$step) {
                self::finish($run, self::RUN_DONE);
                return;
            }
            $result = self::run_step($step, $run, $contact, $automation);
            if ($result === self::EXIT) {
                self::finish($run, self::RUN_EXITED);
                return;
            }
            if ($result > 0) {
                $DB->update_record('local_leadademy_automation_run', (object) ['id' => $run->id, 'nextrun' => $result,
                    'waitstart' => $run->waitstart, 'lasterror' => $run->lasterror, 'timemodified' => time()]);
                return;
            }
            $next = automations::first_in_branch($step, $run->branchtaken) ?? automations::next_step($step);
            if (!$next) {
                self::finish($run, self::RUN_DONE);
                return;
            }
            $run->stepid = $next->id;
            $run->waitstart = 0;
            $DB->update_record('local_leadademy_automation_run', (object) ['id' => $run->id, 'stepid' => $run->stepid,
                'waitstart' => 0, 'lasterror' => $run->lasterror, 'timemodified' => time()]);
            // Actions may have changed the contact.
            $contact = contacts::get((int) $run->contactid);
        }
        $DB->set_field('local_leadademy_automation_run', 'nextrun', time() + MINSECS, ['id' => $run->id]);
    }

    /**
     * Do one step.
     *
     * @param stdClass $step
     * @param stdClass $run Its waitstart and lasterror may change; branchtaken is set to the branch to go into.
     * @param stdClass $contact
     * @param stdClass $automation
     * @return int 0 to go on to the next step, a time to wait until on this step, or EXIT.
     */
    private static function run_step(stdClass $step, stdClass $run, stdClass $contact, stdClass $automation): int {
        $config = automations::config($step);
        $now = time();
        $run->branchtaken = '';
        if ($step->type === 'wait') {
            if (!$run->waitstart) {
                $run->waitstart = $now;
            }
            if (($config['until'] ?? '') === 'date') {
                // Contacts who arrive after the date go straight on.
                $date = (int) ($config['date'] ?? 0);
                return $now >= $date ? 0 : $date;
            }
            if (!empty($config['until'])) {
                $deadline = $run->waitstart + max(0, (int) ($config['timeout'] ?? 0)) * DAYSECS;
                if (self::matches($config, $contact) || $now >= $deadline) {
                    return 0;
                }
                return min($deadline, $now + self::CHECK_EVERY);
            }
            $due = $run->waitstart + max(0, (int) ($config['amount'] ?? 0)) * (int) ($config['unit'] ?? DAYSECS);
            return $now >= $due ? 0 : $due;
        }
        if ($step->type === 'condition') {
            return self::matches($config, $contact) ? 0 : self::EXIT;
        }
        try {
            if ($step->type === 'email') {
                return self::send_email($config, $contact, $automation);
            }
            self::execute($step->type, $config, $contact, $automation);
            if (automations::branches($step)) {
                $run->branchtaken = automations::extra_action($step->type)->choose_branch($contact, $config);
            }
        } catch (\Throwable $e) {
            $error = $e instanceof \moodle_exception ? $e->getMessage() : get_class($e) . ': ' . $e->getMessage();
            $run->lasterror = \core_text::substr($error, 0, 255);
            activity::add($contact->id, 'automationerror', ['automation' => format_string($automation->name),
                'error' => $run->lasterror], 0);
        }
        return 0;
    }

    /**
     * Whether a contact meets a condition now.
     *
     * @param array $config cond ("type:id"), not, value.
     * @param stdClass $contact
     * @return bool
     */
    public static function matches(array $config, stdClass $contact): bool {
        global $DB;
        [$type, $id] = array_pad(explode(':', (string) ($config['cond'] ?? ''), 2), 2, '');
        if ($type === '') {
            return true;
        }
        if ($type === 'segment') {
            $segment = segments::get((int) $id, IGNORE_MISSING);
            [$sql, $params] = $segment ? segments::sql($segment) : ['1 = 0', []];
        } else {
            [$sql, $params] = segments::condition_sql(['type' => $type, 'id' => $id, 'value' => $config['value'] ?? ''], 'amc');
        }
        if (!empty($config['not'])) {
            $sql = "NOT ($sql)";
        }
        return $DB->record_exists_sql(
            "SELECT 1 FROM {local_leadademy_contact} c WHERE c.id = :amcontact AND $sql",
            $params + ['amcontact' => $contact->id]
        );
    }

    /**
     * Send the email of an email step, unless the contact does not want emails or has had enough today.
     *
     * @param array $config campaignid.
     * @param stdClass $contact
     * @param stdClass $automation
     * @return int 0 when done, or a time to try again (the daily limit was reached).
     */
    private static function send_email(array $config, stdClass $contact, stdClass $automation): int {
        global $DB;
        $campaign = campaigns::get((int) ($config['campaignid'] ?? 0), IGNORE_MISSING);
        if (!$campaign) {
            throw new \moodle_exception('emailmissing', 'local_leadademy');
        }
        if ($missing = mailer::missing_setting()) {
            throw new \moodle_exception($missing, 'local_leadademy');
        }
        if (!campaigns::may_email((int) $contact->id)) {
            activity::add($contact->id, 'automationskipped', ['automation' => format_string($automation->name),
                'campaign' => format_string($campaign->name)], 0);
            return 0;
        }
        $cap = (int) get_config('local_leadademy', 'emailcap');
        if ($cap) {
            $times = $DB->get_fieldset_sql(
                "SELECT timesent FROM {local_leadademy_campaign_send}
                  WHERE contactid = ? AND status = ? AND timesent > ?
               ORDER BY timesent DESC",
                [$contact->id, 'sent', time() - DAYSECS],
                0,
                $cap
            );
            if (count($times) >= $cap) {
                return (int) end($times) + DAYSECS;
            }
        }
        $sendid = $DB->insert_record('local_leadademy_campaign_send', (object) ['campaignid' => $campaign->id,
            'contactid' => $contact->id, 'status' => 'queued', 'variant' => '', 'error' => '', 'timesent' => time(),
            'timeopened' => 0, 'opens' => 0, 'timeclicked' => 0, 'clicks' => 0]);
        $contact = clone $contact;
        $contact->companyname = $contact->companyid
            ? (string) $DB->get_field('local_leadademy_company', 'name', ['id' => $contact->companyid]) : '';
        [$subject, $html, $text, $unsubscribe] = renderer::render($campaign, $contact, $sendid);
        $error = mailer::send($contact->email, contacts::name($contact), $subject, $html, $text, $unsubscribe);
        $DB->update_record('local_leadademy_campaign_send', (object) ['id' => $sendid,
            'status' => $error === '' ? 'sent' : 'failed', 'error' => $error, 'timesent' => time()]);
        if ($error !== '') {
            throw new \moodle_exception('emailfailed', 'local_leadademy', '', $error);
        }
        activity::add($contact->id, 'campaignsent', ['campaign' => format_string($campaign->name)], 0);
        return 0;
    }

    /**
     * Do an action step.
     *
     * @param string $type
     * @param array $config
     * @param stdClass $contact
     * @param stdClass $automation
     */
    private static function execute(string $type, array $config, stdClass $contact, stdClass $automation): void {
        global $CFG, $DB;
        $id = (int) ($config['id'] ?? 0);
        switch ($type) {
            case 'notifyowner':
                if (!$contact->ownerid) {
                    throw new \moodle_exception('error_noowner', 'local_leadademy');
                }
                $url = new \moodle_url('/local/leadademy/contact.php', ['id' => $contact->id]);
                self::message(
                    (int) $contact->ownerid,
                    get_string('notifysubject', 'local_leadademy', (object) [
                    'automation' => format_string($automation->name), 'contact' => contacts::name($contact)]),
                    (string) ($config['text'] ?? ''),
                    $url
                );
                return;
            case 'message':
                self::message(self::userid($contact), (string) ($config['subject'] ?? ''), (string) ($config['text'] ?? ''));
                return;
            case 'addtag':
                tags::add((int) $contact->id, $id);
                return;
            case 'removetag':
                tags::remove((int) $contact->id, $id);
                return;
            case 'subscribe':
                // Someone who left the list is not put back.
                lists::subscribe((int) $contact->id, $id);
                return;
            case 'unsubscribe':
                lists::unsubscribe((int) $contact->id, $id);
                return;
            case 'setfield':
                foreach (fields::definitions(fields::CONTACT) as $field) {
                    if ((int) $field->id === $id) {
                        $value = fields::clean_value($field, (string) ($config['value'] ?? ''));
                        if ($value === null) {
                            throw new \moodle_exception('error_fieldvalue', 'local_leadademy');
                        }
                        fields::save_values(fields::CONTACT, (int) $contact->id, [$field->shortname => $value]);
                    }
                }
                return;
            case 'setstatus':
                contacts::update((int) $contact->id, ['status' => contacts::clean_status((string) ($config['value'] ?? ''))]);
                return;
            case 'setowner':
                contacts::update((int) $contact->id, ['ownerid' => $id]);
                return;
            case 'createtask':
                tasks::save((object) ['title' => (string) ($config['title'] ?? ''), 'type' => $config['tasktype'] ?? 'todo',
                    'contactid' => $contact->id, 'assigneeid' => $id ?: (int) $contact->ownerid,
                    'duedate' => time() + max(0, (int) ($config['days'] ?? 0)) * DAYSECS]);
                return;
            case 'createdeal':
                $name = strtr((string) ($config['name'] ?? ''), ['{firstname}' => $contact->firstname,
                    '{lastname}' => $contact->lastname, '{email}' => $contact->email]);
                deals::save((object) ['name' => trim($name) !== '' ? trim($name) : contacts::name($contact), 'stageid' => $id,
                    'contactid' => $contact->id, 'ownerid' => $contact->ownerid, 'value' => (float) ($config['value'] ?? 0)]);
                return;
            case 'movedeal':
                // The contact's newest open deal in the stage's pipeline.
                $stage = pipelines::stage($id);
                $dealids = $DB->get_fieldset_select(
                    'local_leadademy_deal',
                    'id',
                    'contactid = ? AND pipelineid = ? AND status = ? ORDER BY id DESC',
                    [$contact->id, $stage->pipelineid, deals::OPEN]
                );
                if (!$dealids) {
                    throw new \moodle_exception('error_nodeal', 'local_leadademy');
                }
                deals::move((int) reset($dealids), $id);
                return;
            case 'createaccount':
                self::create_account($contact);
                return;
            case 'setprofile':
                $field = (string) ($config['field'] ?? '');
                self::set_profile_field(self::userid($contact), $field, (string) ($config['value'] ?? ''));
                return;
            case 'enrol':
                $instance = $DB->get_record(
                    'enrol',
                    ['courseid' => $id, 'enrol' => 'manual', 'status' => ENROL_INSTANCE_ENABLED],
                    '*',
                    IGNORE_MULTIPLE
                );
                if (!$instance || !($plugin = enrol_get_plugin('manual'))) {
                    throw new \moodle_exception('error_nomanualenrol', 'local_leadademy');
                }
                $plugin->enrol_user(
                    $instance,
                    self::userid($contact),
                    (int) ($config['roleid'] ?? 0) ?: (int) $instance->roleid,
                    (int) ($config['timestart'] ?? 0)
                );
                return;
            case 'unenrol':
                $userid = self::userid($contact);
                $plugin = enrol_get_plugin('manual');
                foreach ($DB->get_records('enrol', ['courseid' => $id, 'enrol' => 'manual']) as $instance) {
                    $plugin->unenrol_user($instance, $userid);
                }
                return;
            case 'cohort':
                require_once($CFG->dirroot . '/cohort/lib.php');
                if (!$DB->record_exists('cohort', ['id' => $id])) {
                    throw new \moodle_exception('error_missing', 'local_leadademy');
                }
                cohort_add_member($id, self::userid($contact));
                return;
            case 'group':
                require_once($CFG->dirroot . '/group/lib.php');
                if (!groups_add_member($id, self::userid($contact))) {
                    throw new \moodle_exception('error_group', 'local_leadademy');
                }
                return;
            case 'startautomation':
                $target = automations::get($id, IGNORE_MISSING);
                if ($target && (int) $target->id !== (int) $automation->id) {
                    self::enter($target, (int) $contact->id);
                }
                return;
        }
        $action = automations::extra_action($type);
        if (!$action) {
            throw new \moodle_exception('error_unknownstep', 'local_leadademy', '', s($type));
        }
        $action->execute($contact, $config);
    }

    /**
     * The Moodle account of a contact.
     *
     * @param stdClass $contact
     * @return int
     * @throws \moodle_exception When they have none.
     */
    private static function userid(stdClass $contact): int {
        global $DB;
        if (!$contact->userid || !$DB->record_exists('user', ['id' => $contact->userid, 'deleted' => 0])) {
            throw new \moodle_exception('error_noaccount', 'local_leadademy');
        }
        return (int) $contact->userid;
    }

    /**
     * Send a Moodle message from the site.
     *
     * @param int $userid
     * @param string $subject
     * @param string $text
     * @param \moodle_url|null $url
     */
    private static function message(int $userid, string $subject, string $text, ?\moodle_url $url = null): void {
        $message = new \core\message\message();
        $message->component = 'local_leadademy';
        $message->name = 'automation';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $userid;
        $message->subject = $subject;
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = text_to_html(s($text));
        $message->smallmessage = $subject;
        $message->notification = 1;
        if ($url) {
            $message->contexturl = $url->out(false);
            $message->contexturlname = get_string('viewcontact', 'local_leadademy');
        }
        if (!message_send($message)) {
            throw new \moodle_exception('error_message', 'local_leadademy');
        }
    }

    /**
     * Set a standard or custom profile field of a user.
     *
     * @param int $userid
     * @param string $field A user table column from automations::profile_fields(), or profile_field_<shortname>.
     * @param string $value
     */
    private static function set_profile_field(int $userid, string $field, string $value): void {
        global $CFG;
        if (!isset(automations::profile_fields()[$field])) {
            throw new \moodle_exception('error_missing', 'local_leadademy');
        }
        $user = (object) ['id' => $userid, $field => $value];
        if (strpos($field, 'profile_field_') === 0) {
            require_once($CFG->dirroot . '/user/profile/lib.php');
            profile_save_data($user);
            \core\event\user_updated::create_from_userid($userid)->trigger();
        } else if (method_exists(\core\user::class, 'update_user')) {
            // Moodle 5.3 and later.
            \core\user::update_user($user, false);
        } else {
            require_once($CFG->dirroot . '/user/lib.php');
            user_update_user($user, false);
        }
    }

    /**
     * Give a contact a Moodle account: link one with their email, or create one and email them a password.
     *
     * @param stdClass $contact
     */
    private static function create_account(stdClass $contact): void {
        global $CFG, $DB;
        if ($contact->userid) {
            return;
        }
        if (!validate_email($contact->email)) {
            throw new \moodle_exception('error_noemail', 'local_leadademy');
        }
        $users = $DB->get_records_select(
            'user',
            'LOWER(email) = ? AND deleted = 0 AND mnethostid = ?',
            [\core_text::strtolower($contact->email), $CFG->mnet_localhost_id],
            'id',
            'id',
            0,
            2
        );
        if (count($users) > 1) {
            throw new \moodle_exception('error_manyaccounts', 'local_leadademy');
        }
        if ($users) {
            $userid = (int) reset($users)->id;
        } else {
            $username = clean_param(\core_text::strtolower($contact->email), PARAM_USERNAME);
            if ($DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id])) {
                throw new \moodle_exception('error_username', 'local_leadademy');
            }
            $local = strstr($contact->email, '@', true);
            if (method_exists(\core\user::class, 'create_user')) {
                // Moodle 5.3 and later.
                $create = [\core\user::class, 'create_user'];
            } else {
                require_once($CFG->dirroot . '/user/lib.php');
                $create = 'user_create_user';
            }
            $userid = $create((object) [
                'username' => $username,
                'email' => $contact->email,
                'firstname' => $contact->firstname !== '' ? $contact->firstname : $local,
                'lastname' => $contact->lastname !== '' ? $contact->lastname : '-',
                'auth' => 'manual',
                'confirmed' => 1,
                'mnethostid' => $CFG->mnet_localhost_id,
            ], false, true);
            setnew_password_and_mail($DB->get_record('user', ['id' => $userid]));
        }
        // Creating the account may already have linked the contact (user_created observer).
        if (!$DB->get_field('local_leadademy_contact', 'userid', ['id' => $contact->id])) {
            contacts::update((int) $contact->id, ['userid' => $userid], false);
            activity::add($contact->id, 'userlinked', ['username' => $DB->get_field('user', 'username', ['id' => $userid])], 0);
        }
    }

    /**
     * End a run.
     *
     * @param stdClass $run
     * @param string $status
     */
    private static function finish(stdClass $run, string $status): void {
        global $DB;
        $DB->update_record('local_leadademy_automation_run', (object) ['id' => $run->id, 'status' => $status,
            'stepid' => 0, 'waitstart' => 0, 'lasterror' => $run->lasterror ?? '', 'timemodified' => time()]);
        if ($DB->record_exists('local_leadademy_contact', ['id' => $run->contactid])) {
            $name = (string) $DB->get_field('local_leadademy_automation', 'name', ['id' => $run->automationid]);
            activity::add((int) $run->contactid, 'automation' . $status, ['automation' => format_string($name)], 0);
        }
    }

    /**
     * What would happen to a contact in an automation, step by step, without doing anything.
     *
     * @param stdClass $automation
     * @param stdClass $contact
     * @return array [why they cannot enter ('' when they can), [[step description, outcome], ...]]
     */
    public static function dry_run(stdClass $automation, stdClass $contact): array {
        $str = fn($id, $a = null) => get_string($id, 'local_leadademy', $a);
        $cannot = self::cannot_enter($automation, $contact);
        if ($cannot === 'entry_notactive') {
            // A draft can still be tried out.
            $cannot = '';
        }
        $lines = [];
        $goal = automations::goal($automation);
        for ($step = automations::first_step((int) $automation->id); $step; $step = $next) {
            $config = automations::config($step);
            $outcome = $str('dry_do');
            $branch = '';
            if ($step->type === 'wait') {
                if (($config['until'] ?? '') === 'date') {
                    $outcome = time() >= (int) ($config['date'] ?? 0) ? $str('dry_datepassed') : $str('dry_wait');
                } else {
                    $outcome = !empty($config['until']) && self::matches($config, $contact) ? $str('dry_metnow') : $str('dry_wait');
                }
            } else if ($step->type === 'condition') {
                if (!self::matches($config, $contact)) {
                    $lines[] = [automations::step_label($step), $str('dry_exit')];
                    break;
                }
                $outcome = $str('dry_met');
            } else if ($step->type === 'email' && !campaigns::may_email((int) $contact->id)) {
                $outcome = $str('dry_noemail');
            } else if (in_array($step->type, self::NEEDS_ACCOUNT, true) && !$contact->userid) {
                $outcome = $str('error_noaccount');
            } else if ($step->type === 'notifyowner' && !$contact->ownerid) {
                $outcome = $str('error_noowner');
            } else if ($branches = automations::branches($step)) {
                try {
                    $branch = automations::extra_action($step->type)->choose_branch($contact, $config);
                    $outcome = $str('dry_branch', $branches[$branch] ?? '-');
                } catch (\Throwable $e) {
                    $outcome = s($e->getMessage());
                }
            }
            $lines[] = [automations::step_label($step), $outcome];
            $next = automations::first_in_branch($step, $branch) ?? automations::next_step($step);
        }
        if ($goal && self::matches($goal, $contact)) {
            $lines = [[$str('goal'), $str('dry_goalnow')]];
        }
        return [$cannot, $lines];
    }
}
