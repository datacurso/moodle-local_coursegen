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
 * Factory for the createCourseFromSession stream callback.
 *
 * @module     local_coursegen/courseai/bootstrap/create-course-callback
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {showReviewState} from 'local_coursegen/local/courseai/actions/review-state';
import {confirmSkipped} from 'local_coursegen/local/courseai/ui/skipped_modal';

/**
 * Build the async createCourseFromSession callback passed to the stream manager.
 *
 * @param {Object} params
 * @param {Object} params.elements
 * @param {Object} params.stepsUi
 * @param {Object} params.texts
 * @param {Function} params.getActions - Returns the current actions object (late-bound)
 * @param {Function} [params.retrySkipped] - Tries again the activities the person chose to go on without.
 * @returns {Function} async createCourseFromSession callback
 */
export const makeCreateCourseCallback = ({elements, stepsUi, texts, getActions, retrySkipped}) => {
    /** The activities the run went on without, kept for the review opened again later. */
    let skipped = [];

    /**
     * Callback invoked by the stream manager when course generation is complete.
     *
     * @param {Array|null} [leftOut] The activities the run went on without: skipped_activities of the service.
     * @returns {Promise<void>}
     */
    return async(leftOut = null) => {
        if (Array.isArray(leftOut)) {
            skipped = leftOut;
        }
        const actions = getActions();
        if (actions) {
            showReviewState(elements, stepsUi, texts);
            await runCourseReview(actions, skipped, retrySkipped);
        }
    };
};

/**
 * Offer again the review of the course, after it was closed.
 *
 * @param {Object} actions Courseai actions.
 * @param {Array} skipped The activities the run went on without.
 * @param {Function|undefined} retrySkipped Tries them again.
 */
const offerReviewAgain = (actions, skipped, retrySkipped) => {
    const reopen = document.getElementById('courseReviewReopen');
    const reopenBtn = document.getElementById('reviewReopenBtn');
    if (!reopen || !reopenBtn) {
        return;
    }
    reopen.style.display = '';
    reopenBtn.addEventListener('click', () => runCourseReview(actions, skipped, retrySkipped), {once: true});
};

/**
 * Show the course review panel and create the course once the teacher confirms. When the run went on without some
 * activities, the teacher first reads which ones will not be created and chooses: create the course without them,
 * try them again, or go back.
 *
 * Cancelling closes the panel but keeps a "Review and create the course" button, so
 * a generated course can always be created: without it the session had no way out.
 *
 * @param {Object} actions Courseai actions (showCourseReviewPanel, createCourseFromSession).
 * @param {Array} skipped The activities the run went on without.
 * @param {Function|undefined} retrySkipped Tries them again.
 * @returns {Promise<void>}
 */
const runCourseReview = async(actions, skipped, retrySkipped) => {
    const reopen = document.getElementById('courseReviewReopen');
    if (reopen) {
        reopen.style.display = 'none';
    }
    const overrides = await actions.showCourseReviewPanel();
    if (overrides === null) {
        offerReviewAgain(actions, skipped, retrySkipped);
        return;
    }
    const choice = await confirmSkipped(skipped);
    if (choice === 'create') {
        await actions.createCourseFromSession(overrides);
        return;
    }
    if (choice === 'retry' && typeof retrySkipped === 'function') {
        await retrySkipped();
        return;
    }
    offerReviewAgain(actions, skipped, retrySkipped);
};
