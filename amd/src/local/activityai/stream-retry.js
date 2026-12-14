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
 * The status line of an Activity AI run while the service tries the activity again: "Retrying (attempt N of 10)… in
 * S s", counted down every second. The next event of the stream, or its end, stops the countdown.
 *
 * @module     local_coursegen/local/activityai/stream-retry
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import RetryCountdown from 'local_coursegen/local/courseai/stream/retry-countdown';

export {isRetryEvent} from 'local_coursegen/local/courseai/stream/retry-countdown';

/** @type {RetryCountdown|null} The countdown on show, at most one. */
let countdown = null;

/**
 * Stop the countdown on show, if any.
 */
export const stopRetry = () => {
    if (countdown) {
        countdown.stop();
    }
    countdown = null;
};

/**
 * Write one sentence on the status line of a run, when it still exists.
 *
 * @param {StateManager} stateManager
 * @param {number} runid
 * @param {string} text
 */
const writeStatus = (stateManager, runid, text) => {
    const run = stateManager.state.runs.get(runid);
    if (!run) {
        return;
    }
    stateManager.setReadOnly(false);
    run.status = text;
    stateManager.setReadOnly(true);
};

/**
 * The service tries the activity again: its status line says which attempt and counts the wait down.
 *
 * @param {StateManager} stateManager
 * @param {number} runid
 * @param {Object} data An activity_retry or activity_retry_wait event: {attempt, of, seconds}.
 */
export const showRetry = (stateManager, runid, data) => {
    stopRetry();
    countdown = new RetryCountdown(data, (text) => writeStatus(stateManager, runid, text));
    countdown.start();
};
