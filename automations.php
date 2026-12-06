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
 * Automations: list, settings, steps, who is in them and a dry run.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\automation\engine;
use local_leadademy\automations;
use local_leadademy\campaigns;
use local_leadademy\contacts;
use local_leadademy\form\automation_form;
use local_leadademy\form\step_form;
use local_leadademy\output\page;
use local_leadademy\tags;
use local_leadademy\templates;

$action = optional_param('action', '', PARAM_ALPHA);
// Step forms send the automation as automationid.
$id = optional_param('id', 0, PARAM_INT) ?: optional_param('automationid', 0, PARAM_INT);

page::setup('automations', 'manageautomations', array_filter(['action' => $action, 'id' => $id]));
$url = new moodle_url('/local/leadademy/automations.php');
$PAGE->navbar->add(get_string('tab_automations', 'local_leadademy'), $url);
$viewurl = new moodle_url($url, ['action' => 'view', 'id' => $id]);
$str = fn($s, $a = null) => get_string($s, 'local_leadademy', $a);

if ($action === 'edit') {
    $automation = $id ? automations::get($id) : null;
    $mform = new automation_form($PAGE->url);
    if ($automation) {
        $mform->set_data(automation_form::from_record($automation));
    }
    if ($mform->is_cancelled()) {
        redirect($id ? $viewurl : $url);
    }
    if ($data = $mform->get_data()) {
        $id = automations::save(automation_form::to_record($data));
        redirect(
            new moodle_url($url, ['action' => 'view', 'id' => $id]),
            get_string('changessaved'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo page::header('automations');
    echo $OUTPUT->heading($str($id ? 'editautomation' : 'addautomation'), 2);
    $mform->display();
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'step') {
    $automation = automations::get($id);
    $stepid = optional_param('stepid', 0, PARAM_INT);
    $step = $stepid ? automations::step($stepid) : null;
    $type = $step ? $step->type : required_param('type', PARAM_RAW_TRIMMED);
    if (!isset(automations::step_menu()[$type])) {
        throw new moodle_exception('error_unknownstep', 'local_leadademy', '', s($type));
    }
    $mform = new step_form($url, ['type' => $type, 'automationid' => $id, 'isnew' => !$step]);
    $defaults = ['automationid' => $id, 'stepid' => $stepid, 'type' => $type, 'action' => 'step',
        'parentid' => optional_param('parentid', 0, PARAM_INT), 'branch' => optional_param('branch', '', PARAM_ALPHANUM)];
    if ($step) {
        $config = automations::config($step);
        $defaults += $config;
        if ($type === 'email' && ($campaign = campaigns::get((int) ($config['campaignid'] ?? 0), IGNORE_MISSING))) {
            $defaults += ['subject' => $campaign->subject, 'body_editor' => ['text' => $campaign->body,
                'format' => FORMAT_HTML]];
        }
    }
    $mform->set_data($defaults);
    if ($mform->is_cancelled()) {
        redirect($viewurl);
    }
    if ($data = $mform->get_data()) {
        $config = step_form::config_from($type, $data);
        if ($type === 'email') {
            $config = $step ? automations::config($step) : [];
            $subject = trim($data->subject);
            $body = $data->body_editor['text'];
            if (!empty($data->templateid)) {
                $template = templates::get((int) $data->templateid);
                $subject = $subject !== '' ? $subject : $template->subject;
                $body = trim(strip_tags($body)) !== '' ? $body : $template->body;
            }
            $config['campaignid'] = campaigns::save_automation_email((object) [
                'id' => $config['campaignid'] ?? 0,
                'name' => format_string($automation->name) . ': ' . $subject,
                'subject' => $subject,
                'body' => $body,
            ]);
        }
        if ($type === 'addtag' && trim($data->newtag ?? '') !== '') {
            $config['id'] = tags::id_for(trim($data->newtag));
        }
        automations::save_step($id, $type, $config, $stepid, (int) $data->parentid, (string) $data->branch);
        redirect($viewurl, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo page::header('automations');
    echo $OUTPUT->heading(format_string($automation->name), 2);
    $mform->display();
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'delete') {
    require_sesskey();
    $automation = automations::get($id);
    if (!optional_param('confirm', 0, PARAM_BOOL)) {
        echo page::header('automations');
        echo $OUTPUT->confirm(
            $str('deleteautomationconfirm', format_string($automation->name)),
            new moodle_url($url, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
            $url
        );
        echo $OUTPUT->footer();
        exit;
    }
    automations::delete($id);
    redirect($url);
}

if (in_array($action, ['activate', 'pause', 'deletestep', 'up', 'down', 'stoprun', 'addcontact'], true)) {
    require_sesskey();
    $message = '';
    $back = $viewurl;
    switch ($action) {
        case 'activate':
            try {
                automations::activate($id);
            } catch (moodle_exception $e) {
                $message = $e->getMessage();
            }
            break;
        case 'pause':
            automations::pause($id);
            break;
        case 'deletestep':
            automations::delete_step(required_param('stepid', PARAM_INT));
            break;
        case 'up':
        case 'down':
            automations::move_step(required_param('stepid', PARAM_INT), $action === 'up' ? -1 : 1);
            break;
        case 'stoprun':
            engine::stop(required_param('runid', PARAM_INT));
            break;
        case 'addcontact':
            $contactid = required_param('contactid', PARAM_INT);
            $back = new moodle_url('/local/leadademy/contact.php', ['id' => $contactid]);
            $automation = automations::get($id);
            $cannot = engine::cannot_enter($automation, contacts::get($contactid));
            $message = $cannot === '' && engine::enter($automation, $contactid) ? $str('contactadded') : $str($cannot);
            redirect($back, $message, null, $cannot === '' ? \core\output\notification::NOTIFY_SUCCESS
                : \core\output\notification::NOTIFY_WARNING);
    }
    redirect($back, $message, null, \core\output\notification::NOTIFY_ERROR);
}

if ($action === 'view') {
    $automation = automations::get($id);
    echo page::header('automations');
    echo $OUTPUT->heading(format_string($automation->name), 2);

    echo html_writer::start_div('mb-3 d-flex flex-wrap gap-2');
    echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'edit', 'id' => $id]), get_string('settings'), 'get');
    if ($automation->status === automations::ACTIVE) {
        echo $OUTPUT->single_button(
            new moodle_url($url, ['action' => 'pause', 'id' => $id, 'sesskey' => sesskey()]),
            $str('pause'),
            'post'
        );
    } else {
        echo $OUTPUT->single_button(
            new moodle_url($url, ['action' => 'activate', 'id' => $id, 'sesskey' => sesskey()]),
            $str('activate'),
            'post',
            ['type' => 'primary']
        );
    }
    echo html_writer::end_div();

    $goal = automations::goal($automation);
    $details = [
        get_string('status', 'local_leadademy') => $str('automationstatus_' . $automation->status),
        $str('trigger') => automations::describe_trigger($automation),
        $str('entryrules') => $automation->reentry ? $str('reentry_every', format_time((int) $automation->mingap))
            : $str('reentry_once'),
        $str('goal') => $goal ? automations::describe_condition($goal) : '-',
    ];
    echo html_writer::start_tag('dl', ['class' => 'row']);
    foreach ($details as $label => $value) {
        echo html_writer::tag('dt', $label, ['class' => 'col-sm-3']) . html_writer::tag('dd', $value, ['class' => 'col-sm-9']);
    }
    echo html_writer::end_tag('dl');

    // Steps, with the steps in each branch under the step they belong to.
    echo $OUTPUT->heading($str('steps'), 3);
    $steps = array_values(automations::steps($id));
    $counts = $DB->get_records_sql_menu(
        "SELECT stepid, COUNT(1) FROM {local_leadademy_automation_run} WHERE automationid = ? AND status = ? GROUP BY stepid",
        [$id, engine::RUN_ACTIVE]
    );
    $addselect = function (int $parentid, string $branch) use ($url, $id, $str): single_select {
        $select = new single_select(
            new moodle_url($url, ['action' => 'step', 'id' => $id, 'parentid' => $parentid, 'branch' => $branch]),
            'type',
            automations::step_menu(),
            '',
            ['' => $str($parentid ? 'addstephere' : 'addstep')]
        );
        $select->set_label($str($parentid ? 'addstephere' : 'addstep'), ['class' => 'visually-hidden sr-only']);
        return $select;
    };
    if (!$steps) {
        echo html_writer::tag('p', $str('nosteps'), ['class' => 'text-muted']);
    } else {
        $table = new html_table();
        $table->attributes['class'] = 'generaltable table-sm';
        $table->head = ['#', $str('step'), $str('contactshere'), ''];
        $table->colclasses = ['', '', '', 'text-nowrap'];
        $number = 0;
        $indent = fn(int $depth) => ['style' => 'padding-left: ' . (1.5 * $depth) . 'rem'];
        $render = function (
            int $parentid,
            string $branch,
            int $depth
        ) use (
            &$render,
            &$number,
            $table,
            $id,
            $url,
            $str,
            $counts,
            $indent,
            $addselect,
            $OUTPUT
        ): void {
            $siblings = array_values(automations::siblings($id, $parentid, $branch));
            foreach ($siblings as $i => $step) {
                $icons = '';
                if ($i > 0) {
                    $icons .= $OUTPUT->action_icon(new moodle_url($url, ['action' => 'up', 'id' => $id, 'stepid' => $step->id,
                        'sesskey' => sesskey()]), new pix_icon('t/up', get_string('moveup')));
                }
                if ($i < count($siblings) - 1) {
                    $icons .= $OUTPUT->action_icon(new moodle_url($url, ['action' => 'down', 'id' => $id,
                        'stepid' => $step->id, 'sesskey' => sesskey()]), new pix_icon('t/down', get_string('movedown')));
                }
                $icons .= $OUTPUT->action_icon(
                    new moodle_url($url, ['action' => 'step', 'id' => $id, 'stepid' => $step->id]),
                    new pix_icon('t/edit', get_string('edit'))
                );
                $icons .= $OUTPUT->action_icon(
                    new moodle_url($url, ['action' => 'deletestep', 'id' => $id,
                    'stepid' => $step->id, 'sesskey' => sesskey()]),
                    new pix_icon('t/delete', get_string('delete')),
                    new confirm_action($str('deletestepconfirm'))
                );
                $label = automations::step_label($step);
                $config = automations::config($step);
                if ($step->type === 'email' && !empty($config['campaignid'])) {
                    $stats = campaigns::stats(campaigns::get((int) $config['campaignid']));
                    $label .= html_writer::div($str('stepemailstats', $stats), 'small text-muted');
                }
                $row = new html_table_row([++$number, html_writer::div($label, '', $indent($depth)),
                    (int) ($counts[$step->id] ?? 0), $icons]);
                $row->attributes['data-stepid'] = $step->id;
                $row->attributes['data-group'] = $parentid . ':' . $branch;
                $table->data[] = $row;
                foreach (automations::branches($step) as $key => $name) {
                    $head = html_writer::span($str('branchsteps', $name), 'fw-bold font-weight-bold me-2 mr-2') .
                        $OUTPUT->render($addselect((int) $step->id, (string) $key));
                    $head = html_writer::div($head, 'd-flex flex-wrap align-items-center', $indent($depth + 1));
                    $table->data[] = new html_table_row(['', $head, '', '']);
                    $render((int) $step->id, (string) $key, $depth + 1);
                }
            }
        };
        $render(0, '', 0);
        $table->attributes['data-region'] = 'leadademy-steps';
        echo html_writer::table($table);
        $PAGE->requires->js_call_amd('local_leadademy/steps', 'init');
    }
    echo html_writer::div($OUTPUT->render($addselect(0, '')), 'mb-4');

    // Dry run.
    echo $OUTPUT->heading($str('dryrun'), 3);
    $email = optional_param('email', '', PARAM_EMAIL);
    echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out_omit_querystring(),
        'class' => 'd-flex flex-wrap gap-2 align-items-center mb-2']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'view']);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id]);
    echo html_writer::label($str('dryrun_email'), 'dryrunemail', false, ['class' => 'me-1 mr-1']);
    echo html_writer::empty_tag('input', ['type' => 'email', 'name' => 'email', 'id' => 'dryrunemail', 'value' => $email,
        'class' => 'form-control w-auto']);
    echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => $str('dryrun_go'), 'class' => 'btn btn-secondary']);
    echo html_writer::end_tag('form');
    if (in_array($automation->triggertype, automations::TIME_TRIGGERS, true)) {
        [$where, $params] = engine::time_trigger_sql($automation);
        $count = $DB->count_records_sql("SELECT COUNT(1) FROM {local_leadademy_contact} c WHERE $where", $params);
        echo html_writer::tag('p', $str('dryrun_timecount', $count), ['class' => 'text-muted']);
    }
    if ($email !== '') {
        $contact = contacts::get_by_email($email);
        if (!$contact) {
            echo $OUTPUT->notification($str('dryrun_nocontact'), 'warning');
        } else {
            [$cannot, $lines] = engine::dry_run($automation, $contact);
            if ($cannot !== '') {
                echo $OUTPUT->notification($str($cannot), 'info');
            }
            $table = new html_table();
            $table->attributes['class'] = 'generaltable table-sm';
            $table->head = [$str('step'), $str('dryrun_outcome')];
            $table->data = $lines;
            echo html_writer::table($table);
        }
    }

    // Contacts in it.
    echo $OUTPUT->heading($str('automationcontacts'), 3);
    $counts = automations::run_counts($id);
    $summary = [];
    foreach ([engine::RUN_ACTIVE, engine::RUN_DONE, engine::RUN_GOAL, engine::RUN_EXITED, engine::RUN_STOPPED] as $status) {
        $summary[] = $str('runstatus_' . $status) . ': ' . (int) ($counts[$status] ?? 0);
    }
    echo html_writer::tag('p', implode(' · ', $summary));
    $runs = $DB->get_records_sql(
        "SELECT r.*, c.email, c.firstname, c.lastname
           FROM {local_leadademy_automation_run} r
           JOIN {local_leadademy_contact} c ON c.id = r.contactid
          WHERE r.automationid = ?
       ORDER BY r.timemodified DESC, r.id DESC",
        [$id],
        0,
        100
    );
    if ($runs) {
        $positions = array_flip(array_map(fn($s) => (int) $s->id, $steps));
        $table = new html_table();
        $table->attributes['class'] = 'generaltable table-sm';
        $table->head = [$str('contact'), get_string('status', 'local_leadademy'), $str('step'), $str('nextrun'),
            $str('entered'), $str('lasterror'), ''];
        foreach ($runs as $run) {
            $active = $run->status === engine::RUN_ACTIVE;
            $table->data[] = [
                html_writer::link(
                    new moodle_url('/local/leadademy/contact.php', ['id' => $run->contactid]),
                    s(contacts::name($run))
                ),
                $str('runstatus_' . $run->status),
                $active && isset($positions[$run->stepid]) ? $positions[$run->stepid] + 1 : '-',
                $active ? page::date((int) $run->nextrun) : '-',
                page::date((int) $run->timecreated),
                s($run->lasterror),
                $active ? $OUTPUT->action_icon(
                    new moodle_url($url, ['action' => 'stoprun', 'id' => $id,
                    'runid' => $run->id, 'sesskey' => sesskey()]),
                    new pix_icon('t/block', $str('stoprun')),
                    new confirm_action($str('stoprunconfirm'))
                ) : '',
            ];
        }
        echo html_writer::table($table);
    }
    echo $OUTPUT->footer();
    exit;
}

