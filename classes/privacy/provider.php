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

namespace local_leadademy\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_leadademy\activity;
use local_leadademy\consent;
use local_leadademy\contacts;
use local_leadademy\deals;
use local_leadademy\fields;
use local_leadademy\lists;
use local_leadademy\tags;

/**
 * Privacy provider.
 *
 * Covers the contact linked to a Moodle user. Contacts with no account are erased from their contact page.
 * Staff are named on contacts, companies and timeline entries they own or changed; on deletion those links are cleared.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * What the plugin stores.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_leadademy_contact', [
            'email' => 'privacy:metadata:contact:email',
            'firstname' => 'privacy:metadata:contact:firstname',
            'lastname' => 'privacy:metadata:contact:lastname',
            'phone' => 'privacy:metadata:contact:phone',
            'status' => 'privacy:metadata:contact:status',
            'source' => 'privacy:metadata:contact:source',
            'userid' => 'privacy:metadata:contact:userid',
            'ownerid' => 'privacy:metadata:contact:ownerid',
            'usermodified' => 'privacy:metadata:contact:usermodified',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:contact');
        $collection->add_database_table('local_leadademy_company', [
            'ownerid' => 'privacy:metadata:company:ownerid',
        ], 'privacy:metadata:company');
        $collection->add_database_table('local_leadademy_fieldvalue', [
            'value' => 'privacy:metadata:fieldvalue:value',
        ], 'privacy:metadata:fieldvalue');
        $collection->add_database_table('local_leadademy_contact_tag', [
            'tagid' => 'privacy:metadata:contact_tag:tagid',
        ], 'privacy:metadata:contact_tag');
        $collection->add_database_table('local_leadademy_list_member', [
            'status' => 'privacy:metadata:list_member:status',
            'timesubscribed' => 'privacy:metadata:list_member:timesubscribed',
            'timeunsubscribed' => 'privacy:metadata:list_member:timeunsubscribed',
        ], 'privacy:metadata:list_member');
        $collection->add_database_table('local_leadademy_activity', [
            'type' => 'privacy:metadata:activity:type',
            'data' => 'privacy:metadata:activity:data',
            'userid' => 'privacy:metadata:activity:userid',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:activity');
        $collection->add_database_table('local_leadademy_consent', [
            'status' => 'privacy:metadata:consent:status',
            'source' => 'privacy:metadata:consent:source',
            'ip' => 'privacy:metadata:consent:ip',
            'wording' => 'privacy:metadata:consent:wording',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:consent');
        $collection->add_database_table('local_leadademy_form_submission', [
            'data' => 'privacy:metadata:form_submission:data',
            'ip' => 'privacy:metadata:form_submission:ip',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:form_submission');
        $collection->add_database_table('local_leadademy_campaign_send', [
            'status' => 'privacy:metadata:campaign_send:status',
            'timesent' => 'privacy:metadata:campaign_send:timesent',
            'timeopened' => 'privacy:metadata:campaign_send:timeopened',
            'timeclicked' => 'privacy:metadata:campaign_send:timeclicked',
        ], 'privacy:metadata:campaign_send');
        $collection->add_database_table('local_leadademy_click', [
            'url' => 'privacy:metadata:click:url',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:click');
        $collection->add_database_table('local_leadademy_campaign', [
            'usermodified' => 'privacy:metadata:campaign:usermodified',
        ], 'privacy:metadata:campaign');
        $collection->add_database_table('local_leadademy_automation_run', [
            'automationid' => 'privacy:metadata:automation_run:automationid',
            'status' => 'privacy:metadata:automation_run:status',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:automation_run');
        $collection->add_database_table('local_leadademy_automation', [
            'usermodified' => 'privacy:metadata:automation:usermodified',
        ], 'privacy:metadata:automation');
        $collection->add_database_table('local_leadademy_deal', [
            'name' => 'privacy:metadata:deal:name',
            'contactid' => 'privacy:metadata:deal:contactid',
            'value' => 'privacy:metadata:deal:value',
            'status' => 'privacy:metadata:deal:status',
            'ownerid' => 'privacy:metadata:deal:ownerid',
            'usermodified' => 'privacy:metadata:deal:usermodified',
        ], 'privacy:metadata:deal');
        $collection->add_database_table('local_leadademy_task', [
            'title' => 'privacy:metadata:task:title',
            'notes' => 'privacy:metadata:task:notes',
            'contactid' => 'privacy:metadata:task:contactid',
            'assigneeid' => 'privacy:metadata:task:assigneeid',
            'duedate' => 'privacy:metadata:task:duedate',
            'usermodified' => 'privacy:metadata:task:usermodified',
        ], 'privacy:metadata:task');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * SQL that finds whether a user appears anywhere, with :u1 to :u9 as the user id.
     *
     * @return string
     */
    private static function user_exists_sql(): string {
        return "EXISTS (SELECT 1 FROM {local_leadademy_contact} WHERE userid = :u1 OR ownerid = :u2 OR usermodified = :u3)
             OR EXISTS (SELECT 1 FROM {local_leadademy_company} WHERE ownerid = :u4)
             OR EXISTS (SELECT 1 FROM {local_leadademy_activity} WHERE userid = :u5)
             OR EXISTS (SELECT 1 FROM {local_leadademy_campaign} WHERE usermodified = :u6)
             OR EXISTS (SELECT 1 FROM {local_leadademy_deal} WHERE ownerid = :u7 OR usermodified = :u8)
             OR EXISTS (SELECT 1 FROM {local_leadademy_task} WHERE assigneeid = :u9 OR usermodified = :u10)";
    }

    /**
     * Contexts with data of a user: the system context.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT id FROM {context} WHERE contextlevel = :level AND (" . self::user_exists_sql() . ")",
            ['level' => CONTEXT_SYSTEM] + array_fill_keys(['u1', 'u2', 'u3', 'u4', 'u5', 'u6', 'u7', 'u8', 'u9', 'u10'], $userid)
        );
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        foreach (['userid', 'ownerid', 'usermodified'] as $field) {
            $userlist->add_from_sql($field, "SELECT $field FROM {local_leadademy_contact} WHERE $field <> 0", []);
        }
        $userlist->add_from_sql('ownerid', "SELECT ownerid FROM {local_leadademy_company} WHERE ownerid <> 0", []);
        $userlist->add_from_sql('userid', "SELECT userid FROM {local_leadademy_activity} WHERE userid <> 0", []);
        $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {local_leadademy_campaign} WHERE usermodified <> 0", []);
        $stafffields = [
            'local_leadademy_deal' => ['ownerid', 'usermodified'],
            'local_leadademy_task' => ['assigneeid', 'usermodified'],
        ];
        foreach ($stafffields as $table => $fields) {
            foreach ($fields as $field) {
                $userlist->add_from_sql($field, "SELECT $field FROM {" . $table . "} WHERE $field <> 0", []);
            }
        }
    }

    /**
     * Export the contact of a user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $context = \context_system::instance();
        if (!in_array($context->id, $contextlist->get_contextids())) {
            return;
        }
        $userid = (int) $contextlist->get_user()->id;
        $subcontext = [get_string('pluginname', 'local_leadademy')];
        foreach ($DB->get_records('local_leadademy_contact', ['userid' => $userid]) as $contact) {
            $definitions = [];
            foreach (fields::definitions(fields::CONTACT) as $field) {
                $definitions[$field->shortname] = $field;
            }
            $fieldvalues = [];
            foreach (fields::values(fields::CONTACT, $contact->id) as $shortname => $value) {
                $fieldvalues[$shortname] = isset($definitions[$shortname])
                    ? fields::display($definitions[$shortname], $value) : $value;
            }
            $timeline = [];
            foreach (activity::for_contact($contact->id, 0) as $entry) {
                $timeline[] = ['time' => transform::datetime($entry->timecreated), 'entry' => activity::describe($entry)];
            }
            $memberships = [];
            foreach (lists::for_contact($contact->id) as $list) {
                $memberships[] = [
                    'list' => $list->name,
                    'status' => $list->status,
                    'timesubscribed' => $list->timesubscribed ? transform::datetime($list->timesubscribed) : '',
                    'timeunsubscribed' => $list->timeunsubscribed ? transform::datetime($list->timeunsubscribed) : '',
                ];
            }
            $consents = [];
            foreach (consent::history($contact->id) as $row) {
                $consents[] = ['status' => $row->status, 'source' => $row->source, 'wording' => $row->wording,
                    'time' => transform::datetime($row->timecreated)];
            }
            $submissions = [];
            foreach ($DB->get_records('local_leadademy_form_submission', ['contactid' => $contact->id], 'id') as $row) {
                $submissions[] = ['form' => (string) $DB->get_field('local_leadademy_form', 'name', ['id' => $row->formid]),
                    'data' => (array) json_decode((string) $row->data, true), 'time' => transform::datetime($row->timecreated)];
            }
            $emails = [];
            $sql = "SELECT s.*, ca.name FROM {local_leadademy_campaign_send} s
                      JOIN {local_leadademy_campaign} ca ON ca.id = s.campaignid
                     WHERE s.contactid = ? ORDER BY s.id";
            foreach ($DB->get_records_sql($sql, [$contact->id]) as $row) {
                $emails[] = ['campaign' => $row->name, 'status' => $row->status,
                    'sent' => $row->timesent ? transform::datetime($row->timesent) : '',
                    'opened' => $row->timeopened ? transform::datetime($row->timeopened) : '',
                    'clicked' => $row->timeclicked ? transform::datetime($row->timeclicked) : '',
                    'links' => $DB->get_fieldset_select('local_leadademy_click', 'url', 'sendid = ?', [$row->id])];
            }
            $dealrows = [];
            foreach (deals::for_contact((int) $contact->id, true) as $row) {
                $dealrows[] = ['name' => $row->name, 'stage' => $row->stagename, 'status' => $row->status,
                    'value' => $row->value . ' ' . $row->currency, 'created' => transform::datetime($row->timecreated)];
            }
            $taskrows = [];
            foreach ($DB->get_records('local_leadademy_task', ['contactid' => $contact->id], 'id') as $row) {
                $taskrows[] = ['title' => $row->title, 'type' => $row->type, 'notes' => $row->notes,
                    'due' => $row->duedate ? transform::datetime($row->duedate) : '',
                    'done' => $row->timedone ? transform::datetime($row->timedone) : ''];
            }
            writer::with_context($context)->export_data(array_merge($subcontext, [$contact->email]), (object) [
                'email' => $contact->email,
                'firstname' => $contact->firstname,
                'lastname' => $contact->lastname,
                'phone' => $contact->phone,
                'status' => $contact->status,
                'source' => $contact->source,
                'timecreated' => transform::datetime($contact->timecreated),
                'customfields' => $fieldvalues,
                'tags' => array_values(tags::for_contact($contact->id)),
                'lists' => $memberships,
                'timeline' => $timeline,
                'consent' => $consents,
                'formsubmissions' => $submissions,
                'campaignemails' => $emails,
                'deals' => $dealrows,
                'tasks' => $taskrows,
                'automations' => array_values(array_map(fn($row) => ['automation' => $row->name, 'status' => $row->status,
                    'entered' => transform::datetime($row->timecreated)], $DB->get_records_sql(
                        "SELECT r.id, r.status, r.timecreated, a.name FROM {local_leadademy_automation_run} r
                           JOIN {local_leadademy_automation} a ON a.id = r.automationid
                          WHERE r.contactid = ? ORDER BY r.id",
                        [$contact->id]
                    ))),
            ]);
        }
    }

    /**
     * Delete the data of all users in a context: the contacts linked to users, and staff links.
     *
     * Contacts without an account are not user data in Moodle's sense and stay.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        foreach ($DB->get_fieldset_select('local_leadademy_contact', 'id', 'userid <> 0') as $id) {
            contacts::delete((int) $id);
        }
        $DB->set_field_select('local_leadademy_contact', 'ownerid', 0, 'ownerid <> 0');
        $DB->set_field_select('local_leadademy_contact', 'usermodified', 0, 'usermodified <> 0');
        $DB->set_field_select('local_leadademy_company', 'ownerid', 0, 'ownerid <> 0');
        $DB->set_field_select('local_leadademy_activity', 'userid', 0, 'userid <> 0');
        $DB->set_field_select('local_leadademy_campaign', 'usermodified', 0, 'usermodified <> 0');
    }

    /**
     * Delete the data of one user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (in_array(\context_system::instance()->id, $contextlist->get_contextids())) {
            self::delete_user((int) $contextlist->get_user()->id);
        }
    }

    /**
     * Delete the data of several users in a context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            self::delete_user((int) $userid);
        }
    }

    /**
     * Delete a user's contact and clear their staff links.
     *
     * @param int $userid
     */
    private static function delete_user(int $userid): void {
        global $DB;
        foreach ($DB->get_fieldset_select('local_leadademy_contact', 'id', 'userid = ?', [$userid]) as $id) {
            contacts::delete((int) $id);
        }
        $DB->set_field('local_leadademy_contact', 'ownerid', 0, ['ownerid' => $userid]);
        $DB->set_field('local_leadademy_contact', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('local_leadademy_company', 'ownerid', 0, ['ownerid' => $userid]);
        $DB->set_field('local_leadademy_activity', 'userid', 0, ['userid' => $userid]);
        $DB->set_field('local_leadademy_campaign', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('local_leadademy_deal', 'ownerid', 0, ['ownerid' => $userid]);
        $DB->set_field('local_leadademy_deal', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('local_leadademy_task', 'assigneeid', 0, ['assigneeid' => $userid]);
        $DB->set_field('local_leadademy_task', 'usermodified', 0, ['usermodified' => $userid]);
    }
}
