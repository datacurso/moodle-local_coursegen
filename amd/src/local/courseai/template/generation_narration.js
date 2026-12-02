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
 * Tells in the thread, as it happens, what the AI does with each activity of a template course: the activity it is
 * planning, the plan it wrote, a plan or an activity sent back and tried again (with why), and what could not be made.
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

/** The sentence of each state of an activity's plan. */
const PLAN_STRINGS = {
    start: 'courseai_template_plan_start',
    done: 'courseai_template_plan_done',
    retry: 'courseai_template_plan_retry',
    fallback: 'courseai_template_plan_fallback',
};

/** How the thread shows each state that becomes a turn; the start of a plan only updates the status bar. */
const PLAN_KINDS = {
    done: 'ai',
    retry: 'info',
    fallback: 'danger',
};

/**
 * The values every sentence may use, never undefined.
 *
 * @param {Object} data A stream event.
 * @returns {Object}
 */
const values = (data) => ({
    title: data.title || data.name || '',
    description: data.description || '',
    attempt: data.attempt || '',
    of: data.of || '',
    reason: data.reason || data.error || '',
});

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
    turn('ai', PLAN_KINDS[data.state], text);
};

/**
 * Say that an attempt of one activity failed, why, and that it is tried again.
 *
 * @param {Object} data An activity_retry event: {uid, name, attempt, of, error}.
 * @returns {Promise<void>}
 */
export const tellRetry = async(data) => {
    turn('ai', 'info', await getString('courseai_template_activity_retry', 'local_coursegen', values(data)));
};

/**
 * Say that one activity could not be made after every attempt, and why.
 *
 * @param {Object} data An activity_progress_failed event: {uid, name, error}.
 * @returns {Promise<void>}
 */
export const tellFailure = async(data) => {
    turn('ai', 'danger', await getString('courseai_template_activity_failed', 'local_coursegen', values(data)));
};
