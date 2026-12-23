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

namespace local_coursegen\local;

use local_coursegen\local\models\course_session;
use local_coursegen\local\models\module_job;
use local_coursegen\local\service\course_import_service;
use local_coursegen\local\service\course_session_service;
use local_coursegen\local\service\create_course_service;
use local_coursegen\local\service\create_mod_service;
use local_coursegen\local\service\module_job_service;

/**
 * Tests for the claims that make a planning session or a module job single-use.
 *
 * Mindfree LCG-SEC-009, LCG-SEC-010, LCG-SEC-011, LCG-SEC-012, LCG-SEC-015 and LCG-SEC-016.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\state_claim
 * @covers     \local_coursegen\local\service\course_session_service
 * @covers     \local_coursegen\local\service\module_job_service
 * @covers     \local_coursegen\local\service\course_import_service
 */
final class state_claim_test extends \advanced_testcase {
    /**
     * A planning session of the admin in the given status.
     *
     * @param int $status Session status.
     * @return course_session
     */
    private function create_session(int $status): course_session {
        $session = new course_session(0, (object) [
            'userid' => (int)get_admin()->id,
            'session_id' => 'thread-' . random_string(8),
            'status' => $status,
            'coursedata' => json_encode(['fullname' => 'Planned']),
        ]);
        $session->create();
        return $session;
    }

    /**
     * A module job of the admin in the given status.
     *
     * @param string|null $status Job status.
     * @return module_job
     */
    private function create_job(?string $status): module_job {
        $course = $this->getDataGenerator()->create_course();
        return module_job_service::create_job(
            (int)$course->id,
            (int)get_admin()->id,
            'job-' . random_string(8),
            0,
            null,
            null,
            1,
            null,
            $status
        );
    }

    /**
     * The status a session has in the database.
     *
     * @param course_session $session Session.
     * @return int
     */
    private function status_of(course_session $session): int {
        return (int)(new course_session((int)$session->get('id')))->get('status');
    }

