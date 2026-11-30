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
 * Campaigns: list, write, test, send or schedule, and results.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\campaign\mailer;
use local_leadademy\campaign\renderer;
use local_leadademy\campaigns;
use local_leadademy\contacts;
use local_leadademy\form\campaign_form;
use local_leadademy\form\schedule_form;
use local_leadademy\lists;
use local_leadademy\output\page;
use local_leadademy\segments;
use local_leadademy\templates;

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);

page::setup('campaigns', 'managecampaigns', array_filter(['action' => $action, 'id' => $id]));
$url = new moodle_url('/local/leadademy/campaigns.php');
$viewurl = new moodle_url($url, ['action' => 'view', 'id' => $id]);
$notify = fn($text, $type = \core\output\notification::NOTIFY_SUCCESS) => redirect($viewurl, $text, null, $type);

if ($action === 'edit') {
    $campaign = $id ? campaigns::get($id) : null;
    $mform = new campaign_form($PAGE->url, ['id' => $id]);
    if ($campaign) {
        $mform->set_data((array) $campaign + ['listids' => campaigns::listids($campaign),
            'body_editor' => ['text' => $campaign->body, 'format' => FORMAT_HTML]]);
    }
    if ($mform->is_cancelled()) {
        redirect($campaign ? $viewurl : $url);
    }
    if ($data = $mform->get_data()) {
        $data->body = $data->body_editor['text'];
        if (!empty($data->templateid)) {
            $template = templates::get((int) $data->templateid);
            $data->subject = trim($data->subject) !== '' ? $data->subject : $template->subject;
            $data->body = trim(strip_tags($data->body)) !== '' ? $data->body : $template->body;
        }
        $id = campaigns::save($data);
        redirect(
            new moodle_url($url, ['action' => 'view', 'id' => $id]),
            get_string('changessaved'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo page::header('campaigns');
    echo $OUTPUT->heading(get_string($id ? 'editcampaign' : 'addcampaign', 'local_leadademy'), 2);
    $mform->display();
    echo $OUTPUT->footer();
    exit;
}

$campaign = $id ? campaigns::get($id) : null;
if ($campaign && in_array($action, ['sendtest', 'sendnow', 'schedule', 'unschedule', 'cancel', 'duplicate', 'delete'], true)) {
    require_sesskey();
    switch ($action) {
        case 'sendtest':
            $email = required_param('email', PARAM_EMAIL);
            if ($missing = mailer::missing_setting()) {
                $notify(get_string($missing, 'local_leadademy'), \core\output\notification::NOTIFY_ERROR);
            }
            $error = campaigns::send_test($campaign, $email);
            $error === '' ? $notify(get_string('testsent', 'local_leadademy', s($email)))
                : $notify(get_string('sendfailed', 'local_leadademy', s($error)), \core\output\notification::NOTIFY_ERROR);
            break;
        case 'sendnow':
            if (!optional_param('confirm', 0, PARAM_BOOL)) {
                echo page::header('campaigns');
                echo $OUTPUT->confirm(
                    get_string('sendnowconfirm', 'local_leadademy', campaigns::audience_count($campaign)),
                    new moodle_url($url, ['action' => 'sendnow', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
                    $viewurl
                );
                echo $OUTPUT->footer();
                exit;
            }
            campaigns::schedule($id, time());
            $notify(get_string('sendingstarted', 'local_leadademy'));
            break;
        case 'schedule':
            $form = new schedule_form($PAGE->url);
            if ($data = $form->get_data()) {
                campaigns::schedule($id, (int) $data->timescheduled);
                $notify(get_string('scheduled', 'local_leadademy', userdate($data->timescheduled)));
            }
            $notify(get_string('sendatpast', 'local_leadademy'), \core\output\notification::NOTIFY_ERROR);
            break;
        case 'unschedule':
            campaigns::unschedule($id);
            $notify(get_string('unscheduled', 'local_leadademy'));
            break;
        case 'cancel':
            campaigns::cancel($id);
            $notify(get_string('campaigncancelled', 'local_leadademy'));
            break;
        case 'duplicate':
            redirect(new moodle_url($url, ['action' => 'edit', 'id' => campaigns::duplicate($id)]));
            break;
        case 'delete':
            if (!optional_param('confirm', 0, PARAM_BOOL)) {
                echo page::header('campaigns');
                echo $OUTPUT->confirm(
                    get_string('deletecampaignconfirm', 'local_leadademy', format_string($campaign->name)),
                    new moodle_url($url, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
                    $viewurl
                );
                echo $OUTPUT->footer();
                exit;
            }
            campaigns::delete($id);
            redirect($url);
    }
}

if ($campaign) {
    $editable = in_array($campaign->status, [campaigns::DRAFT, campaigns::SCHEDULED], true);
    $PAGE->navbar->add(get_string('tab_campaigns', 'local_leadademy'), $url);
    $PAGE->navbar->add(format_string($campaign->name));
    echo page::header('campaigns');
    echo $OUTPUT->heading(format_string($campaign->name), 2);
    if ($editable && ($missing = mailer::missing_setting())) {
        echo $OUTPUT->notification(get_string($missing, 'local_leadademy') . ' '
            . html_writer::link(
                new moodle_url('/admin/settings.php', ['section' => 'local_leadademy']),
                get_string('settings', 'local_leadademy')
            ), 'warning', false);
    }

    $audience = [];
    $listnames = lists::menu();
    foreach (campaigns::listids($campaign) as $listid) {
        $audience[] = get_string('cond_list', 'local_leadademy', format_string($listnames[$listid] ?? '?'));
    }
    if ($campaign->segmentid) {
        $segmentnames = segments::menu();
        $audience[] = get_string('insegment', 'local_leadademy', format_string($segmentnames[$campaign->segmentid] ?? '?'));
    }
    $details = [
        get_string('status', 'local_leadademy') => get_string('campaignstatus_' . $campaign->status, 'local_leadademy'),
        get_string('subject', 'local_leadademy') => s($campaign->subject),
        get_string('audience', 'local_leadademy') => implode(' · ', $audience),
    ];
    if ($editable) {
        $details[get_string('recipientsnow', 'local_leadademy')] = campaigns::audience_count($campaign);
    }
    if ($campaign->status === campaigns::SCHEDULED) {
        $details[get_string('sendat', 'local_leadademy')] = userdate($campaign->timescheduled);
    }
    if ($campaign->timestarted) {
        $details[get_string('started', 'local_leadademy')] = userdate($campaign->timestarted);
    }
    if ($campaign->timefinished) {
        $details[get_string('finished', 'local_leadademy')] = userdate($campaign->timefinished);
    }
    echo html_writer::start_tag('dl', ['class' => 'row']);
    foreach ($details as $label => $value) {
        echo html_writer::tag('dt', $label, ['class' => 'col-sm-3']);
        echo html_writer::tag('dd', $value === '' ? '-' : $value, ['class' => 'col-sm-9']);
    }
    echo html_writer::end_tag('dl');

    // Actions.
    $button = fn($action, $string, $type = 'secondary', $method = 'post') => $OUTPUT->single_button(
        new moodle_url($url, ['action' => $action, 'id' => $id, 'sesskey' => sesskey()]),
        get_string($string, 'local_leadademy'),
        $method,
        ['type' => $type]
    );
    echo html_writer::start_div('d-flex flex-wrap gap-2 mb-3');
    if ($editable) {
        echo $OUTPUT->single_button(new moodle_url($url, ['action' => 'edit', 'id' => $id]), get_string('edit'), 'get');
        if ($campaign->status === campaigns::DRAFT) {
            echo $button('sendnow', 'sendnow', 'primary', 'get');
        } else {
            echo $button('unschedule', 'unschedule');
        }
    }
    if ($campaign->status === campaigns::SENDING || $campaign->status === campaigns::SCHEDULED) {
        echo $button('cancel', 'cancelcampaign', 'danger');
    }
    echo $button('duplicate', 'duplicate');
    if ($campaign->status !== campaigns::SENDING) {
        echo $button('delete', 'deletecampaign', 'danger', 'get');
    }
    echo html_writer::end_div();

    if ($editable) {
        // Test email and schedule.
        echo html_writer::start_div('row mb-3');
        echo html_writer::start_div('col-md-6');
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-flex gap-2']);
        foreach (['action' => 'sendtest', 'id' => $id, 'sesskey' => sesskey()] as $name => $value) {
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
        }
        echo html_writer::label(
            get_string('testto', 'local_leadademy'),
            'leadademy-testemail',
            false,
            ['class' => 'sr-only visually-hidden']
        );
        echo html_writer::empty_tag('input', ['type' => 'email', 'name' => 'email', 'id' => 'leadademy-testemail',
            'value' => $USER->email, 'class' => 'form-control', 'required' => 'required']);
        echo html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('sendtest', 'local_leadademy'),
            'class' => 'btn btn-secondary text-nowrap']);
        echo html_writer::end_tag('form');
        echo html_writer::end_div();
        echo html_writer::start_div('col-md-6');
        if ($campaign->status === campaigns::DRAFT) {
            $form = new schedule_form(new moodle_url($url, ['sesskey' => sesskey()]));
            $form->set_data(['id' => $id]);
            $form->display();
        }
        echo html_writer::end_div();
        echo html_writer::end_div();
    }

    if (!$editable) {
        $stats = campaigns::stats($campaign);
        $rate = fn($n) => $stats->sent ? round(100 * $n / $stats->sent) . '%' : '-';
        echo $OUTPUT->heading(get_string('results', 'local_leadademy'), 3);
        $tiles = [
            'stat_sent' => $stats->sent,
            'stat_opened' => $stats->opened . ' (' . $rate($stats->opened) . ')',
            'stat_clicked' => $stats->clicked . ' (' . $rate($stats->clicked) . ')',
            'stat_unsubscribed' => $stats->unsubscribed,
            'stat_enrolled' => $stats->enrolled,
            'stat_failed' => $stats->failed,
            'stat_skipped' => $stats->skipped,
            'stat_queued' => $stats->queued,
        ];
        if ($stats->held) {
            $tiles['stat_held'] = $stats->held;
        }
        echo html_writer::start_div('d-flex flex-wrap gap-3 mb-3');
        foreach ($tiles as $string => $value) {
            echo html_writer::div(
                html_writer::div(get_string($string, 'local_leadademy'), 'small text-muted')
                . html_writer::div($value, 'fs-4 fw-bold'),
                'border rounded p-2 px-3'
            );
        }
        echo html_writer::end_div();
        if (!get_config('local_leadademy', 'tracking')) {
            echo html_writer::tag('p', get_string('trackingoff', 'local_leadademy'), ['class' => 'small text-muted']);
        }
        if ($stats->links) {
            $table = new html_table();
            $table->attributes['class'] = 'generaltable table-sm';
            $table->head = [get_string('link', 'local_leadademy'), get_string('stat_clicks', 'local_leadademy')];
            foreach ($stats->links as $link => $clicks) {
                $table->data[] = [s(shorten_text($link, 90)), $clicks];
            }
            echo html_writer::table($table);
        }
        if ($stats->failed) {
            $errors = $DB->get_records_sql_menu("SELECT error, COUNT(1) FROM {local_leadademy_campaign_send}
                                                  WHERE campaignid = ? AND status = 'failed' GROUP BY error", [$id], 0, 5);
            foreach ($errors as $error => $count) {
                echo $OUTPUT->notification(s($error) . " ($count)", 'error', false);
            }
        }
        foreach (campaigns::extensions() as $extension) {
            echo $extension->results($campaign);
        }
    }

    // Preview for the current user.
    echo $OUTPUT->heading(get_string('preview'), 3);
    $me = contacts::get_by_email($USER->email) ?? (object) ['id' => 0, 'email' => $USER->email,
        'firstname' => $USER->firstname, 'lastname' => $USER->lastname];
    $me->companyname = '';
    [$subject, $html] = renderer::render($campaign, $me, 0);
    echo html_writer::tag('p', html_writer::tag('strong', get_string('subject', 'local_leadademy') . ': ') . s($subject));
    echo html_writer::tag('iframe', '', ['srcdoc' => $html, 'sandbox' => '', 'title' => get_string('preview'),
        'class' => 'w-100 border rounded', 'style' => 'height:600px;background:#f4f4f5']);
    echo $OUTPUT->footer();
    exit;
}

// The list.
echo page::header('campaigns');
echo html_writer::start_div('d-flex gap-2 mb-3');
echo $OUTPUT->single_button(
    new moodle_url($url, ['action' => 'edit']),
    get_string('addcampaign', 'local_leadademy'),
    'get',
    ['type' => 'primary']
);
echo $OUTPUT->single_button(new moodle_url('/local/leadademy/templates.php'), get_string('templates', 'local_leadademy'), 'get');
echo html_writer::end_div();
if ($missing = mailer::missing_setting()) {
    echo $OUTPUT->notification(get_string($missing, 'local_leadademy') . ' '
        . html_writer::link(
            new moodle_url('/admin/settings.php', ['section' => 'local_leadademy']),
            get_string('settings', 'local_leadademy')
        ), 'warning', false);
}
$records = campaigns::all();
if (!$records) {
    echo html_writer::tag('p', get_string('nocampaigns', 'local_leadademy'), ['class' => 'text-muted']);
} else {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = [get_string('name'), get_string('status', 'local_leadademy'), get_string('stat_sent', 'local_leadademy'),
        get_string('stat_opened', 'local_leadademy'), get_string('stat_clicked', 'local_leadademy'), get_string('date')];
    foreach ($records as $record) {
        $stats = $record->status === campaigns::DRAFT ? null : campaigns::stats($record);
        $rate = fn($n) => $stats && $stats->sent ? round(100 * $n / $stats->sent) . '%' : '-';
        $time = $record->timefinished ?: ($record->timestarted ?: ($record->timescheduled ?: $record->timemodified));
        $table->data[] = [
            html_writer::link(new moodle_url($url, ['action' => 'view', 'id' => $record->id]), format_string($record->name)),
            get_string('campaignstatus_' . $record->status, 'local_leadademy'),
            $stats ? $stats->sent : '-',
            $stats ? $rate($stats->opened) : '-',
            $stats ? $rate($stats->clicked) : '-',
            userdate((int) $time, get_string('strftimedatefullshort', 'langconfig')),
        ];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
