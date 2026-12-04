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
use local_leadademy\signup_forms;

/**
 * The signup form visitors fill in.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class public_signup_form extends \moodleform {
    /**
     * Form definition. Custom data: form (the signup form record).
     */
    protected function definition(): void {
        $mform = $this->_form;
        $form = $this->_customdata['form'];
        $mform->addElement('hidden', 'id', $form->id);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'embed', $this->_customdata['embed'] ?? 0);
        $mform->setType('embed', PARAM_BOOL);

        $mform->addElement('text', 'email', get_string('email'), ['size' => 40, 'autocomplete' => 'email']);
        $mform->setType('email', PARAM_RAW_TRIMMED);
        $mform->addRule('email', null, 'required', null, 'client');
        $mform->addRule('email', null, 'email', null, 'client');

        $definitions = [];
        foreach (fields::definitions(fields::CONTACT) as $field) {
            $definitions[$field->shortname] = $field;
        }
        $labels = signup_forms::available_fields();
        $autocomplete = ['firstname' => 'given-name', 'lastname' => 'family-name', 'phone' => 'tel', 'company' => 'organization'];
        foreach (signup_forms::fields($form) as $name => $required) {
            if (!isset($labels[$name])) {
                continue;
            }
            $field = $definitions[$name] ?? null;
            if ($field && $field->datatype === 'select') {
                $mform->addElement('select', $name, $labels[$name], ['' => get_string('choosedots')] + fields::choices($field));
            } else if ($field && $field->datatype === 'checkbox') {
                $mform->addElement('advcheckbox', $name, $labels[$name]);
            } else if ($field && $field->datatype === 'date') {
                $mform->addElement('date_selector', $name, $labels[$name], ['optional' => !$required]);
            } else {
                $mform->addElement('text', $name, $labels[$name], ['size' => 40,
                    'autocomplete' => $autocomplete[$name] ?? 'off']);
                $mform->setType($name, PARAM_TEXT);
            }
            if ($required && (!$field || $field->datatype !== 'checkbox') && !$this->optional($form, $name)) {
                $mform->addRule($name, null, 'required', null, 'client');
            }
        }
        foreach (signup_forms::extensions() as $extension) {
            $extension->definition($mform, $form);
        }

        // Bots fill in every field; people never see this one.
        $mform->addElement('html', '<div class="d-none" aria-hidden="true">');
        $mform->addElement('text', 'website', get_string('formwebsite', 'local_leadademy'), ['tabindex' => '-1',
            'autocomplete' => 'off']);
        $mform->setType('website', PARAM_RAW);
        $mform->addElement('html', '</div>');

        if ($form->consenttext !== '') {
            $mform->addElement('advcheckbox', 'consent', '', format_string($form->consenttext));
            $mform->addRule('consent', get_string('required'), 'nonzero', null, 'client');
        }
        $this->add_action_buttons(false, get_string('formsubmit', 'local_leadademy'));
    }

    /**
     * Check the email and the consent box.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!validate_email($data['email'])) {
            $errors['email'] = get_string('invalidemail');
        }
        $form = $this->_customdata['form'];
        if ($form->consenttext !== '' && empty($data['consent'])) {
            $errors['consent'] = get_string('required');
        }
        foreach (signup_forms::extensions() as $extension) {
            $errors += $extension->validation($form, $data);
        }
        return $errors;
    }

    /**
     * Whether an extension makes a required field required only some of the time.
     *
     * @param \stdClass $form
     * @param string $name
     * @return bool
     */
    private function optional(\stdClass $form, string $name): bool {
        foreach (signup_forms::extensions() as $extension) {
            if ($extension->optional($form, $name)) {
                return true;
            }
        }
        return false;
    }
}
