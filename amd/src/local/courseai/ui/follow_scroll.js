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
 * Keeps a feed that grows while streaming at its newest entry only while the person is reading the bottom of it.
 * Someone who scrolled up to read earlier entries stays where they are; scrolling back to the bottom follows again.
 *
 * @module     local_coursegen/local/courseai/ui/follow_scroll
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** How close to the bottom, in pixels, still counts as reading the bottom. */
const BOTTOM_SLACK = 48;

/**
 * The element that scrolls the feed: the nearest ancestor that scrolls vertically, or the page.
 *
 * @param {Element} element An element inside the feed (or the feed itself).
 * @returns {Element}
 */
const scrollingBox = (element) => {
    for (let node = element; node && node !== document.body; node = node.parentElement) {
        const overflow = window.getComputedStyle(node).overflowY;
        if (overflow === 'auto' || overflow === 'scroll') {
            return node;
        }
    }
    return document.scrollingElement || document.documentElement;
};

/**
 * Whether the person is at the bottom of the feed, so a new entry should be brought into view.
 * Ask it before the entry is added: the entry itself would move the bottom away.
 *
 * @param {Element} element An element inside the feed (or the feed itself).
 * @returns {boolean}
 */
export const atBottom = (element) => {
    const box = scrollingBox(element);
    return box.scrollHeight - box.scrollTop - box.clientHeight <= BOTTOM_SLACK;
};

/**
 * Bring a new entry into view on the next frame (once it is laid out), only when the person was at the bottom.
 *
 * @param {Element} entry The entry just added.
 * @param {boolean} following What atBottom answered before it was added.
 */
export const follow = (entry, following) => {
    if (!following) {
        return;
    }
    window.requestAnimationFrame(() => {
        entry.scrollIntoView({block: 'nearest', inline: 'nearest'});
    });
};
