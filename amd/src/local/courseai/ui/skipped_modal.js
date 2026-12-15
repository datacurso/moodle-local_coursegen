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
 * Before a course is created without some activities, the person reads which ones will not be created and why, and
 * chooses: go back, create the course without them, or try them again. Template and free course mode use it.
 *
 * @module     local_coursegen/local/courseai/ui/skipped_modal
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';

/** The data-action of the button of the modal that tries the activities again. */
const RETRY_ACTION = 'local_coursegen/skipped/retry';

/**
 * A text written inside markup, read as text and never as markup.
 *
 * @param {string} text
 * @returns {string}
 */
const escape = (text) => String(text)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

/**
 * The names of the activities left out, without the empty ones.
 *
 * @param {Array<{name: string}>} skipped
 * @returns {string[]}
 */
export const skippedNames = (skipped) => (Array.isArray(skipped) ? skipped : [])
    .map((activity) => String((activity && activity.name) || '').trim())
    .filter((name) => name !== '');

/**
 * The body of the modal: why, the list, and the button that tries them again.
 *
 * @param {string} intro
 * @param {string[]} names
 * @param {string} retry The label of the button that tries them again.
 * @returns {string}
 */
const bodyOf = (intro, names, retry) => {
    const items = names.map((name) => '<li>' + escape(name) + '</li>').join('');
    return '<p>' + escape(intro) + '</p><ul>' + items + '</ul>' +
        '<button type="button" class="btn btn-outline-secondary btn-sm" data-action="' + RETRY_ACTION + '">' +
        escape(retry) + '</button>';
};

/**
 * Ask the person what to do before the course is created without some activities. Nothing is asked when none is
 * left out.
 *
 * @param {Array<{name: string}>} skipped The activities left out: skipped_activities of the service.
 * @returns {Promise<string>} 'create' to create the course without them, 'retry' to try them again, 'back' otherwise.
 */
export const confirmSkipped = async(skipped) => {
    const names = skippedNames(skipped);
    if (names.length === 0) {
        return 'create';
    }
    const [title, intro, create, back, retry] = await getStrings([
        'courseai_skipped_modal_title',
        'courseai_skipped_modal_body',
        'courseai_skipped_modal_create',
        'courseai_skipped_modal_back',
        'courseai_retry',
    ].map((key) => ({key, component: 'local_coursegen'})));
    const body = bodyOf(intro, names, retry);
    const modal = await ModalSaveCancel.create({title, body, buttons: {save: create, cancel: back}, removeOnClose: true});
    return new Promise((resolve) => {
        let choice = 'back';
        const root = modal.getRoot();
        root.on(ModalEvents.save, () => {
            choice = 'create';
        });
        root.on('click', '[data-action="' + RETRY_ACTION + '"]', () => {
            choice = 'retry';
            modal.hide();
        });
        root.on(ModalEvents.hidden, () => resolve(choice));
        modal.show();
    });
};
