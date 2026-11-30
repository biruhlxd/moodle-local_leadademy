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

namespace local_leadademy\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_leadademy\automations;

/**
 * Move an automation step to another position (drag and drop in the step list).
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class move_step extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'stepid' => new external_value(PARAM_INT, 'Step id'),
            'position' => new external_value(PARAM_INT, 'New position, from 0'),
        ]);
    }

    /**
     * Move the step.
     *
     * @param int $stepid
     * @param int $position
     * @return array
     */
    public static function execute(int $stepid, int $position): array {
        ['stepid' => $stepid, 'position' => $position] = self::validate_parameters(
            self::execute_parameters(),
            ['stepid' => $stepid, 'position' => $position]
        );
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/leadademy:manageautomations', $context);
        automations::move_step_to($stepid, $position);
        return ['done' => true];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'done' => new external_value(PARAM_BOOL, 'Moved'),
        ]);
    }
}
