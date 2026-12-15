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
 * One entry of the thread per activity of a template run: while the service tries it again, the entry says which
 * attempt, the wait counted down and the last problem, changed in place; once it is generated the entry leaves. An
 * activity given up has one message, and when a manual retry generates it that message says so.
 *
 * The service sends stable fields, never sentences; every sentence here is a language string.
 *
 * @module     local_coursegen/local/courseai/template/activity_notes
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {turn} from 'local_coursegen/local/courseai/template/thread';
import {ItemNotes} from 'local_coursegen/local/courseai/ui/item_notes';
import {manualRetries} from 'local_coursegen/local/courseai/ui/manual_retries';
import {RetryCountdown} from 'local_coursegen/local/courseai/stream/retry-countdown';

const COMPONENT = 'local_coursegen';

/** Why an activity failed, by the code the service sends; an unknown code reads as an unexpected error. */
const REASON_STRINGS = {
    template_source_invalid: 'courseai_template_failure_template_source_invalid',
    no_suitable_video: 'courseai_template_failure_no_suitable_video',
    blocked: 'courseai_template_failure_blocked',
    provider: 'courseai_template_failure_provider',
    invalid_answer: 'courseai_template_failure_invalid_answer',
    unexpected: 'courseai_template_failure_unexpected',
};

/** The entry of each activity, by uid. */
const notes = new ItemNotes((kind, text) => turn('ai', kind, text, false, Date.now(), true));
/** @type {Map<string, RetryCountdown>} The countdown each activity tried again shows in its entry. */
const countdowns = new Map();
/** @type {Map<string, number>} Grows with each event of an activity: a sentence read late is not written over a newer one. */
const serials = new Map();
/** @type {Map<string, string>} The name of each activity whose entry tells it was given up, by uid. */
const givenUp = new Map();

/**
 * Why an activity failed, in the person's language.
 *
 * @param {Object} data An event with a failure code.
 * @returns {Promise<string>}
 */
const reasonOf = (data) => {
    const key = REASON_STRINGS[data.code] || REASON_STRINGS.unexpected;
    return getString(key, COMPONENT);
};

/**
 * The name the person reads for an activity.
 *
 * @param {Object} data A stream event.
 * @returns {string}
 */
const titleOf = (data) => String(data.title || data.name || '');

/**
 * One more event of an activity: its countdown stops, and what an older event was wording is dropped.
 *
 * @param {string} uid
 * @returns {number} The serial of this event.
 */
const nextEvent = (uid) => {
    const countdown = countdowns.get(uid);
    if (countdown) {
        countdown.stop();
    }
    countdowns.delete(uid);
    const serial = (serials.get(uid) || 0) + 1;
    serials.set(uid, serial);
    return serial;
};

/**
 * Whether no newer event of an activity came since the one with this serial.
 *
 * @param {string} uid
 * @param {number} serial
 * @returns {boolean}
 */
const isCurrent = (uid, serial) => serials.get(uid) === serial;

/**
 * Write a sentence of the retry in the entry of its activity, unless a newer event came meanwhile.
 *
 * @param {string} uid
 * @param {number} serial
 * @param {Object} param The values of the sentence: {title, reason}.
 * @param {string} status The retry with its wait: "Retrying (attempt N of 10)… in S s".
 * @returns {Promise<void>}
 */
const writeRetry = async(uid, serial, param, status) => {
    const text = await getString('courseai_template_activity_retrying', COMPONENT, {...param, status});
    if (!isCurrent(uid, serial)) {
        return;
    }
    notes.show(uid, 'info', text);
};

/**
 * An attempt of one activity failed and it is tried again: its one entry says which attempt, counts the wait down and
 * tells the last problem.
 *
 * @param {Object} data An activity_retry event: {uid, name, attempt, of, seconds, code}.
 * @returns {Promise<void>}
 */
export const tellRetry = async(data) => {
    const uid = String(data.uid);
    const serial = nextEvent(uid);
    const reason = await reasonOf(data);
    if (!isCurrent(uid, serial)) {
        return;
    }
    const param = {title: titleOf(data), reason};
    const countdown = new RetryCountdown(data, (status) => {
        writeRetry(uid, serial, param, status).catch(() => undefined);
    });
    countdowns.set(uid, countdown);
    countdown.start();
};

/**
 * One activity could not be generated after every attempt: its one entry says so, and why.
 *
 * @param {Object} data An activity_progress_failed event: {uid, name, code}.
 * @returns {Promise<void>}
 */
export const tellFailure = async(data) => {
    const uid = String(data.uid);
    const serial = nextEvent(uid);
    givenUp.set(uid, titleOf(data));
    const reason = await reasonOf(data);
    const text = await getString('courseai_template_activity_failed', COMPONENT, {title: titleOf(data), reason});
    if (!isCurrent(uid, serial)) {
        return;
    }
    notes.show(uid, 'danger', text);
};

/**
 * One activity was generated: the entry of its retries leaves the thread, and the message of one given up before says
 * it was generated on the manual retry.
 *
 * @param {Object} data An activity_progress_done event: {uid, name?}.
 * @returns {Promise<void>}
 */
export const tellGenerated = async(data) => {
    const uid = String(data.uid);
    const serial = nextEvent(uid);
    const wasGivenUp = givenUp.has(uid);
    const title = titleOf(data) || givenUp.get(uid) || '';
    givenUp.delete(uid);
    if (!wasGivenUp || notes.kindOf(uid) === '') {
        notes.remove(uid);
        return;
    }
    const number = Math.max(1, manualRetries());
    const text = await getString('courseai_activity_resolved_manual', COMPONENT, {title, number});
    if (!isCurrent(uid, serial)) {
        return;
    }
    notes.show(uid, 'success', text);
};

/**
 * The person chose to go on without an activity given up: its one entry says it will not be created. A later manual
 * retry that generates it still says so.
 *
 * @param {Object} data An activity_skipped event: {uid, name}.
 * @returns {Promise<void>}
 */
export const tellSkipped = async(data) => {
    const uid = String(data.uid);
    const serial = nextEvent(uid);
    const title = titleOf(data) || givenUp.get(uid) || '';
    givenUp.set(uid, title);
    const text = await getString('courseai_activity_skipped_note', COMPONENT, title);
    if (!isCurrent(uid, serial)) {
        return;
    }
    notes.show(uid, 'neutral', text);
};

/**
 * Forget every entry and stop every countdown: the tests start each case clean.
 */
export const forgetActivityNotes = () => {
    countdowns.forEach((countdown) => countdown.stop());
    countdowns.clear();
    serials.clear();
    givenUp.clear();
    notes.clear();
};
