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
 * Drag the steps of an automation into a new order within their branch. The up and down links stay for keyboard use.
 *
 * @module     local_leadademy/steps
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';

/**
 * Set up the step list.
 */
export const init = () => {
    const list = document.querySelector('[data-region="leadademy-steps"]');
    if (!list) {
        return;
    }
    const rows = () => Array.from(list.querySelectorAll('[data-stepid]'));
    let dragged = null;

    rows().forEach((row) => {
        row.setAttribute('draggable', 'true');
        row.style.cursor = 'grab';
        row.addEventListener('dragstart', (e) => {
            dragged = row;
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', row.dataset.stepid);
            row.classList.add('opacity-50');
        });
        row.addEventListener('dragend', () => {
            row.classList.remove('opacity-50');
            dragged = null;
        });
        row.addEventListener('dragover', (e) => {
            if (!dragged || dragged === row || dragged.dataset.group !== row.dataset.group) {
                return;
            }
            e.preventDefault();
            // Drop above the middle of a row puts the step before it, below the middle after it.
            const box = row.getBoundingClientRect();
            row.parentNode.insertBefore(dragged, e.clientY < box.top + box.height / 2 ? row : row.nextSibling);
        });
        row.addEventListener('drop', (e) => {
            e.preventDefault();
        });
    });

    list.addEventListener('drop', () => {
        if (!dragged) {
            return;
        }
        const step = dragged;
        Ajax.call([{
            methodname: 'local_leadademy_move_step',
            args: {
                stepid: parseInt(step.dataset.stepid),
                position: rows().filter((row) => row.dataset.group === step.dataset.group).indexOf(step),
            },
        }])[0].then(() => {
            // Step numbers, counts and arrows follow the new order.
            window.location.reload();
            return null;
        }).catch(Notification.exception);
    });
};
