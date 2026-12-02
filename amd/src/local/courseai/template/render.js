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
 * Server-rendered structure view for the template-mode guided form.
 *
 * Builds a plain-data Mustache context from the in-memory state (state.js) and
 * asks core/templates to render local_coursegen/template_structure — the ONLY
 * place that produces this view's HTML. This module never touches innerHTML
 * with hand-built markup; it only calls Templates.replaceNodeContents with the
 * server-rendered result and reads data-* attributes off delegated click events.
 *
 * @module     local_coursegen/local/courseai/template/render
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import {getStrings} from 'core/str';
import Selectors from 'local_coursegen/local/courseai/template/selectors';
import {isSpaceFilled} from 'local_coursegen/local/courseai/template/state';
import {reapplyRowStatuses} from 'local_coursegen/local/courseai/template/row_status';

/**
 * Resolve a human-readable label per distinct modname present in the state
 * (the activities of the template), used as the small grey subtitle under each
 * activity's title (Image 1's "description" line). Cached on state.typeLabels
 * so this only round-trips once per template load, not on every re-render.
 *
 * @param {Object} state
 * @returns {Promise<void>}
 */
const ensureTypeLabels = async(state) => {
    const modnames = [...new Set(
        state.sections.flatMap((section) => section.activities
            // Instance rows carry their own snapshotted label (and their
            // modname snapshot may even be empty — never ask core/str for
            // "mod_"), so only real rows without a label round-trip here.
            .filter((a) => a.modname && !a.typelabel)
            .map((a) => a.modname))
    )].filter((modname) => !(modname in state.typeLabels));

    if (!modnames.length) {
        return;
    }

    const labels = await getStrings(modnames.map((modname) => ({key: 'pluginname', component: 'mod_' + modname})));
    modnames.forEach((modname, index) => {
        state.typeLabels[modname] = labels[index];
    });
};

/**
 * The description of a space card: what the admin asked for. For a space with several activities, once one is chosen,
 * the admin's instruction for that one (for the File the teacher uploads, which file to upload).
 *
 * @param {Object} activity
 * @returns {string}
 */
const spaceDescription = (activity) => {
    if (activity.spacekind === 'choice' && activity.spacechoice) {
        const option = (activity.spaceoptions || []).find((entry) => entry.modname === activity.spacechoice.modname);
        if (option && String(option.instruction || '').trim() !== '') {
            return option.instruction;
        }
    }
    return activity.spaceinstruction || '';
};

/**
 * What a filled space shows: the name of its file, or its activity with the course it comes from.
 *
 * @param {Object} activity
 * @returns {string}
 */
const spaceLabel = (activity) => {
    if (activity.spacechoices?.length > 1) {
        // Where the teacher decides on each, the activities they added.
        return activity.spacechoices.map((choice) => choice.title).join(', ');
    }
    if (activity.spacechoice) {
        if (activity.spacechoice.mode === 'teacher') {
            const file = activity.spacefile?.filename;
            return file ? `${activity.spacechoice.title} · ${file}` : activity.spacechoice.title;
        }
        const own = String(activity.spacechoice.instruction || '').trim();
        return own ? `${activity.spacechoice.title} · ${own}` : activity.spacechoice.title;
    }
    if (activity.spaceactivity) {
        return `${activity.spaceactivity.name} · ${activity.spaceactivity.coursename}`;
    }
    return activity.spacefile?.filename || '';
};

/**
 * The Mustache fields of one activity row.
 *
 * @param {Object} activity
 * @param {Object} state
 * @param {number} sectionindex
 * @param {number} index
 * @returns {Object}
 */
const buildActivityContext = (activity, state, sectionindex, index) => ({
    name: activity.name,
    modname: activity.modname,
    purpose: activity.purpose,
    locked: activity.locked,
    isinstance: !!activity.isinstance,
    aigenerated: !!activity.aigenerated,
    // Only an AI-generated row ever receives progress events, so the
    // attribute is omitted entirely on the rest rather than rendered
    // as a meaningless empty one.
    generationuid: activity.generationuid || '',
    sectionindex,
    index,
    typelabel: activity.typelabel || state.typeLabels[activity.modname] || '',
    isspace: !!activity.isspace,
    spaceinstruction: spaceDescription(activity),
    hasspaceinstruction: !!spaceDescription(activity),
    spacerequired: !!activity.spacerequired,
    isactivityspace: activity.spacekind === 'activity',
    ischoicespace: activity.spacekind === 'choice',
    // The icon of the activity the teacher added, in place of the "+" of the empty space.
    iconhtml: activity.spacechoice
        ? (activity.spaceoptions.find((option) => option.modname === activity.spacechoice.modname)?.iconhtml || activity.iconhtml)
        : activity.iconhtml,
    spacemissing: !!activity.isspace && !!activity.spacerequired && !isSpaceFilled(activity),
    hasspacefile: isSpaceFilled(activity),
    isconfiguredchoice: activity.spacekind === 'choice' && isSpaceFilled(activity),
    spacefilename: spaceLabel(activity),
});

