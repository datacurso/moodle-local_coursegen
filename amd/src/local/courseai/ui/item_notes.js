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
 * One entry of the thread per item (an activity), changed in place: what happens to it while it is retried, given up
 * or generated later reads as one message that changes, never as one more message per event.
 *
 * @module     local_coursegen/local/courseai/ui/item_notes
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** The visual kinds of an entry of the thread, as the log module names them. */
const KINDS = ['user', 'ai', 'danger', 'info', 'success', 'neutral'];

/**
 * Whether an entry is still on the page: one taken out, or wiped with the thread, is not.
 *
 * @param {HTMLElement|null|undefined} entry
 * @returns {boolean}
 */
const isShown = (entry) => {
    if (!entry || entry.removed === true) {
        return false;
    }
    return entry.isConnected !== false;
};

/**
 * Write a new text and kind on an entry of the thread.
 *
 * @param {HTMLElement} entry
 * @param {string} kind
 * @param {string} text
 */
const rewrite = (entry, kind, text) => {
    const message = entry.querySelector('.cg-log-msg');
    if (message) {
        message.textContent = text;
    }
    KINDS.forEach((name) => entry.classList.remove('cg-log-entry--' + name));
    entry.classList.add('cg-log-entry--' + kind);
};

/**
 * The entries of the thread that tell what happens to each item, one per item.
 */
export class ItemNotes {
    /**
     * @param {Function} addEntry Adds an entry to the thread from its kind and text and returns it, or null.
     */
    constructor(addEntry) {
        this.addEntry = addEntry;
        /** @type {Map<string, {entry: HTMLElement, kind: string}>} */
        this.entries = new Map();
    }

    /**
     * Say something about an item: its entry changes in place, or is added when it has none on the page.
     *
     * @param {string|number} key The item.
     * @param {string} kind The visual kind.
     * @param {string} text
     * @returns {HTMLElement|null} The entry.
     */
    show(key, kind, text) {
        const id = String(key);
        const known = this.entries.get(id);
        if (known && isShown(known.entry)) {
            rewrite(known.entry, kind, text);
            known.kind = kind;
            return known.entry;
        }
        const entry = this.addEntry(kind, text) || null;
        if (entry && typeof entry === 'object') {
            this.entries.set(id, {entry, kind});
            return entry;
        }
        this.entries.delete(id);
        return null;
    }

    /**
     * The visual kind of the entry of an item on the page, or '' when it has none.
     *
     * @param {string|number} key
     * @returns {string}
     */
    kindOf(key) {
        const known = this.entries.get(String(key));
        if (!known || !isShown(known.entry)) {
            return '';
        }
        return known.kind;
    }

    /**
     * Take the entry of an item out of the thread.
     *
     * @param {string|number} key
     */
    remove(key) {
        const id = String(key);
        const known = this.entries.get(id);
        this.entries.delete(id);
        if (known && isShown(known.entry)) {
            known.entry.remove();
        }
    }

    /**
     * Forget every entry, leaving the thread as it is.
     */
    clear() {
        this.entries.clear();
    }
}
