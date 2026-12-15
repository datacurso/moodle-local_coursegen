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
 * The words of the smaller retries of a run, in template, free course and activity mode.
 *
 * `activity_reask` {index, uid, name, part, number, attempt, of}: one part of an activity is asked again because its
 * answer had a problem: "Fixing chapter 2 (attempt 2 of 2)…".
 * `step_retry` {step, attempt, of, seconds}: a step of the run that is not an activity is tried again: "Retrying the
 * course plan (attempt 2 of 3)… in 10 s", with the seconds counting down, or without them when it is asked again at once.
 *
 * The service sends stable keys; a key this page does not know reads with the generic sentence.
 *
 * @module     local_coursegen/local/courseai/stream/retry-steps
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {RetryCountdown} from 'local_coursegen/local/courseai/stream/retry-countdown';

const COMPONENT = 'local_coursegen';

/** The parts of an activity the service can ask again, as it names them. */
export const REASK_PARTS = [
    'chapter', 'question', 'page', 'block', 'entries', 'discussions', 'rubric', 'intro', 'title', 'items', 'summary',
    'other',
];

/** The steps of a run, other than its activities, the service can try again, as it names them. */
export const STEP_KEYS = [
    'plan', 'section_names', 'section_summaries', 'style', 'language', 'units', 'lesson_split', 'course_config',
    'guideline', 'titles', 'cover', 'section_images', 'other',
];

/**
 * Whether a stream event tells that a part of an activity is asked again.
 *
 * @param {Object} data A stream event.
 * @returns {boolean}
 */
export const isReaskEvent = (data) => Boolean(data) && data.type === 'activity_reask';

/**
 * Whether a stream event tells that a step of the run is tried again.
 *
 * @param {Object} data A stream event.
 * @returns {boolean}
 */
export const isStepRetryEvent = (data) => Boolean(data) && data.type === 'step_retry';

/**
 * The attempt and the number of attempts of a retry, never below one.
 *
 * @param {Object} data {attempt, of}
 * @returns {{attempt: number, of: number}}
 */
const attemptOf = (data) => ({attempt: Number(data.attempt) || 1, of: Number(data.of) || 1});

/**
 * The language string, and its values, that words a part of an activity asked again.
 *
 * @param {Object} data An activity_reask event: {part, number, attempt, of}.
 * @returns {{key: string, param: Object}}
 */
export const reaskWording = (data) => {
    const part = REASK_PARTS.includes(data.part) ? data.part : 'other';
    const param = attemptOf(data);
    const number = Number(data.number);
    if (data.number === null || data.number === undefined || !Number.isInteger(number) || number < 1) {
        return {key: `courseai_activity_reask_${part}`, param};
    }
    param.number = number;
    return {key: `courseai_activity_reask_${part}_number`, param};
};

/**
 * "Fixing chapter 2 (attempt 2 of 2)…", in the person's language.
 *
 * @param {Object} data An activity_reask event.
 * @returns {Promise<string>}
 */
export const reaskText = (data) => {
    const {key, param} = reaskWording(data);
    return getString(key, COMPONENT, param);
};

/**
 * The language string that names a step of the run.
 *
 * @param {Object} data A step_retry event: {step}.
 * @returns {string}
 */
export const stepNameKey = (data) => {
    const step = STEP_KEYS.includes(data.step) ? data.step : 'other';
    return `courseai_step_retry_name_${step}`;
};

/**
 * The language string, and its values, that words a step tried again with some seconds left.
 *
 * @param {Object} data A step_retry event: {attempt, of}.
 * @param {number} seconds Seconds left before the new attempt.
 * @param {string} step The name of the step, in the person's language.
 * @returns {{key: string, param: Object}}
 */
export const stepRetryWording = (data, seconds, step) => {
    const param = {...attemptOf(data), step};
    if (seconds > 0) {
        param.seconds = seconds;
        return {key: 'courseai_step_retrying', param};
    }
    return {key: 'courseai_step_retrying_now', param};
};

/**
 * Tells one step tried again, again every second, until its wait is over or it is stopped.
 */
export class StepRetryCountdown extends RetryCountdown {
    /**
     * The sentence with the name of the step and the seconds left.
     *
     * @param {number} seconds
     * @returns {Promise<string>}
     */
    async sentence(seconds) {
        if (!this.stepName) {
            this.stepName = getString(stepNameKey(this.data), COMPONENT);
        }
        const step = await this.stepName;
        const {key, param} = stepRetryWording(this.data, seconds, step);
        return getString(key, COMPONENT, param);
    }
}
