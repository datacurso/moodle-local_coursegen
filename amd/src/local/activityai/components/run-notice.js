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
 * The notice under a run of the Activity AI window: why it failed, with «Intentar de nuevo» when it can be tried again
 * and which manual retry did not make it; or, for a run a manual retry took over, one note that says the retry is under
 * way and then that the activity was generated on it. A run whose manual retry failed too shows nothing: the newer
 * run tells it, so the activity has one message.
 *
 * @module     local_coursegen/local/activityai/components/run-notice
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {bsClass} from 'local_coursegen/local/bootstrap_classes';

/** The data-action of the button that tries a run again. */
export const RETRY_ACTION = 'local_coursegen/activity/retry-run';

/**
 * A text written inside markup, read as text and never as markup.
 *
 * @param {*} value
 * @returns {string}
 */
export const safeText = (value) => String(value || '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

/**
 * A language string with its {$a} filled in.
 *
 * @param {string} text
 * @param {*} value
 * @returns {string}
 */
const fill = (text, value) => String(text || '').replace('{$a}', String(value));

/**
 * The note of a run a manual retry took over: under way, or the activity generated on it.
 *
 * @param {Object} element The run.
 * @param {Object} texts
 * @returns {string}
 */
const retriedNoteHtml = (element, texts) => {
    if (element.retryoutcome === 'failed') {
        return '';
    }
    const resolved = element.retryoutcome === 'resolved';
    const text = resolved
        ? fill(texts.activityai_manual_retry_resolved, element.retriedas)
        : fill(texts.activityai_manual_retry_running, element.retriedas);
    const alertClass = resolved ? 'alert-success' : 'alert-info';
    return '<div class="alert ' + alertClass + ' my-3" role="status" ' +
        'data-region="local_coursegen/activity/retry-note">' + safeText(text) + '</div>';
};

/**
 * The headline of a failed run, by its code.
 *
 * @param {string} code
 * @param {Object} texts
 * @returns {string}
 */
const headlineOf = (code, texts) => {
    const headlineByCode = {
        'high_demand': texts.activityai_error_high_demand,
        'stream_error': texts.activityai_error_disconnected,
        'activity_not_generated': texts.courseai_activity_not_generated,
        'create_failed': texts.activityai_error_create_activity,
    };
    return headlineByCode[code] || texts.activityai_error_generation_failed;
};

/**
 * The box of a failed run: why, and «Intentar de nuevo» with the manual retry that did not make it when it can be
 * tried again.
 *
 * @param {Object} element The run.
 * @param {Object} texts
 * @param {number} runId
 * @returns {string}
 */
const failureHtml = (element, texts, runId) => {
    const retriable = Boolean(element.retriable);
    const headline = headlineOf(element.errorCode, texts);
    const detail = String(element.error || '');
    const detailHtml = detail && detail !== headline ? '<div class="small mt-1">' + safeText(detail) + '</div>' : '';
    const manual = Number(element.manualnumber) || 0;
    const counterHtml = retriable && manual > 0
        ? '<div class="small mt-1" data-region="local_coursegen/activity/manual-retry-count">' +
            safeText(fill(texts.courseai_manual_retry_failed, manual)) + '</div>'
        : '';
    const retryButtonHtml = retriable
        ? '<button type="button" class="btn btn-primary btn-sm mt-2" ' +
            'data-action="' + RETRY_ACTION + '" data-run-id="' + safeText(runId) + '">' +
            '<i class="fa fa-refresh ' + bsClass('iconspacing1') + '" aria-hidden="true"></i>' +
            safeText(texts.activityai_retry_action) +
          '</button>'
        : '';
    const alertClass = retriable ? 'alert-warning' : 'alert-danger';
    return '<div class="alert ' + alertClass + ' my-3" role="alert" data-region="local_coursegen/activity/retry-alert">' +
        '<div class="d-flex align-items-start">' +
            '<i class="fa fa-exclamation-triangle ' + bsClass('iconspacing2') + ' mt-1" aria-hidden="true"></i>' +
            '<div>' +
                '<div class="' + bsClass('fontbold') + '">' + safeText(headline) + '</div>' +
                detailHtml + counterHtml + retryButtonHtml +
            '</div>' +
        '</div>' +
    '</div>';
};

/**
 * The notice under a run, or '' when it has none.
 *
 * @param {Object} element The run.
 * @param {Object} texts The strings of the window.
 * @param {number} runId
 * @returns {string}
 */
export const runNoticeHtml = (element, texts, runId) => {
    if (Number(element.retriedas) > 0) {
        return retriedNoteHtml(element, texts);
    }
    if (!element.error) {
        return '';
    }
    return failureHtml(element, texts, runId);
};

/**
 * Whether a run drawn again brings itself into view: the newest run does (its text, its given-up message and its
 * «Intentar de nuevo»), and so does an older one whose note just turned to «Se generó»; an older run drawn again for
 * any other reason stays where it is, so it never pulls the view away from the newest «Intentar de nuevo».
 *
 * @param {Object} element The run drawn.
 * @param {Map<number, Object>} runs Every run of the window.
 * @returns {boolean}
 */
export const scrollsIntoView = (element, runs) => {
    if (element.retryoutcome === 'resolved') {
        return true;
    }
    const ids = Array.from(runs.values(), (run) => Number(run.id) || 0);
    return (Number(element.id) || 0) >= Math.max(0, ...ids);
};
