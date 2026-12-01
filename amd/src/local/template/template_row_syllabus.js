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
 * The file of a file resource row: a badge next to its name that tells whether the generated course keeps the
 * template's file or shows the teacher's syllabus instead, and the modal where the author chooses.
 *
 * The badge shows only while the row's action is "keep": only a kept file resource reaches the new course as a copy
 * whose file can be replaced. state.activitySyllabus holds the choice; the save payload sends it only for kept rows.
 *
 * @module     local_coursegen/local/template/template_row_syllabus
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import Templates from 'core/templates';
import {get_string as getString} from 'core/str';
import {ACTION, CLASS, COMPONENT, EVENT} from 'local_coursegen/local/template/constants';

/** @type {string} The badge of a row. */
const TAG = '[data-region="local_coursegen/template/syllabus-tag"]';
/** @type {string} The chosen option in the modal. */
const CHOICE = 'input[data-region="local_coursegen/template/syllabus-choice"]:checked';
/** @type {string} The option of the modal that replaces the file. */
const REPLACE = 'replace';
/** @type {string} How the badge looks while the template's file stays. */
const LOOK_KEEP = 'tpl-badge-exclude';
/** @type {string} How the badge looks while the file is replaced by the syllabus. */
const LOOK_REPLACE = 'tpl-badge-template';

/**
 * Show the badge of a row only while its action is "keep", with the text of the current choice. Leaving "keep" clears
 * the choice.
 *
 * @param {HTMLElement|null} row The activity row.
 * @param {number} cmid The row's course module id.
 * @param {Object} state The live wizard state from init.js.
 */
export const applySyllabusVisual = (row, cmid, state) => {
    const tag = row ? row.querySelector(TAG) : null;
    if (!tag) {
        return;
    }
    state.activitySyllabus = state.activitySyllabus || {};
    const kept = state.activityAction[cmid] === ACTION.KEEP;
    if (!kept) {
        state.activitySyllabus[cmid] = false;
    }
    const replaced = Boolean(state.activitySyllabus[cmid]);
    tag.textContent = replaced ? tag.dataset.labelReplace : tag.dataset.labelKeep;
    tag.classList.toggle(LOOK_REPLACE, replaced);
    tag.classList.toggle(LOOK_KEEP, !replaced);
    tag.classList.toggle(CLASS.HIDDEN, !kept);
};

/**
 * Open the modal where the author chooses what file the generated course has.
 *
 * @param {HTMLElement} row The activity row.
 * @param {boolean} replaced Whether the file is replaced by the syllabus so far.
 * @param {Function} onSave Called with the new choice (true: replaced by the syllabus) when it is saved.
 * @returns {Promise<void>}
 */
const openSyllabusModal = async(row, replaced, onSave) => {
    const name = row.querySelector('a, span')?.textContent.trim() || '';
    const modal = await ModalSaveCancel.create({
        title: getString('template_syllabus_modal_title', COMPONENT),
        body: Templates.render('local_coursegen/template_syllabus_modal_body', {name, replaced}),
        buttons: {save: getString('save', 'core')},
        removeOnClose: true,
    });
    const root = modal.getRoot();
    root.on(ModalEvents.save, () => {
        const choice = root[0].querySelector(CHOICE);
        onSave(choice ? choice.value === REPLACE : replaced);
    });
    modal.show();
};

/**
 * Seed state from every rendered badge and let a click on one open its modal.
 *
 * @param {HTMLElement} container The rendered course sections review.
 * @param {Object} state The live wizard state from init.js.
 * @param {Function} markDirty Marks the template as changed.
 */
export const bindSyllabusFileTags = (container, state, markDirty) => {
    state.activitySyllabus = state.activitySyllabus || {};
    for (const tag of container.querySelectorAll(TAG)) {
        state.activitySyllabus[parseInt(tag.dataset.id, 10)] = tag.dataset.syllabusfile === '1';
    }
    container.addEventListener(EVENT.CLICK, (event) => {
        const tag = event.target.closest(TAG);
        if (!tag) {
            return;
        }
        event.preventDefault();
        const row = tag.closest('[data-for="cmitem"]');
        const cmid = parseInt(tag.dataset.id, 10);
        openSyllabusModal(row, Boolean(state.activitySyllabus[cmid]), (replaced) => {
            if (replaced === Boolean(state.activitySyllabus[cmid])) {
                return;
            }
            state.activitySyllabus[cmid] = replaced;
            applySyllabusVisual(row, cmid, state);
            markDirty();
        });
    });
};

/**
 * Whether one activity is saved to show the syllabus: only a kept row whose file is replaced.
 *
 * @param {Object} state The live wizard state from init.js.
 * @param {number} cmid The activity's course module id.
 * @returns {boolean}
 */
export const syllabusFileOf = (state, cmid) => {
    return state.activityAction[cmid] === ACTION.KEEP && Boolean((state.activitySyllabus || {})[cmid]);
};
