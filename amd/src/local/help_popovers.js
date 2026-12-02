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
 * Help icons inside a modal: their popovers are opened by this module, inside the modal.
 *
 * The theme only opens the help popovers of the page itself; in a modal rendered from JavaScript they never show,
 * and one shown in the body would sit behind the modal. Each icon of the given root gets its own popover, drawn in
 * the modal so it stays on top, opened on click or Enter and closed when the focus leaves it.
 *
 * @module     local_coursegen/local/help_popovers
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import $ from 'jquery';

/**
 * Give every help icon of a root its popover, drawn inside the modal that holds it.
 *
 * @param {HTMLElement} root The body (or root) of the modal.
 */
export const enableHelpPopovers = (root) => {
    if (!root) {
        return;
    }
    const container = root.closest('.modal') || document.body;
    $(root).find('[data-toggle="popover"]').each((index, icon) => {
        if ($(icon).data('bs.popover')) {
            return;
        }
        $(icon).popover({container, trigger: 'focus', html: true});
    });
};
