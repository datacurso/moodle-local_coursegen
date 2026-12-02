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
 * The spaces where the teacher adds one of the activities the admin allowed: the modal to choose it (and say what they
 * want of it, or upload the file of the File the admin left to the teacher, right in the modal) and to take it out. The
 * AI writes the activity when the course is generated; the teacher's file goes in the place of the space as it is. A
 * File the admin left to the teacher's decision (mode "choice") asks how: upload their file, or let the AI write it.
 * What is kept is the result, "teacher" or "ai".
 *
 * @module     local_coursegen/local/courseai/template/space_choices
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import Templates from 'core/templates';
import {enableHelpPopovers} from 'local_coursegen/local/help_popovers';
import {get_string as getString} from 'core/str';
import Notification from 'core/notification';
import YUI from 'core/yui';
import {initFilepicker} from 'local_coursegen/repository/courseai';
import {showFilePicker} from 'local_coursegen/local/courseai/context/filepicker';
import {clearSpaceFile, setSpaceChoice, setSpaceFile} from 'local_coursegen/local/courseai/template/state';

const OPTION = '[data-region="local_coursegen/template/space-choice-option"]';
const OWN = '[data-region="local_coursegen/template/space-choice-instruction"]';
const OWN_GROUP = '[data-region="local_coursegen/template/space-choice-own-group"]';
const UPLOAD = '[data-region="local_coursegen/template/space-choice-upload"]';
const UPLOAD_BUTTON = '[data-region="local_coursegen/template/space-choice-upload-button"]';
const FILENAME = '[data-region="local_coursegen/template/space-choice-filename"]';
const FILE_INSTRUCTION = '[data-region="local_coursegen/template/space-choice-file-instruction"]';
const HOW_GROUP = '[data-region="local_coursegen/template/space-choice-how-group"]';
const HOW = '[data-region="local_coursegen/template/space-choice-how"]';
const HINT = '[data-region="local_coursegen/template/space-note"][data-hint]';
const NOTE = '[data-region="local_coursegen/template/space-note"]';
const NOTE_TEXT = '[data-region="local_coursegen/template/space-note-text"]';
const NOTE_TOGGLE = '[data-region="local_coursegen/template/space-note-toggle"]';
const OWN_LABEL = '[data-region="local_coursegen/template/space-choice-own-label"]';
const EACH_OPTION = '[data-region="local_coursegen/template/space-each-option"]';
const EACH = (name) => `[data-region="local_coursegen/template/space-each-${name}"]`;

/**
 * What the teacher does with the picked option: "teacher" (upload the file) or "ai".
 *
 * @param {HTMLElement} root The modal.
 * @param {HTMLElement|null} picked The checked option.
 * @returns {string}
 */
const resolvedMode = (root, picked) => {
    const mode = picked?.dataset.mode || 'ai';
    if (mode === 'choice') {
        return root.querySelector(`${HOW}:checked`)?.value === 'teacher' ? 'teacher' : 'ai';
    }
    return mode === 'teacher' ? 'teacher' : 'ai';
};

/**
 * Cut each note of the admin that is shown to three lines, with its "Show more" button when it is longer.
 *
 * @param {HTMLElement} root The modal.
 */
const fitNotes = (root) => {
    root.querySelectorAll(NOTE).forEach((note) => {
        const text = note.querySelector(NOTE_TEXT);
        const toggle = note.querySelector(NOTE_TOGGLE);
        if (!toggle.dataset.bound) {
            toggle.dataset.bound = '1';
            toggle.addEventListener('click', () => {
                const expanded = toggle.getAttribute('aria-expanded') !== 'true';
                toggle.setAttribute('aria-expanded', String(expanded));
                toggle.textContent = expanded ? toggle.dataset.less : toggle.dataset.more;
                text.style.webkitLineClamp = expanded ? 'unset' : '3';
                text.style.display = expanded ? 'block' : '-webkit-box';
            });
        }
        const expanded = toggle.getAttribute('aria-expanded') === 'true';
        toggle.hidden = !expanded && (note.hidden || text.offsetParent === null || text.scrollHeight <= text.clientHeight + 1);
    });
};

