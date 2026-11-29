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
