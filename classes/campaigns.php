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

namespace local_leadademy;

use local_leadademy\campaign\mailer;
use local_leadademy\campaign\renderer;
use stdClass;

/**
 * Campaigns: who gets them, the send queue, sending in batches, tracking and results.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class campaigns {
    /** @var string Being written. */
    public const DRAFT = 'draft';
    /** @var string Waits for its send time. */
    public const SCHEDULED = 'scheduled';
    /** @var string Going out. */
    public const SENDING = 'sending';
    /** @var string Done. */
    public const SENT = 'sent';
    /** @var string Stopped before it finished. */
    public const CANCELLED = 'cancelled';
    /** @var string The email of an automation step; sent one at a time, not listed with campaigns. */
    public const AUTOMATION = 'automation';
    /** @var int Emails per batch task. */
    public const BATCH = 200;
    /** @var string A send an extension keeps back, to send later. */
    public const HELD = 'held';

    /** @var campaign\extension[]|null Extensions other plugins added, for this request. */
    private static ?array $extensions = null;

    /**
     * Extensions other plugins added to campaigns.
     *
     * @return campaign\extension[] By name.
     */
    public static function extensions(): array {
        if (self::$extensions === null || PHPUNIT_TEST) {
            $hook = new hook\campaign_extensions();
            \core\di::get(\core\hook\manager::class)->dispatch($hook);
            self::$extensions = $hook->get_extensions();
        }
        return self::$extensions;
    }

    /**
     * Options of the extensions from submitted form data: fields "{name}_{setting}" become [name][setting].
     *
     * @param stdClass $data
     * @param string $current The options stored so far (JSON).
     * @return string|null JSON, or null when there are none.
     */
    private static function options_from(stdClass $data, string $current): ?string {
        $options = (array) json_decode($current, true);
        foreach (self::extensions() as $name => $extension) {
            if (isset($data->options[$name])) {
                $options[$name] = (array) $data->options[$name];
                continue;
            }
            foreach ((array) $data as $field => $value) {
                if (str_starts_with($field, $name . '_')) {
                    $options[$name][substr($field, strlen($name) + 1)] = $value;
                }
            }
        }
        return $options ? json_encode($options) : null;
    }

    /**
     * A campaign by id.
     *
     * @param int $id
     * @param int $strictness
     * @return stdClass|null
     */
    public static function get(int $id, int $strictness = MUST_EXIST): ?stdClass {
        global $DB;
        return $DB->get_record('local_leadademy_campaign', ['id' => $id], '*', $strictness) ?: null;
    }

    /**
     * All campaigns, newest first.
     *
     * @return stdClass[]
     */
    public static function all(): array {
        global $DB;
        return $DB->get_records_select(
            'local_leadademy_campaign',
            'status <> ?',
            [self::AUTOMATION],
            'timecreated DESC, id DESC'
        );
    }

    /**
     * The lists a campaign goes to.
     *
     * @param stdClass $campaign
     * @return int[]
     */
    public static function listids(stdClass $campaign): array {
        return array_map('intval', (array) json_decode((string) $campaign->listids, true));
    }

    /**
     * Create or change a draft or scheduled campaign.
     *
     * @param stdClass $data id, name, subject, body, listids, segmentid.
     * @return int
     */
    public static function save(stdClass $data): int {
        global $DB, $USER;
        $record = (object) [
            'name' => trim($data->name),
            'subject' => trim($data->subject),
            'body' => $data->body,
            'listids' => json_encode(array_values(array_map('intval', $data->listids ?? []))),
            'segmentid' => (int) ($data->segmentid ?? 0),
            'timemodified' => time(),
            'usermodified' => $USER->id,
        ];
        if (!empty($data->id)) {
            $current = self::get((int) $data->id);
            if (!in_array($current->status, [self::DRAFT, self::SCHEDULED], true)) {
                throw new \moodle_exception('campaignlocked', 'local_leadademy');
            }
            $record->id = $data->id;
            $record->options = self::options_from($data, (string) $current->options);
            $DB->update_record('local_leadademy_campaign', $record);
            return (int) $data->id;
        }
        $record->options = self::options_from($data, '');
        $record->status = self::DRAFT;
        $record->timecreated = $record->timemodified;
        return $DB->insert_record('local_leadademy_campaign', $record);
    }

    /**
     * Copy a campaign as a new draft.
     *
     * @param int $id
     * @return int The new campaign id.
     */
    public static function duplicate(int $id): int {
        $campaign = self::get($id);
        return self::save((object) [
            'name' => get_string('copyof', 'local_leadademy', $campaign->name),
            'subject' => $campaign->subject,
            'body' => $campaign->body,
            'listids' => self::listids($campaign),
            'segmentid' => $campaign->segmentid,
            'options' => (array) json_decode((string) $campaign->options, true),
        ]);
    }

    /**
     * Delete a campaign and its sends.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records_select(
            'local_leadademy_click',
            'sendid IN (SELECT id FROM {local_leadademy_campaign_send} WHERE campaignid = ?)',
            [$id]
        );
        $DB->delete_records('local_leadademy_campaign_send', ['campaignid' => $id]);
        $DB->delete_records('local_leadademy_campaign', ['id' => $id]);
    }

    /**
     * The WHERE fragment for contacts (alias c) a campaign may go to.
     *
     * Contacts must be on one of its lists (if it has lists) and in its segment (if it has one), not archived, and,
     * with "require consent" on, have agreed to emails. Anyone whose latest consent is withdrawn never gets one.
     *
     * @param stdClass $campaign
     * @return array [sql, params]
     */
    public static function audience_sql(stdClass $campaign): array {
        global $DB;
        [$where, $params] = self::allowed_sql();
        $listids = self::listids($campaign);
        if ($listids) {
            [$insql, $inparams] = $DB->get_in_or_equal($listids, SQL_PARAMS_NAMED, 'aul');
            $where[] = "EXISTS (SELECT 1 FROM {local_leadademy_list_member} lm
                                 WHERE lm.contactid = c.id AND lm.status = :ausub AND lm.listid $insql)";
            $params += $inparams + ['ausub' => lists::SUBSCRIBED];
        }
        if ($campaign->segmentid && ($segment = segments::get((int) $campaign->segmentid, IGNORE_MISSING))) {
            [$sql, $segmentparams] = segments::sql($segment);
            $where[] = $sql;
            $params += $segmentparams;
        } else if (!$listids) {
            // No audience chosen: nobody.
            $where[] = '1 = 0';
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Conditions (contacts as c) for anyone who may get marketing email: not archived, with an address, and, with
     * "require consent" on, agreed to emails. Anyone whose latest consent is withdrawn never gets one.
     *
     * @return array [where parts, params]
     */
    private static function allowed_sql(): array {
        $where = ["c.status <> :archived", "c.email <> ''"];
        $params = ['archived' => 'archived'];
        if (get_config('local_leadademy', 'requireconsent')) {
            [$sql, $consentparams] = consent::granted_sql('auc');
            $where[] = $sql;
            $params += $consentparams;
        } else {
            $where[] = "NOT EXISTS (SELECT 1 FROM {local_leadademy_consent} cw
                                     WHERE cw.contactid = c.id AND cw.channel = :auwch AND cw.status = :auw
                                       AND NOT EXISTS (SELECT 1 FROM {local_leadademy_consent} cw2
                                                        WHERE cw2.contactid = c.id AND cw2.channel = :auwch2
                                                          AND cw2.id > cw.id))";
            $params += ['auwch' => consent::EMAIL, 'auwch2' => consent::EMAIL, 'auw' => consent::WITHDRAWN];
        }
        return [$where, $params];
    }

    /**
     * Whether a contact may get marketing email now.
     *
     * @param int $contactid
     * @return bool
     */
    public static function may_email(int $contactid): bool {
        global $DB;
        [$where, $params] = self::allowed_sql();
        return $DB->record_exists_sql(
            'SELECT 1 FROM {local_leadademy_contact} c WHERE c.id = :mecontact AND ' . implode(' AND ', $where),
            $params + ['mecontact' => $contactid]
        );
    }

    /**
     * Create or change the email of an automation step.
     *
     * @param stdClass $data id (0 for new), name, subject, body.
     * @return int
     */
    public static function save_automation_email(stdClass $data): int {
        global $DB, $USER;
        $record = (object) ['name' => trim($data->name), 'subject' => trim($data->subject), 'body' => $data->body,
            'timemodified' => time(), 'usermodified' => $USER->id];
        if (!empty($data->id)) {
            $record->id = $data->id;
            $DB->update_record('local_leadademy_campaign', $record);
            return (int) $data->id;
        }
        $record->status = self::AUTOMATION;
        $record->listids = '[]';
        $record->timecreated = $record->timemodified;
        return $DB->insert_record('local_leadademy_campaign', $record);
    }

    /**
     * How many contacts a campaign would go to now.
     *
     * @param stdClass $campaign
     * @return int
     */
    public static function audience_count(stdClass $campaign): int {
        global $DB;
        [$sql, $params] = self::audience_sql($campaign);
        return $DB->count_records_sql("SELECT COUNT(1) FROM {local_leadademy_contact} c WHERE $sql", $params);
    }

    /**
     * Send a campaign at a time; now when $time is in the past.
     *
     * @param int $id
     * @param int $time
     */
    public static function schedule(int $id, int $time): void {
        global $DB;
        $campaign = self::get($id);
        if (!in_array($campaign->status, [self::DRAFT, self::SCHEDULED], true)) {
            throw new \moodle_exception('campaignlocked', 'local_leadademy');
        }
        if ($missing = mailer::missing_setting()) {
            throw new \moodle_exception($missing, 'local_leadademy');
        }
        $DB->update_record('local_leadademy_campaign', (object) ['id' => $id, 'status' => self::SCHEDULED,
            'timescheduled' => $time, 'timemodified' => time()]);
        if ($time <= time()) {
            self::start($id);
        }
    }

    /**
     * Back to draft, before it started.
     *
     * @param int $id
     */
    public static function unschedule(int $id): void {
        global $DB;
        $DB->set_field_select(
            'local_leadademy_campaign',
            'status',
            self::DRAFT,
            'id = ? AND status = ?',
            [$id, self::SCHEDULED]
        );
    }

    /**
     * Build the send queue and start sending.
     *
     * @param int $id
     */
    public static function start(int $id): void {
        global $DB;
        $campaign = self::get($id);
        if ($campaign->status !== self::SCHEDULED) {
            return;
        }
        [$sql, $params] = self::audience_sql($campaign);
        // Values in the SELECT list are written in, not bound: PostgreSQL types bound values there as text.
        $campaignid = (int) $id;
        $DB->execute(
            "INSERT INTO {local_leadademy_campaign_send} (campaignid, contactid, status, variant, error, timesent, timeopened,
                         opens, timeclicked, clicks)
             SELECT $campaignid, c.id, 'queued', '', '', 0, 0, 0, 0, 0
               FROM {local_leadademy_contact} c
              WHERE $sql
                AND NOT EXISTS (SELECT 1 FROM {local_leadademy_campaign_send} s
                                 WHERE s.campaignid = :campaignid2 AND s.contactid = c.id)",
            $params + ['campaignid2' => $id]
        );
        $DB->update_record('local_leadademy_campaign', (object) ['id' => $id, 'status' => self::SENDING,
            'timestarted' => time()]);
        $campaign = self::get($id);
        foreach (self::extensions() as $extension) {
            $extension->queued($campaign);
        }
        self::queue_task($id);
    }

    /**
     * Stop a campaign; emails not sent yet are skipped.
     *
     * @param int $id
     */
    public static function cancel(int $id): void {
        global $DB;
        $campaign = self::get($id);
        if (in_array($campaign->status, [self::SENT, self::CANCELLED], true)) {
            return;
        }
        $DB->set_field('local_leadademy_campaign_send', 'status', 'skipped', ['campaignid' => $id, 'status' => 'queued']);
        $DB->set_field('local_leadademy_campaign_send', 'status', 'skipped', ['campaignid' => $id, 'status' => self::HELD]);
        $DB->update_record('local_leadademy_campaign', (object) ['id' => $id, 'status' => self::CANCELLED,
            'timefinished' => time()]);
    }

    /**
     * Queue the next batch task of a campaign.
     *
     * @param int $id
     * @param int $delay Seconds to wait first.
     */
    public static function queue_task(int $id, int $delay = 0): void {
        $task = new task\send_campaign();
        $task->set_custom_data(['campaignid' => $id]);
        if ($delay) {
            $task->set_next_run_time(time() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Start campaigns whose send time has come.
     *
     * @return int How many started.
     */
    public static function start_due(): int {
        global $DB;
        $ids = $DB->get_fieldset_select(
            'local_leadademy_campaign',
            'id',
            'status = ? AND timescheduled <= ?',
            [self::SCHEDULED, time()]
        );
        foreach ($ids as $id) {
            self::start((int) $id);
        }
        return count($ids);
    }

    /**
     * Send the next batch of a campaign.
     *
     * @param int $id
     * @return int How many are still queued after this batch (0 when finished or stopped).
     */
    public static function send_batch(int $id): int {
        global $DB;
        $campaign = self::get($id, IGNORE_MISSING);
        if (!$campaign || $campaign->status !== self::SENDING) {
            return 0;
        }
        $limit = self::BATCH;
        $perhour = (int) get_config('local_leadademy', 'perhour');
        if ($perhour) {
            $sent = $DB->count_records_select(
                'local_leadademy_campaign_send',
                'status = ? AND timesent > ?',
                ['sent', time() - HOURSECS]
            );
            $limit = min($limit, max(0, $perhour - $sent));
            if (!$limit) {
                self::queue_task($id, 300);
                return $DB->count_records('local_leadademy_campaign_send', ['campaignid' => $id, 'status' => 'queued']);
            }
        }
        [$audience, $params] = self::audience_sql($campaign);
        $sends = $DB->get_records_sql(
            "SELECT s.id AS sendid, s.variant AS sendvariant, c.*, co.name AS companyname,
                    CASE WHEN $audience THEN 1 ELSE 0 END AS allowed
               FROM {local_leadademy_campaign_send} s
               JOIN {local_leadademy_contact} c ON c.id = s.contactid
          LEFT JOIN {local_leadademy_company} co ON co.id = c.companyid
              WHERE s.campaignid = :campaignid AND s.status = :queued
           ORDER BY s.id",
            $params + ['campaignid' => $id, 'queued' => 'queued'],
            0,
            $limit
        );
        foreach ($sends as $row) {
            $update = (object) ['id' => $row->sendid, 'timesent' => time()];
            if (!$row->allowed) {
                // Unsubscribed or archived since the queue was built.
                $update->status = 'skipped';
            } else {
                $contact = clone $row;
                $contact->id = $row->id;
                $content = clone $campaign;
                foreach (self::extensions() as $extension) {
                    $content = $extension->prepare($content, (string) $row->sendvariant);
                }
                [$subject, $html, $text, $unsubscribe] = renderer::render($content, $contact, (int) $row->sendid);
                $error = mailer::send($contact->email, contacts::name($contact), $subject, $html, $text, $unsubscribe);
                $update->status = $error === '' ? 'sent' : 'failed';
                $update->error = $error;
                if ($error === '') {
                    activity::add($contact->id, 'campaignsent', ['campaign' => format_string($campaign->name)], 0);
                }
            }
            $DB->update_record('local_leadademy_campaign_send', $update);
        }
        mailer::close();

        $left = $DB->count_records('local_leadademy_campaign_send', ['campaignid' => $id, 'status' => 'queued']);
        if ($left) {
            self::queue_task($id);
        } else if (!$DB->record_exists('local_leadademy_campaign_send', ['campaignid' => $id, 'status' => self::HELD])) {
            // Held sends are queued again by the extension that holds them, which queues the next batch too.
            $DB->update_record('local_leadademy_campaign', (object) ['id' => $id, 'status' => self::SENT,
                'timefinished' => time()]);
        }
        return $left;
    }

    /**
     * Send a test of a campaign to one address; no tracking, nothing recorded.
     *
     * @param stdClass $campaign
     * @param string $email
     * @return string Empty when sent, else the error.
     */
    public static function send_test(stdClass $campaign, string $email): string {
        global $USER;
        $contact = contacts::get_by_email($email) ?? (object) ['id' => 0, 'email' => $email,
            'firstname' => $USER->firstname, 'lastname' => $USER->lastname];
        $contact->companyname = !empty($contact->companyid) ? companies::get((int) $contact->companyid)->name : '';
        [$subject, $html, $text, $unsubscribe] = renderer::render($campaign, $contact, 0);
        $error = mailer::send(
            $email,
            contacts::name($contact),
            '[' . get_string('test', 'local_leadademy') . '] ' . $subject,
            $html,
            $text,
            $unsubscribe
        );
        mailer::close();
        return $error;
    }

    /**
     * Record that an email was opened.
     *
     * @param int $sendid
     */
    public static function record_open(int $sendid): void {
        global $DB;
        $send = $DB->get_record('local_leadademy_campaign_send', ['id' => $sendid]);
        if (!$send) {
            return;
        }
        $DB->update_record('local_leadademy_campaign_send', (object) ['id' => $sendid, 'opens' => $send->opens + 1,
            'timeopened' => $send->timeopened ?: time()]);
        if (!$send->timeopened) {
            activity::add($send->contactid, 'campaignopened', ['campaign' => self::name($send->campaignid),
                'campaignid' => (int) $send->campaignid], 0);
        }
    }

    /**
     * Record a click on a link; a click also counts as an open (images are often blocked).
     *
     * @param int $sendid
     * @param string $url
     */
    public static function record_click(int $sendid, string $url): void {
        global $DB;
        $send = $DB->get_record('local_leadademy_campaign_send', ['id' => $sendid]);
        if (!$send) {
            return;
        }
        $now = time();
        $DB->update_record('local_leadademy_campaign_send', (object) ['id' => $sendid, 'clicks' => $send->clicks + 1,
            'timeclicked' => $send->timeclicked ?: $now, 'timeopened' => $send->timeopened ?: $now,
            'opens' => max(1, (int) $send->opens)]);
        $DB->insert_record('local_leadademy_click', (object) ['sendid' => $sendid, 'url' => $url, 'timecreated' => $now]);
        if (!$send->timeopened) {
            activity::add($send->contactid, 'campaignopened', ['campaign' => self::name($send->campaignid),
                'campaignid' => (int) $send->campaignid], 0);
        }
        if (!$send->timeclicked) {
            activity::add($send->contactid, 'campaignclicked', ['campaign' => self::name($send->campaignid),
                'campaignid' => (int) $send->campaignid], 0);
        }
    }

    /**
     * Results of a campaign.
     *
     * @param stdClass $campaign
     * @return stdClass queued, sent, failed, skipped, opened, clicked, unsubscribed, enrolled, links (url => clicks).
     */
    public static function stats(stdClass $campaign): stdClass {
        global $DB;
        $stats = (object) ['queued' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0, self::HELD => 0];
        foreach (
            $DB->get_records_sql_menu("SELECT status, COUNT(1) FROM {local_leadademy_campaign_send}
                                             WHERE campaignid = ? GROUP BY status", [$campaign->id]) as $status => $count
        ) {
            $stats->$status = (int) $count;
        }
        $stats->opened = $DB->count_records_select(
            'local_leadademy_campaign_send',
            'campaignid = ? AND timeopened > 0',
            [$campaign->id]
        );
        $stats->clicked = $DB->count_records_select(
            'local_leadademy_campaign_send',
            'campaignid = ? AND timeclicked > 0',
            [$campaign->id]
        );
        $stats->unsubscribed = $DB->count_records_select(
            'local_leadademy_consent',
            'source = ? AND status = ?',
            ['campaign:' . $campaign->id, consent::WITHDRAWN]
        );
        // Contacts who enrolled in any course after the campaign started: the Moodle outcome.
        $stats->enrolled = $campaign->timestarted ? $DB->count_records_sql(
            "SELECT COUNT(DISTINCT s.contactid)
               FROM {local_leadademy_campaign_send} s
               JOIN {local_leadademy_contact} c ON c.id = s.contactid AND c.userid <> 0
               JOIN {user_enrolments} ue ON ue.userid = c.userid AND ue.timecreated >= :started
              WHERE s.campaignid = :campaignid AND s.status = :sent",
            ['started' => $campaign->timestarted, 'campaignid' => $campaign->id, 'sent' => 'sent']
        ) : 0;
        $stats->links = $DB->get_records_sql_menu(
            "SELECT k.url, COUNT(1) AS clicks
               FROM {local_leadademy_click} k
               JOIN {local_leadademy_campaign_send} s ON s.id = k.sendid
              WHERE s.campaignid = ?
           GROUP BY k.url
           ORDER BY COUNT(1) DESC",
            [$campaign->id],
            0,
            20
        );
        return $stats;
    }

    /**
     * The name of a campaign.
     *
     * @param int $id
     * @return string
     */
    private static function name(int $id): string {
        global $DB;
        return format_string((string) $DB->get_field('local_leadademy_campaign', 'name', ['id' => $id]));
    }
}
