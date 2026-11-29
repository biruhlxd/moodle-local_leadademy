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
 * Segments: saved filters with contact and Moodle conditions.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\form\segment_form;
use local_leadademy\output\page;
use local_leadademy\segments;

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);

page::setup('segments', $action ? 'managecontacts' : 'view', array_filter(['action' => $action, 'id' => $id]));
$canmanage = has_capability('local/leadademy:managecontacts', context_system::instance());
$url = new moodle_url('/local/leadademy/segments.php');

if ($action === 'edit') {
    $segment = $id ? segments::get($id) : null;
    $rows = $segment ? count(segments::conditions($segment)) : 0;
    $mform = new segment_form($PAGE->url, ['rows' => $rows]);
    if ($segment) {
        $mform->set_data(segment_form::data_from($segment));
    }
    if ($mform->is_cancelled()) {
        redirect($url);
    }
    if ($data = $mform->get_data()) {
        $data->conditions = segment_form::conditions_from($data);
        $id = segments::save($data);
        redirect(
            new moodle_url('/local/leadademy/index.php', ['segmentid' => $id]),
            get_string('changessaved'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo page::header('segments');
    echo $OUTPUT->heading(get_string($id ? 'editsegment' : 'addsegment', 'local_leadademy'), 2);
    $mform->display();
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'delete') {
    require_sesskey();
    $segment = segments::get($id);
    if (!optional_param('confirm', 0, PARAM_BOOL)) {
        echo page::header('segments');
        echo $OUTPUT->confirm(
            get_string('deletesegmentconfirm', 'local_leadademy', format_string($segment->name)),
            new moodle_url($url, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
            $url
        );
        echo $OUTPUT->footer();
        exit;
    }
    segments::delete($id);
    redirect($url);
}

echo page::header('segments');
if ($canmanage) {
    echo $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'edit']),
        get_string('addsegment', 'local_leadademy'),
        'get',
        ['type' => 'primary', 'class' => 'mb-3']
    );
}
$records = segments::all();
if (!$records) {
    echo html_writer::tag('p', get_string('nosegments', 'local_leadademy'), ['class' => 'text-muted']);
} else {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = [get_string('name'), get_string('contacts', 'local_leadademy'), ''];
    foreach ($records as $segment) {
        $actions = '';
        if ($canmanage) {
            $actions = $OUTPUT->action_icon(
                new moodle_url($url, ['action' => 'edit', 'id' => $segment->id]),
                new pix_icon('t/edit', get_string('edit'))
            )
                . $OUTPUT->action_icon(
                    new moodle_url($url, ['action' => 'delete', 'id' => $segment->id, 'sesskey' => sesskey()]),
                    new pix_icon('t/delete', get_string('delete'))
                );
        }
        $table->data[] = [
            format_string($segment->name),
            html_writer::link(
                new moodle_url('/local/leadademy/index.php', ['segmentid' => $segment->id]),
                segments::count($segment)
            ),
            $actions,
        ];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
