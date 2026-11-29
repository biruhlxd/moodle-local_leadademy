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

use local_leadademy\segments;

/**
 * Add or edit a segment: a name and rows of conditions.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class segment_form extends \moodleform {
    /**
     * Form definition. Custom data: rows (how many condition rows to show).
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('text', 'name', get_string('name'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', null, 'maxlength', 255, 'client');
        $mform->addElement('select', 'matchtype', get_string('matchtype', 'local_leadademy'), [
            'all' => get_string('matchall', 'local_leadademy'),
            'any' => get_string('matchany', 'local_leadademy'),
        ]);

        $menu = ['' => ['' => get_string('choosedots')]] + segments::condition_menu();
        $row = [
            $mform->createElement('select', 'not', get_string('condnot', 'local_leadademy'), [
                0 => get_string('condis', 'local_leadademy'),
                1 => get_string('condisnot', 'local_leadademy'),
            ]),
            $mform->createElement('selectgroups', 'cond', get_string('condition', 'local_leadademy'), $menu),
            $mform->createElement('text', 'value', get_string('condvalue', 'local_leadademy'), ['size' => 12]),
        ];
        $repeat = [$mform->createElement('group', 'condrow', get_string('condition', 'local_leadademy'), $row, ' ', false)];
        $this->repeat_elements(
            $repeat,
            max(3, (int) ($this->_customdata['rows'] ?? 0)),
            ['value' => ['type' => PARAM_TEXT]],
            'rows',
            'addrows',
            2,
            get_string('addconditions', 'local_leadademy'),
            true
        );
        $mform->addElement('static', 'valuehelp', '', get_string('condvalue_help', 'local_leadademy'));

        $this->add_action_buttons();
    }

    /**
     * Conditions from submitted data.
     *
     * @param \stdClass $data
     * @return array[]
     */
    public static function conditions_from(\stdClass $data): array {
        $conditions = [];
        foreach ($data->cond ?? [] as $i => $cond) {
            if ($cond === '' || $cond === null) {
                continue;
            }
            [$type, $id] = array_pad(explode(':', $cond, 2), 2, '');
            $conditions[] = ['type' => $type, 'id' => $id, 'not' => (int) ($data->not[$i] ?? 0),
                'value' => (string) ($data->value[$i] ?? '')];
        }
        return $conditions;
    }

    /**
     * Form data from a segment.
     *
     * @param \stdClass $segment
     * @return array
     */
    public static function data_from(\stdClass $segment): array {
        $data = ['id' => $segment->id, 'name' => $segment->name, 'matchtype' => $segment->matchtype];
        foreach (segments::conditions($segment) as $i => $condition) {
            $data['cond'][$i] = $condition['type'] . ':' . $condition['id'];
            $data['not'][$i] = $condition['not'];
            $data['value'][$i] = $condition['value'];
        }
        return $data;
    }
}
