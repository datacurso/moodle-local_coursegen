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
 * Tells, as it happens, what the AI does with each activity of a template course: the activity it is planning (status
 * bar), the plan it wrote (under the activity, in its section), and in the thread a plan or an activity sent back and
 * tried again (with why) and what could not be made.
 * Nothing the AI does is kept from the person: a retry or a fallback is a turn of the thread, never only a log line.
 *
 * The service sends stable fields, never sentences; every sentence here is a language string.
 *
 * @module     local_coursegen/local/courseai/template/generation_narration
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {turn} from 'local_coursegen/local/courseai/template/thread';
import {showWorkingIndicator} from 'local_coursegen/local/courseai/ui/feedback-progress';
import {planActivity} from 'local_coursegen/local/courseai/template/generation_checklist';

/** The sentence of each state of an activity's plan. */
const PLAN_STRINGS = {
    start: 'courseai_template_plan_start',
    done: 'courseai_template_plan_done',
    retry: 'courseai_template_plan_retry',
    fallback: 'courseai_template_plan_fallback',
};


/** Why an activity failed, by the code the service sends; an unknown code reads as an unexpected error. */
const REASON_STRINGS = {
    template_source_invalid: 'courseai_template_failure_template_source_invalid',
    no_suitable_video: 'courseai_template_failure_no_suitable_video',
    blocked: 'courseai_template_failure_blocked',
    provider: 'courseai_template_failure_provider',
    invalid_answer: 'courseai_template_failure_invalid_answer',
    unexpected: 'courseai_template_failure_unexpected',
};

/**
 * Why an activity failed, in the person's language.
 *
 * @param {Object} data An event with a failure code.
 * @returns {Promise<string>}
 */
const reasonOf = (data) => getString(REASON_STRINGS[data.code] || REASON_STRINGS.unexpected, 'local_coursegen');

/**
 * The values every sentence may use, never undefined.
 *
 * @param {Object} data A stream event.
 * @param {string} [reason] Why it failed, already in the person's language.
 * @returns {Object}
 */
const values = (data, reason = '') => ({
    title: data.title || data.name || '',
    description: data.description || '',
    attempt: data.attempt || '',
    of: data.of || '',
    reason,
});

/**
 * Add a note to the thread: what happened to one activity, told apart from the steps of the run.
 *
 * @param {string} kind The visual kind, as the log module names them.
 * @param {string} text
 */
const note = (kind, text) => turn('ai', kind, text, false, Date.now(), true);

/**
 * Say how the plan of one activity goes.
 *
 * @param {Object} data A template_plan_activity event: {uid, title, activity_type, state, description?, attempt?,
 *     of?, reason?}.
 * @returns {Promise<void>}
 */
export const tellPlan = async(data) => {
    const key = PLAN_STRINGS[data.state];
    if (!key) {
        return;
    }
    const text = await getString(key, 'local_coursegen', values(data));
    if (data.state === 'start') {
        showWorkingIndicator({}, text);
        return;
    }
    if (data.state === 'retry') {
        note('info', text);
        return;
    }
    // The plan written, or why there is none, goes under the activity in its section, never as a turn of its own.
    planActivity(data.uid, text);
};

/**
 * Say that an attempt of one activity failed, why, and that it is tried again.
 *
 * @param {Object} data An activity_retry event: {uid, name, attempt, of, code}.
 * @returns {Promise<void>}
 */
export const tellRetry = async(data) => {
    const reason = await reasonOf(data);
    note('info', await getString('courseai_template_activity_retry', 'local_coursegen', values(data, reason)));
};

/**
 * Say that one activity could not be made after every attempt, and why.
 *
 * @param {Object} data An activity_progress_failed event: {uid, name, code}.
 * @returns {Promise<void>}
 */
export const tellFailure = async(data) => {
    const reason = await reasonOf(data);
    note('danger', await getString('courseai_template_activity_failed', 'local_coursegen', values(data, reason)));
};
