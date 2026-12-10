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

$rows = [];
foreach (companies::all($q) as $company) {
    $rows[] = [
        'name' => format_string($company->name),
        'url' => (new moodle_url('/local/leadademy/company.php', ['id' => $company->id]))->out(false),
        'domain' => $company->domain,
        'owner' => page::user_name((int) $company->ownerid),
        'contacts' => $company->contacts,
        'contactsurl' => (new moodle_url('/local/leadademy/index.php', ['companyid' => $company->id]))->out(false),
    ];
}

echo page::header('companies');
echo $OUTPUT->render_from_template('local_leadademy/companies', [
    'formaction' => $PAGE->url->out_omit_querystring(),
    'q' => $q,
    'button' => $canmanage ? $OUTPUT->single_button(
        new moodle_url('/local/leadademy/company.php', ['edit' => 1]),
        get_string('addcompany', 'local_leadademy'),
        'get',
        ['type' => 'primary']
    ) : '',
    'empty' => $rows ? '' : $OUTPUT->notification(get_string('nocompanies', 'local_leadademy'), 'info', false),
    'companies' => $rows,
]);
echo $OUTPUT->footer();
