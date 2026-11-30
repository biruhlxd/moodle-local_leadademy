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
 * Lets other plugins change how many pipelines Leadademy allows.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets other plugins change how many pipelines Leadademy allows')]
#[\core\attribute\tags('user')]
final class limits {
    /** @var int Pipelines allowed; 0 for no limit. */
    private int $maxpipelines = 1;

    /**
     * Change how many pipelines there can be.
     *
     * @param int $max 0 for no limit.
     */
    public function set_max_pipelines(int $max): void {
        $this->maxpipelines = max(0, $max);
    }

    /**
     * How many pipelines there can be.
     *
     * @return int 0 for no limit.
     */
    public function get_max_pipelines(): int {
        return $this->maxpipelines;
    }
}
