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

use aiprovider_datacurso\httpclient\ai_course_api;
use aiprovider_datacurso\local\request_limit_exceeded;
use local_coursegen\external\start_course_planning;
use local_coursegen\local\api_client_factory;
use local_coursegen\local\service\ai_course_api_service;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/aiprovider_datacurso_stub.php');

/**
 * Request limit on flow starts: a refused start shows the limit message with the retry time.
 *
 * The provider counts only the start of a course (/course/init) and of an activity (/activity/init); this plugin
 * must show that refusal as is instead of the generic error. The AI service and the provider are mocked.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\external\start_course_planning
 * @covers     \local_coursegen\external\create_mod_stream
 *
 * @runTestsInSeparateProcesses
 */
final class request_limit_flow_test extends \advanced_testcase {
    /**
     * Skip when the provider version with the request limit is not installed.
     */
    private function require_request_limit(): void {
        if (!class_exists(request_limit_exceeded::class)) {
            $this->markTestSkipped('aiprovider_datacurso with the request limit is not installed.');
        }
    }

    /**
     * Load the testable subclass in the isolated process.
     */
    protected function setUp(): void {
        parent::setUp();
        require_once(__DIR__ . '/fixtures/testable_create_mod_stream.php');
    }

    /**
     * Reset the injected doubles between tests.
     */
    protected function tearDown(): void {
        testable_create_mod_stream::$mockservice = null;
        api_client_factory::set_test_client(null);
        parent::tearDown();
    }

