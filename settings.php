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
 * Site settings for Leadademy.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_category(
        'local_leadademy_category',
        new lang_string('pluginname', 'local_leadademy')
    ));

    $settings = new admin_settingpage(
        'local_leadademy',
        new lang_string('settings', 'local_leadademy'),
        'local/leadademy:managesettings'
    );
    $settings->add(new admin_setting_configcheckbox(
        'local_leadademy/autosync',
        new lang_string('autosync', 'local_leadademy'),
        new lang_string('autosync_desc', 'local_leadademy'),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        'local_leadademy/syncstaff',
        new lang_string('syncstaff', 'local_leadademy'),
        new lang_string('syncstaff_desc', 'local_leadademy'),
        0
    ));

    $settings->add(new admin_setting_heading(
        'local_leadademy/sendinghdr',
        new lang_string('sendinghdr', 'local_leadademy'),
        new lang_string('sendinghdr_desc', 'local_leadademy')
    ));
    $settings->add(new admin_setting_configtext(
        'local_leadademy/fromname',
        new lang_string('fromname', 'local_leadademy'),
        '',
        '',
        PARAM_TEXT
    ));
    $settings->add(new admin_setting_configtext(
        'local_leadademy/fromemail',
        new lang_string('fromemail', 'local_leadademy'),
        new lang_string('fromemail_desc', 'local_leadademy'),
        '',
        PARAM_EMAIL
    ));
    $settings->add(new admin_setting_configtext(
        'local_leadademy/replyto',
        new lang_string('replyto', 'local_leadademy'),
        '',
        '',
        PARAM_EMAIL
    ));
    $settings->add(new admin_setting_configtextarea(
        'local_leadademy/postaladdress',
        new lang_string('postaladdress', 'local_leadademy'),
        new lang_string('postaladdress_desc', 'local_leadademy'),
        '',
        PARAM_TEXT,
        40,
        3
    ));
    $settings->add(new admin_setting_configselect(
        'local_leadademy/transport',
        new lang_string('transport', 'local_leadademy'),
        new lang_string('transport_desc', 'local_leadademy'),
        'moodle',
        [
            'moodle' => new lang_string('transport_moodle', 'local_leadademy'),
            'smtp' => new lang_string('transport_smtp', 'local_leadademy'),
        ] + array_map(fn($transport) => $transport->get_name(), \local_leadademy\campaign\mailer::extra_transports())
    ));
    $settings->add(new admin_setting_configtext(
        'local_leadademy/smtphost',
        new lang_string('smtphost', 'local_leadademy'),
        '',
        '',
        PARAM_HOST
    ));
    $settings->hide_if('local_leadademy/smtphost', 'local_leadademy/transport', 'neq', 'smtp');
    $settings->add(new admin_setting_configtext(
        'local_leadademy/smtpport',
        new lang_string('smtpport', 'local_leadademy'),
        '',
        587,
        PARAM_INT
    ));
    $settings->hide_if('local_leadademy/smtpport', 'local_leadademy/transport', 'neq', 'smtp');
    $settings->add(new admin_setting_configselect(
        'local_leadademy/smtpsecure',
        new lang_string('smtpsecure', 'local_leadademy'),
        '',
        'tls',
        ['' => new lang_string('none'), 'tls' => 'TLS', 'ssl' => 'SSL']
    ));
    $settings->hide_if('local_leadademy/smtpsecure', 'local_leadademy/transport', 'neq', 'smtp');
    $settings->add(new admin_setting_configtext(
        'local_leadademy/smtpuser',
        new lang_string('smtpuser', 'local_leadademy'),
        '',
        '',
        PARAM_RAW_TRIMMED
    ));
    $settings->hide_if('local_leadademy/smtpuser', 'local_leadademy/transport', 'neq', 'smtp');
    $settings->add(new admin_setting_configpasswordunmask(
        'local_leadademy/smtppass',
        new lang_string('smtppass', 'local_leadademy'),
        '',
        ''
    ));
    $settings->hide_if('local_leadademy/smtppass', 'local_leadademy/transport', 'neq', 'smtp');
    $settings->add(new admin_setting_configtext(
        'local_leadademy/perhour',
        new lang_string('perhour', 'local_leadademy'),
        new lang_string('perhour_desc', 'local_leadademy'),
        0,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtext(
        'local_leadademy/currency',
        new lang_string('currency', 'local_leadademy'),
        new lang_string('currency_desc', 'local_leadademy'),
        'USD',
        PARAM_ALPHA
    ));
    $settings->add(new admin_setting_configtext(
        'local_leadademy/emailcap',
        new lang_string('emailcap', 'local_leadademy'),
        new lang_string('emailcap_desc', 'local_leadademy'),
        1,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configcheckbox(
        'local_leadademy/requireconsent',
        new lang_string('requireconsent', 'local_leadademy'),
        new lang_string('requireconsent_desc', 'local_leadademy'),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        'local_leadademy/tracking',
        new lang_string('tracking', 'local_leadademy'),
        new lang_string('tracking_desc', 'local_leadademy'),
        1
    ));
    $ADMIN->add('local_leadademy_category', $settings);

    $ADMIN->add('local_leadademy_category', new admin_externalpage(
        'local_leadademy_contacts',
        new lang_string('tab_contacts', 'local_leadademy'),
        new moodle_url('/local/leadademy/index.php'),
        'local/leadademy:view'
    ));
    $ADMIN->add('local_leadademy_category', new admin_externalpage(
        'local_leadademy_fields',
        new lang_string('tab_fields', 'local_leadademy'),
        new moodle_url('/local/leadademy/fields.php'),
        'local/leadademy:managesettings'
    ));
    $settings = null;
}
