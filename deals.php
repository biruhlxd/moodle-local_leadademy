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

if (!$pipelineid || !isset($pipelines[$pipelineid])) {
    echo page::header('deals');
    echo $OUTPUT->render_from_template('local_leadademy/deals', ['nopipelines' => true]);
    echo $OUTPUT->footer();
    exit;
}

$stages = pipelines::stages($pipelineid);
$deals = deals::for_pipeline($pipelineid, $status === 'all' ? '' : $status, $ownerid);
$dealurl = fn($deal) => (new moodle_url('/local/leadademy/deal.php', ['id' => $deal->id]))->out(false);
$contactname = fn($deal) => $deal->contactid ? contacts::name($deal) : format_string((string) $deal->companyname);

$rows = [];
$columns = [];
if ($view === 'table') {
    foreach ($deals as $deal) {
        $rows[] = [
            'name' => format_string($deal->name),
            'url' => $dealurl($deal),
            'contact' => $contactname($deal),
            'stage' => format_string($stages[$deal->stageid]->name ?? '-'),
            'value' => deals::format_value($deal),
            'close' => $deal->expectedclose
                ? userdate($deal->expectedclose, get_string('strftimedatefullshort', 'langconfig')) : '-',
            'owner' => page::user_name((int) $deal->ownerid),
        ];
    }
} else {
    // Board: one column per stage; cards move one stage left or right.
    $bystage = [];
    foreach ($deals as $deal) {
        $bystage[$deal->stageid][] = $deal;
    }
    $stageids = array_keys($stages);
    $shortdate = get_string('strftimedateshort', 'langconfig');
    foreach ($stages as $stageid => $stage) {
        // Only the columns the status filter can fill; cards still move into the others.
        if ($status !== 'all' && ($stage->outcome ?: deals::OPEN) !== $status) {
            continue;
        }
        $cards = [];
        $total = 0.0;
        $i = array_search($stageid, $stageids, true);
        foreach ($bystage[$stageid] ?? [] as $deal) {
            $total += (float) $deal->value;
            $moves = '';
            foreach ([-1 => ['t/left', 'movetoprevious'], 1 => ['t/right', 'movetonext']] as $step => [$icon, $label]) {
                if (isset($stageids[$i + $step])) {
                    $moves .= $OUTPUT->action_icon(new moodle_url($url, ['action' => 'move', 'id' => $deal->id,
                        'stageid' => $stageids[$i + $step], 'sesskey' => sesskey()]), new pix_icon($icon, $str($label)));
                }
            }
            $cards[] = [
                'id' => $deal->id,
                'name' => format_string($deal->name),
                'url' => $dealurl($deal),
                'contact' => $contactname($deal),
                'value' => deals::format_value($deal)
                    . ($deal->expectedclose ? ' · ' . userdate($deal->expectedclose, $shortdate) : ''),
                'moves' => $moves,
            ];
        }
        $columns[] = [
            'stageid' => $stageid,
            'name' => format_string($stage->name),
            'summary' => count($cards) . ' · ' . deals::format_value((object) ['value' => $total, 'currency' => '']),
            'cards' => $cards,
        ];
    }
    $PAGE->requires->js_call_amd('local_leadademy/board', 'init');
}

echo page::header('deals');
echo $OUTPUT->render_from_template('local_leadademy/deals', [
    'nopipelines' => false,
    'button' => $OUTPUT->single_button(
        new moodle_url('/local/leadademy/deal.php', ['action' => 'edit', 'pipelineid' => $pipelineid]),
        $str('adddeal'),
        'get',
        ['type' => 'primary']
    ),
    'pipelineselect' => count($pipelines) > 1
        ? $OUTPUT->single_select(new moodle_url($url, ['pipelineid' => null]), 'pipelineid', pipelines::menu(), $pipelineid, null)
        : '',
    'formaction' => $url->out_omit_querystring(),
    'pipelineid' => $pipelineid,
    'views' => page::options(['board' => $str('view_board'), 'table' => $str('view_table')], $view),
    'statuses' => page::options(['open' => $str('dealstatus_open'), 'won' => $str('dealstatus_won'),
        'lost' => $str('dealstatus_lost'), 'all' => get_string('all')], $status),
    'owners' => page::options([0 => $str('anyowner')] + array_slice(page::owner_menu(), 1, null, true), $ownerid),
    'manageurl' => has_capability('local/leadademy:managesettings', context_system::instance())
        ? (new moodle_url('/local/leadademy/pipelines.php'))->out(false) : '',
    'table' => $view === 'table',
    'deals' => $rows,
    'columns' => $columns,
]);
echo $OUTPUT->footer();
