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
 * The retries a template run makes by itself after it stopped, before the person decides.
 *
 * A failure that waiting can mend (the connection, or the AI service before any activity gave up) is retried by
 * itself up to ten times, waiting longer each time. A run that failed because activities already used their ten
 * retries is not: the person is offered to try again at once, with the activities that were not generated.
 *
 * @module     local_coursegen/local/courseai/template/self_retry
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {retryTemplateGeneration} from 'local_coursegen/local/courseai/template/repository';
import {retriesUsedByService, waitBeforeRetry} from 'local_coursegen/local/courseai/template/auto_retry';
import {ATTEMPTS, delayFor, isRetryable} from 'local_coursegen/local/courseai/template/retry_schedule';
import {anyGivenUp, forgetAllGivenUp, givenUpNames} from 'local_coursegen/local/courseai/template/given_up';
import {GAVE_UP} from 'local_coursegen/local/courseai/template/generation_retry';

/** Whether the failures in a row that are being retried started with the AI failing and not the connection. */
let aiInSeries = false;

/**
 * The failure the person decides on when activities were given up: its code says so and its names list them. The
 * activities given up are forgotten, so a later failure of the run that tries them again is judged on its own.
 *
 * @returns {Error}
 */
const gaveUpFailure = () => {
    const names = givenUpNames();
    forgetAllGivenUp();
    const failure = new Error(names.join(', '));
    failure.code = GAVE_UP;
    failure.names = names;
    return failure;
};

/**
 * Ask the service to go on once, after waiting the time of this retry.
 *
 * @param {number} attempt Number of the retry, from 1.
 * @param {number} sessionId
 * @returns {Promise<true|Error>} True when the run was opened again; otherwise why the retry itself failed.
 */
const retryOnce = async(attempt, sessionId) => {
    await waitBeforeRetry({
        attempt,
        total: ATTEMPTS,
        seconds: delayFor(attempt),
        aiFailed: aiInSeries,
    });
    try {
        await retryTemplateGeneration(sessionId);
        return true;
    } catch (retryError) {
        // A refusal keeps its own code (no credits left...), which waiting does not mend, so the retries stop and the
        // person reads why; anything else reads as the connection.
        return Object.assign(retryError, {code: retryError.code || retryError.errorcode || 'connection'});
    }
};

/**
 * Try again by itself, waiting longer each time, and say so while it does.
 *
 * The wait before each retry doubles, and the person sees which retry it is, of how many, and how long is left. The
 * count is the one of the failures in a row: it is handed in, so that a run that went on between two failures starts
 * again from the first retry.
 *
 * @param {Error} error What stopped the run.
 * @param {number} sessionId
 * @param {Function} next Counts one more failure in a row and returns the count.
 * @param {Function} count Returns the failures in a row.
 * @returns {Promise<true|Error>} True when the run was opened again; otherwise what the person decides on: the
 *     activities given up, the first failure, or a refusal of the retry itself.
 */
export const retryByItself = async(error, sessionId, next, count) => {
    if (anyGivenUp()) {
        return gaveUpFailure();
    }
    let reason = error;
    while (isRetryable(reason) && retriesUsedByService() + count() < ATTEMPTS) {
        // What the person reads is the cause the series started with: when the AI failed first, the retries that follow
        // are about the AI, even if the pass that failed again ended without saying why.
        if (reason.fromService === true) {
            aiInSeries = true;
        } else if (count() === 0) {
            aiInSeries = false;
        }
        const attempt = next();
        // The retries of one failure are made one after the other: each one waits for the one before it.
        // eslint-disable-next-line no-await-in-loop
        const outcome = await retryOnce(attempt, sessionId);
        if (outcome === true) {
            return true;
        }
        reason = outcome;
    }
    return reason;
};
