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
 * The words of a wait the AI service asks for inside an activity, in template, free course and activity mode. The
 * wait has no attempt counter of its own: it is a detail of the attempt the activity is in, "Waiting for the AI
 * service… in S s", or "Retrying (attempt 4 of 10) · waiting for the AI service… in S s" once the activity was
 * retried, with the seconds counting down to zero.
 *
 * @module     local_coursegen/local/courseai/stream/wait-countdown
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {RetryCountdown} from 'local_coursegen/local/courseai/stream/retry-countdown';

const COMPONENT = 'local_coursegen';

/**
 * Whether a stream event tells that the AI service asked to wait inside an activity.
 *
 * @param {Object} data A stream event.
 * @returns {boolean}
 */
export const isWaitEvent = (data) => Boolean(data) && data.type === 'activity_retry_wait';

/**
 * The language string, and its values, that words a wait of the AI service with some seconds left, inside the attempt
 * of the activity when it was retried, with no counter of the wait itself.
 *
 * @param {number} seconds Seconds left of the wait.
 * @param {{attempt: number, of: number}|null} [attempt] The attempt the retries of the activity reached.
 * @returns {{key: string, param: Object}}
 */
export const waitWording = (seconds, attempt = null) => {
    const param = attempt ? {attempt: Number(attempt.attempt) || 1, of: Number(attempt.of) || 1} : {};
    const key = attempt ? 'courseai_activity_retrying_waiting' : 'courseai_activity_waiting';
    if (seconds > 0) {
        param.seconds = seconds;
        return {key, param};
    }
    return {key: `${key}_now`, param};
};

/**
 * Tells one wait of the AI service inside an activity, again every second, inside the attempt of the activity.
 */
export class WaitCountdown extends RetryCountdown {
    /**
     * @param {Object} data An activity_retry_wait event: {seconds}.
     * @param {Function} onText Receives each sentence, the first one at once.
     * @param {{attempt: number, of: number}|null} attempt The attempt the retries of the activity reached.
     * @param {number} [now] Milliseconds since the epoch the wait starts from.
     */
    constructor(data, onText, attempt, now = Date.now()) {
        super(data, onText, now);
        this.attempt = attempt;
    }

    /**
     * The sentence of the wait with some seconds left.
     *
     * @param {number} seconds
     * @returns {Promise<string>}
     */
    sentence(seconds) {
        const {key, param} = waitWording(seconds, this.attempt);
        return getString(key, COMPONENT, param);
    }
}

/**
 * The countdown of an activity_retry or activity_retry_wait event: a wait is told inside the attempt of the activity.
 *
 * @param {Object} data An activity_retry or activity_retry_wait event.
 * @param {Function} onText Receives each sentence.
 * @param {{attempt: number, of: number}|null} [attempt] The attempt the retries of the activity reached.
 * @returns {RetryCountdown}
 */
export const activityCountdown = (data, onText, attempt = null) => (isWaitEvent(data)
    ? new WaitCountdown(data, onText, attempt) : new RetryCountdown(data, onText));
