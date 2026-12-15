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
 * What the completion card says about the activities of a created course.
 *
 * The counts are those of the course Moodle built; the activities that could not be created are listed with why,
 * and "Try again" asks the server to create only those.
 *
 * @module     local_coursegen/local/courseai/actions/created-activities
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {buildCompletionSummary} from 'local_coursegen/local/courseai/actions/summary';

/**
 * The activities a result says could not be created.
 *
 * @param {Object|null} result
 * @returns {Array<{key: string, title: string, reason: string}>}
 */
export const failedActivitiesOf = (result) => (Array.isArray(result?.failedactivities) ? result.failedactivities : [])
    .filter((item) => item && String(item.key || '') !== '');

/**
 * Build one element with a class and a text.
 *
 * @param {string} tag
 * @param {string} className
 * @param {string} text
 * @returns {HTMLElement}
 */
const node = (tag, className, text = '') => {
    const element = document.createElement(tag);
    element.className = className;
    element.textContent = text;
    return element;
};

/**
 * Render the list of the activities that could not be created, with the button that tries them again.
 *
 * @param {HTMLElement} box
 * @param {Array} failed
 * @param {Object} texts
 * @param {Function} onRetry Called with the keys of the failed activities; rejects when the retry could not run.
 * @returns {void}
 */
const renderFailedList = (box, failed, texts, onRetry) => {
    box.replaceChildren();
    box.hidden = failed.length === 0;
    if (failed.length === 0) {
        return;
    }
    const list = node('ul', 'pc-completion-failed-list');
    failed.forEach((item) => {
        list.append(node('li', 'pc-completion-failed-item', `«${item.title}»: ${item.reason}`));
    });
    const error = node('p', 'pc-completion-failed-error');
    error.hidden = true;
    const button = node('button', 'btn-completion-secondary pc-completion-failed-retry', texts.courseai_completion_failed_retry);
    button.type = 'button';
    button.addEventListener('click', async() => {
        button.disabled = true;
        button.textContent = texts.courseai_completion_failed_retrying;
        error.hidden = true;
        try {
            await onRetry(failed.map((item) => String(item.key)));
        } catch (e) {
            error.textContent = `${texts.courseai_completion_failed_retry_error} ${e?.message || ''}`.trim();
            error.hidden = false;
            button.disabled = false;
            button.textContent = texts.courseai_completion_failed_retry;
        }
    });
    box.append(node('p', 'pc-completion-failed-title', texts.courseai_completion_failed_title), list, error, button);
};

/**
 * Show on the completion card what the course really has, and what is missing from it.
 *
 * @param {Object} args
 * @param {Object} args.result create_course or retry_course_activities answer
 * @param {Object} args.state
 * @param {Object} args.texts
 * @param {Function} args.formatTemplate
 * @param {{title: ?HTMLElement, summary: ?HTMLElement, failedBox: ?HTMLElement}} args.elements
 * @param {Function} args.retry Called with the keys to create again; resolves to the next answer.
 * @returns {number} How many activities could not be created.
 */
export const showCreatedOutcome = ({result, state, texts, formatTemplate, elements, retry}) => {
    const failed = failedActivitiesOf(result);
    const {title, summary, failedBox} = elements;
    if (title) {
        title.textContent = failed.length ? texts.courseai_completion_title_partial : texts.courseai_completion_title;
    }
    if (summary) {
        summary.textContent = buildCompletionSummary(state, texts, formatTemplate, result);
    }
    if (failedBox) {
        renderFailedList(failedBox, failed, texts, async(keys) => {
            const next = await retry(keys);
            showCreatedOutcome({result: next, state, texts, formatTemplate, elements, retry});
        });
    }
    return failed.length;
};
