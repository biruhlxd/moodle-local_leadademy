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
 * Dashboard: the last 30 days in figures, campaigns, deals closing soon and tasks due.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\access;
use local_leadademy\campaigns;
use local_leadademy\consent;
use local_leadademy\deals;
use local_leadademy\output\page;
use local_leadademy\tasks;

page::setup('dashboard', 'view');
$context = context_system::instance();
$str = fn($s, $a = null) => get_string($s, 'local_leadademy', $a);
$since = time() - 30 * DAYSECS;
$candeals = has_capability('local/leadademy:managedeals', $context);
$cancampaigns = has_capability('local/leadademy:managecampaigns', $context);

/**
 * A figure with a label and an optional line under it.
 *
 * @param string $label
 * @param string $value
 * @param string $note
 * @param moodle_url|null $url
 * @return string
 */
function local_leadademy_tile(string $label, string $value, string $note = '', ?moodle_url $url = null): string {
    $value = html_writer::div($value, 'h3 mb-0');
    $body = html_writer::div($label, 'small text-muted') . ($url ? html_writer::link($url, $value, ['class' => 'text-reset'])
        : $value) . ($note !== '' ? html_writer::div($note, 'small text-muted') : '');
    return html_writer::div(html_writer::div($body, 'card card-body h-100'), 'col-sm-6 col-lg-4 col-xl-3 mb-3');
}

$percent = fn(int $part, int $whole) => $whole ? round(100 * $part / $whole) . '%' : '-';
$tiles = [];

[$seec, $seecparams] = access::sql('c');
[$seed, $seedparams] = access::sql('d');
$contacts = $DB->count_records_sql(
    "SELECT COUNT(1) FROM {local_leadademy_contact} c WHERE c.status <> :archived AND $seec",
    ['archived' => 'archived'] + $seecparams
);
$newcontacts = $DB->count_records_sql(
    "SELECT COUNT(1) FROM {local_leadademy_contact} c WHERE c.timecreated >= :since AND $seec",
    ['since' => $since] + $seecparams
);
$tiles[] = local_leadademy_tile(
    $str('dash_contacts'),
    (string) $contacts,
    $str('dash_new30', $newcontacts),
    new moodle_url('/local/leadademy/index.php')
);

$submissions = $DB->count_records_select('local_leadademy_form_submission', 'timecreated >= ?', [$since]);
$newfromforms = $DB->count_records_select(
    'local_leadademy_contact',
    'timecreated >= ? AND ' . $DB->sql_like('source', '?'),
    [$since, 'form%']
);
$tiles[] = local_leadademy_tile($str('dash_submissions'), (string) $submissions, $str('dash_newfromforms', $newfromforms));

// Moodle conversions: contacts who got an account or enrolled in a course.
[$insql, $inparams] = $DB->get_in_or_equal(['userlinked', 'enrolled']);
$converted = $DB->count_records_sql(
    "SELECT COUNT(DISTINCT contactid) FROM {local_leadademy_activity} WHERE type $insql AND timecreated >= ?",
    array_merge($inparams, [$since])
);
$tiles[] = local_leadademy_tile($str('dash_converted'), (string) $converted, $str('dash_converted_note'));

if ($cancampaigns) {
    $sent = $DB->count_records_select('local_leadademy_campaign_send', 'status = ? AND timesent >= ?', ['sent', $since]);
    $opened = $DB->count_records_select(
        'local_leadademy_campaign_send',
        'status = ? AND timesent >= ? AND timeopened > 0',
        ['sent', $since]
    );
    $clicked = $DB->count_records_select(
        'local_leadademy_campaign_send',
        'status = ? AND timesent >= ? AND timeclicked > 0',
        ['sent', $since]
    );
    $unsubscribed = $DB->count_records_select(
        'local_leadademy_consent',
        'status = ? AND timecreated >= ?',
        [consent::WITHDRAWN, $since]
    );
    $tiles[] = local_leadademy_tile(
        $str('dash_emails'),
        (string) $sent,
        $str('dash_rates', (object) [
        'opened' => $percent($opened, $sent), 'clicked' => $percent($clicked, $sent), 'unsubscribed' => $unsubscribed]),
        new moodle_url('/local/leadademy/campaigns.php')
    );
}

