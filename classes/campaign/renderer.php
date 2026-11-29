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

use local_leadademy\tokens;
use stdClass;

/**
 * Turns a campaign into the email one contact gets: placeholders, tracked links, open pixel and the footer.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class renderer {
    /** @var string[] Placeholders and the contact field each one shows. */
    public const PLACEHOLDERS = ['{firstname}' => 'firstname', '{lastname}' => 'lastname', '{email}' => 'email',
        '{company}' => 'companyname'];

    /**
     * The signed tracking token of a send, for a value such as a link.
     *
     * @param int $sendid
     * @param string $value
     * @return string
     */
    public static function sign(int $sendid, string $value = ''): string {
        return substr(hash_hmac('sha256', $sendid . '|' . $value, get_site_identifier() . tokens::sign('track', $sendid)), 0, 16);
    }

    /**
     * The email of one contact.
     *
     * @param stdClass $campaign
     * @param stdClass $contact With companyname.
     * @param int $sendid 0 for a test email (no tracking).
     * @return array [subject, html, text, unsubscribe url]
     */
    public static function render(stdClass $campaign, stdClass $contact, int $sendid): array {
        global $SITE;
        $replace = [];
        foreach (self::PLACEHOLDERS as $placeholder => $field) {
            $replace[$placeholder] = (string) ($contact->$field ?? '');
        }
        $subject = strtr($campaign->subject, $replace);
        $html = strtr($campaign->body, array_map('s', $replace));

        $prefs = tokens::url(tokens::PREFS, $contact->id);
        $unsubscribe = new \moodle_url('/local/leadademy/unsubscribe.php', ['c' => $contact->id,
            't' => tokens::sign(tokens::PREFS, $contact->id), 'cid' => $campaign->id]);
        // The plain text part is made before links are rewritten, so it shows the real addresses.
        $text = html_entity_decode(html_to_text($html, 78, true), ENT_QUOTES | ENT_HTML5, 'UTF-8') . "\n\n"
            . get_string('emailfooter_text', 'local_leadademy', (object) [
                'prefs' => $prefs->out(false),
                'unsubscribe' => $unsubscribe->out(false),
            ]) . "\n" . get_config('local_leadademy', 'postaladdress');
        $tracking = $sendid && get_config('local_leadademy', 'tracking');
        if ($tracking) {
            $html = preg_replace_callback('/<a\s([^>]*?)href=(["\'])(https?:\/\/[^"\']+)\2/i', function ($m) use ($sendid) {
                $url = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5);
                $click = new \moodle_url('/local/leadademy/click.php', ['s' => $sendid, 'u' => $url,
                    't' => self::sign($sendid, $url)]);
                return '<a ' . $m[1] . 'href=' . $m[2] . $click->out() . $m[2];
            }, $html);
        }

        $address = s(get_config('local_leadademy', 'postaladdress'));
        $footer = '<hr style="border:0;border-top:1px solid #ddd;margin:24px 0 12px">'
            . '<p style="font-size:12px;color:#666;line-height:1.5">'
            . get_string('emailfooter', 'local_leadademy', (object) [
                'site' => s(format_string($SITE->fullname)),
                'prefs' => '<a href="' . $prefs->out() . '" style="color:#666">'
                    . get_string('emailfooter_prefs', 'local_leadademy') . '</a>',
                'unsubscribe' => '<a href="' . $unsubscribe->out() . '" style="color:#666">'
                    . get_string('emailfooter_unsubscribe', 'local_leadademy') . '</a>',
            ])
            . '<br>' . nl2br($address) . '</p>';
        if ($tracking) {
            $pixel = new \moodle_url('/local/leadademy/open.php', ['s' => $sendid, 't' => self::sign($sendid)]);
            $footer .= '<img src="' . $pixel->out() . '" width="1" height="1" alt="" style="display:block;border:0">';
        }
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
            . '<title>' . s($subject) . '</title></head><body style="margin:0;padding:0;background:#f4f4f5">'
            . '<div style="max-width:600px;margin:0 auto;padding:24px;background:#ffffff;font-family:Arial,sans-serif;'
            . 'font-size:16px;line-height:1.5;color:#222">' . $html . $footer . '</div></body></html>';
        return [$subject, $html, $text, $unsubscribe->out(false)];
    }
}
