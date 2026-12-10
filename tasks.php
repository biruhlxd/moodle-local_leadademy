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
echo $OUTPUT->render_from_template('local_leadademy/tasks', [
    'heading' => $assignee === 'me' ? $str('mytasks') : $str('alltasks'),
    'button' => $OUTPUT->single_button(new moodle_url($url, ['action' => 'edit']), $str('addtask'), 'get', ['type' => 'primary']),
    'formaction' => $url->out(false),
    'assignees' => page::options(['me' => $str('mytasks'), 'all' => $str('alltasks')], $assignee),
    'shows' => page::options(['open' => $str('tasks_open'), 'overdue' => $str('overdue'), 'done' => $str('tasks_done'),
        'all' => get_string('all')], $show),
    'list' => page::task_list(
        tasks::search(['assigneeid' => $assignee === 'me' ? $USER->id : 0, 'show' => $show]),
        new moodle_url($url, ['show' => $show, 'assignee' => $assignee])
    ),
]);
echo $OUTPUT->footer();
