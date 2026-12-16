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
 * External API to upload files for AI activity generation jobs.
 *
 * @package    local_coursegen
 * @category   external
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursegen\external;

use aiprovider_datacurso\local\plugin_settings;
use context_course;
use context_user;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_coursegen\event\external_transfer_initiated;
use local_coursegen\local\service\ai_course_api_service;
use local_coursegen\local\service\module_job_service;
use local_coursegen\local\source_file_policy;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

/**
 * External API to upload files for AI activity generation jobs.
 */
class activity_file_upload extends external_api {
    /**
     * Parameters definition.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id where the activity is being generated'),
            'jobid' => new external_value(PARAM_TEXT, 'Activity generation job/thread id'),
            'draftitemid' => new external_value(PARAM_INT, 'Draft item id containing the uploaded file'),
        ]);
    }

    /**
     * Upload file for the given activity job.
     *
     * @param int $courseid Course id where the activity is being generated
     * @param string $jobid Activity generation job id
     * @param int $draftitemid Draft item id containing the uploaded file
     * @return array
     * @throws \moodle_exception plugindisabled or plugindisabled_admin when the plugin is disabled.
     */
    public static function execute(int $courseid, string $jobid, int $draftitemid): array {
        global $USER;

        plugin_settings::require_enabled('local_coursegen');

        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'jobid' => $jobid,
            'draftitemid' => $draftitemid,
        ]);

        $courseid = $params['courseid'];
        $jobid = $params['jobid'];
        $draftitemid = $params['draftitemid'];

        $context = context_course::instance($courseid);
        self::validate_context($context);

        // Same flow, same credits: gate this step of the AI generation behind
        // the same capabilities as create_mod_stream/create_mod.
        require_capability('moodle/course:manageactivities', $context);
        require_capability('local/coursegen:createactivitywithai', $context);

        $job = module_job_service::get_user_job($jobid, $courseid, $USER->id);
        // A job whose result was applied takes no more files (Mindfree LCG-SEC-015).
        module_job_service::require_open($job);
        $threadid = $job->get('job_id');

        if (!$threadid) {
            throw new \moodle_exception('error_no_session_found', 'local_coursegen');
        }

        $fs = get_file_storage();
        $usercontext = context_user::instance($USER->id);

        $files = $fs->get_area_files(
            $usercontext->id,
            'user',
            'draft',
            $draftitemid,
            'id',
            false
        );

        if (empty($files)) {
            throw new \moodle_exception('nofile', 'error');
        }

        // The draft area may hold more than the filepicker allowed: only one file is ever sent.
        if (count($files) > module_job_service::MAX_FILES_PER_JOB) {
            throw new \moodle_exception('error_activity_file_limit', 'local_coursegen');
        }

        $file = reset($files);
        if (!$file instanceof \stored_file) {
            throw new \moodle_exception('nofile', 'error');
        }

        // Never trust the filepicker: its accepted_types and maxbytes only constrain
        // the browser. The type, the content and the size are checked here, before a
        // byte leaves the site (Mindfree LCG-SEC-012).
        $rejection = source_file_policy::rejection_reason($file);
        if ($rejection === source_file_policy::REJECT_SIZE) {
            throw new \moodle_exception('error_activity_file_too_large', 'local_coursegen');
        }
        if ($rejection !== null) {
            throw new \moodle_exception('error_activity_file_invalid_type', 'local_coursegen');
        }

        // The AI service keeps one file per job: a second one is refused.
        $jobrecordid = (int)$job->get('id');
        module_job_service::claim_file_slot($jobrecordid);

        $apiservice = new ai_course_api_service();

        try {
            $apiservice->upload_activity_file($threadid, $file);
        } catch (\moodle_exception $e) {
            // The file did not reach the service: the job may send it again.
            module_job_service::release_file_slot($jobrecordid);
            // Keep the technical detail in developer debugging only: the client
            // receives a localized message without internal information.
            debugging('Unexpected error while uploading an activity file: ' . ($e->debuginfo ?: $e->getMessage()));
            throw new \moodle_exception('error_sending_activity_file', 'local_coursegen');
        }

        // Audit the external transfer with non-identifying metadata only: the
        // original file name is personal data and must not reach the log.
        external_transfer_initiated::create([
            'context' => $context,
            'other' => [
                'fileextension' => source_file_policy::file_extension($file->get_filename()),
                'filesize' => (int)$file->get_filesize(),
                'threadid' => $threadid,
            ],
        ])->trigger();

        return [
            'success' => true,
            'message' => get_string('activity_file_uploaded', 'local_coursegen'),
        ];
    }

    /**
     * Returns description of method return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Success status'),
            'message' => new external_value(PARAM_TEXT, 'Status message'),
        ]);
    }
}
