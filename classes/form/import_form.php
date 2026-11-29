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
require_once($CFG->libdir . '/csvlib.class.php');

use local_leadademy\contacts;
use local_leadademy\import\csv_importer;
use local_leadademy\lists;

/**
 * Upload a CSV file of contacts.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('filepicker', 'csvfile', get_string('file'), null, ['accepted_types' => ['.csv', '.txt']]);
        $mform->addRule('csvfile', null, 'required');
        $mform->addHelpButton('csvfile', 'csvfile', 'local_leadademy');
        $mform->addElement(
            'select',
            'delimiter',
            get_string('csvdelimiter', 'tool_uploaduser'),
            \csv_import_reader::get_delimiter_list()
        );
        $mform->setDefault('delimiter', 'comma');
        $mform->addElement('select', 'encoding', get_string('encoding', 'tool_uploaduser'), \core_text::get_encodings());
        $mform->setDefault('encoding', 'UTF-8');
        $mform->addElement('select', 'duplicates', get_string('duplicates', 'local_leadademy'), [
            csv_importer::SKIP => get_string('duplicates_skip', 'local_leadademy'),
            csv_importer::UPDATE => get_string('duplicates_update', 'local_leadademy'),
        ]);
        $mform->addElement('select', 'status', get_string('defaultstatus', 'local_leadademy'), contacts::status_options());
        $mform->setDefault('status', 'lead');
        $mform->addElement(
            'select',
            'listid',
            get_string('addtolist', 'local_leadademy'),
            [0 => get_string('none')] + lists::menu()
        );
        $mform->addElement('text', 'tag', get_string('addtag', 'local_leadademy'));
        $mform->setType('tag', PARAM_TEXT);
        $mform->addElement('advcheckbox', 'consent', '', get_string('importconsent', 'local_leadademy'));
        $mform->addRule('consent', get_string('required'), 'nonzero', null, 'client');
        $this->add_action_buttons(false, get_string('import'));
    }

    /**
     * The consent box must be ticked.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (empty($data['consent'])) {
            $errors['consent'] = get_string('required');
        }
        return $errors;
    }
}
