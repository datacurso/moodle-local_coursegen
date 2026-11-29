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
 * SSE lifecycle event handlers: status and error. The review pause lives in
 * handlers-review.js and the terminal events (completed, failed) in handlers-terminal.js.
 *
 * Each handler signature: (data, ctx) => void | Promise<void>
 *
 * @module     local_coursegen/local/courseai/stream/handlers-lifecycle
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    hideFeedbackThinking,
    showWorkingIndicator,
    leftHasRealContent,
} from 'local_coursegen/local/courseai/ui/feedback-progress';
import {isRunRetryStatus, showRunRetryNotice} from 'local_coursegen/local/courseai/stream/retry-notices';

/**
 * Handle 'status' event: localize message, update UI text, advance heuristic progress.
 *
 * @param {Object} data
 * @param {Object} ctx
 * @returns {Promise<void>}
 */
export const handleStatus = async(data, ctx) => {
    const {
        state, stepsUi, texts, streamMode, syncTrackerFromStatus,
        ensureStreamContentVisible, localizeMessage,
        prvHeaderSub, pcSubtitle,
    } = ctx;

    const statusText = data.message ? await localizeMessage(data.message) : (data.text || '');
    const heuristicText = (data.message && data.message.string) || data.text || '';

    // During STRUCTURED generation the per-activity cards (spinner→check) are the
    // single source of truth. Suppress the raw per-activity narration ("Assembling
    // final Quiz package…", "Generating Chapter…") in the header/working indicator:
    // it fires per activity and, with parallel generation, contradicts the cards
    // (one card checked while the line narrates another). The structured handlers
    // own the header text/state instead, so both panels stay perfectly in sync.
    const suppressRaw = streamMode === 'generating' && state.structuredActivityProgress;

    // A retry is never hidden: while the course is written, a "the AI service is busy,
    // retrying…" notice still shows in the working indicator and the header until the
    // next progress of the run (see retry-notices.js).
    if (suppressRaw && isRunRetryStatus(data)) {
        showRunRetryNotice(ctx, statusText);
    }

    // Surface transient progress as the SINGLE live "working" indicator in the
    // thread (never one turn per status event) so the panel never looks frozen
    // while the server streams. It is cleared when content/sections land or on a
    // terminal lifecycle event.
    if (statusText && !suppressRaw) {
        showWorkingIndicator(texts, statusText);
    }

    if (streamMode === 'generating') {
        ensureStreamContentVisible();
        if (!state.structuredActivityProgress) {
            syncTrackerFromStatus(heuristicText);
        }
    }

    const loadingTextEl = document.querySelector('.planning-loading-text');
    if (loadingTextEl && statusText && !suppressRaw) {
        loadingTextEl.textContent = statusText;
    }

    const totalActivities = state.phase4TotalActivities || ctx.preservedPhase4Total();

    if (prvHeaderSub && !suppressRaw) {
        prvHeaderSub.textContent = statusText;
    }
    if (pcSubtitle && !suppressRaw) {
        pcSubtitle.textContent = statusText;
    }

    if (state.currentStage !== 'generating' || totalActivities <= 0) {
        return;
    }
    advanceHeuristicProgress(state, stepsUi, heuristicText, totalActivities);
};

/**
 * Move the bar from the English status narration when the run sends no structured progress.
 *
 * @param {Object} state
 * @param {Object} stepsUi
 * @param {string} heuristicText - English status text.
 * @param {number} totalActivities
 * @returns {void}
 */
const advanceHeuristicProgress = (state, stepsUi, heuristicText, totalActivities) => {
    const startPattern = /^(Designing|Generating Assignment content)/i;
    const completePattern = /ready|Assembling final|configuration ready|with \d+ discussion/i;

    if (startPattern.test(heuristicText)) {
        state.contentGenerationStarted = (state.contentGenerationStarted || 0) + 1;
        const startProgress = Math.min(30, (state.contentGenerationStarted / totalActivities) * 30);
        stepsUi.setProgress(Math.round(startProgress));
        return;
    }
    if (completePattern.test(heuristicText)) {
        state.contentGenerationCurrent = (state.contentGenerationCurrent || 0) + 1;
        const completeProgress = 30 + Math.min(60, (state.contentGenerationCurrent / totalActivities) * 60);
        stepsUi.setProgress(Math.round(completeProgress));
    }
};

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
    // Nothing the server streams is silent: surface the error as a turn. 'error'
    // is non-fatal and may repeat within a round, so dedup consecutive identical
    // messages to avoid stacking the same turn.
    if (typeof ctx.emitLog === 'function' && errorText && ctx.state.lastErrorLogged !== errorText) {
        ctx.state.lastErrorLogged = errorText;
        ctx.emitLog({actor: 'ai', kind: 'danger', message: errorText});
    }
};
