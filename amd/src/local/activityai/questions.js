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
 * The questions the service asks before it plans an activity, drawn with the question card of the template mode.
 *
 * The service decides what to ask and how it is answered; this module shows the card in the activity window, sends
 * the answers and asks again when they could not be sent, so the run never goes on with answers the service did
 * not take. A file answer travels as the draft item the person picked; the server uploads it to the generation.
 *
 * @module     local_coursegen/local/activityai/questions
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import YUI from 'core/yui';
import {askQuestions} from 'local_coursegen/local/courseai/template/generation_questions';
import * as repository from 'local_coursegen/local/activityai/repository';
import {regions, activityRegions} from 'local_coursegen/selectors';

/**
 * Send the answers of an activity generation.
 *
 * @param {number} courseid
 * @param {string} jobid
 * @param {Object} reply {skipped, answers: [{question_id, value}]}
 * @returns {Promise<Object>} {settled, answered, images}
 */
const sendAnswers = (courseid, jobid, reply) => Ajax.call([{
    methodname: 'local_coursegen_answer_activity_questions',
    args: {
        courseid,
        jobid,
        skipped: Boolean(reply.skipped),
        answers: (reply.answers || []).map((answer) => ({
            questionid: answer.question_id,
            value: JSON.stringify(answer.value),
        })),
    },
}])[0];

/**
 * Open the filepicker of the activity window and wait for a file.
 *
 * Moodle's picker answers as soon as it opens, so nothing resolves until a file is picked.
 *
 * @param {number} courseid
 * @returns {Promise<Object|null>} {filename, draftitemid}, or null when the picker could not be opened.
 */
const pickFile = async(courseid) => {
    const pickerdata = await repository.initFilepicker({courseid});
    if (!pickerdata || !pickerdata.clientid || !pickerdata.draftitemid || !pickerdata.options) {
        return null;
    }
    const options = JSON.parse(pickerdata.options);
    const clientIdKey = 'client_id';
    options[clientIdKey] = pickerdata.clientid;
    options.itemid = pickerdata.draftitemid;
    return new Promise((resolve) => {
        YUI.use('core_filepicker', 'node', 'node-event-simulate', 'core_dndupload', (Y) => {
            if (pickerdata.templates) {
                M.core_filepicker.set_templates(Y, JSON.parse(pickerdata.templates));
            }
            options.formcallback = (fileinfo) => resolve({
                filename: fileinfo && fileinfo.file ? String(fileinfo.file) : '',
                draftitemid: options.itemid,
            });
            if (!M.core_filepicker.instances[options[clientIdKey]]) {
                M.core_filepicker.init(Y, options);
            }
            M.core_filepicker.instances[options[clientIdKey]].show();
        });
    });
};

/**
 * Show the questions in the activity window and resolve once the service took the answers.
 *
 * @param {Object} data The questions event: {questions, phase, can_skip}.
 * @param {number} courseid
 * @param {string} jobid
 * @returns {Promise<Object>} The service's reply: {settled, answered, images}.
 */
export const answerActivityQuestions = async(data, courseid, jobid) => {
    const host = document.querySelector(activityRegions.root + ' ' + regions.output) || undefined;
    for (;;) {
        // eslint-disable-next-line no-await-in-loop
        const reply = await askQuestions(data, {pickFile: () => pickFile(courseid), host});
        try {
            // eslint-disable-next-line no-await-in-loop
            return await sendAnswers(courseid, jobid, reply);
        } catch (error) {
            // eslint-disable-next-line no-await-in-loop
            await Notification.exception(error);
        }
    }
};
