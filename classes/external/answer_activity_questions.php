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
 * Answers the questions the AI asked before it planned an activity.
 *
 * @package    local_coursegen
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
use local_coursegen\local\image_generation\activities;
use local_coursegen\local\service\ai_course_api_service;
use local_coursegen\local\service\module_job_service;

/**
 * Sends the answers to the questions of an activity generation, or the choice to go on without answering.
 *
 * What a question is and how it is answered belongs to the service: this only checks who answers and carries the
 * answers there. Turning the images on needs the same capability as asking for them in the window.
 */
class answer_activity_questions extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id where the activity is being generated'),
            'jobid' => new external_value(PARAM_TEXT, 'Activity generation job/thread id'),
            'skipped' => new external_value(PARAM_BOOL, 'Go on without answering', VALUE_DEFAULT, false),
            'answers' => question_answers::parameter(),
        ]);
    }

    /**
     * Send the answers to the service.
     *
     * @param int $courseid
     * @param string $jobid
     * @param bool $skipped
     * @param array $answers
     * @return array
     */
    public static function execute(int $courseid, string $jobid, bool $skipped = false, array $answers = []): array {
        global $USER;

        plugin_settings::require_enabled('local_coursegen');

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'jobid' => $jobid,
            'skipped' => $skipped,
            'answers' => $answers,
        ]);

        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('moodle/course:manageactivities', $context);
        require_capability('local/coursegen:createactivitywithai', $context);

        $job = module_job_service::get_user_job($params['jobid'], $params['courseid'], $USER->id);
        $threadid = (string) $job->get('job_id');
        if ($threadid === '') {
            throw new \moodle_exception('error_no_session_found', 'local_coursegen');
        }

        $api = new ai_course_api_service();
        $sent = [];
        if (!$params['skipped']) {
            $sent = question_answers::decode(
                $params['answers'],
                fn(\stored_file $file): array => $api->upload_activity_file($threadid, $file)
            );
        }
        if (question_answers::asks_images($sent)) {
            if (!activities::images_enabled()) {
                throw new \moodle_exception('nopermissions', 'error', '', 'generate images');
            }
            require_capability('local/coursegen:generateactivityimages', $context);
        }

        $reply = $api->answer_activity_questions($threadid, (bool) $params['skipped'], $sent);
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
