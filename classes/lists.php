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
 * Mailing lists and who is on them.
 *
 * Leaving a list keeps the row as unsubscribed, so an import cannot quietly add the person back.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lists {
    /** @var string On the list. */
    public const SUBSCRIBED = 'subscribed';
    /** @var string Left the list. */
    public const UNSUBSCRIBED = 'unsubscribed';
    /** @var string Waiting to confirm (double opt-in). */
    public const PENDING = 'pending';

    /**
     * All lists with their subscriber counts, by name.
     *
     * @return stdClass[] Keyed by id.
     */
    public static function all(): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT l.id, l.name, l.description, l.timecreated,
                    COUNT(CASE WHEN lm.status = :subscribed THEN 1 END) AS subscribed,
                    COUNT(CASE WHEN lm.status = :unsubscribed THEN 1 END) AS unsubscribed
               FROM {local_leadademy_list} l
          LEFT JOIN {local_leadademy_list_member} lm ON lm.listid = l.id
           GROUP BY l.id, l.name, l.description, l.timecreated
           ORDER BY l.name",
            ['subscribed' => self::SUBSCRIBED, 'unsubscribed' => self::UNSUBSCRIBED]
        );
    }

    /**
     * List names for a menu.
     *
     * @return string[] Names keyed by id.
     */
    public static function menu(): array {
        global $DB;
        return $DB->get_records_menu('local_leadademy_list', null, 'name', 'id, name');
    }

    /**
     * Create or change a list.
     *
     * @param stdClass $data id (0 for new), name, description.
     * @return int The list id.
     */
    public static function save(stdClass $data): int {
        global $DB;
        $record = (object) ['name' => trim($data->name), 'description' => $data->description ?? ''];
        if (!empty($data->id)) {
            $record->id = $data->id;
            $DB->update_record('local_leadademy_list', $record);
            return (int) $data->id;
        }
        $record->timecreated = time();
        return $DB->insert_record('local_leadademy_list', $record);
    }

    /**
     * Delete a list and its memberships.
     *
     * @param int $listid
     */
    public static function delete(int $listid): void {
        global $DB;
        $DB->delete_records('local_leadademy_list_member', ['listid' => $listid]);
        $DB->delete_records('local_leadademy_list', ['id' => $listid]);
    }

    /**
     * The lists of a contact with the status on each.
     *
     * @param int $contactid
     * @return stdClass[] Keyed by list id, with name, status, timesubscribed, timeunsubscribed.
     */
    public static function for_contact(int $contactid): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT l.id, l.name, lm.status, lm.timesubscribed, lm.timeunsubscribed
               FROM {local_leadademy_list} l
               JOIN {local_leadademy_list_member} lm ON lm.listid = l.id
              WHERE lm.contactid = ?
           ORDER BY l.name",
            [$contactid]
        );
    }

    /**
     * Put a contact on a list.
     *
     * @param int $contactid
     * @param int $listid
     * @param bool $resubscribe Also add someone who unsubscribed; only when they asked for it.
     * @return bool Whether they are subscribed now.
     */
    public static function subscribe(int $contactid, int $listid, bool $resubscribe = false): bool {
        global $DB;
        $member = $DB->get_record('local_leadademy_list_member', ['listid' => $listid, 'contactid' => $contactid]);
        if ($member && ($member->status === self::SUBSCRIBED || ($member->status === self::UNSUBSCRIBED && !$resubscribe))) {
            return $member->status === self::SUBSCRIBED;
        }
        $now = time();
        if ($member) {
            $DB->update_record(
                'local_leadademy_list_member',
                (object) ['id' => $member->id, 'status' => self::SUBSCRIBED, 'timesubscribed' => $now, 'timeunsubscribed' => 0]
            );
        } else {
            $DB->insert_record('local_leadademy_list_member', (object) [
                'listid' => $listid, 'contactid' => $contactid, 'status' => self::SUBSCRIBED, 'timesubscribed' => $now,
            ]);
        }
        activity::add($contactid, 'listjoined', ['list' => $DB->get_field('local_leadademy_list', 'name', ['id' => $listid]),
            'listid' => $listid]);
        return true;
    }

    /**
     * Take a contact off a list.
     *
     * @param int $contactid
     * @param int $listid
     */
    public static function unsubscribe(int $contactid, int $listid): void {
        global $DB;
        $member = $DB->get_record('local_leadademy_list_member', ['listid' => $listid, 'contactid' => $contactid]);
        if (!$member || $member->status === self::UNSUBSCRIBED) {
            return;
        }
        $DB->update_record(
            'local_leadademy_list_member',
            (object) ['id' => $member->id, 'status' => self::UNSUBSCRIBED, 'timeunsubscribed' => time()]
        );
        activity::add($contactid, 'listleft', ['list' => $DB->get_field('local_leadademy_list', 'name', ['id' => $listid]),
            'listid' => $listid]);
    }

    /**
     * Subscribe a contact to exactly these lists (staff editing the contact).
     *
     * @param int $contactid
     * @param int[] $listids
     */
    public static function set_for_contact(int $contactid, array $listids): void {
        $wanted = array_flip(array_map('intval', $listids));
        foreach (self::for_contact($contactid) as $listid => $list) {
            if ($list->status === self::SUBSCRIBED && !isset($wanted[$listid])) {
                self::unsubscribe($contactid, $listid);
            }
        }
        foreach (array_keys($wanted) as $listid) {
            self::subscribe($contactid, $listid, true);
        }
    }

    /**
     * Put a contact on a list waiting for them to confirm (double opt-in).
     *
     * @param int $contactid
     * @param int $listid
     * @return bool Whether they now wait to confirm (false when already subscribed).
     */
    public static function add_pending(int $contactid, int $listid): bool {
        global $DB;
        $member = $DB->get_record('local_leadademy_list_member', ['listid' => $listid, 'contactid' => $contactid]);
        if ($member && in_array($member->status, [self::SUBSCRIBED, self::PENDING], true)) {
            return $member->status === self::PENDING;
        }
        if ($member) {
            // They left the list before and asked to join again.
            $DB->set_field('local_leadademy_list_member', 'status', self::PENDING, ['id' => $member->id]);
        } else {
            $DB->insert_record('local_leadademy_list_member', (object) [
                'listid' => $listid, 'contactid' => $contactid, 'status' => self::PENDING,
            ]);
        }
        activity::add($contactid, 'listpending', ['list' => $DB->get_field('local_leadademy_list', 'name', ['id' => $listid]),
            'listid' => $listid]);
        return true;
    }

    /**
     * Subscribe a contact to every list they wait to confirm.
     *
     * @param int $contactid
     * @return int How many lists were confirmed.
     */
    public static function confirm_pending(int $contactid): int {
        $count = 0;
        foreach (self::for_contact($contactid) as $listid => $list) {
            if ($list->status === self::PENDING) {
                self::subscribe($contactid, $listid, true);
                $count++;
            }
        }
        return $count;
    }
}
