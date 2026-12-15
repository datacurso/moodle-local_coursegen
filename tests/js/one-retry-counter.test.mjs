// An activity has one attempt counter, «intento N de 10», the one of its retries. A part of it asked again is told as a
// detail of the attempt it happens in, never with a second counter: «Reintentando (intento 4 de 10) · corrigiendo la
// pregunta 3…», or «Corrigiendo la pregunta 3…» before any retry. Its row (or card, or status line) and its entry in
// the thread say the same.
import {test, beforeEach, afterEach} from 'node:test';
import assert from 'node:assert/strict';

import {makeDocument, makeElement, settle} from './fake-dom.mjs';
import {requested} from './stubs/core-str.mjs';
import {turns} from './stubs/log.mjs';
import {applyEvent} from '../../amd/src/local/courseai/template/generation_events.js';
import {forgetRowStatuses} from '../../amd/src/local/courseai/template/row_status.js';
import {clearRowLabels} from '../../amd/src/local/courseai/template/row_labels.js';
import {forgetActivityNotes} from '../../amd/src/local/courseai/template/activity_notes.js';
import {resetStatus} from '../../amd/src/local/courseai/template/generation_status.js';
import {
    clearActivityLabel, handleActivityReask, handleActivityRetry,
} from '../../amd/src/local/courseai/stream/handlers-retry.js';
import {renderGenerationTracker} from '../../amd/src/local/courseai/stream/tracker-renderer.js';
import {showRetryEvent, stopRetry, ACTIVITY_RETRY_KEY} from '../../amd/src/local/activityai/stream-retry.js';
import {reaskWording} from '../../amd/src/local/courseai/stream/retry-steps.js';

const FIXING = 'local_coursegen:courseai_activity_fixing:';
const RETRYING_FIXING = 'local_coursegen:courseai_activity_retrying_fixing:';
const ROW_LABEL = '[data-region="local_coursegen/template/row-generation-label"]';
const CARD_LABEL = '[data-region="local_coursegen/stream/row-generation-label"]';
const noop = () => undefined;

const findByRegion = (element) => (selector) => element.children
    .find((child) => selector === `[data-region="${child.attrs['data-region']}"]`) || null;

/** The values the last sentence with this key was worded with. */
const argsOf = (key) => [...requested].reverse().find((request) => request.key === key)?.args;

beforeEach(() => {
    globalThis.document = makeDocument();
    globalThis.window = {requestAnimationFrame: (fn) => fn(), setTimeout, clearTimeout};
    requested.length = 0;
    turns.length = 0;
});

afterEach(() => {
    clearRowLabels();
    forgetActivityNotes();
    resetStatus();
    stopRetry();
});

test('wording: before any retry a part asked again has no counter; during a retry it carries only that retry', () => {
    assert.deepEqual(reaskWording({part: 'question', number: 3, attempt: 2, of: 2}),
        {key: 'courseai_activity_fixing', param: {}, part: {key: 'courseai_activity_part_question_number', param: 3}});
    assert.deepEqual(reaskWording({part: 'question', number: 3, attempt: 2, of: 2}, {attempt: 4, of: 10}),
        {key: 'courseai_activity_retrying_fixing', param: {attempt: 4, of: 10},
            part: {key: 'courseai_activity_part_question_number', param: 3}});
    assert.equal(reaskWording({part: 'other', number: null}).part.key, 'courseai_activity_part_other');
    assert.equal(reaskWording({part: 'unknown'}).part.key, 'courseai_activity_part_other');
});

