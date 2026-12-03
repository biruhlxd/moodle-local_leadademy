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
 * Lets other plugins limit which contacts, deals and companies a user sees.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets other plugins limit which contacts, deals and companies a user sees')]
#[\core\attribute\tags('user')]
final class record_access {
    /** @var int[]|null Owners whose records the user sees; null for all records. */
    private ?array $owners = null;

    /**
     * Create the hook.
     *
     * @param int $userid The user whose view is limited.
     */
    public function __construct(
        /** @var int The user whose view is limited. */
        public readonly int $userid,
    ) {
    }

    /**
     * Show the user only records these users own, and records nobody owns.
     *
     * @param int[] $userids
     */
    public function set_owners(array $userids): void {
        $this->owners = array_values(array_unique(array_map('intval', $userids)));
    }

    /**
     * Owners whose records the user sees.
     *
     * @return int[]|null Null for all records.
     */
    public function get_owners(): ?array {
        return $this->owners;
    }
}
