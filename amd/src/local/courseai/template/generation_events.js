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
 * Turns one decoded template-generation stream event into a DOM update:
 * which activity row lights up, which item of the progress list is added or
 * closed, and which phase label shows. generation_watch.js decodes the stream
 * and calls this for each event; generation_stream.js owns the phase label itself and passes
 * `paintStage` in rather than this module importing it, so the two never
 * import each other.
 *
 * @module     local_coursegen/local/courseai/template/generation_events
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    addActivity,
    closeActivity,
    failActivity,
    openChecklist,
    showAddedStructure,
    showUnitCopies,
    writeActivity,
} from 'local_coursegen/local/courseai/template/generation_checklist';
import {showWorkingIndicator} from 'local_coursegen/local/courseai/ui/feedback-progress';
import {isWaiting, resetStatus, showNotice} from 'local_coursegen/local/courseai/template/generation_status';
import {getString} from 'core/str';
import {STATUS_CLASS, ALL_STATUS_CLASSES, markRow} from 'local_coursegen/local/courseai/template/row_status';
import {markImagesTotalKnown, onPicture} from 'local_coursegen/local/courseai/template/images_panel';
import {
    forgetRetries, tellFailure, tellMap, tellRetry, tellSection,
} from 'local_coursegen/local/courseai/template/generation_narration';
import {resetPlanList, showPlan} from 'local_coursegen/local/courseai/template/plan_list';


export {STATUS_CLASS, ALL_STATUS_CLASSES, markRow};

/** The activities being written, by uid, in the order they started: the last one is the one the status bar names. */
const running = new Map();

/**
 * The run moved: a notice about a wait that is over leaves, and the status bar of the thread says again what is being
 * written, the activity started last or, when none is going, the phase. While the AI provider still asks to wait,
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
const reviewActivities = (data, progress) => {
    const written = (Array.isArray(data.generated_activities) ? data.generated_activities : [])
        .filter((activity) => activity && activity.uid);
    progress.total = Math.max(Number(progress.total) || 0, written.length);
    for (const activity of written) {
        const uid = String(activity.uid);
        // Every written activity ends as done, counted before or not: its row may have been drawn again since.
        markRow(uid, 'done');
        if (countDone(uid, progress)) {
            closeActivity(uid, progress);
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
const finishActivity = (data, progress, paintStage) => {
    markRow(data.uid, 'done');
    forgetRetries(data.uid);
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
 * One activity's generation failed: it stops looking "in progress", but it is not done, so it carries no check, it is
 * not counted and the header does not move on to saving: the run itself then fails, and a retry makes what is missing.
 *
 * @param {Object} data
 * @param {Object} progress Mutable {total, done} counters.
 * @returns {string} ''
 */
const failActivityRow = (data, progress) => {
    running.delete(String(data.uid));
    markRow(data.uid, 'pending');
    failActivity(data.uid, progress);
    tellFailure(data).catch(() => undefined);
    return '';
};

/** The stages that start once every activity is written, when the number of pictures is final. */
const TOTAL_FINAL_STAGES = ['activity_images', 'saving'];

/** One handler per stream event type, keyed the way the server names them. */
const EVENT_HANDLERS = {
    template_stage: (data, progress, paintStage) => {
        resetStatus();
        paintStage(data.stage);
        // The planned activities get a group of their own, filled section by section while the AI plans.
        if (data.stage === 'planning') {
            resetPlanList();
        }
        // Once every activity is written no new picture can appear: the images pill shows its final total.
        if (TOTAL_FINAL_STAGES.includes(data.stage)) {
            markImagesTotalKnown();
        }
        return '';
    },
    // The line under the header's title is often scrolled out of sight on the right panel: what the person
    // must not miss goes to the status bar of the thread too, which is always in view.
    template_notice: (data) => {
        showNotice(data).then((text) => text && showWorkingIndicator({}, text)).catch(() => undefined);
        return '';
    },
    template_image: (data) => {
        // The pictures are counted and listed by the images pill only, with readable names.
        onPicture(data);
        return '';
    },
    // What the guideline added after the template's own sections joins the structure on the right, and so the list.
    template_structure: (data) => {
        showAddedStructure(data);
        return '';
    },
    // The copies of the template section, one per unit of the syllabus, are drawn after the section they repeat.
    template_unit_copies: (data) => {
        showUnitCopies(data);
        return '';
    },
    review_needed: reviewActivities,
    activity_progress_init: (data, progress, paintStage) => {
        resetStatus();
        running.clear();
        resetProgress(progress, data);
        openChecklist(progress);
        paintStage('activities');
        return '';
    },
    activity_progress_start: (data, progress, paintStage) => {
        markRow(data.uid, 'running');
        addActivity(data);
        running.delete(String(data.uid));
        running.set(String(data.uid), data.name || '');
        showMoving(progress, paintStage);
        return '';
    },
    // What the AI plans, section by section, and every plan it had to write again or could not write, is told as it
    // happens, like free mode tells its plan.
    template_plan_map: (data) => {
        tellMap(data).catch(() => undefined);
        return '';
    },
    template_plan_section: (data) => {
        tellSection(data).catch(() => undefined);
        return '';
    },
    // The whole plan, told once it is written and first to a page opened again, fills the planned activities.
    template_plan: (data) => {
        showPlan(data.sections).catch(() => undefined);
        return '';
    },
    // An attempt that failed is told with why, and the activity is shown working again while it is tried again.
    activity_retry: (data) => {
        markRow(data.uid, 'running');
        tellRetry(data).catch(() => undefined);
        return '';
    },
    activity_progress_done: finishActivity,
    activity_progress_failed: failActivityRow,
    // The AI has questions before it starts: the pass ends so they can be answered, as it does for the review.
    questions: () => 'questions',
    questions_answered: () => '',
    completed: () => 'completed',
    failed: () => 'failed',
};

/**
 * Apply one decoded stream event.
 *
 * @param {Object} data
 * @param {Object} progress Mutable {total, done} counters.
 * @param {Function} paintStage Shows one phase label, by key.
 * @returns {string} '' to keep listening, otherwise 'review'/'questions'/'completed'/'failed'.
 */
export const applyEvent = (data, progress, paintStage) => {
    const handler = EVENT_HANDLERS[data.type];
    if (!handler) {
        return '';
    }
    return handler(data, progress, paintStage);
};
