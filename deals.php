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
 * Deals of a pipeline, as a board of stages or a table.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\access;
use local_leadademy\contacts;
use local_leadademy\deals;
use local_leadademy\output\page;
use local_leadademy\pipelines;

$pipelines = pipelines::all();
$pipelineid = optional_param('pipelineid', (int) array_key_first($pipelines), PARAM_INT);
$view = optional_param('view', 'board', PARAM_ALPHA);
$status = optional_param('status', deals::OPEN, PARAM_ALPHA);
$ownerid = optional_param('ownerid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

page::setup('deals', 'managedeals', array_filter(['pipelineid' => $pipelineid, 'view' => $view, 'status' => $status,
    'ownerid' => $ownerid]));
$url = $PAGE->url;
$str = fn($s, $a = null) => get_string($s, 'local_leadademy', $a);

if ($action === 'move') {
    require_sesskey();
    $moveid = required_param('id', PARAM_INT);
    access::require(deals::get($moveid));
    deals::move($moveid, required_param('stageid', PARAM_INT));
    redirect($url);
}

echo page::header('deals');
echo $OUTPUT->heading(get_string('tab_deals', 'local_leadademy'), 2);
if (!$pipelineid || !isset($pipelines[$pipelineid])) {
    echo html_writer::tag('p', $str('nopipelines'), ['class' => 'text-muted']);
    echo $OUTPUT->footer();
    exit;
}

// Toolbar: add, pipeline, view, filters.
echo html_writer::start_div('d-flex flex-wrap gap-2 align-items-center mb-3');
echo $OUTPUT->single_button(
    new moodle_url('/local/leadademy/deal.php', ['action' => 'edit', 'pipelineid' => $pipelineid]),
    $str('adddeal'),
    'get',
    ['type' => 'primary']
);
if (count($pipelines) > 1) {
    echo $OUTPUT->single_select(new moodle_url($url, ['pipelineid' => null]), 'pipelineid', pipelines::menu(), $pipelineid, null);
}
$filters = html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out_omit_querystring(),
    'class' => 'd-flex flex-wrap gap-2 align-items-center']);
$filters .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'pipelineid', 'value' => $pipelineid]);
$filters .= html_writer::label($str('view'), 'dealview', false, ['class' => 'visually-hidden sr-only']);
$filters .= html_writer::select(
    ['board' => $str('view_board'), 'table' => $str('view_table')],
    'view',
    $view,
    false,
    ['id' => 'dealview', 'class' => 'form-select custom-select w-auto']
);
$hidden = ['class' => 'visually-hidden sr-only'];
$filters .= html_writer::label(get_string('status', 'local_leadademy'), 'dealstatus', false, $hidden);
$filters .= html_writer::select(
    ['open' => $str('dealstatus_open'), 'won' => $str('dealstatus_won'),
    'lost' => $str('dealstatus_lost'), 'all' => get_string('all')],
    'status',
    $status,
    false,
    ['id' => 'dealstatus', 'class' => 'form-select custom-select w-auto']
);
$filters .= html_writer::label($str('owner'), 'dealowner', false, ['class' => 'visually-hidden sr-only']);
$filters .= html_writer::select(
    [0 => $str('anyowner')] + array_slice(page::owner_menu(), 1, null, true),
    'ownerid',
    $ownerid,
    false,
    ['id' => 'dealowner', 'class' => 'form-select custom-select w-auto']
);
$filters .= html_writer::empty_tag('input', ['type' => 'submit', 'value' => get_string('filter'), 'class' => 'btn btn-secondary']);
$filters .= html_writer::end_tag('form');
echo $filters;
if (has_capability('local/leadademy:managesettings', context_system::instance())) {
    echo html_writer::link(new moodle_url('/local/leadademy/pipelines.php'), $str('managepipelines'), ['class' => 'ms-auto']);
}
echo html_writer::end_div();

$stages = pipelines::stages($pipelineid);
$deals = deals::for_pipeline($pipelineid, $status === 'all' ? '' : $status, $ownerid);
$dealurl = fn($deal) => new moodle_url('/local/leadademy/deal.php', ['id' => $deal->id]);
$contactname = fn($deal) => $deal->contactid ? contacts::name($deal) : format_string((string) $deal->companyname);

if ($view === 'table') {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable table-sm';
    $table->head = [get_string('name'), $str('contact'), $str('stage'), $str('dealvalue'), $str('expectedclose'),
        $str('owner')];
    foreach ($deals as $deal) {
        $table->data[] = [
            html_writer::link($dealurl($deal), format_string($deal->name)),
            s($contactname($deal)),
            format_string($stages[$deal->stageid]->name ?? '-'),
            deals::format_value($deal),
            $deal->expectedclose ? userdate($deal->expectedclose, get_string('strftimedatefullshort', 'langconfig')) : '-',
            page::user_name((int) $deal->ownerid),
        ];
    }
    echo $deals ? html_writer::table($table) : html_writer::tag('p', $str('nodeals'), ['class' => 'text-muted']);
    echo $OUTPUT->footer();
    exit;
}

// Board: one column per stage; cards move one stage left or right.
$bystage = [];
foreach ($deals as $deal) {
    $bystage[$deal->stageid][] = $deal;
}
$stageids = array_keys($stages);
$shortdate = get_string('strftimedateshort', 'langconfig');
echo html_writer::start_div('d-flex gap-3 pb-3', ['style' => 'overflow-x:auto', 'data-region' => 'leadademy-board']);
foreach ($stages as $stageid => $stage) {
    // Only the columns the status filter can fill; cards still move into the others.
    if ($status !== 'all' && ($stage->outcome ?: deals::OPEN) !== $status) {
        continue;
    }
    $cards = $bystage[$stageid] ?? [];
    $total = array_sum(array_map(fn($d) => (float) $d->value, $cards));
    $head = html_writer::tag('h3', format_string($stage->name), ['class' => 'h6 mb-0'])
        . html_writer::div(
            count($cards) . ' · ' . deals::format_value((object) ['value' => $total, 'currency' => '']),
            'small text-muted'
        );
    $body = '';
    $i = array_search($stageid, $stageids, true);
    foreach ($cards as $deal) {
        $moves = '';
        foreach ([-1 => ['t/left', 'movetoprevious'], 1 => ['t/right', 'movetonext']] as $step => [$icon, $label]) {
            if (isset($stageids[$i + $step])) {
                $moves .= $OUTPUT->action_icon(new moodle_url($url, ['action' => 'move', 'id' => $deal->id,
                    'stageid' => $stageids[$i + $step], 'sesskey' => sesskey()]), new pix_icon($icon, $str($label)));
            }
        }
        $body .= html_writer::div(
            html_writer::link($dealurl($deal), format_string($deal->name), ['class' => 'fw-bold'])
            . html_writer::div(s($contactname($deal)), 'small')
            . html_writer::div(
                deals::format_value($deal)
                . ($deal->expectedclose ? ' · ' . userdate($deal->expectedclose, $shortdate) : ''),
                'small text-muted'
            )
            . html_writer::div($moves, 'text-end'),
            'card card-body p-2 mb-2',
            ['data-dealid' => $deal->id]
        );
    }
    echo html_writer::div(
        $head . html_writer::div($body, 'mt-2', ['data-region' => 'cards', 'style' => 'min-height:3rem']),
        'bg-light border rounded p-2 flex-shrink-0',
        ['style' => 'width:15rem', 'data-stageid' => $stageid]
    );
}
echo html_writer::end_div();
$PAGE->requires->js_call_amd('local_leadademy/board', 'init');
echo $OUTPUT->footer();
