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

echo page::header('index');
echo $OUTPUT->heading(s(contacts::name($contact)), 2);

if ($canmanage) {
    echo html_writer::start_div('mb-3 d-flex flex-wrap gap-2');
    echo $OUTPUT->single_button(new moodle_url('/local/leadademy/edit.php', ['id' => $id]), get_string('edit'), 'get');
    echo $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'delete', 'sesskey' => sesskey()]),
        get_string('delete'),
        'get',
        ['type' => 'danger']
    );
    echo html_writer::end_div();
}

echo html_writer::start_div('row');
echo html_writer::start_div('col-lg-5');

// Details.
$statuses = contacts::status_options();
$details = [
    get_string('email') => html_writer::link('mailto:' . $contact->email, s($contact->email)),
    get_string('phone') => s($contact->phone),
    get_string('status', 'local_leadademy') => $statuses[$contact->status] ?? s($contact->status),
    get_string('company', 'local_leadademy') => $contact->companyid
        ? html_writer::link(
            new moodle_url('/local/leadademy/company.php', ['id' => $contact->companyid]),
            format_string($DB->get_field('local_leadademy_company', 'name', ['id' => $contact->companyid]))
        )
        : '',
    get_string('owner', 'local_leadademy') => page::user_name((int) $contact->ownerid),
    get_string('source', 'local_leadademy') => s($contact->source),
    get_string('added', 'local_leadademy') => page::date((int) $contact->timecreated),
];
$values = fields::values(fields::CONTACT, $id);
foreach (fields::definitions(fields::CONTACT) as $field) {
    $details[format_string($field->name)] = fields::display($field, $values[$field->shortname] ?? null);
}
$tagnames = tags::for_contact($id);
$details[get_string('tags', 'local_leadademy')] = implode(' ', array_map(
    fn($t) => html_writer::span(format_string($t), 'badge bg-secondary badge-secondary'),
    $tagnames
));
echo html_writer::start_tag('dl', ['class' => 'row']);
foreach ($details as $label => $value) {
    echo html_writer::tag('dt', $label, ['class' => 'col-sm-4']);
    echo html_writer::tag('dd', $value === '' ? '-' : $value, ['class' => 'col-sm-8']);
}
echo html_writer::end_tag('dl');

// Moodle account and courses.
echo $OUTPUT->heading(get_string('moodleaccount', 'local_leadademy'), 3);
$user = $contact->userid ? core_user::get_user($contact->userid) : null;
if (!$user || $user->deleted) {
    echo html_writer::tag('p', get_string('noaccount', 'local_leadademy'), ['class' => 'text-muted']);
} else {
    $profile = html_writer::link(new moodle_url('/user/profile.php', ['id' => $user->id]), fullname($user));
    echo html_writer::tag('p', get_string('linkedto', 'local_leadademy', $profile)
        . ' · ' . get_string('lastaccess') . ': '
        . ($user->lastaccess ? page::date((int) $user->lastaccess) : get_string('never')));
    $courses = enrol_get_all_users_courses($user->id, false, 'enablecompletion');
    if ($courses) {
        $items = [];
        foreach ($courses as $course) {
            $progress = \core_completion\progress::get_course_progress_percentage($course, $user->id);
            $completed = $DB->record_exists_select(
                'course_completions',
                'course = ? AND userid = ? AND timecompleted > 0',
                [$course->id, $user->id]
            );
            $text = html_writer::link(new moodle_url('/course/view.php', ['id' => $course->id]), format_string($course->fullname));
            if ($completed) {
                $text .= ' ' . html_writer::span(get_string('completed', 'completion'), 'badge bg-success badge-success');
            } else if ($progress !== null) {
                $text .= ' ' . html_writer::span(round($progress) . '%', 'text-muted');
            }
            $items[] = $text;
        }
        echo html_writer::alist($items);
    } else {
        echo html_writer::tag('p', get_string('nocourses', 'local_leadademy'), ['class' => 'text-muted']);
    }
}

// Consent.
echo $OUTPUT->heading(get_string('consent', 'local_leadademy'), 3);
$current = consent::current($id);
if (!$current) {
    echo html_writer::tag('p', get_string('consentnone', 'local_leadademy'), ['class' => 'text-muted']);
} else {
    $a = (object) ['source' => s($current->source), 'time' => page::date((int) $current->timecreated)];
    echo html_writer::tag('p', get_string('consent_' . $current->status, 'local_leadademy', $a));
    if ($current->wording !== '') {
        echo html_writer::tag('blockquote', s($current->wording), ['class' => 'small text-muted border-start ps-2']);
    }
}
if ($canmanage) {
    echo html_writer::tag('p', html_writer::link(
        tokens::url(tokens::PREFS, $id),
        get_string('prefslinkstaff', 'local_leadademy'),
        ['target' => '_blank']
    ), ['class' => 'small']);
}

// Lists.
echo $OUTPUT->heading(get_string('lists', 'local_leadademy'), 3);
$memberships = lists::for_contact($id);
if (!$memberships) {
    echo html_writer::tag('p', get_string('nolists', 'local_leadademy'), ['class' => 'text-muted']);
} else {
    $items = [];
    foreach ($memberships as $listid => $list) {
        $text = format_string($list->name) . ' · ' . get_string('liststatus_' . $list->status, 'local_leadademy');
        if ($canmanage && $list->status === lists::SUBSCRIBED) {
            $text .= ' ' . html_writer::link(new moodle_url($url, ['action' => 'unsubscribe', 'listid' => $listid,
                'sesskey' => sesskey()]), get_string('unsubscribe', 'local_leadademy'), ['class' => 'small']);
        }
        $items[] = $text;
    }
    echo html_writer::alist($items);
}

