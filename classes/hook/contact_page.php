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

use stdClass;

/**
 * Lets other plugins add sections to a contact's page, under the deals and tasks.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets other plugins add sections to a Leadademy contact page')]
#[\core\attribute\tags('output')]
final class contact_page {
    /** @var array[] Sections: [heading, html]. */
    private array $sections = [];

    /**
     * Hook for one contact.
     *
     * @param stdClass $contact
     * @param \moodle_url $url The contact page, to come back to.
     */
    public function __construct(
        /** @var stdClass The contact. */
        public readonly stdClass $contact,
        /** @var \moodle_url The contact page. */
        public readonly \moodle_url $url,
    ) {
    }

    /**
     * Add a section.
     *
     * @param string $heading Plain text.
     * @param string $html
     */
    public function add_section(string $heading, string $html): void {
        $this->sections[] = [$heading, $html];
    }

    /**
     * The sections added so far.
     *
     * @return array[] [heading, html]
     */
    public function get_sections(): array {
        return $this->sections;
    }
}
