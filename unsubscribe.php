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
 * Unsubscribe from all marketing emails. No login: the link is signed.
 *
 * A GET shows a button (link scanners must not unsubscribe people); a POST unsubscribes. Email programs post
 * "List-Unsubscribe=One-Click" here directly (RFC 8058), without a session.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Signed link for people without an account.
require('../../config.php');

use local_leadademy\contacts;
use local_leadademy\preferences;
use local_leadademy\tokens;

$contactid = required_param('c', PARAM_INT);
$token = required_param('t', PARAM_ALPHANUM);
$campaignid = optional_param('cid', 0, PARAM_INT);

$url = new moodle_url('/local/leadademy/unsubscribe.php', ['c' => $contactid, 't' => $token, 'cid' => $campaignid]);
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('login');
$PAGE->set_title(get_string('unsubscribeall', 'local_leadademy'));

$contact = tokens::check(tokens::PREFS, $contactid, $token) ? contacts::get($contactid, IGNORE_MISSING) : null;
if (!$contact) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('linkinvalid', 'local_leadademy'), 'error', false);
    echo $OUTPUT->footer();
    exit;
}

$oneclick = optional_param('List-Unsubscribe', '', PARAM_RAW) === 'One-Click';
if (data_submitted() && ($oneclick || confirm_sesskey())) {
    // The source credits the campaign the person unsubscribed from.
    preferences::unsubscribe_all($contact->id, $campaignid ? 'campaign:' . $campaignid : 'unsubscribe');
    if ($oneclick) {
        exit;
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('unsubscribeall', 'local_leadademy'), 2);
    echo html_writer::div(get_string('unsubscribed', 'local_leadademy'), 'alert alert-success', ['role' => 'status']);
    echo html_writer::tag('p', html_writer::link(
        tokens::url(tokens::PREFS, $contact->id),
        get_string('prefslink', 'local_leadademy')
    ));
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('unsubscribeall', 'local_leadademy'), 2);
echo html_writer::tag('p', get_string('unsubscribeconfirm', 'local_leadademy', s($contact->email)));
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('unsubscribeall', 'local_leadademy'),
    'class' => 'btn btn-danger me-2']);
echo html_writer::link(tokens::url(tokens::PREFS, $contact->id), get_string('prefslink', 'local_leadademy'));
echo html_writer::end_tag('form');
echo $OUTPUT->footer();
