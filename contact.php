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
 * One contact: details, Moodle account and courses, lists, notes and the timeline.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\access;
use local_leadademy\activity;
use local_leadademy\consent;
use local_leadademy\contacts;
use local_leadademy\deals;
use local_leadademy\fields;
use local_leadademy\lists;
use local_leadademy\output\page;
use local_leadademy\tags;
use local_leadademy\tasks;
use local_leadademy\tokens;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

page::setup('contact', 'view', ['id' => $id]);
$contact = contacts::get($id);
access::require($contact);
$context = context_system::instance();
$canmanage = has_capability('local/leadademy:managecontacts', $context);
$url = new moodle_url('/local/leadademy/contact.php', ['id' => $id]);
$PAGE->set_title(get_string('pluginname', 'local_leadademy') . moodle_page::TITLE_SEPARATOR . contacts::name($contact));
$PAGE->navbar->add(get_string('tab_contacts', 'local_leadademy'), new moodle_url('/local/leadademy/index.php'));
$PAGE->navbar->add(s(contacts::name($contact)));

if ($action !== '') {
    require_capability('local/leadademy:managecontacts', $context);
    require_sesskey();
    switch ($action) {
        case 'note':
            $text = trim(required_param('note', PARAM_TEXT));
            $kind = optional_param('kind', 'note', PARAM_ALPHA);
            if ($text !== '') {
                activity::add($id, in_array($kind, activity::NOTE_TYPES, true) ? $kind : 'note', ['text' => $text]);
            }
            break;
        case 'unsubscribe':
            lists::unsubscribe($id, required_param('listid', PARAM_INT));
            break;
        case 'delete':
            if (!optional_param('confirm', 0, PARAM_BOOL)) {
                echo page::header('index');
                echo $OUTPUT->confirm(
                    get_string('deletecontactconfirm', 'local_leadademy', s(contacts::name($contact))),
                    new moodle_url($url, ['action' => 'delete', 'confirm' => 1, 'sesskey' => sesskey()]),
                    $url
                );
                echo $OUTPUT->footer();
                exit;
            }
            contacts::delete($id);
            redirect(
                new moodle_url('/local/leadademy/index.php'),
                get_string('contactdeleted', 'local_leadademy'),
                null,
                \core\output\notification::NOTIFY_SUCCESS
            );
    }
    redirect($url);
}

$buttons = '';
if ($canmanage) {
    $buttons = $OUTPUT->single_button(new moodle_url('/local/leadademy/edit.php', ['id' => $id]), get_string('edit'), 'get')
        . $OUTPUT->single_button(
            new moodle_url($url, ['action' => 'delete', 'sesskey' => sesskey()]),
            get_string('delete'),
            'get',
            ['type' => 'danger']
        );
}

// Details.
$statuses = contacts::status_options();
$details = [
    ['label' => get_string('email'), 'text' => $contact->email, 'url' => 'mailto:' . $contact->email],
    ['label' => get_string('phone'), 'text' => $contact->phone],
    ['label' => get_string('status', 'local_leadademy'), 'text' => $statuses[$contact->status] ?? $contact->status],
    ['label' => get_string('company', 'local_leadademy'),
        'html' => $contact->companyid
            ? format_string($DB->get_field('local_leadademy_company', 'name', ['id' => $contact->companyid])) : '',
        'url' => $contact->companyid
            ? (new moodle_url('/local/leadademy/company.php', ['id' => $contact->companyid]))->out(false) : ''],
    ['label' => get_string('owner', 'local_leadademy'), 'text' => page::user_name((int) $contact->ownerid)],
    ['label' => get_string('source', 'local_leadademy'), 'text' => $contact->source],
    ['label' => get_string('added', 'local_leadademy'), 'text' => page::date((int) $contact->timecreated)],
];
$values = fields::values(fields::CONTACT, $id);
foreach (fields::definitions(fields::CONTACT) as $field) {
    $details[] = ['label' => format_string($field->name), 'html' => fields::display($field, $values[$field->shortname] ?? null)];
}
$details[] = ['label' => get_string('tags', 'local_leadademy'),
    'badges' => array_values(array_map('format_string', tags::for_contact($id)))];

// Moodle account and courses.
$account = false;
$user = $contact->userid ? core_user::get_user($contact->userid) : null;
if ($user && !$user->deleted) {
    $courses = [];
    foreach (enrol_get_all_users_courses($user->id, false, 'enablecompletion') as $course) {
        $progress = \core_completion\progress::get_course_progress_percentage($course, $user->id);
        $courses[] = [
            'url' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
            'name' => format_string($course->fullname),
            'completed' => $DB->record_exists_select(
                'course_completions',
                'course = ? AND userid = ? AND timecompleted > 0',
                [$course->id, $user->id]
            ),
            'progress' => $progress !== null ? round($progress) . '%' : '',
        ];
    }
    $account = [
        'linkedto' => get_string('linkedto', 'local_leadademy', $OUTPUT->action_link(
            new moodle_url('/user/profile.php', ['id' => $user->id]),
            fullname($user)
        )),
        'lastaccess' => $user->lastaccess ? page::date((int) $user->lastaccess) : get_string('never'),
        'courses' => $courses,
    ];
}

