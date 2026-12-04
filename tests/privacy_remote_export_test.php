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
use core_privacy\local\request\writer;
use local_coursegen\local\api_client_factory;
use local_coursegen\local\service\remote_data_service;
use local_coursegen\privacy\provider;

/**
 * The export of a user includes what the course service keeps of them (Mindfree, LCG-PRIV-001).
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\privacy\remote_data_exporter
 * @covers     \local_coursegen\privacy\provider
 */
final class privacy_remote_export_test extends \advanced_testcase {
    use \local_coursegen\tests\course_service_double_trait;

    /** @var \stdClass User whose data is exported. */
    private \stdClass $user;

    /** @var \context_user Their user context. */
    private \context_user $context;

    #[\Override]
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        writer::reset();
        $client = $this->course_service_double();
        api_client_factory::set_test_client($client);
        $course = $this->getDataGenerator()->create_course();
        $this->user = $this->getDataGenerator()->create_user();
        $this->context = \context_user::instance($this->user->id);
        $DB->insert_record('local_coursegen_course_sessions', (object)[
            'courseid' => $course->id, 'userid' => $this->user->id, 'session_id' => 'session-a',
            'status' => 1, 'timecreated' => 1, 'timemodified' => 1,
        ]);
    }

    #[\Override]
    protected function tearDown(): void {
        api_client_factory::set_test_client(null);
        parent::tearDown();
    }

    /**
     * Export the user's data.
     */
    private function export(): void {
        $contextlist = new approved_contextlist($this->user, 'local_coursegen', [$this->context->id]);
        provider::export_user_data($contextlist);
    }

    /**
     * What the export wrote under the course service subcontext.
     *
     * @return mixed
     */
    private function remote_export() {
        $pluginname = get_string('privacy:metadata:local_coursegen', 'local_coursegen');
        $servicename = get_string('privacy:remote_service', 'local_coursegen');
        $writer = writer::with_context($this->context);
        return $writer->get_data([$pluginname, $servicename]);
    }

    /**
     * The export asks the service for everything of the user and writes what it keeps.
     */
    public function test_export_includes_what_the_service_keeps(): void {
        $this->exportdata = [
            'requests' => [['thread_id' => 'session-a', 'request_type' => 'course']],
            'token_usage' => [],
            'threads' => [['thread_id' => 'session-a', 'messages' => [['type' => 'human', 'content' => 'Soil science']]]],
        ];

        $this->export();
        $data = $this->remote_export();

        $exports = $this->payloads_to(remote_data_service::EXPORT_PATH);
        $this->assertSame(
            [['userid' => (string)$this->user->id, 'service_id' => 'local_coursegen', 'scope' => 'user']],
            $exports
        );
        $this->assertSame('course', $data->requests[0]['request_type']);
        $this->assertSame('Soil science', $data->threads[0]['messages'][0]['content']);
        $this->assertSame([], $data->token_usage);
    }

    /**
     * When the service keeps nothing of the user, nothing is written for it.
     */
    public function test_nothing_is_written_when_the_service_keeps_nothing(): void {
        $this->export();
        $data = $this->remote_export();

        $this->assertEmpty($data);
    }

    /**
     * When the service cannot be reached, the export says so and still exports the local data.
     */
    public function test_export_says_when_the_service_is_unreachable(): void {
        $this->failure = new \moodle_exception('curlerror', 'aiprovider_datacurso', '', 7);

        $this->export();
        $this->assertDebuggingCalled();
        $data = $this->remote_export();

        $unavailable = get_string('privacy:remote_unavailable', 'local_coursegen');
        $this->assertSame($unavailable, $data->status);
        $pluginname = get_string('privacy:metadata:local_coursegen', 'local_coursegen');
        $tablename = get_string('privacy:metadata:local_coursegen_course_sessions', 'local_coursegen');
        $writer = writer::with_context($this->context);
        $sessions = $writer->get_data([$pluginname, $tablename]);
        $this->assertSame('session-a', $sessions->session_id);
    }

    /**
     * An answer that is not an export is reported as unavailable, not as an empty export.
     */
    public function test_an_answer_without_export_is_reported(): void {
        $this->answer = ['threads' => []];

        $this->export();
        $this->assertDebuggingCalled();
        $data = $this->remote_export();

        $unavailable = get_string('privacy:remote_unavailable', 'local_coursegen');
        $this->assertSame($unavailable, $data->status);
    }
}
