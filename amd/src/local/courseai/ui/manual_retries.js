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
 * How many times the person asked to try a run again by hand, counted up across the failures of one run, so each new
 * offer to try again says which manual retry did not make it. Template and free course mode count with it.
 *
 * @module     local_coursegen/local/courseai/ui/manual_retries
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** The manual retries of the run on the page. */
let count = 0;

/**
 * The person asked to try again: one more manual retry.
 *
 * @returns {number} The number of this manual retry, from 1.
 */
export const countManualRetry = () => {
    count++;
    return count;
};

/**
 * The manual retries made so far in the run.
 *
 * @returns {number}
 */
export const manualRetries = () => count;

/**
 * A new run starts: no manual retry was made in it yet.
 */
export const forgetManualRetries = () => {
    count = 0;
};
