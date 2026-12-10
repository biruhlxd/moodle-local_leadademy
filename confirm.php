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

// A button, not the link itself: mail scanners open links, and must not confirm for the person.
$ask = $contact && (!data_submitted() || !confirm_sesskey());
$done = '';
if ($contact && !$ask) {
    $done = get_string(signup_forms::confirm((int) $contact->id) ? 'confirmdone' : 'confirmalready', 'local_leadademy');
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_leadademy/confirm', [
    'invalid' => $contact ? '' : $OUTPUT->notification(get_string('linkinvalid', 'local_leadademy'), 'error', false),
    'ask' => $ask,
    'email' => $contact ? $contact->email : '',
    'action' => $url->out(false),
    'sesskey' => sesskey(),
    'done' => $done,
    'prefsurl' => $contact ? tokens::url(tokens::PREFS, $contact->id)->out(false) : '',
]);
echo $OUTPUT->footer();
