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
 * Plugin upgrade steps are defined here.
 *
 * @package     local_coursegen
 * @category    upgrade
 * @copyright   2025 Josue Condori <https://datacurso.com>
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute local_coursegen upgrade from the given old version.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_coursegen_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();
    // Add local_coursegen_model table.
    if ($oldversion < 2025091701) {
        // Define table local_coursegen_model to be created.
        $table = new xmldb_table('local_coursegen_model');

        // Adding fields to table local_coursegen_model.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('content', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('deleted', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

        // Adding keys to table local_coursegen_model.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        // Conditionally launch create table for local_coursegen_model.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Datacurso savepoint reached.
        upgrade_plugin_savepoint(true, 2025091701, 'local', 'coursegen');
    }

    // Add local_coursegen_course_context table.
    if ($oldversion < 2025091704) {
        // Define table local_coursegen_course_context to be created.
        $table = new xmldb_table('local_coursegen_course_context');

        // Adding fields to table local_coursegen_course_context.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('context_type', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('model_id', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

        // Adding keys to table local_coursegen_course_context.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('model_id', XMLDB_KEY_FOREIGN, ['model_id'], 'local_coursegen_model', ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        // Conditionally launch create table for local_coursegen_course_context.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2025091704, 'local', 'coursegen');
    }

    if ($oldversion < 2025092001) {
        // Define table local_coursegen_course_sessions to be created.
        $table = new xmldb_table('local_coursegen_course_sessions');

        // Adding fields to table local_coursegen_course_sessions.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('session_id', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('status', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

        // Adding keys to table local_coursegen_course_sessions.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);

        // Conditionally launch create table for local_coursegen_course_sessions.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2025092001, 'local', 'coursegen');
    }

    // Add local_coursegen_module_jobs table for AI module generation tracking.
    if ($oldversion < 2025092401) {
        // Define table local_coursegen_module_jobs to be created.
        $table = new xmldb_table('local_coursegen_module_jobs');

        // Adding fields to table local_coursegen_module_jobs.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('job_id', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('status', XMLDB_TYPE_CHAR, '50', null, null, null, null);
        $table->add_field('generate_images', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('context_type', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        $table->add_field('model_name', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('sectionnum', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('beforemod', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);

        // Adding keys to table local_coursegen_module_jobs.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);

        // Conditionally launch create table for local_coursegen_module_jobs.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2025092401, 'local', 'coursegen');
    }

    if ($oldversion < 2025112801) {
        $table = new xmldb_table('local_coursegen_course_context');

        $prompttext = new xmldb_field('prompt_text', XMLDB_TYPE_TEXT, null, null, null, null, null, 'model_id');
        if (!$dbman->field_exists($table, $prompttext)) {
            $dbman->add_field($table, $prompttext);
        }

        upgrade_plugin_savepoint(true, 2025112801, 'local', 'coursegen');
    }

    if ($oldversion < 2025120300) {
        // Define table local_coursegen_model to be renamed to local_coursegen_system_instruction.
        $table = new xmldb_table('local_coursegen_model');

        // Launch rename table for local_coursegen_system_instruction.
        $dbman->rename_table($table, 'local_coursegen_system_instruction');

        // Rename field model_id on table local_coursegen_course_context to system_instruction_id.
        $table = new xmldb_table('local_coursegen_course_context');
        $field = new xmldb_field('model_id', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'context_type');

        // Launch rename field system_instruction_id.
        $dbman->rename_field($table, $field, 'system_instruction_id');

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2025120300, 'local', 'coursegen');
    }

    if ($oldversion < 2025120302) {
        // Define key model_id (foreign) to be dropped form local_coursegen_course_context.
        $table = new xmldb_table('local_coursegen_course_context');
        $key = new xmldb_key('model_id', XMLDB_KEY_FOREIGN, ['model_id'], 'local_coursegen_system_instruction', ['id']);

        // Launch drop key model_id.
        $dbman->drop_key($table, $key);

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2025120302, 'local', 'coursegen');
    }

    if ($oldversion < 2025120303) {
        // Define key system_instruction_id (foreign) to be added to local_coursegen_course_context.
        $table = new xmldb_table('local_coursegen_course_context');
        $key = new xmldb_key(
            'system_instruction_id',
            XMLDB_KEY_FOREIGN,
            ['system_instruction_id'],
            'local_coursegen_system_instruction',
            ['id']
        );

        // Launch add key system_instruction_id.
        $dbman->add_key($table, $key);

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2025120303, 'local', 'coursegen');
    }

    if ($oldversion < 2025121601) {
        // Define field lang to be added to local_coursegen_course_context.
        $table = new xmldb_table('local_coursegen_course_context');
        $field = new xmldb_field('lang', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'system_instruction_id');

        // Conditionally launch add field lang.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2025121601, 'local', 'coursegen');
    }

    if ($oldversion < 2026021801) {
        // Changing nullability of field courseid on table local_coursegen_course_sessions to null.
        $table = new xmldb_table('local_coursegen_course_sessions');
        $field = new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'id');

        $index = new xmldb_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);

        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Launch change of nullability for field courseid.
        $dbman->change_field_notnull($table, $field);

        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026021801, 'local', 'coursegen');
    }

    if ($oldversion < 2026021803) {
        // Define field coursedata to be added to local_coursegen_course_sessions.
        $table = new xmldb_table('local_coursegen_course_sessions');
        $field = new xmldb_field('coursedata', XMLDB_TYPE_TEXT, null, null, null, null, null, 'courseid');

        // Conditionally launch add field coursedata.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026021803, 'local', 'coursegen');
    }

    if ($oldversion < 2026090900) {
        // Define unique index job_id to be added to local_coursegen_module_jobs:
        // an external job id maps to at most one local job record (replay protection).
        $table = new xmldb_table('local_coursegen_module_jobs');
        $index = new xmldb_index('job_id', XMLDB_INDEX_UNIQUE, ['job_id']);

        // Conditionally launch add index job_id.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026090900, 'local', 'coursegen');
    }

    if ($oldversion < 2026100500) {
        // Define table local_coursegen_tenant_config to be created: per-tenant
        // overrides of the plugin settings (tenant 0 keeps using config_plugins).
        $table = new xmldb_table('local_coursegen_tenant_config');

        // Adding fields to table local_coursegen_tenant_config.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('tenantid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('name', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('value', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);

        // Adding keys to table local_coursegen_tenant_config.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('tenantid_name', XMLDB_KEY_UNIQUE, ['tenantid', 'name']);

        // Conditionally launch create table for local_coursegen_tenant_config.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026100500, 'local', 'coursegen');
    }

    if ($oldversion < 2026100501) {
        // Grant the plugin capabilities to the Workplace "Tenant administrator" role.
        // The new local/coursegen:managetenantsettings capability must exist first.
        // Skipped without tool_tenant (plain Moodle LMS), where the role does not exist.
        update_capabilities('local_coursegen');
        \local_coursegen\local\tenancy::add_plugin_capabilities_to_tenant_admin_role();

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026100501, 'local', 'coursegen');
    }

    if ($oldversion < 2026100502) {
        // Define field tenantid to be added to local_coursegen_system_instruction:
        // existing instructions become site instructions (tenant 0), visible to
        // every tenant; tenants may then add their own private instructions.
        $table = new xmldb_table('local_coursegen_system_instruction');
        $field = new xmldb_field('tenantid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'usermodified');

        // Conditionally launch add field tenantid.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Define index tenantid_deleted (not unique) to be added to local_coursegen_system_instruction.
        $index = new xmldb_index('tenantid_deleted', XMLDB_INDEX_NOTUNIQUE, ['tenantid', 'deleted']);

        // Conditionally launch add index tenantid_deleted.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026100502, 'local', 'coursegen');
    }

    if ($oldversion < 2026100600) {
        // Every tenant is now fully independent: the former site-wide settings
        // (config_plugins) and site system instructions (tenant 0) are handed
        // to the Workplace default tenant.
        \local_coursegen\local\tenant_migration::migrate_site_data_to_default_tenant();

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026100600, 'local', 'coursegen');
    }

    if ($oldversion < 2026110400) {
        // Repair sites where the course sessions table kept courseid as NOT NULL
        // and/or lacks coursedata (steps 2026021801 and 2026021803 did not take effect).
        // It inspects the real schema, so it is safe on sites that were already correct.
        $table = new xmldb_table('local_coursegen_course_sessions');

        if ($dbman->table_exists($table)) {
            // Columns are read uncached so the real state of the table is seen.
            $columns = $DB->get_columns('local_coursegen_course_sessions', false);

            if (isset($columns['courseid']) && !empty($columns['courseid']->not_null)) {
                $field = new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'id');
                $index = new xmldb_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);

                if ($dbman->index_exists($table, $index)) {
                    $dbman->drop_index($table, $index);
                }

                // Launch change of nullability for field courseid.
                $dbman->change_field_notnull($table, $field);

                if (!$dbman->index_exists($table, $index)) {
                    $dbman->add_index($table, $index);
                }
            }

            // Define field coursedata to be added to local_coursegen_course_sessions.
            $field = new xmldb_field('coursedata', XMLDB_TYPE_TEXT, null, null, null, null, null, 'courseid');

            // Conditionally launch add field coursedata.
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026110400, 'local', 'coursegen');
    }

    if ($oldversion < 2026122300) {
        // Changes of the Moodle LMS releases 2.0.7 to 2.0.19. Their own steps carry earlier dates than
        // the Workplace releases already installed, so they run here. All of them can be repeated.

        // The recommended AI course creator role, unless a role with its shortname already exists.
        \local_coursegen\local\role_installer::install_missing_roles();

        // The importer role is not assignable on the whole site (Mindfree, observation 2).
        \local_coursegen\local\role_installer::restrict_importer_context_levels();

        // A module job sends at most one file to the AI service (Mindfree LCG-SEC-012).
        $table = new xmldb_table('local_coursegen_module_jobs');
        $field = new xmldb_field('files_sent', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'beforemod');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026122300, 'local', 'coursegen');
    }

    return true;
}
