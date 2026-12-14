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
 * The activities of a free course that the service tries again or gives up on, and the steps of its run it tries again.
 *
 * `activity_retry` and `activity_retry_wait` put the card of the activity in the retrying state with its attempt and
 * the wait counted down; `activity_progress_failed` puts it in the not generated state: it is not done and is not
 * counted, the run then ends with a retryable `failed` and its Retry button makes what is missing. `activity_reask` puts
 * on the card which part of the activity is asked again; `step_retry` puts on the status line of the thread which step
 * is tried again, with its wait counted down until the next event.
 *
 * @module     local_coursegen/local/courseai/stream/handlers-retry
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import RetryCountdown, {notGeneratedText} from 'local_coursegen/local/courseai/stream/retry-countdown';
import {reaskText, StepRetryCountdown} from 'local_coursegen/local/courseai/stream/retry-steps';
import {showWorkingIndicator} from 'local_coursegen/local/courseai/ui/feedback-progress';

/** @type {StepRetryCountdown|null} The countdown of a step tried again, at most one. */
let stepCountdown = null;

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
 * Show a label on the card of an activity once its sentence is known, unless another label took its place meanwhile.
 *
 * @param {Object} activity A tracked activity.
 * @param {Object} label The label put on it: {kind, text}.
 * @param {Promise<string>} sentence
 * @param {Object} ctx
 * @returns {Promise<void>}
 */
const fillLabel = async(activity, label, sentence, ctx) => {
    const text = await sentence;
    if (activity.label !== label) {
        return;
    }
    label.text = text;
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
    await fillLabel(activity, label, notGeneratedText(), ctx);
};

/**
 * Handle 'activity_reask': the card says which part of the activity is asked again and which attempt.
 *
 * @param {Object} data {index, part, number, attempt, of}
 * @param {Object} ctx
 * @returns {Promise<void>}
 */
export const handleActivityReask = async(data, ctx) => {
    const activity = trackedActivity(ctx.state, Number(data.index));
    if (!activity) {
        return;
    }
    dropLabel(activity);
    activity.status = 'retrying';
    const label = {kind: 'reask', text: ''};
    activity.label = label;
    await fillLabel(activity, label, reaskText(data), ctx);
};

/**
 * Stop counting down the wait of a step tried again: the run moved on.
 */
export const stopStepRetry = () => {
    if (stepCountdown) {
        stepCountdown.stop();
    }
    stepCountdown = null;
};

/**
 * Handle 'step_retry': the status line of the thread says which step is tried again and which attempt, and counts
 * the wait down.
 *
 * @param {Object} data {step, attempt, of, seconds}
 * @param {Object} ctx
 */
export const handleStepRetry = (data, ctx) => {
    stopStepRetry();
    stepCountdown = new StepRetryCountdown(data, (text) => showWorkingIndicator(ctx.texts || {}, text));
    stepCountdown.start();
};
