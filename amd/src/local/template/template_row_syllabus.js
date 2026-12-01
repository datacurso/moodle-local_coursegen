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
 * The "Replace this file with the teacher's syllabus" checkbox of a file resource row.
 *
 * The server renders it checked when the template saved it, and shows it only while the row's action is "keep": only
 * a kept file resource reaches the new course as a copy whose file can be replaced. state.activitySyllabus follows the
 * checkbox; the save payload sends it only for kept rows.
 *
 * @module     local_coursegen/local/template/template_row_syllabus
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {ACTION, CLASS, EVENT} from 'local_coursegen/local/template/constants';

/** @type {string} The block of the checkbox in a row. */
const BLOCK = '[data-region="local_coursegen/template/syllabus-file"]';
/** @type {string} The checkbox itself. */
const INPUT = 'input[data-region="local_coursegen/template/syllabus-file-input"]';

/**
 * Show the checkbox of a row only while its action is "keep".
 *
 * @param {HTMLElement|null} row The activity row.
 * @param {number} cmid The row's course module id.
 * @param {Object} state The live wizard state from init.js.
 */
export const applySyllabusVisual = (row, cmid, state) => {
    const block = row ? row.querySelector(BLOCK) : null;
    if (!block) {
        return;
    }
    block.classList.toggle(CLASS.HIDDEN, state.activityAction[cmid] !== ACTION.KEEP);
};

/**
 * Seed state from every rendered checkbox and keep it in sync.
 *
 * @param {HTMLElement} container The rendered course sections review.
 * @param {Object} state The live wizard state from init.js.
 * @param {Function} markDirty Called when the admin changes a checkbox.
 */
export const bindSyllabusFileToggles = (container, state, markDirty) => {
    state.activitySyllabus = state.activitySyllabus || {};
    for (const input of container.querySelectorAll(INPUT)) {
        const cmid = parseInt(input.dataset.id);
        state.activitySyllabus[cmid] = input.checked;
        input.addEventListener(EVENT.CHANGE, () => {
            state.activitySyllabus[cmid] = input.checked;
            markDirty();
        });
    }
};

/**
 * Whether one activity is saved to show the syllabus: only a kept row whose checkbox is ticked.
 *
 * @param {Object} state The live wizard state from init.js.
 * @param {number} cmid The activity's course module id.
 * @returns {boolean}
 */
export const syllabusFileOf = (state, cmid) => {
    return state.activityAction[cmid] === ACTION.KEEP && Boolean((state.activitySyllabus || {})[cmid]);
};
