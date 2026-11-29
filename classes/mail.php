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
 * Sends single emails to contacts, who may have no Moodle account.
 *
 * Campaign sending (phase 3) gets its own transports; this is for confirmations through Moodle's mail settings.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mail {
    /**
     * Email a contact.
     *
     * @param stdClass $contact
     * @param string $subject
     * @param string $text Plain text body.
     * @param string $html HTML body.
     * @return bool Whether Moodle accepted the message.
     */
    public static function send(stdClass $contact, string $subject, string $text, string $html): bool {
        $to = \core_user::get_noreply_user();
        $to->email = $contact->email;
        $to->firstname = $contact->firstname;
        $to->lastname = $contact->lastname;
        $to->mailformat = FORMAT_HTML;
        $to->emailstop = 0;
        return email_to_user($to, \core_user::get_noreply_user(), $subject, $text, $html);
    }

    /**
     * Ask a contact to confirm the lists they signed up for.
     *
     * @param stdClass $contact
     * @return bool
     */
    public static function send_confirmation(stdClass $contact): bool {
        global $SITE;
        $a = (object) [
            'site' => format_string($SITE->fullname),
            'name' => $contact->firstname !== '' ? $contact->firstname : $contact->email,
            'link' => tokens::url(tokens::CONFIRM, $contact->id)->out(false),
        ];
        $text = get_string('confirmemail_body', 'local_leadademy', $a);
        $html = text_to_html(s($text), false, false, true);
        $html = str_replace(s($a->link), \html_writer::link($a->link, s($a->link)), $html);
        return self::send($contact, get_string('confirmemail_subject', 'local_leadademy', $a), $text, $html);
    }
}
