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
 * Repository helpers for course planning actions.
 *
 * @module     local_coursegen/repository/course
 * @copyright  2025 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import ajax from 'core/ajax';

/**
 * Send a plan action (ActionIntent) for a planning session.
 *
 * @param {{recordid: number, pendingAction: Object}} payload - pendingAction is the
 *     ActionIntent: {action, target_ids?, parent_section_id?, position?, instruction?}.
 * @return {Promise<Object>} response
 */
export async function sendPlanningFeedback({recordid, pendingAction}) {
    return ajax.call([
        {
            methodname: 'local_coursegen_course_planning_feedback',
            args: {
                recordid: Number(recordid) || 0,
                pending_action: pendingAction,
            },
        },
    ])[0];
}

/**
 * Get the final AI-generated course settings (fullname, shortname, category) for review.
 *
 * @param {number} recordid The planning session record ID.
 * @return {Promise<{fullname: string, shortname: string, category: number, categories: Array}>}
 */
export async function getCourseSettings(recordid) {
    return ajax.call([
        {
            methodname: 'local_coursegen_get_course_settings',
            args: {recordid: Number(recordid) || 0},
        },
    ])[0];
}

/**
 * Create a course from a stored planning session and apply AI-generated content.
 *
 * @param {{
 *     recordid: number,
 *     fullname?: string,
 *     shortname?: string,
 *     category?: number,
 *     startdate?: string,
 *     targetmode?: string,
 *     targetcourseid?: number,
 * }} payload - The payload to create the course
 * - recordid: The planning session record ID in local_coursegen_course_sessions
 * - fullname: Optional override for course fullname
 * - shortname: Optional override for course shortname
 * - category: Optional override for course category ID
 * - startdate: Optional course start day (Y-m-d)
 * - targetmode: 'new' (default) or 'import' into an existing course
 * - targetcourseid: The existing course to import into (import mode only)
 * @return {Promise<Object>} response
 */
export async function createCourse({recordid, fullname, shortname, category, startdate, targetmode, targetcourseid}) {
    const args = {
        recordid: Number(recordid) || 0,
    };
    if (typeof fullname === 'string' && fullname.trim()) {
        args.fullname = fullname.trim();
    }
    if (typeof shortname === 'string' && shortname.trim()) {
        args.shortname = shortname.trim();
    }
    if (typeof category === 'number' && category > 0) {
        args.category = category;
    }
    if (typeof startdate === 'string' && startdate.trim()) {
        args.startdate = startdate.trim();
    }
    if (targetmode === 'new' || targetmode === 'import') {
        args.targetmode = targetmode;
    }
    if (typeof targetcourseid === 'number' && targetcourseid > 0) {
        args.targetcourseid = targetcourseid;
    }
    return ajax.call([
        {
            methodname: "local_coursegen_create_course",
            args,
        },
    ])[0];
}

/**
 * Create again the activities of a free course that could not be created.
 *
 * The server creates only those of the keys that the course does not have yet.
 *
 * @param {Object} params
 * @param {number} params.recordid The planning session of the course
 * @param {string[]} params.keys The keys of the failed activities, as create_course listed them
 * @return {Promise<Object>} {success, message, createdactivities, createdsections, failedactivities}
 */
export async function retryCourseActivities({recordid, keys}) {
    return ajax.call([
        {
            methodname: "local_coursegen_retry_course_activities",
            args: {
                recordid: Number(recordid) || 0,
                keys: (Array.isArray(keys) ? keys : []).map(String),
            },
        },
    ])[0];
}
