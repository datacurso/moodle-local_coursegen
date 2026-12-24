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

use local_coursegen\local\models\course_session;
use local_coursegen\local\state_claim;

/**
 * Service class for handling course sessions using the persistent model.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_session_service {
    /**
     * Create a new course session from the given course form data.
     *
     * @param \stdClass $data Validated course form data.
     * @param int $userid User ID owning the session.
     * @param string $sessionid External session identifier.
     * @return course_session
     */
    public static function create_from_form_data(\stdClass $data, int $userid, string $sessionid): course_session {
        $courseid = !empty($data->id) ? (int)$data->id : null;

        $record = (object) [
            'courseid' => $courseid,
            'userid' => $userid,
            'session_id' => $sessionid,
            'status' => course_session::STATUS_PENDING,
            'coursedata' => json_encode($data, JSON_UNESCAPED_UNICODE),
        ];

        $session = new course_session(0, $record);
        $session->create();

        return $session;
    }

    /**
     * Update the status of a course session.
     *
     * @param int $id Session record ID.
     * @param int $status New status (use course_session::STATUS_* constants).
     * @return void
     */
    public static function update_status(int $id, int $status): void {
        $session = new course_session($id);
        $session->set('status', $status);
        $session->set('timemodified', time());
        $session->update();
    }

    /**
     * Whether a session can still be continued: given feedback or turned into a course.
     *
     * A pending session is open. A failed one is too, so the user may try again after a
     * creation or an import that failed. A session being created, being imported or
     * already created is not.
     *
     * @param course_session $session Session to check.
     * @return bool
     */
    public static function is_open(course_session $session): bool {
        return in_array((int)$session->get('status'), course_session::OPEN_STATUSES, true);
    }

    /**
     * Refuse a session that can no longer be continued.
     *
     * Every endpoint that continues a session calls it before anything leaves the site
     * or is changed (Mindfree LCG-SEC-010, LCG-SEC-011, LCG-SEC-016).
     *
     * @param course_session $session Session to check.
     * @return void
     * @throws \moodle_exception error_session_not_open when the session is not open.
     */
    public static function require_open(course_session $session): void {
        if (!self::is_open($session)) {
            throw new \moodle_exception('error_session_not_open', 'local_coursegen');
        }
    }

    /**
     * Claim an open session for its creation, as one step.
     *
     * The session is read again under its lock and moved to STATUS_CREATING, so a second
     * request on the same session, at the same time or later, finds it creating or created
     * and is refused before it fetches the result or creates any course.
     *
     * @param int $id Session record ID.
     * @return int Status the session had, for release_claim().
     * @throws \moodle_exception error_session_not_open when the session is not open.
     */
    public static function claim_for_creation(int $id): int {
        return state_claim::run('session_' . $id, function () use ($id): int {
            $session = new course_session($id);
            self::require_open($session);
            $previous = (int)$session->get('status');
            // The course of an earlier attempt must not count for this claim.
            self::record_created_course($id, null);
            self::update_status($id, course_session::STATUS_CREATING);
            return $previous;
        });
    }

    /**
     * Record the course the current creation of a session has made.
     *
     * @param int $id Session record ID.
     * @param int|null $courseid Course created, or null to forget the one of an earlier attempt.
     * @return void
     */
    public static function record_created_course(int $id, ?int $courseid): void {
        $session = new course_session($id);
        $data = json_decode((string)$session->get('coursedata'), true) ?: [];
        unset($data['createdcourseid']);
        if ($courseid !== null) {
            $data['createdcourseid'] = $courseid;
            $session->set('courseid', $courseid);
        }
        $session->set('coursedata', json_encode($data, JSON_UNESCAPED_UNICODE));
        $session->update();
    }

    /**
     * Give back a claim when the creation stopped before it started.
     *
     * Only a session still creating is put back: a creation that ran records its own
     * outcome (created or failed).
     *
     * @param int $id Session record ID.
     * @param int $previous Status returned by claim_for_creation().
     * @return void
     */
    public static function release_claim(int $id, int $previous): void {
        state_claim::run('session_' . $id, function () use ($id, $previous): void {
            $session = course_session::get_record(['id' => $id]);
            if ($session && (int)$session->get('status') === course_session::STATUS_CREATING) {
                self::update_status($id, $previous);
            }
        });
    }

    /**
     * Get a course planning session for the given user.
     *
     * @param int $id Session record ID.
     * @param int $userid User ID.
     * @return course_session
     */
    public static function get_user_session(int $id, int $userid): course_session {
        $session = course_session::get_record([
            'id' => $id,
            'userid' => $userid,
        ]);

        if (!$session) {
            throw new \moodle_exception('error_no_session_found', 'local_coursegen');
        }

        return self::recover_stale_claim($session);
    }

    /**
     * Close a session whose creation was left half-way by a dead request.
     *
     * A session still creating after state_claim::STALE_AFTER seconds is marked created when
     * that creation had recorded its course, whose content may be incomplete, and failed, so
     * the user can retry, when it had not. It is read again under its lock: of two
     * requests recovering it, the second changes nothing. Interrupted imports have their own
     * recovery (course_import_service::recover_interrupted_imports()).
     *
     * @param course_session $session Session as just read.
     * @return course_session The session as it is now.
     */
    private static function recover_stale_claim(course_session $session): course_session {
        if (!self::is_stale_claim($session)) {
            return $session;
        }
        $id = (int)$session->get('id');
        return state_claim::run('session_' . $id, function () use ($id): course_session {
            $current = new course_session($id);
            if (self::is_stale_claim($current)) {
                self::update_status($id, self::has_created_course($current)
                    ? course_session::STATUS_CREATED : course_session::STATUS_FAILED);
            }
            return new course_session($id);
        });
    }

    /**
     * Whether the last creation of a session recorded a course that still exists.
     *
     * @param course_session $session Session to check.
     * @return bool
     */
    private static function has_created_course(course_session $session): bool {
        global $DB;
        $data = json_decode((string)$session->get('coursedata'), true);
        $courseid = (int)($data['createdcourseid'] ?? 0);
        return $courseid > 0 && $DB->record_exists('course', ['id' => $courseid]);
    }

    /**
     * Whether a session holds a creation claim that expired.
     *
     * @param course_session $session Session to check.
     * @return bool
     */
    private static function is_stale_claim(course_session $session): bool {
        return (int)$session->get('status') === course_session::STATUS_CREATING
            && state_claim::is_stale((int)$session->get('timemodified'));
    }

    /**
     * Whether a user may view the stored syllabus file of a planning session.
     *
     * Allowed for the session owner, or for holders of the
     * local/coursegen:view_syllabus capability in the system context.
     *
     * @param int $sessionid Session record ID (syllabus file item id).
     * @param int $userid User ID requesting access.
     * @return bool
     */
    public static function can_view_syllabus(int $sessionid, int $userid): bool {
        $session = course_session::get_record(['id' => $sessionid]);
        if (!$session) {
            return false;
        }

        if ((int)$session->get('userid') === $userid) {
            return true;
        }

        return has_capability('local/coursegen:view_syllabus', \context_system::instance(), $userid);
    }

    /**
     * Get in-progress course sessions for a user.
     *
     * @param int $userid User ID.
     * @param int $limit Max records (0 = no limit).
     * @param bool $includecreated Whether to include CREATED sessions.
     * @return array List of course_session objects.
     */
    public static function get_user_inprogress_sessions(int $userid, int $limit = 0, bool $includecreated = false): array {
        global $DB;

        if ($includecreated) {
            $where = 'userid = ?';
            $params = [$userid];
        } else {
            $where = 'userid = ? AND status != ?';
            $params = [$userid, course_session::STATUS_CREATED];
        }

        $records = $DB->get_records_select(
            'local_coursegen_course_sessions',
            $where,
            $params,
            'timecreated DESC'
        );

        $sessions = [];
        $count = 0;
        foreach ($records as $record) {
            if ($limit > 0 && $count >= $limit) {
                break;
            }
            $sessions[] = new course_session(0, $record);
            $count++;
        }
        return $sessions;
    }
}
