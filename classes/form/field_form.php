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

use local_leadademy\fields;
use local_leadademy\import\csv_importer;

/**
 * Add or edit a custom field.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class field_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('select', 'objecttype', get_string('fieldfor', 'local_leadademy'), [
            fields::CONTACT => get_string('contacts', 'local_leadademy'),
            fields::COMPANY => get_string('companies', 'local_leadademy'),
            fields::DEAL => get_string('tab_deals', 'local_leadademy'),
        ]);
        $mform->addElement('text', 'name', get_string('name'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addElement('text', 'shortname', get_string('shortname', 'local_leadademy'), ['size' => 20]);
        $mform->setType('shortname', PARAM_ALPHANUMEXT);
        $mform->addRule('shortname', null, 'required', null, 'client');
        $mform->addHelpButton('shortname', 'shortname', 'local_leadademy');
        $types = [];
        foreach (fields::DATATYPES as $type) {
            $types[$type] = get_string('datatype_' . $type, 'local_leadademy');
        }
        $mform->addElement('select', 'datatype', get_string('datatype', 'local_leadademy'), $types);
        $mform->addElement('textarea', 'options', get_string('choices', 'local_leadademy'), ['rows' => 5, 'cols' => 40]);
        $mform->setType('options', PARAM_TEXT);
        $mform->addHelpButton('options', 'choices', 'local_leadademy');
        $mform->hideIf('options', 'datatype', 'neq', 'select');
        if (!empty($this->_customdata['id'])) {
            // Changing these would break stored values and import files.
            $mform->freeze(['objecttype', 'shortname', 'datatype']);
        }
        $this->add_action_buttons();
    }

    /**
     * Check the short name is free and not a built-in column; a select needs choices.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        global $DB;
        $errors = parent::validation($data, $files);
        if (empty($data['id'])) {
            $shortname = \core_text::strtolower($data['shortname']);
            if (
                in_array($shortname, csv_importer::COLUMNS, true)
                    || $DB->record_exists('local_leadademy_field', ['objecttype' => $data['objecttype'],
                        'shortname' => $data['shortname']])
            ) {
                $errors['shortname'] = get_string('shortnametaken', 'local_leadademy');
            }
        }
        if (($data['datatype'] ?? '') === 'select' && !fields::choices((object) ['options' => $data['options']])) {
            $errors['options'] = get_string('required');
        }
        return $errors;
    }
}
