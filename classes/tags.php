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
 * Tags on contacts. A tag is created the first time it is used.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tags {
    /**
     * All tags with how many contacts have each, by name.
     *
     * @return \stdClass[] Keyed by id, with id, name and contacts.
     */
    public static function all(): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT t.id, t.name, COUNT(ct.id) AS contacts
               FROM {local_leadademy_tag} t
          LEFT JOIN {local_leadademy_contact_tag} ct ON ct.tagid = t.id
           GROUP BY t.id, t.name
           ORDER BY t.name"
        );
    }

    /**
     * Tag names for a menu.
     *
     * @return string[] Names keyed by id.
     */
    public static function menu(): array {
        global $DB;
        return $DB->get_records_menu('local_leadademy_tag', null, 'name', 'id, name');
    }

    /**
     * The id of a tag, created when it does not exist.
     *
     * @param string $name
     * @return int 0 for an empty name.
     */
    public static function id_for(string $name): int {
        global $DB;
        $name = \core_text::substr(trim($name), 0, 100);
        if ($name === '') {
            return 0;
        }
        $id = $DB->get_field('local_leadademy_tag', 'id', ['name' => $name]);
        return $id ? (int) $id : $DB->insert_record('local_leadademy_tag', (object) ['name' => $name]);
    }

    /**
     * Tags of a contact.
     *
     * @param int $contactid
     * @return string[] Names keyed by id.
     */
    public static function for_contact(int $contactid): array {
        global $DB;
        return $DB->get_records_sql_menu(
            "SELECT t.id, t.name
               FROM {local_leadademy_tag} t
               JOIN {local_leadademy_contact_tag} ct ON ct.tagid = t.id
              WHERE ct.contactid = ?
           ORDER BY t.name",
            [$contactid]
        );
    }

    /**
     * Add a tag to a contact.
     *
     * @param int $contactid
     * @param int $tagid
     * @return bool Whether it was added (false when the contact had it).
     */
    public static function add(int $contactid, int $tagid): bool {
        global $DB;
        if (!$tagid || $DB->record_exists('local_leadademy_contact_tag', ['contactid' => $contactid, 'tagid' => $tagid])) {
            return false;
        }
        $DB->insert_record('local_leadademy_contact_tag', (object) ['contactid' => $contactid, 'tagid' => $tagid]);
        activity::add($contactid, 'tagadded', ['tag' => $DB->get_field('local_leadademy_tag', 'name', ['id' => $tagid]),
            'tagid' => $tagid]);
        return true;
    }

    /**
     * Remove a tag from a contact.
     *
     * @param int $contactid
     * @param int $tagid
     */
    public static function remove(int $contactid, int $tagid): void {
        global $DB;
        if ($DB->record_exists('local_leadademy_contact_tag', ['contactid' => $contactid, 'tagid' => $tagid])) {
            $DB->delete_records('local_leadademy_contact_tag', ['contactid' => $contactid, 'tagid' => $tagid]);
            activity::add($contactid, 'tagremoved', ['tag' => $DB->get_field('local_leadademy_tag', 'name', ['id' => $tagid]),
                'tagid' => $tagid]);
        }
    }

    /**
     * Give a contact exactly these tags.
     *
     * @param int $contactid
     * @param string[] $names
     */
    public static function set_for_contact(int $contactid, array $names): void {
        $wanted = [];
        foreach ($names as $name) {
            if ($id = self::id_for((string) $name)) {
                $wanted[$id] = true;
            }
        }
        $current = self::for_contact($contactid);
        foreach (array_diff_key($current, $wanted) as $id => $unused) {
            self::remove($contactid, $id);
        }
        foreach (array_diff_key($wanted, $current) as $id => $unused) {
            self::add($contactid, $id);
        }
    }

    /**
     * Delete a tag from every contact.
     *
     * @param int $tagid
     */
    public static function delete(int $tagid): void {
        global $DB;
        $DB->delete_records('local_leadademy_contact_tag', ['tagid' => $tagid]);
        $DB->delete_records('local_leadademy_tag', ['id' => $tagid]);
    }
}
