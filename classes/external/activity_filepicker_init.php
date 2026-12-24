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
 * External API to initialise a filepicker (draft area) for AI activity uploads.
 *
 * @package    local_coursegen
 * @category   external
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursegen\external;

use aiprovider_datacurso\local\plugin_settings;
use context_course;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursegen\local\source_file_policy;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');
require_once($CFG->dirroot . '/repository/lib.php');

/**
 * External API to initialise a filepicker (draft area) for AI activity uploads.
 *
 * No audit event is emitted: this call only allocates an unused draft item id
 * and returns filepicker options, it modifies no state and transfers nothing.
 * The transfer that may follow is audited by activity_file_upload.
 */
class activity_filepicker_init extends external_api {
    /**
     * Parameters definition.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id where the activity is being generated'),
        ]);
    }

    /**
     * Initialise and return filepicker options.
     *
     * @param int $courseid Course id.
     * @return array
     * @throws \moodle_exception plugindisabled or plugindisabled_admin when the plugin is disabled.
     */
    public static function execute(int $courseid): array {
        global $PAGE;

        plugin_settings::require_enabled('local_coursegen');

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
        ]);

        $courseid = $params['courseid'];

        $context = context_course::instance($courseid);
        self::validate_context($context);

        // Same flow, same credits: gate this step of the AI generation behind
        // the same capabilities as create_mod_stream/create_mod.
        require_capability('moodle/course:manageactivities', $context);
        require_capability('local/coursegen:createactivitywithai', $context);

        $draftitemid = file_get_unused_draft_itemid();
        $clientid = uniqid('local_coursegen_activity_upload_');

        $args = (object) [
            'context' => $context,
            // The same rules the upload applies on the server (Mindfree LCG-SEC-012).
            'accepted_types' => source_file_policy::accepted_filepicker_types(),
            'return_types' => FILE_INTERNAL,
            'env' => 'filepicker',
            'client_id' => $clientid,
            'itemid' => $draftitemid,
            'maxbytes' => source_file_policy::MAX_BYTES,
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
