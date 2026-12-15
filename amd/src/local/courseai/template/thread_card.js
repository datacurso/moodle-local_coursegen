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
 * The cards of the thread of a template run that ask the person something: the same markup as any other turn of the
 * thread (see ui/log.js), with its buttons.
 *
 * @module     local_coursegen/local/courseai/template/thread_card
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {noticeFeed} from 'local_coursegen/local/courseai/template/thread_feed';

const CARD_ID = 'cgRetryCard';
const MANAGE_CREDITS_URL = 'https://shop.datacurso.com/index.php?m=tokens_manager';

/**
 * A button of a card of the thread.
 *
 * @param {string} label
 * @param {boolean} primary Whether it is the main action of the card.
 * @returns {HTMLButtonElement}
 */
export const cardButton = (label, primary = false) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = primary ? 'cg-card-button cg-card-button--primary' : 'cg-card-button';
    button.textContent = label;
    return button;
};

/**
 * The link of a card that opens the management of the credits of the license in another tab.
 *
 * @param {string} label
 * @param {boolean} primary Whether it is the main action of the card.
 * @returns {HTMLAnchorElement}
 */
export const manageCreditsLink = (label, primary = false) => {
    const link = document.createElement('a');
    link.className = primary ? 'cg-card-button cg-card-button--primary' : 'cg-card-button';
    link.href = MANAGE_CREDITS_URL;
    link.target = '_blank';
    link.rel = 'noopener';
    link.textContent = label;
    return link;
};

/**
 * A list of names, one per line, as plain text.
 *
 * @param {string[]} items
 * @returns {HTMLElement}
 */
const itemList = (items) => {
    const list = document.createElement('ul');
    list.className = 'mb-2';
    items.forEach((item) => {
        const entry = document.createElement('li');
        entry.textContent = item;
        list.append(entry);
    });
    return list;
};

/**
 * Put a failure in the thread of the left column, as one more message of it and not as a banner or a dialog over the
 * page: the same markup as any other turn of the thread (see ui/log.js).
 *
 * @param {string} title
 * @param {string} text
 * @param {HTMLElement[]} actions The buttons and links of the card.
 * @param {string[]} [items] What the text is about, one per line under it: the activities not generated.
 * @param {string} [footnote] A line under them: which manual retry did not make it.
 * @returns {HTMLElement} The card.
 */
export const threadCard = (title, text, actions, items = [], footnote = '') => {
    document.getElementById(CARD_ID)?.remove();
    const card = document.createElement('div');
    card.id = CARD_ID;
    card.className = 'cg-log-entry cg-log-entry--danger cg-log-entry--turn-ai';
    card.setAttribute('role', 'alert');
    const bar = document.createElement('span');
    bar.className = 'cg-log-bar';
    bar.setAttribute('aria-hidden', 'true');
    const content = document.createElement('span');
    content.className = 'cg-log-body';
    const message = document.createElement('span');
    message.className = 'cg-log-msg';
    const heading = document.createElement('strong');
    heading.className = 'd-block mb-1';
    heading.textContent = title;
    const body = document.createElement('span');
    body.className = 'd-block mb-2';
    body.textContent = text;
    const buttons = document.createElement('span');
    buttons.className = 'cg-card-actions';
    buttons.append(...actions);
    message.append(heading, body);
    if (items.length) {
        const list = itemList(items);
        message.append(list);
    }
    if (footnote !== '') {
        const counter = document.createElement('span');
        counter.className = 'd-block mb-2 small';
        counter.dataset.region = 'local_coursegen/template/manual-retry-count';
        counter.textContent = footnote;
        message.append(counter);
    }
    message.append(buttons);
    content.append(message);
    card.append(bar, content);
    const host = noticeFeed() || document.getElementById('courseaiChatScroll') || document.body;
    host.append(card);
    card.scrollIntoView({block: 'nearest'});
    return card;
};
