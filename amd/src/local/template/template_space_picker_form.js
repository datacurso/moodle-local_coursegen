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
 * The state of the list of "Add space for an activity": which rows are selected, what opens under each one, the
 * summary in the footer and what the modal saves.
 *
 * Each selected activity keeps its own fields however many are selected: how it is provided (the AI alone, the AI with
 * the teacher who adds it, and for a File the teacher who uploads it or decides), its instruction, its optional name and,
 * when the teacher takes part, whether they must add it, whether they must write their instruction and what they are
 * told. One activity the AI always creates needs its instruction. With several, the admin says whether the teacher picks
 * one or decides on each.
 *
 * @module     local_coursegen/local/template/template_space_picker_form
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** The type a teacher can upload in place of the AI. */
const UPLOADABLE = 'resource';

/**
 * The selector of a part of the modal.
 *
 * @param {string} name
 * @returns {string}
 */
export const region = (name) => `[data-region="local_coursegen/template/space-picker-${name}"]`;

/**
 * The selected rows, in the order of the list.
 *
 * @param {HTMLElement} root The modal.
 * @returns {HTMLElement[]}
 */
export const selectedRows = (root) => [...root.querySelectorAll(region('option'))]
    .filter((row) => row.querySelector(region('toggle')).getAttribute('aria-checked') === 'true');

/**
 * Select or unselect a row: its box is checked and its panel opens or closes right under it.
 *
 * @param {HTMLElement} row
 * @param {boolean} selected
 */
export const setSelected = (row, selected) => {
    row.querySelector(region('toggle')).setAttribute('aria-checked', String(selected));
    row.classList.toggle('is-selected', selected);
    const config = row.closest(region('steps'))?.dataset.step === 'config';
    row.querySelector(region('panel')).hidden = !(selected && config);
};

/**
 * Put back the fields of a row as a new one has them: an activity taken out of the selection forgets what it said.
 *
 * @param {HTMLElement} row
 */
export const resetRow = (row) => {
    ['instruction', 'name', 'hint'].forEach((name) => {
        row.querySelector(region(name)).value = '';
    });
    [['mode', 'ai'], ['option-required', '1'], ['asks', 'optional']].forEach(([name, value]) => {
        const radio = row.querySelector(`${region(name)}[value="${value}"]`);
        if (radio) {
            radio.checked = true;
        }
    });
};

/**
 * Show one of the two steps of the modal: "list", where the admin selects the activities, or "config", where each
 * activity selected is a card with its settings, under the settings of the whole space. The values are kept.
 *
 * @param {HTMLElement} root The modal.
 * @param {string} step list or config.
 */
export const setStep = (root, step) => {
    const config = step === 'config';
    root.querySelector(region('steps')).dataset.step = config ? 'config' : 'list';
    root.querySelector(region('step-list')).hidden = config;
    root.querySelector(region('list-tools')).hidden = config;
    root.querySelector(region('step-config')).hidden = !config;
    root.querySelector(region('empty')).hidden = true;
    root.querySelectorAll(region('option')).forEach((row) => {
        const selected = row.classList.contains('is-selected');
        if (config) {
            row.hidden = !selected;
        }
        row.querySelector(region('panel')).hidden = !(selected && config);
        // In the step of the settings a card is not taken out by clicking its name: "Back" is the way.
        row.querySelector(region('toggle')).disabled = config;
        row.querySelector(region('info')).hidden = config;
        if (config) {
            row.querySelector(region('helptext')).hidden = true;
        }
    });
    root.querySelector('[data-action="back"]').hidden = !config;
    root.querySelector('[data-action="next"]').hidden = config;
    root.querySelector('[data-action="save"]').hidden = !config;
};

/**
 * The first field that keeps the space from being saved, or null: the instruction of an activity the AI always
 * creates, which it needs.
 *
 * @param {HTMLElement} root The modal.
 * @returns {HTMLElement|null}
 */
