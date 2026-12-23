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

namespace local_coursegen\local\service;

use local_coursegen\local\models\module_job;
use local_coursegen\local\state_claim;

/**
 * Service class for handling module generation jobs using the persistent model.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class module_job_service {
    /** @var string Status set once the job result has been applied: the job is single-use. */
    const STATUS_CONSUMED = 'consumed';

    /** @var string Status of a job whose result is being applied by a request. */
    const STATUS_APPLYING = 'applying';

    /** @var string[] Statuses of a job that can no longer be continued. */
    const CLOSED_STATUSES = [self::STATUS_CONSUMED, self::STATUS_APPLYING];

    /** @var int Files a job may send to the AI service: the service keeps one per thread. */
    const MAX_FILES_PER_JOB = 1;

    /**
     * Create and persist a module job record.
     *
     * @param int $courseid Course id.
     * @param int $userid User id.
     * @param string $jobid External job/thread identifier.
     * @param int $generateimages Whether images should be generated (0/1).
     * @param string|null $contexttype Context type used for the request.
     * @param string|null $systeminstructionname System instruction name, if any.
     * @param int|null $sectionnum Target section number.
     * @param int|null $beforemod Optional cm id to insert before.
     * @param string|null $status Optional initial status.
     * @return module_job
     */
    public static function create_job(
        int $courseid,
        int $userid,
        string $jobid,
        int $generateimages,
        ?string $contexttype,
        ?string $systeminstructionname,
        ?int $sectionnum,
        ?int $beforemod,
        ?string $status = null
    ): module_job {
        $now = time();

        $record = (object) [
            'courseid' => $courseid,
            'userid' => $userid,
            'job_id' => $jobid,
            'status' => $status,
            'generate_images' => $generateimages,
            'context_type' => $contexttype,
            'system_instruction_name' => $systeminstructionname,
            'sectionnum' => $sectionnum,
            'beforemod' => $beforemod,
            'timecreated' => $now,
            'timemodified' => $now,
        ];

        $job = new module_job(0, $record);
        $job->create();

        return $job;
    }

    /**
     * Get a module job by external job id for a given user and course.
     *
     * @param string $jobid External job/thread identifier.
     * @param int $courseid Course id.
     * @param int $userid User id.
     * @return module_job
     */
    public static function get_user_job(string $jobid, int $courseid, int $userid): module_job {
        $job = module_job::get_record([
            'job_id' => $jobid,
            'courseid' => $courseid,
            'userid' => $userid,
        ]);

        if (!$job) {
            throw new \moodle_exception('error_no_module_job_found', 'local_coursegen');
        }

        return self::recover_stale_claim($job);
    }

    /**
     * Reopen a job whose apply was left half-way by a dead request.
     *
     * A job still applying after state_claim::STALE_AFTER seconds goes back to no status,
     * so it can be claimed again. Nothing was created for it: a module is committed together
     * with the consumed status of its job. It is read again under its lock: of two requests
     * recovering it, the second finds it open or freshly claimed and changes nothing.
     *
     * @param module_job $job Job as just read.
     * @return module_job The job as it is now.
     */
    private static function recover_stale_claim(module_job $job): module_job {
        if (!self::is_stale_claim($job)) {
            return $job;
        }
        $id = (int)$job->get('id');
        return state_claim::run('job_' . $id, function () use ($id): module_job {
            if (self::is_stale_claim(new module_job($id))) {
                self::update_status($id, null);
                // The dead request may have left the module it rolled back in the course cache.
                rebuild_course_cache((int)(new module_job($id))->get('courseid'), true);
            }
            return new module_job($id);
        });
    }

    /**
     * Whether a job holds an apply claim that expired.
     *
     * @param module_job $job Job to check.
     * @return bool
     */
    private static function is_stale_claim(module_job $job): bool {
        return $job->get('status') === self::STATUS_APPLYING
            && state_claim::is_stale((int)$job->get('timemodified'));
    }

    /**
     * Update job status.
     *
     * @param int $id Module job record id.
     * @param string|null $status Status string.
     * @return void
     */
    public static function update_status(int $id, ?string $status): void {
        $job = new module_job($id);
        $job->set('status', $status);
        $job->set('timemodified', time());
        $job->update();
    }

    /**
     * Whether a job can still be continued: given feedback, a file, or applied.
     *
     * @param module_job $job Job to check.
     * @return bool
     */
    public static function is_open(module_job $job): bool {
        return !in_array((string)$job->get('status'), self::CLOSED_STATUSES, true);
    }

    /**
     * Refuse a job that has been applied or is being applied.
     *
     * Every endpoint that continues a job calls it before anything leaves the site
     * (Mindfree LCG-SEC-009, LCG-SEC-015).
     *
     * @param module_job $job Job to check.
     * @return void
     * @throws \moodle_exception error_job_already_used when the job is not open.
     */
    public static function require_open(module_job $job): void {
        if (!self::is_open($job)) {
            throw new \moodle_exception('error_job_already_used', 'local_coursegen');
        }
    }

    /**
     * Claim an open job to apply its result, as one step.
     *
     * The job is read again under its lock and moved to STATUS_APPLYING, so a second
     * request on the same job, at the same time or later, is refused before it fetches
     * the result or creates any module.
     *
     * @param int $id Module job record id.
     * @return string|null Status the job had, for release_claim().
     * @throws \moodle_exception error_job_already_used when the job is not open.
     */
    public static function claim_for_apply(int $id): ?string {
        return state_claim::run('job_' . $id, function () use ($id): ?string {
            $job = new module_job($id);
            self::require_open($job);
            $previous = $job->get('status');
            self::update_status($id, self::STATUS_APPLYING);
            return $previous;
        });
    }

    /**
     * Give a claimed job back when its result could not be applied, so it can be retried.
     *
     * Only a job still being applied is put back: a consumed job stays consumed.
     *
     * @param int $id Module job record id.
     * @param string|null $previous Status returned by claim_for_apply().
     * @return void
     */
    public static function release_claim(int $id, ?string $previous): void {
        state_claim::run('job_' . $id, function () use ($id, $previous): void {
            $job = module_job::get_record(['id' => $id]);
            if ($job && $job->get('status') === self::STATUS_APPLYING) {
                self::update_status($id, $previous);
            }
        });
    }

    /**
     * Reserve the file a job may send to the AI service, as one step.
     *
     * @param int $id Module job record id.
     * @return void
     * @throws \moodle_exception error_job_already_used when the job is not open,
     *     error_activity_file_limit when the job already sent its file.
     */
    public static function claim_file_slot(int $id): void {
        state_claim::run('job_' . $id, function () use ($id): void {
            $job = new module_job($id);
            self::require_open($job);
            if ((int)$job->get('files_sent') >= self::MAX_FILES_PER_JOB) {
                throw new \moodle_exception('error_activity_file_limit', 'local_coursegen');
            }
            $job->set('files_sent', (int)$job->get('files_sent') + 1);
            $job->set('timemodified', time());
            $job->update();
        });
    }

    /**
     * Free the file slot of a job whose file did not reach the AI service, so it can be sent again.
     *
     * @param int $id Module job record id.
     * @return void
     */
    public static function release_file_slot(int $id): void {
        state_claim::run('job_' . $id, function () use ($id): void {
            $job = module_job::get_record(['id' => $id]);
            if ($job && (int)$job->get('files_sent') > 0) {
                $job->set('files_sent', (int)$job->get('files_sent') - 1);
                $job->set('timemodified', time());
                $job->update();
            }
        });
    }
}
