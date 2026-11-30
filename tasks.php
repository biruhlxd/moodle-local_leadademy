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
 * Tasks: mine or everyone's; add, edit, mark done and delete.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\form\task_form;
use local_leadademy\output\page;
use local_leadademy\tasks;

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);
$show = optional_param('show', 'open', PARAM_ALPHA);
$assignee = optional_param('assignee', 'me', PARAM_ALPHA);
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);

page::setup('tasks', 'managedeals', array_filter(['show' => $show, 'assignee' => $assignee]));
$url = new moodle_url('/local/leadademy/tasks.php');
$back = $returnurl !== '' ? new moodle_url($returnurl) : new moodle_url($url, ['show' => $show, 'assignee' => $assignee]);
$str = fn($s, $a = null) => get_string($s, 'local_leadademy', $a);

if (in_array($action, ['done', 'undo', 'delete'], true)) {
    require_sesskey();
    if ($action === 'delete') {
        tasks::delete($id);
    } else {
        tasks::set_done($id, $action === 'done');
    }
    redirect($back);
}

if ($action === 'edit') {
    $task = $id ? tasks::get($id) : null;
    $mform = new task_form($url);
    $defaults = ['returnurl' => $returnurl];
    if ($task) {
        $defaults += (array) $task;
    } else {
        $defaults += ['contactid' => optional_param('contactid', 0, PARAM_INT), 'dealid' => optional_param('dealid', 0, PARAM_INT),
            'assigneeid' => $USER->id, 'duedate' => usergetmidnight(time()) + DAYSECS + 9 * HOURSECS];
    }
    $mform->set_data($defaults);
    if ($mform->is_cancelled()) {
        redirect($back);
    }
    if ($data = $mform->get_data()) {
        tasks::save($data);
        redirect($back, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo page::header('tasks');
    echo $OUTPUT->heading($str($task ? 'edittask' : 'addtask'), 2);
    $mform->display();
    echo $OUTPUT->footer();
    exit;
}

echo page::header('tasks');
echo $OUTPUT->heading($assignee === 'me' ? $str('mytasks') : $str('alltasks'), 2);
echo html_writer::start_div('d-flex flex-wrap gap-2 align-items-center mb-3');
echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'edit']), $str('addtask'), 'get', ['type' => 'primary']);
$filters = html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false),
    'class' => 'd-flex flex-wrap gap-2 align-items-center']);
$filters .= html_writer::label($str('assignee'), 'taskassignee', false, ['class' => 'visually-hidden sr-only']);
$filters .= html_writer::select(
    ['me' => $str('mytasks'), 'all' => $str('alltasks')],
    'assignee',
    $assignee,
    false,
    ['id' => 'taskassignee', 'class' => 'form-select custom-select w-auto']
);
$filters .= html_writer::label(get_string('show'), 'taskshow', false, ['class' => 'visually-hidden sr-only']);
$filters .= html_writer::select(['open' => $str('tasks_open'), 'overdue' => $str('overdue'), 'done' => $str('tasks_done'),
    'all' => get_string('all')], 'show', $show, false, ['id' => 'taskshow', 'class' => 'form-select custom-select w-auto']);
$filters .= html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('filter'), 'class' => 'btn btn-secondary']);
$filters .= html_writer::end_tag('form');
echo $filters;
echo html_writer::end_div();
echo page::task_list(
    tasks::search(['assigneeid' => $assignee === 'me' ? $USER->id : 0, 'show' => $show]),
    new moodle_url($url, ['show' => $show, 'assignee' => $assignee])
);
echo $OUTPUT->footer();
