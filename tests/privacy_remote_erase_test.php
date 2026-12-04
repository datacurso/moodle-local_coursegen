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

namespace local_coursegen;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use local_coursegen\local\api_client_factory;
use local_coursegen\local\service\remote_data_service;
use local_coursegen\privacy\provider;
use local_coursegen\task\erase_remote_data;

/**
 * Every deletion of the plugin erases at the course service the same threads (Mindfree, LCG-PRIV-001).
 *
 * A deleted person is erased with the user scope plus their named threads; a deleted course, or
 * a Privacy API deletion in a course, names its threads under the user who opened each one.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\task\erase_remote_data
 * @covers     \local_coursegen\local\service\user_data_eraser
 * @covers     \local_coursegen\privacy\provider
 * @covers     \local_coursegen\observer
 */
final class privacy_remote_erase_test extends \advanced_testcase {
    use \local_coursegen\tests\course_service_double_trait;

    /** @var int First course of the tests. */
    private int $courseid;

    /** @var int Second course of the tests. */
    private int $othercourseid;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $client = $this->course_service_double();
        api_client_factory::set_test_client($client);
        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $this->courseid = (int)$course->id;
        $this->othercourseid = (int)$othercourse->id;
    }

    #[\Override]
    protected function tearDown(): void {
        api_client_factory::set_test_client(null);
        parent::tearDown();
    }

    /**
     * Create a user who opened the given threads: sessions in the first course, jobs in the second.
     *
     * @param string[] $sessions Planning session ids.
     * @param string[] $jobs Module job ids.
     * @return \stdClass The user.
     */
    private function user_with_threads(array $sessions, array $jobs = []): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        foreach ($sessions as $threadid) {
            $DB->insert_record('local_coursegen_course_sessions', (object)[
                'courseid' => $this->courseid, 'userid' => $user->id, 'session_id' => $threadid,
                'status' => 1, 'timecreated' => 1, 'timemodified' => 1,
            ]);
        }
        foreach ($jobs as $threadid) {
            $DB->insert_record('local_coursegen_module_jobs', (object)[
                'courseid' => $this->othercourseid, 'userid' => $user->id, 'job_id' => $threadid,
                'generate_images' => 0, 'timecreated' => 1, 'timemodified' => 1,
            ]);
        }
        return $user;
    }

    /**
     * Run the queued erasures and return the erase requests, reduced for comparison.
     *
     * @return array[]
     */
    private function run_erasures(): array {
        ob_start();
        $this->runAdhocTasks(erase_remote_data::class);
        ob_end_clean();
        $payloads = $this->payloads_to(remote_data_service::ERASE_PATH);
        return array_map([$this, 'erase_scope'], $payloads);
    }

    /**
     * Deleting a user erases everything of them at the service, and names their threads.
     */
    public function test_deleting_a_user_erases_them_at_the_service(): void {
        $user = $this->user_with_threads(['session-a'], ['job-a']);
        $this->user_with_threads(['session-other']);

        delete_user($user);
        $erasures = $this->run_erasures();

        $userid = (string)$user->id;
        $this->assertSame([
            ['userid' => $userid, 'scope' => 'user', 'thread_ids' => []],
            ['userid' => $userid, 'scope' => 'threads', 'thread_ids' => ['job-a', 'session-a']],
        ], $erasures);
    }

    /**
     * A user without threads in the plugin is still erased at the service with the user scope.
     */
    public function test_deleting_a_user_without_threads_uses_the_user_scope(): void {
        $user = $this->getDataGenerator()->create_user();

        delete_user($user);
        $erasures = $this->run_erasures();

        $this->assertSame([['userid' => (string)$user->id, 'scope' => 'user', 'thread_ids' => []]], $erasures);
    }

    /**
     * Deleting a course names its threads under the user who opened each one.
     */
    public function test_deleting_a_course_erases_its_threads_by_owner(): void {
        $usera = $this->user_with_threads(['session-a1', 'session-a2']);
        $userb = $this->user_with_threads(['session-b']);

        $course = get_course($this->courseid);
        delete_course($course, false);
        $erasures = $this->run_erasures();

        $this->assertSame([
            ['userid' => (string)$usera->id, 'scope' => 'threads', 'thread_ids' => ['session-a1', 'session-a2']],
            ['userid' => (string)$userb->id, 'scope' => 'threads', 'thread_ids' => ['session-b']],
        ], $erasures);
    }

    /**
     * Nothing is asked of the service for a course in which the plugin opened no thread.
     */
    public function test_a_course_without_threads_asks_nothing(): void {
        $this->user_with_threads([], ['job-in-the-other-course']);

        $course = get_course($this->courseid);
        delete_course($course, false);

        $queued = \core\task\manager::get_adhoc_tasks(erase_remote_data::class);
        $this->assertSame([], $queued);
        $erasures = $this->run_erasures();
        $this->assertSame([], $erasures);
    }

    /**
     * A Privacy API deletion of a course context names its threads by owner, and only its threads.
     */
    public function test_privacy_deletion_of_a_course_erases_its_threads(): void {
        $user = $this->user_with_threads(['session-a'], ['job-in-the-other-course']);

        $context = \context_course::instance($this->courseid);
        provider::delete_data_for_all_users_in_context($context);
        $erasures = $this->run_erasures();

        $this->assertSame([['userid' => (string)$user->id, 'scope' => 'threads', 'thread_ids' => ['session-a']]], $erasures);
    }

    /**
     * A Privacy API deletion for some users of a course erases only their threads there.
     */
    public function test_privacy_deletion_for_users_in_a_course_erases_only_theirs(): void {
        $usera = $this->user_with_threads(['session-a']);
        $userb = $this->user_with_threads(['session-b']);
        $this->user_with_threads(['session-kept']);

        $context = \context_course::instance($this->courseid);
        provider::delete_data_for_user(new approved_contextlist($usera, 'local_coursegen', [$context->id]));
        provider::delete_data_for_users(new approved_userlist($context, 'local_coursegen', [(int)$userb->id]));
        $erasures = $this->run_erasures();

        $this->assertSame([
            ['userid' => (string)$usera->id, 'scope' => 'threads', 'thread_ids' => ['session-a']],
            ['userid' => (string)$userb->id, 'scope' => 'threads', 'thread_ids' => ['session-b']],
        ], $erasures);
    }
}
