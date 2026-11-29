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
 * The note an activity card shows while it is retried or when it could not be generated:
 * a short badge label and the full localized sentence sent by the service.
 *
 * @module     local_coursegen/local/courseai/stream/activity-notice
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

/** The badge label of each kind of note. */
const LABEL_KEY = {
    retrying: 'activity_retrying_label',
    failed: 'activity_not_generated_label',
};

/** The sentence used when an event arrives without its message. */
const DEFAULT_STRING_ID = {
    retrying: 'activity_retrying',
    failed: 'activity_not_generated',
};

/**
 * Build a message for an event that carries none, from what the event says.
 *
 * @param {string} kind - 'retrying' | 'failed'
 * @param {Object} data - The SSE event.
 * @returns {{string_id: string, string: string, string_args: Object}}
 */
const fallbackMessage = (kind, data) => {
    const title = String(data.title || '');
    const args = {title};
    if (data.attempt !== undefined) {
        args.attempt = data.attempt;
    }
    if (data.total !== undefined) {
        args.total = data.total;
    }
    return {string_id: DEFAULT_STRING_ID[kind], string: title, string_args: args};
};

/**
 * Resolve the badge label and the sentence of an activity note.
 *
 * @param {string} kind - 'retrying' | 'failed'
 * @param {Object} data - The SSE event (activity_retrying or activity_progress_failed).
 * @param {Function} localizeMessage - Localizes a {string_id, string, string_args} message.
 * @returns {Promise<{label: string, text: string}>}
 */
export const resolveActivityNotice = async(kind, data, localizeMessage) => {
    let message = data.message;
    if (!message || !message.string_id) {
        message = fallbackMessage(kind, data);
    }
    const text = await localizeMessage(message);
    const label = await getString(LABEL_KEY[kind], 'local_coursegen');
    return {label, text};
};
