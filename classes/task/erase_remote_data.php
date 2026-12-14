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

use core\task\adhoc_task;
use local_coursegen\event\remote_erasure_pending;
use local_coursegen\local\service\erasure_receipt;
use local_coursegen\local\service\remote_data_service;

/**
 * Erases at the Datacurso course service the threads of a person or of a course that Moodle erased.
 *
 * Queued by the deletion (Privacy API, deleted user, deleted course) before the local rows that
 * hold the thread ids go, so a deletion never depends on the service being reachable at that
 * moment: a failed call throws and Moodle runs the task again later, up to its attempt limit. The
 * task is never closed on a refusal, on zero threads cleared when some were named, or when a
 * verification export still shows the data: it leaves a pending receipt (erasure_receipt), raises
 * the remote_erasure_pending event and fails, so Moodle lists it as a failed task. The service
 * deletes the threads when their retention expires in any case.
 *
 * Custom data, one of:
 * - userid (int) and threadids (string[]): a person, with the threads the plugin held for them;
 * - threadsbyuser (user id => string[]): named threads, grouped by the user who opened them.
 * Mindfree, LCG-PRIV-001.
 *
 * @package    local_coursegen
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class erase_remote_data extends adhoc_task {
    /**
     * Queue the erasure of everything the service keeps of a person.
     *
     * @param int $userid
     * @param string[] $threadids Threads of the person the plugin holds rows for.
     * @return void
     */
    public static function queue_user(int $userid, array $threadids): void {
        $ids = array_values($threadids);
        $task = new self();
        $task->set_custom_data(['userid' => $userid, 'threadids' => $ids]);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Queue the erasure of named threads; nothing is queued when there are none.
     *
     * @param array $threadsbyuser Map of user id => thread ids (string[]).
     * @return void
     */
    public static function queue_threads(array $threadsbyuser): void {
        if ($threadsbyuser === []) {
            return;
        }
        $task = new self();
        $task->set_custom_data(['threadsbyuser' => $threadsbyuser]);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Localised task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_erase_remote_data', 'local_coursegen');
    }

    /**
     * Ask the service to erase the threads, verify it, and leave a receipt.
     *
     * The task only ends when the service confirmed, cleared something when threads were named, and
     * a verification export shows nothing left. Anything else leaves a pending receipt, raises
     * the remote_erasure_pending event and fails the task, so Moodle lists it as failed and runs it
     * again. Mindfree, LCG-PRIV-005.
     *
     * @return void
     * @throws \moodle_exception When the erasure did not happen or could not be proven.
     */
    public function execute(): void {
        $data = (array)$this->get_custom_data();
        $id = 'task' . ($this->get_id() ?: md5(json_encode($data)));
        $owners = $this->owners($data);
        $receipt = [
            'userids' => array_keys($owners),
            'requested' => array_sum(array_map('count', $owners)),
            'erased' => null,
            'remaining' => null,
            'status' => erasure_receipt::STATUS_PENDING,
            'reason' => erasure_receipt::REASON_UNREACHABLE,
            'timecreated' => erasure_receipt::all()[$id]['timecreated'] ?? time(),
            'timecompleted' => 0,
        ];
        if (!isset($data['userid']) && !empty($data['threadids']) && $owners === []) {
            // Queued by release 2.0.15 or 2.0.16 without the owners, which the service needs.
            mtrace('The threads of this task were queued without their owners and cannot be erased at the service.');
            $receipt['reason'] = erasure_receipt::REASON_NO_OWNERS;
            $this->record_pending($id, $receipt);
            return;
        }
        try {
            $service = new remote_data_service();
            $receipt['erased'] = $this->erase($service, $data, $owners);
            $receipt['remaining'] = $this->remaining($service, $data, $owners);
        } catch (\moodle_exception $e) {
            if (!remote_data_service::is_contract_error($e)) {
                erasure_receipt::save($id, $receipt);
                throw $e;
            }
            mtrace('The course service did not confirm the erasure: ' . $e->getMessage());
            $receipt['reason'] = erasure_receipt::REASON_REFUSED;
            $this->fail_pending($id, $receipt);
        }
        if ($receipt['requested'] > 0 && $receipt['erased'] === 0) {
            $receipt['reason'] = erasure_receipt::REASON_NOTHING_ERASED;
            $this->fail_pending($id, $receipt);
        }
        if ($receipt['remaining'] > 0) {
            $receipt['reason'] = erasure_receipt::REASON_DATA_LEFT;
            $this->fail_pending($id, $receipt);
        }
        $receipt['status'] = erasure_receipt::STATUS_COMPLETE;
        $receipt['reason'] = '';
        $receipt['timecompleted'] = time();
        erasure_receipt::save($id, $receipt);
        mtrace("Threads erased at the course service: {$receipt['erased']}; entries left after verifying: 0.");
    }

    /**
     * Record a pending receipt, raise the alert and fail the task so it is not closed.
     *
     * @param string $id Receipt id.
     * @param array $receipt Receipt, with its reason.
     * @return never
     * @throws \moodle_exception Always.
     */
    private function fail_pending(string $id, array $receipt): void {
        $this->record_pending($id, $receipt);
        throw new \moodle_exception('error_remote_erase_pending', 'local_coursegen', '', $receipt['reason']);
    }

    /**
     * Record a pending receipt and raise the alert.
     *
     * @param string $id Receipt id.
     * @param array $receipt Receipt, with its reason.
     * @return void
     */
    private function record_pending(string $id, array $receipt): void {
        erasure_receipt::save($id, $receipt);
        remote_erasure_pending::create([
            'other' => ['receiptid' => $id, 'reason' => $receipt['reason']],
        ])->trigger();
    }

    /**
     * Who the task erases and which threads it names for each: user id => thread ids (string[]).
     *
     * @param array $data Custom data of the task.
     * @return array
     */
    private function owners(array $data): array {
        if (isset($data['userid'])) {
            return [(int)$data['userid'] => self::strings($data['threadids'] ?? [])];
        }
        return self::threads_by_user($data['threadsbyuser'] ?? []);
    }

    /**
     * Send the erasure the custom data describes.
     *
     * @param remote_data_service $service
     * @param array $data Custom data of the task.
     * @param array $owners User id => thread ids.
     * @return int Number of threads the service cleared.
     */
    private function erase(remote_data_service $service, array $data, array $owners): int {
        if (isset($data['userid'])) {
            return $service->erase_user((int)$data['userid'], $owners[(int)$data['userid']]);
        }
        return $service->erase_threads($owners);
    }

    /**
     * Ask the service for an export and count what is still there.
     *
     * A person erased as a whole must have nothing left; named threads must have no entry left.
     *
     * @param remote_data_service $service
     * @param array $data Custom data of the task.
     * @param array $owners User id => thread ids.
     * @return int Entries left.
     */
    private function remaining(remote_data_service $service, array $data, array $owners): int {
        $left = 0;
        foreach ($owners as $userid => $threadids) {
            $named = isset($data['userid']) ? null : $threadids;
            $left += $service->remaining_after_erase((int)$userid, $named);
        }
        return $left;
    }

    /**
     * Rebuild the user id => thread ids map from the stored custom data.
     *
     * @param mixed $stored The map as stored: an object or array keyed by user id.
     * @return array Map of user id => thread ids (string[]).
     */
    private static function threads_by_user($stored): array {
        $threadsbyuser = [];
        foreach ((array)$stored as $userid => $threadids) {
            $threadsbyuser[(int)$userid] = self::strings($threadids);
        }
        return $threadsbyuser;
    }

    /**
     * Thread ids as strings.
     *
     * @param mixed $threadids Stored list of thread ids.
     * @return string[]
     */
    private static function strings($threadids): array {
        $list = (array)$threadids;
        $strings = array_map('strval', $list);
        return array_values($strings);
    }
}
