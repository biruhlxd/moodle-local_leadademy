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
 * Import contacts from a CSV file.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\fields;
use local_leadademy\form\import_form;
use local_leadademy\import\csv_importer;
use local_leadademy\output\page;

page::setup('import', 'managecontacts');

$form = new import_form($PAGE->url);
$result = null;
$error = '';
if ($data = $form->get_data()) {
    core_php_time_limit::raise(600);
    raise_memory_limit(MEMORY_EXTRA);
    $importer = new csv_importer([
        'duplicates' => $data->duplicates,
        'listid' => (int) $data->listid,
        'tag' => trim($data->tag),
        'status' => $data->status,
        'source' => 'import',
        'consent' => get_string('importconsent', 'local_leadademy'),
    ]);
    try {
        $result = $importer->import($form->get_file_content('csvfile'), $data->encoding, $data->delimiter);
    } catch (moodle_exception $e) {
        $error = $e->getMessage();
    }
}

echo page::header('import');

if ($error !== '') {
    echo $OUTPUT->notification($error, 'error');
}
if ($result) {
    echo $OUTPUT->notification(get_string('importresult', 'local_leadademy', (object) $result), 'success');
    if ($result['errors']) {
        $items = [];
        foreach ($result['errors'] as $line => $message) {
            $items[] = get_string('importline', 'local_leadademy', $line) . ': ' . $message;
        }
        echo $OUTPUT->notification(get_string('importerrors', 'local_leadademy', count($items))
            . html_writer::alist(array_map('s', $items)), 'warning', false);
    }
    echo $OUTPUT->single_button(
        new moodle_url('/local/leadademy/index.php'),
        get_string('tab_contacts', 'local_leadademy'),
        'get'
    );
}

$columns = csv_importer::COLUMNS;
foreach (fields::definitions(fields::CONTACT) as $field) {
    $columns[] = $field->shortname;
}
echo html_writer::tag('p', get_string(
    'importcolumns',
    'local_leadademy',
    implode(', ', array_map(fn($c) => html_writer::tag('code', s($c)), $columns))
));
$form->display();
echo $OUTPUT->footer();
