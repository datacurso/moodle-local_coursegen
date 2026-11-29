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
 * The activities of a template run that the service is trying again, shown by name and with their attempt.
 *
 * Each one is shown on its row of the activities panel and in a box under the list of the thread, which is always in
 * view; several can be retrying at the same time. Its next done or failed event replaces it, and one that failed says
 * that it was not generated. Every sentence is a language string.
 *
 * @module     local_coursegen/local/courseai/template/activity_retries
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';

const COMPONENT = 'local_coursegen';
const RETRY_BOX_ID = 'cgTemplateRetryBox';
/** The list of the thread the box of the retries goes under. */
const RETRY_LIST_ID = 'courseaiLeftChecklistList';
const RETRY_STRINGS = ['activity_retrying', 'activity_retrying_wait'];

/** @type {Map<string, Object>} uid => {state: 'retrying'|'failed', title, label, text}, in the order they appeared. */
const activities = new Map();
/** @type {Map<string, number>} uid => number of its last change, so a sentence fetched late never hides a newer one. */
const changes = new Map();
/**
 * The box under the list of the thread that lists the activities being retried, made once.
 *
 * @returns {Element|null} Null when the page has no list of activities.
 */
const retryBox = () => {
    const existing = document.getElementById(RETRY_BOX_ID);
    if (existing) {
        return existing;
    }
    const list = document.getElementById(RETRY_LIST_ID);
    if (!list) {
        return null;
    }
    const box = document.createElement('div');
    box.id = RETRY_BOX_ID;
    box.className = 'cg-template-retry-box';
    box.setAttribute('role', 'status');
    box.setAttribute('aria-live', 'polite');
    box.hidden = true;
    list.after(box);
    return box;
};

/**
 * One line about an activity: a badge with its state and the sentence that explains it.
 *
 * @param {Object} entry {state, label, text}
 * @returns {Element}
 */
const buildNote = (entry) => {
    const note = document.createElement('div');
    note.className = `cg-template-retry is-${entry.state}`;
    const badge = document.createElement('span');
    badge.className = 'cg-template-retry-badge';
    badge.textContent = entry.label;
    const text = document.createElement('span');
    text.className = 'cg-template-retry-text';
    text.textContent = entry.text;
    note.append(badge, text);
    return note;
};

/**
 * Show on the card of the activity in the course structure what its badge cannot say anymore ("The AI will generate
 * it"): that it is being retried or that it was not generated; with nothing to show, the card gets its own badge back.
 *
 * @param {string} uid
 */
const paintCard = (uid) => {
    const entry = activities.get(uid);
    for (const badge of document.querySelectorAll(`li.activity[data-generation-uid="${uid}"] .cg-tpl-instance-badge`)) {
        if (!badge.dataset.cgOwnText) {
            badge.dataset.cgOwnText = badge.textContent;
            badge.dataset.cgOwnTitle = badge.title || '';
        }
        badge.classList.toggle('cg-tpl-instance-badge--retrying', entry?.state === 'retrying');
        badge.classList.toggle('cg-tpl-instance-badge--failed', entry?.state === 'failed');
        badge.textContent = entry ? entry.label : badge.dataset.cgOwnText;
        badge.title = entry ? entry.text : badge.dataset.cgOwnTitle;
    }
};

/**
 * Show what is known about one activity on its rows of the activities panel and on its card.
 *
 * @param {string} uid
 */
const paintRows = (uid) => {
    const entry = activities.get(uid);
    for (const row of document.querySelectorAll(`.courseai-checklist-list [data-progress-uid="${uid}"]`)) {
        row.querySelector('.cg-template-retry')?.remove();
        row.classList.toggle('cg-template-retry-row', entry?.state === 'retrying');
        if (entry) {
            row.appendChild(buildNote(entry));
        }
    }
    paintCard(uid);
};

/**
 * List every activity being retried or not generated in the box of the thread, hidden when there is none.
 */
const paintBox = () => {
    const box = retryBox();
    if (!box) {
        return;
    }
    const notes = [...activities.values()].map(buildNote);
    box.replaceChildren(...notes);
    box.hidden = notes.length === 0;
};

/**
 * Note a new change of one activity and return its number.
 *
 * @param {string} uid
 * @returns {number}
 */
const nextChange = (uid) => {
    const number = (changes.get(uid) || 0) + 1;
    changes.set(uid, number);
    return number;
};

/**
 * Put one activity in a state, once its sentences are translated, unless something newer happened to it meanwhile.
 *
 * @param {string} uid
 * @param {string} state 'retrying' or 'failed'.
 * @param {string} title
 * @param {Array<Object>} requests The label and the sentence, for getStrings.
 * @returns {Promise<void>}
 */
const setActivity = async(uid, state, title, requests) => {
    const number = nextChange(uid);
    const [label, text] = await getStrings(requests);
    if (changes.get(uid) !== number) {
        return;
    }
    activities.set(uid, {state, title, label, text});
    paintRows(uid);
    paintBox();
};

/**
 * Stop showing some activities.
 *
 * @param {string[]} uids
 */
const dropActivities = (uids) => {
    for (const uid of uids) {
        nextChange(uid);
        activities.delete(uid);
        paintRows(uid);
    }
    paintBox();
};

/**
 * An activity is being tried again: the service says which sentence and with which attempt.
 *
 * @param {Object} data An activity_retrying event.
 * @returns {Promise<void>}
 */
const retryActivity = (data) => {
    const message = data.message || {};
    const args = message.string_args || {};
    const key = RETRY_STRINGS.includes(message.string_id) ? message.string_id : RETRY_STRINGS[0];
    const title = String(args.title || data.name || '');
    const param = {title, attempt: args.attempt, total: args.total, seconds: args.seconds};
    return setActivity(String(data.uid), 'retrying', title, [
        {key: 'activity_retrying_label', component: COMPONENT},
        {key, component: COMPONENT, param},
    ]);
};

/**
 * An activity could not be generated after its retries.
 *
 * @param {Object} data An activity_progress_failed event.
 * @returns {Promise<void>}
 */
const failActivity = (data) => {
    const uid = String(data.uid);
    const title = String(data.name || activities.get(uid)?.title || '');
    return setActivity(uid, 'failed', title, [
        {key: 'activity_not_generated_label', component: COMPONENT},
        {key: 'activity_not_generated', component: COMPONENT, param: {title}},
    ]);
};

/**
 * Activities that are no longer retrying once the run ends: only the ones that were not generated stay.
 */
const dropRetrying = () => {
    dropActivities([...activities].filter(([, entry]) => entry.state === 'retrying').map(([uid]) => uid));
};

/** What each stream event changes in the activities shown as retrying or not generated. */
const TRACKERS = {
    activity_progress_init: () => dropActivities([...activities.keys()]),
    activity_retrying: (data) => data.uid && retryActivity(data),
    activity_progress_done: (data) => data.uid && dropActivities([String(data.uid)]),
    activity_progress_failed: (data) => data.uid && failActivity(data),
    completed: dropRetrying,
    failed: dropRetrying,
};

/**
 * Keep the activities being retried in view as the stream tells them.
 *
 * @param {Object} data A decoded stream event.
 * @returns {Promise<void>}
 */
export const trackActivityRetry = (data) => {
    const tracker = TRACKERS[data?.type];
    if (!tracker) {
        return Promise.resolve();
    }
    return Promise.resolve(tracker(data)).then(() => undefined).catch(() => undefined);
};
