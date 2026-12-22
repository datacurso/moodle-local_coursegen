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
use context_course;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursegen\event\generation_denied;
use local_coursegen\event\generation_failed;
use local_coursegen\event\generation_result_applied;
use local_coursegen\local\service\ai_course_api_service;
use local_coursegen\local\service\create_mod_service;
use local_coursegen\local\service\module_job_service;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/externallib.php');
require_once($CFG->dirroot . '/course/externallib.php');
require_once($CFG->dirroot . '/course/modlib.php');

/**
 * Class create_mod
 *
 * @package    local_coursegen
 * @copyright  2025 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_mod extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'sectionnum' => new external_value(PARAM_INT, 'Section number'),
            'jobid' => new external_value(PARAM_TEXT, 'Streaming job id to fetch result from AI service'),
            'beforemod' => new external_value(PARAM_INT, 'Before module id', VALUE_OPTIONAL),
        ]);
    }

    /**
     * Create course context for ask question to chatbot based in that information.
     *
     * @param int $courseid Course id where the module will be created
     * @param int $sectionnum Section number where the module will be created
     * @param string $jobid Streaming job id to fetch result from AI service
     * @param int|null $beforemod Before module id where the module will be created
     *
     * @return array
     * @throws \moodle_exception plugindisabled or plugindisabled_admin when the plugin is disabled.
     */
    public static function execute(int $courseid, int $sectionnum, string $jobid, ?int $beforemod = null) {
        global $DB, $USER;

        plugin_settings::require_enabled('local_coursegen');

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'sectionnum' => $sectionnum,
            'jobid' => $jobid,
            'beforemod' => $beforemod,
        ]);

        try {
            $courseid = $params['courseid'];
            $sectionnum = $params['sectionnum'];
            $beforemod = $params['beforemod'];
            $jobid = $params['jobid'];

            $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
            $context = context_course::instance($course->id);
            self::validate_context($context);

            // Gate module creation behind the same capabilities as the UI entry
            // point (see \local_coursegen\hook\chat_hook), mirroring the gate in
            // create_mod_stream so both endpoints enforce the same permissions.
            require_capability('moodle/course:manageactivities', $context);
            require_capability('local/coursegen:createactivitywithai', $context);

            // This request may take a long time depending on the complexity of the prompt that the AI ​​has to resolve.
            \core_php_time_limit::raise();
            raise_memory_limit(MEMORY_EXTRA);
            // Release the session so other tabs in the same session are not blocked.
            \core\session\manager::write_close();

            $job = module_job_service::get_user_job($jobid, $courseid, $USER->id);
            $jobrecordid = (int)$job->get('id');

            // A job is single-use: it is claimed before its result is fetched, so a
            // second request, at the same time or later, is refused and never
            // creates another module (Mindfree LCG-SEC-009).
            $previousstatus = module_job_service::claim_for_apply($jobrecordid);

            $sectionnum = $job->get('sectionnum') ?? $sectionnum;
            $beforemod = $job->get('beforemod') ?? $beforemod;

            try {
                $apiservice = static::get_api_service();
                $result = $apiservice->get_activity_result($jobid);

                // The job is consumed in the same transaction that creates the module, so it is
                // never left open with its module already created.
                $newcm = create_mod_service::create_from_ai_result(
                    $result,
                    $course,
                    $sectionnum,
                    $beforemod,
                    function () use ($jobrecordid): void {
                        module_job_service::update_status($jobrecordid, module_job_service::STATUS_CONSUMED);
                    }
                );
            } catch (\Throwable $e) {
                // Nothing was applied: give the job back so the user can retry.
                module_job_service::release_claim($jobrecordid, $previousstatus);
                throw $e;
            }

            generation_result_applied::create([
                'context' => $context,
                'other' => [
                    'jobid' => $jobid,
                    'cmid' => (int)$newcm->coursemodule,
                ],
            ])->trigger();

            $url = new \moodle_url("/mod/$newcm->modulename/view.php", ["id" => $newcm->coursemodule]);

            return [
                'ok' => true,
                'message' => get_string('resource_created', 'local_coursegen', $newcm->modulename),
                'data' => [
                    'activityurl' => $url->out(false),
                    'cmid' => (int)$newcm->coursemodule,
                    'modname' => $newcm->modulename,
                ],
            ];
        } catch (\required_capability_exception $e) {
            // Permission errors are already localized and safe to show verbatim.
            debugging("Permission error while creating resource: " . $e->getMessage());
            // The exception carries the localized capability name in ->a; the
            // raw capability string is not stored on it.
            generation_denied::create([
                'context' => isset($context) ? $context : \context_system::instance(),
                'other' => ['capability' => is_string($e->a ?? null) ? $e->a : ''],
            ])->trigger();
            return [
                'ok' => false,
                'message' => $e->getMessage(),
            ];
        } catch (\Exception $e) {
            // A replayed job surfaces its own localized error to the caller.
            if ($e instanceof \moodle_exception && in_array($e->errorcode, ['error_job_already_used', 'error_state_busy'], true)) {
                throw $e;
            }
            // Keep the technical detail in developer debugging only: the client
            // receives a localized message without internal information.
            debugging("Unexpected error while creating resource: " . $e->getMessage());
            generation_failed::create([
                'context' => isset($context) ? $context : \context_system::instance(),
                'other' => ['reason' => get_class($e)],
            ])->trigger();
            return [
                'ok' => false,
                'message' => get_string('error_generating_resource', 'local_coursegen'),
            ];
        }
    }


    /**
     * Build the AI course API service used by this endpoint.
     *
     * Extracted as a protected factory so PHPUnit tests can override it
     * through a testable subclass (late static binding).
     *
     * @return ai_course_api_service
     */
    protected static function get_api_service(): ai_course_api_service {
        return new ai_course_api_service();
    }

    /**
     * Returns description of method result values.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Response status from server'),
            'message' => new external_value(PARAM_TEXT, 'Response message from server', VALUE_OPTIONAL),
            'data' => new external_single_structure([
                'activityurl' => new external_value(PARAM_URL, 'Activity URL', VALUE_OPTIONAL),
                'cmid' => new external_value(PARAM_INT, 'Course module ID', VALUE_OPTIONAL),
                'modname' => new external_value(PARAM_TEXT, 'Module name', VALUE_OPTIONAL),
            ], 'Activity data', VALUE_OPTIONAL),
        ]);
    }
}
