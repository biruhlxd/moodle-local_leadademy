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
 * Pipelines and their stages.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

require_login(null, false);

use local_leadademy\form\pipeline_form;
use local_leadademy\output\page;
use local_leadademy\pipelines;

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);

page::setup(
    'pipelines',
    'managesettings',
    array_filter(['action' => $action, 'id' => $id]),
    get_string('pipelines', 'local_leadademy')
);
$url = new moodle_url('/local/leadademy/pipelines.php');
$PAGE->navbar->add(get_string('tab_deals', 'local_leadademy'), new moodle_url('/local/leadademy/deals.php'));
$PAGE->navbar->add(get_string('pipelines', 'local_leadademy'), $url);
$str = fn($s, $a = null) => get_string($s, 'local_leadademy', $a);

if ($action === 'edit') {
    $pipeline = $id ? pipelines::get($id) : null;
    if (!$pipeline && !pipelines::can_add()) {
        redirect($url, $str('pipelinelimit', pipelines::max()), null, \core\output\notification::NOTIFY_WARNING);
    }
    $data = $pipeline ? pipeline_form::data_from($pipeline) : [];
    $mform = new pipeline_form(null, ['rows' => count($data['stagename'] ?? []) + 1]);
    $mform->set_data($data);
    if ($mform->is_cancelled()) {
        redirect($url);
    }
    if ($submitted = $mform->get_data()) {
        $submitted->stages = pipeline_form::stages_from($submitted);
        pipelines::save($submitted);
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo page::header('deals');
    echo $OUTPUT->heading($str($pipeline ? 'editpipeline' : 'addpipeline'), 2);
    $mform->display();
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'delete') {
    require_sesskey();
    try {
        pipelines::delete($id);
        redirect($url);
    } catch (moodle_exception $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$rows = [];
foreach (pipelines::all() as $pipeline) {
    $stages = array_map(
        fn($s) => format_string($s->name) . ($s->outcome ? ' (' . $str('outcome_' . $s->outcome) . ')' : ''),
        pipelines::stages((int) $pipeline->id)
    );
    $rows[] = [
        'name' => format_string($pipeline->name),
        'stages' => implode(' → ', $stages),
        'enrolonwon' => $pipeline->enrolonwon ? get_string('yes') : get_string('no'),
        'actions' => page::actions(
            new moodle_url($url, ['action' => 'edit', 'id' => $pipeline->id]),
            new moodle_url($url, ['action' => 'delete', 'id' => $pipeline->id]),
            $str('deletepipelineconfirm')
        ),
    ];
}

echo page::header('deals');
echo $OUTPUT->render_from_template('local_leadademy/pipelines', [
    'button' => pipelines::can_add() ? $OUTPUT->single_button(
        new moodle_url($url, ['action' => 'edit']),
        $str('addpipeline'),
        'get',
        ['type' => 'primary', 'class' => 'mb-3']
    ) : '',
    'limit' => pipelines::can_add() ? '' : $str('pipelinelimit', pipelines::max()),
    'pipelines' => $rows,
]);
echo $OUTPUT->footer();
