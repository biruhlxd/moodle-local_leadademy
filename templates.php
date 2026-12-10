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
 * Email templates.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\form\template_form;
use local_leadademy\output\page;
use local_leadademy\templates;

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);

page::setup(
    'templates',
    'managecampaigns',
    array_filter(['action' => $action, 'id' => $id]),
    get_string('templates', 'local_leadademy')
);
$url = new moodle_url('/local/leadademy/templates.php');
$PAGE->navbar->add(get_string('tab_campaigns', 'local_leadademy'), new moodle_url('/local/leadademy/campaigns.php'));
$PAGE->navbar->add(get_string('templates', 'local_leadademy'), $url);

if ($action === 'edit') {
    $template = $id ? templates::get($id) : null;
    $mform = new template_form($PAGE->url);
    if ($template) {
        $mform->set_data((array) $template + ['body_editor' => ['text' => $template->body, 'format' => FORMAT_HTML]]);
    }
    if ($mform->is_cancelled()) {
        redirect($url);
    }
    if ($data = $mform->get_data()) {
        $data->body = $data->body_editor['text'];
        templates::save($data);
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo page::header('campaigns');
    echo $OUTPUT->heading(get_string($id ? 'edittemplate' : 'addtemplate', 'local_leadademy'), 2);
    $mform->display();
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'delete') {
    require_sesskey();
    $template = templates::get($id);
    if (!optional_param('confirm', 0, PARAM_BOOL)) {
        echo page::header('campaigns');
        echo $OUTPUT->confirm(
            get_string('deletetemplateconfirm', 'local_leadademy', format_string($template->name)),
            new moodle_url($url, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
            $url
        );
        echo $OUTPUT->footer();
        exit;
    }
    templates::delete($id);
    redirect($url);
}

$rows = [];
foreach (templates::all() as $template) {
    $rows[] = [
        'name' => format_string($template->name),
        'subject' => $template->subject,
        'actions' => page::actions(
            new moodle_url($url, ['action' => 'edit', 'id' => $template->id]),
            new moodle_url($url, ['action' => 'delete', 'id' => $template->id])
        ),
    ];
}

echo page::header('campaigns');
echo $OUTPUT->render_from_template('local_leadademy/templates', [
    'button' => $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'edit']),
        get_string('addtemplate', 'local_leadademy'),
        'get',
        ['type' => 'primary', 'class' => 'mb-3']
    ),
    'templates' => $rows,
]);
echo $OUTPUT->footer();
