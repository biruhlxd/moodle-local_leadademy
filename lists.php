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
 * Lists and tags.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\form\list_form;
use local_leadademy\lists;
use local_leadademy\output\page;
use local_leadademy\tags;

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);

page::setup('lists', $action ? 'managecontacts' : 'view', array_filter(['action' => $action, 'id' => $id]));
$canmanage = has_capability('local/leadademy:managecontacts', context_system::instance());
$url = new moodle_url('/local/leadademy/lists.php');

if ($action === 'editlist') {
    $form = new list_form($PAGE->url);
    if ($id) {
        $form->set_data($DB->get_record('local_leadademy_list', ['id' => $id], '*', MUST_EXIST));
    }
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        lists::save($data);
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo page::header('lists');
    echo $OUTPUT->heading(get_string($id ? 'editlist' : 'addlist', 'local_leadademy'), 2);
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'deletelist' || $action === 'deletetag') {
    require_sesskey();
    $islist = $action === 'deletelist';
    $name = $DB->get_field($islist ? 'local_leadademy_list' : 'local_leadademy_tag', 'name', ['id' => $id], MUST_EXIST);
    if (!optional_param('confirm', 0, PARAM_BOOL)) {
        echo page::header('lists');
        echo $OUTPUT->confirm(get_string(
            $islist ? 'deletelistconfirm' : 'deletetagconfirm',
            'local_leadademy',
            format_string($name)
        ), new moodle_url($url, ['action' => $action, 'id' => $id, 'confirm' => 1,
            'sesskey' => sesskey()]), $url);
        echo $OUTPUT->footer();
        exit;
    }
    $islist ? lists::delete($id) : tags::delete($id);
    redirect($url);
}

$lists = [];
foreach (lists::all() as $list) {
    $lists[] = [
        'name' => format_string($list->name),
        'description' => $list->description,
        'subscribed' => $list->subscribed,
        'subscribedurl' => (new moodle_url('/local/leadademy/index.php', ['listid' => $list->id]))->out(false),
        'unsubscribed' => $list->unsubscribed,
        'actions' => $canmanage ? page::actions(
            new moodle_url($url, ['action' => 'editlist', 'id' => $list->id]),
            new moodle_url($url, ['action' => 'deletelist', 'id' => $list->id])
        ) : '',
    ];
}
$tags = [];
foreach (tags::all() as $tag) {
    $tags[] = [
        'name' => format_string($tag->name),
        'contacts' => $tag->contacts,
        'contactsurl' => (new moodle_url('/local/leadademy/index.php', ['tagid' => $tag->id]))->out(false),
        'actions' => $canmanage ? page::actions(null, new moodle_url($url, ['action' => 'deletetag', 'id' => $tag->id])) : '',
    ];
}

echo page::header('lists');
echo $OUTPUT->render_from_template('local_leadademy/lists', [
    'button' => $canmanage ? $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'editlist']),
        get_string('addlist', 'local_leadademy'),
        'get',
        ['type' => 'primary', 'class' => 'mb-3']
    ) : '',
    'lists' => $lists,
    'tags' => $tags,
]);
echo $OUTPUT->footer();
