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
 * External API for saving (creating or updating) a course template.
 *
 * @package    local_coursegen
 * @copyright  2025 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursegen\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursegen\local\models\template;
use local_coursegen\local\service\template_persistence_service;
use local_coursegen\local\text\plain_name;
use context_system;

defined('MOODLE_INTERNAL') || die();

/**
 * External API for creating or updating a course template with its section/activity config.
 */
class save_template extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'id'             => new external_value(PARAM_INT, 'Template ID (0 for new)', VALUE_DEFAULT, 0),
            'name'           => new external_value(PARAM_RAW, 'Template name, cleaned as plain text'),
            'description'    => new external_value(PARAM_RAW, 'Template description', VALUE_DEFAULT, ''),
            'courseid'       => new external_value(PARAM_INT, 'Base course ID'),
            'maxsections'    => new external_value(PARAM_INT, 'Max sections', VALUE_DEFAULT, 0),
            'nolimit'        => new external_value(PARAM_BOOL, 'No section limit', VALUE_DEFAULT, false),
            'namingpattern'  => new external_value(PARAM_RAW, 'Section naming pattern', VALUE_DEFAULT, ''),
            'namingstart'    => new external_value(PARAM_INT, 'Naming start number', VALUE_DEFAULT, 1),
            'sections'       => new external_multiple_structure(
                new external_single_structure([
                    'sectionid'  => new external_value(PARAM_INT, 'Section ID'),
                    'sectionnum' => new external_value(PARAM_INT, 'Section number'),
                    'behavior'   => new external_value(PARAM_ALPHA, 'Section behavior'),
                    'namingpattern' => new external_value(PARAM_TEXT, 'How the copies are named', VALUE_DEFAULT, ''),
                    'namingstart' => new external_value(PARAM_INT, 'Number of the first copy', VALUE_DEFAULT, 1),
                    'activities' => new external_multiple_structure(
                        new external_single_structure([
                            'cmid'           => new external_value(PARAM_INT, 'Course module ID'),
                            'action'         => new external_value(PARAM_ALPHA, 'Activity action'),
                            'useasreference' => new external_value(PARAM_BOOL, 'Use as reference'),
                            'syllabusfile'   => new external_value(
                                PARAM_BOOL,
                                'Replace the file with the uploaded syllabus; only meaningful for a kept file resource',
                                VALUE_DEFAULT,
                                false
                            ),
                            'prompt'         => new external_value(PARAM_RAW, 'Activity prompt', VALUE_DEFAULT, ''),
                            'templatescope'  => new external_value(
                                PARAM_ALPHA,
                                'Template scope (course or section); only meaningful when action=template',
                                VALUE_DEFAULT,
                                'course'
                            ),
                            'spacerequired'  => new external_value(
                                PARAM_BOOL,
                                'Whether the professor must provide this activity; only meaningful when action=space',
                                VALUE_DEFAULT,
                                true
                            ),
                            'spaceinstruction' => new external_value(
                                PARAM_RAW,
                                'What the professor has to provide; only meaningful when action=space',
                                VALUE_DEFAULT,
                                ''
                            ),
                        ])
                    ),
                    'instances' => new external_multiple_structure(
                        new external_single_structure([
                            'sourcecmid' => new external_value(PARAM_INT, 'cmid of the action=template activity this instance was created from'),
                            'sourcename' => new external_value(PARAM_RAW, 'Snapshot of the source template\'s display name'),
                            'name'       => new external_value(PARAM_RAW, 'This instance\'s own display name, cleaned as plain text'),
                            'ainame'     => new external_value(PARAM_INT, '1 when the AI writes the real name', VALUE_DEFAULT, 0),
                            'typelabel'  => new external_value(PARAM_RAW, 'Snapshot of the source template\'s module type label'),
                            'modname'    => new external_value(PARAM_PLUGIN, 'Snapshot of the source template\'s module type', VALUE_DEFAULT, ''),
                            'prompt'     => new external_value(PARAM_RAW, 'Instance prompt', VALUE_DEFAULT, ''),
                            'aftercmid' => new external_value(
                                PARAM_INT,
                                'Real cmid this instance renders after within its section; 0 = section start',
                                VALUE_DEFAULT,
                                0
                            ),
                            'sortorder'  => new external_value(PARAM_INT, 'Tiebreaker order among instances sharing an anchor', VALUE_DEFAULT, 0),
                        ]),
                        'Virtual template instances placed in this section',
                        VALUE_DEFAULT,
                        []
                    ),
                    'spaces' => new external_multiple_structure(
                        new external_single_structure([
                            'modname'     => new external_value(PARAM_PLUGIN, 'Module type the professor provides'),
                            'required'    => new external_value(PARAM_BOOL, 'Whether the professor must provide it', VALUE_DEFAULT, true),
                            'instruction' => new external_value(PARAM_RAW, 'What the professor has to provide', VALUE_DEFAULT, ''),
                            'options'     => new external_value(
                                PARAM_RAW,
                                'JSON list of the activities the teacher can add here: {modname, instruction}',
                                VALUE_DEFAULT,
                                ''
                            ),
                            'aftercmid' => new external_value(
                                PARAM_INT,
                                'Real cmid this space renders after within its section; 0 = section start',
                                VALUE_DEFAULT,
                                0
                            ),
                            'sortorder'   => new external_value(PARAM_INT, 'Tiebreaker order among virtual rows sharing an anchor', VALUE_DEFAULT, 0),
                        ]),
                        'Virtual spaces the professor fills with an activity of their own',
                        VALUE_DEFAULT,
                        []
                    ),
                ])
            ),
            'instructionmode' => new external_value(
                PARAM_ALPHA,
                'How the template brings an instruction: empty, system or general; null keeps the saved settings',
                VALUE_DEFAULT,
                null
            ),
            'systeminstructionid' => new external_value(PARAM_INT, 'System instruction tied in the system mode', VALUE_DEFAULT, 0),
            'instruction' => new external_value(PARAM_RAW, 'General instruction of the general mode', VALUE_DEFAULT, ''),
            'instructionformat' => new external_value(PARAM_INT, 'Format of the general instruction', VALUE_DEFAULT, FORMAT_HTML),
            'allowguidelinechange' => new external_value(
                PARAM_BOOL,
                'Whether the course creator may change the guideline',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Create or update a course template, replacing all section and activity config.
     *
     * @param int    $id
     * @param string $name
     * @param string $description
     * @param int    $courseid
     * @param int    $maxsections
     * @param bool   $nolimit
     * @param string $namingpattern
     * @param int    $namingstart
     * @param array  $sections
     * @param string|null $instructionmode Null keeps the saved instruction settings (a call made before they existed).
     * @param int    $systeminstructionid
     * @param string $instruction
     * @param int    $instructionformat
     * @param bool   $allowguidelinechange
     * @return array Saved template id and name.
     */
    public static function execute(
        $id,
        $name,
        $description,
        $courseid,
        $maxsections,
        $nolimit,
        $namingpattern,
        $namingstart,
        $sections,
        $instructionmode = null,
        $systeminstructionid = 0,
        $instruction = '',
        $instructionformat = FORMAT_HTML,
        $allowguidelinechange = false
    ) {
        $parameterdescription = self::execute_parameters();
        $params = self::validate_parameters($parameterdescription, [
            'id'            => $id,
            'name'          => $name,
            'description'   => $description,
            'courseid'      => $courseid,
            'maxsections'   => $maxsections,
            'nolimit'       => $nolimit,
            'namingpattern' => $namingpattern,
            'namingstart'   => $namingstart,
            'sections'      => $sections,
            'instructionmode' => $instructionmode,
            'systeminstructionid' => $systeminstructionid,
            'instruction' => $instruction,
            'instructionformat' => $instructionformat,
            'allowguidelinechange' => $allowguidelinechange,
        ]);

        $context = context_system::instance();
        self::validate_context($context);
        $capability = 'local/coursegen:createtemplates';
        if ($params['id'] > 0) {
            $capability = 'local/coursegen:edittemplates';
        }
        require_capability($capability, $context);

        // A name with a tag or longer than its column is cleaned, never a reason for the whole save to fail.
        $params['name'] = plain_name::of($params['name']);
        if ($params['name'] === '') {
            // The wizard's own name field only ever gets this far via a
            // direct save_template() call, never a real mform submission
            // (classes/form/template_name_form.php's "required" rule is
            // client-only and never actually runs) — this is the one place
            // a blank name is ever really rejected.
            throw new \moodle_exception('template_name_required', 'local_coursegen');
        }

        // Create or load existing template.
        $existingid = 0;
        if ($params['id'] > 0) {
            $existingid = $params['id'];
        }
        $tpl = new template($existingid);

        $maxsections = null;
        if ($params['maxsections']) {
            $maxsections = $params['maxsections'];
        }

        $tpl->set('name', $params['name']);
        $tpl->set('description', $params['description']);
        $tpl->set('courseid', $params['courseid']);
        $tpl->set('maxsections', $maxsections);
        $tpl->set('nolimit', (int) $params['nolimit']);
        $tpl->set('namingpattern', $params['namingpattern']);
        $tpl->set('namingstart', $params['namingstart']);
        if ($params['instructionmode'] !== null) {
            template_persistence_service::apply_instruction_settings(
                $tpl,
                $params['instructionmode'],
                $params['systeminstructionid'],
                $params['instruction'],
                $params['instructionformat'],
                (bool) $params['allowguidelinechange']
            );
        }

        if ($params['id'] > 0) {
            $tpl->update();
        } else {
            $tpl->create();
        }

        $templateid = (int) $tpl->get('id');

        template_persistence_service::save_sections($templateid, $params['sections']);

        $savedname = $tpl->get('name');
        return [
            'id'   => $templateid,
            'name' => $savedname,
        ];
    }

    /**
     * Returns description of method return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'id'   => new external_value(PARAM_INT, 'Template ID'),
            'name' => new external_value(PARAM_TEXT, 'Template name'),
        ]);
    }
}
