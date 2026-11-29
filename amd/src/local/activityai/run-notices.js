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
 * Markup of the notices of an Activity AI run: the calm retry notice and the failure alert with its Retry button.
 *
 * @module     local_coursegen/local/activityai/run-notices
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {bsClass} from 'local_coursegen/local/bootstrap_classes';

/**
 * Escape a value for HTML text and attributes.
 *
 * @param {*} value
 * @returns {string}
 */
export const escapeHtml = (value) => {
    return String(value || '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
};

/**
 * The notice shown while the service retries: a "Retrying…" badge with a spinner and what is being retried.
 *
 * @param {string} text The translated retry message; empty when nothing is retrying.
 * @param {Object} texts The activityai strings.
 * @returns {string}
 */
export const retryNoticeHtml = (text, texts) => {
    if (!text) {
        return '';
    }
    const spinner = '<span class="spinner-border spinner-border-sm ' + bsClass('iconspacing1') + '" ' +
        'aria-hidden="true"></span>';
    return '' +
        '<div class="cg-activity-retry alert alert-info d-flex align-items-center my-3" role="status" ' +
            'aria-live="polite" data-region="local_coursegen/activity/retry-notice">' +
            '<span class="cg-activity-retry-badge badge bg-info text-white ' + bsClass('iconspacing2') + '">' +
                spinner + escapeHtml(texts.activity_retrying_label) +
            '</span>' +
            '<span class="cg-activity-retry-text small">' + escapeHtml(text) + '</span>' +
        '</div>';
};

/**
 * The headline of a failure, by its code.
 *
 * @param {string} errorCode
 * @param {Object} texts The activityai strings.
 * @returns {string}
 */
const headlineFor = (errorCode, texts) => {
    const headlineByCode = {
        'high_demand': texts.activityai_error_high_demand,
        'stream_error': texts.activityai_error_disconnected,
    };
    if (headlineByCode[errorCode]) {
        return headlineByCode[errorCode];
    }
    return texts.activityai_error_generation_failed;
};

/**
 * The Retry button of a retriable failure.
 *
 * @param {number|string} runId
 * @param {Object} texts The activityai strings.
 * @returns {string}
 */
const retryButtonHtml = (runId, texts) => {
    return '' +
        '<button type="button" class="btn btn-primary btn-sm mt-2" ' +
            'data-action="local_coursegen/activity/retry-run" data-run-id="' + escapeHtml(runId) + '">' +
            '<i class="fa fa-refresh ' + bsClass('iconspacing1') + '" aria-hidden="true"></i>' +
            escapeHtml(texts.activityai_retry_action) +
        '</button>';
};

/**
 * The "Not generated" badge of an activity that could not be generated after its retries.
 *
 * @param {string} errorCode
 * @param {Object} texts The activityai strings.
 * @returns {string}
 */
const notGeneratedBadgeHtml = (errorCode, texts) => {
    if (errorCode !== 'activity_not_generated') {
        return '';
    }
    return '<span class="cg-activity-retry-failed badge bg-secondary text-white ' + bsClass('iconspacing2') + '">' +
        escapeHtml(texts.activity_not_generated_label) +
    '</span>';
};

/**
 * The alert of a failed run: a headline by error code, the message of the service as detail, and the Retry button
 * when the failure can be retried.
 *
 * @param {{id: number, error: string, errorCode: string, retriable: boolean}} element The run.
 * @param {Object} texts The activityai strings.
 * @returns {string}
 */
export const errorAlertHtml = (element, texts) => {
    if (!element.error) {
        return '';
    }
    const retriable = Boolean(element.retriable);
    const headline = headlineFor(element.errorCode, texts);
    const detail = String(element.error || '');
    let detailHtml = '';
    if (detail && detail !== headline) {
        detailHtml = '<div class="small mt-1">' + escapeHtml(detail) + '</div>';
    }
    let alertClass = 'alert-danger';
    let buttonHtml = '';
    if (retriable) {
        alertClass = 'alert-warning';
        buttonHtml = retryButtonHtml(element.id, texts);
    }
    const badgeHtml = notGeneratedBadgeHtml(element.errorCode, texts);
    return '' +
        '<div class="alert ' + alertClass + ' my-3" role="alert" data-region="local_coursegen/activity/retry-alert">' +
            '<div class="d-flex align-items-start">' +
                '<i class="fa fa-exclamation-triangle ' + bsClass('iconspacing2') + ' mt-1" aria-hidden="true"></i>' +
                '<div>' +
                    '<div class="' + bsClass('fontbold') + '">' + badgeHtml + escapeHtml(headline) + '</div>' +
                    detailHtml +
                    buttonHtml +
                '</div>' +
            '</div>' +
        '</div>';
};

/**
 * Bring the retry notice, or else the failure box, into view inside the window of the activity: the first notice is
 * drawn below what the window shows, and the person must see it without scrolling.
 *
 * @param {Element} wrapper The output of the run.
 */
export const revealNotice = (wrapper) => {
    const notice = wrapper.querySelector('.cg-activity-retry, [data-region="local_coursegen/activity/retry-alert"]');
    if (notice) {
        notice.scrollIntoView({block: 'nearest', behavior: 'smooth'});
    }
};
