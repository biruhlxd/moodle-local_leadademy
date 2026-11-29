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
 * Consent to marketing messages. Each change is a new row, so the history shows who agreed to what, when and how.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class consent {
    /** @var string Agreed. */
    public const GRANTED = 'granted';
    /** @var string Took it back. */
    public const WITHDRAWN = 'withdrawn';
    /** @var string Email channel. */
    public const EMAIL = 'email';

    /**
     * Record a change of consent.
     *
     * @param int $contactid
     * @param string $status GRANTED or WITHDRAWN.
     * @param string $source Such as form:3, doubleoptin, prefs, import or manual.
     * @param string $wording The text the person agreed to.
     * @param string $channel
     * @return int The row id.
     */
    public static function record(
        int $contactid,
        string $status,
        string $source,
        string $wording = '',
        string $channel = self::EMAIL
    ): int {
        global $DB;
        $id = $DB->insert_record('local_leadademy_consent', (object) [
            'contactid' => $contactid,
            'channel' => $channel,
            'status' => $status === self::GRANTED ? self::GRANTED : self::WITHDRAWN,
            'source' => \core_text::substr($source, 0, 100),
            'ip' => \core_text::substr(getremoteaddr(''), 0, 45),
            'wording' => $wording,
            'timecreated' => time(),
        ]);
        activity::add($contactid, $status === self::GRANTED ? 'consentgranted' : 'consentwithdrawn', ['source' => $source]);
        return $id;
    }

    /**
     * The latest consent of a contact.
     *
     * @param int $contactid
     * @param string $channel
     * @return stdClass|null
     */
    public static function current(int $contactid, string $channel = self::EMAIL): ?stdClass {
        global $DB;
        $records = $DB->get_records(
            'local_leadademy_consent',
            ['contactid' => $contactid, 'channel' => $channel],
            'id DESC',
            '*',
            0,
            1
        );
        return reset($records) ?: null;
    }

    /**
     * Whether a contact's latest consent is granted.
     *
     * @param int $contactid
     * @param string $channel
     * @return bool
     */
    public static function granted(int $contactid, string $channel = self::EMAIL): bool {
        $current = self::current($contactid, $channel);
        return $current && $current->status === self::GRANTED;
    }

    /**
     * The consent history of a contact, newest first.
     *
     * @param int $contactid
     * @return stdClass[]
     */
    public static function history(int $contactid): array {
        global $DB;
        return $DB->get_records('local_leadademy_consent', ['contactid' => $contactid], 'id DESC');
    }

    /**
     * SQL that is true when contact c's latest email consent is granted.
     *
     * @param string $prefix Prefix for parameter names.
     * @return array [sql, params]
     */
    public static function granted_sql(string $prefix): array {
        $sql = "EXISTS (SELECT 1 FROM {local_leadademy_consent} cs
                         WHERE cs.contactid = c.id AND cs.channel = :{$prefix}ch1 AND cs.status = :{$prefix}granted
                           AND NOT EXISTS (SELECT 1 FROM {local_leadademy_consent} cs2
                                            WHERE cs2.contactid = c.id AND cs2.channel = :{$prefix}ch2 AND cs2.id > cs.id))";
        return [$sql, [$prefix . 'ch1' => self::EMAIL, $prefix . 'ch2' => self::EMAIL, $prefix . 'granted' => self::GRANTED]];
    }
}
