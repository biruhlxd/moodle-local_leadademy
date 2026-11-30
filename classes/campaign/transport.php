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

namespace local_leadademy\campaign;

use stdClass;

/**
 * A way of sending emails another plugin adds through the \local_leadademy\hook\transports hook, such as an email
 * service's API. It is offered in the "Send emails through" setting.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class transport {
    /**
     * The name it is stored under, unique across plugins, such as "local_example:service".
     *
     * @return string
     */
    abstract public function get_type(): string;

    /**
     * The name shown in the setting.
     *
     * @return string
     */
    abstract public function get_name(): string;

    /**
     * Whether its own settings are complete.
     *
     * @return bool
     */
    public function is_ready(): bool {
        return true;
    }

    /**
     * Send one email.
     *
     * @param stdClass $message fromemail, fromname, replyto (may be ''), toemail, toname, subject, html, text and
     *     headers (array of extra header values by name, such as List-Unsubscribe).
     * @return string Empty when sent, else the error.
     */
    abstract public function send(stdClass $message): string;

    /**
     * Called at the end of a batch of sends, to close connections.
     */
    public function close(): void {
    }
}
