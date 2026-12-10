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

$lists = preferences::lists($contact->id);
$listdata = [];
foreach ($lists as $listid => $list) {
    $listdata[] = ['id' => $listid, 'name' => format_string($list->name), 'subscribed' => (bool) $list->subscribed];
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_leadademy/prefs', [
    'email' => $contact->email,
    'action' => $url->out(false),
    'sesskey' => sesskey(),
    'lists' => $listdata,
    'canunsubscribe' => consent::granted($contact->id) || array_filter(array_column($lists, 'subscribed')),
]);
echo $OUTPUT->footer();