// Deals and tasks.
if (has_capability('local/leadademy:managedeals', $context)) {
    echo $OUTPUT->heading(get_string('tab_deals', 'local_leadademy'), 3);
    $items = [];
    foreach (deals::for_contact($id) as $deal) {
        $items[] = html_writer::link(new moodle_url('/local/leadademy/deal.php', ['id' => $deal->id]), format_string($deal->name))
            . ' · ' . format_string($deal->stagename) . ' · ' . deals::format_value($deal);
    }
    echo $items ? html_writer::alist($items) : html_writer::tag(
        'p',
        get_string('nodeals', 'local_leadademy'),
        ['class' => 'text-muted']
    );
    echo $OUTPUT->single_button(
        new moodle_url('/local/leadademy/deal.php', ['action' => 'edit', 'contactid' => $id]),
        get_string('adddeal', 'local_leadademy'),
        'get',
        ['class' => 'mb-3']
    );

    echo $OUTPUT->heading(get_string('tab_tasks', 'local_leadademy'), 3);
    echo page::task_list(tasks::search(['contactid' => $id, 'show' => 'open']), $url, true);
    echo $OUTPUT->single_button(new moodle_url('/local/leadademy/tasks.php', ['action' => 'edit', 'contactid' => $id,
        'returnurl' => $url->out_as_local_url(false)]), get_string('addtask', 'local_leadademy'), 'get', ['class' => 'mb-3']);
}

// Sections from other plugins.
$hook = new \local_leadademy\hook\contact_page($contact, $url);
\core\di::get(\core\hook\manager::class)->dispatch($hook);
foreach ($hook->get_sections() as [$heading, $html]) {
    echo $OUTPUT->heading(s($heading), 3);
    echo html_writer::div($html, 'mb-3');
}

// Automations.
if (has_capability('local/leadademy:manageautomations', context_system::instance())) {
    echo $OUTPUT->heading(get_string('tab_automations', 'local_leadademy'), 3);
    $runs = $DB->get_records_sql(
        "SELECT r.id, r.status, r.timecreated, r.automationid, a.name
           FROM {local_leadademy_automation_run} r
           JOIN {local_leadademy_automation} a ON a.id = r.automationid
          WHERE r.contactid = ?
       ORDER BY r.id DESC",
        [$id],
        0,
        20
    );
    $items = [];
    foreach ($runs as $run) {
        $items[] = html_writer::link(
            new moodle_url('/local/leadademy/automations.php', ['action' => 'view', 'id' => $run->automationid]),
            format_string($run->name)
        ) . ' · ' . get_string('runstatus_' . $run->status, 'local_leadademy') . ' · ' . page::date((int) $run->timecreated);
    }
    echo $items ? html_writer::alist($items) : html_writer::tag(
        'p',
        get_string('noruns', 'local_leadademy'),
        ['class' => 'text-muted']
    );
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
        echo $OUTPUT->render($select);
    }
}
echo html_writer::end_div();

// Timeline.
echo html_writer::start_div('col-lg-7');
echo $OUTPUT->heading(get_string('timeline', 'local_leadademy'), 3);
if ($canmanage) {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'mb-3']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'note']);
    echo html_writer::label(
        get_string('addnote', 'local_leadademy'),
        'leadademy-note',
        false,
        ['class' => 'sr-only visually-hidden']
    );
    echo html_writer::tag('textarea', '', ['name' => 'note', 'id' => 'leadademy-note', 'rows' => 2, 'class' => 'form-control mb-2',
        'placeholder' => get_string('addnote', 'local_leadademy'), 'required' => 'required']);
    echo html_writer::start_div('d-flex gap-2 align-items-center');
    echo html_writer::label(
        get_string('notekind', 'local_leadademy'),
        'leadademy-notekind',
        false,
        ['class' => 'sr-only visually-hidden']
    );
    echo html_writer::select(
        ['note' => get_string('note_note', 'local_leadademy'), 'call' => get_string('note_call', 'local_leadademy'),
            'meeting' => get_string('note_meeting', 'local_leadademy')],
        'kind',
        'note',
        false,
        ['id' => 'leadademy-notekind', 'class' => 'form-select custom-select form-select-sm custom-select-sm w-auto']
    );
    echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('addnote', 'local_leadademy'),
        'class' => 'btn btn-secondary btn-sm']);
    echo html_writer::end_div();
    echo html_writer::end_tag('form');
}
$entries = activity::for_contact($id);
if (!$entries) {
    echo html_writer::tag('p', get_string('noactivity', 'local_leadademy'), ['class' => 'text-muted']);
} else {
    echo html_writer::start_tag('ul', ['class' => 'list-unstyled']);
    foreach ($entries as $entry) {
        $by = $entry->userid && $entry->userid != $contact->userid ? ' · ' . page::user_name((int) $entry->userid) : '';
        $text = in_array($entry->type, activity::NOTE_TYPES, true)
            ? html_writer::tag('div', nl2br(s(activity::describe($entry))), ['class' => 'border-start border-3 ps-2'])
            : s(activity::describe($entry));
        echo html_writer::tag(
            'li',
            html_writer::div(page::date((int) $entry->timecreated) . $by, 'small text-muted') . $text,
            ['class' => 'mb-2']
        );
    }
    echo html_writer::end_tag('ul');
}
echo html_writer::end_div();
echo html_writer::end_div();

echo $OUTPUT->footer();
