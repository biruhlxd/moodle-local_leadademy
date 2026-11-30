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
 * The timeline of a contact: one row per thing that happened.
 *
 * Each entry keeps the names it shows (course, activity, list) so it still reads well after they are deleted.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity {
    /** @var string[] Entry types; each has a string activity_<type>. */
    public const TYPES = [
        'created', 'imported', 'synced', 'updated', 'note', 'userlinked', 'userunlinked', 'tagadded', 'tagremoved',
        'listjoined', 'listleft', 'listpending', 'formsubmitted', 'consentgranted', 'consentwithdrawn', 'enrolled', 'unenrolled',
        'activitycompleted', 'coursecompleted', 'badgeawarded', 'campaignsent', 'campaignopened', 'campaignclicked',
        'automationentered', 'automationdone', 'automationgoal', 'automationexited', 'call', 'meeting', 'firstlogin', 'graded',
        'certificateissued', 'dealcreated', 'dealstage', 'dealwon', 'deallost', 'taskdone', 'automationstopped', 'automationerror',
        'automationskipped',
    ];

    /** @var string[] Entries staff write by hand: notes, calls and meetings. */
    public const NOTE_TYPES = ['note', 'call', 'meeting'];

    /**
     * Add an entry.
     *
     * @param int $contactid
     * @param string $type One of TYPES, or "component:name" for an entry of another plugin.
     * @param array $data Values the entry's string uses.
     * @param int|null $userid Who did it; null for the current user.
     * @param int|null $time
     * @return int The entry id.
     */
    public static function add(int $contactid, string $type, array $data = [], ?int $userid = null, ?int $time = null): int {
        global $DB, $USER;
        $id = $DB->insert_record('local_leadademy_activity', (object) [
            'contactid' => $contactid,
            'type' => $type,
            'data' => $data ? json_encode($data) : null,
            'userid' => $userid ?? (int) ($USER->id ?? 0),
            'timecreated' => $time ?? time(),
        ]);
        // Let the contact into automations with this trigger.
        automation\engine::trigger($contactid, $type, $data);
        return $id;
    }

    /**
     * Entries of a contact, newest first.
     *
     * @param int $contactid
     * @param int $limit
     * @return stdClass[]
     */
    public static function for_contact(int $contactid, int $limit = 200): array {
        global $DB;
        return $DB->get_records(
            'local_leadademy_activity',
            ['contactid' => $contactid],
            'timecreated DESC, id DESC',
            '*',
            0,
            $limit
        );
    }

    /**
     * What an entry says, as plain text.
     *
     * @param stdClass $entry
     * @return string
     */
    public static function describe(stdClass $entry): string {
        $data = $entry->data ? (array) json_decode($entry->data, true) : [];
        if ($entry->type === 'note') {
            return $data['text'] ?? '';
        }
        if (in_array($entry->type, self::NOTE_TYPES, true)) {
            return get_string('activity_' . $entry->type, 'local_leadademy') . ': ' . ($data['text'] ?? '');
        }
        $sm = get_string_manager();
        $a = (object) array_map('strval', array_filter($data, 'is_scalar'));
        if (str_contains($entry->type, ':')) {
            // Another plugin's entry, "component:name", with a string activity_<name> in that component.
            [$component, $name] = explode(':', $entry->type, 2);
            return $sm->string_exists('activity_' . $name, $component) ? get_string('activity_' . $name, $component, $a)
                : $entry->type;
        }
        if (!in_array($entry->type, self::TYPES, true) || !$sm->string_exists('activity_' . $entry->type, 'local_leadademy')) {
            return $entry->type;
        }
        return get_string('activity_' . $entry->type, 'local_leadademy', $a);
    }
}
