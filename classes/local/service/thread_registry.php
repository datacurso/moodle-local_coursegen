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
 * Finds the ids of the course service threads the plugin opened, and whom each belongs to.
 *
 * A thread is a planning session (session_id of local_coursegen_course_sessions) or an activity
 * generation (job_id of local_coursegen_module_jobs). The course service keeps each thread under
 * the user who opened it, so a deletion that names threads has to name their owner as well.
 *
 * @package    local_coursegen
 * @copyright  2026 Datacurso
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class thread_registry {
    /** @var string[] Table => column that holds the thread id. */
    private const THREAD_COLUMNS = [
        'local_coursegen_course_sessions' => 'session_id',
        'local_coursegen_module_jobs' => 'job_id',
    ];

    /**
     * Ids of the threads the plugin holds rows for.
     *
     * @param array $conditions Conditions on the session and job tables (courseid, userid).
     * @return string[]
     */
    public static function thread_ids(array $conditions): array {
        $byuser = self::thread_ids_by_user($conditions);
        $ids = [];
        foreach ($byuser as $userthreads) {
            $ids = array_merge($ids, $userthreads);
        }
        $unique = array_unique($ids);
        return array_values($unique);
    }

    /**
     * Ids of the threads the plugin holds rows for, grouped by the user who opened them.
     *
     * @param array $conditions Conditions on the session and job tables (courseid, userid).
     * @return array Map of user id => thread ids (string[]); users without threads are left out.
     */
    public static function thread_ids_by_user(array $conditions): array {
        $byuser = [];
        foreach (self::THREAD_COLUMNS as $table => $column) {
            $byuser = self::add_threads_of_table($byuser, $table, $column, $conditions);
        }
        return $byuser;
    }

    /**
     * Add to the map the threads one table holds for the conditions.
     *
     * @param array $byuser Map of user id => thread ids collected so far.
     * @param string $table Table that holds the threads.
     * @param string $column Column of the table that holds the thread id.
     * @param array $conditions Conditions on the table.
     * @return array The map with the threads of the table added.
     */
    private static function add_threads_of_table(array $byuser, string $table, string $column, array $conditions): array {
        global $DB;

        $where = self::where($conditions);
        $rows = $DB->get_recordset_select($table, $where, $conditions, 'id', "id, userid, {$column} AS threadid");
        foreach ($rows as $row) {
            $byuser = self::add_thread($byuser, (int)$row->userid, (string)$row->threadid);
        }
        $rows->close();
        return $byuser;
    }

    /**
     * Add one thread to the map, once, unless its id is empty.
     *
     * @param array $byuser Map of user id => thread ids.
     * @param int $userid User who opened the thread.
     * @param string $threadid Thread id.
     * @return array The map with the thread added.
     */
    private static function add_thread(array $byuser, int $userid, string $threadid): array {
        if ($threadid === '') {
            return $byuser;
        }
        $userthreads = $byuser[$userid] ?? [];
        if (in_array($threadid, $userthreads, true)) {
            return $byuser;
        }
        $userthreads[] = $threadid;
        $byuser[$userid] = $userthreads;
        return $byuser;
    }

    /**
     * SQL condition matching the given fields.
     *
     * @param array $conditions
     * @return string
     */
    private static function where(array $conditions): string {
        $fields = array_keys($conditions);
        $parts = [];
        foreach ($fields as $field) {
            $parts[] = "$field = :$field";
        }
        if ($parts === []) {
            return '1 = 1';
        }
        return implode(' AND ', $parts);
    }
}
