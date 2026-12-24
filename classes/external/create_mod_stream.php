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
use aiprovider_datacurso\local\request_limit_exceeded;
use aiprovider_datacurso\local\request_limit_unavailable;
use aiprovider_datacurso\local\service_refusal_error;
use context_course;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursegen\event\generation_denied;
use local_coursegen\event\generation_failed;
use local_coursegen\event\generation_job_started;
use local_coursegen\local\h5p_core_api;
use local_coursegen\local\image_generation\image_policy_builder;
use local_coursegen\local\service\ai_course_api_service;
use local_coursegen\local\service\course_context_service;
use local_coursegen\local\service\course_planning_service;
use local_coursegen\local\service\filetype_catalog_service;
use local_coursegen\local\service\module_job_service;
use local_coursegen\local\too_many_requests;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir . '/externallib.php');
require_once($CFG->dirroot . '/course/externallib.php');

/**
 * Start streaming job to create module with AI and store job/thread id.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_mod_stream extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'sectionnum' => new external_value(PARAM_INT, 'Section number', VALUE_OPTIONAL),
            'prompt' => new external_value(PARAM_RAW, 'Prompt to create module'),
            'generateimages' => new external_value(
                PARAM_INT,
                '1 to generate images, 0 to not generate images',
                VALUE_OPTIONAL
            ),
            'beforemod' => new external_value(PARAM_INT, 'Before module id', VALUE_OPTIONAL),
            'lang' => new external_value(PARAM_ALPHANUMEXT, 'Requested language code', VALUE_OPTIONAL),
        ]);
    }

    /**
     * Start streaming job to create module with AI.
     *
     * @param int $courseid Course id where the module will be created.
     * @param int|null $sectionnum Section number where the module will be created.
     * @param string $prompt Prompt to create module.
     * @param int $generateimages 1 indicates AI could generate images, 0 indicates AI could not generate images.
     * @param int|null $beforemod Before module id where the module will be created.
     * @param string|null $lang Requested language code.
     * @return array
     * @throws \moodle_exception plugindisabled or plugindisabled_admin when the plugin is disabled.
     */
    public static function execute(
        int $courseid,
        ?int $sectionnum,
        string $prompt,
        int $generateimages = 0,
        ?int $beforemod = null,
        ?string $lang = null
    ) {
        global $CFG, $DB, $USER;

        plugin_settings::require_enabled('local_coursegen');

        try {
            $params = self::validate_parameters(self::execute_parameters(), [
                'courseid' => $courseid,
                'sectionnum' => $sectionnum,
                'prompt' => $prompt,
                'generateimages' => $generateimages,
                'beforemod' => $beforemod,
                'lang' => $lang,
            ]);

            $courseid = $params['courseid'];
            $sectionnum = $params['sectionnum'] ?? null;
            $prompt = $params['prompt'];
            $generateimages = $params['generateimages'] ?? 0;
            $beforemod = $params['beforemod'] ?? null;
            $lang = $params['lang'] ?? null;

            $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
            $context = context_course::instance($course->id);
            self::validate_context($context);

            // Gate the paid AI generation behind the same capabilities as the UI
            // entry point (see \local_coursegen\hook\chat_hook): being enrolled
            // must not be enough to launch jobs that consume service credits.
            require_capability('moodle/course:manageactivities', $context);
            require_capability('local/coursegen:createactivitywithai', $context);

            $coursecontext = course_context_service::get_course_context($courseid);

            // This request may take a long time depending on the complexity of the prompt that the AI has to resolve.
            \core_php_time_limit::raise();
            raise_memory_limit(MEMORY_EXTRA);
            // Release the session so other tabs in the same session are not blocked.
            \core\session\manager::write_close();

            $lang = self::resolve_request_language($lang, $coursecontext);

            $payload = [
                'instructions' => $prompt,
                'lang' => $lang,
                'with_images' => $generateimages == 1,
            ];

            // A disabled (or never configured) policy is omitted: it must not
            // override the teacher's explicit image toggle by suppressing the
            // activity description image (regression guard: see
            // test_disabled_image_mode_is_not_sent_with_images_enabled).
            if ($generateimages == 1) {
                $imagepolicy = image_policy_builder::build();
                if (($imagepolicy['mode'] ?? '') !== \local_coursegen\local\image_generation\activities::MODE_DISABLED) {
                    $payload['image_policy'] = $imagepolicy;
                }
            }

            if (!empty($coursecontext) && !empty($coursecontext->context_type)) {
                $payload['context_type'] = $coursecontext->context_type;
            }

            // Send this instance's file-type group catalog (group key => extensions) so the service
            // can infer and validate accepted file types against the site's real groups, custom
            // types included, instead of assuming the stock Moodle catalog.
            $filetypegroups = filetype_catalog_service::get_groups();
            if ($filetypegroups !== null) {
                $payload['filetype_groups'] = $filetypegroups;
            }

            // Tell the service which H5P framework (core API) this Moodle runs, so it packages the
            // generated .h5p with libraries compatible with that version (v127 vs v128 library set).
            // When unresolvable the field is omitted and the service falls back
            // to its most-compatible library set.
            $h5pcoreapi = h5p_core_api::resolve();
            if ($h5pcoreapi !== null) {
                $payload['h5p_core_api'] = $h5pcoreapi;
            }

            $apiservice = static::get_api_service();
            $result = $apiservice->start_activity($payload);

            if (!isset($result['thread_id'])) {
                // Log only the shape of the response (key names + status), never
                // its content: the body may embed prompts or generated material.
                debugging(
                    'Invalid response from AI service (activity init). Keys: '
                    . implode(',', array_keys($result))
                    . '; status: ' . (string)($result['status'] ?? '')
                );
                return [
                    'ok' => false,
                    'message' => get_string('error_generating_resource', 'local_coursegen'),
                ];
            }

            $jobid = $result['thread_id'];
            $status = $result['status'] ?? null;
            $contexttype = $coursecontext ? $coursecontext->context_type : null;
            $systeminstructionname = $coursecontext->system_instruction_name ?? null;

            // Store job info in module jobs table using persistent model.
            module_job_service::create_job(
                $courseid,
                $USER->id,
                $jobid,
                $generateimages,
                $contexttype,
                $systeminstructionname,
                $sectionnum,
                $beforemod,
                $status
            );

            generation_job_started::create([
                'context' => $context,
                'other' => [
                    'job_id' => $jobid,
                    'generate_images' => (int)$generateimages,
                ],
            ])->trigger();

            $streamingurl = $apiservice->get_mod_streaming_url_for_job($jobid);

            return [
                'ok' => true,
                'job_id' => $jobid,
                'status' => $status,
                'message' => $result['message'] ?? get_string('course_planning_started', 'local_coursegen'),
                'streamingurl' => $streamingurl,
            ];
        } catch (\required_capability_exception $e) {
            // Permission errors are already localized and safe to show verbatim.
            debugging('Permission error while starting resource generation (stream): ' . $e->getMessage());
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
        } catch (request_limit_exceeded | request_limit_unavailable | service_refusal_error $e) {
            // The provider refused to start a new activity flow before anything was sent: show the limit
            // message of the provider (retry time, site limit, signature or unavailable counter) instead of the
            // generic error.
            return [
                'ok' => false,
                'message' => $e->getMessage(),
            ];
        } catch (\Exception $e) {
            $limit = too_many_requests::message($e);
            if ($limit !== null) {
                // The same refusal, from a provider release that raises it as a plain HTTP error.
                return ['ok' => false, 'message' => $limit];
            }
            // Keep the technical detail in developer debugging only: the client
            // receives a localized message without internal information.
            debugging('Unexpected error while starting resource generation (stream): ' . $e->getMessage());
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
     * Resolve language to send to the AI service.
     *
     * Priority order:
     * 1) Explicit request language from modal.
     * 2) Stored course context language.
     * 3) Current Moodle language.
     * 4) English fallback.
     *
     * @param string|null $requestlang
     * @param \stdClass|null $coursecontext
     * @return string
     */
    private static function resolve_request_language(?string $requestlang, ?\stdClass $coursecontext): string {
        $candidates = [$requestlang, $coursecontext->lang ?? '', \current_language()];

        foreach ($candidates as $candidate) {
            $candidate = str_replace('-', '_', \core_text::strtolower(trim((string)$candidate)));
            $lang = explode('_', $candidate)[0];
            if ($lang !== '') {
                return $lang;
            }
        }

        return 'en';
    }

    /**
     * Returns description of method result values.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Response status from server'),
            'job_id' => new external_value(PARAM_TEXT, 'Streaming job id from AI service', VALUE_OPTIONAL),
            'status' => new external_value(PARAM_RAW, 'Job status from AI service', VALUE_OPTIONAL),
            'message' => new external_value(PARAM_TEXT, 'Response message from server', VALUE_OPTIONAL),
            'streamingurl' => new external_value(PARAM_RAW, 'Streaming URL to connect to the activity stream', VALUE_OPTIONAL),
        ]);
    }
}