export const firstInvalid = (root) => {
    const row = selectedRows(root).find((entry) => rowMode(entry) === 'ai'
        && entry.querySelector(region('instruction')).value.trim() === '');
    return row ? row.querySelector(region('instruction')) : null;
};

/**
 * How a row is provided: "ai", "teacher_ai" (the teacher adds it, the AI writes it), and for a File "teacher" (the
 * teacher uploads it) or "choice" (the teacher decides: upload it or let the AI write it).
 *
 * @param {HTMLElement} row
 * @returns {string}
 */
const rowMode = (row) => {
    const mode = row.querySelector(`${region('mode')}:checked`)?.value || 'ai';
    if (mode === 'teacher' || mode === 'choice') {
        return row.dataset.modname === UPLOADABLE ? mode : 'ai';
    }
    return mode === 'teacher_ai' ? mode : 'ai';
};

/**
 * Whether a row is a File the teacher uploads.
 *
 * @param {HTMLElement} row
 * @returns {boolean}
 */
const rowUploads = (row) => rowMode(row) === 'teacher';

/**
 * How the teacher chooses among several activities: "one" (picks one) or "each" (decides on each).
 *
 * @param {HTMLElement} root The modal.
 * @returns {string}
 */
const selectionOf = (root) => (root.querySelector(`${region('selection')}:checked`)?.value === 'each' ? 'each' : 'one');

/**
 * The value of the checked radio of a row's group.
 *
 * @param {HTMLElement} row
 * @param {string} name The region of the radios.
 * @returns {string}
 */
const checkedOf = (row, name) => row.querySelector(`${region(name)}:checked`)?.value || '';

/**
 * Check the radio of a row's group with a value.
 *
 * @param {HTMLElement} element The row or the modal.
 * @param {string} name The region of the radios.
 * @param {string} value
 */
const checkValue = (element, name, value) => {
    const radio = element.querySelector(`${region(name)}[value="${value}"]`);
    if (radio) {
        radio.checked = true;
    }
};

/**
 * Show in each selected row its own fields. Where the teacher picks one of several, an activity of the AI is one they
 * pick ("teacher_ai"): "the AI creates it" alone is not offered there. Where the teacher takes part, the admin says
 * whether they must add it (alone, or where the teacher decides on each), whether they must write their instruction
 * (when the AI writes it) and what to tell them.
 *
 * @param {HTMLElement[]} rows The selected rows.
 * @param {Object} text The texts of the labels and placeholders.
 * @param {string} selection one or each.
 */
const shapePanels = (rows, text, selection) => {
    const one = rows.length === 1;
    const picksOne = !one && selection === 'one';
    rows.forEach((row) => {
        const ai = row.querySelector(`${region('mode')}[value="ai"]`);
        ai.closest('.form-check').hidden = picksOne;
        if (picksOne && ai.checked) {
            checkValue(row, 'mode', 'teacher_ai');
        }
        const mode = rowMode(row);
        const label = row.querySelector(region('label'));
        const field = row.querySelector(region('instruction'));
        // The AI alone: the instruction it uses. The teacher who uploads: what to upload. Otherwise the default the
        // teacher sees written in their field and may change.
        let kind = 'default';
        if (mode === 'teacher') {
            kind = 'teacher';
        } else if (mode === 'ai') {
            kind = 'single';
        }
        label.textContent = text[kind].label;
        // Only the help of the label shown: each one explains its own field.
        row.querySelectorAll(region('label-help')).forEach((help) => {
            help.hidden = help.dataset.kind !== kind;
        });
        field.placeholder = text[kind].placeholder;
        field.required = kind === 'single';
        row.querySelector(region('name-group')).hidden = mode === 'teacher';
        const involved = mode !== 'ai';
        row.querySelector(region('teacher-group')).hidden = !involved;
        row.querySelector(region('option-required-group')).hidden = picksOne;
        const writes = mode === 'teacher_ai' || mode === 'choice';
        row.querySelector(region('asks-group')).hidden = !writes;
        row.querySelector(region('hint-group')).hidden = !writes;
    });
};

