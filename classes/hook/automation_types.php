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

namespace local_leadademy\hook;

use local_leadademy\automation\action;
use local_leadademy\automations;

/**
 * Lets other plugins add triggers and actions to Leadademy automations.
 *
 * A plugin that adds a trigger lets contacts in by calling \local_leadademy\automation\engine::trigger().
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets other plugins add triggers and actions to Leadademy automations')]
#[\core\attribute\tags('user', 'message')]
final class automation_types {
    /** @var string[] Trigger names by type. */
    private array $triggers = [];
    /** @var action[] Actions by type. */
    private array $actions = [];
    /** @var int Active automations allowed; 0 for no limit. */
    private int $maxactive = automations::MAX_ACTIVE;

    /**
     * Add a trigger.
     *
     * @param string $type Unique across plugins, such as "local_example:invoiced".
     * @param string $name Shown in the trigger menu.
     */
    public function add_trigger(string $type, string $name): void {
        $this->triggers[$type] ??= $name;
    }

    /**
     * Add an action.
     *
     * @param action $action
     */
    public function add_action(action $action): void {
        $this->actions[$action->get_type()] ??= $action;
    }

    /**
     * Change how many automations can be active at once.
     *
     * @param int $max 0 for no limit.
     */
    public function set_max_active(int $max): void {
        $this->maxactive = max(0, $max);
    }

    /**
     * The triggers added so far.
     *
     * @return string[] Names by type.
     */
    public function get_triggers(): array {
        return $this->triggers;
    }

    /**
     * The actions added so far.
     *
     * @return action[] By type.
     */
    public function get_actions(): array {
        return $this->actions;
    }

    /**
     * How many automations can be active at once.
     *
     * @return int 0 for no limit.
     */
    public function get_max_active(): int {
        return $this->maxactive;
    }
}