/**
 * The file picker of the spaces, calling back with the file the teacher picked.
 *
 * @param {Function} onPicked Called with (filename, draftitemid).
 */
const uploadFile = (onPicked) => showFilePicker({
    state: {},
    CourseaiRepository: {initFilepicker},
    Notification,
    YUI,
    texts: {},
    onPicked,
});

/**
 * What the teacher did with one activity of a space where they decide on each: null when it is not added, else
 * {mode, instruction, complete}.
 *
 * @param {HTMLElement} block The activity in the modal.
 * @param {Object|null} file The file the teacher uploaded in the modal.
 * @returns {Object|null}
 */
const eachState = (block, file) => {
    const add = block.querySelector(EACH('add'));
    if (!add || !add.checked) {
        return null;
    }
    const mode = block.dataset.mode;
    const how = block.querySelector(`${EACH('how')}:checked`)?.value;
    const uploads = mode === 'teacher' || (mode === 'choice' && how === 'teacher');
    const instruction = uploads ? '' : (block.querySelector(EACH('instruction'))?.value.trim() || '');
    const asks = !uploads && block.dataset.asks === '1';
    const complete = uploads ? !!file : !(asks && instruction === '');
    return {mode: uploads ? 'teacher' : 'ai', instruction, complete};
};

/**
 * Open the modal of a space where the teacher decides on each activity, and keep every one they add.
 *
 * @param {Object} tplState
 * @param {number} sectionIndex
 * @param {number} activityIndex
 * @param {Function} onChange Called after the space changed, to draw it again; may return a promise.
 * @returns {Promise<void>}
 */
const pickEachChoices = async(tplState, sectionIndex, activityIndex, onChange) => {
    const row = tplState.sections[sectionIndex].activities[activityIndex];
    const before = {};
    (row.spacechoices || []).forEach((choice) => {
        before[choice.modname] = choice;
    });
    const modal = await ModalSaveCancel.create({
        title: getString('courseai_template_each_space_title', 'local_coursegen'),
        body: Templates.render('local_coursegen/courseai_space_each_modal_body', {
            options: row.spaceoptions.map((option) => ({
                ...option,
                always: option.mode === 'ai',
                uploadable: option.mode === 'teacher' || option.mode === 'choice',
                choice: option.mode === 'choice',
                added: !!before[option.modname] || !!option.required,
                // The admin's instruction is the default of the field; what the teacher saved before is theirs.
                own: before[option.modname] ? before[option.modname].instruction || '' : option.defaultinstruction || '',
                howai: before[option.modname]?.mode === 'ai',
            })),
        }),
        buttons: {save: getString('savechanges', 'core')},
        large: true,
        removeOnClose: true,
    });
    const root = modal.getRoot()[0];
    let file = row.spacefile ? {...row.spacefile} : null;
    const refresh = () => {
        let ready = true;
        root.querySelectorAll(EACH_OPTION).forEach((block) => {
            const state = eachState(block, file);
            const body = block.querySelector(EACH('body'));
            if (!body) {
                return;
            }
            body.hidden = state === null;
            const uploads = state?.mode === 'teacher';
            const upload = block.querySelector(EACH('upload'));
            if (upload) {
                upload.hidden = !uploads;
            }
            block.querySelector(EACH('own-group')).hidden = uploads;
            ready = ready && (state === null || state.complete);
        });
        const button = root.querySelector(EACH('upload-button'));
        if (button) {
            button.textContent = file ? button.dataset.labelReplace : button.dataset.labelUpload;
            const name = root.querySelector(EACH('filename'));
            name.textContent = file ? file.filename : name.dataset.empty;
        }
        const save = modal.getRoot()[0].querySelector('[data-action="save"]');
        if (save) {
            save.disabled = !ready;
        }
        fitNotes(root);
    };
    modal.getRoot().on(ModalEvents.shown, () => {
        fitNotes(root);
        enableHelpPopovers(root);
    });
    modal.getRoot().on(ModalEvents.bodyRendered, () => {
        root.addEventListener('change', refresh);
        root.addEventListener('input', refresh);
        root.querySelector(EACH('upload-button'))?.addEventListener('click', () => uploadFile((filename, draftitemid) => {
            file = {filename, draftitemid};
            refresh();
        }));
        refresh();
    });
    modal.getRoot().on(ModalEvents.save, async(event) => {
        const choices = [];
        let complete = true;
        root.querySelectorAll(EACH_OPTION).forEach((block) => {
            const state = eachState(block, file);
            if (state === null) {
                return;
            }
            complete = complete && state.complete;
            const option = row.spaceoptions.find((entry) => entry.modname === block.dataset.modname);
            choices.push({modname: option.modname, title: option.title, instruction: state.instruction, mode: state.mode});
        });
        if (!complete) {
            event.preventDefault();
            return;
        }
        if (choices.some((choice) => choice.mode === 'teacher')) {
            setSpaceFile(tplState, sectionIndex, activityIndex, file.filename, file.draftitemid);
        } else {
            clearSpaceFile(tplState, sectionIndex, activityIndex);
        }
        if (setSpaceChoice(tplState, sectionIndex, activityIndex, choices)) {
            await onChange();
        }
    });
    modal.show();
};

