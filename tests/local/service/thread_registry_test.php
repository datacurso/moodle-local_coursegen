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

/**
 * The thread ids of the plugin are found with the user who opened each one.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\local\service\thread_registry
 */
final class thread_registry_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Store a planning session.
     *
     * @param int $userid
     * @param int $courseid
     * @param string $threadid
     */
    private function session(int $userid, int $courseid, string $threadid): void {
        global $DB;
        $DB->insert_record('local_coursegen_course_sessions', (object)[
            'courseid' => $courseid,
            'userid' => $userid,
            'session_id' => $threadid,
            'status' => 1,
            'timecreated' => 1,
            'timemodified' => 1,
        ]);
    }

    /**
     * Store a module generation job.
     *
     * @param int $userid
     * @param int $courseid
     * @param string $threadid
     */
    private function job(int $userid, int $courseid, string $threadid): void {
        global $DB;
        $DB->insert_record('local_coursegen_module_jobs', (object)[
            'courseid' => $courseid,
            'userid' => $userid,
            'job_id' => $threadid,
            'generate_images' => 0,
            'timecreated' => 1,
            'timemodified' => 1,
        ]);
    }

    /**
     * Sessions and jobs of a course are grouped by the user who opened them.
     */
    public function test_threads_of_a_course_are_grouped_by_owner(): void {
        $this->session(5, 10, 'session-a');
        $this->job(5, 10, 'job-a');
        $this->job(7, 10, 'job-b');
        $this->session(7, 11, 'session-other-course');

        $byuser = thread_registry::thread_ids_by_user(['courseid' => 10]);

        $this->assertSame([5 => ['session-a', 'job-a'], 7 => ['job-b']], $byuser);
    }

    /**
     * The conditions narrow the threads to one user of one course.
     */
    public function test_conditions_narrow_the_threads(): void {
        $this->session(5, 10, 'session-a');
        $this->session(5, 11, 'session-b');
        $this->session(7, 10, 'session-c');

        $byuser = thread_registry::thread_ids_by_user(['courseid' => 10, 'userid' => 5]);

        $this->assertSame([5 => ['session-a']], $byuser);
    }

    /**
     * A thread listed twice is named once, and rows without a thread id are left out.
     */
    public function test_duplicate_and_empty_thread_ids_are_left_out(): void {
        $this->session(5, 10, 'same');
        $this->job(5, 10, 'same');
        $this->job(9, 10, '');

        $byuser = thread_registry::thread_ids_by_user(['courseid' => 10]);
        $ids = thread_registry::thread_ids(['courseid' => 10]);

        $this->assertSame([5 => ['same']], $byuser);
        $this->assertSame(['same'], $ids);
    }

    /**
     * Without rows there is nothing to name.
     */
    public function test_no_threads(): void {
        $byuser = thread_registry::thread_ids_by_user(['courseid' => 10]);
        $ids = thread_registry::thread_ids(['userid' => 5]);

        $this->assertSame([], $byuser);
        $this->assertSame([], $ids);
    }

    /**
     * The thread ids of a person, from every course, in a flat list.
     */
    public function test_thread_ids_of_a_person(): void {
        $this->session(5, 10, 'session-a');
        $this->job(5, 11, 'job-a');
        $this->session(7, 10, 'session-b');

        $ids = thread_registry::thread_ids(['userid' => 5]);

        $this->assertSame(['session-a', 'job-a'], $ids);
    }

    /**
     * Without conditions every thread of the site is found.
     */
    public function test_without_conditions_every_thread_is_found(): void {
        $this->session(5, 10, 'session-a');
        $this->job(7, 11, 'job-b');

        $byuser = thread_registry::thread_ids_by_user([]);

        $this->assertSame([5 => ['session-a'], 7 => ['job-b']], $byuser);
    }
}
