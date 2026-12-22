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

namespace local_coursegen\local;

/**
 * Runs the read and the change of a session or job state as one step.
 *
 * Two requests on the same planning session or module job must not both see it open and
 * both act on it. The DML API does not report how many rows an update changed, so the
 * check and the change run under a Moodle lock on the record instead: whoever takes the
 * lock first reads the state, changes it and releases the lock, and the other one then
 * reads the changed state and is refused.
 *
 * @package    local_coursegen
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class state_claim {
    /**
     * @var int Seconds after which a claimed session or job counts as left half-way by a
     * dead request (fatal error, killed process) and may be taken again. Far longer than
     * any creation or apply at work.
     */
    const STALE_AFTER = 3600;

    /** @var string Lock type of the claims. */
    private const LOCK_TYPE = 'local_coursegen_state';

    /** @var int Seconds to wait for a claim held by another request; a claim takes milliseconds. */
    private const LOCK_TIMEOUT = 5;

    /** @var int Seconds after which a claim left by a dead process is free again. */
    private const LOCK_MAX_LIFETIME = 60;

    /**
     * @var \core\lock\lock_factory|null Lock factory shared by the request.
     *
     * Shared on purpose: two factories on the same database connection would each grant
     * the same lock.
     */
    private static ?\core\lock\lock_factory $lockfactory = null;

    /**
     * Run a callback while holding the lock of a record.
     *
     * @param string $resource Name of the record, for example "session_12".
     * @param callable $callback Reads and changes the state; its return value is returned.
     * @return mixed What the callback returns.
     * @throws \moodle_exception error_state_busy when another request holds the record.
     */
    public static function run(string $resource, callable $callback) {
        $lock = self::factory()->get_lock($resource, self::LOCK_TIMEOUT, self::LOCK_MAX_LIFETIME);
        if ($lock === false) {
            throw new \moodle_exception('error_state_busy', 'local_coursegen');
        }
        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    /**
     * Whether a claim last changed at the given moment is too old to still be at work.
     *
     * @param int $timemodified Last change of the claimed record.
     * @return bool
     */
    public static function is_stale(int $timemodified): bool {
        return $timemodified < time() - self::STALE_AFTER;
    }

    /**
     * The lock factory of the claims.
     *
     * @return \core\lock\lock_factory
     */
    private static function factory(): \core\lock\lock_factory {
        if (self::$lockfactory === null) {
            self::$lockfactory = \core\lock\lock_config::get_lock_factory(self::LOCK_TYPE);
        }
        return self::$lockfactory;
    }
}
