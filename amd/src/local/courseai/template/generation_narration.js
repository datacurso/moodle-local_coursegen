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
 * Tells, as it happens, what the AI does with a template course: the course map and the section it is planning (status
 * bar), the plan it wrote for each activity (under the activity, in its section), and in the thread a plan or an
 * activity sent back and tried again (with why) and what could not be made.
 * Nothing the AI does is kept from the person: a retry or a failure is a turn of the thread, never only a log line.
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
import {showPlanSection} from 'local_coursegen/local/courseai/template/plan_list';

/** The sentence of each state of the course map. */
const MAP_STRINGS = {
    retry: 'courseai_template_map_retry',
    failed: 'courseai_template_map_failed',
};

/** The sentence of each state of a section's plan. */
const SECTION_STRINGS = {
    start: 'courseai_template_section_plan_start',
    retry: 'courseai_template_section_plan_retry',
    failed: 'courseai_template_section_plan_failed',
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
    name: data.name || '',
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

/** The retry notes still shown, by activity uid: they leave the thread once that activity is made. */
const retryNotes = new Map();

/** The activities already made: a retry note told after one of them is made is never shown. */
const madeActivities = new Set();

/**
 * Say how the course map goes: it is only told when it was sent back or could not be written.
 *
 * @param {Object} data A template_plan_map event: {state, attempt?, of?, reason?}.
 * @returns {Promise<void>}
 */
export const tellMap = async(data) => {
    const key = MAP_STRINGS[data.state];
    if (!key) {
        return;
    }
    note(data.state === 'failed' ? 'danger' : 'info', await getString(key, 'local_coursegen', values(data, data.reason)));
};

/**
 * Say how the plan of one section goes; once written, every activity of it shows its plan under it.
 *
 * @param {Object} data A template_plan_section event: {section, name, state, attempt?, of?, reason?,
 *     activities?: [{uid, title, focus, parts}]}.
 * @returns {Promise<void>}
 */
export const tellSection = async(data) => {
    if (data.state === 'done') {
        await showPlanSection(data);
        return;
    }
    const key = SECTION_STRINGS[data.state];
    if (!key) {
        return;
    }
    const text = await getString(key, 'local_coursegen', values(data, data.reason));
    if (data.state === 'start') {
        showWorkingIndicator({}, text);
        return;
    }
    note(data.state === 'failed' ? 'danger' : 'info', text);
};

/**
 * Say that an attempt of one activity failed, why, and that it is tried again.
 *
 * @param {Object} data An activity_retry event: {uid, name, attempt, of, code}.
 * @returns {Promise<void>}
 */
export const tellRetry = async(data) => {
    const reason = await reasonOf(data);
    const text = await getString('courseai_template_activity_retry', 'local_coursegen', values(data, reason));
    const uid = String(data.uid);
    if (madeActivities.has(uid)) {
        return;
    }
    const entry = note('info', text);
    if (entry) {
        retryNotes.set(uid, [...(retryNotes.get(uid) || []), entry]);
    }
};

/**
 * Take the retry notes of one activity out of the thread once it is made: they only tell an attempt in progress.
 * A failure note, and every other turn, stays.
 *
 * @param {string|number} uid The activity made.
 */
export const forgetRetries = (uid) => {
    const key = String(uid);
    madeActivities.add(key);
    (retryNotes.get(key) || []).forEach((entry) => entry.remove());
    retryNotes.delete(key);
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
