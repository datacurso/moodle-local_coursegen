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
 * The link of the template name form that opens the selected system instruction in its edit page.
 *
 * The link follows the system instruction select: it points to the edit page of the instruction chosen and is
 * hidden while none is chosen.
 *
 * @module     local_coursegen/local/template/instruction_link
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Selectors from 'local_coursegen/local/template/selectors';

/**
 * The edit address of a system instruction, or an empty string when none is chosen.
 *
 * @param {string} baseUrl The absolute address of the edit page.
 * @param {string} value The value of the select.
 * @returns {string}
 */
export const editUrl = (baseUrl, value) => {
    const id = parseInt(value, 10);
    if (!(id > 0)) {
        return '';
    }
    const url = new URL(baseUrl);
    url.searchParams.set('id', String(id));
    return url.toString();
};

/**
 * Point the link to the selected instruction, or hide it when none is selected.
 *
 * @param {HTMLSelectElement} select
 * @param {HTMLAnchorElement} link
 */
const follow = (select, link) => {
    const url = editUrl(link.dataset.baseurl, select.value);
    link.hidden = url === '';
    link.href = url || '#';
};

/**
 * Wire the link to the select, when both are on the page.
 */
export const init = () => {
    const select = document.querySelector(Selectors.instruction.systemInstruction);
    const link = document.querySelector(Selectors.instruction.systemInstructionEdit);
    if (!select || !link) {
        return;
    }
    follow(select, link);
    select.addEventListener('change', () => follow(select, link));
};
