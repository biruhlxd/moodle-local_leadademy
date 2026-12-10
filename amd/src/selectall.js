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

/**

/**
 * A "select all" checkbox for the checkboxes of a list.
 *
 * @module     local_leadademy/selectall
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Tick or clear every checkbox with data-leadademy-select when the box with data-leadademy-selectall changes.
 */
export const init = () => {
    const all = document.querySelector('[data-leadademy-selectall]');
    if (!all) {
        return;
    }
    all.addEventListener('change', () => {
        document.querySelectorAll('[data-leadademy-select]').forEach((box) => {
            box.checked = all.checked;
        });
    });
};
