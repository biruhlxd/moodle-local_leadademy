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
 * Custom fields of contacts and companies.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\fields;
use local_leadademy\form\field_form;
use local_leadademy\output\page;

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);

page::setup('fields', 'managesettings', array_filter(['action' => $action, 'id' => $id]));
$url = new moodle_url('/local/leadademy/fields.php');

if ($action === 'edit') {
    $field = $id ? $DB->get_record('local_leadademy_field', ['id' => $id], '*', MUST_EXIST) : null;
    $form = new field_form($PAGE->url, ['id' => $id]);
    if ($field) {
        $form->set_data($field);
    }
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        if ($field) {
            // Frozen elements are not submitted.
            $data->objecttype = $field->objecttype;
            $data->shortname = $field->shortname;
            $data->datatype = $field->datatype;
        }
        fields::save($data);
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo page::header('fields');
    echo $OUTPUT->heading(get_string($id ? 'editfield' : 'addfield', 'local_leadademy'), 2);
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'delete') {
    require_sesskey();
    $field = $DB->get_record('local_leadademy_field', ['id' => $id], '*', MUST_EXIST);
    if (!optional_param('confirm', 0, PARAM_BOOL)) {
        echo page::header('fields');
        echo $OUTPUT->confirm(
            get_string('deletefieldconfirm', 'local_leadademy', format_string($field->name)),
            new moodle_url($url, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
            $url
        );
        echo $OUTPUT->footer();
        exit;
    }
    fields::delete($id);
    redirect($url);
}

echo page::header('fields');
echo $OUTPUT->single_button(
    new moodle_url($url, ['action' => 'edit']),
    get_string('addfield', 'local_leadademy'),
    'get',
    ['type' => 'primary', 'class' => 'mb-3']
);

foreach ([fields::CONTACT => 'contacts', fields::COMPANY => 'companies', fields::DEAL => 'tab_deals'] as $objecttype => $string) {
    echo $OUTPUT->heading(get_string($string, 'local_leadademy'), 3);
    $definitions = fields::definitions($objecttype);
    if (!$definitions) {
        echo html_writer::tag('p', get_string('nofields', 'local_leadademy'), ['class' => 'text-muted']);
        continue;
    }
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = [get_string('name'), get_string('shortname', 'local_leadademy'), get_string('datatype', 'local_leadademy'), ''];
    foreach ($definitions as $field) {
        $table->data[] = [
            format_string($field->name),
            html_writer::tag('code', s($field->shortname)),
            get_string('datatype_' . $field->datatype, 'local_leadademy'),
            $OUTPUT->action_icon(
                new moodle_url($url, ['action' => 'edit', 'id' => $field->id]),
                new pix_icon('t/edit', get_string('edit'))
            )
            . $OUTPUT->action_icon(
                new moodle_url($url, ['action' => 'delete', 'id' => $field->id, 'sesskey' => sesskey()]),
                new pix_icon('t/delete', get_string('delete'))
            ),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
