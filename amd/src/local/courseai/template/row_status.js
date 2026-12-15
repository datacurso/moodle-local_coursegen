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
 * The generation state (waiting, writing, retrying, done, not generated) of each activity row of the structure
 * preview. The rows are drawn again every time the structure changes, which drops their classes, so the state is kept
 * here by uid and given back after each render. This module imports nothing so both the stream events and the renderer
 * can use it; what else a row shows (a retry label) registers with onRowsRepainted.
 *
 * @module     local_coursegen/local/courseai/template/row_status
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** The status classes the shared generation stylesheet reacts to. */
export const STATUS_CLASS = {
    pending: 'cg-gen-pending',
    running: 'cg-gen-active',
    retrying: 'cg-gen-retrying',
    done: 'cg-gen-done',
    failed: 'cg-gen-failed',
};
export const ALL_STATUS_CLASSES = Object.values(STATUS_CLASS);

/** @type {Map<string, string>} The last status of each uid, a key of STATUS_CLASS. */
const statuses = new Map();

/** @type {Set<Function>} What else a row shows about its generation, painted again after each render. */
const repainters = new Set();

/**
 * Put one status on the row of a uid, when that row is on the page.
 *
 * @param {string} uid
 * @param {string} status A key of STATUS_CLASS.
 */
const paintRow = (uid, status) => {
    const row = document.querySelector(`[data-generation-uid="${uid}"]`);
    if (!row) {
        return;
    }
    row.classList.remove(...ALL_STATUS_CLASSES);
    row.classList.add(STATUS_CLASS[status] || STATUS_CLASS.pending);
};

/**
 * Mark one activity row with the state its generation is in, and remember it for the next render.
 *
 * @param {string} uid
 * @param {string} status A key of STATUS_CLASS.
 */
export const markRow = (uid, status) => {
    statuses.set(String(uid), status);
    paintRow(uid, status);
};

/**
 * Give every row on the page the status it had before the structure was drawn again.
 */
export const reapplyRowStatuses = () => {
    statuses.forEach((status, uid) => paintRow(uid, status));
    repainters.forEach((repaint) => repaint());
};

/**
 * Paint something more on the rows every time the structure is drawn again, such as the label of a retry.
 *
 * @param {Function} repaint Called with no arguments after the statuses are given back.
 */
export const onRowsRepainted = (repaint) => {
    repainters.add(repaint);
};

/**
 * Forget every remembered status: a run starts or ends and its rows go back to plain.
 */
export const forgetRowStatuses = () => {
    statuses.clear();
};