/**
 * Bring the modal up to date with the selection: the panels, the summary, the requirement and Save.
 *
 * @param {HTMLElement} root The modal.
 * @param {Object} text {single, default, teacher: {label, placeholder}, summary: {none, ai, teacher, teacherai, choice,
 *     several, each}, badge: {one, many}}.
 */
export const refresh = (root, text) => {
    const rows = selectedRows(root);
    const selection = selectionOf(root);
    shapePanels(rows, text, selection);
    const mode = rows.length === 1 ? rowMode(rows[0]) : '';
    const summaries = {ai: text.summary.ai, teacher: text.summary.teacher, ['teacher_ai']: text.summary.teacherai,
        choice: text.summary.choice};
    let summary = text.summary.none;
    if (rows.length > 1) {
        summary = selection === 'each' ? text.summary.each : text.summary.several;
    } else if (rows.length === 1) {
        summary = summaries[mode];
    }
    root.querySelector(region('summary')).textContent = summary;
    const badge = root.querySelector(region('badge'));
    badge.hidden = rows.length === 0;
    badge.textContent = rows.length === 1 ? text.badge.one : text.badge.many.replace('{$a}', String(rows.length));
    root.querySelector(region('selection-group')).hidden = rows.length < 2;
    // The settings of the whole space, a card at the top of the step of the settings, with several activities.
    const config = root.querySelector(region('steps')).dataset.step === 'config';
    root.querySelector(region('space-card')).hidden = !config || rows.length < 2;
    // Where the teacher picks one of several, whether they must pick one; otherwise each activity says it.
    root.querySelector(region('required-group')).hidden = !(rows.length > 1 && selection === 'one');
    ['required-label', 'required-desc', 'optional-desc'].forEach((name) => {
        const element = root.querySelector(region(name));
        // Among several, a File the teacher uploads is the one the AI does not create: the line says so.
        const upload = rows.some(rowUploads) && element.dataset.choiceupload;
        element.textContent = upload || element.dataset.choice;
    });
    root.querySelector('[data-action="next"]').disabled = rows.length === 0;
    root.querySelector('[data-action="save"]').disabled = rows.length === 0;
};

/**
 * One selected row, as a space keeps it.
 *
 * @param {HTMLElement} row
 * @returns {Object} {modname, instruction, name, mode, required, teacherinstruction, teacherhint}
 */
const optionOf = (row) => {
    const mode = rowMode(row);
    const writes = mode === 'teacher_ai' || mode === 'choice';
    return {
        modname: row.dataset.modname,
        instruction: row.querySelector(region('instruction')).value.trim(),
        name: mode === 'teacher' ? '' : row.querySelector(region('name')).value.trim(),
        mode,
        required: mode !== 'ai' && checkedOf(row, 'option-required') === '1',
        teacherinstruction: writes && checkedOf(row, 'asks') === 'required' ? 'required' : 'optional',
        teacherhint: writes ? row.querySelector(region('hint')).value.trim() : '',
    };
};

/**
 * What a space keeps in its options: the list, or {selection: "each", options} where the teacher decides on each.
 *
 * @param {Object[]} options
 * @param {string} selection one or each.
 * @returns {Object[]|Object}
 */
export const storedOptions = (options, selection) => (selection === 'each' ? {selection, options} : options);

/**
 * The options and the selection a space keeps, from its JSON.
 *
 * @param {string} json
 * @returns {{options: Object[], selection: string}}
 */
export const parseStoredOptions = (json) => {
    try {
        const parsed = JSON.parse(json || '[]');
        if (Array.isArray(parsed)) {
            return {options: parsed, selection: 'one'};
        }
        const options = Array.isArray(parsed?.options) ? parsed.options : [];
        return {options, selection: parsed?.selection === 'each' ? 'each' : 'one'};
    } catch (e) {
        return {options: [], selection: 'one'};
    }
};

