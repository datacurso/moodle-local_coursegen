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
use local_coursegen\event\remote_erasure_completed;
use local_coursegen\event\remote_erasure_pending;
use local_coursegen\local\api_client_factory;
use local_coursegen\local\service\remote_data_service;

/**
 * The erasure at the course service is verified, logged as an event (the receipt) and never closed when it did not happen.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\task\erase_remote_data
 * @covers     \local_coursegen\event\remote_erasure_completed
 * @covers     \local_coursegen\event\remote_erasure_pending
 */
final class erase_remote_data_receipt_test extends \advanced_testcase {
    use \local_coursegen\tests\course_service_double_trait;

    /** @var \phpunit_event_sink Events fired while the tasks run. */
    private $sink;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        api_client_factory::set_test_client($this->course_service_double());
        $this->sink = $this->redirectEvents();
    }

    #[\Override]
    protected function tearDown(): void {
        api_client_factory::set_test_client(null);
        parent::tearDown();
    }

    /**
     * Run the queued erasure tasks; a failed task is returned as its exception.
     *
     * @return \Throwable|null
     */
    private function run_tasks(): ?\Throwable {
        $failure = null;
        ob_start();
        try {
            $this->runAdhocTasks(erase_remote_data::class);
        } catch (\Throwable $e) {
            $failure = $e;
        }
        ob_end_clean();
        return $failure;
    }

    /**
     * The erasure events fired, in order.
     *
     * @return \core\event\base[]
     */
    private function events(): array {
        $names = [remote_erasure_completed::class, remote_erasure_pending::class];
        $events = array_filter($this->sink->get_events(), fn($event) => in_array(get_class($event), $names, true));
        return array_values($events);
    }

    /**
     * A confirmed and verified erasure logs the completed event with the counts and the person.
     */
    public function test_a_verified_erasure_logs_the_completed_event(): void {
        erase_remote_data::queue_user(5, ['a', 'b']);

        $failure = $this->run_tasks();

        $this->assertNull($failure);
        $events = $this->events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(remote_erasure_completed::class, $events[0]);
        $this->assertSame(5, (int)$events[0]->relateduserid);
        $this->assertSame(['status' => 'complete', 'requested' => 2, 'erased' => 2, 'remaining' => 0], $events[0]->other);
    }

    /**
     * After erasing, the plugin asks the service for an export to prove nothing is left.
     */
    public function test_the_erasure_is_verified_with_an_export(): void {
        erase_remote_data::queue_user(5, ['a']);

        $this->run_tasks();

        $exports = $this->payloads_to(remote_data_service::EXPORT_PATH);
        $this->assertCount(1, $exports);
        $this->assertSame('5', $exports[0]['userid']);
        $this->assertSame('user', $exports[0]['scope']);
    }

    /**
     * Data the export still shows after the erasure keeps the task pending, with an alert.
     */
    public function test_data_left_after_the_erasure_is_pending_and_alerted(): void {
        $this->exportdata = ['requests' => [['thread_id' => 'a']], 'token_usage' => [], 'threads' => [['thread_id' => 'a']]];
        erase_remote_data::queue_user(5, ['a']);

        $failure = $this->run_tasks();

        $this->assertInstanceOf(\moodle_exception::class, $failure);
        $this->assertSame('error_remote_erase_pending', $failure->errorcode);
        $events = $this->events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(remote_erasure_pending::class, $events[0]);
        $this->assertSame(5, (int)$events[0]->relateduserid);
        $this->assertSame('data_left', $events[0]->other['reason']);
        $this->assertSame(2, $events[0]->other['remaining']);
        $this->assertCount(1, manager::get_adhoc_tasks(erase_remote_data::class), 'The task stays queued.');
    }

    /**
     * Named threads are checked by their ids: other threads of the same user do not count as left over.
     */
    public function test_verification_of_named_threads_ignores_other_threads(): void {
        $this->exportdata = ['requests' => [['thread_id' => 'other']], 'token_usage' => [], 'threads' => []];
        erase_remote_data::queue_threads([5 => ['a']]);

        $failure = $this->run_tasks();

        $this->assertNull($failure);
        $this->assertInstanceOf(remote_erasure_completed::class, $this->events()[0]);
    }

    /**
     * Zero erased with nothing left (the service already purged it) is complete, without alert.
     */
    public function test_zero_erased_with_nothing_left_is_complete(): void {
        $this->eraseanswer = ['status' => 'erased', 'requests' => 0, 'threads' => 0];
        erase_remote_data::queue_user(5, ['a']);

        $failure = $this->run_tasks();

        $this->assertNull($failure);
        $events = $this->events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(remote_erasure_completed::class, $events[0]);
        $this->assertSame(0, $events[0]->other['erased']);
        $this->assertSame([], manager::get_adhoc_tasks(erase_remote_data::class));
    }

    /**
     * Zero erased while the export still shows data is pending with an alert.
     */
    public function test_zero_erased_with_data_left_is_pending(): void {
        $this->eraseanswer = ['status' => 'erased', 'requests' => 0, 'threads' => 0];
        $this->exportdata = ['requests' => [['thread_id' => 'a']], 'token_usage' => [], 'threads' => []];
        erase_remote_data::queue_user(5, ['a']);

        $failure = $this->run_tasks();

        $this->assertInstanceOf(\moodle_exception::class, $failure);
        $this->assertInstanceOf(remote_erasure_pending::class, $this->events()[0]);
    }

    /**
     * A refusal of the service is pending, alerted, and the task is not closed.
     */
    public function test_a_refusal_is_pending_alerted_and_keeps_the_task(): void {
        $this->eraseanswer = ['status' => 'ok'];
        erase_remote_data::queue_user(5, ['a']);

        $failure = $this->run_tasks();

        $this->assertSame('error_remote_erase_pending', $failure->errorcode);
        $events = $this->events();
        $this->assertCount(1, $events);
        $this->assertInstanceOf(remote_erasure_pending::class, $events[0]);
        $this->assertSame('refused', $events[0]->other['reason']);
        $this->assertCount(1, manager::get_adhoc_tasks(erase_remote_data::class));
    }

    /**
     * A service that cannot be reached is retried, with no event yet.
     */
    public function test_an_unreachable_service_is_retried_without_event(): void {
        $this->failure = new \moodle_exception('httperror', 'aiprovider_datacurso', '', 503);
        erase_remote_data::queue_user(5, ['a']);

        $failure = $this->run_tasks();

        $this->assertSame('httperror', $failure->errorcode);
        $this->assertSame([], $this->events());
    }

    /**
     * Each person of a threads task gets their own event with their own counts.
     */
    public function test_each_owner_of_a_threads_task_is_logged(): void {
        erase_remote_data::queue_threads([5 => ['a'], 12 => ['b', 'c']]);

        $this->run_tasks();

        $events = $this->events();
        $this->assertCount(2, $events);
        $this->assertSame(5, (int)$events[0]->relateduserid);
        $this->assertSame(1, $events[0]->other['erased']);
        $this->assertSame(12, (int)$events[1]->relateduserid);
        $this->assertSame(2, $events[1]->other['erased']);
    }

    /**
     * A task queued without owners cannot be erased: it ends, but a pending event is logged.
     */
    public function test_a_task_without_owners_logs_a_pending_event(): void {
        $task = new erase_remote_data();
        $task->set_custom_data(['userid' => null, 'threadids' => ['session-a']]);
        manager::queue_adhoc_task($task);

        $failure = $this->run_tasks();

        $this->assertNull($failure);
        $events = $this->events();
        $this->assertCount(1, $events);
        $this->assertSame('no_owners', $events[0]->other['reason']);
    }
}
