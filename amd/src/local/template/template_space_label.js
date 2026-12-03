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
 * The label a space row shows for what the teacher can add there. The same rule as
 * template_row_options::space_option_label() and space_label() in PHP: keep both identical.
 *
 * @module     local_coursegen/local/template/template_space_label
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** The naming markers of an option name ("{name}", "{N}", "{#}") with the colon that separates them. */
const MARKER = /\s*:?\s*\{(?:name|n|#)\}/giu;

/**
 * The label of one option: its own name without markers, plus the type title when the name lacks it.
 *
 * @param {string} name The name of the option, which may carry naming markers.
 * @param {string} title The title of the activity type.
 * @returns {string}
 */
export const optionLabel = (name, title) => {
    const cleaned = String(name || '').replace(MARKER, '').replace(/^[\s:]+|[\s:]+$/gu, '');
    if (cleaned === '') {
        return title;
    }
    if (cleaned.toLowerCase().includes(String(title).toLowerCase())) {
        return cleaned;
    }
    return `${cleaned} ${title}`;
};

/**
 * The label of a space: the label of each of its options, joined with a comma.
 *
 * @param {Object[]} entries Each {name, title}.
 * @returns {string}
 */
export const spaceLabel = (entries) => entries.map((entry) => optionLabel(entry.name, entry.title)).join(', ');