/**
 * Build the Mustache context for local_coursegen/template_structure from state.
 *
 * @param {Object} state
 * @returns {Object}
 */
const buildContext = (state) => ({
    sections: state.sections.map((section, sectionindex) => ({
        // Every place a click needs to find its way back to this section
        // (collapse toggle, space file) addresses it by this render-time
        // position, never by section.id.
        index: sectionindex,
        name: section.name,
        locked: section.locked,
        depth: section.depth || 0,
        collapsed: !!section.collapsed,
        activitiescount: section.activities.length,
        activities: section.activities.map((activity, index) => buildActivityContext(activity, state, sectionindex, index)),
    })),
});

/**
 * Render (or re-render) the structure into the container.
 * Re-renders always replace the container's contents — delegated listeners on
 * the container itself (wired once by wireStructureEvents) survive every
 * re-render, so nothing needs to be re-wired here.
 *
 * @param {HTMLElement} container
 * @param {Object} state
 * @returns {Promise<void>}
 */
export const renderStructure = async(container, state) => {
    if (!container) {
        return;
    }
    await ensureTypeLabels(state);
    const context = buildContext(state);
    const {html, js} = await Templates.renderForPromise('local_coursegen/template_structure', context);
    Templates.replaceNodeContents(container, html, js);
    // The new rows carry no class: the run's rows get back their waiting, writing or done state.
    reapplyRowStatuses();
};

/**
 * The section and row positions a control carries.
 *
 * @param {HTMLElement} control
 * @returns {number[]} [sectionIndex, activityIndex]
 */
const positionOf = (control) => [
    parseInt(control.dataset.sectionIndex, 10),
    parseInt(control.dataset.activityIndex, 10),
];

/**
 * Wire delegated click handling on the structure container. Called ONCE per
 * page load — the container node itself is never replaced (only its children,
 * by renderStructure), so this delegation keeps working across every re-render.
 *
 * @param {HTMLElement} container
 * @param {Object} handlers
 * @param {Function} handlers.onToggleSection - (sectionIndex) => void
 * @param {Function} handlers.onPickSpaceFile - (sectionIndex, activityIndex) => void
 * @param {Function} handlers.onRemoveSpaceFile - (sectionIndex, activityIndex) => void
 * @param {Function} handlers.onPickSpaceActivity - (sectionIndex, activityIndex) => void
 * @param {Function} handlers.onRemoveSpaceActivity - (sectionIndex, activityIndex) => void
 */
export const wireStructureEvents = (container, handlers) => {
    if (!container) {
        return;
    }

    container.addEventListener('click', (event) => {
        const toggleEl = event.target.closest(Selectors.actions.toggleSection);
        if (toggleEl) {
            event.preventDefault();
            handlers.onToggleSection(parseInt(toggleEl.dataset.sectionIndex, 10));
            return;
        }

        // "Remove" sits inside the card, which as a whole opens the file picker: it is looked for first.
        const dropChoiceEl = event.target.closest(Selectors.actions.removeSpaceChoice);
        if (dropChoiceEl) {
            event.preventDefault();
            event.stopPropagation();
            handlers.onRemoveSpaceChoice(...positionOf(dropChoiceEl));
            return;
        }

        const choiceEl = event.target.closest(Selectors.actions.pickSpaceChoice);
        if (choiceEl) {
            event.preventDefault();
            handlers.onPickSpaceChoice(...positionOf(choiceEl));
            return;
        }

        const removeEl = event.target.closest(Selectors.actions.removeSpaceFile);
        if (removeEl) {
            event.preventDefault();
            event.stopPropagation();
            handlers.onRemoveSpaceFile(...positionOf(removeEl));
            return;
        }

        const pickEl = event.target.closest(Selectors.actions.pickSpaceFile);
        if (pickEl) {
            event.preventDefault();
            handlers.onPickSpaceFile(...positionOf(pickEl));
            return;
        }

        const chooseEl = event.target.closest(Selectors.actions.pickSpaceActivity);
        if (chooseEl) {
            event.preventDefault();
            handlers.onPickSpaceActivity(...positionOf(chooseEl));
            return;
        }

        const dropEl = event.target.closest(Selectors.actions.removeSpaceActivity);
        if (dropEl) {
            event.preventDefault();
            handlers.onRemoveSpaceActivity(...positionOf(dropEl));
        }
    });

    // The card of a space and its buttons are not <button> elements: Enter and Space press them as a click would.
    container.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') {
            return;
        }
        const pressed = event.target.closest('[role="button"][data-action]');
        if (pressed && pressed === event.target) {
            event.preventDefault();
            pressed.click();
        }
    });
};
