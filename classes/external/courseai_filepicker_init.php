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
 * External API to initialise a filepicker (draft area) for courseai syllabus upload.
 *
 * @package    local_coursegen
 * @category   external
 * @copyright  2025 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursegen\external;

use aiprovider_datacurso\local\plugin_settings;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursegen\local\permission;
use local_coursegen\local\service\creation_permissions;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/repository/lib.php');

/**
 * External API to initialise a filepicker (draft area) for courseai syllabus upload.
 *
 * No audit event is emitted: this call only allocates an unused draft item id
 * and returns filepicker options, it modifies no state and transfers nothing.
 * The accepted types and size limit it advertises are the browser-side half of
 * the contract; courseai_syllabus_upload re-applies them server side.
 */
class courseai_filepicker_init extends external_api {
    /**
     * Parameters definition.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'anytype' => new external_value(
                PARAM_BOOL,
                'For the file a teacher brings to a space of a template: any type, up to the site limit',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Initialise and return filepicker options.
     *
     * @param bool $anytype For the file a teacher brings to a space of a template (a video, a document...): any type,
     *     up to the site limit. Otherwise the picker is the syllabus one, with its types and size.
     * @return array
     * @throws \moodle_exception plugindisabled or plugindisabled_admin when the plugin is disabled.
     */
    public static function execute(bool $anytype = false): array {
        global $PAGE;

        plugin_settings::require_enabled('local_coursegen');

        $params = self::validate_parameters(self::execute_parameters(), ['anytype' => $anytype]);
        $anytype = (bool) $params['anytype'];

        $context = context_system::instance();
        self::validate_context($context);

        // Check permissions: the full creation set in at least one category, plus the syllabus upload
        // capability, which may be held in a category (Workplace tenants) as well as on the site.
        creation_permissions::require_anywhere();
        permission::require_create_course_with(['local/coursegen:uploadcoursesyllabus']);

        $draftitemid = file_get_unused_draft_itemid();
        $clientid = uniqid('local_coursegen_courseai_syllabus_');

        $args = (object) [
            'context' => $context,
            // Single source of truth with the endpoint that enforces them.
            'accepted_types' => $anytype ? '*' : courseai_syllabus_upload::accepted_filepicker_types(),
            'return_types' => FILE_INTERNAL,
            'env' => 'filepicker',
            'client_id' => $clientid,
            'itemid' => $draftitemid,
            'maxbytes' => $anytype ? 0 : courseai_syllabus_upload::MAX_SYLLABUS_BYTES,
            'maxfiles' => 1,
            'subdirs' => 0,
        ];

        $options = initialise_filepicker($args);

        // Ensure the filepicker templates are available for JS.
        $PAGE->set_context($context);
        $fprenderer = $PAGE->get_renderer('core', 'files');
        $templates = method_exists($fprenderer, 'filepicker_js_templates') ? $fprenderer->filepicker_js_templates() : [];

        return [
            'clientid' => $clientid,
            'draftitemid' => $draftitemid,
            'options' => json_encode($options),
            'templates' => json_encode($templates),
        ];
    }

    /**
     * Returns description of method return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'clientid' => new external_value(PARAM_RAW, 'Filepicker client id'),
            'draftitemid' => new external_value(PARAM_INT, 'Draft item id to store the file'),
            'options' => new external_value(PARAM_RAW, 'JSON encoded filepicker options'),
            'templates' => new external_value(PARAM_RAW, 'JSON encoded filepicker templates'),
        ]);
    }
}
