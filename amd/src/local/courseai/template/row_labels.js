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
 * counting down), while it asks one part of it again ("Fixing chapter 2…", or "Retrying (attempt 4 of 10) · fixing
 * chapter 2…" once the activity was retried) or once it gave up on it ("Not generated") or the person chose to go on
 * without it ("Will be left out"). Several rows can be retrying at the same time, each with its own label. The labels
 * survive the structure being drawn again and the run failing: a row that was not generated says so until it is
 * started again.
 *
 * @module     local_coursegen/local/courseai/template/row_labels
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {knownNotGeneratedText, notGeneratedText} from 'local_coursegen/local/courseai/stream/retry-countdown';
import {activityCountdown} from 'local_coursegen/local/courseai/stream/wait-countdown';
import {reaskText} from 'local_coursegen/local/courseai/stream/retry-steps';
import {onRowsRepainted} from 'local_coursegen/local/courseai/template/row_status';
import {
    LABEL_REGION, labels, removeLabelElement, replaceLabel,
} from 'local_coursegen/local/courseai/template/row_label_store';

export {LABEL_REGION};

/**
 * The row of an activity the service is about to try again, or inside which the AI service asks to wait: it says which
 * attempt and counts the wait down. A wait has no counter of its own: it is told inside the attempt of the activity.
 *
 * @param {Object} data An activity_retry or activity_retry_wait event: {type, uid, attempt, of, seconds}.
 * @param {{attempt: number, of: number}|null} [attempt] The attempt the retries of the activity reached.
 * @returns {void}
 */
export const showRowRetry = (data, attempt = null) => {
    const label = replaceLabel(String(data.uid), 'retrying');
    label.countdown = activityCountdown(data, (text) => label.setText(text), attempt);
    label.countdown.start();
};

/**
 * The row of an activity one part of which the service asks again says which part, inside the attempt of the
 * activity when it was retried, with no counter of its own.
 *
 * @param {Object} data An activity_reask event: {uid, part, number}.
 * @param {{attempt: number, of: number}|null} [attempt] The attempt the retries of the activity reached.
 * @returns {Promise<void>}
 */
export const showRowReask = async(data, attempt = null) => {
    const label = replaceLabel(String(data.uid), 'reask');
    const text = await reaskText(data, attempt);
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
