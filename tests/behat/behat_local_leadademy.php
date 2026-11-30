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

/**
 * Behat steps for local_leadademy.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Gherkin\Node\TableNode;

/**
 * Behat steps for local_leadademy.
 */
class behat_local_leadademy extends behat_base {
    /**
     * Creates contacts.
     *
     * @Given /^the following Leadademy contacts exist:$/
     * @param TableNode $table Columns: email, and optionally firstname, lastname, status, consent (1 to record consent).
     */
    public function the_following_contacts_exist(TableNode $table): void {
        foreach ($table->getHash() as $row) {
            $consent = !empty($row['consent']);
            unset($row['consent']);
            $contact = \local_leadademy\contacts::create($row);
            if ($consent) {
                \local_leadademy\consent::record($contact->id, \local_leadademy\consent::GRANTED, 'manual');
            }
        }
    }

    /**
     * Creates automations, each with one "add a tag" step.
     *
     * @Given /^the following Leadademy automations exist:$/
     * @param TableNode $table Columns: name, trigger (such as tagadded), tag (added by the step), active (1 or 0).
     */
    public function the_following_automations_exist(TableNode $table): void {
        foreach ($table->getHash() as $row) {
            $id = \local_leadademy\automations::save((object) ['name' => $row['name'], 'triggertype' => $row['trigger']]);
            \local_leadademy\automations::save_step($id, 'addtag', ['id' => \local_leadademy\tags::id_for($row['tag'])]);
            if (!empty($row['active'])) {
                \local_leadademy\automations::activate($id);
            }
        }
    }

    /**
     * Opens the page of an automation.
     *
     * @Given /^I am on the Leadademy automation "(?P<name>[^"]*)"$/
     * @param string $name
     */
    public function i_am_on_the_automation(string $name): void {
        $this->execute('behat_general::i_visit', [(new moodle_url(
            '/local/leadademy/automations.php',
            ['action' => 'view', 'id' => $this->automation_id($name)]
        ))->out_as_local_url(false)]);
    }

    /**
     * Opens the form that adds a step to an automation.
     *
     * @When /^I start adding a "(?P<type>[^"]*)" step to the Leadademy automation "(?P<name>[^"]*)"$/
     * @param string $type Step type, such as addtag.
     * @param string $name
     */
    public function i_start_adding_a_step(string $type, string $name): void {
        $this->execute('behat_general::i_visit', [(new moodle_url(
            '/local/leadademy/automations.php',
            ['action' => 'step', 'id' => $this->automation_id($name), 'type' => $type]
        ))->out_as_local_url(false)]);
    }

    /**
     * The id of an automation by name.
     *
     * @param string $name
     * @return int
     */
    protected function automation_id(string $name): int {
        global $DB;
        return (int) $DB->get_field('local_leadademy_automation', 'id', ['name' => $name], MUST_EXIST);
    }
}
