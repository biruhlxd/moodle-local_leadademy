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

use stdClass;

/**
 * Segments: saved sets of conditions, evaluated live as one SQL query on contacts (alias c).
 *
 * A condition is ['type' => ..., 'id' => ..., 'not' => 0|1, 'value' => ...]. In menus it is written "type:id".
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class segments {
    /** @var string[] Condition types that need a value typed in. */
    public const NEEDS_VALUE = ['inactive', 'added', 'field'];

    /** @var hook\contact_conditions|null Hook result for this request. */
    private static ?hook\contact_conditions $extra = null;

    /**
     * Conditions other plugins added.
     *
     * @return array[] By type: name, group, sql.
     */
    public static function extra_conditions(): array {
        if (self::$extra === null || PHPUNIT_TEST) {
            self::$extra = new hook\contact_conditions();
            \core\di::get(\core\hook\manager::class)->dispatch(self::$extra);
        }
        return self::$extra->get_conditions();
    }

    /**
     * A segment by id.
     *
     * @param int $id
     * @param int $strictness
     * @return stdClass|null
     */
    public static function get(int $id, int $strictness = MUST_EXIST): ?stdClass {
        global $DB;
        return $DB->get_record('local_leadademy_segment', ['id' => $id], '*', $strictness) ?: null;
    }

    /**
     * All segments, by name.
     *
     * @return stdClass[]
     */
    public static function all(): array {
        global $DB;
        return $DB->get_records('local_leadademy_segment', null, 'name');
    }

    /**
     * Segment names for a menu.
     *
     * @return string[]
     */
    public static function menu(): array {
        global $DB;
        return $DB->get_records_menu('local_leadademy_segment', null, 'name', 'id, name');
    }

    /**
     * The conditions of a segment.
     *
     * @param stdClass $segment
     * @return array[]
     */
    public static function conditions(stdClass $segment): array {
        return (array) json_decode((string) $segment->conditions, true);
    }

    /**
     * Create or change a segment.
     *
     * @param stdClass $data id, name, matchtype, conditions (array of condition arrays).
     * @return int
     */
    public static function save(stdClass $data): int {
        global $DB;
        $conditions = [];
        foreach ($data->conditions as $condition) {
            if (!empty($condition['type'])) {
                $conditions[] = [
                    'type' => (string) $condition['type'],
                    'id' => (string) ($condition['id'] ?? ''),
                    'not' => (int) !empty($condition['not']),
                    'value' => trim((string) ($condition['value'] ?? '')),
                ];
            }
        }
        $record = (object) [
            'name' => trim($data->name),
            'matchtype' => ($data->matchtype ?? 'all') === 'any' ? 'any' : 'all',
            'conditions' => json_encode($conditions),
            'timemodified' => time(),
        ];
        if (!empty($data->id)) {
            $record->id = $data->id;
            $DB->update_record('local_leadademy_segment', $record);
            return (int) $data->id;
        }
        $record->timecreated = $record->timemodified;
        return $DB->insert_record('local_leadademy_segment', $record);
    }

    /**
     * Delete a segment.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records('local_leadademy_segment', ['id' => $id]);
    }

    /**
     * How many contacts a segment has.
     *
     * @param stdClass $segment
     * @return int
     */
    public static function count(stdClass $segment): int {
        global $DB;
        [$sql, $params] = self::sql($segment);
        return $DB->count_records_sql("SELECT COUNT(1) FROM {local_leadademy_contact} c WHERE $sql", $params);
    }

    /**
     * The WHERE fragment of a segment, on contacts as c.
     *
     * @param stdClass $segment
     * @param string $prefix Prefix for parameter names, when the segment is part of another query.
     * @return array [sql, params]
     */
    public static function sql(stdClass $segment, string $prefix = ''): array {
        $parts = [];
        $params = [];
        $outer = $prefix;
        foreach (self::conditions($segment) as $i => $condition) {
            $prefix = $outer . 'sg' . $segment->id . 'c' . $i;
            [$sql, $p] = self::condition_sql($condition, $prefix);
            $parts[] = !empty($condition['not']) ? "NOT ($sql)" : "($sql)";
            $params += $p;
        }
        if (!$parts) {
            return ['1 = 1', []];
        }
        return ['(' . implode($segment->matchtype === 'any' ? ' OR ' : ' AND ', $parts) . ')', $params];
    }

    /**
     * The SQL of one condition.
     *
     * @param array $condition
     * @param string $prefix Prefix for parameter names.
     * @return array [sql, params]
     */
    public static function condition_sql(array $condition, string $prefix): array {
        global $DB;
        $id = $condition['id'] ?? '';
        $value = trim((string) ($condition['value'] ?? ''));
        $p = $prefix . 'p';
        switch ($condition['type']) {
            case 'status':
                return ["c.status = :$p", [$p => $id]];
            case 'company':
                return ["c.companyid = :$p", [$p => (int) $id]];
            case 'tag':
                return ["EXISTS (SELECT 1 FROM {local_leadademy_contact_tag} ct WHERE ct.contactid = c.id AND ct.tagid = :$p)",
                    [$p => (int) $id]];
            case 'list':
                return ["EXISTS (SELECT 1 FROM {local_leadademy_list_member} lm
                                  WHERE lm.contactid = c.id AND lm.listid = :$p AND lm.status = :{$p}s)",
                    [$p => (int) $id, $p . 's' => lists::SUBSCRIBED]];
            case 'consent':
                return consent::granted_sql($prefix);
            case 'account':
                return ["c.userid <> 0", []];
            case 'enrolled':
                return ["c.userid <> 0 AND EXISTS (SELECT 1 FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid
                                                     WHERE ue.userid = c.userid AND e.courseid = :$p)", [$p => (int) $id]];
            case 'completed':
                return ["c.userid <> 0 AND EXISTS (SELECT 1 FROM {course_completions} cc
                                                     WHERE cc.userid = c.userid AND cc.course = :$p AND cc.timecompleted > 0)",
                    [$p => (int) $id]];
            case 'cohort':
                return ["c.userid <> 0 AND EXISTS (SELECT 1 FROM {cohort_members} chm
                                                     WHERE chm.userid = c.userid AND chm.cohortid = :$p)", [$p => (int) $id]];
            case 'inactive':
                return ["c.userid <> 0 AND EXISTS (SELECT 1 FROM {user} u WHERE u.id = c.userid AND u.lastaccess < :$p)",
                    [$p => time() - max(0, (int) $value) * DAYSECS]];
            case 'added':
                return ["c.timecreated >= :$p", [$p => time() - max(0, (int) $value) * DAYSECS]];
            case 'field':
                if ($value === '') {
                    return ["EXISTS (SELECT 1 FROM {local_leadademy_fieldvalue} fv
                                      WHERE fv.objectid = c.id AND fv.fieldid = :$p)", [$p => (int) $id]];
                }
                return ["EXISTS (SELECT 1 FROM {local_leadademy_fieldvalue} fv
                                  WHERE fv.objectid = c.id AND fv.fieldid = :$p AND " .
                    $DB->sql_like('fv.value', ":{$p}v", false) . ")",
                    [$p => (int) $id, $p . 'v' => $DB->sql_like_escape($value)]];
            default:
                $extra = self::extra_conditions()[$condition['type']] ?? null;
                if ($extra) {
                    return ($extra['sql'])($value, $prefix, (string) $id);
                }
                // An unknown condition (such as from a removed plugin) matches nobody.
                return ['1 = 0', []];
        }
    }

    /**
     * Conditions for a grouped menu.
     *
     * @return array Group label => [type:id => label].
     */
    public static function condition_menu(): array {
        global $DB;
        $str = fn($id, $a = null) => get_string($id, 'local_leadademy', $a);
        $menu = [];
        $contact = ['account:' => $str('cond_account'), 'consent:' => $str('cond_consent')];
        foreach (contacts::status_options() as $status => $label) {
            $contact['status:' . $status] = $str('cond_status', $label);
        }
        $contact['added:'] = $str('cond_added');
        $menu[$str('contacts')] = $contact;
        foreach (['tag' => tags::menu(), 'list' => lists::menu(), 'company' => companies::menu()] as $type => $items) {
            $group = [];
            foreach ($items as $id => $name) {
                $group[$type . ':' . $id] = $str('cond_' . $type, format_string($name));
            }
            if ($group) {
                $menu[$str('cond_group_' . $type)] = $group;
            }
        }
        $group = [];
        foreach (fields::definitions(fields::CONTACT) as $field) {
            $group['field:' . $field->id] = $str('cond_field', format_string($field->name));
        }
        if ($group) {
            $menu[$str('customfields')] = $group;
        }
        $moodle = ['inactive:' => $str('cond_inactive')];
        $courses = $DB->get_records_select_menu('course', 'id <> ?', [SITEID], 'fullname', 'id, fullname', 0, 500);
        foreach ($courses as $id => $name) {
            $moodle['enrolled:' . $id] = $str('cond_enrolled', format_string($name));
        }
        foreach ($courses as $id => $name) {
            $moodle['completed:' . $id] = $str('cond_completed', format_string($name));
        }
        foreach ($DB->get_records_menu('cohort', null, 'name', 'id, name') as $id => $name) {
            $moodle['cohort:' . $id] = $str('cond_cohort', format_string($name));
        }
        $menu[$str('cond_group_moodle')] = $moodle;
        foreach (self::extra_conditions() as $type => $condition) {
            if (!$condition['options']) {
                $menu[$condition['group']][$type . ':'] = $condition['name'];
            }
            foreach ($condition['options'] as $id => $label) {
                $menu[$condition['group']][$type . ':' . $id] = str_replace('{$a}', $label, $condition['name']);
            }
        }
        return $menu;
    }
}
