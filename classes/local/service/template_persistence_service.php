<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_coursegen\local\service;

use local_coursegen\local\models\template;
use local_coursegen\local\models\template_activity;
use local_coursegen\local\models\template_instance;
use local_coursegen\local\models\template_section;
use local_coursegen\local\models\template_space;
use local_coursegen\local\space\space_rules;
use local_coursegen\local\text\plain_name;

/**
 * Replaces a template's saved section/activity/instance configuration.
 *
 * Split out of classes/external/save_template.php so that class stays a
 * thin external-API adapter (parameter validation, capability check) and
 * this one owns the actual persistence: every save fully deletes and
 * recreates a template's child records rather than diffing them in place.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template_persistence_service {
    /**
     * Replace every section/activity/instance record for a template.
     *
     * @param int $templateid
     * @param array $sections Each with sectionid, sectionnum, behavior,
     *     activities array, and optional instances and spaces arrays — the
     *     exact shape save_template::execute_parameters() validates.
     */
    public static function save_sections(int $templateid, array $sections): void {
        self::delete_children($templateid);

        foreach ($sections as $sectiondata) {
            self::save_section($templateid, $sectiondata);
        }
    }

    /**
     * Set how the template brings an instruction, without saving it: the caller creates or updates the template.
     *
     * The system instruction is kept only in the system mode and the general instruction only in the general
     * mode, so a template never keeps a value its mode does not use.
     *
     * @param template $template
     * @param string $mode One of the template::INSTRUCTION_MODE_* values.
     * @param int $systeminstructionid The system instruction tied in the system mode.
     * @param string $instruction The general instruction of the general mode.
     * @param int $format The format of the general instruction.
     * @param bool $allowchange Whether the course creator may change the guideline of a run.
     * @throws \moodle_exception When the mode is unknown, or the system mode has no existing instruction.
     */
    public static function apply_instruction_settings(
        template $template,
        string $mode,
        int $systeminstructionid,
        string $instruction,
        int $format,
        bool $allowchange
    ): void {
        $modes = [template::INSTRUCTION_MODE_NONE, template::INSTRUCTION_MODE_SYSTEM, template::INSTRUCTION_MODE_GENERAL];
        if (!in_array($mode, $modes, true)) {
            throw new \moodle_exception('template_instruction_mode_invalid', 'local_coursegen');
        }
        $issystem = $mode === template::INSTRUCTION_MODE_SYSTEM;
        if ($issystem && !system_instruction_service::get_by_id($systeminstructionid)) {
            throw new \moodle_exception('template_instruction_system_required', 'local_coursegen');
        }
        if (!$issystem) {
            $systeminstructionid = 0;
        }
        $storedtext = null;
        if ($mode === template::INSTRUCTION_MODE_GENERAL) {
            $storedtext = $instruction;
        }
        $template->set('instructionmode', $mode);
        $template->set('systeminstructionid', $systeminstructionid);
        $template->set('instruction', $storedtext);
        $template->set('instructionformat', $format);
        $template->set('allowguidelinechange', (int) $allowchange);
    }

    /**
     * Persist one section and every activity/instance it carries.
     *
     * @param int $templateid
     * @param array $sectiondata
     */
    private static function save_section(int $templateid, array $sectiondata): void {
        $sec = new template_section(0);
        $sec->set('templateid', $templateid);
        $sec->set('sectionid', $sectiondata['sectionid']);
        $sec->set('sectionnum', $sectiondata['sectionnum']);
        $sec->set('behavior', $sectiondata['behavior']);
        if ($sectiondata['behavior'] === template_section::BEHAVIOR_TEMPLATE) {
            $sec->set('namingpattern', (string) ($sectiondata['namingpattern'] ?? ''));
            $sec->set('namingstart', (int) ($sectiondata['namingstart'] ?? 1));
        }
        $sec->create();

        self::save_activities($templateid, $sectiondata['sectionid'], $sectiondata['activities']);
        self::save_instances($templateid, $sectiondata['sectionid'], $sectiondata['instances']);
        self::save_spaces($templateid, $sectiondata['sectionid'], $sectiondata['spaces']);
    }

    /**
     * Persist one section's activities.
     *
     * @param int $templateid
     * @param int $sectionid
     * @param array $activities
     */
    private static function save_activities(int $templateid, int $sectionid, array $activities): void {
        foreach ($activities as $actdata) {
            self::create_activity($templateid, $sectionid, $actdata);
        }
    }

    /**
     * Persist one section's virtual instances.
     *
     * @param int $templateid
     * @param int $sectionid
     * @param array $instances
     */
    private static function save_instances(int $templateid, int $sectionid, array $instances): void {
        foreach ($instances as $instdata) {
            self::create_instance($templateid, $sectionid, $instdata);
        }
    }

    /**
     * Persist one section's virtual spaces.
     *
     * @param int $templateid
     * @param int $sectionid
     * @param array $spaces
     */
    private static function save_spaces(int $templateid, int $sectionid, array $spaces): void {
        foreach ($spaces as $spacedata) {
            self::create_space($templateid, $sectionid, $spacedata);
        }
    }

    /**
     * Delete every existing activity, section, instance and space record for a template.
     *
     * @param int $templateid
     */
    private static function delete_children(int $templateid): void {
        self::delete_records(template_activity::class, $templateid);
        self::delete_records(template_section::class, $templateid);
        self::delete_records(template_instance::class, $templateid);
        self::delete_records(template_space::class, $templateid);
    }

    /**
     * Delete every record of one model class for a template.
     *
     * @param string $modelclass
     * @param int $templateid
     */
    private static function delete_records(string $modelclass, int $templateid): void {
        $records = $modelclass::get_records(['templateid' => $templateid]);
        foreach ($records as $record) {
            $record->delete();
        }
    }

    /**
     * Persist one real activity's saved configuration.
     *
     * @param int $templateid
     * @param int $sectionid
     * @param array $actdata
     */
    private static function create_activity(int $templateid, int $sectionid, array $actdata): void {
        self::require_space_allowed($actdata['action'], (int) $actdata['cmid']);
        $act = new template_activity(0);
        $act->set('templateid', $templateid);
        $act->set('sectionid', $sectionid);
        $act->set('cmid', $actdata['cmid']);
        $act->set('action', $actdata['action']);
        $act->set('useasreference', (int) $actdata['useasreference']);
        $syllabusfile = !empty($actdata['syllabusfile'])
            && template_syllabus_file::allowed((string) $actdata['action'], (int) $actdata['cmid']);
        $act->set('syllabusfile', (int) $syllabusfile);
        $templatescope = self::normalise_scope((string) ($actdata['templatescope'] ?? ''));
        $act->set('templatescope', $templatescope);
        $act->set('prompt', $actdata['prompt'] ?? '');
        $act->set('spacerequired', (int) ($actdata['spacerequired'] ?? 0));
        $instruction = self::space_instruction((string) ($actdata['spaceinstruction'] ?? ''));
        $act->set('spaceinstruction', $instruction);
        $act->create();
        if ($actdata['action'] === template_activity::ACTION_AIMODIFY) {
            ai_modified_activity::save($templateid, $sectionid, (int) $actdata['cmid'], (string) ($actdata['prompt'] ?? ''));
        }
    }

    /**
     * Refuse a space on an activity whose type cannot be one.
     *
     * @param string $action The action being saved.
     * @param int $cmid The activity's course module id.
     * @throws \invalid_parameter_exception When the action is space and the activity is not a file resource.
     */
    private static function require_space_allowed(string $action, int $cmid): void {
        global $DB;

        if ($action !== template_activity::ACTION_SPACE) {
            return;
        }
        $sql = "SELECT m.name
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module
                 WHERE cm.id = :cmid";
        $modname = $DB->get_field_sql($sql, ['cmid' => $cmid]);
        if ($modname === false || !space_rules::allows((string) $modname)) {
            throw new \invalid_parameter_exception('A space can only be a file resource: cmid ' . $cmid);
        }
    }

    /**
     * Persist one virtual instance's saved configuration.
     *
     * @param int $templateid
     * @param int $sectionid
     * @param array $instdata
     */
    private static function create_instance(int $templateid, int $sectionid, array $instdata): void {
        $uid = \core\uuid::generate();
        $modname = $instdata['modname'];
        if (empty($modname)) {
            $modname = null;
        }
        $instance = new template_instance(0);
        $instance->set('uid', $uid);
        $instance->set('templateid', $templateid);
        $instance->set('sectionid', $sectionid);
        $instance->set('sourcecmid', $instdata['sourcecmid']);
        $typelabel = plain_name::of($instdata['typelabel'], (string) $modname);
        $instance->set('sourcename', plain_name::of($instdata['sourcename']));
        $instance->set('name', plain_name::of($instdata['name'], $typelabel));
        $instance->set('ainame', empty($instdata['ainame']) ? 0 : 1);
        $instance->set('typelabel', $typelabel);
        $instance->set('modname', $modname);
        $instance->set('prompt', $instdata['prompt']);
        $instance->set('aftercmid', $instdata['aftercmid']);
        $instance->set('sortorder', $instdata['sortorder']);
        $instance->create();
    }

    /**
     * Persist one virtual space's saved configuration.
     *
     * @param int $templateid
     * @param int $sectionid
     * @param array $spacedata
     */
    private static function create_space(int $templateid, int $sectionid, array $spacedata): void {
        // A valid name is not enough: the type has to be an activity the site has installed.
        $installed = \core_component::get_plugin_directory('mod', $spacedata['modname']);
        if (
            !\core_component::is_valid_plugin_name('mod', $spacedata['modname'])
            || $installed === null
        ) {
            throw new \invalid_parameter_exception('Not an activity type: ' . $spacedata['modname']);
        }
        $uid = \core\uuid::generate();
        $instruction = self::space_instruction($spacedata['instruction']);
        $space = new template_space(0);
        $space->set('uid', $uid);
        $space->set('templateid', $templateid);
        $space->set('sectionid', $sectionid);
        $space->set('modname', $spacedata['modname']);
        $space->set('required', (int) $spacedata['required']);
        $space->set('instruction', $instruction);
        $space->set('options', teacher_space_options::clean((string) ($spacedata['options'] ?? '')));
        $space->set('aftercmid', $spacedata['aftercmid']);
        $space->set('sortorder', $spacedata['sortorder']);
        $space->create();
    }

    /**
     * A space's instruction as stored: trimmed, and null when there is none.
     *
     * @param string $instruction
     * @return string|null
     */
    private static function space_instruction(string $instruction): ?string {
        $instruction = trim($instruction);
        if ($instruction === '') {
            return null;
        }
        return $instruction;
    }

    /**
     * Fall back an unrecognised template scope to "course" instead of
     * persisting whatever a client sent — mirrors
     * template_row_options::template_scope_options()'s own fallback so a row
     * can never be saved with a scope value it would not even render.
     *
     * @param string $scope
     * @return string
     */
    private static function normalise_scope(string $scope): string {
        if (in_array($scope, template_activity::SCOPES, true)) {
            return $scope;
        }
        return template_activity::SCOPE_COURSE;
    }
}
