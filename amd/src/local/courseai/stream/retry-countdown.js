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
 * The words of an activity that the service tries again: "Retrying (attempt N of 10)… in S s", with the seconds
 * counting down to zero, and "Not generated" for one it gave up on. Template, free course and activity mode use it.
 *
 * The service sends `activity_retry` before it waits and asks the AI again for an activity whose content failed: that
 * is the one attempt counter of the activity. `activity_retry_wait` tells that the AI service asked to wait inside the
 * activity; wait-countdown words it, without numbers of its own, as a detail of the attempt the activity is in.
 *
 * @module     local_coursegen/local/courseai/stream/retry-countdown
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

const COMPONENT = 'local_coursegen';

/** The stream events that tell an activity is about to be tried again. */
export const RETRY_EVENTS = ['activity_retry', 'activity_retry_wait'];

/** How often the countdown is told again, in milliseconds. */
const TICK_MS = 1000;

/**
 * Whether a stream event tells that an activity is tried again.
 *
 * @param {Object} data A stream event.
 * @returns {boolean}
 */
export const isRetryEvent = (data) => Boolean(data) && RETRY_EVENTS.includes(data.type);

/**
 * The whole seconds left until a moment, never below zero.
 *
 * @param {number} deadline Milliseconds since the epoch.
 * @param {number} now Milliseconds since the epoch.
 * @returns {number}
 */
export const secondsLeft = (deadline, now) => Math.max(0, Math.ceil((deadline - now) / 1000));

/**
 * The language string, and its values, that words a retry with some seconds left.
 *
 * @param {Object} data An activity_retry or activity_retry_wait event: {attempt, of}.
 * @param {number} seconds Seconds left before the new attempt.
 * @returns {{key: string, param: Object}}
 */
export const retryWording = (data, seconds) => {
    const param = {attempt: Number(data.attempt) || 1, of: Number(data.of) || 1};
    if (seconds > 0) {
        param.seconds = seconds;
        return {key: 'courseai_activity_retrying', param};
    }
    return {key: 'courseai_activity_retrying_now', param};
};

/** "Not generated" once it was read in the person's language, so a row can say it at the moment it is given up. */
let notGeneratedKnown = '';
/** @type {Promise<string>|null} The reading of "not generated" under way or done. */
let notGeneratedLoad = null;

/**
 * Keep "not generated" once it is read.
 *
 * @param {string} text
 * @returns {string}
 */
const keepNotGenerated = (text) => {
    notGeneratedKnown = text;
    return text;
};

/**
 * A reading that failed is not kept: the next one asks again.
 *
 * @param {Error} error
 * @returns {Promise<never>}
 */
const dropNotGenerated = (error) => {
    notGeneratedLoad = null;
    return Promise.reject(error);
};

/**
 * "Not generated", in the person's language. It is read once and kept.
 *
 * @returns {Promise<string>}
 */
export const notGeneratedText = () => {
    if (!notGeneratedLoad) {
        notGeneratedLoad = getString('courseai_activity_not_generated', COMPONENT).then(keepNotGenerated, dropNotGenerated);
    }
    return notGeneratedLoad;
};

/**
 * "Not generated" when it was already read, or '' when it was not yet.
 *
 * @returns {string}
 */
export const knownNotGeneratedText = () => notGeneratedKnown;

/**
 * Forget "not generated": the tests start each case without it.
 */
export const forgetNotGeneratedText = () => {
    notGeneratedKnown = '';
    notGeneratedLoad = null;
};

/**
 * Tells one retry, again every second, until its wait is over or it is stopped.
 */
export class RetryCountdown {
    /**
     * @param {Object} data An activity_retry or activity_retry_wait event: {attempt, of, seconds}.
     * @param {Function} onText Receives each sentence, the first one at once.
     * @param {number} [now] Milliseconds since the epoch the wait starts from.
     */
    constructor(data, onText, now = Date.now()) {
        this.data = data;
        this.onText = onText;
        this.deadline = now + Math.max(0, Number(data.seconds) || 0) * 1000;
        this.timer = null;
        this.stopped = false;
    }

    /**
     * Tell the retry now and every second after.
     *
     * @returns {RetryCountdown}
     */
    start() {
        // An activity that is retried may be given up next: what its row then says is read now, so it shows at once.
        notGeneratedText().catch(() => undefined);
        this.tick();
        this.timer = setInterval(() => this.tick(), TICK_MS);
        return this;
    }

    /**
     * Stop telling it: the activity moved on.
     */
    stop() {
        this.stopped = true;
        if (this.timer) {
            clearInterval(this.timer);
            this.timer = null;
        }
    }

    /**
     * The sentence that tells the retry with some seconds left; a countdown for something else words it its own way.
     *
     * @param {number} seconds Seconds left before the new attempt.
     * @returns {Promise<string>}
     */
    sentence(seconds) {
        const {key, param} = retryWording(this.data, seconds);
        return getString(key, COMPONENT, param);
    }

    /**
     * Tell the retry with the seconds left; once none are left it is told one last time, without them.
     *
     * @param {number} [now] Milliseconds since the epoch.
     * @returns {Promise<void>}
     */
    async tick(now = Date.now()) {
        const seconds = secondsLeft(this.deadline, now);
        const text = await this.sentence(seconds);
        if (this.stopped) {
            return;
        }
        this.onText(text);
        if (seconds === 0) {
            this.stop();
        }
    }
}
