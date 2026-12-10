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
    $buttons = $OUTPUT->single_button(new moodle_url($url, ['action' => 'edit', 'id' => $id]), get_string('settings'), 'get');
    if ($automation->status === automations::ACTIVE) {
        $buttons .= $OUTPUT->single_button(
            new moodle_url($url, ['action' => 'pause', 'id' => $id, 'sesskey' => sesskey()]),
            $str('pause'),
            'post'
        );
    } else {
        $buttons .= $OUTPUT->single_button(
            new moodle_url($url, ['action' => 'activate', 'id' => $id, 'sesskey' => sesskey()]),
            $str('activate'),
            'post',
            ['type' => 'primary']
        );
    }

    $goal = automations::goal($automation);
    $details = [
        ['label' => get_string('status', 'local_leadademy'), 'text' => $str('automationstatus_' . $automation->status)],
        ['label' => $str('trigger'), 'html' => automations::describe_trigger($automation)],
        ['label' => $str('entryrules'), 'text' => $automation->reentry
            ? $str('reentry_every', format_time((int) $automation->mingap)) : $str('reentry_once')],
        ['label' => $str('goal'), 'html' => $goal ? automations::describe_condition($goal) : ''],
    ];

    // Steps, with the steps in each branch under the step they belong to.
    $steps = array_values(automations::steps($id));
    $counts = $DB->get_records_sql_menu(
        "SELECT stepid, COUNT(1) FROM {local_leadademy_automation_run} WHERE automationid = ? AND status = ? GROUP BY stepid",
        [$id, engine::RUN_ACTIVE]
    );
    $addselect = function (int $parentid, string $branch) use ($url, $id, $str, $OUTPUT): string {
        $select = new single_select(
            new moodle_url($url, ['action' => 'step', 'id' => $id, 'parentid' => $parentid, 'branch' => $branch]),
            'type',
            automations::step_menu(),
            '',
            ['' => $str($parentid ? 'addstephere' : 'addstep')]
        );
        $select->set_label($str($parentid ? 'addstephere' : 'addstep'), ['class' => 'visually-hidden sr-only']);
        return $OUTPUT->render($select);
    };
    $steprows = [];
    $number = 0;
    $render = function (
        int $parentid,
        string $branch,
        int $depth
    ) use (
        &$render,
        &$number,
        &$steprows,
        $id,
        $url,
        $str,
        $counts,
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
            $icons .= page::actions(
                new moodle_url($url, ['action' => 'step', 'id' => $id, 'stepid' => $step->id]),
                new moodle_url($url, ['action' => 'deletestep', 'id' => $id, 'stepid' => $step->id]),
                $str('deletestepconfirm')
            );
            $config = automations::config($step);
            $stats = '';
            if ($step->type === 'email' && !empty($config['campaignid'])) {
                $stats = $str('stepemailstats', campaigns::stats(campaigns::get((int) $config['campaignid'])));
            }
            $steprows[] = [
                'stepid' => $step->id,
                'group' => $parentid . ':' . $branch,
                'number' => ++$number,
                'label' => automations::step_label($step),
                'stats' => $stats,
                'contacts' => (int) ($counts[$step->id] ?? 0),
                'icons' => $icons,
                'indent' => 1.5 * $depth,
            ];
            foreach (automations::branches($step) as $key => $name) {
                $steprows[] = ['branch' => [
                    'name' => $name,
                    'indent' => 1.5 * ($depth + 1),
                    'addselect' => $addselect((int) $step->id, (string) $key),
                ]];
                $render((int) $step->id, (string) $key, $depth + 1);
            }
        }
    };
    $render(0, '', 0);
    if ($steps) {
        $PAGE->requires->js_call_amd('local_leadademy/steps', 'init');
    }

    // Dry run.
    $email = optional_param('email', '', PARAM_EMAIL);
    $timecount = '';
    if (in_array($automation->triggertype, automations::TIME_TRIGGERS, true)) {
        [$where, $params] = engine::time_trigger_sql($automation);
        $count = $DB->count_records_sql("SELECT COUNT(1) FROM {local_leadademy_contact} c WHERE $where", $params);
        $timecount = $str('dryrun_timecount', $count);
    }
    $dryrunnotice = '';
    $dryrun = [];
    if ($email !== '') {
        $contact = contacts::get_by_email($email);
        if (!$contact) {
            $dryrunnotice = $OUTPUT->notification($str('dryrun_nocontact'), 'warning');
        } else {
            [$cannot, $lines] = engine::dry_run($automation, $contact);
            if ($cannot !== '') {
                $dryrunnotice = $OUTPUT->notification($str($cannot), 'info');
            }
            foreach ($lines as [$step, $outcome]) {
                $dryrun[] = ['step' => $step, 'outcome' => $outcome];
            }
        }
    }

    // Contacts in it.
    $runcounts = automations::run_counts($id);
    $summary = [];
    foreach ([engine::RUN_ACTIVE, engine::RUN_DONE, engine::RUN_GOAL, engine::RUN_EXITED, engine::RUN_STOPPED] as $status) {
        $summary[] = $str('runstatus_' . $status) . ': ' . (int) ($runcounts[$status] ?? 0);
    }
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
    $positions = array_flip(array_map(fn($s) => (int) $s->id, $steps));
    $runrows = [];
    foreach ($runs as $run) {
        $active = $run->status === engine::RUN_ACTIVE;
        $runrows[] = [
            'url' => (new moodle_url('/local/leadademy/contact.php', ['id' => $run->contactid]))->out(false),
            'name' => contacts::name($run),
            'status' => $str('runstatus_' . $run->status),
            'step' => $active && isset($positions[$run->stepid]) ? $positions[$run->stepid] + 1 : '-',
            'nextrun' => $active ? page::date((int) $run->nextrun) : '-',
            'entered' => page::date((int) $run->timecreated),
            'lasterror' => $run->lasterror,
            'stop' => $active ? $OUTPUT->action_icon(
                new moodle_url($url, ['action' => 'stoprun', 'id' => $id,
                'runid' => $run->id, 'sesskey' => sesskey()]),
                new pix_icon('t/block', $str('stoprun')),
                new confirm_action($str('stoprunconfirm'))
            ) : '',
        ];
    }

    echo page::header('automations');
    echo $OUTPUT->render_from_template('local_leadademy/automation', [
        'heading' => format_string($automation->name),
        'buttons' => $buttons,
        'details' => page::details($details),
        'steps' => $steprows,
        'addselect' => $addselect(0, ''),
        'formaction' => $url->out_omit_querystring(),
        'id' => $id,
        'email' => $email,
        'timecount' => $timecount,
        'dryrunnotice' => $dryrunnotice,
        'dryrun' => $dryrun,
        'summary' => implode(' · ', $summary),
        'runs' => $runrows,
    ]);
    echo $OUTPUT->footer();
    exit;
}

