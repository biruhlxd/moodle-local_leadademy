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
 * Lets other plugins add lines, such as meetings, to the daily email that lists each user's tasks due today.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets other plugins add lines to the Leadademy daily email')]
#[\core\attribute\tags('message')]
final class digest {
    /** @var array<int, array[]> Lines by user id: [time, text]. */
    private array $lines = [];

    /**
     * Hook for one day.
     *
     * @param int $from Start of the day.
     * @param int $to End of the day.
     */
    public function __construct(
        /** @var int Start of the day. */
        public readonly int $from,
        /** @var int End of the day. */
        public readonly int $to,
    ) {
    }

    /**
     * Add a line for a user.
     *
     * @param int $userid
     * @param int $time Lines are sorted by this.
     * @param string $text Plain text.
     */
    public function add_line(int $userid, int $time, string $text): void {
        $this->lines[$userid][] = [$time, $text];
    }

    /**
     * The lines added so far.
     *
     * @return array<int, array[]> By user id: [time, text].
     */
    public function get_lines(): array {
        return $this->lines;
    }
}
