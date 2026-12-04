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

namespace local_leadademy\signup;

use stdClass;

/**
 * Something another plugin adds to signup forms: settings, elements of the public form, its checks and the values
 * kept from it.
 *
 * Settings an extension adds to the settings form are kept in the form's options, under the extension's name: fields
 * named "{name}_{setting}" are stored as options[name][setting].
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class extension {
    /**
     * A short unique name, used as the prefix of settings fields and the key of options.
     *
     * @return string
     */
    abstract public function get_name(): string;

    /**
     * Add fields to the settings form. Name each field "{name}_{setting}".
     *
     * @param \MoodleQuickForm $mform
     * @param stdClass|null $form Null for a new form.
     */
    public function settings_definition(\MoodleQuickForm $mform, ?stdClass $form): void {
    }

    /**
     * Check the settings this extension added.
     *
     * @param array $data
     * @return array Errors by field name.
     */
    public function settings_validation(array $data): array {
        return [];
    }

    /**
     * Change the public form once its fields are added, before the consent box and the button.
     *
     * @param \MoodleQuickForm $mform
     * @param stdClass $form
     */
    public function definition(\MoodleQuickForm $mform, stdClass $form): void {
    }

    /**
     * Whether a required field is required only some of the time. The form then does not require it and leaves the
     * check to validation().
     *
     * @param stdClass $form
     * @param string $field
     * @return bool
     */
    public function optional(stdClass $form, string $field): bool {
        return false;
    }

    /**
     * Check what a visitor filled in.
     *
     * @param stdClass $form
     * @param array $data
     * @return array Errors by field name.
     */
    public function validation(stdClass $form, array $data): array {
        return [];
    }

    /**
     * Change the values before they are saved, for example to drop fields the visitor did not see.
     *
     * @param stdClass $form
     * @param array $values
     * @return array
     */
    public function values(stdClass $form, array $values): array {
        return $values;
    }

    /**
     * The options this extension stored on a form.
     *
     * @param stdClass $form
     * @return array
     */
    final public function options(stdClass $form): array {
        $options = json_decode((string) ($form->options ?? ''), true);
        return (array) ($options[$this->get_name()] ?? []);
    }
}
