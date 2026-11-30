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
 * Drag deal cards between the stage columns of the deals board. The arrow links on each card stay for keyboard use.
 *
 * @module     local_leadademy/board
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';

const HOVER = 'border-primary';

/**
 * Set up the board.
 */
export const init = () => {
    const board = document.querySelector('[data-region="leadademy-board"]');
    if (!board) {
        return;
    }
    let dragged = null;

    board.querySelectorAll('[data-dealid]').forEach((card) => {
        card.setAttribute('draggable', 'true');
        card.style.cursor = 'grab';
        card.addEventListener('dragstart', (e) => {
            dragged = card;
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', card.dataset.dealid);
            card.classList.add('opacity-50');
        });
        card.addEventListener('dragend', () => {
            card.classList.remove('opacity-50');
            dragged = null;
        });
    });

    board.querySelectorAll('[data-stageid]').forEach((column) => {
        column.addEventListener('dragover', (e) => {
            if (dragged) {
                e.preventDefault();
                column.classList.add(HOVER);
            }
        });
        column.addEventListener('dragleave', (e) => {
            if (!column.contains(e.relatedTarget)) {
                column.classList.remove(HOVER);
            }
        });
        column.addEventListener('drop', (e) => {
            e.preventDefault();
            column.classList.remove(HOVER);
            if (!dragged || dragged.closest('[data-stageid]') === column) {
                return;
            }
            const card = dragged;
            column.querySelector('[data-region="cards"]').appendChild(card);
            Ajax.call([{
                methodname: 'local_leadademy_move_deal',
                args: {dealid: parseInt(card.dataset.dealid), stageid: parseInt(column.dataset.stageid)},
            }])[0].then(() => {
                // Totals and arrows follow the new stage.
                window.location.reload();
                return null;
            }).catch(Notification.exception);
        });
    });
};