/**
 * What the modal says, in the shape the caller inserts.
 *
 * One activity the AI always creates is that activity ("single", mode ai); a File alone the teacher uploads is a space
 * of the earlier kind ("single", mode teacher). Anything else is a space of options ("several"): several activities,
 * or one where the teacher takes part. Its required flag is the space's where the teacher picks one, the activity's
 * when it is alone, and whether one of them is required where the teacher decides on each.
 *
 * @param {HTMLElement} root The modal.
 * @param {Object[]} items The chooser items.
 * @returns {Object} {kind: 'single', picked, choice} or {kind: 'several', options, selection, titles, icons, required}.
 */
export const readPicker = (root, items) => {
    const rows = selectedRows(root);
    const options = rows.map(optionOf);
    const itemOf = (modname) => items.find((item) => item.name === modname) || {title: modname, icon: ''};
    const item = itemOf(options[0].modname);
    const picked = {modname: options[0].modname, name: item.title, icon: item.icon};
    if (options.length === 1 && options[0].mode === 'ai') {
        const {name, instruction} = options[0];
        return {kind: 'single', picked, choice: {mode: 'ai', name, required: true, instruction}};
    }
    if (options.length === 1 && options[0].mode === 'teacher') {
        // The row of the space shows the type ("File"): no name of its own that would hide it.
        return {kind: 'single', picked, choice: {mode: 'teacher', required: options[0].required,
            instruction: options[0].instruction}};
    }
    const selection = options.length > 1 ? selectionOf(root) : 'one';
    let required = options.some((option) => option.required);
    if (options.length > 1 && selection === 'one') {
        required = root.querySelector(`${region('required')}:checked`)?.value === '1';
    }
    const titles = options.map((option) => itemOf(option.modname).title);
    const icons = options.map((option) => itemOf(option.modname).icon);
    return {kind: 'several', options, selection, titles, icons, required};
};

/**
 * Show the rows of the tab and the search, and say so when none is left.
 *
 * @param {HTMLElement} root The modal.
 * @param {string} tab all, activity or resource.
 * @param {string} query What the search says.
 */
export const filterRows = (root, tab, query) => {
    const needle = query.trim().toLocaleLowerCase();
    let shown = 0;
    root.querySelectorAll(region('option')).forEach((row) => {
        const inTab = tab === 'all' || row.dataset.kind === tab;
        const found = !needle || row.dataset.title.toLocaleLowerCase().includes(needle)
            || row.querySelector('.tpl-sp-desc').textContent.toLocaleLowerCase().includes(needle);
        row.hidden = !(inTab && found);
        shown += row.hidden ? 0 : 1;
    });
    root.querySelector(region('empty')).hidden = shown > 0;
};

/**
 * Put back what a space saved, to edit it: its activities selected, each with its fields, how the teacher chooses
 * and whether the space is required.
 *
 * @param {HTMLElement} root The modal.
 * @param {Object} preset {options: [{modname, instruction, name, mode, required, teacherinstruction, teacherhint}],
 *     selection, required}.
 */
export const applyPreset = (root, preset) => {
    const options = preset.options || [];
    options.forEach((option) => {
        const row = root.querySelector(`${region('option')}[data-modname="${option.modname}"]`);
        if (!row) {
            return;
        }
        setSelected(row, true);
        row.querySelector(region('instruction')).value = option.instruction || '';
        row.querySelector(region('name')).value = option.name || '';
        row.querySelector(region('hint')).value = option.teacherhint || '';
        checkValue(row, 'mode', ['teacher', 'choice', 'teacher_ai'].includes(option.mode) ? option.mode : 'ai');
        // Alone, the activity is required when its space is (a space of before keeps it there).
        const required = options.length === 1 ? preset.required !== false : !!option.required;
        checkValue(row, 'option-required', required ? '1' : '0');
        checkValue(row, 'asks', option.teacherinstruction === 'required' ? 'required' : 'optional');
    });
    checkValue(root, 'selection', preset.selection === 'each' ? 'each' : 'one');
    checkValue(root, 'required', preset.required === false ? '0' : '1');
};
