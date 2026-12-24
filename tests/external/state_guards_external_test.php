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

use aiprovider_datacurso\httpclient\ai_course_api;
use context_user;
use local_coursegen\local\api_client_factory;
use local_coursegen\local\models\course_session;
use local_coursegen\local\models\module_job;
use local_coursegen\local\service\ai_course_api_service;
use local_coursegen\local\service\course_import_service;
use local_coursegen\local\service\course_session_service;
use local_coursegen\local\service\module_job_service;
use local_coursegen\local\source_file_policy;
use local_coursegen\task\import_generated_course_task;
use local_coursegen\testable_create_course;
use local_coursegen\testable_create_mod;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/coursegen/tests/fixtures/aiprovider_datacurso_stub.php');

/**
 * Tests that a planning session or a module job that can no longer be continued sends nothing
 * to the AI service and changes nothing.
 *
 * Mindfree LCG-SEC-009, LCG-SEC-010, LCG-SEC-011, LCG-SEC-012, LCG-SEC-015 and LCG-SEC-016. Every
 * refusal is checked with a mocked AI client that expects no call. The external classes load
 * lib/externallib.php, which requires each test to run in an isolated process.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\external\create_course
 * @covers     \local_coursegen\external\create_mod
 * @covers     \local_coursegen\external\activity_feedback
 * @covers     \local_coursegen\external\activity_file_upload
 * @covers     \local_coursegen\external\activity_filepicker_init
 * @covers     \local_coursegen\external\course_planning_feedback
 * @covers     \local_coursegen\external\regenerate_detailed_item
 * @covers     \local_coursegen\external\courseai_syllabus_upload
 * @covers     \local_coursegen\task\import_generated_course_task
 *
 * @runTestsInSeparateProcesses
 */
