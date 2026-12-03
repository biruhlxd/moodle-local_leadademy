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
 * Contacts: create, find, change and delete them.
 *
 * A contact is not a Moodle user. It is linked to one (userid) when the person has an account.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class contacts {
    /** @var string[] Contact statuses, in the order they are offered. */
    public const STATUSES = ['subscriber', 'lead', 'customer', 'learner', 'archived'];
    /** @var string[] Fields a contact record can be given directly. */
    private const FIELDS = ['email', 'firstname', 'lastname', 'phone', 'status', 'source', 'companyid', 'ownerid', 'userid'];
    /** @var string The contact table. */
    private const TABLE = 'local_leadademy_contact';

    /**
     * An email address as contacts store it.
     *
     * @param string $email
     * @return string
     */
    public static function normalise_email(string $email): string {
        return \core_text::strtolower(trim($email));
    }

    /**
     * A contact by id.
     *
     * @param int $id
     * @param int $strictness MUST_EXIST or IGNORE_MISSING.
     * @return stdClass|null
     */
    public static function get(int $id, int $strictness = MUST_EXIST): ?stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id], '*', $strictness) ?: null;
    }

    /**
     * A contact by email address.
     *
     * @param string $email
     * @return stdClass|null
     */
    public static function get_by_email(string $email): ?stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['email' => self::normalise_email($email)]) ?: null;
    }

    /**
     * The contact linked to a Moodle user.
     *
     * @param int $userid
     * @return stdClass|null
     */
    public static function get_by_userid(int $userid): ?stdClass {
        global $DB;
        if (!$userid) {
            return null;
        }
        $records = $DB->get_records(self::TABLE, ['userid' => $userid], 'id', '*', 0, 1);
        return reset($records) ?: null;
    }

    /**
     * Create a contact.
     *
     * @param array|stdClass $data Contact fields; email is required.
     * @param string $activitytype Timeline entry to add, such as created or imported.
     * @return stdClass The new contact.
     */
    public static function create($data, string $activitytype = 'created'): stdClass {
        global $DB, $USER;
        $data = (array) $data;
        $record = new stdClass();
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $record->$field = $data[$field];
            }
        }
        $record->email = self::normalise_email($record->email ?? '');
        if (!validate_email($record->email)) {
            throw new \invalid_parameter_exception('Invalid email address');
        }
        if ($DB->record_exists(self::TABLE, ['email' => $record->email])) {
            throw new \moodle_exception('emailexists', 'local_leadademy');
        }
        $record->status = self::clean_status($record->status ?? 'lead');
        $record->timecreated = $record->timemodified = time();
        $record->usermodified = (int) ($USER->id ?? 0);
        $record->id = $DB->insert_record(self::TABLE, $record);
        activity::add($record->id, $activitytype, ['source' => $record->source ?? '']);
        return self::get($record->id);
    }

    /**
     * Change a contact.
     *
     * @param int $id
     * @param array|stdClass $data Contact fields to change.
     * @param bool $log Add an "updated" timeline entry when something changed.
     * @return stdClass The changed contact.
     */
    public static function update(int $id, $data, bool $log = true): stdClass {
        global $DB, $USER;
        $contact = self::get($id);
        $data = (array) $data;
        $changed = [];
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $value = $data[$field];
            if ($field === 'email') {
                $value = self::normalise_email($value);
                if (!validate_email($value)) {
                    throw new \invalid_parameter_exception('Invalid email address');
                }
                if ($value !== $contact->email && $DB->record_exists(self::TABLE, ['email' => $value])) {
                    throw new \moodle_exception('emailexists', 'local_leadademy');
                }
            } else if ($field === 'status') {
                $value = self::clean_status($value);
            }
            if ((string) $value !== (string) $contact->$field) {
                $contact->$field = $value;
                $changed[] = $field;
            }
        }
        if ($changed) {
            $contact->timemodified = time();
            $contact->usermodified = (int) ($USER->id ?? 0);
            $DB->update_record(self::TABLE, $contact);
            if ($log) {
                activity::add($id, 'updated', ['fields' => implode(', ', $changed)]);
            }
        }
        return $contact;
    }

    /**
     * Delete a contact and everything stored about them.
     *
     * @param int $id
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records('local_leadademy_contact_tag', ['contactid' => $id]);
        $DB->delete_records('local_leadademy_list_member', ['contactid' => $id]);
        $DB->delete_records('local_leadademy_activity', ['contactid' => $id]);
        $DB->delete_records('local_leadademy_consent', ['contactid' => $id]);
        $DB->delete_records('local_leadademy_form_submission', ['contactid' => $id]);
        $DB->delete_records_select(
            'local_leadademy_click',
            'sendid IN (SELECT id FROM {local_leadademy_campaign_send} WHERE contactid = ?)',
            [$id]
        );
        $DB->delete_records('local_leadademy_campaign_send', ['contactid' => $id]);
        $DB->delete_records('local_leadademy_automation_run', ['contactid' => $id]);
        foreach ($DB->get_fieldset_select('local_leadademy_deal', 'id', 'contactid = ?', [$id]) as $dealid) {
            deals::delete((int) $dealid);
        }
        $DB->delete_records('local_leadademy_task', ['contactid' => $id]);
        fields::delete_values(fields::CONTACT, $id);
        $DB->delete_records(self::TABLE, ['id' => $id]);
    }

    /**
     * A known status, or lead.
     *
     * @param string $status
     * @return string
     */
    public static function clean_status(string $status): string {
        return in_array($status, self::STATUSES, true) ? $status : 'lead';
    }

    /**
     * Statuses for a select menu.
     *
     * @return string[]
     */
    public static function status_options(): array {
        $options = [];
        foreach (self::STATUSES as $status) {
            $options[$status] = get_string('status_' . $status, 'local_leadademy');
        }
        return $options;
    }

    /**
     * The name of a contact for display, or their email when they have no name.
     *
     * @param stdClass $contact
     * @return string
     */
    public static function name(stdClass $contact): string {
        $name = trim($contact->firstname . ' ' . $contact->lastname);
        return $name === '' ? $contact->email : $name;
    }

    /**
     * Find contacts.
     *
     * @param array $filters q (text), status, tagid, listid, companyid, ownerid, segmentid.
     * @param int $page
     * @param int $perpage 0 for all.
     * @return array [contacts keyed by id, total count]
     */
    public static function search(array $filters, int $page = 0, int $perpage = 50): array {
        global $DB;
        [$where, $params] = self::where($filters);
        $total = $DB->count_records_sql("SELECT COUNT(1) FROM {" . self::TABLE . "} c WHERE $where", $params);
        $records = $DB->get_records_sql(
            "SELECT c.*, co.name AS companyname
               FROM {" . self::TABLE . "} c
          LEFT JOIN {local_leadademy_company} co ON co.id = c.companyid
              WHERE $where
           ORDER BY c.timecreated DESC, c.id DESC",
            $params,
            $perpage ? $page * $perpage : 0,
            $perpage
        );
        return [$records, $total];
    }

    /**
     * The WHERE clause for a search.
     *
     * @param array $filters
     * @return array [sql, params]
     */
    private static function where(array $filters): array {
        global $DB;
        $where = ['1 = 1'];
        $params = [];
        $q = trim($filters['q'] ?? '');
        if ($q !== '') {
            $like = [];
            foreach (['email', 'firstname', 'lastname', 'phone'] as $i => $field) {
                $like[] = $DB->sql_like('c.' . $field, ':q' . $i, false);
                $params['q' . $i] = '%' . $DB->sql_like_escape($q) . '%';
            }
            $like[] = $DB->sql_like($DB->sql_concat('c.firstname', "' '", 'c.lastname'), ':qfull', false);
            $params['qfull'] = '%' . $DB->sql_like_escape($q) . '%';
            $where[] = '(' . implode(' OR ', $like) . ')';
        }
        if (!empty($filters['status'])) {
            $where[] = 'c.status = :status';
            $params['status'] = $filters['status'];
        }
        foreach (['companyid', 'ownerid'] as $field) {
            if (!empty($filters[$field])) {
                $where[] = "c.$field = :$field";
                $params[$field] = (int) $filters[$field];
            }
        }
        if (!empty($filters['tagid'])) {
            $where[] = 'EXISTS (SELECT 1 FROM {local_leadademy_contact_tag} ct WHERE ct.contactid = c.id AND ct.tagid = :tagid)';
            $params['tagid'] = (int) $filters['tagid'];
        }
        if (!empty($filters['segmentid']) && ($segment = segments::get((int) $filters['segmentid'], IGNORE_MISSING))) {
            [$sql, $segmentparams] = segments::sql($segment);
            $where[] = $sql;
            $params += $segmentparams;
        }
        if (!empty($filters['listid'])) {
            $where[] = "EXISTS (SELECT 1 FROM {local_leadademy_list_member} lm
                                 WHERE lm.contactid = c.id AND lm.listid = :listid AND lm.status = :subscribed)";
            $params['listid'] = (int) $filters['listid'];
            $params['subscribed'] = lists::SUBSCRIBED;
        }
        [$where[], $accessparams] = access::sql('c');
        $params += $accessparams;
        return [implode(' AND ', $where), $params];
    }
}
