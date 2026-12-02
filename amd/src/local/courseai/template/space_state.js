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
 * The space rows of the template-mode state: what the teacher brings to each space of the template.
 *
 * @module     local_coursegen/local/courseai/template/space_state
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The activity rows of every section, in order.
 *
 * @param {Object} state
 * @returns {Object[]}
 */
const allActivities = (state) => state.sections.flatMap((section) => section.activities);

/**
 * The space row at a position, or null when the position holds none.
 *
 * @param {Object} state
 * @param {number} sectionIndex
 * @param {number} activityIndex
 * @returns {Object|null}
 */
const findSpace = (state, sectionIndex, activityIndex) => {
    const section = state.sections[sectionIndex];
    if (!section) {
        return null;
    }
    const activity = section.activities[activityIndex];
    if (!activity || !activity.isspace) {
        return null;
    }
    return activity;
};

/**
 * Set the file of one space row.
 *
 * @param {Object} state
 * @param {number} sectionIndex - The section's position in state.sections.
 * @param {number} activityIndex - The row's position in its section.
 * @param {string} filename
 * @param {number} draftitemid - Draft area holding the picked file.
 * @returns {boolean} Whether the row is a space and took the file.
 */
export const setSpaceFile = (state, sectionIndex, activityIndex, filename, draftitemid) => {
    const activity = findSpace(state, sectionIndex, activityIndex);
    if (!activity) {
        return false;
    }
    activity.spacefile = {draftitemid, filename};
    return true;
};

/**
 * Empty the file of one space row.
 *
 * @param {Object} state
 * @param {number} sectionIndex - The section's position in state.sections.
 * @param {number} activityIndex - The row's position in its section.
 * @returns {boolean} Whether the row is a space.
 */
export const clearSpaceFile = (state, sectionIndex, activityIndex) => {
    const activity = findSpace(state, sectionIndex, activityIndex);
    if (!activity) {
        return false;
    }
    activity.spacefile = null;
    return true;
};

/**
 * Set the activity the teacher brings to one space row.
 *
 * @param {Object} state
 * @param {number} sectionIndex - The section's position in state.sections.
 * @param {number} activityIndex - The row's position in its section.
 * @param {Object} chosen - {cmid, name, coursename}.
 * @returns {boolean} Whether the row is a space for an activity and took it.
 */
export const setSpaceActivity = (state, sectionIndex, activityIndex, chosen) => {
    const activity = findSpace(state, sectionIndex, activityIndex);
    if (!activity || activity.spacekind !== 'activity') {
        return false;
    }
    activity.spaceactivity = {cmid: chosen.cmid, name: chosen.name, coursename: chosen.coursename};
    return true;
};

/**
 * Empty the activity of one space row.
 *
 * @param {Object} state
 * @param {number} sectionIndex - The section's position in state.sections.
 * @param {number} activityIndex - The row's position in its section.
 * @returns {boolean} Whether the row is a space.
 */
export const clearSpaceActivity = (state, sectionIndex, activityIndex) => {
    const activity = findSpace(state, sectionIndex, activityIndex);
    if (!activity) {
        return false;
    }
    activity.spaceactivity = null;
    return true;
};

/**
 * Whether a space row already has what the teacher brings: its file or its activity.
 *
 * @param {Object} activity
 * @returns {boolean}
 */
export const isSpaceFilled = (activity) => {
    if (activity.spacekind === 'choice' && activity.spaceselection === 'each') {
        // Every required activity added, and the File, when the teacher picked to upload it, with its file.
        const added = activity.spacechoices.map((choice) => choice.modname);
        const missing = activity.spaceoptions.some((option) => option.required && !added.includes(option.modname));
        const upload = activity.spacechoices.some((choice) => choice.mode === 'teacher');
        return added.length > 0 && !missing && (!upload || !!activity.spacefile);
    }
    if (activity.spacechoice) {
        // The File the teacher picked to upload counts once its file is there.
        return activity.spacechoice.mode !== 'teacher' || !!activity.spacefile;
    }
    return !!(activity.spacefile || activity.spaceactivity);
};

/**
 * Set the activity the teacher adds in a space.
 *
 * @param {Object} state
 * @param {number} sectionIndex
 * @param {number} activityIndex
 * @param {Object|Object[]|null} choice {modname, title, instruction, mode}, every one added where the teacher decides
 *     on each, or null to empty the space.
 * @returns {boolean} Whether the row is a space of that kind.
 */
export const setSpaceChoice = (state, sectionIndex, activityIndex, choice) => {
    const activity = state.sections[sectionIndex]?.activities[activityIndex];
    if (!activity || activity.spacekind !== 'choice') {
        return false;
    }
    const choices = Array.isArray(choice) ? choice : [choice].filter(Boolean);
    activity.spacechoices = choices;
    activity.spacechoice = choices[0] || null;
    return true;
};

/**
 * The activities the teacher added in the spaces, as the generation start takes them.
 *
 * @param {Object} state
 * @returns {Object[]} Each {uid, modname, instruction, mode}.
 */
export const pickedSpaceChoices = (state) => allActivities(state)
    .filter((activity) => activity.spacekind === 'choice')
    .flatMap((activity) => activity.spacechoices.map((choice) => ({
        uid: activity.id,
        modname: choice.modname,
        instruction: choice.instruction || '',
        // What the teacher did with the File: "teacher" (uploaded it) or "ai"; never the "choice" of the option.
        mode: choice.mode === 'teacher' ? 'teacher' : 'ai',
    })));

/**
 * Whether a required space is still without its file or its activity.
 *
 * @param {Object} state
 * @returns {boolean}
 */
export const hasMissingRequiredSpace = (state) => allActivities(state)
    .some((activity) => activity.isspace && activity.spacerequired && !isSpaceFilled(activity));

/**
 * The files picked for the spaces, as the generation start takes them.
 *
 * @param {Object} state
 * @returns {Object[]} Each {cmid, draftitemid}.
 */
export const pickedSpaceFiles = (state) => allActivities(state)
    .filter((activity) => activity.isspace && activity.spacekind !== 'activity' && activity.spacefile)
    .map((activity) => ({cmid: activity.spacecmid, draftitemid: activity.spacefile.draftitemid}));

/**
 * The activities chosen for the spaces, as the generation start takes them.
 *
 * @param {Object} state
 * @returns {Object[]} Each {uid, cmid}.
 */
export const pickedSpaceActivities = (state) => allActivities(state)
    .filter((activity) => activity.isspace && activity.spacekind === 'activity' && activity.spaceactivity)
    .map((activity) => ({uid: String(activity.id), cmid: activity.spaceactivity.cmid}));
