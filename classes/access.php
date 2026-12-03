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

namespace local_leadademy;

use stdClass;

/**
 * Which contacts, deals and companies a user may see. Other plugins limit it through hook\record_access.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class access {
    /** @var array Owners by user id, for this request. */
    private static array $cache = [];

    /**
     * Owners whose records a user sees.
     *
     * @param int $userid 0 for the current user.
     * @return int[]|null Null for all records.
     */
    public static function owners(int $userid = 0): ?array {
        global $USER;
        $userid = $userid ?: (int) $USER->id;
        if (!array_key_exists($userid, self::$cache)) {
            $hook = new hook\record_access($userid);
            \core\di::get(\core\hook\manager::class)->dispatch($hook);
            self::$cache[$userid] = $hook->get_owners();
        }
        return self::$cache[$userid];
    }

    /**
     * SQL that keeps only the records a user sees, for a contact, deal or company table.
     *
     * @param string $alias The table alias, such as c, d or co.
     * @param int $userid 0 for the current user.
     * @return array [sql, params]
     */
    public static function sql(string $alias, int $userid = 0): array {
        global $DB;
        $owners = self::owners($userid);
        if ($owners === null) {
            return ['1 = 1', []];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_merge([0], $owners), SQL_PARAMS_NAMED, 'raown');
        return ["$alias.ownerid $insql", $params];
    }

    /**
     * Whether a user sees a record.
     *
     * @param stdClass|null $record A contact, deal or company with ownerid.
     * @param int $userid 0 for the current user.
     * @return bool
     */
    public static function can_see(?stdClass $record, int $userid = 0): bool {
        if (!$record) {
            return false;
        }
        $owners = self::owners($userid);
        return $owners === null || empty($record->ownerid) || in_array((int) $record->ownerid, $owners, true);
    }

    /**
     * Stop the page when the current user may not see a record.
     *
     * @param stdClass|null $record
     */
    public static function require(?stdClass $record): void {
        if ($record && !self::can_see($record)) {
            throw new \moodle_exception('nopermissions', 'error', '', get_string('recordhidden', 'local_leadademy'));
        }
    }

    /**
     * Forget the owners worked out so far, after teams or settings change.
     */
    public static function reset(): void {
        self::$cache = [];
    }
}
