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
 * A manual retry of an Activity AI run: «Intentar de nuevo» opens a new run, counted across the window («Reintento
 * manual N»), and the run it took over keeps one note about the activity: the retry under way, then the activity
 * generated on it; when the retry fails too, the note leaves and the new run offers «Intentar de nuevo» again.
 *
 * @module     local_coursegen/local/activityai/manual-retry
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Open the run of a manual retry of a failed run, and mark the failed run as taken over by it.
 *
 * @param {StateManager} stateManager
 * @param {Object} run The failed run.
 * @param {Object} uiTexts The strings of the window.
 * @param {number} [now] The id of the new run.
 * @returns {number} The id of the new run.
 */
export const openRetryRun = (stateManager, run, uiTexts, now = Date.now()) => {
    const state = stateManager.state;
    const number = (Number(run.manualnumber) || 0) + 1;
    stateManager.setReadOnly(false);
    run.retriable = false;
    run.retriedas = number;
    run.retryoutcome = 'running';
    state.session.locked = true;
    state.session.phase = run.phase;
    state.runs.set(now, {
        id: now,
        phase: run.phase,
        prompt: run.prompt || '',
        markdown: '',
        status: String(uiTexts.courseai_manual_retry_number || '').replace('{$a}', String(number)),
        statuskey: '',
        reviewneeded: false,
        completed: false,
        error: '',
        errorCode: '',
        retriable: false,
        manualnumber: number,
        retriedas: 0,
        retryoutcome: '',
    });
    stateManager.setReadOnly(true);
    return now;
};

/**
 * The run of a manual retry ended: the run it took over says the activity was generated on it, or leaves its note
 * when the retry failed too.
 *
 * @param {StateManager} stateManager
 * @param {number} failedId The run taken over.
 * @param {number} retryId The run of the manual retry.
 */
export const settleRetryRun = (stateManager, failedId, retryId) => {
    const state = stateManager.state;
    const failed = state.runs.get(failedId);
    const retry = state.runs.get(retryId);
    if (!failed || !retry) {
        return;
    }
    let outcome = 'running';
    if (retry.error) {
        outcome = 'failed';
    } else if (retry.completed || retry.reviewneeded) {
        outcome = 'resolved';
    }
    stateManager.setReadOnly(false);
    failed.retryoutcome = outcome;
    stateManager.setReadOnly(true);
};
