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
    showAddedStructure,
    showUnitCopies,
} from 'local_coursegen/local/courseai/template/generation_checklist';
import {showWorkingIndicator} from 'local_coursegen/local/courseai/ui/feedback-progress';
import {resetStatus, showNotice, showStepRetry} from 'local_coursegen/local/courseai/template/generation_status';
import {STATUS_CLASS, ALL_STATUS_CLASSES, markRow} from 'local_coursegen/local/courseai/template/row_status';
import {markImagesTotalKnown, onPicture} from 'local_coursegen/local/courseai/template/images_panel';
import {tellMap, tellSection} from 'local_coursegen/local/courseai/template/generation_narration';
import {resetPlanList, showPlan} from 'local_coursegen/local/courseai/template/plan_list';
import {skipActivity} from 'local_coursegen/local/courseai/template/skipped_activities';
import {
    failActivityRow, finishActivity, reviewActivities, startActivities, startActivity,
} from 'local_coursegen/local/courseai/template/activity_rows';
import {reaskActivity, retryActivity, waitActivity} from 'local_coursegen/local/courseai/template/activity_retries';

export {STATUS_CLASS, ALL_STATUS_CLASSES, markRow};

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
    activity_progress_init: startActivities,
    activity_progress_start: startActivity,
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
    // An attempt that failed is told with why, and the row says which attempt and counts the wait down.
    activity_retry: retryActivity,
    // The AI service asked to wait inside one activity: its row reads the same as a retry.
    activity_retry_wait: waitActivity,
    // One part of an activity is asked again: its row says which part and which attempt.
    activity_reask: reaskActivity,
    // The person chose to go on without an activity given up: its row and the thread say it will be left out.
    activity_skipped: skipActivity,
    // A step of the run that is not an activity is tried again: the line under the phase counts its wait down.
    step_retry: (data) => {
        showStepRetry(data);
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