$rows = [];
foreach (automations::all() as $automation) {
    $counts = automations::run_counts((int) $automation->id);
    $active = (int) ($counts[engine::RUN_ACTIVE] ?? 0);
    $rows[] = [
        'name' => format_string($automation->name),
        'url' => (new moodle_url($url, ['action' => 'view', 'id' => $automation->id]))->out(false),
        'trigger' => automations::describe_trigger($automation),
        'status' => $str('automationstatus_' . $automation->status),
        'active' => $active,
        'finished' => array_sum($counts) - $active,
        'actions' => page::actions(
            new moodle_url($url, ['action' => 'edit', 'id' => $automation->id]),
            new moodle_url($url, ['action' => 'delete', 'id' => $automation->id])
        ),
    ];
}
$max = automations::types()->get_max_active();

echo page::header('automations');
echo $OUTPUT->render_from_template('local_leadademy/automations', [
    'button' => $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'edit']),
        $str('addautomation'),
        'get',
        ['type' => 'primary', 'class' => 'mb-3']
    ),
    'limit' => $max ? $str('activelimit', (object) ['max' => $max,
        'active' => $DB->count_records('local_leadademy_automation', ['status' => automations::ACTIVE])]) : '',
    'automations' => $rows,
]);
echo $OUTPUT->footer();
