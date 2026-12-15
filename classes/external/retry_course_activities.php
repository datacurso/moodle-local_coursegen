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

namespace local_coursegen\external;

use aiprovider_datacurso\local\plugin_settings;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursegen\local\service\ai_course_api_service;
use local_coursegen\local\service\course_session_service;
use local_coursegen\local\service\create_course_service;
use local_coursegen\local\service\created_activities;
use local_coursegen\local\service\free_course_activity_retry;

/**
 * Create again the activities of a free course that could not be created.
 *
 * The person reads which activities are missing from the course they just created and asks to try them again; only
 * those that the course still does not have are created.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class retry_course_activities extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'recordid' => new external_value(PARAM_INT, 'Course planning session record ID'),
            'keys' => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'Key of an activity that could not be created, as create_course listed it'),
                'Activities to create again'
            ),
        ]);
    }

    /**
     * Create the asked-for activities the course does not have yet.
     *
     * @param int $recordid Session record ID in local_coursegen_course_sessions.
     * @param string[] $keys Keys of the failed activities.
     * @return array success, message, createdactivities, createdsections, failedactivities.
     * @throws \moodle_exception When the session has no free course or the user may not change it.
     */
    public static function execute(int $recordid, array $keys): array {
        global $USER;

        plugin_settings::require_enabled('local_coursegen');
        $params = self::validate_parameters(self::execute_parameters(), ['recordid' => $recordid, 'keys' => $keys]);

        $systemcontext = \context_system::instance();
        self::validate_context($systemcontext);
        require_capability('local/coursegen:createfreecoursewithai', $systemcontext);

        $session = course_session_service::get_user_session((int) $params['recordid'], (int) $USER->id);
        $courseid = (int) $session->get('courseid');
        if ($courseid <= 0 || create_course_service::template_course_id_of($session) !== null) {
            throw new \moodle_exception('error_retry_activities_no_course', 'local_coursegen');
        }
        $coursecontext = \context_course::instance($courseid);
        self::validate_context($coursecontext);
        require_capability('moodle/course:manageactivities', $coursecontext);

        $result = static::get_api_service()->get_course_result((string) $session->get('session_id'));
        $resultdata = (array) ($result['result'] ?? []);
        $errors = free_course_activity_retry::create($courseid, $resultdata, $params['keys']);
        $counts = created_activities::counts($courseid, (array) ($resultdata['generated_activities'] ?? []));
        $failed = created_activities::failures($errors);

        return [
            'success' => true,
            'message' => $failed === []
                ? get_string('activities_retry_done', 'local_coursegen')
                : get_string('activities_retry_partial', 'local_coursegen', count($failed)),
            'createdactivities' => $counts['activities'],
            'createdsections' => $counts['sections'],
            'failedactivities' => $failed,
        ];
    }

    /**
     * Build the AI course API service used by this endpoint.
     *
     * Protected factory so PHPUnit tests can override it through a testable subclass (late static binding).
     *
     * @return ai_course_api_service
     */
    protected static function get_api_service(): ai_course_api_service {
        return new ai_course_api_service();
    }

    /**
     * Returns description of method return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the retry ran'),
            'message' => new external_value(PARAM_TEXT, 'Status message'),
            'createdactivities' => new external_value(PARAM_INT, 'Activities the course has now, read from the course'),
            'createdsections' => new external_value(PARAM_INT, 'Sections of the course that hold activities'),
            'failedactivities' => create_course::failed_activities_structure(),
        ]);
    }
}
