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
 * Generation progress renderer.
 *
 * The generation phase reuses the SAME plan cards as planning (#prvSections)
 * instead of a separate progress panel, so the whole wizard stays visually
 * unified. This maps the generation tracker's per-activity status onto the real
 * activity rows (matched by data-activity-id): a status class drives a spinner
 * while an activity is being created in Moodle, then a check when it is done
 * (see the body.cg-generating rules in aicoursecreation.css). An activity the
 * service tries again, or gave up on, also carries a label under its name.
 *
 * @module     local_coursegen/local/courseai/stream/tracker-renderer
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Map a tracker activity status to the row's generation-status class. */
const STATUS_CLASS = {
    done: 'cg-gen-done',
    in_progress: 'cg-gen-active',
    pending: 'cg-gen-pending',
    retrying: 'cg-gen-retrying',
    failed: 'cg-gen-failed',
};

const ALL_STATUS_CLASSES = Object.values(STATUS_CLASS);

/** The statuses whose card carries a label: a retry with its countdown, or not generated. */
const LABELLED_STATUSES = ['retrying', 'failed'];

/** The label of a card, found by its data-region. */
const LABEL_REGION = 'local_coursegen/stream/row-generation-label';
const LABEL_SELECTOR = `[data-region="${LABEL_REGION}"]`;

/**
 * Show on a card the label of its activity, or take it away when the activity has none.
 *
 * @param {Element} row The li of the activity.
 * @param {Object} activity A tracked activity: {status, label?: {kind, text}}.
 */
const paintLabel = (row, activity) => {
    const existing = row.querySelector(LABEL_SELECTOR);
    const label = activity.label;
    const shown = Boolean(label && label.text) && LABELLED_STATUSES.includes(activity.status);
    if (!shown) {
        if (existing) {
            existing.remove();
        }
        return;
    }
    let element = existing;
    if (!element) {
        element = document.createElement('span');
        element.setAttribute('data-region', LABEL_REGION);
        element.setAttribute('role', 'status');
        const host = row.querySelector('.activity-name-area') || row;
        host.appendChild(element);
    }
    element.className = `cg-gen-row-label is-${label.kind}`;
    element.textContent = label.text;
};

/**
 * Reflect the generation tracker's per-activity status onto the live plan cards
 * (#prvSections). Called on every tracker update via the bound renderTracker.
 *
 * @param {Object} state - Shared stream state (reads state.generationTracker).
 * @returns {void}
 */
export const renderGenerationTracker = (state) => {
    const tracker = state.generationTracker;
    if (!tracker || !Array.isArray(tracker.flat)) {
        return;
    }
    const root = document.getElementById('prvSections');
    if (!root) {
        return;
    }
    tracker.flat.forEach((activity) => {
        if (!activity || !activity.id) {
            return;
        }
        const row = root.querySelector('[data-activity-id="' + activity.id + '"]');
        if (!row) {
            return;
        }
        row.classList.remove(...ALL_STATUS_CLASSES);
        row.classList.add(STATUS_CLASS[activity.status] || 'cg-gen-pending');
        paintLabel(row, activity);
    });
};
