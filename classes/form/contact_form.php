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

use local_leadademy\companies;
use local_leadademy\contacts;
use local_leadademy\fields;
use local_leadademy\lists;
use local_leadademy\output\page;
use local_leadademy\tags;

/**
 * Add or edit a contact.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class contact_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'email', get_string('email'), ['size' => 40]);
        $mform->setType('email', PARAM_RAW_TRIMMED);
        $mform->addRule('email', null, 'required', null, 'client');
        $mform->addRule('email', null, 'email', null, 'client');
        foreach (['firstname', 'lastname'] as $name) {
            $mform->addElement('text', $name, get_string($name), ['size' => 30]);
            $mform->setType($name, PARAM_TEXT);
            $mform->addRule($name, null, 'maxlength', 100, 'client');
        }
        $mform->addElement('text', 'phone', get_string('phone'), ['size' => 20]);
        $mform->setType('phone', PARAM_TEXT);
        $mform->addRule('phone', null, 'maxlength', 30, 'client');
        $mform->addElement('select', 'status', get_string('status', 'local_leadademy'), contacts::status_options());
        $mform->setDefault('status', 'lead');
        $mform->addElement(
            'autocomplete',
            'companyid',
            get_string('company', 'local_leadademy'),
            [0 => get_string('none')] + companies::menu()
        );
        $mform->addElement('select', 'ownerid', get_string('owner', 'local_leadademy'), page::owner_menu());

        $tagnames = array_values(tags::menu());
        $mform->addElement(
            'autocomplete',
            'tags',
            get_string('tags', 'local_leadademy'),
            array_combine($tagnames, $tagnames) ?: [],
            ['multiple' => true, 'tags' => true]
        );
        $mform->addElement(
            'autocomplete',
            'lists',
            get_string('lists', 'local_leadademy'),
            lists::menu(),
            ['multiple' => true]
        );
        $mform->addHelpButton('lists', 'lists', 'local_leadademy');

        fields::add_to_form($mform, fields::CONTACT);
        $this->add_action_buttons();
    }

    /**
     * Check the email is valid and not used by another contact.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $email = contacts::normalise_email($data['email']);
        if (!validate_email($email)) {
            $errors['email'] = get_string('invalidemail');
        } else if (($other = contacts::get_by_email($email)) && $other->id != $data['id']) {
            $errors['email'] = get_string('emailexists', 'local_leadademy');
        }
        return $errors;
    }
}
