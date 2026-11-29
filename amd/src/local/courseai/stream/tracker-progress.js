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
 * Progress figures of the generation tracker: images, finished activities and the bar.
 *
 * An activity that could not be generated is finished (nothing more will happen to it)
 * but it is not written, so the bar moves on with it while the written count does not.
 *
 * @module     local_coursegen/local/courseai/stream/tracker-progress
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Update image progress counts for a specific activity in the tracker.
 *
 * @param {Object} state
 * @param {number} sectionIndex
 * @param {number} activityIndex
 * @param {number} done
 * @param {number} total
 */
export const updateTrackerImageProgress = (state, sectionIndex, activityIndex, done, total) => {
    const tracker = state.generationTracker;
    if (!tracker || !Array.isArray(tracker.sections) || !tracker.sections[sectionIndex]) {
        return;
    }

    const section = tracker.sections[sectionIndex];
    if (!section.activities || !section.activities[activityIndex]) {
        return;
    }

    const activity = section.activities[activityIndex];
    const safeTotal = Math.max(0, Number(total) || 0);
    const safeDone = Math.max(0, Math.min(Number(done) || 0, safeTotal));
    activity.imageTotal = safeTotal;
    activity.imageDone = safeDone;
};

/**
 * Sum all image progress across all tracked activities.
 *
 * @param {Object} state
 * @returns {{done: number, total: number}}
 */
export const getTrackerImagesProgress = (state) => {
    const tracker = state.generationTracker;
    if (!tracker || !Array.isArray(tracker.flat)) {
        return {done: 0, total: 0};
    }

    return tracker.flat.reduce((acc, activity) => {
        const total = Math.max(0, Number(activity.imageTotal) || 0);
        const done = Math.max(0, Math.min(Number(activity.imageDone) || 0, total));
        return {
            done: acc.done + done,
            total: acc.total + total,
        };
    }, {done: 0, total: 0});
};

/**
 * Count the activities that are finished: written ones plus the ones that could not be generated.
 *
 * @param {Object} state
 * @returns {number}
 */
export const countFinishedActivities = (state) => {
    const done = Math.max(0, Number(state.activityProgressDone) || 0);
    const failed = Math.max(0, Number(state.activityProgressFailed) || 0);
    return done + failed;
};

/**
 * Update the progress bar based on structured activity/image progress state.
 *
 * @param {Object} state
 * @param {Object} stepsUi
 */
export const updateGeneratingProgressFromStructuredState = (state, stepsUi) => {
    if (state.currentStage !== 'generating') {
        return;
    }

    const totalActivities = Math.max(0, Number(state.activityProgressTotal) || 0);
    const finished = countFinishedActivities(state);
    const finishedActivities = Math.min(finished, totalActivities);

    if (totalActivities <= 0) {
        return;
    }

    if (finishedActivities < totalActivities) {
        const activityProgress = Math.round((finishedActivities / totalActivities) * 89);
        stepsUi.setProgress(Math.max(0, Math.min(89, activityProgress)));
        return;
    }

    const imageTotals = getTrackerImagesProgress(state);
    state.imageProgressDone = imageTotals.done;
    state.imageProgressTotal = imageTotals.total;

    if (imageTotals.total > 0) {
        const imageProgress = 90 + Math.round((imageTotals.done / imageTotals.total) * 9);
        stepsUi.setProgress(Math.max(90, Math.min(99, imageProgress)));
        return;
    }

    stepsUi.setProgress(90);
};
