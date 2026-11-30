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
 * What the picked template says of the guideline of a run, kept in the template-mode state.
 *
 * The template decides whether the course creator may change the guideline, and which system instruction is
 * tied to it. The server applies the same rule when the run starts, so this only keeps the page in line with it.
 *
 * @module     local_coursegen/local/courseai/template/guideline_settings
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @var {Function|null} listener Called each time a template's settings are applied. */
let listener = null;

/**
 * Be told each time the settings of a template are applied to the state.
 *
 * @param {Function|null} callback Called with the state; null stops listening.
 */
export const onGuidelineSettings = (callback) => {
    listener = callback;
};

/**
 * The id of the system instruction tied to the template, 0 for none.
 *
 * @param {Object} settings
 * @returns {number}
 */
const tiedIdOf = (settings) => {
    const id = parseInt(settings.systeminstructionid, 10);
    if (Number.isNaN(id) || id < 0) {
        return 0;
    }
    return id;
};

/**
 * Apply the guideline settings of a picked template.
 *
 * A tied system instruction becomes the guideline of the run, which the course creator may still change or clear
 * when the template allows it. A template that does not allow it and ties none leaves the run without guideline;
 * one that allows it and ties none keeps whatever the course creator chose.
 *
 * @param {Object} state
 * @param {Object|undefined} guideline {allowchange, systeminstructionid} as get_template_structure returns it.
 */
export const applyGuidelineSettings = (state, guideline) => {
    const settings = guideline || {};
    const tiedId = tiedIdOf(settings);
    state.guidelineallowchange = Boolean(settings.allowchange);
    if (tiedId > 0) {
        state.guidelineid = tiedId;
    } else if (!state.guidelineallowchange) {
        state.guidelineid = 0;
    }
    if (listener) {
        listener(state);
    }
};
