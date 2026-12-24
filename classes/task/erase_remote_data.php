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
use local_coursegen\event\remote_erasure_completed;
use local_coursegen\event\remote_erasure_pending;
use local_coursegen\local\service\remote_data_service;
use local_coursegen\local\tenancy;

/**
 * Erases at the Datacurso course service the threads of a person or of a course that Moodle erased.
 *
 * Queued by the deletion (Privacy API, deleted user, deleted course) before the local rows that
 * hold the thread ids go, so a deletion never depends on the service being reachable at that
 * moment: a failed call throws and Moodle runs the task again later, up to its attempt limit. The
 * task is never closed on a refusal or when a verification export still shows the data: it
 * fires remote_erasure_pending and fails, so Moodle lists it as a failed task. A confirmed and
 * verified erasure fires remote_erasure_completed, the receipt kept in the standard log. The service
 * deletes the threads when their retention expires in any case.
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
     * Ask the service to erase the threads, verify it, and log the outcome per person.
     *
     * The standard log is the receipt: for each person a confirmed and verified erasure fires
     * remote_erasure_completed, with the counts (requested, erased, remaining after verifying) and
     * the person as related user. A refusal, or data the verification export still shows, fires
     * remote_erasure_pending and fails the task, so Moodle lists it as failed and runs it again.
     * Zero threads cleared is complete when the export shows nothing left (the service may have
     * purged them already). Mindfree, LCG-PRIV-005.
     *
     * @return void
     * @throws \moodle_exception When the erasure did not happen or could not be proven.
     */
    public function execute(): void {
        $data = (array)$this->get_custom_data();
        $owners = $this->owners($data);
        if (!isset($data['userid']) && !empty($data['threadids']) && $owners === []) {
            // Queued by release 2.0.15 or 2.0.16 without the owners, which the service needs.
            mtrace('The threads of this task were queued without their owners and cannot be erased at the service.');
            $this->log(remote_erasure_pending::class, null, [
                'status' => 'pending', 'reason' => 'no_owners', 'requested' => count(self::strings($data['threadids'])),
            ]);
            return;
        }
        $tenantid = isset($data['tenantid']) ? (int)$data['tenantid'] : null;
        $service = new remote_data_service(null, $tenantid);
        $pending = null;
        foreach ($owners as $userid => $threadids) {
            $outcome = $this->erase_owner($service, (int)$userid, $threadids, isset($data['userid']));
            $this->log($outcome['event'], (int)$userid, $outcome['other']);
            mtrace("Erasure at the course service for a user: {$outcome['other']['status']}, "
                . "erased {$outcome['other']['erased']}, left {$outcome['other']['remaining']}.");
            $pending ??= $outcome['other']['reason'] ?? null;
        }
        if ($pending !== null) {
            throw new \moodle_exception('error_remote_erase_pending', 'local_coursegen', '', $pending);
        }
    }

    /**
     * Erase and verify the threads of one person.
     *
     * @param remote_data_service $service
     * @param int $userid
     * @param string[] $threadids Threads named for the person.
     * @param bool $wholeuser Whether everything of the person is erased (user scope).
     * @return array The event class to fire and its other data.
     * @throws \moodle_exception When the service cannot be reached; the task is retried.
     */
    private function erase_owner(remote_data_service $service, int $userid, array $threadids, bool $wholeuser): array {
        $other = ['status' => 'pending', 'requested' => count($threadids), 'erased' => 0, 'remaining' => 0];
        try {
            $other['erased'] = $wholeuser
                ? $service->erase_user($userid, $threadids)
                : $service->erase_threads([$userid => $threadids]);
            $other['remaining'] = $service->remaining_after_erase($userid, $wholeuser ? null : $threadids);
        } catch (\moodle_exception $e) {
            if (!remote_data_service::is_contract_error($e)) {
                throw $e;
            }
            mtrace('The course service did not confirm the erasure: ' . $e->getMessage());
            $other['reason'] = 'refused';
            return ['event' => remote_erasure_pending::class, 'other' => $other];
        }
        if ($other['remaining'] > 0) {
            $other['reason'] = 'data_left';
            return ['event' => remote_erasure_pending::class, 'other' => $other];
        }
        $other['status'] = 'complete';
        return ['event' => remote_erasure_completed::class, 'other' => $other];
    }

    /**
     * Fire an erasure event.
     *
     * @param string $eventclass remote_erasure_completed or remote_erasure_pending.
     * @param int|null $userid The person whose data was erased, if known.
     * @param array $other Status, counts and, when pending, the reason.
     * @return void
     */
    private function log(string $eventclass, ?int $userid, array $other): void {
        $params = ['other' => $other];
        if ($userid !== null) {
            $params['relateduserid'] = $userid;
        }
        $eventclass::create($params)->trigger();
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
