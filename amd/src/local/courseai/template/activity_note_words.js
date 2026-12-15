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
 * The words the thread entries of the activities of a template run are built from: why an activity failed, by the
 * code the service sends, and the name the person reads for it.
 *
 * @module     local_coursegen/local/courseai/template/activity_note_words
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';

const COMPONENT = 'local_coursegen';

/** Why an activity failed, by the code the service sends; an unknown code reads as an unexpected error. */
const REASON_STRINGS = {
    template_source_invalid: 'courseai_template_failure_template_source_invalid',
    no_suitable_video: 'courseai_template_failure_no_suitable_video',
    blocked: 'courseai_template_failure_blocked',
    provider: 'courseai_template_failure_provider',
    repeated_content: 'courseai_template_failure_repeated_content',
    invalid_answer: 'courseai_template_failure_invalid_answer',
    unexpected: 'courseai_template_failure_unexpected',
};

/**
 * Why an activity failed, in the person's language.
 *
 * @param {Object} data An event with a failure code.
 * @returns {Promise<string>}
 */
export const reasonOf = (data) => {
    const key = REASON_STRINGS[data.code] || REASON_STRINGS.unexpected;
    return getString(key, COMPONENT);
};

/**
 * The name the person reads for an activity.
 *
 * @param {Object} data A stream event.
 * @returns {string}
 */
export const titleOf = (data) => String(data.title || data.name || '');
