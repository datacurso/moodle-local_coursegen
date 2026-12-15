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
 * The label under the name of an activity row while the service tries it again ("Retrying (attempt 2 of 10)… in 18 s",
 * counting down), while it asks one part of it again ("Fixing chapter 2 (attempt 2 of 2)…") or once it gave up on it
 * ("Not generated") or the person chose to go on without it ("Will be left out"). Several rows can be retrying at
 * the same time, each with its own label. The labels survive the structure being drawn again and the run failing: a
 * row that was not generated says so until it is started again.
 *
 * @module     local_coursegen/local/courseai/template/row_labels
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {RetryCountdown, knownNotGeneratedText, notGeneratedText} from 'local_coursegen/local/courseai/stream/retry-countdown';
import {reaskText} from 'local_coursegen/local/courseai/stream/retry-steps';
import Selectors from 'local_coursegen/local/courseai/template/selectors';
import {onRowsRepainted} from 'local_coursegen/local/courseai/template/row_status';

/** The data-region value of a label, the one Selectors.regions.rowGenerationLabel finds. */
export const LABEL_REGION = 'local_coursegen/template/row-generation-label';

/** @type {Map<string, RowLabel>} The label of each row that has one, by uid. */
const labels = new Map();

/**
 * The region under the name of the row of one activity, where its notices and its label go.
 *
 * @param {string} uid
 * @returns {Element|undefined}
 */
const regionOf = (uid) => {
    const regions = document.querySelectorAll(Selectors.regions.generationNotices);
    return Array.from(regions).find((region) => region.dataset.noticeUid === uid);
};

/**
 * The label element of a region, made when it has none.
 *
 * @param {Element} region
 * @returns {Element}
 */
const labelElementOf = (region) => {
    const existing = region.querySelector(Selectors.regions.rowGenerationLabel);
    if (existing) {
        return existing;
    }
    const element = document.createElement('span');
    element.setAttribute('data-region', LABEL_REGION);
    element.setAttribute('role', 'status');
    region.appendChild(element);
    return element;
};

/**
 * Take the label element out of the row of one activity.
 *
 * @param {string} uid
 */
const removeLabelElement = (uid) => {
    const region = regionOf(uid);
    if (!region) {
        return;
    }
    const element = region.querySelector(Selectors.regions.rowGenerationLabel);
    if (element) {
        element.remove();
    }
};

/**
 * What one row says about its generation: retrying (with its countdown), a part asked again or not generated.
 */
class RowLabel {
    /**
     * @param {string} uid
     * @param {string} kind 'retrying', 'reask', 'failed' or 'skipped'.
     */
    constructor(uid, kind) {
        this.uid = uid;
        this.kind = kind;
        this.text = '';
        this.countdown = null;
    }

    /**
     * Show a new sentence, unless another label took the place of this one meanwhile.
     *
     * @param {string} text
     */
    setText(text) {
        if (labels.get(this.uid) !== this) {
            return;
        }
        this.text = text;
        this.paint();
    }

    /**
     * Put the label on the row of its activity, when that row is on the page. A label whose sentence is not known yet
     * takes away the one the row showed, so a retry that is over is never left frozen on it.
     */
    paint() {
        if (this.text === '') {
            removeLabelElement(this.uid);
            return;
        }
        const region = regionOf(this.uid);
        if (!region) {
            return;
        }
        const element = labelElementOf(region);
        element.className = `cg-gen-row-label is-${this.kind}`;
        element.textContent = this.text;
    }

    /**
     * Stop its countdown, if it has one.
     */
    stop() {
        if (this.countdown) {
            this.countdown.stop();
        }
    }
}

/**
 * Put a new label on a row, in place of the one it had.
 *
 * @param {string} uid
 * @param {string} kind 'retrying', 'reask', 'failed' or 'skipped'.
 * @returns {RowLabel}
 */
const replaceLabel = (uid, kind) => {
    const previous = labels.get(uid);
    if (previous) {
        previous.stop();
    }
    const label = new RowLabel(uid, kind);
    labels.set(uid, label);
    return label;
};

/**
 * The row of an activity the service is about to try again: it says which attempt and counts the wait down.
 *
 * @param {Object} data An activity_retry or activity_retry_wait event: {uid, attempt, of, seconds}.
 * @returns {void}
 */
export const showRowRetry = (data) => {
    const label = replaceLabel(String(data.uid), 'retrying');
    label.countdown = new RetryCountdown(data, (text) => label.setText(text));
    label.countdown.start();
};

/**
 * The row of an activity one part of which the service asks again says which part and which attempt.
 *
 * @param {Object} data An activity_reask event: {uid, part, number, attempt, of}.
 * @returns {Promise<void>}
 */
export const showRowReask = async(data) => {
    const label = replaceLabel(String(data.uid), 'reask');
    const text = await reaskText(data);
    label.setText(text);
};

/**
 * The row of an activity the service gave up on says it was not generated, at once when the sentence was read before
 * (each retry reads it), and the retry it showed leaves the row in any case.
 *
 * @param {Object} data An activity_progress_failed event: {uid}.
 * @returns {Promise<void>}
 */
export const showRowNotGenerated = async(data) => {
    const label = replaceLabel(String(data.uid), 'failed');
    const known = knownNotGeneratedText();
    label.setText(known);
    if (known !== '') {
        return;
    }
    const text = await notGeneratedText();
    label.setText(text);
};

/**
 * The row of an activity the person chose to go on without says it will be left out.
 *
 * @param {Object} data An activity_skipped event: {uid}.
 * @returns {Promise<void>}
 */
export const showRowSkipped = async(data) => {
    const label = replaceLabel(String(data.uid), 'skipped');
    const text = await getString('courseai_activity_skipped', 'local_coursegen');
    label.setText(text);
};

/**
 * The row of an activity that starts again or is made has no label any more.
 *
 * @param {string|number} uid
 */
export const clearRowLabel = (uid) => {
    const key = String(uid);
    const label = labels.get(key);
    if (!label) {
        return;
    }
    label.stop();
    labels.delete(key);
    removeLabelElement(key);
};

/**
 * No row has a label any more: a new run starts. A new pass of the same run keeps «Se omitirá» on the rows set aside:
 * that pass goes on without them, and a row started again loses it then.
 *
 * @param {{keepSkipped: (boolean|undefined)}} [options]
 */
export const clearRowLabels = ({keepSkipped = false} = {}) => {
    const uids = [...labels.entries()]
        .filter(([, label]) => !(keepSkipped && label.kind === 'skipped'))
        .map(([uid]) => uid);
    uids.forEach(clearRowLabel);
};

/**
 * Whether a row has a label, and which: for the tests and the renderer.
 *
 * @param {string|number} uid
 * @returns {{kind: string, text: string}|null}
 */
export const rowLabelOf = (uid) => {
    const label = labels.get(String(uid));
    if (!label) {
        return null;
    }
    return {kind: label.kind, text: label.text};
};

onRowsRepainted(() => labels.forEach((label) => label.paint()));
