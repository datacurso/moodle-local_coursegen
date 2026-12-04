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
use local_coursegen\local\service\remote_data_service;
use local_coursegen\local\tenancy;

/**
 * Erases at the Datacurso course service the threads of a person or of a course that Moodle erased.
 *
 * Queued by the deletion (Privacy API, deleted user, deleted course) before the local rows that
 * hold the thread ids go, so a deletion never depends on the service being reachable at that
 * moment: a failed call throws and Moodle runs the task again later, up to its attempt limit. A
 * request the service rejects as not matching its contract fails the same way on every attempt,
 * so the task logs it and ends instead. Either way, the service deletes the threads when their
 * retention expires.
 *
 * Custom data, one of:
 * - userid (int) and threadids (string[]): a person, with the threads the plugin held for them;
 * - threadsbyuser (user id => string[]): named threads, grouped by the user who opened them.
 * Both carry tenantid, the tenant whose course service and licence hold the threads (Workplace),
 * resolved when the task is queued: the task runs from the cron, as a user of another tenant.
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
     * @param int|null $tenantid Tenant whose course service and licence hold the threads, or null for the current user's tenant.
     * @return void
     */
    public static function queue_user(int $userid, array $threadids, ?int $tenantid = null): void {
        $ids = array_values($threadids);
        $tenant = self::resolve_tenant($tenantid);
        $task = new self();
        $task->set_custom_data(['userid' => $userid, 'threadids' => $ids, 'tenantid' => $tenant]);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Queue the erasure of named threads; nothing is queued when there are none.
     *
     * @param array $threadsbyuser Map of user id => thread ids (string[]).
     * @param int|null $tenantid Tenant whose course service and licence hold the threads, or null for the current user's tenant.
     * @return void
     */
    public static function queue_threads(array $threadsbyuser, ?int $tenantid = null): void {
        if ($threadsbyuser === []) {
            return;
        }
        $tenant = self::resolve_tenant($tenantid);
        $task = new self();
        $task->set_custom_data(['threadsbyuser' => $threadsbyuser, 'tenantid' => $tenant]);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * The given tenant, or the current user's tenant when none is given.
     *
     * @param int|null $tenantid
     * @return int
     */
    private static function resolve_tenant(?int $tenantid): int {
        if ($tenantid !== null) {
            return $tenantid;
        }
        return tenancy::get_tenant_id();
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
     * Ask the service to erase the threads.
     *
     * @return void
     * @throws \moodle_exception When the service fails in a way a later attempt may not repeat.
     */
    public function execute(): void {
        $data = (array)$this->get_custom_data();
        try {
            $erased = $this->erase($data);
        } catch (\moodle_exception $e) {
            if (!remote_data_service::is_contract_error($e)) {
                throw $e;
            }
            mtrace('The course service rejected the erasure request; it is not retried: ' . $e->getMessage());
            return;
        }
        mtrace("Threads erased at the course service: {$erased}.");
    }

    /**
     * Send the erasure the custom data describes.
     *
     * @param array $data Custom data of the task.
     * @return int Number of threads the service cleared.
     */
    private function erase(array $data): int {
        $tenantid = null;
        if (isset($data['tenantid'])) {
            $tenantid = (int)$data['tenantid'];
        }
        $service = new remote_data_service(null, $tenantid);
        if (isset($data['userid'])) {
            $threadids = self::strings($data['threadids'] ?? []);
            return $service->erase_user((int)$data['userid'], $threadids);
        }
        if (!empty($data['threadids'])) {
            // Queued by release 2.0.15 or 2.0.16 without the owners, which the service needs.
            mtrace('The threads of this task were queued without their owners and cannot be erased at the service.');
        }
        $threadsbyuser = self::threads_by_user($data['threadsbyuser'] ?? []);
        return $service->erase_threads($threadsbyuser);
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