if ($candeals) {
    $open = $DB->get_record_sql("SELECT COUNT(1) AS count, COALESCE(SUM(d.value), 0) AS value
                                   FROM {local_leadademy_deal} d WHERE d.status = :status AND $seed",
        ['status' => deals::OPEN] + $seedparams);
    $won = $DB->get_record_sql("SELECT COUNT(1) AS count, COALESCE(SUM(d.value), 0) AS value
                                  FROM {local_leadademy_deal} d WHERE d.status = :status AND d.timeclosed >= :since AND $seed",
        ['status' => 'won', 'since' => $since] + $seedparams);
    $tiles[] = local_leadademy_tile(
        $str('dash_opendeals'),
        (string) $open->count,
        deals::format_value((object) ['value' => $open->value, 'currency' => '']),
        new moodle_url('/local/leadademy/deals.php')
    );
    $tiles[] = local_leadademy_tile(
        $str('dash_won'),
        (string) $won->count,
        deals::format_value((object) ['value' => $won->value, 'currency' => ''])
    );
    $overdue = count(tasks::search(['assigneeid' => $USER->id, 'show' => 'overdue']));
    $tiles[] = local_leadademy_tile($str('dash_overdue'), (string) $overdue, '', new moodle_url(
        '/local/leadademy/tasks.php',
        ['show' => 'overdue']
    ));
}

echo page::header('dashboard');
echo $OUTPUT->heading($str('tab_dashboard'), 2);
echo html_writer::tag('p', $str('dash_period'), ['class' => 'text-muted']);
echo html_writer::div(implode('', $tiles), 'row');

echo html_writer::start_div('row');
if ($cancampaigns) {
    echo html_writer::start_div('col-lg-6 mb-3');
    echo $OUTPUT->heading($str('dash_recentcampaigns'), 3);
    $recent = $DB->get_records_select(
        'local_leadademy_campaign',
        'status IN (?, ?)',
        [campaigns::SENDING, campaigns::SENT],
        'timestarted DESC',
        '*',
        0,
        5
    );
    if (!$recent) {
        echo html_writer::tag('p', $str('dash_nocampaigns'), ['class' => 'text-muted']);
    } else {
        $table = new html_table();
        $table->attributes['class'] = 'generaltable table-sm';
        $table->head = [get_string('name'), $str('stat_sent'), $str('stat_opened'), $str('stat_clicked')];
        foreach ($recent as $campaign) {
            $stats = campaigns::stats($campaign);
            $table->data[] = [
                html_writer::link(
                    new moodle_url('/local/leadademy/campaigns.php', ['action' => 'view', 'id' => $campaign->id]),
                    format_string($campaign->name)
                ),
                $stats->sent,
                $percent((int) $stats->opened, (int) $stats->sent),
                $percent((int) $stats->clicked, (int) $stats->sent),
            ];
        }
        echo html_writer::table($table);
    }
    echo html_writer::end_div();
}
if ($candeals) {
    echo html_writer::start_div('col-lg-6 mb-3');
    echo $OUTPUT->heading($str('dash_closingsoon'), 3);
    $soon = $DB->get_records_sql(
        "SELECT d.* FROM {local_leadademy_deal} d
          WHERE d.status = :status AND d.expectedclose > 0 AND $seed
       ORDER BY d.expectedclose",
        ['status' => deals::OPEN] + $seedparams,
        0,
        5
    );
    if (!$soon) {
        echo html_writer::tag('p', $str('nodeals'), ['class' => 'text-muted']);
    } else {
        $items = [];
        foreach ($soon as $deal) {
            $items[] = html_writer::link(
                new moodle_url('/local/leadademy/deal.php', ['id' => $deal->id]),
                format_string($deal->name)
            ) . ' · ' . deals::format_value($deal) . ' · '
                . userdate($deal->expectedclose, get_string('strftimedatefullshort', 'langconfig'));
        }
        echo html_writer::alist($items);
    }
    echo $OUTPUT->heading($str('dash_mytasks'), 3);
    $endofday = usergetmidnight(time()) + DAYSECS;
    $due = array_filter(tasks::search(['assigneeid' => $USER->id]), fn($t) => $t->duedate && $t->duedate < $endofday);
    echo page::task_list($due, new moodle_url('/local/leadademy/dashboard.php'), true);
    echo html_writer::end_div();
}
echo html_writer::end_div();
echo $OUTPUT->footer();
