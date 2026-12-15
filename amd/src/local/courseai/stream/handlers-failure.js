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
 * SSE failure event handlers of a free course: 'error' (non-fatal, said in the thread) and 'failed' (the run stopped,
 * with the offer to try again).
 *
 * @module     local_coursegen/local/courseai/stream/handlers-failure
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    hideFeedbackThinking,
    showWorkingIndicator,
    leftHasRealContent,
} from 'local_coursegen/local/courseai/ui/feedback-progress';
import {finalizeRegen} from 'local_coursegen/local/courseai/ui/regen-block';
import {tellError} from 'local_coursegen/local/courseai/stream/given-up-notes';
import {showRetryOffer} from 'local_coursegen/local/courseai/stream/retry-offer';

/**
 * Handle 'error' event: non-fatal; show localized message in header and progress card.
 *
 * @param {Object} data
 * @param {Object} ctx
 * @returns {Promise<void>}
 */
export const handleError = async(data, ctx) => {
    const errorText = await ctx.localizeMessage(data.message);
    // 'error' is NON-FATAL and can arrive mid-early-phase before any section has
    // landed. Clearing the live working indicator here used to leave the LEFT
    // panel blank for a long stretch until the next status/section. Instead, keep
    // the single live indicator visible and track the error text on it — but only
    // while the LEFT still has no real content (checklist/structure). Once real
    // content exists, the indicator is no longer the left's only signal, so drop
    // it as before (a terminal lifecycle event will manage it from there).
    if (leftHasRealContent()) {
        hideFeedbackThinking();
    } else if (errorText) {
        showWorkingIndicator(ctx.texts, errorText);
    }
    if (ctx.prvHeaderSub && errorText) {
        ctx.prvHeaderSub.textContent = errorText;
    }
    if (ctx.pcSubtitle && errorText) {
        ctx.pcSubtitle.textContent = errorText;
    }
    // Nothing the server streams is silent: surface the error as a turn. 'error' is non-fatal and the service
    // repeats it while it retries: an activity given up is one message changed in place, any other text is said once.
    tellError(data, errorText, ctx);
};

/**
 * Handle 'failed' event: mark stream done, show error state, re-enable chat.
 *
 * @param {Object} data
 * @param {Object} ctx
 * @returns {Promise<void>}
 */
export const handleFailed = async(data, ctx) => {
    const {
        state, stepsUi, detailedUi, texts, streamMode, emitLog,
        markAllDone, closeStream, setCompactChatState, deps,
        localizeMessage, planningSpinner, pcStep, pcSubtitle, hideStreamBar,
    } = ctx;
    state.isStreaming = false;
    hideFeedbackThinking();
    // A failed replan must not leave the regen scope set (a later reorder/accept
    // would be misrouted) — drop the half-built block and clear the flag.
    finalizeRegen();
    state.regenScope = null;
    state.addScope = null;
    if (typeof ctx.onStreamEnd === 'function') {
        ctx.onStreamEnd();
    }
    // Localize once and reuse for both the chat turn and the subtitle.
    let failedText = data.message
        ? await localizeMessage(data.message)
        : (texts && texts.courseai_error_generic) || 'Generation failed';
    if (data.detail) {
        failedText += '\n' + String(data.detail);
    }
    // A run stopped because an activity was given up already said so in the thread: the generic failure (no message,
    // or the service's generic «course failed») is not drawn again under it. A failure with its own message is.
    const generic = !data.message || (data.message && data.message.string_id === 'course_failed');
    const gaveUp = Boolean(state.activityGivenUp);
    const toldByActivity = gaveUp && generic;
    state.activityGivenUp = false;
    // Meaningful (fatal) milestone: surface failure as a permanent error turn.
    if (typeof emitLog === 'function' && !toldByActivity) {
        emitLog({actor: 'ai', kind: 'danger', message: failedText});
    }
    state.currentStage = 'failed';
    // Retryable failure (the model gave up after exhausting its automatic retries): offer «Intentar de nuevo», counted
    // as a manual retry, again after every failure; with activities given up, also going on without them.
    if (data && data.retryable && state.streamingurl && typeof ctx.openSSEStream === 'function') {
        const reopen = () => {
            state.isStreaming = true;
            ctx.openSSEStream(state.streamingurl, 0, streamMode, true);
        };
        showRetryOffer({state, emitLog, reopen, gaveUp}).catch(() => undefined);
    }
    if (typeof hideStreamBar === 'function') {
        hideStreamBar();
    }
    if (streamMode === 'generating') {
        markAllDone();
    }
    stepsUi.setStepState('planning', 'active');
    closeStream();
    if (planningSpinner) {
        planningSpinner.classList.add('done');
    }
    if (pcStep) {
        pcStep.textContent = texts.courseai_state_error;
    }
    if (pcSubtitle) {
        pcSubtitle.textContent = failedText;
    }
    if (typeof detailedUi.enableAllActionControls === 'function') {
        detailedUi.enableAllActionControls();
    }
    setCompactChatState(deps, 'enabled');
};
