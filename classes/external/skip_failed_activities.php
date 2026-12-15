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
 * Lets a run go on without the activities it gave up on after their retries.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursegen\external;

use aiprovider_datacurso\local\plugin_settings;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursegen\local\models\course_session;
use local_coursegen\local\service\ai_course_api_service;
use local_coursegen\local\service\template_ai_api_service;


/**
 * The person chose to go on without the activities given up: the service sets them aside and the run goes on to the
 * review (template) or the end (free course) without them. After this answers, the browser opens the stream of the
 * session again. A later retry still generates them.
 */
class skip_failed_activities extends external_api {
    /** The capability each mode asks for. */
    private const CAPABILITIES = [
        'template' => 'local/coursegen:createtemplatecoursewithai',
        'course' => 'local/coursegen:createfreecoursewithai',
    ];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'sessionid' => new external_value(PARAM_INT, 'Local session id'),
            'mode' => new external_value(PARAM_ALPHA, 'The kind of run: template or course'),
        ]);
    }

    /**
     * Ask the service to set aside the activities given up.
     *
     * @param int $sessionid
     * @param string $mode
     * @return array
     */
    public static function execute($sessionid, $mode) {
        plugin_settings::require_enabled('local_coursegen');

        global $USER;

        $params = self::validate_parameters(self::execute_parameters(), ['sessionid' => $sessionid, 'mode' => $mode]);
        if (!isset(self::CAPABILITIES[$params['mode']])) {
            throw new \invalid_parameter_exception('Unknown mode: ' . $params['mode']);
        }

        $context = context_system::instance();
        self::validate_context($context);
        require_capability(self::CAPABILITIES[$params['mode']], $context);

        $session = new course_session($params['sessionid']);
        if ((int) $session->get('userid') !== (int) $USER->id) {
            throw new \moodle_exception('nopermissions', 'error', '', 'skip the activities of this generation');
        }

        $threadid = (string) $session->get('session_id');
        if ($params['mode'] === 'template') {
            $answer = (new template_ai_api_service())->skip_failed($threadid);
        } else {
            $answer = (new ai_course_api_service())->skip_failed($threadid);
        }

        return ['skipped' => self::skipped_of($answer)];
    }

    /**
     * The activities set aside, as the service listed them.
     *
     * @param array $answer
     * @return array
     */
    private static function skipped_of(array $answer): array {
        $skipped = [];
        foreach ((array) ($answer['skipped'] ?? []) as $activity) {
            $activity = (array) $activity;
            $skipped[] = [
                'uid' => (string) ($activity['uid'] ?? ''),
                'index' => (int) ($activity['index'] ?? -1),
                'name' => (string) ($activity['name'] ?? ''),
            ];
        }
        return $skipped;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'skipped' => new external_multiple_structure(new external_single_structure([
                'uid' => new external_value(PARAM_RAW, 'Activity uid of a template run, or empty'),
                'index' => new external_value(PARAM_INT, 'Activity index of a free course run, or -1'),
                'name' => new external_value(PARAM_TEXT, 'Activity name'),
            ])),
        ]);
    }
}
