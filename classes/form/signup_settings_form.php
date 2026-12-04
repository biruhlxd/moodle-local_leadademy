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

use local_leadademy\lists;
use local_leadademy\signup_forms;

/**
 * Settings of a signup form.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class signup_settings_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('text', 'name', get_string('name'), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', null, 'maxlength', 255, 'client');
        $mform->addElement('advcheckbox', 'enabled', get_string('formenabled', 'local_leadademy'));
        $mform->setDefault('enabled', 1);
        $mform->addElement('textarea', 'intro', get_string('formintro', 'local_leadademy'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('intro', PARAM_TEXT);

        $mform->addElement('header', 'fieldshdr', get_string('formfields', 'local_leadademy'));
        $mform->addElement('static', 'emailalways', get_string('email'), get_string('formemailalways', 'local_leadademy'));
        foreach (signup_forms::available_fields() as $name => $label) {
            $mform->addGroup([
                $mform->createElement('advcheckbox', 'ask_' . $name, '', get_string('formask', 'local_leadademy')),
                $mform->createElement('advcheckbox', 'require_' . $name, '', get_string('required')),
            ], 'grp_' . $name, $label, ' ', false);
            $mform->disabledIf('require_' . $name, 'ask_' . $name);
        }

        $mform->addElement('header', 'afterhdr', get_string('formafter', 'local_leadademy'));
        $mform->addElement(
            'autocomplete',
            'listids',
            get_string('formlists', 'local_leadademy'),
            lists::menu(),
            ['multiple' => true]
        );
        $mform->addElement('advcheckbox', 'doubleoptin', get_string('doubleoptin', 'local_leadademy'));
        $mform->addHelpButton('doubleoptin', 'doubleoptin', 'local_leadademy');
        $mform->setDefault('doubleoptin', 1);
        $mform->addElement('text', 'tags', get_string('formtags', 'local_leadademy'), ['size' => 40]);
        $mform->setType('tags', PARAM_TEXT);
        $mform->addHelpButton('tags', 'formtags', 'local_leadademy');
        $mform->addElement('textarea', 'consenttext', get_string('consenttext', 'local_leadademy'), ['rows' => 2, 'cols' => 60]);
        $mform->setType('consenttext', PARAM_TEXT);
        $mform->addHelpButton('consenttext', 'consenttext', 'local_leadademy');
        $mform->setDefault('consenttext', get_string('consenttext_default', 'local_leadademy'));
        $mform->addElement('textarea', 'thankyou', get_string('thankyou', 'local_leadademy'), ['rows' => 3, 'cols' => 60]);
        $mform->setType('thankyou', PARAM_TEXT);
        $mform->addElement('text', 'redirecturl', get_string('redirecturl', 'local_leadademy'), ['size' => 60]);
        $mform->setType('redirecturl', PARAM_URL);
        $mform->addHelpButton('redirecturl', 'redirecturl', 'local_leadademy');

        $form = !empty($this->_customdata['id']) ? signup_forms::get((int) $this->_customdata['id']) : null;
        foreach (signup_forms::extensions() as $extension) {
            $extension->settings_definition($mform, $form);
            if ($form) {
                foreach ($extension->options($form) as $setting => $value) {
                    $mform->setDefault($extension->get_name() . '_' . $setting, $value);
                }
            }
        }

        $this->add_action_buttons();
    }

    /**
     * Checks of the extensions.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        foreach (signup_forms::extensions() as $extension) {
            $errors += $extension->settings_validation($data);
        }
        return $errors;
    }

    /**
     * Form data with the stored fields spread out over the checkboxes.
     *
     * @param \stdClass $form
     */
    public function set_form(\stdClass $form): void {
        $data = (array) $form;
        foreach (signup_forms::fields($form) as $name => $required) {
            $data['ask_' . $name] = 1;
            $data['require_' . $name] = (int) $required;
        }
        $data['listids'] = signup_forms::listids($form);
        $this->set_data($data);
    }
}
