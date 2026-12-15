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
 * SSE structured progress event handlers:
 * activity_progress_init/start/done and image_progress_init/tick/done. A retried or failed activity is handled in
 * handlers-retry.js.
 *
 * Each handler signature: (data, ctx) => void
 *
 * @module     local_coursegen/local/courseai/stream/handlers-progress
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {setTrackerFlatStatus} from 'local_coursegen/local/courseai/stream/tracker';
import {clearActivityLabel} from 'local_coursegen/local/courseai/stream/handlers-retry';
import {tellGenerated} from 'local_coursegen/local/courseai/stream/given-up-notes';

/**
 * When every activity's CONTENT has been generated, the graph still runs the tail
 * phases (image generation, course-config inference, cleanup, persist) before the
 * 'completed' event fires. Do NOT declare the header done here — that dropped the
 * spinner and showed the check while the tail (which can take a couple of minutes with
 * images) was still running, so the UI looked frozen. Instead KEEP the spinner and
 * show a "finalizing your course…" subtitle; handleCompleted flips to the check when
 * the whole flow is truly done.
 *
 * @param {Object} state
 * @param {Object} [ctx]  Stream ctx (for texts); optional.
 * @returns {void}
 */
const resolveGenerationHeaderIfDone = (state, ctx) => {
    const total = state.activityProgressTotal || 0;
    if (total <= 0 || (state.activityProgressDone || 0) < total) {
        return;
    }
    const sub = document.getElementById('prvHeaderSub');
    if (sub) {
        sub.textContent = (ctx && ctx.texts && ctx.texts.courseai_finalizing_course)
            || 'Finalizing your course…';
    }
};

/**
 * Handle 'activity_progress_init': switch to structured progress mode.
 *
 * @param {Object} data
 * @param {Object} ctx
 */
export const handleActivityProgressInit = (data, ctx) => {
    const {state, stepsUi} = ctx;
    state.structuredActivityProgress = true;
    state.activityProgressTotal = Math.max(0, Number(data.total) || 0);
    state.activityProgressStarted = 0;
    state.activityProgressDone = 0;
    if (state.currentStage === 'generating' && state.activityProgressTotal > 0) {
        stepsUi.setProgress(0);
    }
};

/**
 * Handle 'activity_progress_start': mark activity in_progress and update bar.
 *
 * @param {Object} data
 * @param {Object} ctx
 */
export const handleActivityProgressStart = (data, ctx) => {
    clearActivityLabel(ctx.state, Number(data.index));
    setTrackerFlatStatus(ctx.state, Number(data.index), 'in_progress');
    ctx.state.activityProgressStarted = (ctx.state.activityProgressStarted || 0) + 1;
    ctx.updateProgress();
    ctx.renderTracker();
};

/**
 * Handle 'activity_progress_done': mark activity done and update bar.
 *
 * @param {Object} data
 * @param {Object} ctx
 */
export const handleActivityProgressDone = (data, ctx) => {
    clearActivityLabel(ctx.state, Number(data.index));
    // An activity given up before and generated now: its message in the thread says it was generated.
    tellGenerated(Number(data.index), ctx).catch(() => undefined);
    setTrackerFlatStatus(ctx.state, Number(data.index), 'done');
    ctx.state.activityProgressDone = (ctx.state.activityProgressDone || 0) + 1;
    ctx.updateProgress();
    ctx.renderTracker();
    resolveGenerationHeaderIfDone(ctx.state, ctx);
};

/**
 * Handle 'image_progress_init': seed per-activity image totals.
 *
 * @param {Object} data
 * @param {Object} ctx
 */
export const handleImageProgressInit = (data, ctx) => {
    const activities = Array.isArray(data.activities) ? data.activities : [];
    activities.forEach((item) => {
        ctx.updateTrackerImageProgress(
            Number(item.section_index) || 0,
            Number(item.activity_index) || 0,
            Number(item.done) || 0,
            Number(item.total) || 0
        );
    });
    const imageTotals = ctx.getTrackerImagesProgress();
    ctx.state.imageProgressDone = imageTotals.done;
    ctx.state.imageProgressTotal = imageTotals.total;
    ctx.updateProgress();
    ctx.renderTracker();
};

/**
 * Handle 'image_progress_tick': update a single activity's image count.
 *
 * @param {Object} data
 * @param {Object} ctx
 */
export const handleImageProgressTick = (data, ctx) => {
    ctx.updateTrackerImageProgress(
        Number(data.section_index) || 0,
        Number(data.activity_index) || 0,
        Number(data.done) || 0,
        Number(data.total) || 0
    );
    const imageTotals = ctx.getTrackerImagesProgress();
    ctx.state.imageProgressDone = imageTotals.done;
    ctx.state.imageProgressTotal = imageTotals.total;
    ctx.updateProgress();
    ctx.renderTracker();
};

/**
 * Handle 'image_progress_done': finalize image progress.
 *
 * @param {Object} data
 * @param {Object} ctx
 */
export const handleImageProgressDone = (data, ctx) => {
    ctx.state.imageProgressDone = ctx.state.imageProgressTotal || 0;
    ctx.updateProgress();
};
