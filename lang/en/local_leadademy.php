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

/**
 * English strings for local_leadademy.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activity_activitycompleted'] = 'Completed "{$a->activity}" in {$a->course}';
$string['activity_badgeawarded'] = 'Was awarded the badge "{$a->badge}"';
$string['activity_coursecompleted'] = 'Completed the course {$a->course}';
$string['activity_created'] = 'Contact added';
$string['activity_enrolled'] = 'Enrolled in {$a->course}';
$string['activity_imported'] = 'Contact imported from a file';
$string['activity_listjoined'] = 'Joined the list "{$a->list}"';
$string['activity_listleft'] = 'Left the list "{$a->list}"';
$string['activity_synced'] = 'Contact created from their Moodle account';
$string['activity_tagadded'] = 'Tagged "{$a->tag}"';
$string['activity_tagremoved'] = 'Tag "{$a->tag}" removed';
$string['activity_unenrolled'] = 'Unenrolled from {$a->course}';
$string['activity_updated'] = 'Changed: {$a->fields}';
$string['activity_userlinked'] = 'Linked to the Moodle account {$a->username}';
$string['activity_userunlinked'] = 'Moodle account deleted; contact kept';
$string['addcompany'] = 'Add company';
$string['addcontact'] = 'Add contact';
$string['added'] = 'Added';
$string['addfield'] = 'Add field';
$string['addlist'] = 'Add list';
$string['addlistx'] = 'Add to list "{$a}"';
$string['addnote'] = 'Add note';
$string['addtag'] = 'Tag every contact with';
$string['addtagx'] = 'Tag "{$a}"';
$string['addtolist'] = 'Add every contact to list';
$string['allcompanies'] = 'All companies';
$string['alllists'] = 'All lists';
$string['allstatuses'] = 'All statuses';
$string['alltags'] = 'All tags';
$string['autosync'] = 'Every Moodle user is a contact';
$string['autosync_desc'] = 'Create a contact for each Moodle user, now and when accounts are created. When off, a user only gets linked to a contact that has the same email address.';
$string['bulkdone'] = 'Done for {$a} contacts.';
$string['choices'] = 'Choices';
$string['choices_help'] = 'One choice per line.';
$string['companies'] = 'Companies';
$string['company'] = 'Company';
$string['contactcount'] = '{$a} contacts';
$string['contactdeleted'] = 'Contact deleted.';
$string['contacts'] = 'Contacts';
$string['csvfile'] = 'CSV file';
$string['csvfile_help'] = 'The first row must hold the column names. Only the email column is required. Tags are separated by semicolons. Dates can be written as 2026-11-29.';
$string['customfields'] = 'More fields';
$string['datatype'] = 'Type';
$string['datatype_checkbox'] = 'Checkbox';
$string['datatype_date'] = 'Date';
$string['datatype_number'] = 'Number';
$string['datatype_select'] = 'Menu';
$string['datatype_text'] = 'Text';
$string['defaultstatus'] = 'Status of new contacts without one';
$string['deletecompanyconfirm'] = 'Delete the company "{$a}"? Its contacts stay, without a company.';
$string['deletecontactconfirm'] = 'Delete {$a} and everything stored about them? This cannot be undone.';
$string['deletecontactsconfirm'] = 'Delete {$a} contacts and everything stored about them? This cannot be undone.';
$string['deletefieldconfirm'] = 'Delete the field "{$a}" and its values?';
$string['deletelistconfirm'] = 'Delete the list "{$a}"? Contacts stay; only the list and its members are removed.';
$string['deletetagconfirm'] = 'Remove the tag "{$a}" from every contact?';
$string['domain'] = 'Website domain';
$string['duplicates'] = 'Contacts that already exist';
$string['duplicates_skip'] = 'Leave them as they are';
$string['duplicates_update'] = 'Update them with the file';
$string['editcompany'] = 'Edit company';
$string['editcontact'] = 'Edit contact';
$string['editfield'] = 'Edit field';
$string['editlist'] = 'Edit list';
$string['emailexists'] = 'Another contact has this email address.';
$string['exportcsv'] = 'Export to CSV';
$string['fieldfor'] = 'Field of';
$string['filter_companyid'] = 'Company';
$string['filter_listid'] = 'List';
$string['filter_status'] = 'Status';
$string['filter_tagid'] = 'Tag';
$string['importbademail'] = 'Not a valid email address: {$a}';
$string['importbadstatus'] = 'Unknown status: {$a}';
$string['importbadvalue'] = 'Not a valid value for {$a->field}: {$a->value}';
$string['importcolumns'] = 'Columns that are read: {$a}. Other columns are ignored.';
$string['importconsent'] = 'These people agreed to hear from us, or we have another lawful reason to keep their details.';
$string['importerror'] = 'The file could not be read: {$a}';
$string['importerrors'] = '{$a} rows were not imported:';
$string['importline'] = 'Row {$a}';
$string['importnoemail'] = 'The file has no email column.';
$string['importresult'] = 'Import finished: {$a->created} created, {$a->updated} updated, {$a->skipped} left as they were.';
$string['leadademy:export'] = 'Export contacts';
$string['leadademy:managecontacts'] = 'Add, change and delete contacts, companies, lists and tags';
$string['leadademy:managesettings'] = 'Manage Leadademy settings and custom fields';
$string['leadademy:view'] = 'See contacts and companies';
$string['linkedto'] = 'Moodle account: {$a}';
$string['lists'] = 'Lists';
$string['lists_help'] = 'Taking a contact off a list here records them as unsubscribed. Imports do not add them back.';
$string['liststatus_pending'] = 'Waiting to confirm';
$string['liststatus_subscribed'] = 'Subscribed';
$string['liststatus_unsubscribed'] = 'Unsubscribed';
$string['moodleaccount'] = 'Moodle account';
$string['noaccount'] = 'No Moodle account yet.';
$string['noactivity'] = 'Nothing has happened yet.';
$string['nocompanies'] = 'No companies yet.';
$string['nocontacts'] = 'No contacts found.';
$string['nocourses'] = 'Not enrolled in any course.';
$string['nofields'] = 'No fields yet.';
$string['nolists'] = 'Not on any list.';
$string['nolistsyet'] = 'No lists yet.';
$string['notags'] = 'No tags yet. Tags are created when you add them to a contact.';
$string['nothingselected'] = 'Select at least one contact.';
$string['owner'] = 'Owner';
$string['pluginname'] = 'Leadademy';
$string['privacy:metadata:activity'] = 'The timeline of each contact.';
$string['privacy:metadata:activity:data'] = 'What happened, such as the course completed or the text of a note.';
$string['privacy:metadata:activity:type'] = 'The kind of entry.';
$string['privacy:metadata:activity:userid'] = 'The user who made the entry.';
$string['privacy:metadata:company'] = 'Companies that contacts work for.';
$string['privacy:metadata:company:ownerid'] = 'The staff user who looks after the company.';
$string['privacy:metadata:contact'] = 'People the site deals with, linked to their Moodle account when they have one.';
$string['privacy:metadata:contact:email'] = 'Email address.';
$string['privacy:metadata:contact:firstname'] = 'First name.';
$string['privacy:metadata:contact:lastname'] = 'Last name.';
$string['privacy:metadata:contact:ownerid'] = 'The staff user who looks after the contact.';
$string['privacy:metadata:contact:phone'] = 'Phone number.';
$string['privacy:metadata:contact:source'] = 'Where the contact came from.';
$string['privacy:metadata:contact:status'] = 'Status, such as lead or customer.';
$string['privacy:metadata:contact:userid'] = 'The linked Moodle account.';
$string['privacy:metadata:contact:usermodified'] = 'The user who last changed the contact.';
$string['privacy:metadata:contact_tag'] = 'Tags on each contact.';
$string['privacy:metadata:contact_tag:tagid'] = 'The tag.';
$string['privacy:metadata:fieldvalue'] = 'Values of custom fields of contacts.';
$string['privacy:metadata:fieldvalue:value'] = 'The value.';
$string['privacy:metadata:list_member'] = 'Which lists each contact is on.';
$string['privacy:metadata:list_member:status'] = 'Subscribed, unsubscribed or waiting to confirm.';
$string['privacy:metadata:list_member:timesubscribed'] = 'When the contact joined the list.';
$string['privacy:metadata:list_member:timeunsubscribed'] = 'When the contact left the list.';
$string['privacy:metadata:timecreated'] = 'When it was added.';
$string['searchcompanies'] = 'Search companies';
$string['searchcontacts'] = 'Search name, email or phone';
$string['settings'] = 'Settings';
$string['shortname'] = 'Short name';
$string['shortname_help'] = 'Used as the column name in imports and exports. Letters, numbers, - and _ only. It cannot be changed later.';
$string['shortnametaken'] = 'This short name is used already.';
$string['source'] = 'Source';
$string['status'] = 'Status';
$string['status_archived'] = 'Archived';
$string['status_customer'] = 'Customer';
$string['status_lead'] = 'Lead';
$string['status_learner'] = 'Learner';
$string['status_subscriber'] = 'Subscriber';
$string['tab_companies'] = 'Companies';
$string['tab_contacts'] = 'Contacts';
$string['tab_fields'] = 'Fields';
$string['tab_import'] = 'Import';
$string['tab_lists'] = 'Lists and tags';
$string['tags'] = 'Tags';
$string['task_syncusers'] = 'Create contacts for Moodle users';
$string['timeline'] = 'Timeline';
$string['unsubscribe'] = 'Unsubscribe';
$string['withselected'] = 'With selected contacts...';
