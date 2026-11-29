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
 * Click tracking: records the click, then goes to the link. No login: the link is signed, so it is not an open redirect.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Link clicked in an email.
require('../../config.php');

use local_leadademy\campaign\renderer;
use local_leadademy\campaigns;

$sendid = required_param('s', PARAM_INT);
$url = required_param('u', PARAM_URL);
$token = required_param('t', PARAM_ALPHANUM);

if (!preg_match('~^https?://~i', $url) || !hash_equals(renderer::sign($sendid, $url), $token)) {
    throw new moodle_exception('linkinvalid', 'local_leadademy');
}
campaigns::record_click($sendid, $url);
redirect($url);
