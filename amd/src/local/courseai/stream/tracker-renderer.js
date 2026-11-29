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
 * (see the body.cg-generating rules in aicoursecreation.css). An activity that is
 * being retried keeps the spinner and shows a friendly note; one that could not be
 * generated shows its own note and no check.
 *
 * @module     local_coursegen/local/courseai/stream/tracker-renderer
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Map a tracker activity status to the row's generation-status classes. */
const STATUS_CLASSES = {
    done: ['cg-gen-done'],
    in_progress: ['cg-gen-active'],
    // A retry is still work in progress (spinner), with its own friendly badge.
    retrying: ['cg-gen-active', 'cg-course-retry'],
    // Not generated: finished, but no check mark.
    failed: ['cg-course-failed'],
    pending: ['cg-gen-pending'],
};

const ALL_STATUS_CLASSES = ['cg-gen-done', 'cg-gen-active', 'cg-gen-pending', 'cg-course-retry', 'cg-course-failed'];

/** The note class of each status that tells the person something on the card. */
const NOTE_CLASS = {
    retrying: 'cg-course-retry-note',
    failed: 'cg-course-failed-note',
};

/** The note shown on each row: {element, badge, text}. */
const rowNotes = new WeakMap();

/**
 * Create the note of a row: a badge with a short label and the full sentence next to it.
 *
 * @param {HTMLElement} row
 * @returns {{element: HTMLElement, badge: HTMLElement, text: HTMLElement}}
 */
const createRowNote = (row) => {
    const element = document.createElement('div');
    element.setAttribute('role', 'status');
    element.setAttribute('aria-live', 'polite');
    const badge = document.createElement('span');
    badge.className = 'cg-course-activity-note-badge badge';
    const text = document.createElement('span');
    text.className = 'cg-course-activity-note-text';
    element.appendChild(badge);
    element.appendChild(text);
    let host = row.querySelector('.activity-name-area');
    if (!host) {
        host = row;
    }
    host.appendChild(element);
    const note = {element, badge, text};
    rowNotes.set(row, note);
    return note;
};

/**
 * Show, update or remove the note of a row so it matches its activity.
 *
 * @param {HTMLElement} row
 * @param {Object} activity
 * @returns {void}
 */
const syncRowNote = (row, activity) => {
    const existing = rowNotes.get(row);
    const noteClass = NOTE_CLASS[activity.status];
    if (!noteClass || !activity.notice) {
        if (existing) {
            existing.element.remove();
            rowNotes.delete(row);
        }
        return;
    }
    let note = existing;
    if (!note) {
        note = createRowNote(row);
    }
    note.element.className = 'cg-course-activity-note ' + noteClass;
    note.badge.textContent = activity.notice.label || '';
    note.text.textContent = activity.notice.text || '';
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
        const classes = STATUS_CLASSES[activity.status] || STATUS_CLASSES.pending;
        row.classList.remove(...ALL_STATUS_CLASSES);
        row.classList.add(...classes);
        syncRowNote(row, activity);
    });
};
