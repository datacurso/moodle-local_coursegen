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
        local_coursegen_upgrade_add_unique_job_index($dbman);

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026090900, 'local', 'coursegen');
    }

    if ($oldversion < 2026091504) {
        // The template tables were created by the step 2026072002, which a site already past that version never
        // ran, so the steps below failed on tables that did not exist. Create the missing ones first; the ones
        // that exist are left as they are.
        // Define table local_coursegen_template.
        $table = new xmldb_table('local_coursegen_template');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('description', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('maxsections', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('nolimit', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('allowedtypes', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('namingpattern', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('namingstart', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Define table local_coursegen_tpl_section.
        $table = new xmldb_table('local_coursegen_tpl_section');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('templateid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sectionnum', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('behavior', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'aimodify');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('templateid', XMLDB_KEY_FOREIGN, ['templateid'], 'local_coursegen_template', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Define table local_coursegen_tpl_activity.
        $table = new xmldb_table('local_coursegen_tpl_activity');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('templateid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('action', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'modify');
        $table->add_field('useasreference', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('templatescope', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'course');
        $table->add_field('prompt', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('templateid', XMLDB_KEY_FOREIGN, ['templateid'], 'local_coursegen_template', ['id']);
        $table->add_key('cmid', XMLDB_KEY_FOREIGN, ['cmid'], 'course_modules', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Define table local_coursegen_tpl_instance.
        $table = new xmldb_table('local_coursegen_tpl_instance');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('templateid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sourcecmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sourcename', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('typelabel', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('modname', XMLDB_TYPE_CHAR, '100', null, null, null, null);
        $table->add_field('prompt', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('aftercmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('templateid', XMLDB_KEY_FOREIGN, ['templateid'], 'local_coursegen_template', ['id']);
        $table->add_key('sourcecmid', XMLDB_KEY_FOREIGN, ['sourcecmid'], 'course_modules', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // The template fields were renamed to say what they do (anchorcmid ->
        // aftercmid, behavior 'custom' -> 'aimodify'), but the rename was made
        // inside the 2026072002 block above: any site already past that
        // savepoint skipped it entirely and kept the old schema. Moodle's
        // update_record() drops columns a table does not have WITHOUT error,
        // so such a site silently discarded every instance position on save
        // instead of failing loudly. Migrate both here, guarded so the step is
        // a no-op on installs that already carry the final shape.
        $table = new xmldb_table('local_coursegen_tpl_instance');
        $oldfield = new xmldb_field('anchorcmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'prompt');
        $newfield = new xmldb_field('aftercmid');
        $needsrename = $dbman->table_exists($table)
            && $dbman->field_exists($table, $oldfield)
            && !$dbman->field_exists($table, $newfield);
        if ($needsrename) {
            $dbman->rename_field($table, $oldfield, 'aftercmid');
        }

        // Section behaviour 'custom' is the former name of 'aimodify'. Stored
        // rows still carrying it reach the AI service verbatim, where that
        // value means nothing.
        $DB->set_field('local_coursegen_tpl_section', 'behavior', 'aimodify', ['behavior' => 'custom']);

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026091504, 'local', 'coursegen');
    }

    if ($oldversion < 2026091613) {
        // uid names this virtual instance in the generation payload; an
        // instance has no course module, so this is its only identifier.
        // A row with no uid is named lazily by template_export_uids::instance_uid().
        $table = new xmldb_table('local_coursegen_tpl_instance');
        $field = new xmldb_field('uid', XMLDB_TYPE_CHAR, '36', null, XMLDB_NOTNULL, null, '', 'id');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026091613, 'local', 'coursegen');
    }

    if ($oldversion < 2026093003) {
        // A template can now hold spaces the professor fills with an activity
        // of their own: virtual ones (their own table) and existing
        // activities marked to be replaced (two fields on the activity row).
        $table = new xmldb_table('local_coursegen_tpl_space');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('uid', XMLDB_TYPE_CHAR, '36', null, XMLDB_NOTNULL, null, '');
        $table->add_field('templateid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('sectionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('modname', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('required', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
        $table->add_field('instruction', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('aftercmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('templateid', XMLDB_KEY_FOREIGN, ['templateid'], 'local_coursegen_template', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('local_coursegen_tpl_activity');
        $field = new xmldb_field('spacerequired', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'prompt');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('spaceinstruction', XMLDB_TYPE_TEXT, null, null, null, null, null, 'spacerequired');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2026093003, 'local', 'coursegen');
    }

    if ($oldversion < 2026100221) {
        // The files a teacher brought for the places of a template are no longer kept: a space takes one file
        // and keeps it under its own area.
        $fs = get_file_storage();
        $files = $DB->get_records_select(
            'files',
            "component = 'local_coursegen' AND filearea IN ('referencestaged', 'referencefile') AND filename <> '.'"
        );
        foreach ($files as $record) {
            $fs->get_file_instance($record)->delete();
        }
        upgrade_plugin_savepoint(true, 2026100221, 'local', 'coursegen');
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

    if ($oldversion < 2026101222) {
        // The list of sessions must not read the whole payload of every session (megabytes each): what it shows
        // is kept in small columns of its own.
        local_coursegen_upgrade_add_session_summary_columns($dbman);
        upgrade_plugin_savepoint(true, 2026101222, 'local', 'coursegen');
    }

    if ($oldversion < 2026102000) {
        // Create the two recommended roles (AI course creator, AI course creator and importer)
        // unless roles with their shortnames already exist; existing roles are never modified.
        \local_coursegen\local\role_installer::install_missing_roles();

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026102000, 'local', 'coursegen');
    }

    // Not a version step, so it is not written as one: it has no savepoint and runs before the steps it guards.
    $missingtemplatetables = $oldversion < 2026111713;
    if ($missingtemplatetables) {
        // A site that came from the MOODLE_405_STABLE line never had the template tables, and the steps that create
        // them are numbered below the versions that line installed, so it skipped them. Every step from here on that
        // alters those tables would fail with a missing table, so the missing ones are created first, as install.xml
        // defines them; the ones that exist are left as they are. This is a precondition, not a step: it has no
        // savepoint of its own, because the versions the following steps record are lower than any number chosen here.
        local_coursegen_upgrade_install_missing_template_tables($dbman);
    }

    if ($oldversion < 2026102637) {
        // A template can be hidden from the creation of a course without being deleted.
        $table = new xmldb_table('local_coursegen_template');
        $field = new xmldb_field('visible', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'namingstart');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026102637, 'local', 'coursegen');
    }

    if ($oldversion < 2026110400) {
        // Repair sites where the course sessions table kept courseid as NOT NULL
        // and/or lacks coursedata (steps 2026021801 and 2026021803 did not take effect).
        // It inspects the real schema, so it is safe on sites that were already correct.
        local_coursegen_upgrade_repair_course_sessions($dbman);

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026110400, 'local', 'coursegen');
    }

    if ($oldversion < 2026110935) {
        // A file resource of a template can again be a space the teacher fills with a file.
        $table = new xmldb_table('local_coursegen_tpl_activity');
        $field = new xmldb_field('spacerequired', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'prompt');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('spaceinstruction', XMLDB_TYPE_TEXT, null, null, null, null, null, 'spacerequired');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110935, 'local', 'coursegen');
    }

    if ($oldversion < 2026110947) {
        // An activity the AI creates can leave its name to the AI: the template keeps a generic one meanwhile.
        $table = new xmldb_table('local_coursegen_tpl_instance');
        $field = new xmldb_field('ainame', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'name');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110947, 'local', 'coursegen');
    }

    if ($oldversion < 2026110948) {
        // An activity modified with AI makes an instance of its own, and a space lists the activities the teacher can add.
        $table = new xmldb_table('local_coursegen_tpl_instance');
        $field = new xmldb_field('ownercmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'ainame');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('local_coursegen_tpl_space');
        $field = new xmldb_field('options', XMLDB_TYPE_TEXT, null, null, null, null, null, 'instruction');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026110948, 'local', 'coursegen');
    }

    if ($oldversion < 2026111001) {
        // The importer role is no longer assignable on the whole site (observation 2).
        // Assignments already made stay as they are.
        \local_coursegen\local\role_installer::restrict_importer_context_levels();

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026111001, 'local', 'coursegen');
    }

    if ($oldversion < 2026111101) {
        // A Workplace site that had the plugin before this branch has none of what came with it: the tables and
        // columns of the course templates, and the tenant tables and columns. Everything the install file defines
        // and the site lacks is created here, so no step above has to be repeated; what the site has is left alone.
        local_coursegen_upgrade_sync_schema_with_install_file($dbman);

        // The capabilities that came with the templates exist and the tenant administrator holds them; the data
        // that belonged to the site goes to the default tenant (safe to run again).
        update_capabilities('local_coursegen');
        \local_coursegen\local\tenancy::add_plugin_capabilities_to_tenant_admin_role();
        \local_coursegen\local\tenant_migration::migrate_site_data_to_default_tenant();

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026111101, 'local', 'coursegen');
    }

    if ($oldversion < 2026111119) {
        // A file resource of a template can again be a space the teacher fills with a file.
        $table = new xmldb_table('local_coursegen_tpl_activity');
        $field = new xmldb_field('spacerequired', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'prompt');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('spaceinstruction', XMLDB_TYPE_TEXT, null, null, null, null, null, 'spacerequired');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026111119, 'local', 'coursegen');
    }

    if ($oldversion < 2026111131) {
        // An activity the AI creates can leave its name to the AI: the template keeps a generic one meanwhile.
        $table = new xmldb_table('local_coursegen_tpl_instance');
        $field = new xmldb_field('ainame', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'name');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026111131, 'local', 'coursegen');
    }

    if ($oldversion < 2026111132) {
        // An activity modified with AI makes an instance of its own, and a space lists the activities the teacher can add.
        $table = new xmldb_table('local_coursegen_tpl_instance');
        $field = new xmldb_field('ownercmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'ainame');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('local_coursegen_tpl_space');
        $field = new xmldb_field('options', XMLDB_TYPE_TEXT, null, null, null, null, null, 'instruction');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026111132, 'local', 'coursegen');
    }

    if ($oldversion < 2026111401) {
        // A guideline can carry the number of units a template run takes; null keeps the template's own.
        $table = new xmldb_table('local_coursegen_system_instruction');
        $field = new xmldb_field('units', XMLDB_TYPE_INTEGER, '3', null, null, null, null, 'deleted');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026111401, 'local', 'coursegen');
    }

    if ($oldversion < 2026111403) {
        // The optional number of units per institutional guideline is gone: templates keep their own count.
        $table = new xmldb_table('local_coursegen_system_instruction');
        $field = new xmldb_field('units');
        if ($dbman->field_exists($table, $field)) {
            $dbman->drop_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026111403, 'local', 'coursegen');
    }

    if ($oldversion < 2026111404) {
        // Merge of the dev and template branches: a site already past the dev builds (2026110935-2026110948) skipped
        // their steps, so the fields they add are checked again. Every check is a no-op when the field exists.
        $table = new xmldb_table('local_coursegen_tpl_activity');
        $field = new xmldb_field('spacerequired', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'prompt');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('spaceinstruction', XMLDB_TYPE_TEXT, null, null, null, null, null, 'spacerequired');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('local_coursegen_tpl_instance');
        $field = new xmldb_field('ainame', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'name');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('ownercmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'ainame');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('local_coursegen_tpl_space');
        $field = new xmldb_field('options', XMLDB_TYPE_TEXT, null, null, null, null, null, 'instruction');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026111404, 'local', 'coursegen');
    }

    if ($oldversion < 2026111712) {
        // A template section names its copies with a pattern of its own.
        $table = new xmldb_table('local_coursegen_tpl_section');
        $field = new xmldb_field('namingpattern', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'behavior');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('namingstart', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '1', 'namingpattern');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026111712, 'local', 'coursegen');
    }

    if ($oldversion < 2026111713) {
        // The plugin branches were merged. A site that came from either of them skipped the steps of the other one
        // whose version is lower than its own, so what those steps do is checked again here. Every check is a no-op
        // when the change is already in place.
        local_coursegen_upgrade_install_missing_template_tables($dbman);
        local_coursegen_upgrade_add_session_summary_columns($dbman);
        local_coursegen_upgrade_add_unique_job_index($dbman);
        local_coursegen_upgrade_repair_course_sessions($dbman);
        \local_coursegen\local\role_installer::install_missing_roles();
        \local_coursegen\local\role_installer::restrict_importer_context_levels();

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026111713, 'local', 'coursegen');
    }

    if ($oldversion < 2026111901) {
        // The Workplace line was synchronised with the dev line. A Workplace site skipped every dev step whose version
        // is lower than the one it had installed, so what the install file defines and the site lacks is created
        // here, the capabilities that came with the dev line exist and the tenant administrator holds them, and the
        // recommended roles are installed. Every call is a no-op when the change is already in place.
        local_coursegen_upgrade_sync_schema_with_install_file($dbman);
        update_capabilities('local_coursegen');
        \local_coursegen\local\tenancy::add_plugin_capabilities_to_tenant_admin_role();
        \local_coursegen\local\role_installer::install_missing_roles();
        \local_coursegen\local\role_installer::restrict_importer_context_levels();

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026111901, 'local', 'coursegen');
    }

    if ($oldversion < 2026112001) {
        // The development addresses of the service belong to the site again: drop what the tenants held.
        \local_coursegen\local\tenant_migration::forget_tenant_service_urls();
        upgrade_plugin_savepoint(true, 2026112001, 'local', 'coursegen');
    }

    if ($oldversion < 2026112018) {
        // The YouTube player of every H5P video is put back in sight with one rule in the H5P custom CSS
        // (H5P.Video before 1.6.79 left it below a black box), so no site needs the CSS pasted by hand.
        \local_coursegen\local\h5p\youtube_player_style::apply();
        upgrade_plugin_savepoint(true, 2026112018, 'local', 'coursegen');
    }

    if ($oldversion < 2026112020) {
        // The YouTube player of every H5P video is put back in sight with one rule in the H5P custom CSS
        // (H5P.Video before 1.6.79 left it below a black box), so no site needs the CSS pasted by hand.
        \local_coursegen\local\h5p\youtube_player_style::apply();
        upgrade_plugin_savepoint(true, 2026112020, 'local', 'coursegen');
    }

    if ($oldversion < 2026113000) {
        // A template can tie a system instruction or hold a general instruction of its own, and says whether
        // the course creator may change the guideline of a run.
        $table = new xmldb_table('local_coursegen_template');
        $fields = [
            new xmldb_field('instructionmode', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, '', 'visible'),
            new xmldb_field('systeminstructionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'instructionmode'),
            new xmldb_field('instruction', XMLDB_TYPE_TEXT, null, null, null, null, null, 'systeminstructionid'),
            new xmldb_field('instructionformat', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '1', 'instruction'),
            new xmldb_field('allowguidelinechange', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'instructionformat'),
        ];
        $added = local_coursegen_upgrade_add_missing_fields($dbman, $table, $fields);
        if (in_array('allowguidelinechange', $added, true)) {
            // Templates made before the setting existed keep letting the course creator pick any guideline.
            $DB->set_field('local_coursegen_template', 'allowguidelinechange', 1);
        }
        upgrade_plugin_savepoint(true, 2026113000, 'local', 'coursegen');
    }

    if ($oldversion < 2026120100) {
        // A kept file resource of a template can be replaced with the syllabus the professor uploads.
        $table = new xmldb_table('local_coursegen_tpl_activity');
        $field = new xmldb_field('syllabusfile', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'useasreference');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026120100, 'local', 'coursegen');
    }

    if ($oldversion < 2026120117) {
        // The two lines of work were merged: a site upgraded on one of them skipped the other's step, so both are
        // made sure here (each add only creates what is missing).
        $table = new xmldb_table('local_coursegen_template');
        $fields = [
            new xmldb_field('instructionmode', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, '', 'visible'),
            new xmldb_field('systeminstructionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'instructionmode'),
            new xmldb_field('instruction', XMLDB_TYPE_TEXT, null, null, null, null, null, 'systeminstructionid'),
            new xmldb_field('instructionformat', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '1', 'instruction'),
            new xmldb_field('allowguidelinechange', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'instructionformat'),
        ];
        $added = local_coursegen_upgrade_add_missing_fields($dbman, $table, $fields);
        if (in_array('allowguidelinechange', $added, true)) {
            $DB->set_field('local_coursegen_template', 'allowguidelinechange', 1);
        }
        $table = new xmldb_table('local_coursegen_tpl_activity');
        $field = new xmldb_field('syllabusfile', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'useasreference');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026120117, 'local', 'coursegen');
    }

    if ($oldversion < 2026120200) {
        // The Moodle line (dev) and the Workplace line were merged. A site that came from either of them skipped
        // the steps of the other one whose version is lower than its own, so what those steps do is made sure here.
        // Every call is a no-op when the change is already in place.
        local_coursegen_upgrade_sync_schema_with_install_file($dbman);
        local_coursegen_upgrade_add_session_summary_columns($dbman);
        local_coursegen_upgrade_add_unique_job_index($dbman);
        local_coursegen_upgrade_repair_course_sessions($dbman);
        update_capabilities('local_coursegen');
        \local_coursegen\local\tenancy::add_plugin_capabilities_to_tenant_admin_role();
        \local_coursegen\local\role_installer::install_missing_roles();
        \local_coursegen\local\role_installer::restrict_importer_context_levels();
        // The image and subsection settings are tenant settings now: a site of the Moodle line hands its own
        // to the tenant they belong to (tenant 0 without Workplace), and its instructions with them.
        \local_coursegen\local\tenant_migration::migrate_site_data_to_default_tenant();
        // The development addresses of the service belong to the site, never to a tenant.
        \local_coursegen\local\tenant_migration::forget_tenant_service_urls();

        // Coursegen savepoint reached.
        upgrade_plugin_savepoint(true, 2026120200, 'local', 'coursegen');
    }

    return true;
}

/**
 * Create the template tables that are missing, as install.xml defines them.
 *
 * @param database_manager $dbman Database manager.
 * @return void
 */
function local_coursegen_upgrade_install_missing_template_tables(database_manager $dbman): void {
    $tables = [
        'local_coursegen_template',
        'local_coursegen_tpl_section',
        'local_coursegen_tpl_activity',
        'local_coursegen_tpl_instance',
        'local_coursegen_tpl_space',
    ];
    foreach ($tables as $name) {
        if (!$dbman->table_exists($name)) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
        }
    }
}

/**
 * Add the unique index of the external job id to the module jobs: a job id maps to at most one local record.
 *
 * @param database_manager $dbman Database manager.
 * @return void
 */
function local_coursegen_upgrade_add_unique_job_index(database_manager $dbman): void {
    $table = new xmldb_table('local_coursegen_module_jobs');
    $index = new xmldb_index('job_id', XMLDB_INDEX_UNIQUE, ['job_id']);
    if (!$dbman->index_exists($table, $index)) {
        $dbman->add_index($table, $index);
    }
}

/**
 * Add the small columns the list of sessions reads, and fill them for the sessions that already exist.
 *
 * The list must not read the whole payload of every session (megabytes each), so what it shows is kept in
 * columns of its own. The sessions that exist are read one at a time.
 *
 * @param database_manager $dbman Database manager.
 * @return void
 */
function local_coursegen_upgrade_add_session_summary_columns(database_manager $dbman): void {
    global $DB;

    $table = new xmldb_table('local_coursegen_course_sessions');
    $fields = [
        new xmldb_field('templateid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'coursedata'),
        new xmldb_field('title', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'templateid'),
        new xmldb_field('shortname', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'title'),
    ];
    foreach ($fields as $field) {
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
    }
    $ids = $DB->get_fieldset_select('local_coursegen_course_sessions', 'id', 'templateid IS NULL AND title IS NULL');
    foreach ($ids as $id) {
        $row = $DB->get_record('local_coursegen_course_sessions', ['id' => $id], 'id, coursedata');
        $data = json_decode((string) $row->coursedata, true);
        if (!is_array($data)) {
            continue;
        }
        $update = ['id' => $id];
        if (isset($data['templateid'])) {
            $update['templateid'] = (int) $data['templateid'];
        }
        if (!empty($data['fullname'])) {
            $update['title'] = \core_text::substr((string) $data['fullname'], 0, 255);
        }
        if (!empty($data['shortname'])) {
            $update['shortname'] = \core_text::substr((string) $data['shortname'], 0, 100);
        }
        if (count($update) > 1) {
            $DB->update_record('local_coursegen_course_sessions', (object) $update);
        }
        unset($row, $data);
    }
}

/**
 * Repair sites where the course sessions table kept courseid as NOT NULL and/or lacks coursedata.
 *
 * Steps 2026021801 and 2026021803 did not take effect on those sites. The real schema is inspected, so it is
 * safe on sites that were already correct.
 *
 * @param database_manager $dbman Database manager.
 * @return void
 */
function local_coursegen_upgrade_repair_course_sessions(database_manager $dbman): void {
    global $DB;

    $table = new xmldb_table('local_coursegen_course_sessions');
    if (!$dbman->table_exists($table)) {
        return;
    }

    // Columns are read uncached so the real state of the table is seen.
    $columns = $DB->get_columns('local_coursegen_course_sessions', false);
    if (isset($columns['courseid']) && !empty($columns['courseid']->not_null)) {
        $field = new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'id');
        $index = new xmldb_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $dbman->change_field_notnull($table, $field);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
    }

    $field = new xmldb_field('coursedata', XMLDB_TYPE_TEXT, null, null, null, null, null, 'courseid');
    if (!$dbman->field_exists($table, $field)) {
        $dbman->add_field($table, $field);
    }
}

/**
 * Create what the install file defines and the site lacks: tables, fields and indexes.
 *
 * What the site already has is left as it is, so it is safe to run on any site.
 *
 * @param database_manager $dbman Database manager.
 * @return void
 */
function local_coursegen_upgrade_sync_schema_with_install_file(database_manager $dbman): void {
    global $CFG;

    $installfile = new xmldb_file($CFG->dirroot . '/local/coursegen/db/install.xml');
    $installfile->loadXMLStructure();
    $schema = $installfile->getStructure();
    foreach ($schema->getTables() as $table) {
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
            continue;
        }
        foreach ($table->getFields() as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        foreach ($table->getIndexes() as $index) {
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }
    }
}

/**
 * Add the fields a table does not have yet.
 *
 * @param database_manager $dbman Database manager.
 * @param xmldb_table $table The table.
 * @param xmldb_field[] $fields The fields, in the order they are added.
 * @return string[] The names of the fields that were added.
 */
function local_coursegen_upgrade_add_missing_fields(database_manager $dbman, xmldb_table $table, array $fields): array {
    $added = [];
    foreach ($fields as $field) {
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            $added[] = $field->getName();
        }
    }
    return $added;
}
