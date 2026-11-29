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
 * Translates the messages the service sends during an Activity AI run and puts them in the run: its steps, its
 * errors, and the notice shown while the service retries.
 *
 * @module     local_coursegen/local/activityai/service-messages
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import {localizeMessage} from 'local_coursegen/local/courseai/i18n';

/**
 * The ids of the messages that tell the service is retrying: the activity again, the activity after a wait, or the
 * whole run while the AI service is busy.
 */
const RETRY_MESSAGE_IDS = [
    'activity_retrying',
    'activity_retrying_wait',
    'ai_retrying',
];

/**
 * The ids of the messages the service sends while it works. Loaded before the stream opens, so each message is
 * translated before the next event arrives and the steps keep their order.
 */
const SERVICE_MESSAGE_IDS = [
    ...RETRY_MESSAGE_IDS,
    'activity_not_generated',
    'assembling_activity',
    'generating_images',
    'generating_images_count',
    'planning_requested_activity',
    'replanning_activity',
    'writing_activity',
];

/**
 * Load the strings of the service messages, so their translation is ready when they arrive.
 *
 * @returns {Promise<void>}
 */
export const loadServiceMessages = async() => {
    const requests = SERVICE_MESSAGE_IDS.map((key) => ({key, component: 'local_coursegen'}));
    try {
        await getStrings(requests);
    } catch (e) {
        // Each message carries its English text, used when its string cannot be loaded.
    }
};

/**
 * The text a message of the service carries before it is translated: a {string_id, string} object or plain text.
 *
 * @param {Object|string} message
 * @returns {string}
 */
export const messageText = (message) => {
    if (!message) {
        return '';
    }
    if (typeof message === 'string') {
        return message;
    }
    return String(message.string || '');
};

/**
 * The translation of a message of the service, or the message itself when it is plain text.
 *
 * @param {Object|string} message
 * @returns {Promise<string>}
 */
const translate = (message) => {
    if (message && typeof message === 'object') {
        return localizeMessage(message);
    }
    return Promise.resolve(message);
};

/**
 * Put the translation of a message of the service in a field of the run, once it is ready.
 *
 * @param {StateManager} stateManager
 * @param {number} runid
 * @param {string} field status or error.
 * @param {Object|string} message
 * @param {string} fallback The text to show when the message has none.
 */
export const showMessage = (stateManager, runid, field, message, fallback = '') => {
    translate(message).then((text) => {
        const run = stateManager.state.runs.get(runid);
        if (!run || (field === 'error' && !run.error)) {
            return;
        }
        stateManager.setReadOnly(false);
        run[field] = String(text || messageText(message) || fallback);
        stateManager.setReadOnly(true);
        return;
    }).catch(() => null);
};

/**
 * Whether a stream event tells that the service is retrying.
 *
 * @param {Object|null} data The stream event.
 * @returns {boolean}
 */
export const isRetryNotice = (data) => {
    if (!data || data.type !== 'status' || !data.message || typeof data.message !== 'object') {
        return false;
    }
    return RETRY_MESSAGE_IDS.includes(data.message.string_id);
};

/**
 * Show the retry notice of a run: its English text right away, replaced by its translation when it is ready, unless
 * the generation moved on in the meantime. Call it while the state can be written.
 *
 * @param {StateManager} stateManager
 * @param {Object} run The run, from the state.
 * @param {Object} message The retry message of the service.
 */
export const showRetryNotice = (stateManager, run, message) => {
    const english = messageText(message) || ' ';
    run.retrynotice = english;
    translate(message).then((text) => {
        const current = stateManager.state.runs.get(run.id);
        if (!current || current.retrynotice !== english || !text) {
            return;
        }
        stateManager.setReadOnly(false);
        current.retrynotice = String(text);
        stateManager.setReadOnly(true);
        return;
    }).catch(() => null);
};

/**
 * Hide the retry notice of a run, when the generation moves on or ends. Call it while the state can be written.
 *
 * @param {Object} run The run, from the state.
 */
export const clearRetryNotice = (run) => {
    if (run.retrynotice) {
        run.retrynotice = '';
    }
};
