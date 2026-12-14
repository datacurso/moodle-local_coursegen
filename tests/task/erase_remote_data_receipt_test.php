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
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;
use local_coursegen\local\api_client_factory;
use local_coursegen\local\service\erasure_receipt;
use local_coursegen\local\service\remote_data_service;
use local_coursegen\privacy\provider;

/**
 * The erasure at the course service leaves a receipt, is verified, and is never closed when it did not happen.
 *
 * @package    local_coursegen
 * @category   test
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_coursegen\task\erase_remote_data
 * @covers     \local_coursegen\local\service\erasure_receipt
 * @covers     \local_coursegen\event\remote_erasure_pending
 */
final class erase_remote_data_receipt_test extends \advanced_testcase {
    use \local_coursegen\tests\course_service_double_trait;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        writer::reset();
        api_client_factory::set_test_client($this->course_service_double());
    }

    #[\Override]
    protected function tearDown(): void {
        api_client_factory::set_test_client(null);
        parent::tearDown();
    }

    /**
     * Run the queued erasure tasks, returning what they printed; a failed task is reported as the exception.
     *
     * @return \Throwable|null The failure of the task, if any.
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
     * The only receipt stored.
     *
     * @return array
     */
    private function only_receipt(): array {
        $receipts = erasure_receipt::all();
        $this->assertCount(1, $receipts);
        return array_values($receipts)[0];
    }

    /**
     * A confirmed and verified erasure leaves a complete receipt with the numbers and the date.
     */
    public function test_a_verified_erasure_leaves_a_complete_receipt(): void {
        erase_remote_data::queue_user(5, ['a', 'b']);

        $failure = $this->run_tasks();

        $this->assertNull($failure);
        $receipt = $this->only_receipt();
        $this->assertSame(erasure_receipt::STATUS_COMPLETE, $receipt['status']);
        $this->assertSame([5], $receipt['userids']);
        $this->assertSame(2, $receipt['requested']);
        $this->assertSame(2, $receipt['erased']);
        $this->assertSame(0, $receipt['remaining']);
        $this->assertGreaterThan(0, $receipt['timecompleted']);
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
        $sink = $this->redirectEvents();

        $failure = $this->run_tasks();

        $this->assertInstanceOf(\moodle_exception::class, $failure);
        $this->assertSame('error_remote_erase_pending', $failure->errorcode);
        $receipt = $this->only_receipt();
        $this->assertSame(erasure_receipt::STATUS_PENDING, $receipt['status']);
        $this->assertSame(erasure_receipt::REASON_DATA_LEFT, $receipt['reason']);
        $this->assertSame(2, $receipt['remaining']);
        $this->assertCount(1, $sink->get_events());
        $this->assertInstanceOf(\local_coursegen\event\remote_erasure_pending::class, $sink->get_events()[0]);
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
        $this->assertSame(erasure_receipt::STATUS_COMPLETE, $this->only_receipt()['status']);
    }

    /**
     * A service that deletes nothing although threads were named is not taken as done.
     */
    public function test_zero_erased_is_pending_and_alerted(): void {
        $this->eraseanswer = ['status' => 'erased', 'requests' => 0, 'threads' => 0];
        erase_remote_data::queue_user(5, ['a']);
        $sink = $this->redirectEvents();

        $failure = $this->run_tasks();

        $this->assertInstanceOf(\moodle_exception::class, $failure);
        $receipt = $this->only_receipt();
        $this->assertSame(erasure_receipt::STATUS_PENDING, $receipt['status']);
        $this->assertSame(erasure_receipt::REASON_NOTHING_ERASED, $receipt['reason']);
        $this->assertSame(0, $receipt['erased']);
        $this->assertCount(1, $sink->get_events());
    }

    /**
     * A person without any thread at the service legitimately erases zero.
     */
    public function test_zero_erased_without_named_threads_is_complete(): void {
        $this->eraseanswer = ['status' => 'erased', 'requests' => 0, 'threads' => 0];
        erase_remote_data::queue_user(5, []);

        $failure = $this->run_tasks();

        $this->assertNull($failure);
        $this->assertSame(erasure_receipt::STATUS_COMPLETE, $this->only_receipt()['status']);
    }

    /**
     * A refusal of the service is recorded as pending, alerted, and the task is not closed.
     */
    public function test_a_refusal_is_pending_alerted_and_keeps_the_task(): void {
        $this->eraseanswer = ['status' => 'ok'];
        erase_remote_data::queue_user(5, ['a']);
        $sink = $this->redirectEvents();

        $failure = $this->run_tasks();

        $this->assertInstanceOf(\moodle_exception::class, $failure);
        $this->assertSame('error_remote_erase_pending', $failure->errorcode);
        $receipt = $this->only_receipt();
        $this->assertSame(erasure_receipt::REASON_REFUSED, $receipt['reason']);
        $this->assertCount(1, $sink->get_events());
        $this->assertCount(1, manager::get_adhoc_tasks(erase_remote_data::class));
    }

    /**
     * A service that cannot be reached is retried: pending receipt, no alert yet.
     */
    public function test_an_unreachable_service_is_pending_without_alert(): void {
        $this->failure = new \moodle_exception('httperror', 'aiprovider_datacurso', '', 503);
        erase_remote_data::queue_user(5, ['a']);
        $sink = $this->redirectEvents();

        $failure = $this->run_tasks();

        $this->assertSame('httperror', $failure->errorcode);
        $this->assertSame(erasure_receipt::REASON_UNREACHABLE, $this->only_receipt()['reason']);
        $this->assertSame([], $sink->get_events());
    }

    /**
     * A retry that succeeds turns the same receipt complete instead of adding another.
     */
    public function test_a_retry_updates_the_same_receipt(): void {
        $this->failure = new \moodle_exception('httperror', 'aiprovider_datacurso', '', 503);
        erase_remote_data::queue_user(5, ['a']);
        $this->run_tasks();
        $this->assertSame(erasure_receipt::STATUS_PENDING, $this->only_receipt()['status']);

        $this->failure = null;
        $failure = $this->run_tasks();

        $this->assertNull($failure);
        $this->assertSame(erasure_receipt::STATUS_COMPLETE, $this->only_receipt()['status']);
    }

    /**
     * A task queued without owners cannot be erased: it ends, but the receipt says it is pending.
     */
    public function test_a_task_without_owners_is_recorded_as_pending(): void {
        $task = new erase_remote_data();
        $task->set_custom_data(['userid' => null, 'threadids' => ['session-a']]);
        manager::queue_adhoc_task($task);
        $sink = $this->redirectEvents();

        $failure = $this->run_tasks();

        $this->assertNull($failure);
        $this->assertSame(erasure_receipt::REASON_NO_OWNERS, $this->only_receipt()['reason']);
        $this->assertCount(1, $sink->get_events());
    }

    /**
     * The export of the user includes the receipts of their erasures.
     */
    public function test_the_export_includes_the_receipt(): void {
        $user = $this->getDataGenerator()->create_user();
        erase_remote_data::queue_user((int)$user->id, ['a']);
        $this->run_tasks();
        $context = \context_user::instance($user->id);

        $contextlist = provider::get_contexts_for_userid((int)$user->id);
        $this->assertContains((int)$context->id, array_map('intval', $contextlist->get_contextids()));
        provider::export_user_data(new approved_contextlist($user, 'local_coursegen', [$context->id]));

        $subcontext = [
            get_string('privacy:metadata:local_coursegen', 'local_coursegen'),
            get_string('privacy:erasure_receipts', 'local_coursegen'),
        ];
        $exported = writer::with_context($context)->get_data($subcontext);
        $this->assertNotEmpty($exported);
        $receipts = (array)$exported->receipts;
        $this->assertCount(1, $receipts);
        $this->assertSame('complete', $receipts[0]['status']);
    }

    /**
     * Old receipts are dropped, so the list does not grow forever.
     */
    public function test_old_receipts_are_pruned(): void {
        erasure_receipt::save('old', ['userids' => [1], 'status' => 'complete', 'timecreated' => time() - 2 * YEARSECS]);
        erasure_receipt::save('new', ['userids' => [2], 'status' => 'complete', 'timecreated' => time()]);

        $this->assertSame(['new'], array_keys(erasure_receipt::all()));
    }
}
