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
use local_leadademy\deals;

/**
 * Move a deal to another stage of its pipeline (drag and drop on the board).
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class move_deal extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'dealid' => new external_value(PARAM_INT, 'Deal id'),
            'stageid' => new external_value(PARAM_INT, 'Stage id'),
        ]);
    }

    /**
     * Move the deal.
     *
     * @param int $dealid
     * @param int $stageid
     * @return array
     */
    public static function execute(int $dealid, int $stageid): array {
        ['dealid' => $dealid, 'stageid' => $stageid] = self::validate_parameters(
            self::execute_parameters(),
            ['dealid' => $dealid, 'stageid' => $stageid]
        );
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/leadademy:managedeals', $context);
        \local_leadademy\access::require(deals::get($dealid));
        deals::move($dealid, $stageid);
        return ['status' => deals::get($dealid)->status];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'open, won or lost'),
        ]);
    }
}
