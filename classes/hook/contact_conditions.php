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

/**
 * Lets other plugins add contact conditions to Leadademy segments, steps and goals.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets other plugins add contact conditions to Leadademy segments, steps and goals')]
#[\core\attribute\tags('user')]
final class contact_conditions {
    /** @var array[] Conditions by type: name, group, sql, options. */
    private array $conditions = [];

    /**
     * Add a condition.
     *
     * @param string $type Letters, digits and underscores, unique across plugins, such as "local_example_paid".
     * @param string $name Shown in the condition menus; with options, a string with {$a} for the option's name.
     * @param string $group The menu group it is shown in.
     * @param callable $sql function(string $value, string $prefix, string $id): array, returning [sql, params]. The SQL
     *     is about the contact table, aliased c; parameter names start with $prefix. $value is what was typed in the value
     *     box, $id the option chosen ('' without options).
     * @param string[] $options Choices by id, such as campaigns, each shown as its own menu entry.
     */
    public function add_condition(string $type, string $name, string $group, callable $sql, array $options = []): void {
        if (preg_match('/^\w+$/', $type)) {
            $this->conditions[$type] ??= ['name' => $name, 'group' => $group, 'sql' => $sql, 'options' => $options];
        }
    }

    /**
     * The conditions added so far.
     *
     * @return array[] By type: name, group, sql, options.
     */
    public function get_conditions(): array {
        return $this->conditions;
    }
}
