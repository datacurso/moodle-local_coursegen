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

namespace local_coursegen\local\service;

/**
 * Receipts of the erasures asked of the Datacurso course service.
 *
 * A receipt keeps the numbers (people, threads requested, threads the service cleared, entries the
 * verification export still showed) and the dates of one erasure task, and whether it is complete
 * or pending. It holds no content of the person. It is kept in a plugin setting, as a list capped
 * by age, so it needs no table; the Privacy API metadata declares it and the export of the person
 * includes it. Mindfree, LCG-PRIV-005.
 *
 * @package    local_coursegen
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class erasure_receipt {
    /** @var string The service confirmed, and the verification export shows nothing left. */
    public const STATUS_COMPLETE = 'complete';

    /** @var string The erasure did not happen or could not be proven; the task is not closed. */
    public const STATUS_PENDING = 'pending';

    /** @var string The service answered something other than a confirmation. */
    public const REASON_REFUSED = 'refused';

    /** @var string The service confirmed but cleared nothing although threads were named. */
    public const REASON_NOTHING_ERASED = 'nothing_erased';

    /** @var string The verification export still shows data of the erased threads. */
    public const REASON_DATA_LEFT = 'data_left';

    /** @var string The service could not be reached; the task is retried. */
    public const REASON_UNREACHABLE = 'unreachable';

    /** @var string The task has threads but no owners, so the service cannot be asked. */
    public const REASON_NO_OWNERS = 'no_owners';

    /** @var string Setting that holds the receipts as JSON. */
    private const SETTING = 'erasure_receipts';

    /** @var int Seconds a receipt is kept. */
    private const KEEP = YEARSECS;

    /**
     * Create or replace a receipt.
     *
     * @param string $id Receipt id (one per erasure task).
     * @param array $receipt Receipt fields.
     * @return void
     */
    public static function save(string $id, array $receipt): void {
        $receipts = self::all();
        $receipts[$id] = $receipt;
        set_config(self::SETTING, json_encode($receipts), 'local_coursegen');
    }

    /**
     * The receipts kept, keyed by id; the ones older than the retention are left out.
     *
     * @return array[]
     */
    public static function all(): array {
        $stored = json_decode((string)get_config('local_coursegen', self::SETTING), true);
        if (!is_array($stored)) {
            return [];
        }
        $limit = time() - self::KEEP;
        return array_filter($stored, fn($receipt) => (int)($receipt['timecreated'] ?? 0) >= $limit);
    }

    /**
     * Receipts that name a person.
     *
     * @param int $userid
     * @return array[] List of receipts.
     */
    public static function for_user(int $userid): array {
        $found = array_filter(self::all(), fn($receipt) => in_array($userid, $receipt['userids'] ?? [], true));
        return array_values($found);
    }

    /**
     * Receipts still pending.
     *
     * @return array[] Receipts keyed by id.
     */
    public static function pending(): array {
        return array_filter(self::all(), fn($receipt) => ($receipt['status'] ?? '') === self::STATUS_PENDING);
    }
}
