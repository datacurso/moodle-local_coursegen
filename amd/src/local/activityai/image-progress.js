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
 * Shows the progress of the images of an Activity AI run as the step of the run.
 *
 * @module     local_coursegen/local/activityai/image-progress
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Fill the {name} placeholders of a text; a placeholder without a value stays as it is.
 *
 * @param {string} template
 * @param {Object} data
 * @returns {string}
 */
export const formatTemplate = (template, data = {}) => {
    if (!template) {
        return '';
    }
    return String(template).replace(/\{(\w+)\}/g, (match, key) => {
        if (Object.prototype.hasOwnProperty.call(data, key)) {
            return String(data[key]);
        }
        return match;
    });
};

/**
 * The step text of the start of the images: how many there are, or a plain text when the count is unknown.
 *
 * @param {Object} data The stream event.
 * @param {Object} uiTexts The activityai strings.
 * @returns {string}
 */
const initText = (data, uiTexts) => {
    const totalImages = Number(data.total_images || 0);
    if (totalImages > 0) {
        return formatTemplate(uiTexts.activityai_status_generating_images_progress, {done: 0, total: totalImages});
    }
    return uiTexts.activityai_status_generating_images_simple;
};

/**
 * The step text of one more image done.
 *
 * @param {Object} data The stream event.
 * @param {Object} uiTexts The activityai strings.
 * @returns {string}
 */
const tickText = (data, uiTexts) => {
    const done = Math.max(0, Number(data.done || 0));
    const total = Math.max(done, Number(data.total || 0));
    return formatTemplate(uiTexts.activityai_status_generating_images_progress, {done, total});
};

/**
 * Apply an image progress event to the run. Call it while the state can be written.
 *
 * @param {Object} run The run, from the state.
 * @param {Object|null} data The stream event.
 * @param {Object} uiTexts The activityai strings.
 * @returns {boolean} Whether the event was an image progress event.
 */
export const applyImageProgress = (run, data, uiTexts) => {
    if (!data) {
        return false;
    }
    if (data.type === 'image_progress_init') {
        run.status = initText(data, uiTexts);
        return true;
    }
    if (data.type === 'image_progress_tick') {
        run.status = tickText(data, uiTexts);
        return true;
    }
    if (data.type === 'image_progress_done') {
        run.status = uiTexts.activityai_status_images_generated;
        return true;
    }
    return false;
};
