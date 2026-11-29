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
 * The activities a finished run could not generate: their cards are marked as not
 * generated and the conversation gets one friendly turn listing them, with what the
 * person can do. Nothing is shown when every activity was written, and the course is
 * still created with the activities that were generated.
 *
 * @module     local_coursegen/local/courseai/stream/not-generated
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import {
    getTrackerFlatActivity,
    isTrackerActivityFinished,
    setTrackerFlatNotice,
} from 'local_coursegen/local/courseai/stream/tracker';
import {resolveActivityNotice} from 'local_coursegen/local/courseai/stream/activity-notice';

/**
 * Escape the characters that Markdown would read as formatting, so a title shows as text.
 *
 * @param {string} text
 * @returns {string}
 */
const escapeMarkdown = (text) => String(text).replace(/[\\`*_[\]{}()#+\-!|<>~]/g, '\\$&');

/**
 * The activities of a completed event that were not generated (entries with a title only).
 *
 * @param {Object} data - The 'completed' SSE event.
 * @returns {Array<{index: number, title: string}>}
 */
const notGeneratedItems = (data) => {
    const list = data && data.not_generated;
    if (!Array.isArray(list)) {
        return [];
    }
    return list.filter((item) => item && typeof item.title === 'string' && item.title.trim() !== '');
};

/**
 * Build the Markdown of the turn: the heading, one line per activity and the hint.
 *
 * @param {string} heading
 * @param {string[]} titles
 * @param {string} hint
 * @returns {string}
 */
export const notGeneratedMarkdown = (heading, titles, hint) => {
    const lines = titles.map((title) => '- ' + escapeMarkdown(title));
    const list = lines.join('\n');
    return '**' + heading + '**\n\n' + list + '\n\n' + hint;
};

/**
 * Mark as not generated the card of an activity the stream did not report as failed.
 *
 * @param {Object} item - {index, title}
 * @param {Object} ctx - Stream context.
 * @returns {Promise<void>}
 */
const markCardNotGenerated = async(item, ctx) => {
    const index = Number(item.index);
    const activity = getTrackerFlatActivity(ctx.state, index);
    const finished = isTrackerActivityFinished(ctx.state, index);
    if (!activity || finished) {
        return;
    }
    const notice = await resolveActivityNotice('failed', {title: item.title}, ctx.localizeMessage);
    setTrackerFlatNotice(ctx.state, index, 'failed', notice);
};

/**
 * Report the activities a completed run could not generate.
 *
 * @param {Object} data - The 'completed' SSE event (reads data.not_generated).
 * @param {Object} ctx - Stream context.
 * @returns {Promise<void>}
 */
export const reportNotGenerated = async(data, ctx) => {
    const items = notGeneratedItems(data);
    if (items.length === 0) {
        return;
    }
    for (const item of items) {
        await markCardNotGenerated(item, ctx);
    }
    if (typeof ctx.renderTracker === 'function') {
        ctx.renderTracker();
    }
    const [heading, hint] = await getStrings([
        {key: 'activity_not_generated_heading', component: 'local_coursegen'},
        {key: 'activity_not_generated_hint', component: 'local_coursegen'},
    ]);
    if (typeof ctx.emitLog !== 'function') {
        return;
    }
    const titles = items.map((item) => item.title);
    const message = notGeneratedMarkdown(heading, titles, hint);
    ctx.emitLog({actor: 'ai', kind: 'info', markdown: true, message});
};
