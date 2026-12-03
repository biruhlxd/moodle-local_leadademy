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
 * Add or edit a contact.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\access;
use local_leadademy\contacts;
use local_leadademy\fields;
use local_leadademy\form\contact_form;
use local_leadademy\lists;
use local_leadademy\output\page;
use local_leadademy\tags;

$id = optional_param('id', 0, PARAM_INT);

page::setup(
    'edit',
    'managecontacts',
    $id ? ['id' => $id] : [],
    get_string($id ? 'editcontact' : 'addcontact', 'local_leadademy')
);
$contact = $id ? contacts::get($id) : null;
access::require($contact);
$returnurl = $id ? new moodle_url('/local/leadademy/contact.php', ['id' => $id]) : new moodle_url('/local/leadademy/index.php');
$PAGE->navbar->add(get_string('tab_contacts', 'local_leadademy'), new moodle_url('/local/leadademy/index.php'));
$PAGE->navbar->add(get_string($id ? 'editcontact' : 'addcontact', 'local_leadademy'));

$form = new contact_form($PAGE->url);
if ($contact) {
    $subscribed = array_keys(array_filter(lists::for_contact($id), fn($l) => $l->status === lists::SUBSCRIBED));
    $form->set_data((array) $contact + [
        'tags' => array_values(tags::for_contact($id)),
        'lists' => $subscribed,
    ] + fields::form_defaults(fields::CONTACT, $id));
} else {
    $form->set_data(['ownerid' => $USER->id]);
}

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $values = [
        'email' => $data->email,
        'firstname' => $data->firstname,
        'lastname' => $data->lastname,
        'phone' => $data->phone,
        'status' => $data->status,
        'companyid' => (int) $data->companyid,
        'ownerid' => (int) $data->ownerid,
    ];
    if ($contact) {
        contacts::update($id, $values);
    } else {
        $id = contacts::create($values + ['source' => 'manual'])->id;
    }
    fields::save_values(fields::CONTACT, $id, fields::from_form(fields::CONTACT, $data));
    tags::set_for_contact($id, $data->tags ?? []);
    lists::set_for_contact($id, $data->lists ?? []);
    redirect(
        new moodle_url('/local/leadademy/contact.php', ['id' => $id]),
        get_string('changessaved'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo page::header('index');
echo $OUTPUT->heading(get_string($contact ? 'editcontact' : 'addcontact', 'local_leadademy'), 2);
$form->display();
echo $OUTPUT->footer();
