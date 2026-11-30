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

use local_leadademy\campaign\transport;

/**
 * Lets other plugins add ways of sending Leadademy emails.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets other plugins add ways of sending Leadademy emails')]
#[\core\attribute\tags('message')]
final class transports {
    /** @var transport[] By type. */
    private array $transports = [];

    /**
     * Add a transport.
     *
     * @param transport $transport
     */
    public function add_transport(transport $transport): void {
        $this->transports[$transport->get_type()] ??= $transport;
    }

    /**
     * The transports added so far.
     *
     * @return transport[] By type.
     */
    public function get_transports(): array {
        return $this->transports;
    }
}
