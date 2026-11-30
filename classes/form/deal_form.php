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
use local_leadademy\companies;
use local_leadademy\contacts;
use local_leadademy\fields;
use local_leadademy\output\page;
use local_leadademy\pipelines;

/**
 * A deal.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deal_form extends \moodleform {
    /**
     * Form definition. Custom data: pipelineid (stages offered; all pipelines for a new deal when 0).
     */
    protected function definition(): void {
        $mform = $this->_form;
        $str = fn($id) => get_string($id, 'local_leadademy');
        foreach (['id', 'contactid', 'returnto'] as $name) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('hidden', 'action', 'edit');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement('text', 'name', get_string('name'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', null, 'maxlength', 255, 'client');
        $pipelineid = (int) ($this->_customdata['pipelineid'] ?? 0);
        if ($pipelineid) {
            $stages = array_map(fn($s) => format_string($s->name), pipelines::stages($pipelineid));
            $mform->addElement('select', 'stageid', $str('stage'), $stages);
        } else {
            $mform->addElement('selectgroups', 'stageid', $str('stage'), pipelines::stage_menu());
        }
        if (empty($this->_customdata['hascontact'])) {
            $mform->addElement('text', 'contactemail', $str('contactemail'), ['size' => 30]);
            $mform->setType('contactemail', PARAM_EMAIL);
        }
        $mform->addElement('autocomplete', 'companyid', $str('company'), [0 => get_string('none')] + companies::menu());
        $mform->addElement('select', 'ownerid', $str('owner'), page::owner_menu());
        $mform->addElement('group', 'valuerow', $str('dealvalue'), [
            $mform->createElement('text', 'value', '', ['size' => 10]),
            $mform->createElement('text', 'currency', '', ['size' => 3, 'maxlength' => 3,
                'placeholder' => get_config('local_leadademy', 'currency') ?: 'USD']),
        ], ' ', false);
        $mform->setType('value', PARAM_FLOAT);
        $mform->setType('currency', PARAM_ALPHA);
        $mform->setDefault('value', 0);
        $mform->addElement('date_selector', 'expectedclose', $str('expectedclose'), ['optional' => true]);
        $mform->addElement(
            'autocomplete',
            'courseids',
            $str('dealcourses'),
            automations::object_menu('course', false),
            ['multiple' => true]
        );
        $mform->addElement('static', 'courseshelp', '', $str('dealcourses_help'));
        fields::add_to_form($mform, fields::DEAL);
        $this->add_action_buttons();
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
        if (!empty($data['contactemail']) && !contacts::get_by_email($data['contactemail'])) {
            $errors['contactemail'] = get_string('dryrun_nocontact', 'local_leadademy');
        }
        return $errors;
    }
}
