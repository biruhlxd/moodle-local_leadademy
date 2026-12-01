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
 * Lets other plugins add tabs to the Leadademy pages, after the tabs of Leadademy.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets other plugins add tabs to the Leadademy pages')]
#[\core\attribute\tags('navigation')]
final class tabs {
    /** @var \tabobject[] Tabs added. */
    private array $tabs = [];

    /**
     * Add a tab. The caller checks the user may see it.
     *
     * @param string $id Passed to page::header() by the tab's page.
     * @param \moodle_url $url
     * @param string $name
     */
    public function add_tab(string $id, \moodle_url $url, string $name): void {
        $this->tabs[] = new \tabobject($id, $url, $name);
    }

    /**
     * The tabs added so far.
     *
     * @return \tabobject[]
     */
    public function get_tabs(): array {
        return $this->tabs;
    }
}
