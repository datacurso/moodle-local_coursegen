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
 * Creates the Moodle activity from the generated job of an Activity AI session.
 *
 * @module     local_coursegen/local/activityai/activity-creation
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import notification from 'core/notification';
import * as repository from 'local_coursegen/local/activityai/repository';

/**
 * The creation failed: the run says why and, unless Moodle refused it for good, offers to try it again.
 *
 * @param {StateManager} stateManager
 * @param {number} runid
 * @param {string} message Why, in the person's language.
 * @param {boolean} retriable
 */
const failCreation = (stateManager, runid, message, retriable) => {
    const state = stateManager.state;
    stateManager.setReadOnly(false);
    const run = state.runs.get(runid);
    if (run) {
        run.error = message;
        run.errorCode = 'create_failed';
        run.retriable = retriable;
        run.completed = false;
        run.reviewneeded = false;
    }
    state.session.locked = false;
    stateManager.setReadOnly(true);
};

/**
 * Create Moodle activity from job id.
 *
 * When Moodle does not create it, the run tells why and offers "Try again" (see retryActivityCreation); without a run
 * the reason is shown in a dialog.
 *
 * @param {StateManager} stateManager
 * @param {Object} uiTexts Texts of the interface.
 * @param {number} [runid] The run whose generation made the activity.
 * @returns {Promise<void>}
 */
export const createActivityFromJob = async(stateManager, uiTexts, runid = 0) => {
    const state = stateManager.state;
    const courseid = Number(state.page.courseid) || 0;
    const jobid = String(state.session.jobid || '');

    if (!courseid || !jobid) {
        return;
    }

    const sectionnum = state.session.sectionnum;
    const beforemod = state.session.beforemod;
    const hasRun = Boolean(runid) && state.runs.has(runid);
    const fallback = String(uiTexts.activityai_error_create_activity || '');

    try {
        const result = await repository.createActivity({
            courseid,
            sectionnum,
            jobid,
            beforemod,
        });

        if (!result || !result.ok) {
            const message = String(result?.message || fallback);
            if (!hasRun) {
                notification.alert('', message, 'close');
                return;
            }
            failCreation(stateManager, runid, message, result?.retriable !== false);
            return;
        }

        const activityUrl = result?.data?.activityurl || null;
        if (activityUrl) {
            window.location.href = activityUrl;
        } else {
            window.location.reload();
        }
    } catch (error) {
        if (!hasRun) {
            notification.exception(error);
            return;
        }
        failCreation(stateManager, runid, String(error?.message || fallback), true);
    }
};

/**
 * "Try again" after the creation of the activity failed: Moodle is asked to create it again from the same result.
 *
 * @param {StateManager} stateManager
 * @param {Object} uiTexts Texts of the interface.
 * @param {number} runid The run whose creation failed.
 * @returns {Promise<void>}
 */
export const retryActivityCreation = async(stateManager, uiTexts, runid) => {
    const state = stateManager.state;
    const run = state.runs.get(runid);
    if (!run) {
        return;
    }
    stateManager.setReadOnly(false);
    run.error = '';
    run.errorCode = '';
    run.retriable = false;
    run.completed = false;
    state.session.locked = true;
    stateManager.setReadOnly(true);

    await createActivityFromJob(stateManager, uiTexts, runid);
};
