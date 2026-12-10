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
 * Signup forms: list, edit, embed code.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\form\signup_settings_form;
use local_leadademy\output\page;
use local_leadademy\signup_forms;

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);

page::setup('forms', 'managecontacts', array_filter(['action' => $action, 'id' => $id]));
$url = new moodle_url('/local/leadademy/forms.php');

if ($action === 'edit') {
    $mform = new signup_settings_form($PAGE->url, ['id' => $id]);
    if ($id) {
        $mform->set_form(signup_forms::get($id));
    }
    if ($mform->is_cancelled()) {
        redirect($url);
    }
    if ($data = $mform->get_data()) {
        $id = signup_forms::save($data);
        redirect(
            new moodle_url($url, ['action' => 'embed', 'id' => $id]),
            get_string('changessaved'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo page::header('forms');
    echo $OUTPUT->heading(get_string($id ? 'editform' : 'addform', 'local_leadademy'), 2);
    $mform->display();
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'delete') {
    require_sesskey();
    $form = signup_forms::get($id);
    if (!optional_param('confirm', 0, PARAM_BOOL)) {
        echo page::header('forms');
        echo $OUTPUT->confirm(
            get_string('deleteformconfirm', 'local_leadademy', format_string($form->name)),
            new moodle_url($url, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
            $url
        );
        echo $OUTPUT->footer();
        exit;
    }
    signup_forms::delete($id);
    redirect($url);
}

if ($action === 'embed') {
    $form = signup_forms::get($id);
    $link = new moodle_url('/local/leadademy/form.php', ['id' => $id]);
    $embed = new moodle_url('/local/leadademy/form.php', ['id' => $id, 'embed' => 1]);
    $iframe = '<iframe src="' . $embed->out() . '" title="' . s(format_string($form->name))
        . '" style="width:100%;max-width:560px;height:640px;border:0"></iframe>';
    $PAGE->requires->js_call_amd('local_leadademy/selectcode', 'init');
    echo page::header('forms');
    echo $OUTPUT->render_from_template('local_leadademy/formembed', [
        'heading' => format_string($form->name),
        'off' => $form->enabled ? '' : $OUTPUT->notification(get_string('formoff', 'local_leadademy'), 'warning'),
        'link' => $link->out(false),
        'iframe' => $iframe,
        'buttons' => $OUTPUT->single_button(new moodle_url($url, ['action' => 'edit', 'id' => $id]), get_string('edit'), 'get')
            . $OUTPUT->single_button(
                new moodle_url('/local/leadademy/index.php', ['q' => '']),
                get_string('tab_contacts', 'local_leadademy'),
                'get'
            ),
    ]);
    echo $OUTPUT->footer();
    exit;
}

$rows = [];
foreach (signup_forms::all() as $form) {
    $rows[] = [
        'name' => format_string($form->name),
        'url' => (new moodle_url($url, ['action' => 'embed', 'id' => $form->id]))->out(false),
        'status' => $form->enabled ? get_string('formon', 'local_leadademy') : get_string('formoffshort', 'local_leadademy'),
        'doubleoptin' => $form->doubleoptin ? get_string('yes') : get_string('no'),
        'submissions' => $form->submissions,
        'actions' => page::actions(
            new moodle_url($url, ['action' => 'edit', 'id' => $form->id]),
            new moodle_url($url, ['action' => 'delete', 'id' => $form->id])
        ),
    ];
}

echo page::header('forms');
echo $OUTPUT->render_from_template('local_leadademy/forms', [
    'button' => $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'edit']),
        get_string('addform', 'local_leadademy'),
        'get',
        ['type' => 'primary', 'class' => 'mb-3']
    ),
    'forms' => $rows,
]);
echo $OUTPUT->footer();
