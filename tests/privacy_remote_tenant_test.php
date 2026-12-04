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
use local_coursegen\local\api_client_factory;
use local_coursegen\local\service\remote_data_service;
use local_coursegen\local\tenant_config;
use local_coursegen\privacy\provider;
use local_coursegen\task\erase_remote_data;

/**
 * Privacy requests go to the course service of the tenant that keeps the data (Workplace).
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\task\erase_remote_data
 * @covers     \local_coursegen\local\service\remote_data_service
 * @covers     \local_coursegen\privacy\remote_data_exporter
 */
final class privacy_remote_tenant_test extends \advanced_testcase {
    use \local_coursegen\tests\course_service_double_trait;
    use \local_coursegen\tests\requires_workplace;

    /** @var string Course service URL of the tenant of the tests. */
    private const TENANT_URL = 'https://tenant-a.example.com/api/v1';

    /** @var int Tenant of the tests, with its own course service URL. */
    private int $tenantid;

    /** @var \stdClass User allocated to that tenant. */
    private \stdClass $user;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->require_tool_tenant();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_tenant');
        $tenant = $generator->create_tenant();
        $this->tenantid = (int)$tenant->id;
        $this->user = $this->getDataGenerator()->create_user();
        $generator->allocate_user($this->user->id, $this->tenantid);
        tenant_config::set('datacurso_service_url', self::TENANT_URL, $this->tenantid);
        $client = $this->course_service_double();
        api_client_factory::set_test_client($client);
    }

    #[\Override]
    protected function tearDown(): void {
        api_client_factory::set_test_client(null);
        parent::tearDown();
    }

    /**
     * Run the queued erasures.
     */
    private function run_erasures(): void {
        ob_start();
        $this->runAdhocTasks(erase_remote_data::class);
        ob_end_clean();
    }

    /**
     * Deleting a user, by an administrator of another tenant, erases at the service of the user's tenant.
     */
    public function test_a_deleted_user_is_erased_at_the_service_of_their_tenant(): void {
        delete_user($this->user);
        $tasks = \core\task\manager::get_adhoc_tasks(erase_remote_data::class);
        $task = reset($tasks);
        $data = $task->get_custom_data();

        $this->run_erasures();
        $urls = api_client_factory::get_last_urls();
        $erasures = $this->payloads_to(remote_data_service::ERASE_PATH);

        $this->assertSame($this->tenantid, $data->tenantid);
        $this->assertSame(self::TENANT_URL, $urls['baseurl']);
        $this->assertCount(1, $erasures);
    }

    /**
     * Deleting a course erases its threads at the service of the tenant of whoever deletes it.
     */
    public function test_a_deleted_course_is_erased_at_the_service_of_the_deleter_tenant(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $DB->insert_record('local_coursegen_course_sessions', (object)[
            'courseid' => $course->id, 'userid' => $this->user->id, 'session_id' => 'session-a',
            'status' => 1, 'timecreated' => 1, 'timemodified' => 1,
        ]);
        $this->setUser($this->user);

        delete_course($course, false);
        $this->setAdminUser();
        $this->run_erasures();
        $urls = api_client_factory::get_last_urls();
        $erasures = $this->payloads_to(remote_data_service::ERASE_PATH);

        $this->assertSame(self::TENANT_URL, $urls['baseurl']);
        $this->assertSame(['session-a'], $erasures[0]['thread_ids']);
    }

    /**
     * The export of a user asks the service of the user's tenant.
     */
    public function test_the_export_asks_the_service_of_the_user_tenant(): void {
        $context = \context_user::instance($this->user->id);

        $contextlist = new approved_contextlist($this->user, 'local_coursegen', [$context->id]);
        provider::export_user_data($contextlist);
        $urls = api_client_factory::get_last_urls();
        $exports = $this->payloads_to(remote_data_service::EXPORT_PATH);

        $this->assertSame(self::TENANT_URL, $urls['baseurl']);
        $this->assertCount(1, $exports);
    }
}
