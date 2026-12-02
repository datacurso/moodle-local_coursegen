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

/**
 * External API for the professor-facing template guided form: the template's
 * section/activity structure (with the admin-defined lock state applied), the
 * file resources the professor brings a file for included.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursegen\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use context_system;
use local_coursegen\local\models\template;
use local_coursegen\local\service\system_instruction_service;
use local_coursegen\local\service\template_unit_resizer;
use local_coursegen\local\service\template_units;

defined('MOODLE_INTERNAL') || die();

/**
 * Builds the guided-form structure for a given template.
 */
class get_template_structure extends external_api {
    use get_template_structure_rows;
    use get_template_structure_schema {
        execute_returns as structure_returns;
    }

    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'templateid' => new external_value(PARAM_INT, 'Template ID'),
        ]);
    }

    /**
     * Return the template's structure, locked state and spaces.
     *
     * @param int $templateid Template ID.
     * @return array
     */
    public static function execute($templateid) {
        global $OUTPUT;

        $parameterdescription = self::execute_parameters();
        $params = self::validate_parameters($parameterdescription, ['templateid' => $templateid]);

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('local/coursegen:createtemplatecoursewithai', $context);

        $template = template::get_record(['id' => $params['templateid']]);
        if (!$template) {
            throw new \moodle_exception('invalidtemplate', 'local_coursegen');
        }

        $courseid = $template->get('courseid');
        $course  = get_course($courseid);
        $modinfo = get_fast_modinfo($course);

        $sectionsettings = self::section_settings($template);
        $activitysettings = self::activity_settings($template);
        $instancesbysection = self::instances_by_section($template);
        $sections = self::sections($course, $modinfo, $sectionsettings, $activitysettings, $instancesbysection, $OUTPUT);

        $nolimit = (bool) $template->get('nolimit');
        $maxsections = $template->get('maxsections') ?? 0;
        $maxsections = (int) $maxsections;
        // The stored value already IS the extra allowance - how many sections
        // the professor may add ON TOP of the template's own - so the
        // template's sections never get subtracted from it.
        if ($nolimit) {
            $remaining = 0;
        } else {
            $remaining = max(0, $maxsections);
        }

        $result = [
            'nolimit' => $nolimit,
            'maxsections' => $maxsections,
            'remainingsections' => $remaining,
            'sections' => $sections,
            'guideline' => system_instruction_service::template_guideline_settings($template),
        ];
        // Only a course with units (Flexible sections) lets the professor choose how many to make.
        $units = template_units::count($modinfo);
        if ($units !== null) {
            $result['unitcount'] = $units;
            $result['maxunits'] = template_unit_resizer::MAX_UNITS;
        }
        return $result;
    }

    /**
     * Returns description of method return value: the structure, plus what the template says of the guideline.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        $returns = self::structure_returns();
        $returns->keys['guideline'] = new external_single_structure([
            'allowchange' => new external_value(PARAM_BOOL, 'Whether the course creator may change the guideline'),
            'systeminstructionid' => new external_value(
                PARAM_INT,
                'The system instruction tied to the template, 0 for none'
            ),
        ], 'The guideline settings of the template');
        return $returns;
    }
}
