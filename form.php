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
 * A signup form for visitors. No login: anyone can fill it in.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Public page for visitors.
require('../../config.php');

use local_leadademy\form\public_signup_form;
use local_leadademy\signup_forms;

$id = required_param('id', PARAM_INT);
$embed = optional_param('embed', 0, PARAM_BOOL);

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/leadademy/form.php', array_filter(['id' => $id, 'embed' => (int) $embed])));
$PAGE->set_pagelayout($embed ? 'embedded' : 'login');

$form = signup_forms::get($id, IGNORE_MISSING);
if (!$form || !$form->enabled) {
    $PAGE->set_title(get_string('pluginname', 'local_leadademy'));
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('formunavailable', 'local_leadademy'), 'info', false);
    echo $OUTPUT->footer();
    exit;
}
$PAGE->set_title(format_string($form->name));

$mform = new public_signup_form($PAGE->url, ['form' => $form, 'embed' => $embed]);
$message = '';
$checkemail = false;
if ($data = $mform->get_data()) {
    $ip = getremoteaddr('');
    if (trim($data->website ?? '') !== '') {
        // A bot filled in the hidden field: pretend it worked.
        $message = get_string('formthanks', 'local_leadademy');
    } else if (signup_forms::rate_limited($ip)) {
        $message = get_string('formratelimited', 'local_leadademy');
    } else {
        [$contact, $sent] = signup_forms::submit($form, (array) $data, $ip);
        if ($form->redirecturl !== '' && !$embed) {
            redirect(new moodle_url($form->redirecturl));
        }
        $message = trim($form->thankyou) !== '' ? format_text($form->thankyou, FORMAT_PLAIN)
            : get_string('formthanks', 'local_leadademy');
        if ($sent) {
            $checkemail = true;
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_leadademy/publicform', [
    'heading' => format_string($form->name),
    'message' => $message,
    'checkemail' => $checkemail,
    'intro' => $message === '' && trim($form->intro) !== '' ? format_text($form->intro, FORMAT_PLAIN) : '',
    'form' => $message === '' ? $mform->render() : '',
]);
echo $OUTPUT->footer();
