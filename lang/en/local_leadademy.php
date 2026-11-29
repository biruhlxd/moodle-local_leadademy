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
$string['activity_consentgranted'] = 'Agreed to receive emails ({$a->source})';
$string['activity_consentwithdrawn'] = 'No longer wants emails ({$a->source})';
$string['activity_coursecompleted'] = 'Completed the course {$a->course}';
$string['activity_created'] = 'Contact added';
$string['activity_enrolled'] = 'Enrolled in {$a->course}';
$string['activity_formsubmitted'] = 'Filled in the form "{$a->form}"';
$string['activity_imported'] = 'Contact imported from a file';
$string['activity_listjoined'] = 'Joined the list "{$a->list}"';
$string['activity_listleft'] = 'Left the list "{$a->list}"';
$string['activity_listpending'] = 'Asked to join the list "{$a->list}"; waiting to confirm';
$string['activity_synced'] = 'Contact created from their Moodle account';
$string['activity_tagadded'] = 'Tagged "{$a->tag}"';
$string['activity_tagremoved'] = 'Tag "{$a->tag}" removed';
$string['activity_unenrolled'] = 'Unenrolled from {$a->course}';
$string['activity_updated'] = 'Changed: {$a->fields}';
$string['activity_userlinked'] = 'Linked to the Moodle account {$a->username}';
$string['activity_userunlinked'] = 'Moodle account deleted; contact kept';
$string['addcompany'] = 'Add company';
$string['addconditions'] = 'Add 2 more conditions';
$string['addcontact'] = 'Add contact';
$string['added'] = 'Added';
$string['addfield'] = 'Add field';
$string['addform'] = 'Add form';
$string['addlist'] = 'Add list';
$string['addlistx'] = 'Add to list "{$a}"';
$string['addnote'] = 'Add note';
$string['addsegment'] = 'Add segment';
$string['addtag'] = 'Tag every contact with';
$string['addtagx'] = 'Tag "{$a}"';
$string['addtolist'] = 'Add every contact to list';
$string['allcompanies'] = 'All companies';
$string['alllists'] = 'All lists';
$string['allsegments'] = 'All contacts';
$string['allstatuses'] = 'All statuses';
$string['alltags'] = 'All tags';
$string['autosync'] = 'Every Moodle user is a contact';
$string['autosync_desc'] = 'Create a contact for each Moodle user, now and when accounts are created. When off, a user only gets linked to a contact that has the same email address.';
$string['bulkdone'] = 'Done for {$a} contacts.';
$string['choices'] = 'Choices';
$string['choices_help'] = 'One choice per line.';
$string['companies'] = 'Companies';
$string['company'] = 'Company';
$string['cond_account'] = 'Has a Moodle account';
$string['cond_added'] = 'Added in the last [value] days';
$string['cond_cohort'] = 'In cohort {$a}';
$string['cond_company'] = 'Works for {$a}';
$string['cond_completed'] = 'Completed {$a}';
$string['cond_consent'] = 'Agreed to receive emails';
$string['cond_enrolled'] = 'Enrolled in {$a}';
$string['cond_field'] = '{$a} is [value] (empty value: has any value)';
$string['cond_group_company'] = 'Companies';
$string['cond_group_list'] = 'Lists';
$string['cond_group_moodle'] = 'Moodle';
$string['cond_group_tag'] = 'Tags';
$string['cond_inactive'] = 'Not logged in for [value] days';
$string['cond_list'] = 'Subscribed to {$a}';
$string['cond_status'] = 'Status is {$a}';
$string['cond_tag'] = 'Tagged {$a}';
$string['condis'] = 'Is';
$string['condisnot'] = 'Is not';
$string['condition'] = 'Condition';
$string['condnot'] = 'Is or is not';
$string['condvalue'] = 'Value';
$string['condvalue_help'] = 'Conditions marked [value] use the value box: a number of days, or the text a field must have.';
$string['confirmalready'] = 'Your subscription is already confirmed. Thank you.';
$string['confirmdone'] = 'Thank you, your subscription is confirmed.';
$string['confirmemail_body'] = 'Hello {$a->name},

