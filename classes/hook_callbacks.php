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

namespace local_leadademy;

/**
 * Hook callbacks.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Add Leadademy to the primary navigation of staff who can see contacts.
     *
     * @param \core\hook\navigation\primary_extend $hook
     */
    public static function primary_extend(\core\hook\navigation\primary_extend $hook): void {
        if (
            during_initial_install() || !isloggedin() || isguestuser()
                || !has_capability('local/leadademy:view', \context_system::instance())
        ) {
            return;
        }
        $hook->get_primaryview()->add(
            get_string('pluginname', 'local_leadademy'),
            new \moodle_url('/local/leadademy/dashboard.php'),
            \navigation_node::TYPE_CUSTOM,
            null,
            'local_leadademy'
        );
    }
}
