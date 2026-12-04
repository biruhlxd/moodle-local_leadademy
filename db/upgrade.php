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
 * Upgrade steps for local_leadademy.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_leadademy_upgrade($oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026113000) {
        // Consent history, signup forms and segments.
        $file = __DIR__ . '/install.xml';
        foreach (
            ['local_leadademy_consent', 'local_leadademy_form', 'local_leadademy_form_submission',
                'local_leadademy_segment'] as $table
        ) {
            if (!$dbman->table_exists($table)) {
                $dbman->install_one_table_from_xmldb_file($file, $table);
            }
        }
        upgrade_plugin_savepoint(true, 2026113000, 'local', 'leadademy');
    }

    if ($oldversion < 2026113001) {
        // Templates and campaigns.
        $file = __DIR__ . '/install.xml';
        $tables = ['local_leadademy_template', 'local_leadademy_campaign', 'local_leadademy_campaign_send',
            'local_leadademy_click'];
        foreach ($tables as $table) {
            if (!$dbman->table_exists($table)) {
                $dbman->install_one_table_from_xmldb_file($file, $table);
            }
        }
        upgrade_plugin_savepoint(true, 2026113001, 'local', 'leadademy');
    }

    if ($oldversion < 2026113003) {
        // Automations; automation emails can reach a contact more than once, so sends are no longer unique.
        $table = new xmldb_table('local_leadademy_campaign_send');
        $index = new xmldb_index('campaignid-contactid', XMLDB_INDEX_UNIQUE, ['campaignid', 'contactid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $index = new xmldb_index('campaignid-contactid', XMLDB_INDEX_NOTUNIQUE, ['campaignid', 'contactid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        $file = __DIR__ . '/install.xml';
        foreach (['local_leadademy_automation', 'local_leadademy_automation_step', 'local_leadademy_automation_run'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($file, $name);
            }
        }
        upgrade_plugin_savepoint(true, 2026113003, 'local', 'leadademy');
    }

    if ($oldversion < 2026113004) {
        // Pipelines, deals and tasks, with a first pipeline to start from.
        $file = __DIR__ . '/install.xml';
        $tables = ['local_leadademy_pipeline', 'local_leadademy_stage', 'local_leadademy_deal', 'local_leadademy_deal_course',
            'local_leadademy_task'];
        foreach ($tables as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file($file, $name);
            }
        }
        \local_leadademy\pipelines::create_default();
        upgrade_plugin_savepoint(true, 2026113004, 'local', 'leadademy');
    }

    if ($oldversion < 2026113009) {
        // Steps can sit in a branch of another step.
        $table = new xmldb_table('local_leadademy_automation_step');
        $field = new xmldb_field('parentid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'automationid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('branch', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null, 'parentid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('parentid', XMLDB_INDEX_NOTUNIQUE, ['parentid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026113009, 'local', 'leadademy');
    }

    if ($oldversion < 2026120100) {
        // Settings other plugins add to campaigns, and the variant of each email.
        $table = new xmldb_table('local_leadademy_campaign');
        $field = new xmldb_field('options', XMLDB_TYPE_TEXT, null, null, null, null, null, 'segmentid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('local_leadademy_campaign_send');
        $field = new xmldb_field('variant', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null, 'status');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026120100, 'local', 'leadademy');
    }

    if ($oldversion < 2026120401) {
        // Settings other plugins add to signup forms.
        $table = new xmldb_table('local_leadademy_form');
        $field = new xmldb_field('options', XMLDB_TYPE_TEXT, null, null, null, null, null, 'enabled');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026120401, 'local', 'leadademy');
    }

    return true;
}
