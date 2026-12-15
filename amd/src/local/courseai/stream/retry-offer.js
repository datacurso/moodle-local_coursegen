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
 * What a free course run that stopped offers the person: «Intentar de nuevo», counted as a manual retry across the
 * run, with a line that says which manual retry did not make it; and, when activities were given up, «Continuar sin
 * estas actividades», which sets them aside in the service and opens the stream again.
 *
 * @module     local_coursegen/local/courseai/stream/retry-offer
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString, getStrings} from 'core/str';
import {skipFailedActivities} from 'local_coursegen/local/courseai/template/repository';
import {forgetLoggedErrors} from 'local_coursegen/local/courseai/stream/given-up-notes';

/** The data-region of the offer in the thread. */
const OFFER_REGION = 'local_coursegen/stream/retry-offer';

/**
 * The person asked to try again by hand: the thread says which manual retry it is, and the run is opened again.
 *
 * @param {Object} state The state of the run: manualRetries is counted on it.
 * @param {Function} emitLog Adds a turn to the thread.
 * @param {Function} reopen Opens the stream of the run again.
 * @returns {Promise<void>}
 */
export const startManualRetry = async(state, emitLog, reopen) => {
    state.manualRetries = (Number(state.manualRetries) || 0) + 1;
    forgetLoggedErrors(state);
    const text = await getString('courseai_manual_retry_number', 'local_coursegen', state.manualRetries);
    if (typeof emitLog === 'function') {
        emitLog({actor: 'user', kind: 'user', message: text});
    }
    reopen();
};

/**
 * The person chose to go on without the activities given up: the service sets them aside, and the run is opened again.
 *
 * @param {Object} state The state of the run: {sessionid}.
 * @param {Function} reopen Opens the stream of the run again.
 * @returns {Promise<void>}
 */
const skipGivenUp = async(state, reopen) => {
    forgetLoggedErrors(state);
    await skipFailedActivities(state.sessionid, 'course');
    reopen();
};

/**
 * A button of the offer.
 *
 * @param {string} label
 * @param {string} className
 * @returns {HTMLButtonElement}
 */
const offerButton = (label, className) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = className;
    button.textContent = label;
    return button;
};

/**
 * The line that says which manual retry did not make it, or null before the first one.
 *
 * @param {number} made The manual retries made so far.
 * @param {string} text
 * @returns {HTMLElement|null}
 */
const counterLine = (made, text) => {
    if (made === 0) {
        return null;
    }
    const line = document.createElement('div');
    line.className = 'small mt-2';
    line.dataset.region = 'local_coursegen/stream/manual-retry-count';
    line.textContent = text;
    return line;
};

/**
 * Put the offer in the thread, in place of an older one.
 *
 * @param {Object} params
 * @param {Object} params.state The state of the run.
 * @param {Function} params.emitLog Adds a turn to the thread.
 * @param {Function} params.reopen Opens the stream of the run again.
 * @param {boolean} params.gaveUp Whether activities were given up, so they can be set aside.
 * @returns {Promise<HTMLElement|null>} The offer.
 */
export const showRetryOffer = async({state, emitLog, reopen, gaveUp}) => {
    const feed = document.getElementById('cgLogAfter') || document.getElementById('cgLog');
    if (!feed) {
        return null;
    }
    feed.querySelector(`[data-region="${OFFER_REGION}"]`)?.remove();
    const made = Number(state.manualRetries) || 0;
    const [retryLabel, skipLabel] = await getStrings([
        {key: 'courseai_retry', component: 'local_coursegen'},
        {key: 'courseai_skip_failed_activities', component: 'local_coursegen'},
    ]);
    const counterText = await getString('courseai_manual_retry_failed', 'local_coursegen', made);
    const offer = document.createElement('div');
    offer.dataset.region = OFFER_REGION;
    const counter = counterLine(made, counterText);
    if (counter) {
        offer.append(counter);
    }
    const retry = offerButton(retryLabel, 'cg-retry-btn btn btn-warning btn-sm mt-2');
    retry.addEventListener('click', () => {
        offer.remove();
        startManualRetry(state, emitLog, reopen).catch(() => undefined);
    });
    offer.append(retry);
    if (gaveUp) {
        const skip = offerButton(skipLabel, 'cg-skip-btn btn btn-outline-secondary btn-sm mt-2 ml-2');
        skip.addEventListener('click', () => {
            offer.remove();
            skipGivenUp(state, reopen).catch(() => undefined);
        });
        offer.append(skip);
    }
    feed.appendChild(offer);
    return offer;
};
