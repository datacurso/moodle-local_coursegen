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
 * What the stream says about each activity of a template run, applied to its row of the structure, its item of the
 * progress list and the status bar of the thread: it starts, it is tried again (with its attempt and the wait counted
 * down on the row), one of its parts is asked again, it is made, or it is given up on and its row says it was not
 * generated.
 *
 * @module     local_coursegen/local/courseai/template/activity_rows
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    addActivity,
    closeActivity,
    failActivity,
    openChecklist,
    writeActivity,
} from 'local_coursegen/local/courseai/template/generation_checklist';
import {showWorkingIndicator} from 'local_coursegen/local/courseai/ui/feedback-progress';
import {isWaiting, resetStatus} from 'local_coursegen/local/courseai/template/generation_status';
import {getString} from 'core/str';
import {markRow} from 'local_coursegen/local/courseai/template/row_status';
import {
    clearRowLabel, clearRowLabels, rowLabelOf, showRowNotGenerated, showRowReask, showRowRetry, showRowSkipped,
} from 'local_coursegen/local/courseai/template/row_labels';
import {tellFailure, tellGenerated, tellRetry} from 'local_coursegen/local/courseai/template/activity_notes';
import {forgetAllGivenUp, forgetGivenUp, noteGivenUp} from 'local_coursegen/local/courseai/template/given_up';

/** The activities being written, by uid, in the order they started: the last one is the one the status bar names. */
const running = new Map();

/**
 * The run moved: a notice about a wait that is over leaves, and the status bar of the thread says again what is being
 * written, the activity started last or, when none is going, the phase. While the AI service still asks to wait,
 * that notice stays.
 *
 * @param {Object} progress Mutable {total, done} counters.
 * @param {Function} paintStage Shows one phase label, by key.
 * @returns {void}
 */
const showMoving = (progress, paintStage) => {
    if (isWaiting() || (progress.total > 0 && progress.done >= progress.total)) {
        return;
    }
    resetStatus();
    const names = [...running.values()].filter(Boolean);
    if (names.length === 0) {
        if (typeof paintStage === 'function') {
            paintStage('activities');
        }
        return;
    }
    getString('courseai_template_working_activity', 'local_coursegen', names[names.length - 1])
        .then((text) => showWorkingIndicator({}, text))
        .catch(() => undefined);
};

/**
 * Reset the progress counters for a phase that is starting over.
 *
 * @param {Object} progress Mutable {total, done} counters.
 * @param {Object} data
 */
const resetProgress = (progress, data) => {
    progress.total = Math.max(0, Number(data.total) || 0);
    progress.done = 0;
    progress.doneUids = new Set();
};

/**
 * Count one finished activity once: the same activity is never counted twice, whatever the stream repeats.
 *
 * @param {string} uid
 * @param {Object} progress Mutable {total, done, doneUids} counters.
 * @returns {boolean} Whether it was not counted before.
 */
const countDone = (uid, progress) => {
    if (!(progress.doneUids instanceof Set)) {
        progress.doneUids = new Set();
    }
    if (progress.doneUids.has(uid)) {
        return false;
    }
    progress.doneUids.add(uid);
    progress.done = progress.doneUids.size;
    return true;
};

/**
 * The review lists every activity the run wrote: it is what the count shows, even when the stream that told each one
 * was cut and some of their events never arrived (the run went on and was reached again).
 *
 * @param {Object} data A review_needed event with its generated_activities.
 * @param {Object} progress Mutable {total, done, doneUids} counters.
 * @returns {string} 'review'
 */
export const reviewActivities = (data, progress) => {
    const written = (Array.isArray(data.generated_activities) ? data.generated_activities : [])
        .filter((activity) => activity && activity.uid);
    progress.total = Math.max(Number(progress.total) || 0, written.length);
    for (const activity of written) {
        const uid = String(activity.uid);
        // Every written activity ends as done, counted before or not: its row may have been drawn again since.
        clearRowLabel(uid);
        markRow(uid, 'done');
        if (countDone(uid, progress)) {
            closeActivity(uid, progress);
        }
    }
    // Every activity set aside reads «Se omitirá» at the review, whatever its row said before.
    const skipped = (Array.isArray(data.skipped_activities) ? data.skipped_activities : [])
        .filter((activity) => activity && activity.uid);
    for (const activity of skipped) {
        markRow(activity.uid, 'failed');
        if (rowLabelOf(activity.uid)?.kind !== 'skipped') {
            showRowSkipped(activity).catch(() => undefined);
        }
    }
    return 'review';
};

