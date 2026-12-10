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

/**
 * The notification about a missing mail setting, with a link to the settings.
 *
 * @param string $missing String id from mailer::missing_setting().
 * @return string
 */
function local_leadademy_mail_notice(string $missing): string {
    global $OUTPUT;
    return $OUTPUT->notification(get_string($missing, 'local_leadademy') . ' ' . $OUTPUT->action_link(
        new moodle_url('/admin/settings.php', ['section' => 'local_leadademy']),
        get_string('settings', 'local_leadademy')
    ), 'warning', false);
}

if ($campaign) {
    $editable = in_array($campaign->status, [campaigns::DRAFT, campaigns::SCHEDULED], true);
    $PAGE->navbar->add(get_string('tab_campaigns', 'local_leadademy'), $url);
    $PAGE->navbar->add(format_string($campaign->name));
    $missing = $editable ? mailer::missing_setting() : '';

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
        ['label' => get_string('status', 'local_leadademy'),
            'text' => get_string('campaignstatus_' . $campaign->status, 'local_leadademy')],
        ['label' => get_string('subject', 'local_leadademy'), 'text' => $campaign->subject],
        ['label' => get_string('audience', 'local_leadademy'), 'html' => implode(' · ', $audience)],
    ];
    if ($editable) {
        $details[] = ['label' => get_string('recipientsnow', 'local_leadademy'), 'text' => campaigns::audience_count($campaign)];
    }
    if ($campaign->status === campaigns::SCHEDULED) {
        $details[] = ['label' => get_string('sendat', 'local_leadademy'), 'text' => userdate($campaign->timescheduled)];
    }
    if ($campaign->timestarted) {
        $details[] = ['label' => get_string('started', 'local_leadademy'), 'text' => userdate($campaign->timestarted)];
    }
    if ($campaign->timefinished) {
        $details[] = ['label' => get_string('finished', 'local_leadademy'), 'text' => userdate($campaign->timefinished)];
    }

    // Actions.
    $button = fn($action, $string, $type = 'secondary', $method = 'post') => $OUTPUT->single_button(
        new moodle_url($url, ['action' => $action, 'id' => $id, 'sesskey' => sesskey()]),
        get_string($string, 'local_leadademy'),
        $method,
        ['type' => $type]
    );
    $buttons = '';
    if ($editable) {
        $buttons .= $OUTPUT->single_button(new moodle_url($url, ['action' => 'edit', 'id' => $id]), get_string('edit'), 'get');
        if ($campaign->status === campaigns::DRAFT) {
            $buttons .= $button('sendnow', 'sendnow', 'primary', 'get');
        } else {
            $buttons .= $button('unschedule', 'unschedule');
        }
    }
    if ($campaign->status === campaigns::SENDING || $campaign->status === campaigns::SCHEDULED) {
        $buttons .= $button('cancel', 'cancelcampaign', 'danger');
    }
    $buttons .= $button('duplicate', 'duplicate');
    if ($campaign->status !== campaigns::SENDING) {
        $buttons .= $button('delete', 'deletecampaign', 'danger', 'get');
    }

    $scheduleform = '';
    if ($campaign->status === campaigns::DRAFT) {
        $form = new schedule_form(new moodle_url($url, ['sesskey' => sesskey()]));
        $form->set_data(['id' => $id]);
        $scheduleform = $form->render();
    }

    $results = false;
    if (!$editable) {
        $stats = campaigns::stats($campaign);
        $rate = fn($n) => $stats->sent ? round(100 * $n / $stats->sent) . '%' : '-';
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
        $results = ['tiles' => [], 'trackingoff' => !get_config('local_leadademy', 'tracking'), 'links' => [], 'errors' => '',
            'extensions' => ''];
        foreach ($tiles as $string => $value) {
            $results['tiles'][] = ['label' => get_string($string, 'local_leadademy'), 'value' => $value];
        }
        foreach ($stats->links as $link => $clicks) {
            $results['links'][] = ['link' => shorten_text($link, 90), 'clicks' => $clicks];
        }
        if ($stats->failed) {
            $errors = $DB->get_records_sql_menu("SELECT error, COUNT(1) FROM {local_leadademy_campaign_send}
                                                  WHERE campaignid = ? AND status = 'failed' GROUP BY error", [$id], 0, 5);
            foreach ($errors as $error => $count) {
                $results['errors'] .= $OUTPUT->notification(s($error) . " ($count)", 'error', false);
            }
        }
        foreach (campaigns::extensions() as $extension) {
            $results['extensions'] .= $extension->results($campaign);
        }
    }

    // Preview for the current user.
    $me = contacts::get_by_email($USER->email) ?? (object) ['id' => 0, 'email' => $USER->email,
        'firstname' => $USER->firstname, 'lastname' => $USER->lastname];
    $me->companyname = '';
    [$subject, $html] = renderer::render($campaign, $me, 0);

    echo page::header('campaigns');
    echo $OUTPUT->render_from_template('local_leadademy/campaign', [
        'heading' => format_string($campaign->name),
        'notice' => $missing ? local_leadademy_mail_notice($missing) : '',
        'details' => page::details($details),
        'buttons' => $buttons,
        'editable' => $editable,
        'testaction' => $url->out(false),
        'id' => $id,
        'sesskey' => sesskey(),
        'testemail' => $USER->email,
        'scheduleform' => $scheduleform,
        'results' => $results,
        'subject' => $subject,
        'previewhtml' => $html,
    ]);
    echo $OUTPUT->footer();
    exit;
}

// The list.
$rows = [];
foreach (campaigns::all() as $record) {
    $stats = $record->status === campaigns::DRAFT ? null : campaigns::stats($record);
    $rate = fn($n) => $stats && $stats->sent ? round(100 * $n / $stats->sent) . '%' : '-';
    $time = $record->timefinished ?: ($record->timestarted ?: ($record->timescheduled ?: $record->timemodified));
    $rows[] = [
        'name' => format_string($record->name),
        'url' => (new moodle_url($url, ['action' => 'view', 'id' => $record->id]))->out(false),
        'status' => get_string('campaignstatus_' . $record->status, 'local_leadademy'),
        'sent' => $stats ? $stats->sent : '-',
        'opened' => $stats ? $rate($stats->opened) : '-',
        'clicked' => $stats ? $rate($stats->clicked) : '-',
        'date' => userdate((int) $time, get_string('strftimedatefullshort', 'langconfig')),
    ];
}
$missing = mailer::missing_setting();

echo page::header('campaigns');
echo $OUTPUT->render_from_template('local_leadademy/campaigns', [
    'buttons' => $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'edit']),
        get_string('addcampaign', 'local_leadademy'),
        'get',
        ['type' => 'primary']
    ) . $OUTPUT->single_button(new moodle_url('/local/leadademy/templates.php'), get_string('templates', 'local_leadademy'), 'get'),
    'notice' => $missing ? local_leadademy_mail_notice($missing) : '',
    'campaigns' => $rows,
]);
echo $OUTPUT->footer();
