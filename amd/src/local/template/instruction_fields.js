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
 * The instruction settings of the template name form, read for the save request.
 *
 * The name form is never submitted (see save_payload.js), so its instruction fields are read here: the mode,
 * the system instruction tied in the system mode, the general instruction editor and the checkbox that lets
 * the course creator change the guideline.
 *
 * @module     local_coursegen/local/template/instruction_fields
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getInstanceForElement} from 'editor_tiny/editor';
import Selectors from 'local_coursegen/local/template/selectors';

/** The system instruction mode. */
export const MODE_SYSTEM = 'system';

/** The format of an editor that reports none (FORMAT_HTML). */
const DEFAULT_FORMAT = 1;

/**
 * The text of the general instruction editor, with the content of a TinyMCE editor copied to it first.
 *
 * TinyMCE only writes its content back to the textarea on blur or on a real form submit, and this form is
 * never submitted, so the content is saved here before the textarea is read.
 *
 * @param {HTMLTextAreaElement|null} textarea
 * @returns {string}
 */
const editorText = (textarea) => {
    if (!textarea) {
        return '';
    }
    const editor = getInstanceForElement(textarea);
    if (editor) {
        editor.save();
    }
    return textarea.value;
};

/**
 * The value of a select or checkbox field, or a fallback when the field is not on the page.
 *
 * @param {HTMLElement} root
 * @param {string} selector
 * @param {string} fallback
 * @returns {string}
 */
const fieldValue = (root, selector, fallback) => {
    const field = root.querySelector(selector);
    if (!field) {
        return fallback;
    }
    return field.value;
};

/**
 * A whole number read from a field value, or a fallback when it is not one.
 *
 * @param {string} value
 * @param {number} fallback
 * @returns {number}
 */
const numberOf = (value, fallback) => {
    const number = parseInt(value, 10);
    if (Number.isNaN(number)) {
        return fallback;
    }
    return number;
};

/**
 * Whether the checkbox that lets the course creator change the guideline is checked.
 *
 * @param {HTMLElement} root
 * @returns {boolean}
 */
const allowsChange = (root) => {
    const checkbox = root.querySelector(Selectors.instruction.allowChange);
    if (!checkbox) {
        return false;
    }
    return checkbox.checked;
};

/**
 * The instruction settings as the save request takes them.
 *
 * @param {HTMLElement} root The wizard root element.
 * @returns {{instructionmode: string, systeminstructionid: number, instruction: string,
 *     instructionformat: number, allowguidelinechange: boolean}}
 */
export const readInstructionSettings = (root) => {
    const mode = fieldValue(root, Selectors.instruction.mode, '');
    const systemValue = fieldValue(root, Selectors.instruction.systemInstruction, '0');
    const formatValue = fieldValue(root, Selectors.instruction.editorFormat, String(DEFAULT_FORMAT));
    const textarea = root.querySelector(Selectors.instruction.editorText);
    const instruction = editorText(textarea);
    const systemId = numberOf(systemValue, 0);
    const format = numberOf(formatValue, DEFAULT_FORMAT);
    const allow = allowsChange(root);
    return {
        instructionmode: mode,
        systeminstructionid: systemId,
        instruction,
        instructionformat: format,
        allowguidelinechange: allow,
    };
};

/**
 * Whether the settings miss the system instruction their mode needs.
 *
 * @param {Object} settings What readInstructionSettings() returned.
 * @returns {boolean}
 */
export const missesSystemInstruction = (settings) => settings.instructionmode === MODE_SYSTEM
    && !(settings.systeminstructionid > 0);