    /**
     * Assert that a callback is refused with the given error code.
     *
     * @param string $errorcode Expected error code.
     * @param callable $callback Code that must be refused.
     * @return void
     */
    private function assert_refused(string $errorcode, callable $callback): void {
        try {
            $callback();
            $this->fail("Expected the refusal {$errorcode}.");
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
    }

    /**
     * Only pending and failed sessions are open.
     */
    public function test_only_pending_and_failed_sessions_are_open(): void {
        $this->resetAfterTest();

        $expected = [
            course_session::STATUS_PENDING => true,
            course_session::STATUS_CREATING => false,
            course_session::STATUS_CREATED => false,
            course_session::STATUS_FAILED => true,
            course_session::STATUS_IMPORTING => false,
        ];
        foreach ($expected as $status => $open) {
            $session = $this->create_session($status);
            $this->assertSame($open, course_session_service::is_open($session), "Status {$status}");
        }
    }

    /**
     * A session is claimed once: the second claim is refused and leaves it creating.
     */
    public function test_session_is_claimed_once(): void {
        $this->resetAfterTest();
        $session = $this->create_session(course_session::STATUS_PENDING);
        $id = (int)$session->get('id');

        $previous = course_session_service::claim_for_creation($id);

        $this->assertSame(course_session::STATUS_PENDING, $previous);
        $this->assertSame(course_session::STATUS_CREATING, $this->status_of($session));
        $this->assert_refused('error_session_not_open', fn() => course_session_service::claim_for_creation($id));
        $this->assertSame(course_session::STATUS_CREATING, $this->status_of($session));
    }

    /**
     * A created, creating or importing session cannot be claimed.
     */
    public function test_closed_sessions_cannot_be_claimed(): void {
        $this->resetAfterTest();
        $closed = [course_session::STATUS_CREATING, course_session::STATUS_CREATED, course_session::STATUS_IMPORTING];
        foreach ($closed as $status) {
            $session = $this->create_session($status);
            $this->assert_refused(
                'error_session_not_open',
                fn() => course_session_service::claim_for_creation((int)$session->get('id'))
            );
            $this->assertSame($status, $this->status_of($session));
        }
    }

    /**
     * A failed session can be claimed again, so the user may retry.
     */
    public function test_failed_session_can_be_claimed_again(): void {
        $this->resetAfterTest();
        $session = $this->create_session(course_session::STATUS_FAILED);

        $previous = course_session_service::claim_for_creation((int)$session->get('id'));

        $this->assertSame(course_session::STATUS_FAILED, $previous);
        $this->assertSame(course_session::STATUS_CREATING, $this->status_of($session));
    }

    /**
     * Releasing a claim gives the session its status back, unless the creation recorded its outcome.
     */
    public function test_release_only_puts_back_a_session_still_creating(): void {
        $this->resetAfterTest();
        $session = $this->create_session(course_session::STATUS_PENDING);
        $id = (int)$session->get('id');

        $previous = course_session_service::claim_for_creation($id);
        course_session_service::release_claim($id, $previous);
        $this->assertSame(course_session::STATUS_PENDING, $this->status_of($session));

        course_session_service::claim_for_creation($id);
        course_session_service::update_status($id, course_session::STATUS_CREATED);
        course_session_service::release_claim($id, $previous);
        $this->assertSame(course_session::STATUS_CREATED, $this->status_of($session));
    }

    /**
     * A job is claimed once to apply its result; a consumed job cannot be claimed.
     */
    public function test_job_is_claimed_once(): void {
        $this->resetAfterTest();
        $job = $this->create_job('completed');
        $id = (int)$job->get('id');

        $previous = module_job_service::claim_for_apply($id);

        $this->assertSame('completed', $previous);
        $this->assertSame(module_job_service::STATUS_APPLYING, (new module_job($id))->get('status'));
        $this->assert_refused('error_job_already_used', fn() => module_job_service::claim_for_apply($id));

        module_job_service::update_status($id, module_job_service::STATUS_CONSUMED);
        $this->assert_refused('error_job_already_used', fn() => module_job_service::claim_for_apply($id));
    }

    /**
     * Releasing a job claim puts back its status, even an empty one, but never reopens a consumed job.
     */
    public function test_release_only_puts_back_a_job_being_applied(): void {
        $this->resetAfterTest();
        $job = $this->create_job(null);
        $id = (int)$job->get('id');

        $previous = module_job_service::claim_for_apply($id);
        module_job_service::release_claim($id, $previous);
        $this->assertNull((new module_job($id))->get('status'));
        $this->assertTrue(module_job_service::is_open(new module_job($id)));

        module_job_service::claim_for_apply($id);
        module_job_service::update_status($id, module_job_service::STATUS_CONSUMED);
        module_job_service::release_claim($id, $previous);
        $this->assertSame(module_job_service::STATUS_CONSUMED, (new module_job($id))->get('status'));
    }

    /**
     * A job sends one file; a failed send frees the slot again; a consumed job sends none.
     */
    public function test_job_sends_one_file(): void {
        $this->resetAfterTest();
        $job = $this->create_job('completed');
        $id = (int)$job->get('id');

        module_job_service::claim_file_slot($id);
        $this->assert_refused('error_activity_file_limit', fn() => module_job_service::claim_file_slot($id));

        module_job_service::release_file_slot($id);
        module_job_service::claim_file_slot($id);
        $this->assertSame(1, (int)(new module_job($id))->get('files_sent'));

        $consumed = $this->create_job(module_job_service::STATUS_CONSUMED);
        $this->assert_refused(
            'error_job_already_used',
            fn() => module_job_service::claim_file_slot((int)$consumed->get('id'))
        );
        $this->assertSame(0, (int)(new module_job((int)$consumed->get('id')))->get('files_sent'));
    }

    /**
     * Move the last change of a record into the past, as if its request had died long ago.
     *
     * @param string $table Table name.
     * @param int $id Record id.
     * @param int $age Seconds ago.
     * @return void
     */
    private function age_record(string $table, int $id, int $age): void {
        global $DB;
        $DB->set_field($table, 'timemodified', time() - $age, ['id' => $id]);
    }

    /**
     * A job claim left half-way by a dead request is recovered after the timeout, once.
     */
    public function test_job_claim_left_by_a_dead_request_is_recovered(): void {
        $this->resetAfterTest();
        $job = $this->create_job('completed');
        $id = (int)$job->get('id');
        // The request claims the job and dies: it neither consumes nor releases it.
        module_job_service::claim_for_apply($id);
        $this->age_record(module_job::TABLE, $id, HOURSECS + 1);

        $found = module_job_service::get_user_job(
            (string)$job->get('job_id'),
            (int)$job->get('courseid'),
            (int)$job->get('userid')
        );

        $this->assertTrue(module_job_service::is_open($found));
        $this->assertNull(module_job_service::claim_for_apply($id));
        $this->assert_refused('error_job_already_used', fn() => module_job_service::claim_for_apply($id));
    }

    /**
     * A job claim still within the timeout may belong to a running request: it is left alone.
     */
    public function test_recent_job_claim_is_not_recovered(): void {
        $this->resetAfterTest();
        $job = $this->create_job('completed');
        $id = (int)$job->get('id');
        module_job_service::claim_for_apply($id);
        $this->age_record(module_job::TABLE, $id, HOURSECS - MINSECS);

        $found = module_job_service::get_user_job(
            (string)$job->get('job_id'),
            (int)$job->get('courseid'),
            (int)$job->get('userid')
        );

        $this->assertSame(module_job_service::STATUS_APPLYING, $found->get('status'));
        $this->assert_refused('error_job_already_used', fn() => module_job_service::claim_for_apply($id));
    }

    /**
     * A consumed job is never recovered, however old it is.
     */
    public function test_old_consumed_job_is_not_recovered(): void {
        $this->resetAfterTest();
        $job = $this->create_job(module_job_service::STATUS_CONSUMED);
        $id = (int)$job->get('id');
        $this->age_record(module_job::TABLE, $id, WEEKSECS);

        $found = module_job_service::get_user_job(
            (string)$job->get('job_id'),
            (int)$job->get('courseid'),
            (int)$job->get('userid')
        );

        $this->assertSame(module_job_service::STATUS_CONSUMED, $found->get('status'));
    }

    /**
     * A creation claim left half-way by a dead request is recovered as failed, so it can be retried once.
     */
    public function test_session_claim_left_by_a_dead_request_is_recovered(): void {
        $this->resetAfterTest();
        $session = $this->create_session(course_session::STATUS_PENDING);
        $id = (int)$session->get('id');
        course_session_service::claim_for_creation($id);
        $this->age_record(course_session::TABLE, $id, HOURSECS + 1);

        $found = course_session_service::get_user_session($id, (int)$session->get('userid'));

        $this->assertSame(course_session::STATUS_FAILED, (int)$found->get('status'));
        $this->assertSame(course_session::STATUS_FAILED, course_session_service::claim_for_creation($id));
        $this->assert_refused('error_session_not_open', fn() => course_session_service::claim_for_creation($id));
    }

    /**
     * A creation claim within the timeout, and an old created or importing session, are left alone.
     */
    public function test_only_an_expired_creation_claim_is_recovered(): void {
        $this->resetAfterTest();
        $cases = [
            [course_session::STATUS_CREATING, HOURSECS - MINSECS],
            [course_session::STATUS_CREATED, WEEKSECS],
            // An interrupted import is rolled back by its own scheduled task.
            [course_session::STATUS_IMPORTING, WEEKSECS],
        ];
        foreach ($cases as [$status, $age]) {
            $session = $this->create_session($status);
            $id = (int)$session->get('id');
            $this->age_record(course_session::TABLE, $id, $age);

            $found = course_session_service::get_user_session($id, (int)$session->get('userid'));

            $this->assertSame($status, (int)$found->get('status'));
        }
    }

    /**
     * Create a page from a fake AI result, running the given step as part of the creation.
     *
     * @param \stdClass $course Course.
     * @param callable $record Step that records the created module.
     * @return void
     */
    private function create_page(\stdClass $course, callable $record): void {
        global $PAGE;
        if ((int)$PAGE->course->id !== (int)$course->id) {
            $PAGE->set_course($course);
        }
        $editor = ['text' => '<p>Page</p>', 'format' => FORMAT_HTML, 'itemid' => 0];
        create_mod_service::create_from_ai_result(['resource_type' => 'page', 'parameters' => [
            'modulename' => 'page', 'name' => 'Page', 'introeditor' => $editor, 'page' => $editor, 'visible' => 1,
            'cmidnumber' => '', 'mod_settings' => [], 'display' => 5, 'printintro' => 0, 'printlastmodified' => 1,
            'popupwidth' => 620, 'popupheight' => 450,
        ]], $course, 1, null, $record);
    }

    /**
     * A module whose record cannot be completed is not kept: the module and the record of it are one step,
     * so a request that stops between them, by an error or by dying, leaves neither.
     */
    public function test_a_module_is_not_kept_without_its_record(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['numsections' => 1]);

        try {
            $this->create_page($course, function (): void {
                throw new \RuntimeException('stopped before the job was consumed');
            });
            $this->fail('The creation should not have finished.');
        } catch (\RuntimeException $e) {
            $this->assertSame('stopped before the job was consumed', $e->getMessage());
        }

        $this->assertFalse($DB->is_transaction_started());
        $this->assertSame(0, $DB->count_records('course_modules', ['course' => $course->id]));
        $this->assertSame(0, $DB->count_records('page', ['course' => $course->id]));
        $this->assertCount(0, get_fast_modinfo($course->id)->get_cms());

        // A record that succeeds keeps the module, and receives its id.
        $recorded = 0;
        $this->create_page($course, function (int $cmid) use (&$recorded): void {
            $recorded = $cmid;
        });
        $this->assertTrue($DB->record_exists('course_modules', ['id' => $recorded, 'course' => $course->id]));
    }

