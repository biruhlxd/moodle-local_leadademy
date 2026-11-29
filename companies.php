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
 * Companies.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\companies;
use local_leadademy\output\page;

$q = optional_param('q', '', PARAM_TEXT);

page::setup('companies', 'view', $q !== '' ? ['q' => $q] : []);
$canmanage = has_capability('local/leadademy:managecontacts', context_system::instance());

echo page::header('companies');

echo html_writer::start_div('d-flex flex-wrap gap-2 mb-3');
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $PAGE->url->out_omit_querystring(),
    'class' => 'd-flex gap-2', 'role' => 'search']);
echo html_writer::label(get_string('search'), 'leadademy-q', false, ['class' => 'sr-only visually-hidden']);
echo html_writer::empty_tag('input', ['type' => 'search', 'name' => 'q', 'id' => 'leadademy-q', 'value' => $q,
    'class' => 'form-control w-auto', 'placeholder' => get_string('searchcompanies', 'local_leadademy')]);
echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('search'), 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');
if ($canmanage) {
    echo $OUTPUT->single_button(
        new moodle_url('/local/leadademy/company.php', ['edit' => 1]),
        get_string('addcompany', 'local_leadademy'),
        'get',
        ['type' => 'primary']
    );
}
echo html_writer::end_div();

$records = companies::all($q);
if (!$records) {
    echo $OUTPUT->notification(get_string('nocompanies', 'local_leadademy'), 'info', false);
} else {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = [get_string('name'), get_string('domain', 'local_leadademy'), get_string('owner', 'local_leadademy'),
        get_string('contacts', 'local_leadademy')];
    foreach ($records as $company) {
        $table->data[] = [
            html_writer::link(
                new moodle_url('/local/leadademy/company.php', ['id' => $company->id]),
                format_string($company->name)
            ),
            s($company->domain),
            page::user_name((int) $company->ownerid),
            html_writer::link(new moodle_url('/local/leadademy/index.php', ['companyid' => $company->id]), $company->contacts),
        ];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
