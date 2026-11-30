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

use local_leadademy\campaign\extension;

/**
 * Lets other plugins extend campaigns.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets other plugins extend Leadademy campaigns')]
#[\core\attribute\tags('message')]
final class campaign_extensions {
    /** @var extension[] By name. */
    private array $extensions = [];

    /**
     * Add an extension.
     *
     * @param extension $extension
     */
    public function add_extension(extension $extension): void {
        $this->extensions[$extension->get_name()] ??= $extension;
    }

    /**
     * The extensions added so far.
     *
     * @return extension[] By name.
     */
    public function get_extensions(): array {
        return $this->extensions;
    }
}
