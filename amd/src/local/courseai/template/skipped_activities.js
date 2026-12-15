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
 * The activities of a template run that the person chose to go on without: their rows read "Will be left out", the
 * thread says each one will not be created, and accepting the review first shows which ones will not be created,
 * with the choice to go back, create the course without them, or try them again.
 *
 * @module     local_coursegen/local/courseai/template/skipped_activities
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {askForDecision} from 'local_coursegen/local/courseai/template/generation_review';
import {confirmSkipped} from 'local_coursegen/local/courseai/ui/skipped_modal';
import {forgetGivenUp} from 'local_coursegen/local/courseai/template/given_up';
import {markRow} from 'local_coursegen/local/courseai/template/row_status';
import {showRowSkipped} from 'local_coursegen/local/courseai/template/row_labels';
import {tellSkipped} from 'local_coursegen/local/courseai/template/activity_notes';

/** The answer to the review that tries the activities left out again. */
export const RETRY_SKIPPED = 'retry_skipped';

/**
 * The person chose to go on without an activity given up: its row and its entry of the thread say it will be left
 * out, and the run that goes on is no longer stopped by it.
 *
 * @param {Object} data An activity_skipped event: {uid, name, reason}.
 * @returns {string} ''
 */
export const skipActivity = (data) => {
    forgetGivenUp(data.uid);
    markRow(data.uid, 'failed');
    showRowSkipped(data).catch(() => undefined);
    tellSkipped(data).catch(() => undefined);
    return '';
};

/**
 * The activities left out, from a review_needed or completed event.
 *
 * @param {Object} data
 * @returns {Array<{uid: string, name: string}>}
 */
export const skippedOf = (data) => {
    if (!data || !Array.isArray(data.skipped_activities)) {
        return [];
    }
    return data.skipped_activities.filter((activity) => activity && typeof activity === 'object');
};

/**
 * Open the review and resolve with what the professor answered. Accepting it while some activities are left out
 * first shows which ones will not be created: going back opens the review again, and trying them again answers
 * RETRY_SKIPPED.
 *
 * @param {Array} generated The activities that were generated, from the service.
 * @param {Array} skipped The activities left out, from the service.
 * @returns {Promise<Object>} {action, targetIds, instruction}
 */
export const askForReviewDecision = async(generated, skipped) => {
    for (;;) {
        // The review is asked again only when the person went back from the list of what is left out.
        // eslint-disable-next-line no-await-in-loop
        const decision = await askForDecision(generated);
        if (decision.action !== 'accept') {
            return decision;
        }
        // eslint-disable-next-line no-await-in-loop
        const choice = await confirmSkipped(skipped);
        if (choice === 'create') {
            return decision;
        }
        if (choice === 'retry') {
            return {action: RETRY_SKIPPED, targetIds: [], instruction: ''};
        }
    }
};