// Consent.
$current = consent::current($id);
$consent = $current ? [
    'consenttext' => get_string(
        'consent_' . $current->status,
        'local_leadademy',
        (object) ['source' => s($current->source), 'time' => page::date((int) $current->timecreated)]
    ),
    'wording' => $current->wording,
] : false;

// Lists.
$lists = [];
foreach (lists::for_contact($id) as $listid => $list) {
    $lists[] = [
        'name' => format_string($list->name),
        'status' => get_string('liststatus_' . $list->status, 'local_leadademy'),
        'unsubscribeurl' => $canmanage && $list->status === lists::SUBSCRIBED ? (new moodle_url($url, ['action' => 'unsubscribe',
            'listid' => $listid, 'sesskey' => sesskey()]))->out(false) : '',
    ];
}

// Deals and tasks.
$candeals = has_capability('local/leadademy:managedeals', $context);
$deals = [];
if ($candeals) {
    foreach (deals::for_contact($id) as $deal) {
        $deals[] = [
            'url' => (new moodle_url('/local/leadademy/deal.php', ['id' => $deal->id]))->out(false),
            'name' => format_string($deal->name),
            'stage' => format_string($deal->stagename),
            'value' => deals::format_value($deal),
        ];
    }
}

// Sections from other plugins.
$hook = new \local_leadademy\hook\contact_page($contact, $url);
\core\di::get(\core\hook\manager::class)->dispatch($hook);
$sections = [];
foreach ($hook->get_sections() as [$heading, $html]) {
    $sections[] = ['heading' => $heading, 'html' => $html];
}

// Automations.
$canautomate = has_capability('local/leadademy:manageautomations', $context);
$runs = [];
$automationselect = '';
if ($canautomate) {
    $records = $DB->get_records_sql(
        "SELECT r.id, r.status, r.timecreated, r.automationid, a.name
           FROM {local_leadademy_automation_run} r
           JOIN {local_leadademy_automation} a ON a.id = r.automationid
          WHERE r.contactid = ?
       ORDER BY r.id DESC",
        [$id],
        0,
        20
    );
    foreach ($records as $run) {
        $runs[] = [
            'url' => (new moodle_url('/local/leadademy/automations.php', ['action' => 'view', 'id' => $run->automationid]))
                ->out(false),
            'name' => format_string($run->name),
            'status' => get_string('runstatus_' . $run->status, 'local_leadademy'),
            'time' => page::date((int) $run->timecreated),
        ];
    }
    $active = $DB->get_records_menu(
        'local_leadademy_automation',
        ['status' => local_leadademy\automations::ACTIVE],
        'name',
        'id, name'
    );
    if ($active) {
        $select = new single_select(
            new moodle_url('/local/leadademy/automations.php', ['action' => 'addcontact', 'contactid' => $id,
                'sesskey' => sesskey()]),
            'id',
            array_map('format_string', $active),
            '',
            ['' => get_string('addtoautomation', 'local_leadademy')]
        );
        $select->method = 'post';
        $select->set_label(get_string('addtoautomation', 'local_leadademy'), ['class' => 'visually-hidden sr-only']);
        $automationselect = $OUTPUT->render($select);
    }
}

// Timeline.
$entries = [];
foreach (activity::for_contact($id) as $entry) {
    $entries[] = [
        'time' => page::date((int) $entry->timecreated),
        'by' => $entry->userid && $entry->userid != $contact->userid ? ' · ' . page::user_name((int) $entry->userid) : '',
        'text' => activity::describe($entry),
        'note' => in_array($entry->type, activity::NOTE_TYPES, true),
    ];
}

echo page::header('index');
echo $OUTPUT->render_from_template('local_leadademy/contact', [
    'heading' => contacts::name($contact),
    'buttons' => $buttons,
    'narrow' => true,
    'details' => page::details($details),
    'account' => $account,
    'consent' => $consent,
    'prefsurl' => $canmanage ? tokens::url(tokens::PREFS, $id)->out(false) : '',
    'lists' => $lists,
    'candeals' => $candeals,
    'deals' => $deals,
    'adddeal' => $candeals ? $OUTPUT->single_button(
        new moodle_url('/local/leadademy/deal.php', ['action' => 'edit', 'contactid' => $id]),
        get_string('adddeal', 'local_leadademy'),
        'get',
        ['class' => 'mb-3']
    ) : '',
    'tasks' => $candeals ? page::task_list(tasks::search(['contactid' => $id, 'show' => 'open']), $url, true) : '',
    'addtask' => $candeals ? $OUTPUT->single_button(
        new moodle_url('/local/leadademy/tasks.php', ['action' => 'edit',
        'contactid' => $id, 'returnurl' => $url->out_as_local_url(false)]),
        get_string('addtask', 'local_leadademy'),
        'get',
        ['class' => 'mb-3']
    ) : '',
    'sections' => $sections,
    'canautomate' => $canautomate,
    'runs' => $runs,
    'automationselect' => $automationselect,
    'canmanage' => $canmanage,
    'action' => $url->out(false),
    'sesskey' => sesskey(),
    'notekinds' => page::options(['note' => get_string('note_note', 'local_leadademy'),
        'call' => get_string('note_call', 'local_leadademy'), 'meeting' => get_string('note_meeting', 'local_leadademy')], 'note'),
    'entries' => $entries,
]);
echo $OUTPUT->footer();
