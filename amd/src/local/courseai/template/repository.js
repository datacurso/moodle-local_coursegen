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
 * AJAX calls for the template-mode guided form.
 *
 * @module     local_coursegen/local/courseai/template/repository
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {buildStartArgs} from 'local_coursegen/local/courseai/template/start_args';

/**
 * Fetch a template's guided-form structure: its sections and activities, the
 * spaces for the teacher's files included, and the section limits.
 *
 * @param {number} templateId
 * @returns {Promise<Object>}
 */
export const getTemplateStructure = (templateId) => fetchMany([{
    methodname: 'local_coursegen_get_template_structure',
    args: {templateid: templateId},
}])[0];

/**
 * Open a generation: exports the template, attaches the syllabus and the files
 * of the spaces, and returns the stream whose consumption actually runs it.
 *
 * @param {number} templateId
 * @param {string} prompt The professor's single general instruction.
 * @param {number} draftItemId Draft area holding the syllabus, 0 when none.
 * @param {string} lang Language the professor picked for the course, empty for the template's own.
 * @param {boolean} withImages Whether the professor asked for the images to be generated.
 * @param {number|null} units Number of units wanted, null to keep the template's own.
 * @param {number} guidelineId Institutional guideline id, 0 for none (only the id travels, the server reads the text).
 * @param {Object[]} spaceFiles The file of each space: {cmid, draftitemid}.
 * @param {Object[]} spaceActivities The activity the teacher brings to each space: {uid, cmid}.
 * @param {Object[]} spaceChoices The activity the teacher adds in each space, {uid, modname, instruction, mode}.
 * @returns {Promise<Object>} {threadid, sessionid, streamurl}
 */
export const startTemplateGeneration = (
    templateId, prompt, draftItemId, lang, withImages, units = null, guidelineId = 0,
    spaceFiles = [], spaceActivities = [], spaceChoices = []
) => {
    const args = buildStartArgs(
        templateId, prompt, draftItemId, lang, withImages, units, guidelineId, spaceFiles, spaceActivities, spaceChoices
    );
    return fetchMany([{methodname: 'local_coursegen_start_template_generation', args}])[0];
};

/**
 * Answer the review of the generated course that a paused run is waiting on.
 *
 * @param {number} sessionId
 * @param {string} action 'accept' or 'replan_activity'.
 * @param {string[]} targetIds Activity uids to generate again; empty means all of them.
 * @param {string} instruction What to change, in the professor's own words.
 * @returns {Promise<Object>} {status}
 */
export const sendTemplateReviewFeedback = (sessionId, action, targetIds, instruction) => fetchMany([{
    methodname: 'local_coursegen_template_review_feedback',
    args: {
        sessionid: sessionId,
        action: action,
        targetids: targetIds || [],
        instruction: instruction || '',
    },
}])[0];

/**
 * The course settings the generation proposes, for the teacher to review before the course exists.
 *
 * @param {number} sessionId
 * @returns {Promise<Object>} {fullname, shortname, category, categories}
 */
export const getTemplateCourseSettings = (sessionId) => fetchMany([{
    methodname: 'local_coursegen_get_template_course_settings',
    args: {recordid: sessionId},
}])[0];

/**
 * Build the course, once the stream has reported the generation complete and the
 * teacher has reviewed its name.
 *
 * @param {number} sessionId
 * @param {Object} overrides What the teacher chose at the review: {fullname, shortname, category, startdate}, each optional.
 * @returns {Promise<Object>} {success, courseid, fullname, shortname, message, courseurl}
 */
export const finishTemplateGeneration = (sessionId, overrides) => fetchMany([{
    methodname: 'local_coursegen_finish_template_generation',
    args: {
        sessionid: sessionId,
        fullname: overrides.fullname || '',
        shortname: overrides.shortname || '',
        category: overrides.category || 0,
        startdate: overrides.startdate || '',
    },
}])[0];

/**
 * Let a generation that failed go on, keeping what it already made: the stream is opened again afterwards.
 *
 * @param {number} sessionId
 * @returns {Promise<Object>} {reset}
 */
export const retryTemplateGeneration = (sessionId) => fetchMany([{
    methodname: 'local_coursegen_retry_template_generation',
    args: {sessionid: sessionId},
}])[0];

/**
 * Go on without the activities a run gave up on after their retries: the service sets them aside. Opening the stream
 * again is what goes on with the run. Template and free course runs use it.
 *
 * @param {number} sessionId The local session id.
 * @param {string} mode 'template' or 'course'.
 * @returns {Promise<Object>} {skipped: [{uid, index, name}]}
 */
export const skipFailedActivities = (sessionId, mode) => fetchMany([{
    methodname: 'local_coursegen_skip_failed_activities',
    args: {sessionid: sessionId, mode},
}])[0];

/**
 * Keep the name the AI proposed on the session, so the list of recent courses shows it.
 *
 * @param {number} sessionId
 * @param {string} fullname
 * @param {string} shortname
 * @returns {Promise<Object>} {saved}
 */
/**
 * Tell the service to stop the run of a session; it answers once nothing of it is running any more.
 *
 * @param {number} sessionId
 * @returns {Promise<Object>} {wasrunning, stopped}
 */
export const stopTemplateGeneration = (sessionId) => fetchMany([{
    methodname: 'local_coursegen_stop_template_generation',
    args: {sessionid: sessionId},
}])[0];

/**
 * Answer the questions a run asked before it started, or go on without answering.
 *
 * @param {number} sessionId
 * @param {boolean} skipped
 * @param {Array<Object>} answers [{question_id, value}]; a file answer carries {draftitemid, filename}.
 * @returns {Promise<Object>} {settled, answered}
 */
export const answerTemplateQuestions = (sessionId, skipped, answers) => fetchMany([{
    methodname: 'local_coursegen_answer_template_questions',
    args: {
        sessionid: sessionId,
        skipped: Boolean(skipped),
        answers: answers.map((answer) => ({questionid: answer.question_id, value: JSON.stringify(answer.value)})),
    },
}])[0];

export const nameTemplateSession = (sessionId, fullname, shortname) => fetchMany([{
    methodname: 'local_coursegen_name_template_session',
    args: {sessionid: sessionId, fullname: fullname, shortname: shortname},
}])[0];

/**
 * The addresses of some pictures of a template run: the template's picture each one starts from, and the new one.
 *
 * @param {number} sessionId
 * @param {Object[]} items Each: key, kind, reference, thread_id, file_id, filename, path.
 * @returns {Promise<Object[]>} Each: key, original, current.
 */
export const getTemplateImageUrls = (sessionId, items) => fetchMany([{
    methodname: 'local_coursegen_get_template_image_urls',
    args: {recordid: sessionId, items},
}])[0];
