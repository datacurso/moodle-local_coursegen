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
 * The render context of a space row inserted client-side: the same one
 * template_row_options::space_row_context() builds for a saved row, so the row looks the same before and after a reload.
 *
 * @module     local_coursegen/local/template/template_space_row_context
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The render context of a space row.
 *
 * @param {Object} space {modname, name, icon, iconurl, required, instruction, options, titles}; titles are the type titles of a
 *     space with several activities, which the Type column lists instead of repeating the name.
 * @param {string} spaceid The client-only id of the row.
 * @param {string} badge The badge text.
 * @param {string} optionsJson The stored options of the space, or an empty string for a plain space.
 * @returns {Object}
 */
export const spaceRowContext = (space, spaceid, badge, optionsJson) => ({
    spaceid,
    name: space.name,
    typelabel: space.titles ? space.titles.join(', ') : space.name,
    modname: space.modname,
    iconurl: space.iconurl || (/src="([^"]+)"/.exec(space.icon || '') || [])[1] || '',
    requiredvalue: space.required ? 1 : 0,
    badge,
    instruction: space.instruction,
    hasinstruction: space.instruction !== '',
    options: optionsJson,
    // A space with one activity shows that type's icon, like an activity of the AI; several show the generic one.
    ismulti: !!space.options && space.options.length > 1,
});
