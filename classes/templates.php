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
 * Email templates: saved designs a campaign can start from.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class templates {
    /**
     * A template by id.
     *
     * @param int $id
     * @return stdClass
     */
    public static function get(int $id): stdClass {
        global $DB;
        return $DB->get_record('local_leadademy_template', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * All templates, by name.
     *
     * @return stdClass[]
     */
    public static function all(): array {
        global $DB;
        return $DB->get_records('local_leadademy_template', null, 'name');
    }

    /**
     * Template names for a menu.
     *
     * @return string[]
     */
    public static function menu(): array {
        global $DB;
        return $DB->get_records_menu('local_leadademy_template', null, 'name', 'id, name');
    }

    /**
     * Create or change a template.
     *
     * @param stdClass $data id, name, subject, body.
     * @return int
     */
    public static function save(stdClass $data): int {
        global $DB;
        $record = (object) ['name' => trim($data->name), 'subject' => trim($data->subject ?? ''), 'body' => $data->body,
            'timemodified' => time()];
        if (!empty($data->id)) {
            $record->id = $data->id;
            $DB->update_record('local_leadademy_template', $record);
            return (int) $data->id;
        }
        $record->timecreated = $record->timemodified;
        return $DB->insert_record('local_leadademy_template', $record);
    }

    /**
     * Delete a template; campaigns made from it keep their copy.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records('local_leadademy_template', ['id' => $id]);
    }
}
