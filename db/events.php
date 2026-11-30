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
 * Moodle events that create contacts and fill their timelines.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    ['eventname' => '\core\event\user_created', 'callback' => '\local_leadademy\observer::user_created'],
    ['eventname' => '\core\event\user_updated', 'callback' => '\local_leadademy\observer::user_updated'],
    ['eventname' => '\core\event\user_deleted', 'callback' => '\local_leadademy\observer::user_deleted'],
    ['eventname' => '\core\event\user_enrolment_created', 'callback' => '\local_leadademy\observer::user_enrolment_created'],
    ['eventname' => '\core\event\user_enrolment_deleted', 'callback' => '\local_leadademy\observer::user_enrolment_deleted'],
    ['eventname' => '\core\event\course_completed', 'callback' => '\local_leadademy\observer::course_completed'],
    [
        'eventname' => '\core\event\course_module_completion_updated',
        'callback' => '\local_leadademy\observer::course_module_completion_updated',
    ],
    ['eventname' => '\core\event\badge_awarded', 'callback' => '\local_leadademy\observer::badge_awarded'],
    ['eventname' => '\core\event\user_loggedin', 'callback' => '\local_leadademy\observer::user_loggedin'],
    ['eventname' => '\core\event\user_graded', 'callback' => '\local_leadademy\observer::user_graded'],
    // From the Certificate admin tool (tool_certificate), when it is installed.
    [
        'eventname' => '\tool_certificate\event\certificate_issued',
        'callback' => '\local_leadademy\observer::certificate_issued',
    ],
];