Please confirm that you want to receive emails from {$a->site} by opening this link:

{$a->link}

If you did not sign up, ignore this email and you will not hear from us.';
$string['confirmemail_subject'] = 'Please confirm your subscription to {$a->site}';
$string['confirmtitle'] = 'Confirm your subscription';
$string['consent'] = 'Consent to emails';
$string['consent_granted'] = 'Agreed on {$a->time} ({$a->source}).';
$string['consent_withdrawn'] = 'Withdrew on {$a->time} ({$a->source}).';
$string['consentnone'] = 'No consent recorded.';
$string['consenttext'] = 'Consent checkbox';
$string['consenttext_default'] = 'I agree to receive emails about courses and news. I can unsubscribe at any time.';
$string['consenttext_help'] = 'The person must tick this box to send the form. The exact text is kept with their consent. Leave it empty for no checkbox.';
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
$string['deleteformconfirm'] = 'Delete the form "{$a}" and its submissions? Contacts it created stay.';
$string['deletelistconfirm'] = 'Delete the list "{$a}"? Contacts stay; only the list and its members are removed.';
$string['deletesegmentconfirm'] = 'Delete the segment "{$a}"? Contacts stay.';
$string['deletetagconfirm'] = 'Remove the tag "{$a}" from every contact?';
$string['domain'] = 'Website domain';
$string['doubleoptin'] = 'Ask people to confirm by email';
$string['doubleoptin_help'] = 'People join the lists only after clicking the link in a confirmation email (double opt-in). Recommended, and required in some countries.';
$string['duplicates'] = 'Contacts that already exist';
$string['duplicates_skip'] = 'Leave them as they are';
$string['duplicates_update'] = 'Update them with the file';
$string['editcompany'] = 'Edit company';
$string['editcontact'] = 'Edit contact';
$string['editfield'] = 'Edit field';
$string['editform'] = 'Edit form';
$string['editlist'] = 'Edit list';
$string['editsegment'] = 'Edit segment';
$string['emailexists'] = 'Another contact has this email address.';
$string['exportcsv'] = 'Export to CSV';
$string['fieldfor'] = 'Field of';
$string['filter_companyid'] = 'Company';
$string['filter_listid'] = 'List';
$string['filter_segmentid'] = 'Segment';
$string['filter_status'] = 'Status';
$string['filter_tagid'] = 'Tag';
$string['formafter'] = 'After sending';
$string['formask'] = 'Ask';
$string['formcheckemail'] = 'We sent you an email: open the link in it to confirm.';
$string['formemailalways'] = 'Always asked and required';
$string['formembed'] = 'Or put it on any page of your website with this code:';
$string['formembed_note'] = 'Some browsers block forms inside a page from another website. If people see an error, link to the form instead.';
$string['formenabled'] = 'Form is open';
$string['formfields'] = 'Fields';
$string['formintro'] = 'Text above the form';
$string['formlink'] = 'Link to the form:';
$string['formlists'] = 'Add people to these lists';
$string['formoff'] = 'This form is closed: visitors see a notice instead.';
$string['formoffshort'] = 'Closed';
$string['formon'] = 'Open';
$string['formratelimited'] = 'Too many forms were sent from your connection. Please try again later.';
$string['formsubmit'] = 'Sign up';
$string['formtags'] = 'Tag people with';
$string['formtags_help'] = 'Separate tags with semicolons.';
$string['formthanks'] = 'Thank you for signing up.';
$string['formunavailable'] = 'This form is not available.';
$string['formwebsite'] = 'Leave this field empty';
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
$string['linkinvalid'] = 'This link is not valid. It may be incomplete; try copying the whole link from the email.';
$string['lists'] = 'Lists';
$string['lists_help'] = 'Taking a contact off a list here records them as unsubscribed. Imports do not add them back.';
$string['liststatus_pending'] = 'Waiting to confirm';
$string['liststatus_subscribed'] = 'Subscribed';
$string['liststatus_unsubscribed'] = 'Unsubscribed';
$string['matchall'] = 'All conditions';
$string['matchany'] = 'Any condition';
$string['matchtype'] = 'Contacts must match';
$string['moodleaccount'] = 'Moodle account';
$string['noaccount'] = 'No Moodle account yet.';
$string['noactivity'] = 'Nothing has happened yet.';
$string['nocompanies'] = 'No companies yet.';
$string['nocontacts'] = 'No contacts found.';
$string['nocourses'] = 'Not enrolled in any course.';
$string['nofields'] = 'No fields yet.';
$string['noforms'] = 'No forms yet.';
$string['nolists'] = 'Not on any list.';
$string['nolistsyet'] = 'No lists yet.';
$string['nosegments'] = 'No segments yet.';
$string['notags'] = 'No tags yet. Tags are created when you add them to a contact.';
$string['nothingselected'] = 'Select at least one contact.';
$string['owner'] = 'Owner';
$string['pluginname'] = 'Leadademy';
$string['prefsfor'] = 'Email preferences for {$a}.';
$string['prefslink'] = 'Manage your email preferences';
$string['prefslinkstaff'] = 'Open the contact\'s preference page';
$string['prefslists'] = 'Lists';
$string['prefsnone'] = 'You will not receive marketing emails from us.';
$string['prefssaved'] = 'Your preferences are saved.';
$string['prefstitle'] = 'Email preferences';
$string['privacy:metadata:activity'] = 'The timeline of each contact.';
$string['privacy:metadata:activity:data'] = 'What happened, such as the course completed or the text of a note.';
$string['privacy:metadata:activity:type'] = 'The kind of entry.';
$string['privacy:metadata:activity:userid'] = 'The user who made the entry.';
$string['privacy:metadata:company'] = 'Companies that contacts work for.';
$string['privacy:metadata:company:ownerid'] = 'The staff user who looks after the company.';
$string['privacy:metadata:consent'] = 'History of consent to marketing emails.';
$string['privacy:metadata:consent:ip'] = 'The IP address consent was given or withdrawn from.';
$string['privacy:metadata:consent:source'] = 'How consent was given or withdrawn, such as a form or the preference page.';
$string['privacy:metadata:consent:status'] = 'Granted or withdrawn.';
$string['privacy:metadata:consent:wording'] = 'The text the person agreed to.';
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
$string['privacy:metadata:form_submission'] = 'What a person sent through a signup form.';
$string['privacy:metadata:form_submission:data'] = 'The values sent.';
$string['privacy:metadata:form_submission:ip'] = 'The IP address the form was sent from.';
$string['privacy:metadata:list_member'] = 'Which lists each contact is on.';
$string['privacy:metadata:list_member:status'] = 'Subscribed, unsubscribed or waiting to confirm.';
$string['privacy:metadata:list_member:timesubscribed'] = 'When the contact joined the list.';
$string['privacy:metadata:list_member:timeunsubscribed'] = 'When the contact left the list.';
$string['privacy:metadata:timecreated'] = 'When it was added.';
$string['redirecturl'] = 'Go to this page after sending';
$string['redirecturl_help'] = 'Leave empty to show the thank-you text. Not used when the form is embedded in another page.';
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
$string['submissions'] = 'Submissions';
$string['tab_companies'] = 'Companies';
$string['tab_contacts'] = 'Contacts';
$string['tab_fields'] = 'Fields';
$string['tab_forms'] = 'Forms';
$string['tab_import'] = 'Import';
$string['tab_lists'] = 'Lists and tags';
$string['tab_segments'] = 'Segments';
$string['tags'] = 'Tags';
$string['task_syncusers'] = 'Create contacts for Moodle users';
$string['thankyou'] = 'Thank-you text';
$string['timeline'] = 'Timeline';
$string['unsubscribe'] = 'Unsubscribe';
$string['unsubscribeall'] = 'Unsubscribe from all';
$string['withselected'] = 'With selected contacts...';
