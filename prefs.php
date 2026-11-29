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
 * Email preferences of a contact: which lists they are on, or unsubscribe from all. No login: the link is signed.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Signed link for people without an account.
require('../../config.php');

use local_leadademy\consent;
use local_leadademy\contacts;
use local_leadademy\preferences;
use local_leadademy\tokens;

$contactid = required_param('c', PARAM_INT);
$token = required_param('t', PARAM_ALPHANUM);

$url = new moodle_url('/local/leadademy/prefs.php', ['c' => $contactid, 't' => $token]);
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('prefstitle', 'local_leadademy'));

$contact = tokens::check(tokens::PREFS, $contactid, $token) ? contacts::get($contactid, IGNORE_MISSING) : null;
if (!$contact) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('linkinvalid', 'local_leadademy'), 'error', false);
    echo $OUTPUT->footer();
    exit;
}

if (data_submitted() && confirm_sesskey()) {
    if (optional_param('unsubscribeall', '', PARAM_RAW) !== '') {
        preferences::unsubscribe_all($contact->id);
    } else {
        preferences::save($contact->id, optional_param_array('lists', [], PARAM_INT));
    }
    redirect($url, get_string('prefssaved', 'local_leadademy'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('prefstitle', 'local_leadademy'), 2);
echo html_writer::tag('p', get_string('prefsfor', 'local_leadademy', s($contact->email)));

$lists = preferences::lists($contact->id);
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
if ($lists) {
    echo html_writer::start_tag('fieldset', ['class' => 'mb-3']);
    echo html_writer::tag('legend', get_string('prefslists', 'local_leadademy'), ['class' => 'fs-6 fw-bold']);
    foreach ($lists as $listid => $list) {
        echo html_writer::div(html_writer::checkbox(
            'lists[]',
            $listid,
            $list->subscribed,
            ' ' . format_string($list->name),
            ['id' => 'list' . $listid, 'class' => 'form-check-input me-1']
        ), 'form-check');
    }
    echo html_writer::end_tag('fieldset');
    echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('savechanges'),
        'class' => 'btn btn-primary me-2']);
}
if (consent::granted($contact->id) || array_filter(array_column($lists, 'subscribed'))) {
    echo html_writer::empty_tag('input', ['type' => 'submit', 'name' => 'unsubscribeall',
        'value' => get_string('unsubscribeall', 'local_leadademy'), 'class' => 'btn btn-outline-danger']);
} else {
    echo html_writer::tag('p', get_string('prefsnone', 'local_leadademy'), ['class' => 'text-muted']);
}
echo html_writer::end_tag('form');
echo $OUTPUT->footer();
