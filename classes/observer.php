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

/**
 * Creates contacts for new users and writes Moodle events to contact timelines.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A user account was created.
     *
     * @param \core\event\user_created $event
     */
    public static function user_created(\core\event\user_created $event): void {
        sync::contact_for_user((int) $event->objectid, sync::enabled());
    }

    /**
     * A user's profile changed.
     *
     * @param \core\event\user_updated $event
     */
    public static function user_updated(\core\event\user_updated $event): void {
        sync::user_updated((int) $event->objectid);
    }

    /**
     * A user account was deleted.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        sync::user_deleted((int) $event->objectid);
    }

    /**
     * A user was enrolled in a course.
     *
     * @param \core\event\user_enrolment_created $event
     */
    public static function user_enrolment_created(\core\event\user_enrolment_created $event): void {
        self::record((int) $event->relateduserid, 'enrolled', ['course' => self::course_name((int) $event->courseid),
            'courseid' => (int) $event->courseid], (int) $event->timecreated);
    }

    /**
     * A user was unenrolled from a course.
     *
     * @param \core\event\user_enrolment_deleted $event
     */
    public static function user_enrolment_deleted(\core\event\user_enrolment_deleted $event): void {
        self::record((int) $event->relateduserid, 'unenrolled', ['course' => self::course_name((int) $event->courseid),
            'courseid' => (int) $event->courseid], (int) $event->timecreated);
    }

    /**
     * A user completed a course.
     *
     * @param \core\event\course_completed $event
     */
    public static function course_completed(\core\event\course_completed $event): void {
        self::record((int) $event->relateduserid, 'coursecompleted', ['course' => self::course_name((int) $event->courseid),
            'courseid' => (int) $event->courseid], (int) $event->timecreated);
    }

    /**
     * A user's completion of an activity changed; only completing it is recorded.
     *
     * @param \core\event\course_module_completion_updated $event
     */
    public static function course_module_completion_updated(\core\event\course_module_completion_updated $event): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $completion = $event->get_record_snapshot('course_modules_completion', $event->objectid);
        if (!in_array((int) $completion->completionstate, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true)) {
            return;
        }
        $cm = get_coursemodule_from_id('', (int) $event->contextinstanceid, 0, false, IGNORE_MISSING);
        self::record((int) $event->relateduserid, 'activitycompleted', [
            'activity' => $cm ? format_string($cm->name) : '',
            'course' => self::course_name((int) $event->courseid),
            'courseid' => (int) $event->courseid,
        ], (int) $event->timecreated);
    }

    /**
     * A user was awarded a badge.
     *
     * @param \core\event\badge_awarded $event
     */
    public static function badge_awarded(\core\event\badge_awarded $event): void {
        global $DB;
        $name = $DB->get_field('badge', 'name', ['id' => $event->objectid]);
        self::record(
            (int) $event->relateduserid,
            'badgeawarded',
            ['badge' => format_string((string) $name)],
            (int) $event->timecreated
        );
    }

    /**
     * A user logged in; the first login is recorded.
     *
     * @param \core\event\user_loggedin $event
     */
    public static function user_loggedin(\core\event\user_loggedin $event): void {
        global $DB;
        // Moodle has already moved the previous login time to lastlogin: 0 means this is the first.
        if ((int) $DB->get_field('user', 'lastlogin', ['id' => $event->objectid]) === 0) {
            self::record((int) $event->objectid, 'firstlogin', [], (int) $event->timecreated);
        }
    }

    /**
     * A user received a grade; only course totals and graded activities with a final grade are recorded.
     *
     * @param \core\event\user_graded $event
     */
    public static function user_graded(\core\event\user_graded $event): void {
        global $DB;
        $grade = $event->get_record_snapshot('grade_grades', $event->objectid);
        if ($grade->finalgrade === null) {
            return;
        }
        $item = $DB->get_record('grade_items', ['id' => $grade->itemid], 'id, itemtype, itemname, grademax, courseid');
        if (!$item || !in_array($item->itemtype, ['course', 'mod'], true)) {
            return;
        }
        $percent = $item->grademax > 0 ? round(100 * $grade->finalgrade / $item->grademax) : 0;
        self::record((int) $event->relateduserid, 'graded', [
            'item' => $item->itemtype === 'course' ? get_string('coursetotal', 'grades') : format_string((string) $item->itemname),
            'course' => self::course_name((int) $item->courseid),
            'courseid' => (int) $item->courseid,
            'grade' => $percent,
        ], (int) $event->timecreated);
    }

    /**
     * A certificate was issued by the Certificate admin tool.
     *
     * @param \core\event\base $event
     */
    public static function certificate_issued(\core\event\base $event): void {
        global $DB;
        $name = $DB->get_field_sql(
            "SELECT t.name FROM {tool_certificate_issues} i JOIN {tool_certificate_templates} t ON t.id = i.templateid
              WHERE i.id = ?",
            [$event->objectid]
        );
        self::record(
            (int) $event->relateduserid,
            'certificateissued',
            ['certificate' => format_string((string) $name)],
            (int) $event->timecreated
        );
    }

    /**
     * Add an entry to the timeline of a user's contact.
     *
     * @param int $userid
     * @param string $type
     * @param array $data
     * @param int $time
     */
    private static function record(int $userid, string $type, array $data, int $time): void {
        if ($contact = sync::contact_for_user($userid, sync::enabled())) {
            activity::add($contact->id, $type, $data, null, $time);
        }
    }

    /**
     * The name of a course.
     *
     * @param int $courseid
     * @return string
     */
    private static function course_name(int $courseid): string {
        global $DB;
        return format_string((string) $DB->get_field('course', 'fullname', ['id' => $courseid]));
    }
}