    /**
     * The course of a session is committed together with the record of it in the session.
     */
    public function test_a_course_is_created_and_recorded_as_one_step(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->resetAfterTest();
        $this->setAdminUser();
        $session = $this->create_session(course_session::STATUS_PENDING);
        $intransaction = null;
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\core\event\course_created',
            'callback' => function () use (&$intransaction, $DB): void {
                $intransaction = $DB->is_transaction_started();
            },
        ]]);

        $outcome = create_course_service::create_course($session, []);
        $this->resetDebugging();

        $this->assertTrue($intransaction);
        $stored = new course_session((int)$session->get('id'));
        $data = json_decode($stored->get('coursedata'), true);
        $this->assertSame((int)$outcome['courseid'], $data['createdcourseid']);
    }

    /**
     * A creation that died after its course was recorded is finished with that course, not repeated.
     */
    public function test_dead_creation_with_a_course_is_finished_not_repeated(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $session = $this->create_session(course_session::STATUS_PENDING);
        $id = (int)$session->get('id');
        course_session_service::claim_for_creation($id);
        course_session_service::record_created_course($id, (int)$course->id);
        $this->age_record(course_session::TABLE, $id, HOURSECS + 1);

        $found = course_session_service::get_user_session($id, (int)$session->get('userid'));

        $this->assertSame(course_session::STATUS_CREATED, (int)$found->get('status'));
        $this->assertSame((int)$course->id, (int)$found->get('courseid'));
        $this->assert_refused('error_session_not_open', fn() => course_session_service::claim_for_creation($id));
    }

    /**
     * A course recorded by an earlier attempt does not count for a later claim that died.
     */
    public function test_course_of_an_earlier_attempt_does_not_close_a_later_claim(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $session = $this->create_session(course_session::STATUS_PENDING);
        $id = (int)$session->get('id');
        course_session_service::record_created_course($id, (int)$course->id);
        course_session_service::update_status($id, course_session::STATUS_FAILED);
        course_session_service::claim_for_creation($id);
        $this->age_record(course_session::TABLE, $id, HOURSECS + 1);

        $found = course_session_service::get_user_session($id, (int)$session->get('userid'));

        $this->assertSame(course_session::STATUS_FAILED, (int)$found->get('status'));
    }

    /**
     * A session held by another process is not claimed: the request is refused and nothing changes.
     *
     * The other process is a second, independent database connection, as a second PHP process
     * running the same request would be.
     */
    public function test_session_held_by_another_process_is_not_claimed(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $session = $this->create_session(course_session::STATUS_PENDING);
        $id = (int)$session->get('id');

        $other = \moodle_database::get_driver_instance($CFG->dbtype, $CFG->dblibrary);
        $other->connect($CFG->dbhost, $CFG->dbuser, $CFG->dbpass, $CFG->dbname, $CFG->prefix, $CFG->dboptions);
        $main = $DB;
        $DB = $other;
        try {
            $factory = \core\lock\lock_config::get_lock_factory('local_coursegen_state');
        } finally {
            $DB = $main;
        }
        if ($factory instanceof \core\lock\db_record_lock_factory || $factory instanceof \core\lock\file_lock_factory) {
            $other->dispose();
            $this->markTestSkipped('The lock factory of this site is not held per database connection.');
        }
        $lock = $factory->get_lock('session_' . $id, 0, 60);
        $this->assertNotFalse($lock, 'The other process takes the lock of the session.');

        try {
            $this->assert_refused('error_state_busy', fn() => course_session_service::claim_for_creation($id));
        } finally {
            $lock->release();
            $other->dispose();
        }
        $this->assertSame(course_session::STATUS_PENDING, $this->status_of($session));
    }

    /**
     * An import runs only for a session queued for that exact target and staging course.
     */
    public function test_import_is_queued_only_for_its_own_target_and_staging(): void {
        $this->resetAfterTest();
        $session = $this->create_session(course_session::STATUS_CREATED);
        $id = (int)$session->get('id');

        $this->assertFalse(course_import_service::is_queued_for($id, 10, 20), 'Never queued.');

        course_import_service::mark_queued($id, 10, 20);
        $this->assertTrue(course_import_service::is_queued_for($id, 10, 20));
        $this->assertFalse(course_import_service::is_queued_for($id, 11, 20), 'Another staging course.');
        $this->assertFalse(course_import_service::is_queued_for($id, 10, 21), 'Another target.');

        course_session_service::update_status($id, course_session::STATUS_FAILED);
        $this->assertFalse(course_import_service::is_queued_for($id, 10, 20), 'The session is no longer created.');
    }
}
