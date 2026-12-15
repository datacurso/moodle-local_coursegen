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

use local_coursegen\local\files\activity_file_pass;
use local_coursegen\local\files\file_copy_exception;
use local_coursegen\mod_settings\base_settings;
use local_coursegen\utils\ai_text_sanitiser;
use local_coursegen\utils\generated_files_scope;
use local_coursegen\utils\template_molds;
use local_coursegen\utils\text_editor_parameter_cleaner;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/course/externallib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->libdir . '/filelib.php');

/**
 * Class create_mod_service
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_mod_service {
    /**
     * Create module from response of AI service.
     *
     * @param array $resultinfo Result info from response of AI service
     * @param object $course Course object
     * @param int $sectionnum Section number where the module will be created
     * @param int|null $beforemod Before module id where the module will be created
     * @param int|null $sourcecourseid Course whose files the payload's texts may
     *     reference by pluginfile URL (the template's base course); null lets any
     *     course the current user can access through.
     *
     * @return object New course module.
     */
    public static function create_from_ai_result(
        $resultinfo,
        $course,
        $sectionnum,
        $beforemod = null,
        ?int $sourcecourseid = null
    ) {
        $generatedfiles = $resultinfo['generated_files'] ?? [];
        if (!$generatedfiles) {
            return self::create_module($resultinfo, $course, $sectionnum, $beforemod, $sourcecourseid);
        }
        // The files the AI service made for this activity are in scope while its texts are saved.
        $creation = static function () use ($resultinfo, $course, $sectionnum, $beforemod, $sourcecourseid) {
            return self::create_module($resultinfo, $course, $sectionnum, $beforemod, $sourcecourseid);
        };
        return generated_files_scope::run($generatedfiles, $creation);
    }

    /**
     * Create the module once the files of its result are in scope.
     *
     * @param array $resultinfo Result info from response of AI service
     * @param object $course Course object
     * @param int $sectionnum Section number where the module will be created
     * @param int|null $beforemod Before module id where the module will be created
     * @param int|null $sourcecourseid Course whose files the payload's rich text may reference.
     * @return object New course module.
     */
    private static function create_module($resultinfo, $course, $sectionnum, $beforemod, ?int $sourcecourseid) {

        self::validate_resultinfo($resultinfo);

        // The single point where the text the AI wrote is made safe, before Moodle or any activity
        // settings class stores it (Mindfree, observation 1).
        // A text of a template run that matches one of the template's own texts is rebuilt from it instead.
        template_molds::use_course($sourcecourseid);
        $resultinfo['parameters'] = ai_text_sanitiser::sanitise($resultinfo['parameters']);

        $modname = $resultinfo['resource_type'];

        self::validate_mod_existence($modname);

        [ $module, $context, $cw, $cm, $data ] = prepare_new_moduleinfo_data($course, $modname, $sectionnum);

        $mform = self::create_mod_form_instance($modname, $data, $cw, $cm, $course);

        $parameters = self::prepare_parameters(
            $modname,
            $resultinfo['parameters'],
            $sectionnum,
            $beforemod,
            $module->id
        );

        $parameters = self::with_defaults_of_the_form($parameters, $mform);

        $newcm = add_moduleinfo($parameters, $course, $mform);

        $modsettings = $parameters->mod_settings ?? null;

        self::apply_mod_settings($modname, $newcm, $modsettings);

        self::give_files($modname, $newcm, (string) ($parameters->name ?? ''), $sourcecourseid);

        return $newcm;
    }

    /**
     * Give the new activity every file its texts reference.
     *
     * Runs once the activity and everything its settings create exist, so the
     * rows of every text are real whatever the module is. When a file cannot be
     * given, the activity is removed again and the error is raised.
     *
     * @param string $modname Module plugin name.
     * @param object $newcm Newly created course module.
     * @param string $name The activity's name, for the error.
     * @param int|null $sourcecourseid Course whose files the texts may reference.
     * @return void
     */
    private static function give_files(string $modname, $newcm, string $name, ?int $sourcecourseid): void {
        $activity = (object) [
            'id' => (int) $newcm->coursemodule,
            'instance' => (int) $newcm->instance,
            'modname' => $modname,
            'course' => (int) $newcm->course,
        ];
        $pass = activity_file_pass::for_new_activity($sourcecourseid);
        try {
            $pass->run($activity, $name);
        } catch (file_copy_exception $exception) {
            // An activity whose files are missing would stay in the course half made.
            course_delete_module($activity->id);
            throw $exception;
        }
    }

    /**
     * Validate AI result structure.
     *
     * @param array $resultinfo Response payload from the AI service.
     * @return void
     * @throws \moodle_exception If resource_type or parameters are missing.
     */
    private static function validate_resultinfo($resultinfo) {
        if (!isset($resultinfo['resource_type'])) {
            throw new \moodle_exception('error_missing_resource_type', 'local_coursegen');
        }

        if (!isset($resultinfo['parameters'])) {
            throw new \moodle_exception('error_missing_parameters', 'local_coursegen');
        }
    }

    /**
     * Build the module add/edit form instance for a given plugin.
     *
     * @param string $modname Module plugin name (e.g., 'page').
     * @param object $data Default form data object.
     * @param object $cw Course section record.
     * @param object $cm Course module record.
     * @param object $course Course record.
     * @return \moodleform_mod Module form instance.
     */
    private static function create_mod_form_instance($modname, $data, $cw, $cm, $course) {
        // This is necessary to void error when load the mod_form.php file.
        global $CFG, $COURSE, $DB, $PAGE;
        $modmoodleform = self::get_mod_form_file_path($modname);
        require_once($modmoodleform);

        $mformclassname = 'mod_' . $modname . '_mod_form';
        // The form reads the section it is for from the global course, which is the course of the page that is
        // being served; here it is the course the module is created in. The page sets its theme up the first time
        // output is used, and when it has no course that setup replaces the global course with the site, so the
        // form would look for its section in the site course. The setup is done first, the global course is then
        // given the course of the module, and a fresh record and a cleared modinfo keep any stale copy out.
        $PAGE->initialise_theme_and_output();
        $previouscourse = $COURSE;
        $COURSE = clone $DB->get_record('course', ['id' => $course->id], '*', MUST_EXIST);
        \course_modinfo::clear_instance_cache($course->id);
        try {
            $mform = new $mformclassname($data, (int) $cw->sectionnum, $cm, $COURSE);
        } finally {
            $COURSE = $previouscourse;
        }

        return $mform;
    }

    /**
     * Ensure the module is installed, enabled and its mod_form exists.
     *
     * @param string $modname Module plugin name.
     * @return void
     * @throws \moodle_exception If the mod_form file is not found or the module is not installed.
     * @throws \moodle_exception If the module is disabled by the administrator.
     */
    private static function validate_mod_existence($modname) {
        global $DB;

        $modmoodleform = self::get_mod_form_file_path($modname);
        if (!file_exists($modmoodleform)) {
            throw new \moodle_exception('error_invalid_resource_type', 'local_coursegen', '', $modname);
        }

        // Existing on disk is not enough: the module must be installed on the
        // site and enabled by the administrator, otherwise the creation would
        // fail halfway (or succeed into an unusable, hidden activity type).
        $module = $DB->get_record('modules', ['name' => $modname]);
        if (!$module) {
            throw new \moodle_exception('error_invalid_resource_type', 'local_coursegen', '', $modname);
        }
        if ((int) $module->visible !== 1) {
            throw new \moodle_exception('error_module_disabled', 'local_coursegen', '', $modname);
        }
    }

    /**
     * Get absolute path to a module's mod_form.php.
     *
     * @param string $modname Module plugin name.
     * @return string Absolute file path.
     */
    public static function get_mod_form_file_path($modname) {
        global $CFG;
        return "$CFG->dirroot/mod/$modname/mod_form.php";
    }

    /**
     * Build and normalize parameters before creating the module.
     *
     * Cleans editor fields and sets section, ordering and module id.
     *
     * @param string $modname Module plugin name.
     * @param array|object $rawparameters Raw parameters from AI.
     * @param int $sectionnum Target section number.
     * @param int|null $beforemod Optional cm id to insert before.
     * @param int $moduleid Module id from 'modules' table.
     * @return object Parameters ready for add_moduleinfo().
     */
    private static function prepare_parameters(
        $modname,
        $rawparameters,
        $sectionnum,
        $beforemod,
        $moduleid
    ) {
        $cleanedparameters = text_editor_parameter_cleaner::clean_text_editor_objects($rawparameters);
        $parameters = (object)$cleanedparameters;
        $parameters->section = $sectionnum;
        $parameters->beforemod = $beforemod;
        $parameters->module = $moduleid;
        if (empty($parameters->modulename)) {
            // Moodle creates the module its parameters name; an older result names it only by its resource type.
            $parameters->modulename = $modname;
        }

        $parameters = self::process_mod_parameters($modname, $parameters);

        return self::with_form_defaults($modname, $parameters);
    }

    /**
     * Give the properties a module form always posts, and Moodle reads without checking, a neutral value.
     *
     * The AI payload does not repeat every field of the module form, and add_moduleinfo() and the module's own
     * add function read some of them unguarded, so the creation would stop on an undefined property for a
     * result that is otherwise complete. A value the payload carries is never replaced.
     *
     * @param string $modname Module plugin name.
     * @param object $parameters Parameters object, after the module's own parameters class ran.
     * @return object The same object with the missing properties defaulted.
     */
    private static function with_form_defaults(string $modname, object $parameters): object {
        if (!property_exists($parameters, 'cmidnumber')) {
            $parameters->cmidnumber = '';
        }
        if ($modname === 'lesson' && !property_exists($parameters, 'mediafile')) {
            // The lesson saves the draft area of its media file; an empty one stands for no file.
            $parameters->mediafile = file_get_unused_draft_itemid();
        }
        return $parameters;
    }

    /**
     * Give every field the payload leaves out the value the module form itself starts with.
     *
     * The form of each module declares a default for the fields it posts (the grade of a forum, the
     * availability of a lesson, the opening time of a quiz, and so on), and Moodle's add functions read
     * those fields unguarded. Seeding the missing ones from the form is what saving it untouched would
     * send. A value the payload carries is never replaced.
     *
     * @param object $parameters Parameters object, after the module's own parameters class ran.
     * @param \moodleform_mod $mform The form of the module, built for a new activity.
     * @return object The same object with the missing properties defaulted.
     */
    private static function with_defaults_of_the_form(object $parameters, \moodleform_mod $mform): object {
        $quickform = (new \ReflectionProperty(\moodleform::class, '_form'))->getValue($mform);
        try {
            // The visibility of a new activity starts as the one of its section, as the form shows it. The form
            // was never submitted, so its select has no value to export until it is given this default.
            $current = $mform->get_current();
            if (isset($current->visible)) {
                $quickform->setDefaults(['visible' => $current->visible]);
            }
            $defaults = $quickform->exportValues();
        } catch (\Throwable $exception) {
            // Defence in depth: the values that were declared are still better than none.
            debugging('The module form could not export its defaults: ' . $exception->getMessage(), DEBUG_DEVELOPER);
            $defaults = (new \ReflectionProperty(\HTML_QuickForm::class, '_defaultValues'))->getValue($quickform);
        }
        unset($defaults['sesskey']);
        $defaults = self::complete_editor_values($defaults);
        $defaults += self::first_options_of_unset_group_selects($quickform, $defaults);
        foreach ($defaults as $name => $value) {
            if (!property_exists($parameters, $name)) {
                $parameters->$name = $value;
            }
        }
        return $parameters;
    }

    /**
     * The first option of every select inside a group of the form that exported no value.
     *
     * A browser always posts the selected option of a select, which is the first one when none was chosen. The
     * form exports nothing for such a select inside a group (the grade category of a workshop), and Moodle reads
     * the field unguarded, so it is given the value the browser would have posted.
     *
     * @param \MoodleQuickForm $quickform The form of the module.
     * @param array $exported What the form exported, by element name.
     * @return array Value by name for the selects that had none.
     */
    private static function first_options_of_unset_group_selects(\MoodleQuickForm $quickform, array $exported): array {
        $values = [];
        foreach ($quickform->_elements as $element) {
            if (!($element instanceof \HTML_QuickForm_group)) {
                continue;
            }
            foreach ($element->getElements() as $member) {
                $name = $member->getName();
                if (!($member instanceof \HTML_QuickForm_select) || array_key_exists($name, $exported) || $name === '') {
                    continue;
                }
                $first = reset($member->_options);
                if ($first !== false && isset($first['attr']['value'])) {
                    $values[$name] = $first['attr']['value'];
                }
            }
        }
        return $values;
    }

    /**
     * Give every editor-shaped value an exported form left incomplete the parts Moodle reads unguarded.
     *
     * A form that was never submitted exports its editors without a text, a format or a draft area, and the
     * modules read those parts straight away (the feedback of a quiz, the intro of an assignment). The text
     * becomes empty, the format HTML, and the draft area a new empty one.
     *
     * @param array $values Exported values, which may hold editor arrays at any depth.
     * @return array The same values with each editor array complete.
     */
    private static function complete_editor_values(array $values): array {
        foreach ($values as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            if (array_key_exists('text', $value)) {
                $value['text'] = (string) ($value['text'] ?? '');
                $value['format'] = (int) ($value['format'] ?? FORMAT_HTML);
                if (empty($value['itemid'])) {
                    $value['itemid'] = file_get_unused_draft_itemid();
                }
                $values[$key] = $value;
            } else {
                $values[$key] = self::complete_editor_values($value);
            }
        }
        return $values;
    }

    /**
     * Normalize module-specific parameters using the plugin parameters class, if available.
     *
     * Resolves the handler for the given module and lets it adjust or enrich the
     * parameter object before creation.
     *
     * @param string $modname Module plugin name.
     * @param object $parameters Parameters object to process.
     * @return object Processed parameters object.
     */
    private static function process_mod_parameters($modname, $parameters) {
        $paramclass = self::get_parameter_class($modname);

        if (!self::is_valid_parameter_class($paramclass)) {
            // A package-type contract (mod_settings carrying file_path/file_name)
            // requires a parameters handler to download and attach the package.
            // Falling through silently would create a contentless activity, so
            // fail with an internal diagnostic instead (typical cause: stale
            // class map after deployment; purge the site caches).
            if (self::has_package_contract($parameters)) {
                throw new \coding_exception(
                    'Parameters handler ' . $paramclass . ' does not resolve for a package-type '
                    . 'result (mod_settings contains file_path/file_name). Refusing to create a '
                    . 'contentless activity; purge the site caches after deployment.'
                );
            }
            return $parameters;
        }

        /** @var \local_coursegen\mod_parameters\base_parameters $paraminstance */
        $paraminstance = new $paramclass($parameters);
        $parameters = $paraminstance->get_parameters();

        return $parameters;
    }

    /**
     * Check whether the parameters carry a package-type contract.
     *
     * A package-type result includes mod_settings with the remote file_path
     * or file_name of the generated package; those fields can only be
     * consumed by a module parameters handler.
     *
     * @param object $parameters Parameters object from the AI result.
     * @return bool True when mod_settings carries package file fields.
     */
    private static function has_package_contract($parameters): bool {
        $modsettings = $parameters->mod_settings ?? null;
        if (is_object($modsettings)) {
            $modsettings = (array) $modsettings;
        }

        if (!is_array($modsettings)) {
            return false;
        }

        return isset($modsettings['file_path']) || isset($modsettings['file_name']);
    }

    /**
     * Get the fully qualified class name of the module-specific parameters class.
     *
     * @param string $modname Module plugin name.
     * @return string Fully-qualified class name.
     */
    private static function get_parameter_class($modname) {
        $paramclass = '\\local_coursegen\\mod_parameters\\' . $modname . '_parameters';
        return $paramclass;
    }

    /**
     * Check that a parameters class exists and extends base_parameters.
     *
     * @param string $class Class name to validate.
     * @return bool True if usable.
     */
    private static function is_valid_parameter_class($class) {
        $classexists = class_exists($class);
        $issubclass = is_subclass_of($class, \local_coursegen\mod_parameters\base_parameters::class);
        return $classexists && $issubclass;
    }

    /**
     * Apply post-creation settings via the module settings class, if any.
     *
     * @param string $modname Module plugin name.
     * @param object $newcm Newly created course module.
     * @param array|null $modsettings Settings to apply.
     * @return void
     */
    private static function apply_mod_settings(
        string $modname,
        $newcm,
        ?array $modsettings
    ): void {
        if (empty($modsettings)) {
            return;
        }

        $classpath = self::get_settings_class($modname);
        if (!self::is_valid_settings_class($classpath)) {
            debugging(
                "local_coursegen: mod_settings received for '{$modname}' but no {$classpath} handler exists; settings discarded.",
                DEBUG_DEVELOPER
            );
            return;
        }

        /** @var base_settings $modsettingsinstance */
        $modsettingsinstance = new $classpath($newcm, $modsettings);
        $modsettingsinstance->add_settings();
    }

    /**
     * Get the fully qualified class name of the module settings class.
     *
     * @param string $modname Module plugin name.
     * @return string Fully-qualified class name.
     */
    private static function get_settings_class($modname) {
        $paramclass = '\\local_coursegen\\mod_settings\\' . $modname . '_settings';
        return $paramclass;
    }

    /**
     * Check that a settings class exists and extends base_settings.
     *
     * @param string $class Class name to validate.
     * @return bool True if usable.
     */
    private static function is_valid_settings_class($class) {
        $classexists = class_exists($class);
        $issubclass = is_subclass_of($class, base_settings::class);
        return $classexists && $issubclass;
    }
}
