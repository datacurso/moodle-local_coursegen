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
/**
 * What the stream says about an activity of a template run tried again, applied to its row and its entry of the thread:
 * the activity is retried (its attempt, the wait counted down on the row), the AI service asks to wait inside it, or
 * one of its parts is asked again. A wait or a part asked again is told inside the attempt the retries of the activity
 * reached, never with a counter of its own, the same on the row and in the entry: "Retrying (attempt 4 of 10) · fixing
 * question 3…", or "Fixing question 3…" before any retry; "Retrying (attempt 4 of 10) · waiting for the AI service…
 * in S s", or "Waiting for the AI service… in S s".
 *
 * @module     local_coursegen/local/courseai/template/activity_retries
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {markRow} from 'local_coursegen/local/courseai/template/row_status';
import {showRowReask, showRowRetry} from 'local_coursegen/local/courseai/template/row_labels';
import {tellReask, tellRetry, tellWait} from 'local_coursegen/local/courseai/template/activity_notes';
import {activityAttemptOf} from 'local_coursegen/local/courseai/stream/retry-steps';

/** @type {Map<string, {attempt: number, of: number}>} The attempt the retries of each activity reached, by uid. */
const attempts = new Map();

/**
 * The activity starts again, is made or is given up: the attempt its retries reached is forgotten.
 *
 * @param {string|number} uid
 */
export const forgetAttempt = (uid) => {
    attempts.delete(String(uid));
};

/**
 * A new pass over the activities starts: no activity has been retried in it yet.
 */
export const forgetAllAttempts = () => {
    attempts.clear();
};

/**
 * An attempt of one activity failed and it is tried again: its row says which attempt and counts the wait down, and
 * the thread tells why.
 *
 * @param {Object} data An activity_retry event: {uid, name, attempt, of, seconds, code}.
 * @returns {string} ''
 */
export const retryActivity = (data) => {
    attempts.set(String(data.uid), activityAttemptOf(data));
    markRow(data.uid, 'retrying');
    showRowRetry(data);
    tellRetry(data).catch(() => undefined);
    return '';
};

/**
 * The AI service asked to wait inside one activity: its row, and the entry of its retries in the thread, tell the wait
 * counted down inside the attempt of the activity, never with a counter of its own.
 *
 * @param {Object} data An activity_retry_wait event: {uid, name, seconds}.
 * @returns {string} ''
 */
export const waitActivity = (data) => {
    const attempt = attempts.get(String(data.uid)) || null;
    markRow(data.uid, 'retrying');
    showRowRetry(data, attempt);
    tellWait(data, attempt);
    return '';
};

/**
 * One part of an activity is asked again because its answer had a problem: its row says which part, inside the attempt
 * of the activity when it was retried, and the entry of those retries in the thread says the same.
 *
 * @param {Object} data An activity_reask event: {uid, part, number}.
 * @returns {string} ''
 */
export const reaskActivity = (data) => {
    const attempt = attempts.get(String(data.uid)) || null;
    markRow(data.uid, 'retrying');
    showRowReask(data, attempt).catch(() => undefined);
    tellReask(data, attempt).catch(() => undefined);
    return '';
};
