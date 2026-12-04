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

use aiprovider_datacurso\local\tenant_config as provider_tenant_config;
use core\task\manager;
use core_privacy\local\request\approved_contextlist;
use local_coursegen\local\api_client_factory;
use local_coursegen\local\service\remote_data_service;
use local_coursegen\local\tenant_config;
use local_coursegen\privacy\provider;
use local_coursegen\task\erase_remote_data;

/**
 * Privacy requests go to the course service, with the licence, of the tenant that keeps the data (Workplace).
 *
 * The requests run from the cron, as a user of another tenant, and the service only reaches the
 * threads created with the licence of the request.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\task\erase_remote_data
 * @covers     \local_coursegen\local\service\remote_data_service
 * @covers     \local_coursegen\local\service\user_data_eraser
 * @covers     \local_coursegen\local\api_client_factory
 * @covers     \local_coursegen\privacy\remote_data_exporter
 */
final class privacy_remote_tenant_test extends \advanced_testcase {
    use \local_coursegen\tests\course_service_double_trait;
    use \local_coursegen\tests\requires_workplace;

    /** @var string Course service URL of the tenant of the tests. */
    private const TENANT_URL = 'https://tenant-a.example.com/api/v1';

    /** @var string Licence of the tenant of the tests. */
    private const TENANT_LICENCE = 'tenant-a-licence';

    /** @var string Licence of the site, used by tenants without one of their own. */
    private const SITE_LICENCE = 'site-licence';

    /** @var int Tenant of the tests, with its own course service URL and licence. */
    private int $tenantid;

    /** @var \stdClass User allocated to that tenant. */
    private \stdClass $user;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->require_tool_tenant();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('licensekey', self::SITE_LICENCE, 'aiprovider_datacurso');
        $this->tenantid = $this->create_tenant();
        $this->user = $this->create_tenant_user($this->tenantid);
        tenant_config::set('datacurso_service_url', self::TENANT_URL, $this->tenantid);
        provider_tenant_config::set('aiprovider_datacurso', $this->tenantid, 'licensekey', self::TENANT_LICENCE);
        $client = $this->course_service_double();
        api_client_factory::set_test_client($client);
    }

    #[\Override]
    protected function tearDown(): void {
        api_client_factory::set_test_client(null);
        parent::tearDown();
    }

    /**
     * Create a tenant.
     *
     * @return int The tenant id.
     */
    private function create_tenant(): int {
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_tenant');
        $tenant = $generator->create_tenant();
        return (int)$tenant->id;
    }

    /**
     * Create a user allocated to a tenant.
     *
     * @param int $tenantid
     * @return \stdClass
     */
    private function create_tenant_user(int $tenantid): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_tenant');
        $generator->allocate_user($user->id, $tenantid);
        return $user;
    }

    /**
     * Store a planning session of a user in a course.
     *
     * @param int $courseid
     * @param int $userid
     * @param string $threadid
     */
    private function session(int $courseid, int $userid, string $threadid): void {
        global $DB;
        $DB->insert_record('local_coursegen_course_sessions', (object)[
            'courseid' => $courseid, 'userid' => $userid, 'session_id' => $threadid,
            'status' => 1, 'timecreated' => 1, 'timemodified' => 1,
        ]);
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
     * Tenant of each queued erasure task, keyed by the owners it names.
     *
     * @return array Map of tenant id => user ids named by the task.
     */
    private function queued_tenants(): array {
        $tasks = manager::get_adhoc_tasks(erase_remote_data::class);
        $tenants = [];
        foreach ($tasks as $task) {
            $data = (array)$task->get_custom_data();
            $owners = array_keys((array)$data['threadsbyuser']);
            $tenants[(int)$data['tenantid']] = $owners;
        }
        ksort($tenants);
        return $tenants;
    }

    /**
     * Deleting a user, from the cron of an administrator of another tenant, uses the service and licence of their tenant.
     */
    public function test_a_deleted_user_is_erased_with_the_service_and_licence_of_their_tenant(): void {
        delete_user($this->user);
        $this->run_erasures();
        $urls = api_client_factory::get_last_urls();
        $licence = api_client_factory::get_last_licence();
        $erasures = $this->payloads_to(remote_data_service::ERASE_PATH);

        $this->assertSame(self::TENANT_URL, $urls['baseurl']);
        $this->assertSame(self::TENANT_LICENCE, $licence);
        $this->assertCount(1, $erasures);
    }

    /**
     * A user of a tenant without a licence of its own is erased with the site licence.
     */
    public function test_a_tenant_without_licence_uses_the_site_licence(): void {
        $othertenant = $this->create_tenant();
        $user = $this->create_tenant_user($othertenant);

        delete_user($user);
        $this->run_erasures();
        $urls = api_client_factory::get_last_urls();
        $licence = api_client_factory::get_last_licence();

        $this->assertNull($urls['baseurl']);
        $this->assertSame(self::SITE_LICENCE, $licence);
    }

    /**
     * Deleting a course erases its threads with the service and licence of the tenant of their owner.
     */
    public function test_a_deleted_course_is_erased_in_the_tenant_of_the_thread_owners(): void {
        global $USER;
        $course = $this->getDataGenerator()->create_course();
        $this->session((int)$course->id, (int)$this->user->id, 'session-a');
        $this->session((int)$course->id, (int)$USER->id, 'session-admin');
        $admintenant = \tool_tenant\tenancy::get_tenant_id((int)$USER->id);

        delete_course($course, false);
        $tenants = $this->queued_tenants();
        $expected = [$admintenant => [(int)$USER->id], $this->tenantid => [(int)$this->user->id]];
        ksort($expected);

        $this->assertSame($expected, $tenants);
    }

    /**
     * The erasure of the threads of a tenant user in a course goes out with that tenant's service and licence.
     */
    public function test_the_course_erasure_of_a_tenant_user_uses_their_licence(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->session((int)$course->id, (int)$this->user->id, 'session-a');

        delete_course($course, false);
        $this->run_erasures();
        $urls = api_client_factory::get_last_urls();
        $licence = api_client_factory::get_last_licence();
        $erasures = $this->payloads_to(remote_data_service::ERASE_PATH);

        $this->assertSame(self::TENANT_URL, $urls['baseurl']);
        $this->assertSame(self::TENANT_LICENCE, $licence);
        $this->assertSame(['session-a'], $erasures[0]['thread_ids']);
    }

    /**
     * The export of a user asks the service of the user's tenant, with its licence.
     */
    public function test_the_export_asks_with_the_service_and_licence_of_the_user_tenant(): void {
        $context = \context_user::instance($this->user->id);

        $contextlist = new approved_contextlist($this->user, 'local_coursegen', [$context->id]);
        provider::export_user_data($contextlist);
        $urls = api_client_factory::get_last_urls();
        $licence = api_client_factory::get_last_licence();
        $exports = $this->payloads_to(remote_data_service::EXPORT_PATH);

        $this->assertSame(self::TENANT_URL, $urls['baseurl']);
        $this->assertSame(self::TENANT_LICENCE, $licence);
        $this->assertCount(1, $exports);
    }
}
