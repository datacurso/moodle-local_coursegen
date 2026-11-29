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
 * SSE terminal event handlers: completed and failed.
 *
 * @module     local_coursegen/local/courseai/stream/handlers-terminal
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {hideFeedbackThinking} from 'local_coursegen/local/courseai/ui/feedback-progress';
import {finalizeRegen} from 'local_coursegen/local/courseai/ui/regen-block';
import {clearRunRetryNotice} from 'local_coursegen/local/courseai/stream/retry-notices';
import {reportNotGenerated} from 'local_coursegen/local/courseai/stream/not-generated';

/**
 * Handle 'completed' event: finalize tracker, set stage, close stream, create course.
 *
 * @param {Object} data
 * @param {Object} ctx
 * @returns {Promise<void>}
 */
export const handleCompleted = async(data, ctx) => {
    const {
        state, stepsUi, streamMode, markAllDone, texts, emitLog,
        setCompletionStatsFromGeneratedResult, closeStream, createCourseFromSession,
        hideStreamBar,
    } = ctx;
    clearRunRetryNotice(ctx);
    hideFeedbackThinking();
    if (typeof hideStreamBar === 'function') {
        hideStreamBar();
    }
    // Header: NOW the whole flow is truly done (activities + images + config + cleanup),
    // so swap the still-running spinner for the check. The spinner was intentionally
    // kept spinning through the tail phases (see resolveGenerationHeaderIfDone) so the
    // final ~minute never looked frozen.
    const prvHeader = document.getElementById('prvHeader');
    const prvSpinner = document.getElementById('prvSpinnerIcon');
    const prvCheck = document.getElementById('prvCheckIcon');
    if (prvHeader) {
        prvHeader.classList.add('prv-header--done');
    }
    if (prvSpinner) {
        prvSpinner.style.display = 'none';
    }
    if (prvCheck) {
        prvCheck.style.display = '';
    }
    // Meaningful milestone: generation finished → one permanent success turn.
    if (typeof emitLog === 'function') {
        emitLog({
            actor: 'ai',
            kind: 'success',
            message: (texts && texts.courseai_log_ai_completed) || 'Course generated',
        });
    }
    // The activities that could not be generated keep their card as not generated and
    // are listed in one friendly turn; the course is still created with the others.
    await reportNotGenerated(data, ctx);
    if (streamMode === 'generating') {
        markAllDone();
    }
    setCompletionStatsFromGeneratedResult(data.result || []);
    stepsUi.setStepState('planning', 'done');
    stepsUi.setStepState('generating', 'active');
    state.currentStage = 'generating';
    stepsUi.updateFlowNav();
    closeStream();
    if (typeof ctx.onStreamEnd === 'function') {
        ctx.onStreamEnd();
    }
    await createCourseFromSession();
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
    clearRunRetryNotice(ctx);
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
    // Meaningful (fatal) milestone: surface failure as a permanent error turn.
    if (typeof emitLog === 'function') {
        emitLog({actor: 'ai', kind: 'danger', message: failedText});
    }
    state.currentStage = 'failed';
    // Retryable failure (the model gave up after exhausting its automatic
    // retries): offer a manual "Retry" button that re-opens the stream so the
    // graph re-runs the failed step — a fresh run restarts the retry counter.
    if (data && data.retryable && state.streamingurl && typeof ctx.openSSEStream === 'function') {
        const feed = document.getElementById('cgLogAfter') || document.getElementById('cgLog');
        if (feed && !feed.querySelector('.cg-retry-btn')) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'cg-retry-btn btn btn-warning btn-sm mt-2';
            btn.textContent = texts.courseai_retry || 'Retry';
            btn.addEventListener('click', () => {
                btn.remove();
                state.isStreaming = true;
                ctx.openSSEStream(state.streamingurl, 0, streamMode, true);
            });
            feed.appendChild(btn);
        }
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
