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
 * The activities of a free course that the service tries again or gives up on.
 *
 * `activity_retry` and `activity_retry_wait` put the card of the activity in the retrying state with its attempt and
 * the wait counted down; `activity_progress_failed` puts it in the not generated state: it is not done and is not
 * counted, the run then ends with a retryable `failed` and its Retry button makes what is missing.
 *
 * @module     local_coursegen/local/courseai/stream/handlers-retry
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import RetryCountdown, {notGeneratedText} from 'local_coursegen/local/courseai/stream/retry-countdown';

/**
 * The tracked activity at a flat index, or null.
 *
 * @param {Object} state
 * @param {number} index
 * @returns {Object|null}
 */
const trackedActivity = (state, index) => {
    const tracker = state.generationTracker;
    if (!tracker || !Array.isArray(tracker.flat) || !(index >= 0) || index >= tracker.flat.length) {
        return null;
    }
    return tracker.flat[index] || null;
};

/**
 * Stop the countdown of a tracked activity and drop its label.
 *
 * @param {Object} activity A tracked activity.
 */
const dropLabel = (activity) => {
    if (activity.retryCountdown) {
        activity.retryCountdown.stop();
    }
    activity.retryCountdown = null;
    activity.label = null;
};

/**
 * An activity starts again or is made: its card has no retry or not generated label any more.
 *
 * @param {Object} state
 * @param {number} index Flat index of the activity.
 */
export const clearActivityLabel = (state, index) => {
    const activity = trackedActivity(state, index);
    if (activity) {
        dropLabel(activity);
    }
};

/**
 * Handle 'activity_retry' and 'activity_retry_wait': the card shows the activity retrying, which attempt it is and
 * the wait counted down.
 *
 * @param {Object} data {index, name, attempt, of, seconds}
 * @param {Object} ctx
 */
export const handleActivityRetry = (data, ctx) => {
    const activity = trackedActivity(ctx.state, Number(data.index));
    if (!activity) {
        return;
    }
    dropLabel(activity);
    activity.status = 'retrying';
    const label = {kind: 'retrying', text: ''};
    activity.label = label;
    activity.retryCountdown = new RetryCountdown(data, (text) => {
        label.text = text;
        ctx.renderTracker();
    });
    activity.retryCountdown.start();
    ctx.renderTracker();
};

/**
 * Handle 'activity_progress_failed': the card shows the activity was not generated. It is not done and not counted.
 *
 * @param {Object} data {index, name, code}
 * @param {Object} ctx
 * @returns {Promise<void>}
 */
export const handleActivityProgressFailed = async(data, ctx) => {
    const activity = trackedActivity(ctx.state, Number(data.index));
    if (!activity) {
        return;
    }
    dropLabel(activity);
    activity.status = 'failed';
    const label = {kind: 'failed', text: ''};
    activity.label = label;
    ctx.renderTracker();
    const text = await notGeneratedText();
    if (activity.label !== label) {
        return;
    }
    label.text = text;
    ctx.renderTracker();
};
