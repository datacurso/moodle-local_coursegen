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
 * The planned activities of a template course: a group of its own in the thread, above the activities being written,
 * that never moves. Each section the AI plans is added to it as it is planned: what the section is for and, under each
 * activity, what it covers and, for an activity written in parts, what each part holds, in order. A long section is
 * clamped with "Show more". A page opened again during the run receives the plan first, and a finished run keeps it
 * with its history.
 *
 * @module     local_coursegen/local/courseai/template/plan_list
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {renderMarkdown} from 'local_coursegen/local/courseai/ui/markdown';
import {clampDetail} from 'local_coursegen/local/courseai/ui/plan-transcript';
import {SPINNER} from 'local_coursegen/local/courseai/template/section_progress';

const CARD_ID = 'courseaiLeftPlan';
const LIST_ID = 'courseaiLeftPlanList';

/** @type {Map<number, Object>} The planned sections, by their number. */
const planned = new Map();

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
 * The Markdown of one planned section: what it is for, then each activity with what it covers and its parts.
 *
 * @param {Object} section {purpose, topics, activities: [{title, focus, parts}]}
 * @param {string} topicsLabel The topics of the section, already worded.
 * @returns {string}
 */
export const planSectionMarkdown = (section, topicsLabel) => {
    const lines = [];
    const about = [String(section.purpose || '').trim(), topicsLabel].filter((text) => text);
    if (about.length) {
        lines.push(about.join(' '), '');
    }
    (section.activities || []).forEach((activity) => {
        const focus = String(activity.focus || '').trim();
        lines.push(`- **${activity.title}:** ${focus}`, ...partLines(activity.parts, '    '));
    });
    return lines.join('\n');
};

/**
 * The item of one section in the list, created in the order of the sections the first time.
 *
 * @param {HTMLElement} list
 * @param {number} number
 * @returns {HTMLElement}
 */
const itemOf = (list, number) => {
    const existing = list.querySelector(`[data-plan-section="${number}"]`);
    if (existing) {
        return existing;
    }
    const item = document.createElement('li');
    item.className = 'courseai-checklist-item is-done';
    item.setAttribute('data-plan-section', String(number));
    item.innerHTML = '<div class="courseai-checklist-head">' + SPINNER
        + '<span class="courseai-checklist-name"></span></div>'
        + '<div class="courseai-checklist-detail cg-log-md"></div>';
    const after = [...list.children].find((other) => Number(other.getAttribute('data-plan-section')) > number);
    list.insertBefore(item, after || null);
    return item;
};

/**
 * Show the group, which stays where it is for the rest of the run.
 *
 * @returns {HTMLElement|null} Its list.
 */
const openCard = () => {
    const card = document.getElementById(CARD_ID);
    if (card) {
        card.classList.remove('hidden');
    }
    return document.getElementById(LIST_ID);
};

/**
 * Empty and hide the group, for a run that plans again on the same page.
 */
export const resetPlanList = () => {
    planned.clear();
    const list = document.getElementById(LIST_ID);
    if (list) {
        list.innerHTML = '';
    }
    document.getElementById(CARD_ID)?.classList.add('hidden');
};

/**
 * Write one planned section in the group; a section told again is written again in its place.
 *
 * @param {Object} section {section, name, purpose, topics, activities}
 * @returns {Promise<void>}
 */
export const showPlanSection = async(section) => {
    if (!(section.activities || []).length) {
        return;
    }
    const number = Number(section.section);
    const known = {...(planned.get(number) || {}), ...section};
    planned.set(number, known);
    const list = openCard();
    if (!list) {
        return;
    }
    const topics = known.topics
        ? await getString('courseai_template_plan_topics', 'local_coursegen', known.topics)
        : '';
    const item = itemOf(list, number);
    item.querySelector('.courseai-checklist-name').textContent = known.name || '';
    const detail = item.querySelector('.courseai-checklist-detail');
    detail.innerHTML = renderMarkdown(planSectionMarkdown(known, topics));
    clampDetail(detail);
};

/**
 * Write every planned section, for the whole plan told at once or read again from the history.
 *
 * @param {Array<Object>} sections
 * @returns {Promise<void>}
 */
export const showPlan = async(sections) => {
    for (const section of sections || []) {
        // eslint-disable-next-line no-await-in-loop
        await showPlanSection(section);
    }
};
