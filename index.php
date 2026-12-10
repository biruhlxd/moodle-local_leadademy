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
 * Contacts: search, filter, bulk actions and CSV export.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\access;
use local_leadademy\companies;
use local_leadademy\contacts;
use local_leadademy\fields;
use local_leadademy\lists;
use local_leadademy\output\page;
use local_leadademy\segments;
use local_leadademy\tags;

$filters = [
    'q' => optional_param('q', '', PARAM_TEXT),
    'status' => optional_param('status', '', PARAM_ALPHA),
    'tagid' => optional_param('tagid', 0, PARAM_INT),
    'listid' => optional_param('listid', 0, PARAM_INT),
    'companyid' => optional_param('companyid', 0, PARAM_INT),
    'ownerid' => optional_param('ownerid', 0, PARAM_INT),
    'segmentid' => optional_param('segmentid', 0, PARAM_INT),
];
$page = optional_param('page', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$bulkaction = optional_param('bulkaction', '', PARAM_ALPHA);
$target = 0;
if ($bulkchoice = optional_param('bulkchoice', '', PARAM_RAW_TRIMMED)) {
    // Such as "addtag:3", from the menu under the table.
    [$bulkaction, $target] = array_pad(explode(':', $bulkchoice), 2, 0);
    $bulkaction = clean_param($bulkaction, PARAM_ALPHA);
    $target = (int) $target;
}
$perpage = 50;

$params = array_filter($filters);
page::setup('index', 'view', $params);
$context = context_system::instance();
$canmanage = has_capability('local/leadademy:managecontacts', $context);
$url = new moodle_url('/local/leadademy/index.php', $params);

if ($download !== '') {
    require_capability('local/leadademy:export', $context);
    require_sesskey();
    [$records] = contacts::search($filters, 0, 0);
    $definitions = fields::definitions(fields::CONTACT);
    $columns = ['email', 'firstname', 'lastname', 'phone', 'status', 'company', 'tags'];
    foreach ($definitions as $field) {
        $columns[] = $field->shortname;
    }
    \core\dataformat::download_data(
        'contacts-' . date('Ymd'),
        'csv',
        array_combine($columns, $columns),
        new ArrayIterator($records),
        function ($contact) use ($definitions) {
            $row = [
                $contact->email, $contact->firstname, $contact->lastname, $contact->phone, $contact->status,
                (string) $contact->companyname, implode('; ', tags::for_contact($contact->id)),
            ];
            $values = fields::values(fields::CONTACT, $contact->id);
            foreach ($definitions as $field) {
                $value = $values[$field->shortname] ?? '';
                $row[] = $field->datatype === 'date' && $value !== '' ? date('Y-m-d', (int) $value) : $value;
            }
            return $row;
        }
    );
    exit;
}

if ($bulkaction !== '') {
    require_capability('local/leadademy:managecontacts', $context);
    require_sesskey();
    $ids = optional_param_array('ids', [], PARAM_INT);
    if (!$ids) {
        redirect($url, get_string('nothingselected', 'local_leadademy'), null, \core\output\notification::NOTIFY_WARNING);
    }
    if ($bulkaction === 'delete' && !optional_param('confirm', 0, PARAM_BOOL)) {
        echo page::header('index');
        $confirmurl = new moodle_url($url, ['bulkaction' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]);
        foreach ($ids as $i => $id) {
            $confirmurl->param("ids[$i]", $id);
        }
        echo $OUTPUT->confirm(get_string('deletecontactsconfirm', 'local_leadademy', count($ids)), $confirmurl, $url);
        echo $OUTPUT->footer();
        exit;
    }
    foreach ($ids as $id) {
        if (!access::can_see(contacts::get($id, IGNORE_MISSING))) {
            continue;
        }
        switch ($bulkaction) {
            case 'addtag':
                tags::add($id, $target);
                break;
            case 'addlist':
                lists::subscribe($id, $target);
                break;
            case 'delete':
                contacts::delete($id);
                break;
        }
    }
    redirect($url, get_string('bulkdone', 'local_leadademy', count($ids)), null, \core\output\notification::NOTIFY_SUCCESS);
}

[$records, $total] = contacts::search($filters, $page, $perpage);

$tagmenu = tags::menu();
$listmenu = lists::menu();
$companymenu = companies::menu();
$selects = [
    'segmentid' => [0 => get_string('allsegments', 'local_leadademy')] + array_map('format_string', segments::menu()),
    'status' => ['' => get_string('allstatuses', 'local_leadademy')] + contacts::status_options(),
    'tagid' => [0 => get_string('alltags', 'local_leadademy')] + array_map('format_string', $tagmenu),
    'listid' => [0 => get_string('alllists', 'local_leadademy')] + array_map('format_string', $listmenu),
    'companyid' => [0 => get_string('allcompanies', 'local_leadademy')] + array_map('format_string', $companymenu),
];
$selectdata = [];
foreach ($selects as $name => $options) {
    if (count($options) > 1) {
        $selectdata[] = [
            'name' => $name,
            'label' => get_string('filter_' . $name, 'local_leadademy'),
            'options' => page::options($options, $filters[$name]),
        ];
    }
}

$buttons = '';
if ($canmanage) {
    $buttons .= $OUTPUT->single_button(
        new moodle_url('/local/leadademy/edit.php'),
        get_string('addcontact', 'local_leadademy'),
        'get',
        ['type' => 'primary']
    );
}
if (has_capability('local/leadademy:export', $context) && $total) {
    $buttons .= $OUTPUT->single_button(
        new moodle_url($url, ['download' => 'csv', 'sesskey' => sesskey()]),
        get_string('exportcsv', 'local_leadademy'),
        'get'
    );
}

$statuses = contacts::status_options();
$rows = [];
foreach ($records as $contact) {
    $rows[] = [
        'id' => $contact->id,
        'url' => (new moodle_url('/local/leadademy/contact.php', ['id' => $contact->id]))->out(false),
        'name' => contacts::name($contact),
        'email' => $contact->email,
        'status' => $statuses[$contact->status] ?? $contact->status,
        'companyurl' => $contact->companyid
            ? (new moodle_url('/local/leadademy/company.php', ['id' => $contact->companyid]))->out(false) : '',
        'companyname' => $contact->companyid ? format_string($contact->companyname) : '',
        'tags' => array_values(array_map('format_string', tags::for_contact($contact->id))),
        'added' => userdate((int) $contact->timecreated, get_string('strftimedatefullshort', 'langconfig')),
    ];
}

$bulkactions = ['' => get_string('withselected', 'local_leadademy')];
foreach ($tagmenu as $id => $name) {
    $bulkactions['addtag:' . $id] = get_string('addtagx', 'local_leadademy', format_string($name));
}
foreach ($listmenu as $id => $name) {
    $bulkactions['addlist:' . $id] = get_string('addlistx', 'local_leadademy', format_string($name));
}
$bulkactions['delete:0'] = get_string('delete');

if ($canmanage && $rows) {
    $PAGE->requires->js_call_amd('local_leadademy/selectall', 'init');
}
echo page::header('index');
echo $OUTPUT->render_from_template('local_leadademy/contacts', [
    'formaction' => $PAGE->url->out_omit_querystring(),
    'q' => $filters['q'],
    'selects' => $selectdata,
    'clearurl' => $params ? (new moodle_url('/local/leadademy/index.php'))->out(false) : '',
    'buttons' => $buttons,
    'count' => get_string('contactcount', 'local_leadademy', $total),
    'empty' => $rows ? '' : $OUTPUT->notification(get_string('nocontacts', 'local_leadademy'), 'info', false),
    'canmanage' => $canmanage,
    'contacts' => $rows,
    'pagingbar' => $OUTPUT->paging_bar($total, $page, $perpage, $url),
    'bulkurl' => $url->out(false),
    'sesskey' => sesskey(),
    'bulkactions' => page::options($bulkactions, ''),
]);
echo $OUTPUT->footer();
