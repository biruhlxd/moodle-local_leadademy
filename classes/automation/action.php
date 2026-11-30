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

namespace local_leadademy\automation;

use stdClass;

/**
 * An automation step another plugin adds through the \local_leadademy\hook\automation_types hook.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class action {
    /**
     * The name the step is stored under, unique across plugins, such as "local_example:invoice".
     *
     * @return string
     */
    abstract public function get_type(): string;

    /**
     * The name shown in the step menu.
     *
     * @return string
     */
    abstract public function get_name(): string;

    /**
     * Add the step's settings to its form. Element names are stored as the step's config.
     *
     * @param \MoodleQuickForm $mform
     */
    public function add_config(\MoodleQuickForm $mform): void {
    }

    /**
     * What the step does, in words, for the list of steps.
     *
     * @param array $config
     * @return string
     */
    public function describe(array $config): string {
        return $this->get_name();
    }

    /**
     * Do it for a contact. Throw an exception when it fails; the message is kept on the contact's timeline.
     *
     * @param stdClass $contact
     * @param array $config
     */
    abstract public function execute(stdClass $contact, array $config): void;

    /**
     * The branches of the step, for a step that holds other steps. Contacts go through the steps of the branch
     * choose_branch() names, then on to the step after this one.
     *
     * @return string[] Names shown in the builder by branch key (letters and digits, up to 20).
     */
    public function get_branches(): array {
        return [];
    }

    /**
     * Which branch a contact takes, after execute(). It must not change anything: the dry run calls it too.
     *
     * @param stdClass $contact
     * @param array $config
     * @return string A key from get_branches(), or '' to skip the branches.
     */
    public function choose_branch(stdClass $contact, array $config): string {
        return '';
    }
}
