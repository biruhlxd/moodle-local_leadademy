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
 * One deal: details, courses, tasks; add, edit, win, lose and delete.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\access;
use local_leadademy\automations;
use local_leadademy\contacts;
use local_leadademy\deals;
use local_leadademy\fields;
use local_leadademy\form\deal_form;
use local_leadademy\output\page;
use local_leadademy\pipelines;
use local_leadademy\tasks;

$id = optional_param('id', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$contactid = optional_param('contactid', 0, PARAM_INT);

page::setup(
    'deal',
    'managedeals',
    array_filter(['id' => $id, 'action' => $action, 'contactid' => $contactid]),
    get_string('tab_deals', 'local_leadademy')
);
$str = fn($s, $a = null) => get_string($s, 'local_leadademy', $a);
$dealsurl = new moodle_url('/local/leadademy/deals.php');
$PAGE->navbar->add(get_string('tab_deals', 'local_leadademy'), $dealsurl);
$deal = $id ? deals::get($id) : null;
access::require($deal ?? ($contactid ? contacts::get($contactid) : null));
$url = new moodle_url('/local/leadademy/deal.php', ['id' => $id]);

if ($action === 'edit') {
    $contactid = $deal ? (int) $deal->contactid : $contactid;
    $pipelineid = $deal ? (int) $deal->pipelineid : optional_param('pipelineid', 0, PARAM_INT);
    $mform = new deal_form(null, ['pipelineid' => $pipelineid, 'hascontact' => (bool) $contactid]);
    $contactpage = new moodle_url('/local/leadademy/contact.php', ['id' => $contactid]);
    if ($deal) {
        $mform->set_data((array) $deal + ['courseids' => deals::courseids($id)] + fields::form_defaults(fields::DEAL, $id));
    } else {
        $mform->set_data(['contactid' => $contactid, 'returnto' => (int) (bool) $contactid,
            'ownerid' => $contactid ? (int) contacts::get($contactid)->ownerid : $USER->id,
            'currency' => get_config('local_leadademy', 'currency')]);
    }
    if ($mform->is_cancelled()) {
        redirect($deal ? $url : ($contactid ? $contactpage : $dealsurl));
    }
    if ($data = $mform->get_data()) {
        if ($deal) {
            $data->contactid = $deal->contactid;
        } else if (!empty($data->contactemail)) {
            $data->contactid = contacts::get_by_email($data->contactemail)->id;
        }
        $data->courseids = $data->courseids ?? [];
        $id = deals::save($data);
        fields::save_values(fields::DEAL, $id, fields::from_form(fields::DEAL, $data));
        $back = !$deal && !empty($data->returnto) ? $contactpage : new moodle_url('/local/leadademy/deal.php', ['id' => $id]);
        redirect($back, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo page::header('deals');
    echo $OUTPUT->heading($str($deal ? 'editdeal' : 'adddeal'), 2);
    $mform->display();
    echo $OUTPUT->footer();
    exit;
}

if (!$deal) {
    redirect($dealsurl);
}

if (in_array($action, ['won', 'lost', 'delete'], true)) {
    require_sesskey();
    if ($action === 'delete') {
        if (!optional_param('confirm', 0, PARAM_BOOL)) {
            echo page::header('deals');
            echo $OUTPUT->confirm(
                $str('deletedealconfirm', format_string($deal->name)),
                new moodle_url($url, ['action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]),
                $url
            );
            echo $OUTPUT->footer();
            exit;
        }
        deals::delete($id);
        redirect(new moodle_url($dealsurl, ['pipelineid' => $deal->pipelineid]));
    }
    deals::close($id, $action);
    redirect($url);
}

$PAGE->navbar->add(format_string($deal->name));
echo page::header('deals');
echo $OUTPUT->heading(format_string($deal->name), 2);
echo html_writer::start_div('mb-3 d-flex flex-wrap gap-2');
echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'edit']), get_string('edit'), 'get');
if ($deal->status === deals::OPEN) {
    echo $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'won', 'sesskey' => sesskey()]),
        $str('markwon'),
        'post',
        ['type' => 'primary']
    );
    echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'lost', 'sesskey' => sesskey()]), $str('marklost'), 'post');
}
echo $OUTPUT->single_button(
    new moodle_url($url, ['action' => 'delete', 'sesskey' => sesskey()]),
    get_string('delete'),
    'get',
    ['type' => 'danger']
);
echo html_writer::end_div();

$stage = pipelines::stage((int) $deal->stageid);
$contact = $deal->contactid ? contacts::get((int) $deal->contactid, IGNORE_MISSING) : null;
$courses = array_map(fn($courseid) => html_writer::link(
    new moodle_url('/course/view.php', ['id' => $courseid]),
    automations::object_name('course', $courseid)
), deals::courseids($id));
$details = [
    $str('pipeline') => format_string(pipelines::get((int) $deal->pipelineid)->name),
    $str('stage') => format_string($stage->name) . ' (' . $stage->probability . '%)',
    get_string('status', 'local_leadademy') => $str('dealstatus_' . $deal->status)
        . ($deal->timeclosed ? ' · ' . page::date((int) $deal->timeclosed) : ''),
    $str('contact') => $contact ? html_writer::link(
        new moodle_url('/local/leadademy/contact.php', ['id' => $contact->id]),
        s(contacts::name($contact))
    ) : '-',
    $str('company') => $deal->companyid ? html_writer::link(new moodle_url(
        '/local/leadademy/company.php',
        ['id' => $deal->companyid]
    ), automations::object_name('company', (int) $deal->companyid)) : '-',
    $str('dealvalue') => deals::format_value($deal),
    $str('expectedclose') => $deal->expectedclose
        ? userdate($deal->expectedclose, get_string('strftimedatefullshort', 'langconfig')) : '-',
    $str('owner') => page::user_name((int) $deal->ownerid),
    $str('dealcourses') => $courses ? implode(', ', $courses) : '-',
    $str('added') => page::date((int) $deal->timecreated),
];
$values = fields::values(fields::DEAL, $id);
foreach (fields::definitions(fields::DEAL) as $field) {
    $details[format_string($field->name)] = fields::display($field, $values[$field->shortname] ?? null);
}
echo html_writer::start_tag('dl', ['class' => 'row']);
foreach ($details as $label => $value) {
    echo html_writer::tag('dt', $label, ['class' => 'col-sm-3']) . html_writer::tag('dd', $value, ['class' => 'col-sm-9']);
}
echo html_writer::end_tag('dl');

echo $OUTPUT->heading($str('tab_tasks'), 3);
echo page::task_list(tasks::search(['dealid' => $id, 'show' => 'all']), $url);
echo $OUTPUT->single_button(new moodle_url('/local/leadademy/tasks.php', ['action' => 'edit', 'dealid' => $id,
    'returnurl' => $url->out_as_local_url(false)]), $str('addtask'), 'get');
echo $OUTPUT->footer();
