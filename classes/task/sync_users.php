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

namespace local_leadademy\task;

use local_leadademy\sync;

/**
 * Gives Moodle users without a contact one, when user sync is on.
 *
 * Events cover new users; this catches users from before the plugin was installed and any an event missed.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_users extends \core\task\scheduled_task {
    /** @var int Stop after this many seconds; the next run carries on. */
    private const TIME_LIMIT = 60;

    /**
     * Name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_syncusers', 'local_leadademy');
    }

    /**
     * Run the task.
     */
    public function execute(): void {
        if (!sync::enabled()) {
            return;
        }
        $end = time() + self::TIME_LIMIT;
        $last = 0;
        do {
            $last = sync::all_users(500, $last);
        } while ($last && time() < $end);
        mtrace($last ? "Stopped at user $last; the next run carries on." : 'All users have contacts.');
    }
}
