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
 * S s", counted down every second, and a wait of the AI service inside it as a detail of that attempt; while it asks
 * one part of the activity again: "Fixing chapter 2…", or, once the activity was retried, "Retrying (attempt 4 of 10)
 * · fixing chapter 2…" on the line of its retries; and while it tries a step of the run again: "Retrying the course
 * plan (attempt 2 of 3)… in S s". A countdown is one line that changes in place; the next event of the stream, or its
 * end, stops it and leaves the line said once. The retries of the activity are one line however many there are, and
 * so are those of one step or one part.
 *
 * @module     local_coursegen/local/activityai/stream-retry
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {isRetryEvent} from 'local_coursegen/local/courseai/stream/retry-countdown';
import {activityCountdown} from 'local_coursegen/local/courseai/stream/wait-countdown';
import {
    activityAttemptOf, isActivityRetryEvent, isReaskEvent, isStepRetryEvent, reaskText, StepRetryCountdown,
} from 'local_coursegen/local/courseai/stream/retry-steps';

export {isRetryEvent};

/**
 * The countdown on show, at most one, with the run it is on, the key of its line and its last sentence, without the
 * seconds, once read.
 *
 * @type {{countdown: RetryCountdown, stateManager: StateManager, runid: number, key: string, last: string}|null}
 */
let active = null;
/** Grows each time what is on show is stopped: a sentence still being worded for an older event is not written. */
let shown = 0;
/** The key of the one line of a run that tells the retries of its activity, changed in place. */
export const ACTIVITY_RETRY_KEY = 'activity-retry';
/** @type {Map<number, {attempt: number, of: number}>} The attempt the retries of the activity of each run reached. */
const attempts = new Map();

/**
 * Write one sentence on the status line of a run, when it still exists.
 *
 * @param {StateManager} stateManager
 * @param {number} runid
 * @param {string} text
 * @param {string} key The key of the line that changes in place.
 */
const writeStatus = (stateManager, runid, text, key) => {
    const run = stateManager.state.runs.get(runid);
    if (!run) {
        return;
    }
    stateManager.setReadOnly(false);
    run.status = text;
    run.statuskey = key;
    stateManager.setReadOnly(true);
};

/**
 * Stop the countdown on show, if any. Its line is left said once, with its sentence without the seconds, when the
 * wait had not run out yet.
 */
export const stopRetry = () => {
    shown++;
    const stopping = active;
    active = null;
    if (!stopping) {
        return;
    }
    const finished = stopping.countdown.stopped;
    stopping.countdown.stop();
    if (!finished && stopping.last !== '') {
        writeStatus(stopping.stateManager, stopping.runid, stopping.last, stopping.key);
    }
};

/**
 * Show a countdown on the status line of a run, one line that changes every second. A later countdown with the same
 * key changes the same line: the retries of the activity, or of one step, are one line however many there are.
 *
 * @param {StateManager} stateManager
 * @param {number} runid
 * @param {string} key The key of the line.
 * @param {Function} makeCountdown Builds the countdown from the function that receives each sentence.
 */
const showCountdown = (stateManager, runid, key, makeCountdown) => {
    stopRetry();
    const entry = {stateManager, runid, key, last: ''};
    entry.countdown = makeCountdown((text) => writeStatus(stateManager, runid, text, key));
    active = entry;
    // The sentence the line is left with when the wait is cut short is read now, so it can be written at once.
    entry.countdown.sentence(0).then((text) => {
        entry.last = text;
        return text;
    }).catch(() => undefined);
    entry.countdown.start();
};

/**
 * The service tries the activity again: its status line says which attempt and counts the wait down. A retry of the
 * activity (not a wait of the AI service inside it) is the attempt its parts asked again and its waits are told in; a
 * wait has no counter of its own.
 *
 * @param {StateManager} stateManager
 * @param {number} runid
 * @param {Object} data An activity_retry or activity_retry_wait event: {type, attempt, of, seconds}.
 */
export const showRetry = (stateManager, runid, data) => {
    if (isActivityRetryEvent(data)) {
        attempts.set(runid, activityAttemptOf(data));
    }
    const attempt = attempts.get(runid) || null;
    showCountdown(stateManager, runid, ACTIVITY_RETRY_KEY, (onText) => activityCountdown(data, onText, attempt));
};

/**
 * The service asks one part of the activity again: its status line says which part, with no counter of its own.
 * Once the activity was retried it is told inside that attempt, on the line of its retries; before, one line per
 * part changed in place.
 *
 * @param {StateManager} stateManager
 * @param {number} runid
 * @param {Object} data An activity_reask event: {part, number, attempt, of}.
 * @returns {Promise<void>}
 */
export const showReask = async(stateManager, runid, data) => {
    stopRetry();
    const current = shown;
    const attempt = attempts.get(runid) || null;
    const text = await reaskText(data, attempt);
    const key = attempt ? ACTIVITY_RETRY_KEY : 'reask-' + String(data.part || '') + '-' + String(data.number || '');
    if (current === shown) {
        writeStatus(stateManager, runid, text, key);
    }
};

/**
 * The service tries a step of the run again: its status line says which step and which attempt, and counts the wait
 * down.
 *
 * @param {StateManager} stateManager
 * @param {number} runid
 * @param {Object} data A step_retry event: {step, attempt, of, seconds}.
 */
export const showStepRetry = (stateManager, runid, data) => {
    showCountdown(stateManager, runid, 'step-' + String(data.step || ''), (onText) => new StepRetryCountdown(data, onText));
};

/**
 * Show a retry of the stream on the status line of a run, when the event is one.
 *
 * @param {StateManager} stateManager
 * @param {number} runid
 * @param {Object|null} data A stream event.
 * @returns {boolean} Whether the event was a retry, and so is shown.
 */
export const showRetryEvent = (stateManager, runid, data) => {
    if (isRetryEvent(data)) {
        showRetry(stateManager, runid, data);
        return true;
    }
    if (isStepRetryEvent(data)) {
        showStepRetry(stateManager, runid, data);
        return true;
    }
    if (isReaskEvent(data)) {
        showReask(stateManager, runid, data).catch(() => undefined);
        return true;
    }
    return false;
};
