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
 * What the person is offered when a generation stops on an error: say that what was made is kept and offer to try
 * again, in the thread of the left column, instead of a technical error with a stack trace.
 *
 * @module     local_coursegen/local/courseai/template/generation_retry
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString, getStrings} from 'core/str';
import {cardButton, manageCreditsLink, threadCard} from 'local_coursegen/local/courseai/template/thread_card';
import {turn} from 'local_coursegen/local/courseai/template/thread';
import {countManualRetry, manualRetries} from 'local_coursegen/local/courseai/ui/manual_retries';

// The failure of a run whose activities have a mold with nothing for the AI to fill: trying again cannot mend it.
export const UNFILLABLE = 'template_source_invalid';
// The run failed because activities used their ten retries: the card lists them and the page does not retry by itself.
export const GAVE_UP = 'activities_not_generated';
// A refusal because of the license (see classes/local/service/license_failure.php): no credits left, a license not
// valid or not allowed here, a consumption limit. Waiting does not mend it: the person is told why and where to fix it.
export const NO_CREDITS = 'notenoughtokens';
export const LICENSE_CODES = [NO_CREDITS, 'license_not_allowed', 'invalidlicensekey', 'forbidden', 'error_ratelimit_exceeded'];
const STRINGS = [
    'courseai_template_error_title',
    'courseai_template_error_not_generated',
    'courseai_template_error_text',
    'courseai_template_error_high_demand',
    'courseai_template_retry',
    'courseai_template_retry_close',
    'courseai_skip_failed_activities',
    'courseai_license_no_credits_title',
    'courseai_license_no_credits',
    'courseai_license_title',
    'courseai_license_manage',
];

/**
 * The text of a message that may carry markup, read without running anything in it.
 *
 * @param {string} html
 * @returns {string}
 */
const plainText = (html) => new DOMParser().parseFromString(html || '', 'text/html').body.textContent.trim();

/**
 * The title and the text of the card: why it stopped, in the words that fit the failure.
 *
 * @param {string} code
 * @param {string} detail
 * @param {Object} texts The strings of the card, by key.
 * @returns {{title: string, text: string}}
 */
const wordsFor = (code, detail, texts) => {
    if (code === NO_CREDITS) {
        return {title: texts.courseai_license_no_credits_title, text: texts.courseai_license_no_credits};
    }
    if (LICENSE_CODES.includes(code)) {
        return {title: texts.courseai_license_title, text: plainText(detail) || texts.courseai_template_error_text};
    }
    if (code === 'high_demand') {
        return {title: texts.courseai_template_error_title, text: texts.courseai_template_error_high_demand};
    }
    if (code === GAVE_UP) {
        return {title: texts.courseai_template_error_title, text: texts.courseai_template_error_not_generated};
    }
    if (code === UNFILLABLE) {
        return {title: texts.courseai_template_error_title, text: texts.courseai_template_error_unfillable};
    }
    return {title: texts.courseai_template_error_title, text: texts.courseai_template_error_text};
};

/**
 * The line of a card that says which manual retry did not make it, or '' before the first one.
 *
 * @returns {Promise<string>}
 */
const manualRetryFootnote = async() => {
    const made = manualRetries();
    if (made === 0) {
        return '';
    }
    return getString('courseai_manual_retry_failed', 'local_coursegen', made);
};

/**
 * The person asked to try again by hand: the thread says which manual retry it is, counted across the run.
 *
 * @returns {Promise<void>}
 */
export const tellManualRetry = async() => {
    const number = countManualRetry();
    const text = await getString('courseai_manual_retry_number', 'local_coursegen', number);
    turn('user', 'user', text);
};

/**
 * Put the card in the thread and wait for the person's choice.
 *
 * @param {string} code The code the service gave to the failure.
 * @param {string} detail What the service said about it.
 * @param {string[]} names The activities that were not generated after their retries, listed on the card.
 * @param {boolean} withSkip Whether the card also offers to go on without those activities.
 * @returns {Promise<string>} 'retry', 'skip' or 'close'.
 */
