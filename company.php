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
 * One company: details and contacts, or its edit form.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\access;
use local_leadademy\companies;
use local_leadademy\contacts;
use local_leadademy\fields;
use local_leadademy\form\company_form;
use local_leadademy\output\page;

$id = optional_param('id', 0, PARAM_INT);
$edit = optional_param('edit', 0, PARAM_BOOL) || !$id;
$action = optional_param('action', '', PARAM_ALPHA);

page::setup(
    'company',
    $edit || $action ? 'managecontacts' : 'view',
    array_filter(['id' => $id, 'edit' => (int) $edit]),
    get_string('companies', 'local_leadademy')
);
$company = $id ? companies::get($id) : null;
access::require($company);
$listurl = new moodle_url('/local/leadademy/companies.php');
$viewurl = new moodle_url('/local/leadademy/company.php', ['id' => $id]);
$PAGE->navbar->add(get_string('tab_companies', 'local_leadademy'), $listurl);
$PAGE->navbar->add($company ? format_string($company->name) : get_string('addcompany', 'local_leadademy'));

if ($action === 'delete') {
    require_sesskey();
    if (!optional_param('confirm', 0, PARAM_BOOL)) {
        echo page::header('companies');
        echo $OUTPUT->confirm(
            get_string('deletecompanyconfirm', 'local_leadademy', format_string($company->name)),
            new moodle_url($viewurl, ['action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]),
            $viewurl
        );
        echo $OUTPUT->footer();
        exit;
    }
    companies::delete($id);
    redirect($listurl);
}

if ($edit) {
    $form = new company_form($PAGE->url);
    if ($company) {
        $form->set_data((array) $company + fields::form_defaults(fields::COMPANY, $id));
    }
    if ($form->is_cancelled()) {
        redirect($company ? $viewurl : $listurl);
    }
    if ($data = $form->get_data()) {
        $id = companies::save($data);
        fields::save_values(fields::COMPANY, $id, fields::from_form(fields::COMPANY, $data));
        redirect(
            new moodle_url('/local/leadademy/company.php', ['id' => $id]),
            get_string('changessaved'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo page::header('companies');
    echo $OUTPUT->heading(get_string($company ? 'editcompany' : 'addcompany', 'local_leadademy'), 2);
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

echo page::header('companies');
echo $OUTPUT->heading(format_string($company->name), 2);
if (has_capability('local/leadademy:managecontacts', context_system::instance())) {
    echo html_writer::start_div('mb-3 d-flex gap-2');
    echo $OUTPUT->single_button(new moodle_url($viewurl, ['edit' => 1]), get_string('edit'), 'get');
    echo $OUTPUT->single_button(
        new moodle_url($viewurl, ['action' => 'delete', 'sesskey' => sesskey()]),
        get_string('delete'),
        'get',
        ['type' => 'danger']
    );
    echo html_writer::end_div();
}

$details = [
    get_string('domain', 'local_leadademy') => s($company->domain),
    get_string('owner', 'local_leadademy') => page::user_name((int) $company->ownerid),
];
$values = fields::values(fields::COMPANY, $id);
foreach (fields::definitions(fields::COMPANY) as $field) {
    $details[format_string($field->name)] = fields::display($field, $values[$field->shortname] ?? null);
}
echo html_writer::start_tag('dl', ['class' => 'row']);
foreach ($details as $label => $value) {
    echo html_writer::tag('dt', $label, ['class' => 'col-sm-3']);
    echo html_writer::tag('dd', $value === '' ? '-' : $value, ['class' => 'col-sm-9']);
}
echo html_writer::end_tag('dl');

echo $OUTPUT->heading(get_string('contacts', 'local_leadademy'), 3);
[$records] = contacts::search(['companyid' => $id], 0, 0);
if (!$records) {
    echo html_writer::tag('p', get_string('nocontacts', 'local_leadademy'), ['class' => 'text-muted']);
} else {
    $statuses = contacts::status_options();
    $items = [];
    foreach ($records as $contact) {
        $items[] = html_writer::link(
            new moodle_url('/local/leadademy/contact.php', ['id' => $contact->id]),
            s(contacts::name($contact))
        ) . ' · ' . s($contact->email) . ' · ' . ($statuses[$contact->status] ?? '');
    }
    echo html_writer::alist($items);
}

echo $OUTPUT->footer();
