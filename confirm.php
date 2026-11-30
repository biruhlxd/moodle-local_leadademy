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
 * Confirm a subscription (double opt-in) from the link in the email. No login: the link is signed.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Signed link for people without an account.
require('../../config.php');

use local_leadademy\contacts;
use local_leadademy\signup_forms;
use local_leadademy\tokens;

$contactid = required_param('c', PARAM_INT);
$token = required_param('t', PARAM_ALPHANUM);

$PAGE->set_context(context_system::instance());
$url = new moodle_url('/local/leadademy/confirm.php', ['c' => $contactid, 't' => $token]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('confirmtitle', 'local_leadademy'));

$contact = tokens::check(tokens::CONFIRM, $contactid, $token) ? contacts::get($contactid, IGNORE_MISSING) : null;

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('confirmtitle', 'local_leadademy'), 2);
if (!$contact) {
    echo $OUTPUT->notification(get_string('linkinvalid', 'local_leadademy'), 'error', false);
} else if (!data_submitted() || !confirm_sesskey()) {
    // A button, not the link itself: mail scanners open links, and must not confirm for the person.
    echo html_writer::tag('p', get_string('confirmask', 'local_leadademy', s($contact->email)));
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('confirmbutton', 'local_leadademy'),
        'class' => 'btn btn-primary']);
    echo html_writer::end_tag('form');
} else {
    $confirmed = signup_forms::confirm((int) $contact->id);
    echo html_writer::div(
        get_string($confirmed ? 'confirmdone' : 'confirmalready', 'local_leadademy'),
        'alert alert-success',
        ['role' => 'status']
    );
    echo html_writer::tag('p', html_writer::link(
        tokens::url(tokens::PREFS, $contact->id),
        get_string('prefslink', 'local_leadademy')
    ));
}
echo $OUTPUT->footer();
