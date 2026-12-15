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
 * The activities of a template run that the service gave up on after their ten retries.
 *
 * A run that then fails is not one the page retries by itself: each of those activities was already tried ten times,
 * so the person is offered to try again, with the list of what was not generated. An activity that starts again or is
 * written is no longer given up.
 *
 * @module     local_coursegen/local/courseai/template/given_up
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {Map<string, string>} The name of each activity given up on, by uid, in the order they were given up. */
const givenUp = new Map();

/**
 * Remember that the service gave up on an activity.
 *
 * @param {Object} data An activity_progress_failed event: {uid, name}.
 */
export const noteGivenUp = (data) => {
    const uid = String(data.uid);
    givenUp.delete(uid);
    givenUp.set(uid, String(data.name || ''));
};

/**
 * An activity starts again or is written: it is no longer given up.
 *
 * @param {string|number} uid
 */
export const forgetGivenUp = (uid) => {
    givenUp.delete(String(uid));
};

/**
 * Forget every activity given up on: a new pass over the activities starts, or the person asked to try again.
 */
export const forgetAllGivenUp = () => {
    givenUp.clear();
};

/**
 * Whether the service gave up on any activity since the last pass started.
 *
 * @returns {boolean}
 */
export const anyGivenUp = () => givenUp.size > 0;

/**
 * The names of the activities given up on, in the order they were given up; those without a name are left out.
 *
 * @returns {string[]}
 */
export const givenUpNames = () => [...givenUp.values()].filter((name) => name !== '');
