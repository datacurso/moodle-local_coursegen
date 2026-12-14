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
 * The lines an Activity AI run has said so far. A countdown is one line that changes in place every second: each
 * sentence of it carries the same key, so it replaces the line instead of adding one; the next status is a line of
 * its own.
 *
 * @module     local_coursegen/local/activityai/status-history
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the status of a run to its lines.
 *
 * @param {Array<{text: string, key: string}>} history The lines so far; changed in place.
 * @param {string} text The status now.
 * @param {string} key The key of the line that changes in place, or '' for a line of its own.
 * @returns {Array<{text: string, key: string}>} The same lines.
 */
export const addStatus = (history, text, key) => {
    const status = String(text || '');
    if (status === '') {
        return history;
    }
    const linekey = String(key || '');
    const last = history[history.length - 1];
    if (last && linekey !== '' && last.key === linekey) {
        last.text = status;
        return history;
    }
    if (last && last.text === status) {
        return history;
    }
    history.push({text: status, key: linekey});
    return history;
};
