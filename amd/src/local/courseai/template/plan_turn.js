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
 * The plan of a template course as a turn of the thread: once the AI has planned every section it is written there,
 * section by section, each activity with what it covers and, when it is written in parts, what each part holds, in
 * order. It stays in the thread: a page opened again during the run receives the plan first, and a finished run
 * keeps it with its history.
 *
 * @module     local_coursegen/local/courseai/template/plan_turn
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import {turn} from 'local_coursegen/local/courseai/template/thread';
import {planActivity} from 'local_coursegen/local/courseai/template/generation_checklist';

/** Whether this page already wrote the plan in its thread: the stream may tell it again. */
let written = false;

/**
 * The parts of an activity in order, as a numbered list: the title the template gives each one and what it holds.
 *
 * @param {Array<Object>} parts [{number, title, topic}]
 * @param {string} indent What goes before each line.
 * @returns {Array<string>}
 */
const partLines = (parts, indent) => (parts || []).map((part, index) => {
    const number = part.number || index + 1;
    const title = String(part.title || '').trim();
    return title ? `${indent}${number}. **${title}:** ${part.topic}` : `${indent}${number}. ${part.topic}`;
});

/**
 * What the AI planned for one activity, as it is shown under it: what it covers and, in order, what each part holds.
 *
 * @param {Object} activity {focus, parts}
 * @returns {string} Markdown.
 */
export const activityPlanText = (activity) => [String(activity.focus || '').trim(), ...partLines(activity.parts, '')]
    .filter((line) => line)
    .join('\n');

/**
 * The whole plan as one Markdown text.
 *
 * @param {Array<Object>} sections [{name, purpose, topics, activities: [{title, focus, parts}]}]
 * @param {Object} labels {title, topics: (text) => string}
 * @returns {string}
 */
export const planMarkdown = (sections, labels) => {
    const lines = [`**${labels.title}**`];
    (sections || []).forEach((section) => {
        lines.push('', `**${section.name}**`);
        const about = [section.purpose, section.topics ? labels.topics(section.topics) : ''].filter((text) => text);
        if (about.length) {
            lines.push(`_${about.join(' ')}_`);
        }
        (section.activities || []).forEach((activity) => {
            lines.push('', `- **${activity.title}:** ${activity.focus || ''}`, ...partLines(activity.parts, '    '));
        });
    });
    return lines.join('\n');
};

/**
 * The strings of the plan, in the person's language.
 *
 * @returns {Promise<Object>}
 */
const getLabels = async() => {
    const [title, topics] = await getStrings([
        {key: 'courseai_template_plan_title', component: 'local_coursegen'},
        {key: 'courseai_template_plan_topics', component: 'local_coursegen', param: '{TOPICS}'},
    ]);
    return {title, topics: (text) => topics.replace('{TOPICS}', text)};
};

/**
 * Forget that the plan was written, for a run that plans again on the same page.
 */
export const resetPlanTurn = () => {
    written = false;
};

/**
 * Write the plan in the thread once, and under each activity of the list of sections.
 *
 * @param {Array<Object>} sections As planMarkdown reads them.
 * @param {number} [createdAt] When it was written, for a plan read again from the history.
 * @returns {Promise<void>}
 */
export const showPlan = async(sections, createdAt = Date.now()) => {
    (sections || []).forEach((section) => (section.activities || []).forEach((activity) => {
        planActivity(activity.uid, activityPlanText(activity));
    }));
    if (written || !(sections || []).some((section) => (section.activities || []).length)) {
        return;
    }
    written = true;
    turn('ai', 'ai', planMarkdown(sections, await getLabels()), true, createdAt);
};