/**
 * One activity's generation failed or finished; count it and, once every
 * activity is accounted for, move the header on to the next phase.
 *
 * @param {Object} data
 * @param {Object} progress Mutable {total, done} counters.
 * @param {Function} paintStage Shows one phase label, by key.
 * @returns {string} ''
 */
export const finishActivity = (data, progress, paintStage) => {
    clearRowLabel(data.uid);
    forgetGivenUp(data.uid);
    markRow(data.uid, 'done');
    tellGenerated(data).catch(() => undefined);
    writeActivity(data.uid, data.text || '');
    running.delete(String(data.uid));
    if (countDone(String(data.uid), progress)) {
        closeActivity(data.uid, progress);
    }
    showMoving(progress, paintStage);
    if (progress.total > 0 && progress.done >= progress.total) {
        paintStage('saving');
    }
    return '';
};

/**
 * One activity's generation failed after its retries: its row says it was not generated, it carries no check, it is
 * not counted and the header does not move on to saving: the run itself then fails, and the manual retry makes what is
 * missing.
 *
 * @param {Object} data
 * @param {Object} progress Mutable {total, done} counters.
 * @returns {string} ''
 */
export const failActivityRow = (data, progress) => {
    running.delete(String(data.uid));
    noteGivenUp(data);
    markRow(data.uid, 'failed');
    showRowNotGenerated(data).catch(() => undefined);
    failActivity(data.uid, progress);
    tellFailure(data).catch(() => undefined);
    return '';
};

/**
 * A new pass over the activities starts: nothing is being written yet and no row keeps a label, but «Se omitirá».
 *
 * @param {Object} data An activity_progress_init event: {total}.
 * @param {Object} progress Mutable {total, done} counters.
 * @param {Function} paintStage Shows one phase label, by key.
 * @returns {string} ''
 */
export const startActivities = (data, progress, paintStage) => {
    resetStatus();
    running.clear();
    clearRowLabels({keepSkipped: true});
    forgetAllGivenUp();
    resetProgress(progress, data);
    openChecklist(progress);
    paintStage('activities');
    return '';
};

/**
 * One activity starts being written: its row shows it, without the label of an earlier attempt.
 *
 * @param {Object} data An activity_progress_start event: {uid, name}.
 * @param {Object} progress Mutable {total, done} counters.
 * @param {Function} paintStage Shows one phase label, by key.
 * @returns {string} ''
 */
export const startActivity = (data, progress, paintStage) => {
    clearRowLabel(data.uid);
    forgetGivenUp(data.uid);
    markRow(data.uid, 'running');
    addActivity(data);
    running.delete(String(data.uid));
    running.set(String(data.uid), data.name || '');
    showMoving(progress, paintStage);
    return '';
};

/**
 * An attempt of one activity failed and it is tried again: its row says which attempt and counts the wait down, and
 * the thread tells why.
 *
 * @param {Object} data An activity_retry event: {uid, name, attempt, of, seconds, code}.
 * @returns {string} ''
 */
export const retryActivity = (data) => {
    markRow(data.uid, 'retrying');
    showRowRetry(data);
    tellRetry(data).catch(() => undefined);
    return '';
};

/**
 * The AI service asked to wait inside one activity: its row reads the same as a retry, with the wait counted down.
 *
 * @param {Object} data An activity_retry_wait event: {uid, name, attempt, of, seconds}.
 * @returns {string} ''
 */
export const waitActivity = (data) => {
    markRow(data.uid, 'retrying');
    showRowRetry(data);
    return '';
};

/**
 * One part of an activity is asked again because its answer had a problem: its row says which part and which attempt.
 *
 * @param {Object} data An activity_reask event: {uid, part, number, attempt, of}.
 * @returns {string} ''
 */
export const reaskActivity = (data) => {
    markRow(data.uid, 'retrying');
    showRowReask(data).catch(() => undefined);
    return '';
};