test('template: the row and the thread entry tell the re-ask inside «intento 4 de 10», with no second counter', async() => {
    const rows = new Map([['a', makeElement('a')]]);
    const region = makeElement('');
    region.dataset.noticeUid = 'a';
    region.querySelector = findByRegion(region);
    forgetRowStatuses();
    clearRowLabels();
    document.querySelector = (selector) => rows.get(/"(.+)"/.exec(selector)?.[1]) || null;
    document.querySelectorAll = (selector) => (selector.includes('generation-notices') ? [region] : [...rows.values()]);
    const progress = {total: 1, done: 0};
    applyEvent({type: 'activity_progress_init', total: 1}, progress, noop);
    applyEvent({type: 'activity_progress_start', uid: 'a', name: 'Parcial I'}, progress, noop);

    applyEvent({type: 'activity_reask', uid: 'a', name: 'Parcial I', part: 'question', number: 3, attempt: 2, of: 2},
        progress, noop);
    await settle();
    assert.ok(region.querySelector(ROW_LABEL).textContent.startsWith(FIXING), 'first attempt: no counter at all');
    assert.equal(argsOf('courseai_activity_part_question_number'), 3);
    assert.equal(turns.filter((turn) => turn.note).length, 0, 'no thread entry before any retry');

    applyEvent({type: 'activity_retry', uid: 'a', name: 'Parcial I', attempt: 4, of: 10, seconds: 0,
        code: 'invalid_answer'}, progress, noop);
    await settle();
    applyEvent({type: 'activity_reask', uid: 'a', name: 'Parcial I', part: 'question', number: 3, attempt: 2, of: 2},
        progress, noop);
    await settle();

    assert.ok(region.querySelector(ROW_LABEL).textContent.startsWith(RETRYING_FIXING),
        region.querySelector(ROW_LABEL).textContent);
    assert.deepEqual(argsOf('courseai_activity_retrying_fixing').attempt, 4);
    assert.deepEqual(argsOf('courseai_activity_retrying_fixing').of, 10);
    const notes = turns.filter((turn) => turn.note);
    assert.equal(notes.length, 1, 'one entry per activity');
    const entry = argsOf('courseai_template_activity_retrying');
    assert.equal(entry.status, region.querySelector(ROW_LABEL).textContent, 'the entry says what the row says');
    assert.equal(entry.title, 'Parcial I');
});

test('free course: the card tells the re-ask inside the retry of its activity, with no second counter', async() => {
    const card = makeElement('x');
    card.querySelector = findByRegion(card);
    const root = makeElement('prvSections');
    root.querySelector = (selector) => (selector.includes('"x"') ? card : null);
    document.getElementById = (id) => (id === 'prvSections' ? root : makeElement(id));
    const state = {generationTracker: {flat: [{id: 'x', status: 'in_progress'}], currentIndex: 0}};
    const ctx = {state, texts: {}, renderTracker: () => renderGenerationTracker(state)};

    await handleActivityReask({type: 'activity_reask', index: 0, part: 'chapter', number: 2, attempt: 2, of: 2}, ctx);
    assert.ok(card.querySelector(CARD_LABEL).textContent.startsWith(FIXING), 'first attempt: no counter');

    handleActivityRetry({type: 'activity_retry', index: 0, attempt: 4, of: 10, seconds: 0}, ctx);
    await settle();
    await handleActivityReask({type: 'activity_reask', index: 0, part: 'chapter', number: 2, attempt: 2, of: 2}, ctx);
    assert.ok(card.querySelector(CARD_LABEL).textContent.startsWith(RETRYING_FIXING),
        card.querySelector(CARD_LABEL).textContent);
    assert.equal(argsOf('courseai_activity_retrying_fixing').attempt, 4);

    clearActivityLabel(state, 0);
    await handleActivityReask({type: 'activity_reask', index: 0, part: 'chapter', number: 2, attempt: 2, of: 2}, ctx);
    assert.ok(card.querySelector(CARD_LABEL).textContent.startsWith(FIXING), 'started again: its retries are forgotten');
});

test('activity mode: the status line tells the re-ask inside the retry, on the same line as the retry', async() => {
    const run = {status: 'Generating', statuskey: ''};
    const stateManager = {state: {runs: new Map([[3, run]])}, setReadOnly: noop};

    showRetryEvent(stateManager, 3, {type: 'activity_reask', part: 'question', number: 3, attempt: 2, of: 2});
    await settle();
    assert.ok(run.status.startsWith(FIXING), run.status);

    showRetryEvent(stateManager, 3, {type: 'activity_retry', attempt: 4, of: 10, seconds: 0});
    await settle();
    showRetryEvent(stateManager, 3, {type: 'activity_reask', part: 'question', number: 3, attempt: 2, of: 2});
    await settle();
    assert.ok(run.status.startsWith(RETRYING_FIXING), run.status);
    assert.equal(argsOf('courseai_activity_retrying_fixing').attempt, 4);
    assert.equal(run.statuskey, ACTIVITY_RETRY_KEY, 'one line for the attempt, changed in place');
});

// A wait the AI service asks for inside an activity has no counter of its own either: it is a detail of the attempt.
const WAITING = 'local_coursegen:courseai_activity_waiting:';
const RETRYING_WAITING = 'local_coursegen:courseai_activity_retrying_waiting:';

