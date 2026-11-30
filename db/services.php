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

/**
 * Web services of local_leadademy, used by drag and drop on its pages.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_leadademy_move_deal' => [
        'classname' => \local_leadademy\external\move_deal::class,
        'description' => 'Move a deal to another stage of its pipeline.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/leadademy:managedeals',
    ],
    'local_leadademy_move_step' => [
        'classname' => \local_leadademy\external\move_step::class,
        'description' => 'Move an automation step to another position.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/leadademy:manageautomations',
    ],
];