/**
 * Open the modal of a space and keep the activity the teacher adds.
 *
 * @param {Object} tplState
 * @param {number} sectionIndex
 * @param {number} activityIndex
 * @param {Function} onChange Called after the space changed, to draw it again; may return a promise.
 * @returns {Promise<void>}
 */
export const pickSpaceChoice = async(tplState, sectionIndex, activityIndex, onChange) => {
    if (document.body.classList.contains('cg-generating')) {
        return;
    }
    const row = tplState.sections[sectionIndex]?.activities[activityIndex];
    if (!row || row.spacekind !== 'choice') {
        return;
    }
    if (row.spaceselection === 'each') {
        await pickEachChoices(tplState, sectionIndex, activityIndex, onChange);
        return;
    }
    const chosen = row.spacechoice?.modname || (row.spaceoptions.length === 1 ? row.spaceoptions[0].modname : '');
    const modal = await ModalSaveCancel.create({
        title: getString('courseai_template_choice_space_title', 'local_coursegen'),
        body: Templates.render('local_coursegen/courseai_space_choice_modal_body', {
            options: row.spaceoptions.map((option) => ({
                ...option,
                uploads: option.mode === 'teacher',
                checked: option.modname === chosen,
            })),
            // How the teacher adds a File of mode "choice": what they did before, or their own file first.
            howai: row.spacechoice?.mode === 'ai' && row.spaceoptions.some((option) => option.mode === 'choice'
                && option.modname === row.spacechoice.modname),
            instruction: row.spacechoice
                ? row.spacechoice.instruction || ''
                : row.spaceoptions.find((option) => option.modname === chosen)?.defaultinstruction || '',
            hasfile: !!row.spacefile,
            filename: row.spacefile?.filename || '',
        }),
        buttons: {save: getString('courseai_template_choice_space_add', 'local_coursegen')},
        removeOnClose: true,
    });
    const root = modal.getRoot();
    // The file the teacher uploads in this modal, kept until they add the activity: the one of before, if any.
    let file = row.spacefile ? {...row.spacefile} : null;
    const refresh = () => {
        const picked = root[0].querySelector(`${OPTION}:checked`);
        // A File the admin left to the teacher asks how they add it.
        root[0].querySelector(HOW_GROUP).hidden = picked?.dataset.mode !== 'choice';
        // A File the teacher uploads asks for no topic but for its file, right here.
        const uploads = !!picked && resolvedMode(root[0], picked) === 'teacher';
        root[0].querySelector(OWN_GROUP).hidden = uploads;
        root[0].querySelector(UPLOAD).hidden = !uploads;
        // What the admin asked to upload, above the button that uploads it (the instruction of a File of mode "choice"
        // is the one of the AI, written in the field).
        const asked = uploads && picked.dataset.mode === 'teacher';
        const instruction = asked ? String(picked.dataset.instruction || '').trim() : '';
        const note = root[0].querySelector(FILE_INSTRUCTION);
        note.textContent = instruction;
        note.hidden = instruction === '';
        // What the admin tells the teacher, and whether their instruction is required.
        const hint = String(picked?.dataset.hint || '').trim();
        const box = root[0].querySelector(HINT);
        box.querySelector(NOTE_TEXT).textContent = hint;
        box.hidden = hint === '' || picked?.dataset.mode === 'teacher';
        const asks = !uploads && picked?.dataset.asks === '1';
        const label = root[0].querySelector(OWN_LABEL);
        label.textContent = asks ? label.dataset.required : label.dataset.optional;
        const own = root[0].querySelector(OWN);
        own.required = asks;
        const save = root[0].querySelector('[data-action="save"]');
        if (save) {
            save.disabled = !picked || (uploads && !file) || (asks && own.value.trim() === '');
        }
        fitNotes(root[0]);
    };
    // The field starts with the admin's instruction of the activity picked, and follows the activity picked until the
    // teacher writes in it: then it keeps their text. What the teacher saved before is theirs.
    let edited = !!row.spacechoice;
    const fillDefault = () => {
        const picked = root[0].querySelector(`${OPTION}:checked`);
        const option = row.spaceoptions.find((entry) => entry.modname === picked?.value);
        if (!edited && option) {
            root[0].querySelector(OWN).value = option.defaultinstruction || '';
        }
    };
    const showFile = () => {
        const button = root[0].querySelector(UPLOAD_BUTTON);
        const name = root[0].querySelector(FILENAME);
        button.textContent = file ? button.dataset.labelReplace : button.dataset.labelUpload;
        name.textContent = file ? file.filename : name.dataset.empty;
        refresh();
    };
    const upload = () => uploadFile((filename, draftitemid) => {
        file = {filename, draftitemid};
        showFile();
    });
    // The notes are measured once they can be seen.
    root.on(ModalEvents.shown, () => {
        fitNotes(root[0]);
        enableHelpPopovers(root[0]);
    });
    root.on(ModalEvents.bodyRendered, () => {
        root[0].querySelectorAll(HOW).forEach((radio) => radio.addEventListener('change', refresh));
        root[0].querySelectorAll(OPTION).forEach((radio) => radio.addEventListener('change', () => {
            fillDefault();
            refresh();
        }));
        root[0].querySelector(OWN).addEventListener('input', () => {
            edited = true;
            refresh();
        });
        root[0].querySelector(UPLOAD_BUTTON).addEventListener('click', upload);
        refresh();
    });
    root.on(ModalEvents.save, async(event) => {
        const picked = root[0].querySelector(`${OPTION}:checked`);
        if (!picked) {
            event.preventDefault();
            return;
        }
        const option = row.spaceoptions.find((entry) => entry.modname === picked.value);
        const mode = resolvedMode(root[0], picked);
        if (mode === 'teacher' && !file) {
            event.preventDefault();
            return;
        }
        const instruction = mode === 'teacher' ? '' : root[0].querySelector(OWN)?.value.trim() || '';
        if (mode === 'ai' && picked.dataset.asks === '1' && instruction === '') {
            event.preventDefault();
            return;
        }
        if (mode === 'teacher') {
            setSpaceFile(tplState, sectionIndex, activityIndex, file.filename, file.draftitemid);
        } else {
            clearSpaceFile(tplState, sectionIndex, activityIndex);
        }
        const choice = {modname: option.modname, title: option.title, instruction, mode};
        if (setSpaceChoice(tplState, sectionIndex, activityIndex, choice)) {
            await onChange();
        }
    });
    modal.show();
};

/**
 * Take out the activity the teacher added in a space.
 *
 * @param {Object} tplState
 * @param {number} sectionIndex
 * @param {number} activityIndex
 * @param {Function} onChange Called after the space changed; may return a promise.
 * @returns {Promise<void>}
 */
export const removeSpaceChoice = async(tplState, sectionIndex, activityIndex, onChange) => {
    clearSpaceFile(tplState, sectionIndex, activityIndex);
    if (setSpaceChoice(tplState, sectionIndex, activityIndex, null)) {
        await onChange();
    }
};
