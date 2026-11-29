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
 * Generation tracker data management for the SSE stream.
 *
 * @module     local_coursegen/local/courseai/stream/tracker
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

export {
    getTrackerImagesProgress,
    updateTrackerImageProgress,
    updateGeneratingProgressFromStructuredState,
} from 'local_coursegen/local/courseai/stream/tracker-progress';

/** Statuses after which nothing more happens to an activity. */
const FINISHED_STATUSES = ['done', 'failed'];

/**
 * Build the initial tracker data structure from latestInitialSections.
 *
 * @param {Object} state
 * @param {Object} texts
 * @returns {{sections: Array, flat: Array, currentIndex: number}}
 */
export const createGenerationTracker = (state, texts) => {
    const sourceSections = Array.isArray(state.latestInitialSections)
        ? state.latestInitialSections
        : [];

    const sections = sourceSections
        .filter((section) => !section?.deleted)
        .map((section, sectionIndex) => {
            const activities = (Array.isArray(section.activities) ? section.activities : [])
                .filter((activity) => !activity?.deleted);

            return {
                index: sectionIndex,
                name: section.name || `${texts.courseai_section_label} ${sectionIndex + 1}`,
                activities: activities.map((activity, activityIndex) => ({
                    sectionIndex,
                    activityIndex,
                    id: activity.id,
                    title: activity.title
                        || activity.name
                        || `${texts.courseai_activity_default} ${activityIndex + 1}`,
                    type: (activity.activity_type || activity.type || 'page').toLowerCase(),
                    status: 'pending',
                    imageDone: 0,
                    imageTotal: 0,
                })),
            };
        });

    const flat = [];
    sections.forEach((section) => {
        section.activities.forEach((activity) => flat.push(activity));
    });

    return {
        sections,
        flat,
        currentIndex: -1,
    };
};

/**
 * Find the index of the next pending activity starting from startFrom.
 *
 * @param {Object} state
 * @param {number} startFrom
 * @returns {number}
 */
export const findNextPendingIndex = (state, startFrom = 0) => {
    const tracker = state.generationTracker;
    if (!tracker || !Array.isArray(tracker.flat)) {
        return -1;
    }
    for (let idx = Math.max(0, startFrom); idx < tracker.flat.length; idx++) {
        if (tracker.flat[idx].status === 'pending') {
            return idx;
        }
    }
    return -1;
};

/**
 * Set the status of the flat activity at index (structured progress by queue
 * index, which matches the service generation order).
 *
 * @param {Object} state
 * @param {number} index
 * @param {string} status - 'pending' | 'in_progress' | 'done'
 */
export const setTrackerFlatStatus = (state, index, status) => {
    const activity = getTrackerFlatActivity(state, index);
    if (!activity) {
        return;
    }
    activity.status = status;
    activity.notice = null;
};

/**
 * The flat activity at index, or null when the index is outside the tracked course.
 *
 * @param {Object} state
 * @param {number} index
 * @returns {Object|null}
 */
export const getTrackerFlatActivity = (state, index) => {
    const tracker = state.generationTracker;
    if (!tracker || !Array.isArray(tracker.flat) || !Number.isInteger(index)
        || index < 0 || index >= tracker.flat.length) {
        return null;
    }
    return tracker.flat[index] || null;
};

/**
 * Whether nothing more will happen to the flat activity at index (written or not generated).
 *
 * @param {Object} state
 * @param {number} index
 * @returns {boolean}
 */
export const isTrackerActivityFinished = (state, index) => {
    const activity = getTrackerFlatActivity(state, index);
    if (!activity) {
        return false;
    }
    return FINISHED_STATUSES.includes(activity.status);
};

/**
 * Put the flat activity at index in a status that carries a note for the person
 * ('retrying' or 'failed'), with the badge label and the text shown on its card.
 *
 * @param {Object} state
 * @param {number} index
 * @param {string} status - 'retrying' | 'failed'
 * @param {{label: string, text: string}} notice
 * @returns {boolean} Whether the activity exists and was updated.
 */
export const setTrackerFlatNotice = (state, index, status, notice) => {
    const activity = getTrackerFlatActivity(state, index);
    if (!activity) {
        return false;
    }
    activity.status = status;
    activity.notice = notice;
    return true;
};

/**
 * Mark the flat activity at index as done.
 *
 * @param {Object} state
 * @param {number} index
 */
export const markTrackerActivityDone = (state, index) => {
    const tracker = state.generationTracker;
    if (!tracker || index < 0 || index >= tracker.flat.length) {
        return;
    }
    tracker.flat[index].status = 'done';
};

/**
 * Update the status of an activity identified by section/activity coordinates.
 *
 * @param {Object} state
 * @param {number} sectionIndex
 * @param {number} activityIndex
 * @param {string} status
 */
export const updateTrackerActivityStatusByCoordinates = (state, sectionIndex, activityIndex, status) => {
    const tracker = state.generationTracker;
    if (!tracker || !Array.isArray(tracker.sections) || !tracker.sections[sectionIndex]) {
        return;
    }

    const section = tracker.sections[sectionIndex];
    if (!Array.isArray(section.activities) || !section.activities[activityIndex]) {
        return;
    }

    section.activities[activityIndex].status = status;
};

/**
 * Mark every tracked activity as done and reset the current index. An activity that
 * could not be generated stays as it is: it was not written.
 *
 * @param {Object} state
 * @param {Function} renderTracker - callback to re-render after mutation
 */
export const markAllTrackerActivitiesDone = (state, renderTracker) => {
    const tracker = state.generationTracker;
    if (!tracker || !Array.isArray(tracker.flat)) {
        return;
    }
    tracker.flat.forEach((activity) => {
        if (activity.status === 'failed') {
            return;
        }
        activity.status = 'done';
        activity.notice = null;
    });
    tracker.currentIndex = -1;
    renderTracker();
};