    /**
     * A refused course start returns the limit message with the retry time, not the generic error.
     */
    public function test_refused_course_start_shows_limit_message(): void {
        $this->require_request_limit();
        $this->resetAfterTest();
        $this->setAdminUser();

        $resetat = time() + 3600;
        $client = $this->getMockBuilder(ai_course_api::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['request'])
            ->getMock();
        $client->expects($this->once())->method('request')
            ->with('POST', '/course/init')
            ->willThrowException(new request_limit_exceeded($resetat));
        api_client_factory::set_test_client($client);

        $result = start_course_planning::execute('Create a short course about volcanoes', 'en');

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['sessionid']);
        $this->assertSame('', $result['threadid']);
        $this->assertSame('', $result['streamingurl']);
        $this->assertStringContainsString(userdate($resetat, get_string('strftimetime12', 'langconfig')), $result['message']);
        $this->assertNotSame(get_string('error_starting_course_planning', 'local_coursegen'), $result['message']);
        $this->assertDebuggingNotCalled();
    }

    /**
     * A refused activity start returns the limit message with the retry time and stores no job.
     */
    public function test_refused_activity_start_shows_limit_message(): void {
        global $DB;

        $this->require_request_limit();
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $resetat = time() + 7200;

        $service = $this->getMockBuilder(ai_course_api_service::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['start_activity'])
            ->getMock();
        $service->expects($this->once())->method('start_activity')
            ->willThrowException(new request_limit_exceeded($resetat));
        testable_create_mod_stream::$mockservice = $service;

        $result = testable_create_mod_stream::execute($course->id, 1, 'Create a page about volcanoes', 0, null, 'en');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString(userdate($resetat, get_string('strftimetime12', 'langconfig')), $result['message']);
        $this->assertNotSame(get_string('error_generating_resource', 'local_coursegen'), $result['message']);
        $this->assertArrayNotHasKey('job_id', $result);
        $this->assertSame(0, $DB->count_records('local_coursegen_module_jobs'));
        // The existing parameter definition of this endpoint raises a debugging notice: unrelated to the limit.
        $this->resetDebugging();
    }

    /**
     * Refusals of the provider that are not the request limit, as the exceptions it raises.
     *
     * @return array
     */
    public static function provider_refusals_provider(): array {
        return [
            'site limit reached' => ['request_site_limit_reached'],
            'signature invalid' => ['request_signature_invalid'],
            'counter unavailable' => ['request_limit_unavailable'],
        ];
    }

    /**
     * Build the exception the provider raises for a refusal.
     *
     * @param string $reason Error code of the refusal.
     * @return \moodle_exception
     */
    private function refusal(string $reason): \moodle_exception {
        if ($reason === 'request_limit_unavailable') {
            return new \aiprovider_datacurso\local\request_limit_unavailable(
                get_string($reason, 'aiprovider_datacurso')
            );
        }
        return new \aiprovider_datacurso\local\service_refusal_error($reason, get_string($reason, 'aiprovider_datacurso'));
    }

    /**
     * A course start refused by the site limit, the signature or the unavailable counter shows the provider message.
     *
     * @dataProvider provider_refusals_provider
     * @param string $reason Error code of the refusal.
     */
    public function test_refused_course_start_shows_provider_refusal_message(string $reason): void {
        $this->require_request_limit();
        $this->resetAfterTest();
        $this->setAdminUser();

        $client = $this->getMockBuilder(ai_course_api::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['request'])
            ->getMock();
        $client->expects($this->once())->method('request')
            ->willThrowException($this->refusal($reason));
        api_client_factory::set_test_client($client);

        $result = start_course_planning::execute('Create a short course about volcanoes', 'en');

        $this->assertFalse($result['success']);
        $this->assertSame(get_string($reason, 'aiprovider_datacurso'), $result['message']);
        $this->assertDebuggingNotCalled();
    }

    /**
     * An activity start refused by the site limit, the signature or the unavailable counter shows the provider message.
     *
     * @dataProvider provider_refusals_provider
     * @param string $reason Error code of the refusal.
     */
    public function test_refused_activity_start_shows_provider_refusal_message(string $reason): void {
        global $DB;

        $this->require_request_limit();
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $service = $this->getMockBuilder(ai_course_api_service::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['start_activity'])
            ->getMock();
        $service->expects($this->once())->method('start_activity')
            ->willThrowException($this->refusal($reason));
        testable_create_mod_stream::$mockservice = $service;

        $result = testable_create_mod_stream::execute($course->id, 1, 'Create a page about volcanoes', 0, null, 'en');

        $this->assertFalse($result['ok']);
        $this->assertSame(get_string($reason, 'aiprovider_datacurso'), $result['message']);
        $this->assertSame(0, $DB->count_records('local_coursegen_module_jobs'));
        $this->resetDebugging();
    }

    /**
     * The inner calls of a started flow never go through the limit: feedback, state and results are plain requests.
     */
    public function test_inner_calls_of_a_started_flow_are_not_limited(): void {
        $this->require_request_limit();
        $this->resetAfterTest();

        $client = $this->getMockBuilder(ai_course_api::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['request'])
            ->getMock();
        $paths = [];
        $client->method('request')->willReturnCallback(function (string $method, string $path) use (&$paths): array {
            $paths[] = $path;
            return ['ok' => true];
        });
        $service = new ai_course_api_service($client);

        $service->send_planning_feedback('thread-1', ['action' => 'regenerate']);
        $service->send_activity_feedback('thread-1', 'accept');
        $service->get_course_state('thread-1');
        $service->get_course_result('thread-1');
        $service->get_activity_result('thread-1');

        $this->assertNotEmpty($paths);
        foreach ($paths as $path) {
            $this->assertNotContains($path, ['/course/init', '/activity/init']);
        }
    }

    /**
     * A 429 that the provider raises as a plain HTTP error tells the teacher it is the limit, on both starts.
     */
    public function test_plain_429_shows_the_limit_message(): void {
        global $DB;

        if (!class_exists(\aiprovider_datacurso\local\plugin_settings::class)) {
            $this->markTestSkipped('aiprovider_datacurso is not installed.');
        }
        $this->resetAfterTest();
        $this->setAdminUser();
        $refusal = new \moodle_exception('httperror', 'aiprovider_datacurso', '', 429);
        $expected = get_string('error_ai_request_limit', 'local_coursegen');

        $client = $this->getMockBuilder(ai_course_api::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['request'])
            ->getMock();
        $client->method('request')->willThrowException($refusal);
        api_client_factory::set_test_client($client);
        $result = start_course_planning::execute('Create a short course about volcanoes', 'en');
        $this->assertFalse($result['success']);
        $this->assertSame($expected, $result['message']);
        $this->assertDebuggingNotCalled();

        $course = $this->getDataGenerator()->create_course();
        $service = $this->getMockBuilder(ai_course_api_service::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['start_activity'])
            ->getMock();
        $service->method('start_activity')->willThrowException($refusal);
        testable_create_mod_stream::$mockservice = $service;
        $result = testable_create_mod_stream::execute($course->id, 1, 'Create a page about volcanoes', 0, null, 'en');
        $this->assertFalse($result['ok']);
        $this->assertSame($expected, $result['message']);
        $this->assertSame(0, $DB->count_records('local_coursegen_module_jobs'));
        $this->resetDebugging();
    }
}
