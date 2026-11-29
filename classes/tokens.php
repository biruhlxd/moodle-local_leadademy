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

/**
 * Signed links for people who have no login: confirming a subscription and managing preferences.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tokens {
    /** @var string Confirm pending list memberships (double opt-in). */
    public const CONFIRM = 'confirm';
    /** @var string Open the preference page. */
    public const PREFS = 'prefs';

    /**
     * The site's signing secret, created the first time it is needed.
     *
     * @return string
     */
    private static function secret(): string {
        $secret = get_config('local_leadademy', 'secret');
        if (!$secret) {
            $secret = random_string(64);
            set_config('secret', $secret, 'local_leadademy');
        }
        return $secret;
    }

    /**
     * The token for a purpose and contact.
     *
     * @param string $purpose CONFIRM or PREFS.
     * @param int $contactid
     * @return string
     */
    public static function sign(string $purpose, int $contactid): string {
        return substr(hash_hmac('sha256', $purpose . ':' . $contactid, self::secret()), 0, 32);
    }

    /**
     * Whether a token is right for a purpose and contact.
     *
     * @param string $purpose
     * @param int $contactid
     * @param string $token
     * @return bool
     */
    public static function check(string $purpose, int $contactid, string $token): bool {
        return $contactid > 0 && $token !== '' && hash_equals(self::sign($purpose, $contactid), $token);
    }

    /**
     * The signed link of a contact.
     *
     * @param string $purpose CONFIRM (confirm.php) or PREFS (prefs.php).
     * @param int $contactid
     * @return \moodle_url
     */
    public static function url(string $purpose, int $contactid): \moodle_url {
        $script = $purpose === self::CONFIRM ? 'confirm' : 'prefs';
        return new \moodle_url("/local/leadademy/$script.php", ['c' => $contactid, 't' => self::sign($purpose, $contactid)]);
    }
}
