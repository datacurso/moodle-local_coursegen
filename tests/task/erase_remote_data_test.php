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

namespace local_coursegen\task;

use core\task\manager;
use local_coursegen\local\api_client_factory;
use local_coursegen\local\service\remote_data_service;

/**
 * The erasure task: what it queues, what it sends, and which failures it retries.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\task\erase_remote_data
 */
final class erase_remote_data_test extends \advanced_testcase {
    use \local_coursegen\tests\course_service_double_trait;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $client = $this->course_service_double();
        api_client_factory::set_test_client($client);
    }

    #[\Override]
    protected function tearDown(): void {
        api_client_factory::set_test_client(null);
        parent::tearDown();
    }

    /**
     * Run the queued erasure tasks and return what they printed.
     *
     * @return string
     */
    private function run_tasks(): string {
        ob_start();
        $this->runAdhocTasks(erase_remote_data::class);
        return ob_get_clean();
    }

    /**
     * Erase requests received, reduced for comparison.
     *
     * @return array[]
     */
    private function erasures(): array {
        $payloads = $this->payloads_to(remote_data_service::ERASE_PATH);
        return array_map([$this, 'erase_scope'], $payloads);
    }

    /**
     * A queued person is erased with the user scope and their named threads.
     */
    public function test_queue_user(): void {
        erase_remote_data::queue_user(5, ['b', 'a']);

        $output = $this->run_tasks();
        $erasures = $this->erasures();

        $this->assertSame([
            ['userid' => '5', 'scope' => 'user', 'thread_ids' => []],
            ['userid' => '5', 'scope' => 'threads', 'thread_ids' => ['a', 'b']],
        ], $erasures);
        $this->assertStringContainsString('Threads erased at the course service: 2;', $output);
    }

    /**
     * Queued threads are erased under their owners; the map survives the custom data storage.
     */
    public function test_queue_threads(): void {
        erase_remote_data::queue_threads([5 => ['a'], 12 => ['b', 'c']]);

        $this->run_tasks();
        $erasures = $this->erasures();

        $this->assertSame([
            ['userid' => '5', 'scope' => 'threads', 'thread_ids' => ['a']],
            ['userid' => '12', 'scope' => 'threads', 'thread_ids' => ['b', 'c']],
        ], $erasures);
    }

    /**
     * No task is queued without threads.
     */
    public function test_queue_threads_without_threads_queues_nothing(): void {
        erase_remote_data::queue_threads([]);

        $queued = manager::get_adhoc_tasks(erase_remote_data::class);
        $this->assertSame([], $queued);
    }

    /**
     * A failure a later attempt may not repeat makes the task fail, so Moodle runs it again.
     */
    public function test_a_failed_erasure_is_retried(): void {
        erase_remote_data::queue_user(5, ['a']);
        $this->failure = new \moodle_exception('httperror', 'aiprovider_datacurso', '', 503);

        ob_start();
        try {
            $this->runAdhocTasks(erase_remote_data::class);
            $this->fail('The failed erasure must make the task fail.');
        } catch (\moodle_exception $e) {
            $this->assertSame('httperror', $e->errorcode);
        } finally {
            ob_end_clean();
        }
        $queued = manager::get_adhoc_tasks(erase_remote_data::class);
        $this->assertCount(1, $queued, 'It stays queued.');

        $this->failure = null;
        $this->requests = [];
        $this->run_tasks();
        $erasures = $this->erasures();

        $this->assertCount(2, $erasures);
        $queued = manager::get_adhoc_tasks(erase_remote_data::class);
        $this->assertSame([], $queued);
    }

    /**
     * A request the service rejects as not matching its contract is not closed: the task stays queued.
     *
     * @dataProvider contract_failures
     * @param string $errorcode
     * @param string $module
     * @param int|null $status
     */
    public function test_a_contract_error_is_not_closed(string $errorcode, string $module, ?int $status): void {
        erase_remote_data::queue_user(5, ['a']);
        $this->failure = new \moodle_exception($errorcode, $module, '', $status);

        ob_start();
        try {
            $this->runAdhocTasks(erase_remote_data::class);
            $this->fail('A rejected erasure must make the task fail.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_remote_erase_pending', $e->errorcode);
        } finally {
            ob_end_clean();
        }

        $queued = manager::get_adhoc_tasks(erase_remote_data::class);
        $this->assertCount(1, $queued);
    }

    /**
     * Failures that do not match the service contract.
     *
     * @return array[]
     */
    public static function contract_failures(): array {
        return [
            'unknown route' => ['httperror', 'aiprovider_datacurso', 404],
            'rejected payload' => ['httperror', 'aiprovider_datacurso', 422],
            'unconfirmed erasure' => ['error_remote_erase', 'local_coursegen', null],
        ];
    }

    /**
     * A task queued by an earlier release with threads but no owners asks nothing of the service.
     */
    public function test_a_task_queued_without_owners_asks_nothing(): void {
        $task = new erase_remote_data();
        $task->set_custom_data(['userid' => null, 'threadids' => ['session-a']]);
        manager::queue_adhoc_task($task);

        $output = $this->run_tasks();

        $this->assertSame([], $this->requests);
        $this->assertStringContainsString('without their owners', $output);
        $queued = manager::get_adhoc_tasks(erase_remote_data::class);
        $this->assertSame([], $queued);
    }

    /**
     * A person queued by an earlier release (userid and thread ids) is erased with the new contract.
     */
    public function test_a_person_queued_by_an_earlier_release_is_erased(): void {
        $task = new erase_remote_data();
        $task->set_custom_data(['userid' => 359, 'threadids' => [], 'tenantid' => 1]);
        manager::queue_adhoc_task($task);

        $this->run_tasks();
        $erasures = $this->erasures();

        $this->assertSame([['userid' => '359', 'scope' => 'user', 'thread_ids' => []]], $erasures);
    }
}
