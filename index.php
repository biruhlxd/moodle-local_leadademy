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

echo page::header('index');

// Filters.
$tagmenu = tags::menu();
$listmenu = lists::menu();
$companymenu = companies::menu();
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $PAGE->url->out_omit_querystring(),
    'class' => 'd-flex flex-wrap align-items-end gap-2 mb-3', 'role' => 'search']);
echo html_writer::label(get_string('search'), 'leadademy-q', false, ['class' => 'sr-only visually-hidden']);
echo html_writer::empty_tag('input', ['type' => 'search', 'name' => 'q', 'id' => 'leadademy-q', 'value' => $filters['q'],
    'class' => 'form-control w-auto', 'placeholder' => get_string('searchcontacts', 'local_leadademy')]);
$selects = [
    'segmentid' => [0 => get_string('allsegments', 'local_leadademy')] + array_map('format_string', segments::menu()),
    'status' => ['' => get_string('allstatuses', 'local_leadademy')] + contacts::status_options(),
    'tagid' => [0 => get_string('alltags', 'local_leadademy')] + array_map('format_string', $tagmenu),
    'listid' => [0 => get_string('alllists', 'local_leadademy')] + array_map('format_string', $listmenu),
    'companyid' => [0 => get_string('allcompanies', 'local_leadademy')] + array_map('format_string', $companymenu),
];
foreach ($selects as $name => $options) {
    if (count($options) > 1) {
        echo html_writer::label(
            get_string('filter_' . $name, 'local_leadademy'),
            'leadademy-' . $name,
            false,
            ['class' => 'sr-only visually-hidden']
        );
        echo html_writer::select($options, $name, $filters[$name], false, ['id' => 'leadademy-' . $name,
            'class' => 'form-select custom-select w-auto']);
    }
}
echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('filter'), 'class' => 'btn btn-secondary']);
if ($params) {
    echo html_writer::link(new moodle_url('/local/leadademy/index.php'), get_string('clear'), ['class' => 'btn btn-link']);
}
echo html_writer::end_tag('form');

// Actions.
echo html_writer::start_div('mb-3 d-flex flex-wrap gap-2');
if ($canmanage) {
    echo $OUTPUT->single_button(
        new moodle_url('/local/leadademy/edit.php'),
        get_string('addcontact', 'local_leadademy'),
        'get',
        ['type' => 'primary']
    );
}
if (has_capability('local/leadademy:export', $context) && $total) {
    echo $OUTPUT->single_button(
        new moodle_url($url, ['download' => 'csv', 'sesskey' => sesskey()]),
        get_string('exportcsv', 'local_leadademy'),
        'get'
    );
}
echo html_writer::end_div();

echo html_writer::tag('p', get_string('contactcount', 'local_leadademy', $total), ['class' => 'text-muted']);

if (!$records) {
    echo $OUTPUT->notification(get_string('nocontacts', 'local_leadademy'), 'info', false);
    echo $OUTPUT->footer();
    exit;
}

$statuses = contacts::status_options();
$table = new html_table();
$table->attributes['class'] = 'generaltable table-sm';
$table->head = [get_string('name'), get_string('email'), get_string('status', 'local_leadademy'),
    get_string('company', 'local_leadademy'), get_string('tags', 'local_leadademy'), get_string('added', 'local_leadademy')];
if ($canmanage) {
    array_unshift($table->head, html_writer::checkbox('selectall', 1, false, html_writer::span(
        get_string('selectall'),
        'sr-only visually-hidden'
    ), ['id' => 'leadademy-selectall', 'data-action' => 'toggle']));
}
foreach ($records as $contact) {
    $row = [
        html_writer::link(new moodle_url('/local/leadademy/contact.php', ['id' => $contact->id]), s(contacts::name($contact))),
        s($contact->email),
        $statuses[$contact->status] ?? s($contact->status),
        $contact->companyid ? html_writer::link(
            new moodle_url('/local/leadademy/company.php', ['id' => $contact->companyid]),
            format_string($contact->companyname)
        ) : '',
        implode(' ', array_map(
            fn($t) => html_writer::span(format_string($t), 'badge bg-secondary badge-secondary'),
            tags::for_contact($contact->id)
        )),
        userdate((int) $contact->timecreated, get_string('strftimedatefullshort', 'langconfig')),
    ];
    if ($canmanage) {
        array_unshift($row, html_writer::checkbox(
            'ids[]',
            $contact->id,
            false,
            html_writer::span(get_string('select'), 'sr-only visually-hidden'),
            ['form' => 'leadademy-bulk',
            'class' => 'leadademy-select']
        ));
    }
    $table->data[] = $row;
}

echo html_writer::table($table);
echo $OUTPUT->paging_bar($total, $page, $perpage, $url);

if ($canmanage) {
    $actions = ['' => get_string('withselected', 'local_leadademy')];
    foreach ($tagmenu as $id => $name) {
        $actions['addtag:' . $id] = get_string('addtagx', 'local_leadademy', format_string($name));
    }
    foreach ($listmenu as $id => $name) {
        $actions['addlist:' . $id] = get_string('addlistx', 'local_leadademy', format_string($name));
    }
    $actions['delete:0'] = get_string('delete');
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'id' => 'leadademy-bulk',
        'class' => 'd-flex gap-2 align-items-center']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::label(
        get_string('withselected', 'local_leadademy'),
        'leadademy-bulkchoice',
        false,
        ['class' => 'sr-only visually-hidden']
    );
    echo html_writer::select($actions, 'bulkchoice', '', false, ['id' => 'leadademy-bulkchoice',
        'class' => 'form-select custom-select w-auto']);
    echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('go'), 'class' => 'btn btn-secondary']);
    echo html_writer::end_tag('form');
    $PAGE->requires->js_amd_inline("
        document.getElementById('leadademy-selectall').addEventListener('change', (e) => {
            document.querySelectorAll('.leadademy-select').forEach((box) => { box.checked = e.target.checked; });
        });
    ");
}

echo $OUTPUT->footer();
