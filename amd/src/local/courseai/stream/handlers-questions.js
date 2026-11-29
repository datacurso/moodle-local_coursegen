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
 * The 'questions' pause of the free course stream: the service asks before it plans, with the question card of the
 * template mode. The answers are sent, asked again when they could not be sent, and the planning stream opens again.
 *
 * @module     local_coursegen/local/courseai/stream/handlers-questions
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {askQuestions, getQuestionStrings, summarize} from 'local_coursegen/local/courseai/template/generation_questions';
import {pickFile} from 'local_coursegen/local/courseai/template/syllabus_picker';
import {hideWorkingIndicator} from 'local_coursegen/local/courseai/ui/feedback-progress';

/**
 * Send the answers of a free course generation.
 *
 * @param {number} recordid The local session id.
 * @param {Object} reply {skipped, answers: [{question_id, value}]}
 * @returns {Promise<Object>} {settled, answered, images}
 */
const sendAnswers = (recordid, reply) => Ajax.call([{
    methodname: 'local_coursegen_answer_course_questions',
    args: {
        recordid: Number(recordid) || 0,
        skipped: Boolean(reply.skipped),
        answers: (reply.answers || []).map((answer) => ({
            questionid: answer.question_id,
            value: JSON.stringify(answer.value),
        })),
    },
}])[0];

/**
 * Handle 'questions': stop the stream, take the answers and resume planning.
 *
 * @param {Object} data The event: {questions, phase, can_skip}.
 * @param {Object} ctx The stream handler context.
 * @returns {Promise<void>}
 */
export const handleQuestions = async(data, ctx) => {
    const {state, emitLog, openSSEStream} = ctx;
    state.isStreaming = false;
    hideWorkingIndicator();
    // Like review_needed, the questions are a terminal pause for this stream.
    if (typeof ctx.closeStream === 'function') {
        ctx.closeStream();
    }
    const text = await getQuestionStrings();
    for (;;) {
        // eslint-disable-next-line no-await-in-loop
        const reply = await askQuestions(data, {pickFile});
        try {
            // eslint-disable-next-line no-await-in-loop
            await sendAnswers(state.sessionid, reply);
        } catch (error) {
            if (typeof emitLog === 'function') {
                emitLog({actor: 'ai', kind: 'danger', message: error.message || text.required});
            }
            continue;
        }
        if (typeof emitLog === 'function') {
            emitLog({actor: 'user', kind: 'user', message: summarize(data.questions || [], reply, text)});
        }
        break;
    }
    openSSEStream(state.streamingurl, 0, 'planning');
};
