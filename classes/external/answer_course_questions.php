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
 * Answers the questions the AI asked before it planned a free course.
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
use core_external\external_single_structure;
use core_external\external_value;
use local_coursegen\local\service\ai_course_api_service;
use local_coursegen\local\service\course_session_service;
use local_coursegen\local\service\creation_permissions;

/**
 * Sends the answers to the questions of a free course generation, or the choice to go on without answering.
 *
 * A file answer is uploaded as the syllabus is, so it needs the capability to upload the syllabus.
 */
class answer_course_questions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'recordid' => new external_value(PARAM_INT, 'ID from local_coursegen_course_sessions'),
            'skipped' => new external_value(PARAM_BOOL, 'Go on without answering', VALUE_DEFAULT, false),
            'answers' => question_answers::parameter(),
        ]);
    }

    /**
     * Send the answers to the service.
     *
     * @param int $recordid
     * @param bool $skipped
     * @param array $answers
     * @return array
     */
    public static function execute(int $recordid, bool $skipped = false, array $answers = []): array {
        global $USER;

        plugin_settings::require_enabled('local_coursegen');

        $params = self::validate_parameters(self::execute_parameters(), [
            'recordid' => $recordid,
            'skipped' => $skipped,
            'answers' => $answers,
        ]);

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('local/coursegen:createfreecoursewithai', $context);

        $session = course_session_service::get_user_session($params['recordid'], $USER->id);
        creation_permissions::require_anywhere();
        $sessionid = (string) $session->get('session_id');
        if ($sessionid === '') {
            throw new \moodle_exception('error_no_session_found', 'local_coursegen');
        }

        $api = new ai_course_api_service();
        $sent = [];
        if (!$params['skipped']) {
            $upload = function (\stored_file $file) use ($api, $sessionid, $context): array {
                require_capability('local/coursegen:uploadcoursesyllabus', $context);
                return $api->upload_syllabus($sessionid, $file);
            };
            $sent = question_answers::decode($params['answers'], $upload);
        }

        $reply = $api->answer_course_questions($sessionid, (bool) $params['skipped'], $sent);
        return question_answers::result($reply);
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return question_answers::returns();
    }
}
