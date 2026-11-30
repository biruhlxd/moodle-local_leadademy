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

/**
 * Sends campaign emails, through Moodle's mail settings or the plugin's own SMTP server.
 *
 * One SMTP connection is kept open for a batch; call close() at the end.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mailer {
    /** @var string Use Moodle's outgoing mail settings. */
    public const TRANSPORT_MOODLE = 'moodle';
    /** @var string Use the SMTP server set in Leadademy's settings. */
    public const TRANSPORT_SMTP = 'smtp';

    /** @var \moodle_phpmailer|null The open SMTP connection of a batch. */
    private static ?\moodle_phpmailer $smtp = null;

    /** @var transport[]|null Transports other plugins added, for this request. */
    private static ?array $transports = null;

    /**
     * Transports other plugins added.
     *
     * @return transport[] By type.
     */
    public static function extra_transports(): array {
        if (self::$transports === null || PHPUNIT_TEST) {
            $hook = new \local_leadademy\hook\transports();
            \core\di::get(\core\hook\manager::class)->dispatch($hook);
            self::$transports = $hook->get_transports();
        }
        return self::$transports;
    }

    /**
     * The transport another plugin added that the settings choose, if any.
     *
     * @return transport|null
     */
    private static function extra(): ?transport {
        $type = (string) get_config('local_leadademy', 'transport');
        return in_array($type, [self::TRANSPORT_MOODLE, self::TRANSPORT_SMTP, ''], true) ? null
            : (self::extra_transports()[$type] ?? null);
    }

    /**
     * Whether the sender is set up well enough to send campaigns.
     *
     * @return string Empty when ready, else the name of the string that says what is missing.
     */
    public static function missing_setting(): string {
        $config = get_config('local_leadademy');
        if (empty($config->fromemail) || !validate_email($config->fromemail)) {
            return 'setupfromemail';
        }
        if (trim($config->postaladdress ?? '') === '') {
            return 'setuppostaladdress';
        }
        $transport = $config->transport ?? self::TRANSPORT_MOODLE;
        if ($transport === self::TRANSPORT_SMTP && empty($config->smtphost)) {
            return 'setupsmtphost';
        }
        if (!in_array($transport, [self::TRANSPORT_MOODLE, self::TRANSPORT_SMTP], true)) {
            $extra = self::extra();
            if (!$extra || !$extra->is_ready()) {
                return 'setuptransport';
            }
        }
        return '';
    }

    /**
     * A mailer ready for a new message.
     *
     * @return \moodle_phpmailer
     */
    private static function get(): \moodle_phpmailer {
        global $CFG;
        $config = get_config('local_leadademy');
        if (($config->transport ?? self::TRANSPORT_MOODLE) !== self::TRANSPORT_SMTP) {
            return get_mailer();
        }
        if (!self::$smtp) {
            require_once($CFG->libdir . '/phpmailer/moodle_phpmailer.php');
            $mail = new \moodle_phpmailer();
            $mail->isSMTP();
            $mail->Host = $config->smtphost;
            $mail->Port = (int) ($config->smtpport ?: 587);
            $mail->SMTPSecure = in_array($config->smtpsecure ?? '', ['tls', 'ssl'], true) ? $config->smtpsecure : '';
            $mail->SMTPAuth = !empty($config->smtpuser);
            $mail->Username = $config->smtpuser ?? '';
            $mail->Password = $config->smtppass ?? '';
            $mail->SMTPKeepAlive = true;
            self::$smtp = $mail;
        }
        $mail = self::$smtp;
        $mail->clearAllRecipients();
        $mail->clearReplyTos();
        $mail->clearAttachments();
        $mail->clearCustomHeaders();
        return $mail;
    }

    /**
     * Send one email.
     *
     * @param string $toemail
     * @param string $toname
     * @param string $subject
     * @param string $html
     * @param string $text
     * @param string $unsubscribeurl One-click unsubscribe address for the List-Unsubscribe header.
     * @return string Empty when sent, else the error.
     */
    public static function send(
        string $toemail,
        string $toname,
        string $subject,
        string $html,
        string $text,
        string $unsubscribeurl
    ): string {
        global $CFG;
        if (!empty($CFG->noemailever) && !PHPUNIT_TEST) {
            return 'Email is turned off on this site ($CFG->noemailever).';
        }
        $config = get_config('local_leadademy');
        if ($extra = self::extra()) {
            $replyto = !empty($config->replyto) && validate_email($config->replyto) ? $config->replyto : '';
            try {
                $error = $extra->send((object) ['fromemail' => $config->fromemail, 'fromname' => $config->fromname ?? '',
                    'replyto' => $replyto, 'toemail' => $toemail, 'toname' => $toname, 'subject' => $subject,
                    'html' => $html, 'text' => $text, 'headers' => ['List-Unsubscribe' => '<' . $unsubscribeurl . '>',
                    'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']]);
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
            return \core_text::substr($error, 0, 255);
        }
        $mail = self::get();
        try {
            $mail->CharSet = 'UTF-8';
            $mail->setFrom($config->fromemail, $config->fromname ?? '', false);
            if (!empty($config->replyto) && validate_email($config->replyto)) {
                $mail->addReplyTo($config->replyto);
            }
            $mail->addAddress($toemail, $toname);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = $html;
            $mail->AltBody = $text;
            $mail->addCustomHeader('List-Unsubscribe', '<' . $unsubscribeurl . '>');
            $mail->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            $sent = $mail->send();
            $error = $sent ? '' : (string) $mail->ErrorInfo;
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        if ($mail !== self::$smtp) {
            get_mailer('put', $mail);
        }
        return \core_text::substr($error, 0, 255);
    }

    /**
     * Close the SMTP connection of a batch.
     */
    public static function close(): void {
        self::extra()?->close();
        if (self::$smtp) {
            self::$smtp->smtpClose();
            self::$smtp = null;
        }
    }
}
