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

use local_leadademy\automations;

/**
 * An automation's name, trigger, entry rule and goal.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class automation_form extends \moodleform {
    /** @var string[] What a trigger can point at; each has a menu named trigger_<kind>. */
    private const KINDS = ['course', 'tag', 'list', 'form', 'campaign', 'pipeline', 'stage', 'field'];

    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $str = fn($id) => get_string($id, 'local_leadademy');
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('text', 'name', get_string('name'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', null, 'maxlength', 255, 'client');

        $mform->addElement('header', 'triggerhdr', $str('trigger'));
        $menu = automations::trigger_menu();
        $mform->addElement('selectgroups', 'triggertype', $str('trigger'), $menu);
        $alltypes = array_merge(...array_map('array_keys', array_values($menu)));
        foreach (self::KINDS as $kind) {
            $types = $kind === 'field' ? ['date'] : array_keys(array_filter(
                automations::EVENT_TRIGGERS,
                fn($k) => $k === $kind
            ));
            $mform->addElement(
                'select',
                'trigger_' . $kind,
                $str('triggeron_' . $kind),
                automations::object_menu($kind, $kind !== 'field')
            );
            $mform->hideIf('trigger_' . $kind, 'triggertype', 'in', array_values(array_diff($alltypes, $types)));
        }
        $mform->addElement('text', 'days', $str('days'), ['size' => 5]);
        $mform->setType('days', PARAM_INT);
        $mform->setDefault('days', 30);
        $mform->hideIf('days', 'triggertype', 'in', array_values(array_diff($alltypes, automations::TIME_TRIGGERS)));
        $mform->addElement('select', 'direction', $str('datedirection'), [1 => $str('after'), -1 => $str('before')]);
        $mform->hideIf('direction', 'triggertype', 'neq', 'date');
        $mform->addElement('static', 'triggerhelp', '', $str('trigger_help'));

        $mform->addElement('header', 'entryhdr', $str('entryrules'));
        $mform->addElement('advcheckbox', 'reentry', $str('reentry'), $str('reentry_desc'));
        $mform->addElement('duration', 'mingap', $str('mingap'), ['defaultunit' => DAYSECS]);
        $mform->setDefault('mingap', DAYSECS);
        $mform->hideIf('mingap', 'reentry', 'notchecked');

        $mform->addElement('header', 'goalhdr', $str('goal'));
        $mform->addElement('group', 'goalrow', $str('goal'), self::condition_elements($mform, 'goal'), ' ', false);
        $mform->setType('goalvalue', PARAM_TEXT);
        $mform->addElement('static', 'goalhelp', '', $str('goal_help'));

        $this->add_action_buttons();
    }

    /**
     * Elements of one condition: is / is not, the condition and a value.
     *
     * @param \MoodleQuickForm $mform
     * @param string $prefix Element names are <prefix>not, <prefix>cond and <prefix>value.
     * @return array
     */
    public static function condition_elements(\MoodleQuickForm $mform, string $prefix): array {
        return [
            $mform->createElement('select', $prefix . 'not', get_string('condnot', 'local_leadademy'), [
                0 => get_string('condis', 'local_leadademy'),
                1 => get_string('condisnot', 'local_leadademy'),
            ]),
            $mform->createElement(
                'selectgroups',
                $prefix . 'cond',
                get_string('condition', 'local_leadademy'),
                ['' => ['' => get_string('none')]] + automations::condition_menu()
            ),
            $mform->createElement('text', $prefix . 'value', get_string('condvalue', 'local_leadademy'), ['size' => 8]),
        ];
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if ($data['triggertype'] === 'date' && empty($data['trigger_field'])) {
            $errors['trigger_field'] = get_string('nodatefield', 'local_leadademy');
        }
        if (in_array($data['triggertype'], automations::TIME_TRIGGERS, true) && (int) $data['days'] < 0) {
            $errors['days'] = get_string('error_days', 'local_leadademy');
        }
        return $errors;
    }

    /**
     * The automation record from submitted data, for automations::save().
     *
     * @param \stdClass $data
     * @return \stdClass
     */
    public static function to_record(\stdClass $data): \stdClass {
        $type = $data->triggertype;
        $kind = $type === 'date' ? 'field' : (automations::EVENT_TRIGGERS[$type] ?? '');
        $days = max(0, (int) ($data->days ?? 0));
        return (object) [
            'id' => $data->id ?? 0,
            'name' => $data->name,
            'triggertype' => $type,
            'triggerid' => $kind ? (int) ($data->{'trigger_' . $kind} ?? 0) : 0,
            'triggervalue' => $type === 'date' ? $days * (int) $data->direction : ($type === 'inactive' ? $days : 0),
            'reentry' => $data->reentry,
            'mingap' => $data->mingap ?? DAYSECS,
            'goal' => ['cond' => $data->goalcond ?? '', 'not' => $data->goalnot ?? 0, 'value' => $data->goalvalue ?? ''],
        ];
    }

    /**
     * Form data from an automation.
     *
     * @param \stdClass $automation
     * @return array
     */
    public static function from_record(\stdClass $automation): array {
        $type = $automation->triggertype;
        $kind = $type === 'date' ? 'field' : (automations::EVENT_TRIGGERS[$type] ?? '');
        $data = ['id' => $automation->id, 'name' => $automation->name, 'triggertype' => $type,
            'reentry' => $automation->reentry, 'mingap' => $automation->mingap,
            'days' => abs((int) $automation->triggervalue), 'direction' => (int) $automation->triggervalue < 0 ? -1 : 1];
        if ($kind) {
            $data['trigger_' . $kind] = $automation->triggerid;
        }
        if ($goal = automations::goal($automation)) {
            $data += ['goalcond' => $goal['cond'], 'goalnot' => $goal['not'], 'goalvalue' => $goal['value']];
        }
        return $data;
    }
}