const offer = async(code, detail, names, withSkip) => {
    const keys = [...STRINGS, 'courseai_template_error_unfillable'];
    const values = await getStrings([
        ...STRINGS.map((key) => ({key, component: 'local_coursegen'})),
        {key: 'courseai_template_error_unfillable', component: 'local_coursegen', param: detail},
    ]);
    const texts = Object.fromEntries(keys.map((key, index) => [key, values[index]]));
    const {title, text} = wordsFor(code, detail, texts);
    const footnote = await manualRetryFootnote();
    const choices = {retry: cardButton(texts.courseai_template_retry, true)};
    if (withSkip) {
        choices.skip = cardButton(texts.courseai_skip_failed_activities);
    }
    choices.close = cardButton(texts.courseai_template_retry_close);
    const actions = Object.values(choices);
    if (LICENSE_CODES.includes(code)) {
        const manage = manageCreditsLink(texts.courseai_license_manage);
        actions.push(manage);
    }
    const card = threadCard(title, text, actions, names || [], footnote);
    return new Promise((resolve) => {
        Object.entries(choices).forEach(([action, button]) => {
            button.addEventListener('click', () => {
                card.remove();
                resolve(action);
            });
        });
    });
};

/**
 * Ask whether to try again. Trying again is a manual retry: the thread counts it.
 *
 * @param {string} code The code the service gave to the failure.
 * @param {string} detail What the service said about it: for a mold with nothing to fill, the names of the activities;
 *     for a refusal because of the license, its message.
 * @param {string[]} [names] The activities that were not generated after their retries, listed on the card.
 * @returns {Promise<boolean>} True to try again, false to close.
 */
export const askToRetry = async(code, detail = '', names = []) => {
    const action = await offer(code, detail, names, false);
    if (action !== 'retry') {
        return false;
    }
    await tellManualRetry();
    return true;
};

/**
 * Ask what to do with the activities given up after their retries: try them again, go on without them, or close.
 *
 * @param {string} detail What the service said about the failure.
 * @param {string[]} names The activities that were not generated, listed on the card.
 * @returns {Promise<string>} 'retry', 'skip' or 'close'.
 */
export const askAboutGivenUp = async(detail, names) => {
    const action = await offer(GAVE_UP, detail, names, true);
    if (action === 'retry') {
        await tellManualRetry();
    }
    return action;
};

/**
 * What the person decides once a run stopped and nothing more is retried by itself: activities given up may also be
 * set aside, any other failure is tried again or closed.
 *
 * @param {Object} why The failure: {code, message, names}.
 * @returns {Promise<string>} 'retry', 'skip' or 'close'.
 */
export const askAfterFailure = async(why) => {
    if (why.code === GAVE_UP) {
        return askAboutGivenUp(why.message || '', why.names || []);
    }
    const again = await askToRetry(why.code, why.message, why.names);
    if (again) {
        return 'retry';
    }
    return 'close';
};

/**
 * Tell in the thread a refusal because of the license that stops a run before it starts (no credits left...), in
 * plain words with the way to manage the credits, instead of the raw error of the service.
 *
 * @param {Object} error The error a request gave: {errorcode, message}.
 * @returns {Promise<boolean>} True when it was a refusal because of the license and it was told.
 */
export const tellLicenseRefusal = async(error) => {
    const code = error?.errorcode || error?.code || '';
    if (!LICENSE_CODES.includes(code)) {
        return false;
    }
    const [noCreditsTitle, noCredits, licenseTitle, manage, close] = await getStrings([
        'courseai_license_no_credits_title',
        'courseai_license_no_credits_start',
        'courseai_license_title',
        'courseai_license_manage',
        'courseai_template_retry_close',
    ].map((key) => ({key, component: 'local_coursegen'})));
    const closeButton = cardButton(close);
    const card = threadCard(
        code === NO_CREDITS ? noCreditsTitle : licenseTitle,
        code === NO_CREDITS ? noCredits : plainText(error.message),
        [manageCreditsLink(manage, true), closeButton]
    );
    closeButton.addEventListener('click', () => card.remove());
    return true;
};