test('template: a wait of the AI service reads inside «intento 4 de 10» on the row and in the thread entry', async() => {
    const rows = new Map([['a', makeElement('a')]]);
    const region = makeElement('');
    region.dataset.noticeUid = 'a';
    region.querySelector = findByRegion(region);
    forgetRowStatuses();
    clearRowLabels();
    document.querySelector = (selector) => rows.get(/"(.+)"/.exec(selector)?.[1]) || null;
    document.querySelectorAll = (selector) => (selector.includes('generation-notices') ? [region] : [...rows.values()]);
    const progress = {total: 1, done: 0};
    applyEvent({type: 'activity_progress_init', total: 1}, progress, noop);
    applyEvent({type: 'activity_progress_start', uid: 'a', name: 'Parcial I'}, progress, noop);

    applyEvent({type: 'activity_retry_wait', uid: 'a', name: 'Parcial I', attempt: 2, of: 3, seconds: 5}, progress, noop);
    await settle();
    assert.ok(region.querySelector(ROW_LABEL).textContent.startsWith(WAITING), region.querySelector(ROW_LABEL).textContent);
    assert.equal(argsOf('courseai_activity_waiting').seconds, 5);
    assert.equal(argsOf('courseai_activity_waiting').attempt, undefined, 'no counter of the wait itself');
    assert.equal(turns.filter((turn) => turn.note).length, 0, 'no thread entry before any retry');

    applyEvent({type: 'activity_retry', uid: 'a', name: 'Parcial I', attempt: 4, of: 10, seconds: 0,
        code: 'invalid_answer'}, progress, noop);
    await settle();
    applyEvent({type: 'activity_retry_wait', uid: 'a', name: 'Parcial I', attempt: 2, of: 3, seconds: 5}, progress, noop);
    await settle();
    const row = region.querySelector(ROW_LABEL).textContent;
    assert.ok(row.startsWith(RETRYING_WAITING), row);
    assert.deepEqual(argsOf('courseai_activity_retrying_waiting'), {attempt: 4, of: 10, seconds: 5});
    assert.equal(turns.filter((turn) => turn.note).length, 1, 'one entry per activity');
    assert.equal(argsOf('courseai_template_activity_retrying').status, row, 'the entry says what the row says');
});

test('free course: a wait of the AI service reads on the card inside the retry, with its countdown', async() => {
    const card = makeElement('x');
    card.querySelector = findByRegion(card);
    const root = makeElement('prvSections');
    root.querySelector = (selector) => (selector.includes('"x"') ? card : null);
    document.getElementById = (id) => (id === 'prvSections' ? root : makeElement(id));
    const state = {generationTracker: {flat: [{id: 'x', status: 'in_progress'}], currentIndex: 0}};
    const ctx = {state, texts: {}, renderTracker: () => renderGenerationTracker(state)};

    handleActivityRetry({type: 'activity_retry_wait', index: 0, attempt: 2, of: 3, seconds: 5}, ctx);
    await settle();
    assert.ok(card.querySelector(CARD_LABEL).textContent.startsWith(WAITING), card.querySelector(CARD_LABEL).textContent);

    handleActivityRetry({type: 'activity_retry', index: 0, attempt: 4, of: 10, seconds: 0}, ctx);
    await settle();
    handleActivityRetry({type: 'activity_retry_wait', index: 0, attempt: 2, of: 3, seconds: 5}, ctx);
    await settle();
    assert.ok(card.querySelector(CARD_LABEL).textContent.startsWith(RETRYING_WAITING),
        card.querySelector(CARD_LABEL).textContent);
    assert.deepEqual(argsOf('courseai_activity_retrying_waiting'), {attempt: 4, of: 10, seconds: 5});
    clearActivityLabel(state, 0);
});

test('activity mode: a wait of the AI service reads inside the retry, on the line of the retries', async() => {
    const run = {status: 'Generating', statuskey: ''};
    const stateManager = {state: {runs: new Map([[4, run]])}, setReadOnly: noop};

    showRetryEvent(stateManager, 4, {type: 'activity_retry_wait', attempt: 2, of: 3, seconds: 5});
    await settle();
    assert.ok(run.status.startsWith(WAITING), run.status);

    showRetryEvent(stateManager, 4, {type: 'activity_retry', attempt: 4, of: 10, seconds: 0});
    await settle();
    showRetryEvent(stateManager, 4, {type: 'activity_retry_wait', attempt: 2, of: 3, seconds: 5});
    await settle();
    assert.ok(run.status.startsWith(RETRYING_WAITING), run.status);
    assert.deepEqual(argsOf('courseai_activity_retrying_waiting'), {attempt: 4, of: 10, seconds: 5});
    assert.equal(run.statuskey, ACTIVITY_RETRY_KEY);
});