final class state_guards_external_test extends \advanced_testcase {
    /**
     * Load the fixtures and skip when the Datacurso AI provider is not installed.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        require_once(__DIR__ . '/../fixtures/testable_create_course.php');
        require_once(__DIR__ . '/../fixtures/testable_create_mod.php');
        // The CI pipeline does not install declared dependencies: without the Datacurso AI provider
        // these tests cannot run.
        if (!class_exists(\aiprovider_datacurso\local\plugin_settings::class)) {
            $this->markTestSkipped('aiprovider_datacurso is not installed.');
        }
        // Any accidental real API call must fail fast instead of reaching the network.
        \local_coursegen\local\tenant_config::set(
            'datacurso_service_url',
            'https://invalid.invalid',
            \local_coursegen\local\tenancy::get_tenant_id()
        );
        $this->setAdminUser();
    }

    /**
     * Drop the injected doubles between tests.
     */
    protected function tearDown(): void {
        testable_create_course::$mockservice = null;
        testable_create_course::$importserviceclass = null;
        testable_create_mod::$mockservice = null;
        api_client_factory::set_test_client(null);
        parent::tearDown();
    }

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
            'coursedata' => json_encode(['fullname' => 'Planned', 'local_coursegen_generate_subsections' => 0]),
        ]);
        $session->create();
        return $session;
    }

    /**
     * A module job of the admin in a new course.
     *
     * @param string|null $status Job status.
     * @return array{0: \stdClass, 1: module_job} The course and the job.
     */
    private function create_job(?string $status): array {
        $course = $this->getDataGenerator()->create_course();
        $job = module_job_service::create_job(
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
        return [$course, $job];
    }

    /**
     * Inject an AI client that must receive exactly the given number of calls.
     *
     * PHPUnit checks the expectation when the test ends.
     *
     * @param string $method Client method the endpoint uses: request or upload_file.
     * @param int $calls Expected calls; any call to the other method fails the test.
     * @return void
     */
    private function expect_client_calls(string $method, int $calls): void {
        $client = $this->getMockBuilder(ai_course_api::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['request', 'upload_file'])
            ->getMock();
        $client->expects($this->exactly($calls))->method($method)->willReturn(['ok' => true]);
        $other = $method === 'request' ? 'upload_file' : 'request';
        $client->expects($this->never())->method($other);
        api_client_factory::set_test_client($client);
    }

    /**
     * Inject a create_course API service whose result must never be fetched.
     *
     * @return void
     */
    private function forbid_course_result(): void {
        $service = $this->getMockBuilder(ai_course_api_service::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_course_result'])
            ->getMock();
        $service->expects($this->never())->method('get_course_result');
        testable_create_course::$mockservice = $service;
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
     * Put a file in a new draft area of the admin.
     *
     * @param string $filename File name.
     * @param string $content File content.
     * @return int Draft item id.
     */
    private function create_draft_file(string $filename, string $content): int {
        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => context_user::instance((int)get_admin()->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
        return $draftitemid;
    }

    /**
     * A small valid PDF.
     *
     * @return string
     */
    private function pdf(): string {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    /**
     * LCG-SEC-010: a second creation on a created session is refused and creates no course.
     */
    public function test_create_course_refuses_a_created_session(): void {
        global $DB;
        $session = $this->create_session(course_session::STATUS_CREATED);
        $this->forbid_course_result();
        $courses = $DB->count_records('course');

        $this->assert_refused('error_session_not_open', fn() => testable_create_course::execute((int)$session->get('id')));

        $this->assertSame($courses, $DB->count_records('course'));
        $this->assertSame(course_session::STATUS_CREATED, (int)(new course_session($session->get('id')))->get('status'));
    }

    /**
     * LCG-SEC-010: a session another request is creating is refused.
     */
    public function test_create_course_refuses_a_session_being_created(): void {
        global $DB;
        $session = $this->create_session(course_session::STATUS_PENDING);
        // Another request claimed it first.
        course_session_service::claim_for_creation((int)$session->get('id'));
        $this->forbid_course_result();
        $courses = $DB->count_records('course');

        $this->assert_refused('error_session_not_open', fn() => testable_create_course::execute((int)$session->get('id')));

        $this->assertSame($courses, $DB->count_records('course'));
    }

    /**
     * LCG-SEC-010: of two creations on the same session, only the first creates a course.
     */
    public function test_create_course_twice_creates_one_course(): void {
        global $DB;
        $category = $this->getDataGenerator()->create_category();
        $session = course_session_service::create_from_form_data(
            (object)['fullname' => 'Planned'],
            (int)get_admin()->id,
            'thread-once'
        );
        $service = $this->getMockBuilder(ai_course_api_service::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_course_result'])
            ->getMock();
        $service->expects($this->once())->method('get_course_result')->willReturn([
            'result' => ['course_configuration' => [
                'fullname' => 'AI course',
                'shortname' => 'aionce',
                'category' => (int)$category->id,
            ]],
        ]);
        testable_create_course::$mockservice = $service;

        $first = testable_create_course::execute((int)$session->get('id'));
        $this->resetDebugging();
        $this->assertTrue($first['success'], $first['message']);
        $this->assert_refused('error_session_not_open', fn() => testable_create_course::execute((int)$session->get('id')));

        $this->assertSame(1, $DB->count_records_select('course', $DB->sql_like('shortname', ':s'), ['s' => 'aionce%']));
    }

    /**
     * A creation that stops before it starts gives the session back, so the user can retry.
     */
    public function test_create_course_gives_the_session_back_when_the_result_cannot_be_fetched(): void {
        $session = $this->create_session(course_session::STATUS_PENDING);
        $service = $this->getMockBuilder(ai_course_api_service::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_course_result'])
            ->getMock();
        $service->method('get_course_result')->willThrowException(new \moodle_exception('error_api_response', 'local_coursegen'));
        testable_create_course::$mockservice = $service;

        $this->assert_refused('error_api_response', fn() => testable_create_course::execute((int)$session->get('id')));

        $this->assertSame(course_session::STATUS_PENDING, (int)(new course_session($session->get('id')))->get('status'));
    }

    /**
     * LCG-SEC-011: a second call in import mode creates no staging course and queues no import.
     */
    public function test_import_mode_on_a_queued_session_queues_nothing(): void {
        global $DB;
        \local_coursegen\local\tenant_config::set('enableimportexisting', 1, \local_coursegen\local\tenancy::get_tenant_id());
        $target = $this->getDataGenerator()->create_course();
        $session = $this->create_session(course_session::STATUS_CREATED);
        course_import_service::mark_queued((int)$session->get('id'), 999, (int)$target->id);
        $this->forbid_course_result();
        $courses = $DB->count_records('course');

        $this->assert_refused(
            'error_session_not_open',
            fn() => testable_create_course::execute((int)$session->get('id'), '', '', 0, 'import', (int)$target->id)
        );

        $this->assertSame($courses, $DB->count_records('course'));
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(import_generated_course_task::class));
    }

    /**
     * LCG-SEC-011: a task whose session no longer waits for its import changes nothing, not even the session.
     */
    public function test_import_task_for_a_session_not_waiting_changes_nothing(): void {
        global $DB;
        \local_coursegen\local\tenant_config::set('enableimportexisting', 1, \local_coursegen\local\tenancy::get_tenant_id());
        $target = $this->getDataGenerator()->create_course(['shortname' => 'KEEP']);
        $staging = $this->getDataGenerator()->create_course();
        $session = $this->create_session(course_session::STATUS_CREATED);
        $coursedata = json_decode((string)$session->get('coursedata'), true);
        $coursedata['import'] = [
            'state' => course_import_service::STATE_DONE,
            'targetcourseid' => (int)$target->id,
            'stagingcourseid' => (int)$staging->id,
        ];
        $session->set('coursedata', json_encode($coursedata));
        $session->update();
        $before = $DB->get_record('local_coursegen_course_sessions', ['id' => $session->get('id')]);
        $courses = $DB->count_records('course');

        $task = new import_generated_course_task();
        $task->set_custom_data([
            'sessionid' => (int)$session->get('id'),
            'stagingcourseid' => (int)$staging->id,
            'targetcourseid' => (int)$target->id,
        ]);
        $task->set_userid((int)get_admin()->id);
        ob_start();
        $task->execute();
        $output = ob_get_clean();

        $this->assertStringContainsString('not waiting for this import', $output);
        $this->assertEquals($before, $DB->get_record('local_coursegen_course_sessions', ['id' => $session->get('id')]));
        $this->assertSame($courses, $DB->count_records('course'));
        $this->assertSame('KEEP', $DB->get_field('course', 'shortname', ['id' => $target->id]));
    }

    /**
     * LCG-SEC-016: planning feedback on a closed session is refused and the stored data stays.
     */
    public function test_planning_feedback_refuses_closed_sessions(): void {
        $this->expect_client_calls('request', 0);
        foreach ([course_session::STATUS_CREATING, course_session::STATUS_CREATED, course_session::STATUS_IMPORTING] as $status) {
            $session = $this->create_session($status);
            $coursedata = (string)$session->get('coursedata');

            $this->assert_refused(
                'error_session_not_open',
                fn() => course_planning_feedback::execute((int)$session->get('id'), ['action' => 'enable_subsections'])
            );

            $this->assertSame($coursedata, (string)(new course_session($session->get('id')))->get('coursedata'));
        }
    }

    /**
     * LCG-SEC-016: planning feedback on a pending or failed session still reaches the service.
     */
    public function test_planning_feedback_works_on_open_sessions(): void {
        $this->expect_client_calls('request', 2);
        foreach ([course_session::STATUS_PENDING, course_session::STATUS_FAILED] as $status) {
            $session = $this->create_session($status);
            $result = course_planning_feedback::execute(
                (int)$session->get('id'),
                ['action' => 'feedback', 'instruction' => 'Shorter']
            );
            $this->assertTrue($result['success']);
        }
        $this->resetDebugging();
    }

    /**
     * LCG-SEC-016: regenerating an item of a created session is refused.
     */
    public function test_regenerate_item_refuses_a_created_session(): void {
        $this->expect_client_calls('request', 0);
        $session = $this->create_session(course_session::STATUS_CREATED);

        $this->assert_refused(
            'error_session_not_open',
            fn() => regenerate_detailed_item::execute((int)$session->get('id'), 'section', 0, -1, 'Shorter')
        );
    }

    /**
     * LCG-SEC-016: a syllabus for a created session is refused before it is stored or sent.
     */
    public function test_syllabus_upload_refuses_a_created_session(): void {
        $this->expect_client_calls('upload_file', 0);
        $session = $this->create_session(course_session::STATUS_CREATED);
        $draftitemid = $this->create_draft_file('syllabus.pdf', $this->pdf());

        $result = courseai_syllabus_upload::execute((int)$session->get('id'), $draftitemid);

        $this->assertFalse($result['success']);
        $this->assertSame(get_string('error_session_not_open', 'local_coursegen'), $result['message']);
    }

    /**
     * LCG-SEC-015: activity feedback on a consumed job is refused before the service is called.
     */
    public function test_activity_feedback_refuses_a_consumed_job(): void {
        $this->expect_client_calls('request', 0);
        [$course, $job] = $this->create_job(module_job_service::STATUS_CONSUMED);

        $this->assert_refused(
            'error_job_already_used',
            fn() => activity_feedback::execute((int)$course->id, (string)$job->get('job_id'), 'adjust', 'Shorter')
        );
    }

    /**
     * LCG-SEC-015: activity feedback on an open job still reaches the service.
     */
    public function test_activity_feedback_works_on_an_open_job(): void {
        $this->expect_client_calls('request', 1);
        [$course, $job] = $this->create_job('completed');

        $result = activity_feedback::execute((int)$course->id, (string)$job->get('job_id'), 'adjust', 'Shorter');
        $this->resetDebugging();

        $this->assertTrue($result['success']);
    }

    /**
     * LCG-SEC-009: a job being applied by another request, or already consumed, creates no module.
     */
    public function test_create_mod_refuses_a_job_being_applied_or_consumed(): void {
        global $DB;
        $service = $this->getMockBuilder(ai_course_api_service::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_activity_result'])
            ->getMock();
        $service->expects($this->never())->method('get_activity_result');
        testable_create_mod::$mockservice = $service;

        foreach ([module_job_service::STATUS_APPLYING, module_job_service::STATUS_CONSUMED] as $status) {
            [$course, $job] = $this->create_job($status);
            $modules = $DB->count_records('course_modules', ['course' => $course->id]);

            $this->assert_refused(
                'error_job_already_used',
                fn() => testable_create_mod::execute((int)$course->id, 1, (string)$job->get('job_id'))
            );
            // The parameters of create_mod raise a debugging notice of their own.
            $this->resetDebugging();

            $this->assertSame($modules, $DB->count_records('course_modules', ['course' => $course->id]));
        }
    }

    /**
     * LCG-SEC-009: a job whose result could not be applied is given back, so the user can retry.
     */
    public function test_create_mod_gives_the_job_back_when_the_result_cannot_be_applied(): void {
        [$course, $job] = $this->create_job('completed');
        $service = $this->getMockBuilder(ai_course_api_service::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_activity_result'])
            ->getMock();
        $service->method('get_activity_result')->willThrowException(new \RuntimeException('service down'));
        testable_create_mod::$mockservice = $service;

        $result = testable_create_mod::execute((int)$course->id, 1, (string)$job->get('job_id'));
        $this->resetDebugging();

        $this->assertFalse($result['ok']);
        $this->assertSame('completed', (new module_job((int)$job->get('id')))->get('status'));
    }

    /**
     * LCG-SEC-012: a file over the size limit is refused before it is sent.
     */
    public function test_activity_file_upload_refuses_a_file_too_large(): void {
        $this->expect_client_calls('upload_file', 0);
        [$course, $job] = $this->create_job('completed');
        $draftitemid = $this->create_draft_file('notes.txt', str_repeat('A', source_file_policy::MAX_BYTES + 1));

        $this->assert_refused(
            'error_activity_file_too_large',
            fn() => activity_file_upload::execute((int)$course->id, (string)$job->get('job_id'), $draftitemid)
        );
        $this->assertSame(0, (int)(new module_job((int)$job->get('id')))->get('files_sent'));
    }

    /**
     * LCG-SEC-012: an extension that is not allowed, or content that does not match it, is refused.
     */
    public function test_activity_file_upload_refuses_a_file_of_another_type(): void {
        $this->expect_client_calls('upload_file', 0);
        [$course, $job] = $this->create_job('completed');
        $files = [
            'payload.exe' => "MZ\x90\x00binary",
            'fake.pdf' => 'Not a PDF at all.',
            'binary.txt' => "text\0with a NUL byte",
        ];
        foreach ($files as $filename => $content) {
            $draftitemid = $this->create_draft_file($filename, $content);
            $this->assert_refused(
                'error_activity_file_invalid_type',
                fn() => activity_file_upload::execute((int)$course->id, (string)$job->get('job_id'), $draftitemid)
            );
        }
    }

    /**
     * LCG-SEC-012: a job sends one valid file; a second one is refused.
     */
    public function test_activity_file_upload_sends_one_file_per_job(): void {
        $this->expect_client_calls('upload_file', 1);
        [$course, $job] = $this->create_job('completed');

        $first = activity_file_upload::execute(
            (int)$course->id,
            (string)$job->get('job_id'),
            $this->create_draft_file('notes.pdf', $this->pdf())
        );
        $this->assertTrue($first['success']);

        $this->assert_refused(
            'error_activity_file_limit',
            fn() => activity_file_upload::execute(
                (int)$course->id,
                (string)$job->get('job_id'),
                $this->create_draft_file('more.txt', 'More notes.')
            )
        );
    }

    /**
     * LCG-SEC-012 and LCG-SEC-015: a consumed job takes no file.
     */
    public function test_activity_file_upload_refuses_a_consumed_job(): void {
        $this->expect_client_calls('upload_file', 0);
        [$course, $job] = $this->create_job(module_job_service::STATUS_CONSUMED);

        $this->assert_refused(
            'error_job_already_used',
            fn() => activity_file_upload::execute(
                (int)$course->id,
                (string)$job->get('job_id'),
                $this->create_draft_file('notes.pdf', $this->pdf())
            )
        );
    }

    /**
     * LCG-SEC-012: the filepicker shows the file types the server accepts.
     */
    public function test_activity_filepicker_advertises_the_accepted_types(): void {
        $course = $this->getDataGenerator()->create_course();

        $result = activity_filepicker_init::execute((int)$course->id);
        $options = json_decode($result['options'], true);

        $this->assertEqualsCanonicalizing(source_file_policy::accepted_filepicker_types(), $options['accepted_types']);
    }
}
