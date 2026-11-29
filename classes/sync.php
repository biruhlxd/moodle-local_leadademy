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
 * Keeps contacts and Moodle users together: links them by email and copies name and email changes.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sync {
    /**
     * Whether every Moodle user should have a contact.
     *
     * @return bool
     */
    public static function enabled(): bool {
        return (bool) get_config('local_leadademy', 'autosync');
    }

    /**
     * The contact of a Moodle user: the linked one, else one with the same email (which gets linked),
     * else a new one when $create is true.
     *
     * @param int $userid
     * @param bool $create
     * @return stdClass|null
     */
    public static function contact_for_user(int $userid, bool $create): ?stdClass {
        global $DB;
        if ($contact = contacts::get_by_userid($userid)) {
            return $contact;
        }
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
        if (!$user || isguestuser($user) || !validate_email($user->email)) {
            return null;
        }
        if ($contact = contacts::get_by_email($user->email)) {
            if ($contact->userid) {
                // Another account with the same email has it.
                return null;
            }
            $contact = contacts::update($contact->id, ['userid' => $userid], false);
            activity::add($contact->id, 'userlinked', ['username' => $user->username]);
            return $contact;
        }
        if (!$create || (!get_config('local_leadademy', 'syncstaff') && self::is_staff($userid))) {
            return null;
        }
        return contacts::create([
            'email' => $user->email,
            'firstname' => $user->firstname,
            'lastname' => $user->lastname,
            'phone' => $user->phone1 ?: $user->phone2,
            'status' => 'learner',
            'source' => 'moodle',
            'userid' => $userid,
        ], 'synced');
    }

    /**
     * Whether a user is staff: a site admin or someone with a role on the whole site (such as manager).
     *
     * @param int $userid
     * @return bool
     */
    public static function is_staff(int $userid): bool {
        global $DB;
        return is_siteadmin($userid) || $DB->record_exists(
            'role_assignments',
            ['userid' => $userid, 'contextid' => \context_system::instance()->id]
        );
    }

    /**
     * Copy a user's name and email to their contact after their profile changed.
     *
     * @param int $userid
     */
    public static function user_updated(int $userid): void {
        global $DB;
        $contact = self::contact_for_user($userid, self::enabled());
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
        if (!$contact || !$user) {
            return;
        }
        $data = ['firstname' => $user->firstname, 'lastname' => $user->lastname];
        $email = contacts::normalise_email($user->email);
        if (
            validate_email($email) && !$DB->record_exists_select(
                'local_leadademy_contact',
                'email = :email AND id <> :id',
                ['email' => $email, 'id' => $contact->id]
            )
        ) {
            $data['email'] = $email;
        }
        contacts::update($contact->id, $data, false);
    }

    /**
     * Unlink the contact of a deleted user; the contact stays as a lead or customer record.
     *
     * @param int $userid
     */
    public static function user_deleted(int $userid): void {
        global $DB;
        foreach ($DB->get_records('local_leadademy_contact', ['userid' => $userid], '', 'id') as $contact) {
            $DB->set_field('local_leadademy_contact', 'userid', 0, ['id' => $contact->id]);
            activity::add($contact->id, 'userunlinked');
        }
    }

    /**
     * Give users without a contact one, in batches.
     *
     * @param int $limit Most users to handle.
     * @param int $afterid Start after this user id.
     * @return int The last user id handled, 0 when there are no more.
     */
    public static function all_users(int $limit = 1000, int $afterid = 0): int {
        global $DB, $CFG;
        $users = $DB->get_records_sql(
            "SELECT u.id
               FROM {user} u
          LEFT JOIN {local_leadademy_contact} c ON c.userid = u.id
              WHERE c.id IS NULL AND u.deleted = 0 AND u.id <> :guest AND u.email <> '' AND u.id > :afterid
                AND NOT EXISTS (SELECT 1 FROM {local_leadademy_contact} c2
                                 WHERE c2.email = LOWER(u.email) AND c2.userid <> 0)
           ORDER BY u.id",
            ['guest' => $CFG->siteguest, 'afterid' => $afterid],
            0,
            $limit
        );
        $last = 0;
        foreach ($users as $user) {
            try {
                self::contact_for_user($user->id, true);
            } catch (\moodle_exception $e) {
                // A bad email or a race with another process; the next run tries again.
                debugging($e->getMessage(), DEBUG_DEVELOPER);
            }
            $last = (int) $user->id;
        }
        return count($users) < $limit ? 0 : $last;
    }
}