echo page::header('automations');
echo $OUTPUT->heading(get_string('tab_automations', 'local_leadademy'), 2);
echo $OUTPUT->single_button(
    new moodle_url($url, ['action' => 'edit']),
    $str('addautomation'),
    'get',
    ['type' => 'primary', 'class' => 'mb-3']
);
$max = automations::types()->get_max_active();
if ($max) {
    echo html_writer::tag(
        'p',
        $str('activelimit', (object) ['max' => $max,
        'active' => $DB->count_records('local_leadademy_automation', ['status' => automations::ACTIVE])]),
        ['class' => 'text-muted']
    );
}
$records = automations::all();
if (!$records) {
    echo html_writer::tag('p', $str('noautomations'), ['class' => 'text-muted']);
} else {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = [get_string('name'), $str('trigger'), get_string('status', 'local_leadademy'),
        $str('runstatus_active'), $str('runsfinished'), ''];
    foreach ($records as $automation) {
        $counts = automations::run_counts((int) $automation->id);
        $active = (int) ($counts[engine::RUN_ACTIVE] ?? 0);
        $table->data[] = [
            html_writer::link(
                new moodle_url($url, ['action' => 'view', 'id' => $automation->id]),
                format_string($automation->name)
            ),
            automations::describe_trigger($automation),
            $str('automationstatus_' . $automation->status),
            $active,
            array_sum($counts) - $active,
            $OUTPUT->action_icon(
                new moodle_url($url, ['action' => 'edit', 'id' => $automation->id]),
                new pix_icon('t/edit', get_string('edit'))
            )
            . $OUTPUT->action_icon(
                new moodle_url($url, ['action' => 'delete', 'id' => $automation->id, 'sesskey' => sesskey()]),
                new pix_icon('t/delete', get_string('delete'))
            ),
        ];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
