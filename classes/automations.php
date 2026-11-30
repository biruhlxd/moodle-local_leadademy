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

use local_leadademy\automation\action;
use local_leadademy\automation\engine;
use stdClass;

/**
 * Automations: a trigger lets contacts in, then each contact goes through the steps on their own.
 *
 * Conditions (in condition steps, waits and goals) are stored as cond ("type:id" from the condition menu), not and
 * value: segment conditions, or "segment:<id>" for being in a segment.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class automations {
    /** @var string Being built; nobody enters. */
    public const DRAFT = 'draft';
    /** @var string Contacts enter and move on. */
    public const ACTIVE = 'active';
    /** @var string Nobody enters and nobody moves on until it is active again. */
    public const PAUSED = 'paused';

    /** @var int Active automations allowed unless another plugin changes it through the hook. */
    public const MAX_ACTIVE = 3;

    /** @var string[] Triggers from the contact timeline, and what their id is: course, tag, list, form, campaign or ''. */
    public const EVENT_TRIGGERS = [
        'created' => '', 'updated' => '', 'tagadded' => 'tag', 'tagremoved' => 'tag', 'listjoined' => 'list',
        'listleft' => 'list', 'formsubmitted' => 'form', 'consentwithdrawn' => '', 'campaignopened' => 'campaign',
        'campaignclicked' => 'campaign', 'userlinked' => '', 'enrolled' => 'course', 'unenrolled' => 'course',
        'activitycompleted' => 'course', 'coursecompleted' => 'course', 'badgeawarded' => '', 'firstlogin' => '',
        'graded' => 'course', 'certificateissued' => '', 'dealcreated' => 'pipeline',
        'dealstage' => 'stage', 'dealwon' => 'pipeline', 'deallost' => 'pipeline',
    ];

    /** @var string[] Moodle triggers not about a course, for the trigger menu. */
    private const MOODLE_TRIGGERS = ['userlinked', 'badgeawarded', 'firstlogin', 'certificateissued'];

    /** @var string[] Timeline entry types that count as another trigger. */
    public const TRIGGER_ALIASES = ['imported' => 'created', 'synced' => 'created'];

    /** @var string[] Triggers checked by the scheduled task: inactivity (days) and a date field (days from it). */
    public const TIME_TRIGGERS = ['inactive', 'date'];

    /** @var string[] Built-in steps, in menu order. */
    public const STEPS = [
        'wait', 'condition', 'email', 'notifyowner', 'message', 'addtag', 'removetag', 'subscribe', 'unsubscribe',
        'setfield', 'setstatus', 'setowner', 'setprofile', 'createtask', 'createdeal', 'movedeal', 'createaccount', 'enrol',
        'unenrol', 'cohort', 'group', 'startautomation',
    ];

    /** @var hook\automation_types|null Hook result for this request. */
    private static ?hook\automation_types $types = null;

    /**
     * An automation by id.
     *
     * @param int $id
     * @param int $strictness
     * @return stdClass|null
     */
    public static function get(int $id, int $strictness = MUST_EXIST): ?stdClass {
        global $DB;
        return $DB->get_record('local_leadademy_automation', ['id' => $id], '*', $strictness) ?: null;
    }

    /**
     * All automations, by name.
     *
     * @return stdClass[]
     */
    public static function all(): array {
        global $DB;
        return $DB->get_records('local_leadademy_automation', null, 'name, id');
    }

    /**
     * Create or change an automation; a new one is a draft.
     *
     * @param stdClass $data id, name, triggertype, triggerid, triggervalue, reentry, mingap, goal (cond, not, value).
     * @return int
     */
    public static function save(stdClass $data): int {
        global $DB, $USER;
        $goal = (array) ($data->goal ?? []);
        $record = (object) [
            'name' => trim($data->name),
            'triggertype' => (string) $data->triggertype,
            'triggerid' => (int) ($data->triggerid ?? 0),
            'triggervalue' => (int) ($data->triggervalue ?? 0),
            'reentry' => (int) !empty($data->reentry),
            'mingap' => max(0, (int) ($data->mingap ?? DAYSECS)),
            'goal' => !empty($goal['cond']) ? json_encode(['cond' => (string) $goal['cond'],
                'not' => (int) !empty($goal['not']), 'value' => trim((string) ($goal['value'] ?? ''))]) : null,
            'timemodified' => time(),
            'usermodified' => $USER->id,
        ];
        engine::reset_cache();
        if (!empty($data->id)) {
            $record->id = $data->id;
            $DB->update_record('local_leadademy_automation', $record);
            return (int) $data->id;
        }
        $record->status = self::DRAFT;
        $record->timecreated = $record->timemodified;
        return $DB->insert_record('local_leadademy_automation', $record);
    }

    /**
     * Delete an automation, its steps, its emails and who went through it.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        foreach ($DB->get_records('local_leadademy_automation_step', ['automationid' => $id]) as $step) {
            self::delete_step_email($step);
        }
        $DB->delete_records('local_leadademy_automation_run', ['automationid' => $id]);
        $DB->delete_records('local_leadademy_automation_step', ['automationid' => $id]);
        $DB->delete_records('local_leadademy_automation', ['id' => $id]);
        engine::reset_cache();
    }

    /**
     * Start letting contacts in.
     *
     * @param int $id
     * @throws \moodle_exception When the active limit is reached.
     */
    public static function activate(int $id): void {
        global $DB;
        $automation = self::get($id);
        if ($automation->status === self::ACTIVE) {
            return;
        }
        $max = self::types()->get_max_active();
        if ($max && $DB->count_records('local_leadademy_automation', ['status' => self::ACTIVE]) >= $max) {
            throw new \moodle_exception('automationlimit', 'local_leadademy', '', $max);
        }
        $DB->set_field('local_leadademy_automation', 'status', self::ACTIVE, ['id' => $id]);
        engine::reset_cache();
    }

    /**
     * Stop letting contacts in and moving them on.
     *
     * @param int $id
     */
    public static function pause(int $id): void {
        global $DB;
        $DB->set_field_select(
            'local_leadademy_automation',
            'status',
            self::PAUSED,
            'id = ? AND status = ?',
            [$id, self::ACTIVE]
        );
        engine::reset_cache();
    }

    /**
     * The goal of an automation.
     *
     * @param stdClass $automation
     * @return array|null cond, not, value.
     */
    public static function goal(stdClass $automation): ?array {
        $goal = $automation->goal ? json_decode($automation->goal, true) : null;
        return !empty($goal['cond']) ? $goal : null;
    }

    /**
     * Steps of an automation, in order. A step with branches is followed by the steps in its branches; each step has
     * a depth, 0 at the top. Steps in the branches of a step that no longer has branches are left out.
     *
     * @param int $automationid
     * @return stdClass[]
     */
    public static function steps(int $automationid): array {
        global $DB;
        $groups = [];
        $records = $DB->get_records('local_leadademy_automation_step', ['automationid' => $automationid], 'sortorder, id');
        foreach ($records as $step) {
            $groups[$step->parentid . ':' . $step->branch][] = $step;
        }
        $ordered = [];
        $add = function (int $parentid, string $branch, int $depth) use (&$add, &$ordered, $groups): void {
            foreach ($groups[$parentid . ':' . $branch] ?? [] as $step) {
                $step->depth = $depth;
                $ordered[$step->id] = $step;
                foreach (array_keys(self::branches($step)) as $key) {
                    $add((int) $step->id, (string) $key, $depth + 1);
                }
            }
        };
        $add(0, '', 0);
        return $ordered;
    }

    /**
     * The steps of one branch, or of the top level, in order.
     *
     * @param int $automationid
     * @param int $parentid 0 for the top level.
     * @param string $branch
     * @return stdClass[]
     */
    public static function siblings(int $automationid, int $parentid = 0, string $branch = ''): array {
        global $DB;
        return $DB->get_records(
            'local_leadademy_automation_step',
            ['automationid' => $automationid, 'parentid' => $parentid, 'branch' => $branch],
            'sortorder, id'
        );
    }

    /**
     * The branches of a step: none unless another plugin's step has them.
     *
     * @param stdClass $step
     * @return string[] Name by branch key.
     */
    public static function branches(stdClass $step): array {
        $action = self::extra_action((string) $step->type);
        return $action ? $action->get_branches() : [];
    }

    /**
     * A step by id.
     *
     * @param int $id
     * @param int $strictness
     * @return stdClass|null
     */
    public static function step(int $id, int $strictness = MUST_EXIST): ?stdClass {
        global $DB;
        return $DB->get_record('local_leadademy_automation_step', ['id' => $id], '*', $strictness) ?: null;
    }

    /**
     * The settings of a step.
     *
     * @param stdClass $step
     * @return array
     */
    public static function config(stdClass $step): array {
        return (array) json_decode((string) $step->config, true);
    }

    /**
     * Add a step at the end of the top level or of a branch, or change one.
     *
     * @param int $automationid
     * @param string $type
     * @param array $config
     * @param int $id 0 for a new step.
     * @param int $parentid For a new step: the step whose branch it goes in, 0 for the top level.
     * @param string $branch For a new step: the branch of the parent.
     * @return int
     */
    public static function save_step(
        int $automationid,
        string $type,
        array $config,
        int $id = 0,
        int $parentid = 0,
        string $branch = ''
    ): int {
        global $DB;
        if ($id) {
            $DB->update_record('local_leadademy_automation_step', (object) ['id' => $id, 'config' => json_encode($config)]);
            return $id;
        }
        if ($parentid) {
            $parent = self::step($parentid);
            if ((int) $parent->automationid !== $automationid || !isset(self::branches($parent)[$branch])) {
                throw new \invalid_parameter_exception('branch');
            }
        } else {
            $branch = '';
        }
        $sortorder = (int) $DB->get_field_sql(
            'SELECT MAX(sortorder) FROM {local_leadademy_automation_step} WHERE automationid = ? AND parentid = ? AND branch = ?',
            [$automationid, $parentid, $branch]
        ) + 1;
        return $DB->insert_record('local_leadademy_automation_step', (object) ['automationid' => $automationid,
            'parentid' => $parentid, 'branch' => $branch, 'sortorder' => $sortorder, 'type' => $type,
            'config' => json_encode($config)]);
    }

    /**
     * Delete a step and the steps in its branches; contacts on them move to the step after it.
     *
     * @param int $id
     */
    public static function delete_step(int $id): void {
        global $DB;
        $step = self::step($id);
        $next = self::next_step($step);
        $gone = [$step->id => $step];
        $parents = [$step->id];
        while ($parents) {
            $children = $DB->get_records_list('local_leadademy_automation_step', 'parentid', $parents);
            $gone += $children;
            $parents = array_keys($children);
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($gone), SQL_PARAMS_NAMED);
        $DB->execute(
            "UPDATE {local_leadademy_automation_run}
                SET stepid = :next, waitstart = 0, nextrun = :now, status = :status
              WHERE stepid $insql AND status = :active",
            $params + ['next' => $next ? $next->id : 0, 'now' => time(), 'active' => engine::RUN_ACTIVE,
                'status' => $next ? engine::RUN_ACTIVE : engine::RUN_DONE]
        );
        foreach ($gone as $one) {
            self::delete_step_email($one);
        }
        $DB->delete_records_list('local_leadademy_automation_step', 'id', array_keys($gone));
    }

    /**
     * Delete the email of an email step.
     *
     * @param stdClass $step
     */
    private static function delete_step_email(stdClass $step): void {
        $config = self::config($step);
        if ($step->type === 'email' && !empty($config['campaignid'])) {
            campaigns::delete((int) $config['campaignid']);
        }
    }

    /**
     * Swap a step with the one before (-1) or after (1) in its branch.
     *
     * @param int $id
     * @param int $direction
     */
    public static function move_step(int $id, int $direction): void {
        $step = self::step($id);
        $ids = array_map('intval', array_keys(self::siblings((int) $step->automationid, (int) $step->parentid, $step->branch)));
        $position = array_search($id, $ids, true) + ($direction < 0 ? -1 : 1);
        if (isset($ids[$position])) {
            self::move_step_to($id, $position);
        }
    }

    /**
     * Put a step at a position in its branch (or the top level).
     *
     * @param int $id
     * @param int $position From 0; past the end means last.
     */
    public static function move_step_to(int $id, int $position): void {
        global $DB;
        $step = self::step($id);
        $ids = array_values(array_diff(
            array_map('intval', array_keys(self::siblings((int) $step->automationid, (int) $step->parentid, $step->branch))),
            [$id]
        ));
        array_splice($ids, max(0, min($position, count($ids))), 0, [$id]);
        foreach ($ids as $order => $stepid) {
            $DB->set_field('local_leadademy_automation_step', 'sortorder', $order + 1, ['id' => $stepid]);
        }
    }

    /**
     * The step after one: the next in its branch, else the step after the one the branch belongs to; null at the end.
     *
     * @param stdClass $step
     * @return stdClass|null
     */
    public static function next_step(stdClass $step): ?stdClass {
        global $DB;
        $next = $DB->get_records_select(
            'local_leadademy_automation_step',
            'automationid = ? AND parentid = ? AND branch = ? AND (sortorder > ? OR (sortorder = ? AND id > ?))',
            [$step->automationid, $step->parentid, $step->branch, $step->sortorder, $step->sortorder, $step->id],
            'sortorder, id',
            '*',
            0,
            1
        );
        if ($next) {
            return reset($next);
        }
        $parent = $step->parentid ? self::step((int) $step->parentid, IGNORE_MISSING) : null;
        return $parent ? self::next_step($parent) : null;
    }

    /**
     * The first step of an automation, or null when it has none.
     *
     * @param int $automationid
     * @return stdClass|null
     */
    public static function first_step(int $automationid): ?stdClass {
        $steps = self::siblings($automationid);
        return $steps ? reset($steps) : null;
    }

    /**
     * The first step in a branch of a step, or null when the branch is empty.
     *
     * @param stdClass $step
     * @param string $branch
     * @return stdClass|null
     */
    public static function first_in_branch(stdClass $step, string $branch): ?stdClass {
        $steps = $branch === '' ? [] : self::siblings((int) $step->automationid, (int) $step->id, $branch);
        return $steps ? reset($steps) : null;
    }

    /**
     * Counts of contacts in an automation by run status.
     *
     * @param int $automationid
     * @return int[] Status => count.
     */
    public static function run_counts(int $automationid): array {
        global $DB;
        return array_map('intval', $DB->get_records_sql_menu(
            "SELECT status, COUNT(1) FROM {local_leadademy_automation_run} WHERE automationid = ? GROUP BY status",
            [$automationid]
        ));
    }

    /**
     * What other plugins add, and the active limit.
     *
     * @return hook\automation_types
     */
    public static function types(): hook\automation_types {
        if (self::$types === null || PHPUNIT_TEST) {
            self::$types = new hook\automation_types();
            \core\di::get(\core\hook\manager::class)->dispatch(self::$types);
        }
        return self::$types;
    }

    /**
     * An action another plugin added, by step type.
     *
     * @param string $type
     * @return action|null
     */
    public static function extra_action(string $type): ?action {
        return self::types()->get_actions()[$type] ?? null;
    }

    /**
     * Triggers for a grouped menu.
     *
     * @return array Group label => [type => label].
     */
    public static function trigger_menu(): array {
        $str = fn($id) => get_string($id, 'local_leadademy');
        $groups = ['contact' => [], 'email' => [], 'deal' => [], 'moodle' => [], 'other' => []];
        foreach (array_keys(self::EVENT_TRIGGERS) as $type) {
            if (in_array($type, ['campaignopened', 'campaignclicked', 'consentwithdrawn'], true)) {
                $group = 'email';
            } else if (strpos($type, 'deal') === 0) {
                $group = 'deal';
            } else if (self::EVENT_TRIGGERS[$type] === 'course' || in_array($type, self::MOODLE_TRIGGERS, true)) {
                $group = 'moodle';
            } else {
                $group = 'contact';
            }
            $groups[$group][$type] = $str('trigger_' . $type);
        }
        $groups['contact']['date'] = $str('trigger_date');
        $groups['moodle']['inactive'] = $str('trigger_inactive');
        $groups['other']['manual'] = $str('trigger_manual');
        foreach (self::types()->get_triggers() as $type => $name) {
            $groups['other'][$type] = $name;
        }
        $menu = [];
        foreach ($groups as $group => $items) {
            $menu[$str('triggergroup_' . $group)] = $items;
        }
        return $menu;
    }

    /**
     * What the trigger of an automation is, in words.
     *
     * @param stdClass $automation
     * @return string
     */
    public static function describe_trigger(stdClass $automation): string {
        $type = $automation->triggertype;
        $extra = self::types()->get_triggers();
        if (isset($extra[$type])) {
            return $extra[$type];
        }
        if (!get_string_manager()->string_exists('trigger_' . $type, 'local_leadademy')) {
            return s($type);
        }
        $text = get_string('trigger_' . $type, 'local_leadademy');
        $kind = $type === 'date' ? 'field' : (self::EVENT_TRIGGERS[$type] ?? '');
        if ($kind === 'stage' && $automation->triggerid) {
            $text .= ': ' . (pipelines::stage_flat_menu()[$automation->triggerid] ?? '-');
        } else if ($kind) {
            $text .= ': ' . self::object_name($kind, (int) $automation->triggerid);
        }
        $days = (int) $automation->triggervalue;
        if ($type === 'inactive') {
            $text .= ', ' . get_string('numdays', '', $days);
        } else if ($type === 'date') {
            $text .= ', ' . get_string($days < 0 ? 'daysbefore' : 'daysafter', 'local_leadademy', abs($days));
        }
        return $text;
    }

    /**
     * Step types for the "add a step" menu.
     *
     * @return string[] Type => name.
     */
    public static function step_menu(): array {
        $menu = [];
        foreach (self::STEPS as $type) {
            $menu[$type] = get_string('step_' . $type, 'local_leadademy');
        }
        foreach (self::types()->get_actions() as $type => $action) {
            $menu[$type] = $action->get_name();
        }
        return $menu;
    }

    /**
     * What a step does, in words.
     *
     * @param stdClass $step
     * @return string
     */
    public static function describe_step(stdClass $step): string {
        global $DB;
        $config = self::config($step);
        $str = fn($id, $a = null) => get_string($id, 'local_leadademy', $a);
        $id = (int) ($config['id'] ?? 0);
        switch ($step->type) {
            case 'wait':
                if (($config['until'] ?? '') === 'date') {
                    return $str('stepdesc_waitdate', userdate(
                        (int) ($config['date'] ?? 0),
                        get_string('strftimedatetime', 'langconfig')
                    ));
                }
                if (!empty($config['until'])) {
                    return $str('stepdesc_waituntil', (object) ['condition' => self::describe_condition($config),
                        'days' => (int) ($config['timeout'] ?? 0)]);
                }
                return $str('stepdesc_wait', format_time((int) ($config['amount'] ?? 0) * (int) ($config['unit'] ?? DAYSECS)));
            case 'condition':
                return $str('stepdesc_condition', self::describe_condition($config));
            case 'email':
                $campaign = !empty($config['campaignid']) ? campaigns::get((int) $config['campaignid'], IGNORE_MISSING) : null;
                return $str('stepdesc_email', $campaign ? s($campaign->subject) : '-');
            case 'notifyowner':
            case 'message':
                return $str('stepdesc_' . $step->type, s(shorten_text($config['text'] ?? '', 60)));
            case 'addtag':
            case 'removetag':
                return $str('stepdesc_' . $step->type, self::object_name('tag', $id));
            case 'subscribe':
            case 'unsubscribe':
                return $str('stepdesc_' . $step->type, self::object_name('list', $id));
            case 'setfield':
                return $str('stepdesc_setfield', (object) ['field' => self::object_name('field', $id),
                    'value' => s($config['value'] ?? '')]);
            case 'setstatus':
                return $str('stepdesc_setstatus', contacts::status_options()[$config['value'] ?? ''] ?? '-');
            case 'setowner':
                return $str('stepdesc_setowner', output\page::user_name($id));
            case 'enrol':
                $text = $str('stepdesc_enrol', self::object_name('course', $id));
                if (!empty($config['timestart'])) {
                    $text .= ', ' . $str('stepdesc_enrolfrom', userdate(
                        (int) $config['timestart'],
                        get_string('strftimedatetime', 'langconfig')
                    ));
                }
                return $text;
            case 'unenrol':
                return $str('stepdesc_unenrol', self::object_name('course', $id));
            case 'cohort':
                return $str('stepdesc_cohort', format_string((string) $DB->get_field('cohort', 'name', ['id' => $id])));
            case 'group':
                return $str('stepdesc_group', format_string((string) $DB->get_field('groups', 'name', ['id' => $id])));
            case 'startautomation':
                return $str('stepdesc_startautomation', self::object_name('automation', $id));
            case 'createtask':
                return $str('stepdesc_createtask', (object) ['title' => s($config['title'] ?? ''),
                    'days' => (int) ($config['days'] ?? 0)]);
            case 'createdeal':
            case 'movedeal':
                return $str('stepdesc_' . $step->type, pipelines::stage_flat_menu()[$id] ?? '-');
            case 'createaccount':
                return '';
            case 'setprofile':
                return $str('stepdesc_setfield', (object) ['field' => s(self::profile_fields()[$config['field'] ?? ''] ?? '-'),
                    'value' => s($config['value'] ?? '')]);
        }
        $action = self::extra_action($step->type);
        return $action ? $action->describe($config) : s($step->type);
    }

    /**
     * The step's name and what it does, such as "Add a tag: tag "vip"".
     *
     * @param stdClass $step
     * @param bool $html Name in bold.
     * @return string
     */
    public static function step_label(stdClass $step, bool $html = true): string {
        $name = s(self::step_menu()[$step->type] ?? $step->type);
        $description = self::describe_step($step);
        $label = $html ? \html_writer::tag('strong', $name) : $name;
        return $description === '' || $description === $name ? $label : $label . ': ' . $description;
    }

    /**
     * A condition in words.
     *
     * @param array $config cond, not, value.
     * @return string
     */
    public static function describe_condition(array $config): string {
        $cond = (string) ($config['cond'] ?? '');
        $label = '';
        foreach (self::condition_menu() as $items) {
            if (isset($items[$cond])) {
                $label = $items[$cond];
                break;
            }
        }
        if ($label === '') {
            return '-';
        }
        if (($config['value'] ?? '') !== '') {
            $label .= ' (' . s($config['value']) . ')';
        }
        return !empty($config['not']) ? get_string('condnotdesc', 'local_leadademy', $label) : $label;
    }

    /**
     * Conditions for steps and goals: segment conditions, and being in a segment.
     *
     * @return array Group label => [type:id => label].
     */
    public static function condition_menu(): array {
        $menu = segments::condition_menu();
        $group = [];
        foreach (segments::menu() as $id => $name) {
            $group['segment:' . $id] = get_string('cond_segment', 'local_leadademy', format_string($name));
        }
        if ($group) {
            $menu[get_string('tab_segments', 'local_leadademy')] = $group;
        }
        return $menu;
    }

    /**
     * Moodle profile fields a step can set: some standard ones and the custom text-like ones.
     *
     * @return string[] Field (a user table column, or profile_field_<shortname>) => name.
     */
    public static function profile_fields(): array {
        global $DB;
        $fields = [];
        foreach (['city', 'country', 'institution', 'department', 'phone1', 'phone2', 'address'] as $name) {
            $fields[$name] = get_string($name);
        }
        $custom = $DB->get_records_select(
            'user_info_field',
            "datatype IN ('text', 'menu', 'checkbox', 'textarea')",
            null,
            'sortorder',
            'id, shortname, name'
        );
        foreach ($custom as $field) {
            $fields['profile_field_' . $field->shortname] = format_string($field->name);
        }
        return $fields;
    }

    /**
     * The name of something a trigger or step points at.
     *
     * @param string $kind course, tag, list, form, campaign, field or automation.
     * @param int $id
     * @return string
     */
    public static function object_name(string $kind, int $id): string {
        global $DB;
        $tables = ['course' => ['course', 'fullname'], 'tag' => ['local_leadademy_tag', 'name'],
            'list' => ['local_leadademy_list', 'name'], 'form' => ['local_leadademy_form', 'name'],
            'campaign' => ['local_leadademy_campaign', 'name'], 'field' => ['local_leadademy_field', 'name'],
            'automation' => ['local_leadademy_automation', 'name'], 'company' => ['local_leadademy_company', 'name'],
            'pipeline' => ['local_leadademy_pipeline', 'name'], 'stage' => ['local_leadademy_stage', 'name']];
        if (!$id || !isset($tables[$kind])) {
            return get_string('any', 'local_leadademy');
        }
        $name = $DB->get_field($tables[$kind][0], $tables[$kind][1], ['id' => $id]);
        return $name === false ? '-' : format_string($name);
    }

    /**
     * Options for what a trigger or step points at.
     *
     * @param string $kind course, tag, list, form, campaign, field (date fields) or automation.
     * @param bool $any Put "any" first as 0.
     * @return string[] Id => name.
     */
    public static function object_menu(string $kind, bool $any = true): array {
        global $DB;
        switch ($kind) {
            case 'course':
                $items = $DB->get_records_select_menu('course', 'id <> ?', [SITEID], 'fullname', 'id, fullname', 0, 500);
                break;
            case 'tag':
                $items = tags::menu();
                break;
            case 'list':
                $items = lists::menu();
                break;
            case 'form':
                $items = $DB->get_records_menu('local_leadademy_form', null, 'name', 'id, name');
                break;
            case 'campaign':
                $items = $DB->get_records_select_menu(
                    'local_leadademy_campaign',
                    'status <> ?',
                    [campaigns::DRAFT],
                    'name',
                    'id, name'
                );
                break;
            case 'field':
                $items = [];
                foreach (fields::definitions(fields::CONTACT) as $field) {
                    if ($field->datatype === 'date') {
                        $items[$field->id] = $field->name;
                    }
                }
                break;
            case 'automation':
                $items = $DB->get_records_menu('local_leadademy_automation', null, 'name', 'id, name');
                break;
            case 'pipeline':
                $items = $DB->get_records_menu('local_leadademy_pipeline', null, 'sortorder, id', 'id, name');
                break;
            case 'stage':
                // Already formatted.
                $stages = pipelines::stage_flat_menu();
                return $any ? [0 => get_string('any', 'local_leadademy')] + $stages : $stages;
            default:
                $items = [];
        }
        $items = array_map('format_string', $items);
        return $any ? [0 => get_string('any', 'local_leadademy')] + $items : $items;
    }
}
