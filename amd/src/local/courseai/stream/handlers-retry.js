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
 * on the card which part of the activity is asked again, inside the attempt of the activity when it was retried;
 * `activity_skipped` marks one the person chose to go on
 * without; `step_retry` puts on the status line of the thread which step
 * is tried again, with its wait counted down until the next event.
 *
 * @module     local_coursegen/local/courseai/stream/handlers-retry
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {knownNotGeneratedText, notGeneratedText} from 'local_coursegen/local/courseai/stream/retry-countdown';
import {activityCountdown} from 'local_coursegen/local/courseai/stream/wait-countdown';
import {
    activityAttemptOf, isActivityRetryEvent, reaskText, StepRetryCountdown,
} from 'local_coursegen/local/courseai/stream/retry-steps';
import {getString} from 'core/str';
import {rememberGivenUp, tellSkipped} from 'local_coursegen/local/courseai/stream/given-up-notes';
import {showWorkingIndicator} from 'local_coursegen/local/courseai/ui/feedback-progress';

/** @type {StepRetryCountdown|null} The countdown of a step tried again, at most one. */
let stepCountdown = null;
/** The texts of the run whose step is tried again: the status line goes back to their working text. */
let stepTexts = {};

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
 * An activity starts again or is made: its card has no retry or not generated label any more, and the attempt its
 * retries reached is forgotten.
 *
 * @param {Object} state
 * @param {number} index Flat index of the activity.
 */
export const clearActivityLabel = (state, index) => {
    const activity = trackedActivity(state, index);
    if (activity) {
        dropLabel(activity);
        activity.attempt = null;
    }
};

/**
 * Handle 'activity_retry' and 'activity_retry_wait': the card shows the activity retrying, which attempt it is and
 * the wait counted down. A retry of the activity (not a wait of the AI service inside it) is the attempt its parts
 * asked again and its waits are told in; a wait has no counter of its own.
 *
 * @param {Object} data {type, index, name, attempt, of, seconds}
 * @param {Object} ctx
 */
export const handleActivityRetry = (data, ctx) => {
    const activity = trackedActivity(ctx.state, Number(data.index));
    if (!activity) {
        return;
    }
    dropLabel(activity);
    if (isActivityRetryEvent(data)) {
        activity.attempt = activityAttemptOf(data);
    }
    activity.status = 'retrying';
    const label = {kind: 'retrying', text: ''};
    activity.label = label;
    activity.retryCountdown = activityCountdown(data, (text) => {
        label.text = text;
        ctx.renderTracker();
    }, activity.attempt || null);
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
 * Handle 'activity_progress_failed': the card shows the activity was not generated, at once when the sentence was read
 * before (each retry reads it). It is not done and not counted.
 *
 * @param {Object} data {index, name, code}
 * @param {Object} ctx
 * @returns {Promise<void>}
 */
export const handleActivityProgressFailed = async(data, ctx) => {
    // The thread already says this activity was not generated: the end of the run does not add a generic failure.
    ctx.state.activityGivenUp = true;
    rememberGivenUp(data, ctx.state);
    const activity = trackedActivity(ctx.state, Number(data.index));
    if (!activity) {
        return;
    }
    dropLabel(activity);
    activity.status = 'failed';
    const label = {kind: 'failed', text: knownNotGeneratedText()};
    activity.label = label;
    ctx.renderTracker();
    if (label.text !== '') {
        return;
    }
    await fillLabel(activity, label, notGeneratedText(), ctx);
};

/**
 * Handle 'activity_skipped': the person chose to go on without an activity given up. Its card reads «Se omitirá» and
 * its one message in the thread says it will not be created.
 *
 * @param {Object} data {index, name, reason}
 * @param {Object} ctx
 * @returns {Promise<void>}
 */
export const handleActivitySkipped = async(data, ctx) => {
    const told = tellSkipped(data, ctx);
    const activity = trackedActivity(ctx.state, Number(data.index));
    if (activity) {
        dropLabel(activity);
        activity.status = 'failed';
        const label = {kind: 'skipped', text: ''};
        activity.label = label;
        await fillLabel(activity, label, getString('courseai_activity_skipped', 'local_coursegen'), ctx);
    }
    await told;
};

/**
 * Handle 'activity_reask': the card says which part of the activity is asked again, inside the attempt of the
 * activity when it was retried, with no counter of its own.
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
    await fillLabel(activity, label, reaskText(data, activity.attempt || null), ctx);
};

/**
 * Stop counting down the wait of a step tried again: the run moved on, so the status line goes back to saying that
 * the AI is working instead of keeping the last second of the wait frozen. With no step tried again nothing changes.
 */
export const stopStepRetry = () => {
    if (!stepCountdown) {
        return;
    }
    stepCountdown.stop();
    stepCountdown = null;
    showWorkingIndicator(stepTexts, stepTexts.courseai_log_ai_working);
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
    stepTexts = ctx.texts || {};
    stepCountdown = new StepRetryCountdown(data, (text) => showWorkingIndicator(ctx.texts || {}, text));
    stepCountdown.start();
};
