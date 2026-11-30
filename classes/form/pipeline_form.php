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

namespace local_leadademy\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use local_leadademy\pipelines;

/**
 * A pipeline and its stages.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pipeline_form extends \moodleform {
    /**
     * Form definition. Custom data: rows (stage rows to show).
     */
    protected function definition(): void {
        $mform = $this->_form;
        $str = fn($id) => get_string($id, 'local_leadademy');
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'action', 'edit');
        $mform->setType('action', PARAM_ALPHA);
        $mform->addElement('text', 'name', get_string('name'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', null, 'maxlength', 255, 'client');
        $mform->addElement('advcheckbox', 'enrolonwon', $str('enrolonwon'), $str('enrolonwon_desc'));

        $row = [
            $mform->createElement('hidden', 'stageid'),
            $mform->createElement('text', 'stagename', $str('stage'), ['size' => 20, 'placeholder' => $str('stage')]),
            $mform->createElement('text', 'probability', $str('probability'), ['size' => 3]),
            $mform->createElement('static', 'percent', '', '%'),
            $mform->createElement('select', 'outcome', $str('outcome'), [
                '' => $str('outcome_open'),
                pipelines::WON => $str('outcome_won'),
                pipelines::LOST => $str('outcome_lost'),
            ]),
        ];
        $repeat = [$mform->createElement('group', 'stagerow', $str('stage'), $row, ' ', false)];
        $this->repeat_elements(
            $repeat,
            max(5, (int) ($this->_customdata['rows'] ?? 0)),
            ['stageid' => ['type' => PARAM_INT], 'stagename' => ['type' => PARAM_TEXT],
                'probability' => ['type' => PARAM_INT]],
            'rows',
            'addrows',
            2,
            $str('addstages'),
            true
        );
        $mform->addElement('static', 'stagehelp', '', $str('stages_help'));
        $this->add_action_buttons();
    }

    /**
     * Validation: at least one stage.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!array_filter(array_map('trim', $data['stagename'] ?? []))) {
            $errors['stagerow[0]'] = get_string('required');
        }
        return $errors;
    }

    /**
     * Stages from submitted data, for pipelines::save().
     *
     * @param \stdClass $data
     * @return array[]
     */
    public static function stages_from(\stdClass $data): array {
        $stages = [];
        foreach ($data->stagename ?? [] as $i => $name) {
            $stages[] = ['id' => $data->stageid[$i] ?? 0, 'name' => $name, 'probability' => $data->probability[$i] ?? 0,
                'outcome' => $data->outcome[$i] ?? ''];
        }
        return $stages;
    }

    /**
     * Form data from a pipeline.
     *
     * @param \stdClass $pipeline
     * @return array
     */
    public static function data_from(\stdClass $pipeline): array {
        $data = ['id' => $pipeline->id, 'name' => $pipeline->name, 'enrolonwon' => $pipeline->enrolonwon];
        foreach (array_values(pipelines::stages((int) $pipeline->id)) as $i => $stage) {
            $data['stageid'][$i] = $stage->id;
            $data['stagename'][$i] = $stage->name;
            $data['probability'][$i] = $stage->probability;
            $data['outcome'][$i] = $stage->outcome;
        }
        return $data;
    }
}
