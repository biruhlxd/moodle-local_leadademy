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

use local_leadademy\consent;
use local_leadademy\contacts;
use local_leadademy\lists;
use local_leadademy\tokens;

$contactid = required_param('c', PARAM_INT);
$token = required_param('t', PARAM_ALPHANUM);

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/leadademy/confirm.php', ['c' => $contactid, 't' => $token]));
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('confirmtitle', 'local_leadademy'));

$contact = tokens::check(tokens::CONFIRM, $contactid, $token) ? contacts::get($contactid, IGNORE_MISSING) : null;

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('confirmtitle', 'local_leadademy'), 2);
if (!$contact) {
    echo $OUTPUT->notification(get_string('linkinvalid', 'local_leadademy'), 'error', false);
} else {
    $confirmed = lists::confirm_pending($contact->id);
    if ($confirmed && !consent::granted($contact->id)) {
        consent::record($contact->id, consent::GRANTED, 'doubleoptin');
    }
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
