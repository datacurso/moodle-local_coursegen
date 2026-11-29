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
 * Run-level retry notices ("the AI service is busy, retrying…") while the course is written.
 *
 * During structured generation the raw status narration is hidden (the cards are the
 * source of truth), but a retry is never hidden: it is shown in the live working
 * indicator and in the header, and it goes away with the next progress of the run.
 *
 * @module     local_coursegen/local/courseai/stream/retry-notices
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {showWorkingIndicator, hideWorkingIndicator} from 'local_coursegen/local/courseai/ui/feedback-progress';

/** The status string ids that tell the person the run is waiting to try again. */
const RUN_RETRY_STRING_IDS = ['ai_retrying'];

/**
 * Whether a status event is a run-level retry notice.
 *
 * @param {Object|null} data - The SSE event.
 * @returns {boolean}
 */
export const isRunRetryStatus = (data) => {
    if (!data || !data.message) {
        return false;
    }
    return RUN_RETRY_STRING_IDS.includes(data.message.string_id);
};

/**
 * Show a run-level retry notice; the header text it replaces is kept to be restored.
 *
 * @param {Object} ctx - Stream context.
 * @param {string} text - The localized notice.
 * @returns {void}
 */
export const showRunRetryNotice = (ctx, text) => {
    if (!text) {
        return;
    }
    const {state, prvHeaderSub} = ctx;
    if (!state.runRetryNotice) {
        let headerText = null;
        if (prvHeaderSub) {
            headerText = prvHeaderSub.textContent;
        }
        state.runRetryNotice = {headerText};
    }
    showWorkingIndicator(ctx.texts, text);
    if (prvHeaderSub) {
        prvHeaderSub.textContent = text;
    }
};

/**
 * Remove the run-level retry notice, if one is shown, and restore the header text.
 *
 * @param {Object} ctx - Stream context.
 * @returns {void}
 */
export const clearRunRetryNotice = (ctx) => {
    const {state, prvHeaderSub} = ctx;
    if (!state || !state.runRetryNotice) {
        return;
    }
    const {headerText} = state.runRetryNotice;
    state.runRetryNotice = null;
    hideWorkingIndicator();
    if (prvHeaderSub && headerText !== null) {
        prvHeaderSub.textContent = headerText;
    }
};
