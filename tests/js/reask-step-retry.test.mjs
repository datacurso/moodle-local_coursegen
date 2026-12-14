// Every smaller retry of a run is shown: a part of an activity asked again reads on its row (template), card (free
// course) or status line (single activity), and a step of the run tried again reads under the phase (template) or on
// the status line (free course and single activity), with its wait counted down.
import {test, beforeEach, afterEach} from 'node:test';
import assert from 'node:assert/strict';

import {makeDocument, makeElement, settle} from './fake-dom.mjs';
import {state as indicator} from './stubs/feedback-progress.mjs';
import {applyEvent} from '../../amd/src/local/courseai/template/generation_events.js';
import {forgetRowStatuses} from '../../amd/src/local/courseai/template/row_status.js';
import {clearRowLabels, rowLabelOf} from '../../amd/src/local/courseai/template/row_labels.js';
import {resetStatus} from '../../amd/src/local/courseai/template/generation_status.js';
import {
    clearActivityLabel, handleActivityReask, handleActivityRetry, handleStepRetry, stopStepRetry,
} from '../../amd/src/local/courseai/stream/handlers-retry.js';
import {renderGenerationTracker} from '../../amd/src/local/courseai/stream/tracker-renderer.js';
import {showRetryEvent, stopRetry} from '../../amd/src/local/activityai/stream-retry.js';
import {
    isReaskEvent, isStepRetryEvent, reaskWording, stepNameKey, stepRetryWording,
} from '../../amd/src/local/courseai/stream/retry-steps.js';

const REASK_CHAPTER = 'local_coursegen:courseai_activity_reask_chapter_number:';
const STEP_RETRYING = 'local_coursegen:courseai_step_retrying:';
const STEP_RETRYING_NOW = 'local_coursegen:courseai_step_retrying_now:';
const ROW_LABEL = '[data-region="local_coursegen/template/row-generation-label"]';
const CARD_LABEL = '[data-region="local_coursegen/stream/row-generation-label"]';
const noop = () => undefined;

// Children found by their data-region, as the page finds a label.
const findByRegion = (element) => (selector) => element.children
    .find((child) => selector === `[data-region="${child.attrs['data-region']}"]`) || null;

beforeEach(() => {
    globalThis.document = makeDocument();
    indicator.shown = false;
    indicator.text = '';
});

afterEach(() => {
    clearRowLabels();
    resetStatus();
    stopStepRetry();
    stopRetry();
});

// A template run with two rows, each with the region where its label goes.
const templateRows = () => {
    const rows = new Map(['a', 'b'].map((uid) => [uid, makeElement(uid)]));
    const regions = new Map(['a', 'b'].map((uid) => {
        const region = makeElement('');
        region.dataset.noticeUid = uid;
        region.querySelector = findByRegion(region);
        return [uid, region];
    }));
    forgetRowStatuses();
    clearRowLabels();
    document.querySelector = (selector) => rows.get(/"(.+)"/.exec(selector)?.[1]) || null;
    document.querySelectorAll = (selector) => (selector.includes('generation-notices') ? [...regions.values()]
        : [...rows.values()]);
    const progress = {total: 2, done: 0};
    applyEvent({type: 'activity_progress_init', total: 2}, progress, noop);
    applyEvent({type: 'activity_progress_start', uid: 'a', name: 'A'}, progress, noop);
    applyEvent({type: 'activity_progress_start', uid: 'b', name: 'B'}, progress, noop);
    return {rows, regions, progress};
};

// A free course with two tracked activities and their cards.
const freeCourse = () => {
    const cards = new Map([['x', makeElement('x')], ['y', makeElement('y')]]);
    cards.forEach((card) => {
        card.querySelector = findByRegion(card);
    });
    const root = makeElement('prvSections');
    root.querySelector = (selector) => cards.get(/"(.+)"/.exec(selector)?.[1]) || null;
    document.getElementById = (id) => (id === 'prvSections' ? root : makeElement(id));
    const state = {
        generationTracker: {flat: [{id: 'x', status: 'in_progress'}, {id: 'y', status: 'in_progress'}], currentIndex: 0},
    };
    return {cards, state, ctx: {state, texts: {}, renderTracker: () => renderGenerationTracker(state)}};
};

// A single activity run and its status line.
const activityRun = () => {
    const run = {status: 'Generating'};
    const stateManager = {state: {runs: new Map([[3, run]])}, setReadOnly: noop};
    return {run, stateManager};
};

test('wording: a part asked again names it with its number, or without one, and an unknown part reads generic', () => {
    assert.deepEqual(reaskWording({part: 'chapter', number: 2, attempt: 2, of: 2}),
        {key: 'courseai_activity_reask_chapter_number', param: {attempt: 2, of: 2, number: 2}});
    assert.deepEqual(reaskWording({part: 'rubric', number: null, attempt: 1, of: 2}),
        {key: 'courseai_activity_reask_rubric', param: {attempt: 1, of: 2}});
    assert.equal(reaskWording({part: 'something_new', number: 4}).key, 'courseai_activity_reask_other_number');
    assert.equal(reaskWording({part: undefined}).key, 'courseai_activity_reask_other');
    assert.ok(isReaskEvent({type: 'activity_reask'}));
    assert.ok(!isReaskEvent({type: 'activity_retry'}));
});

test('wording: a step tried again is named by its key, an unknown step reads generic, and the wait is dropped at 0', () => {
    assert.equal(stepNameKey({step: 'section_summaries'}), 'courseai_step_retry_name_section_summaries');
    assert.equal(stepNameKey({step: 'not_a_step'}), 'courseai_step_retry_name_other');
    assert.deepEqual(stepRetryWording({attempt: 2, of: 3}, 10, 'the course plan'),
        {key: 'courseai_step_retrying', param: {attempt: 2, of: 3, step: 'the course plan', seconds: 10}});
    assert.deepEqual(stepRetryWording({attempt: 2, of: 3}, 0, 'the course plan'),
        {key: 'courseai_step_retrying_now', param: {attempt: 2, of: 3, step: 'the course plan'}});
    assert.ok(isStepRetryEvent({type: 'step_retry'}));
    assert.ok(!isStepRetryEvent(null));
});

test('template: a part asked again reads on its row, each row its own, and leaves once the activity is made', async() => {
    const {rows, regions, progress} = templateRows();
    applyEvent({type: 'activity_reask', uid: 'a', part: 'chapter', number: 2, attempt: 2, of: 2}, progress, noop);
    applyEvent({type: 'activity_retry', uid: 'b', attempt: 1, of: 10, seconds: 10}, progress, noop);
    await settle();

    assert.equal(rows.get('a').className, 'cg-gen-retrying');
    assert.equal(rowLabelOf('a').kind, 'reask');
    const label = regions.get('a').querySelector(ROW_LABEL);
    assert.ok(label.textContent.startsWith(REASK_CHAPTER), label.textContent);
    assert.equal(label.className, 'cg-gen-row-label is-reask');
    assert.equal(rowLabelOf('b').kind, 'retrying', 'another row keeps its own label');

    applyEvent({type: 'activity_progress_done', uid: 'a', name: 'A'}, progress, noop);
    assert.equal(rowLabelOf('a'), null);
    assert.equal(regions.get('a').querySelector(ROW_LABEL), null);
});

test('template: a step tried again reads under the phase with its wait, and leaves when the run moves on', async() => {
    applyEvent({type: 'step_retry', step: 'plan', attempt: 2, of: 3, seconds: 10}, {}, noop);
    await settle();
    const notice = document.getElementById('cgGenNotice');
    assert.ok(notice.textContent.startsWith(STEP_RETRYING) && !notice.textContent.startsWith(STEP_RETRYING_NOW),
        notice.textContent);
    assert.equal(notice.hidden, false);

    applyEvent({type: 'step_retry', step: 'style', attempt: 1, of: 1, seconds: 0}, {}, noop);
    await settle();
    assert.ok(notice.textContent.startsWith(STEP_RETRYING_NOW), 'asked again at once: no seconds');

    applyEvent({type: 'template_stage', stage: 'activities'}, {}, noop);
    await settle();
    assert.equal(notice.hidden, true);
    assert.equal(notice.textContent, '');
});

test('free course: a part asked again reads on its card and leaves when the card starts again', async() => {
    const {cards, state, ctx} = freeCourse();
    await handleActivityReask({type: 'activity_reask', index: 0, part: 'chapter', number: 2, attempt: 2, of: 2}, ctx);
    handleActivityRetry({type: 'activity_retry', index: 1, attempt: 1, of: 10, seconds: 5}, ctx);
    await settle();

    assert.equal(state.generationTracker.flat[0].status, 'retrying');
    const label = cards.get('x').querySelector(CARD_LABEL);
    assert.ok(label.textContent.startsWith(REASK_CHAPTER), label.textContent);
    assert.equal(label.className, 'cg-gen-row-label is-reask');
    assert.ok(cards.get('y').querySelector(CARD_LABEL), 'the other card keeps its own label');

    clearActivityLabel(state, 0);
    clearActivityLabel(state, 1);
    assert.equal(state.generationTracker.flat[0].label, null);
});

test('free course: a step tried again reads on the status line with its wait, until it is stopped', async() => {
    const {ctx} = freeCourse();
    handleStepRetry({type: 'step_retry', step: 'section_names', attempt: 1, of: 3, seconds: 20}, ctx);
    await settle();
    assert.equal(indicator.shown, true);
    assert.ok(indicator.text.startsWith(STEP_RETRYING), indicator.text);

    stopStepRetry();
    indicator.text = 'Next';
    await settle();
    assert.equal(indicator.text, 'Next', 'a stopped countdown writes nothing more');
});

test('free course: once the run moves on, the step tried again leaves the status line for the working text', async() => {
    const {ctx} = freeCourse();
    ctx.texts = {courseai_log_ai_working: 'Working'};
    handleStepRetry({type: 'step_retry', step: 'other', attempt: 2, of: 11, seconds: 10}, ctx);
    await settle();
    assert.ok(indicator.text.startsWith(STEP_RETRYING), indicator.text);

    // The next event of any other kind stops the countdown before it is handled (routeEvent of stream/handlers.js).
    stopStepRetry();
    await settle();
    assert.equal(indicator.text, 'Working', 'the frozen countdown is not left on the status line');

    stopStepRetry();
    indicator.text = 'Next';
    await settle();
    assert.equal(indicator.text, 'Next', 'with no step tried again, stopping writes nothing');
});

test('activity mode: a part asked again and a step tried again read on the status line of the run', async() => {
    const {run, stateManager} = activityRun();
    assert.ok(showRetryEvent(stateManager, 3, {type: 'activity_reask', part: 'question', number: 4, attempt: 1, of: 2}));
    await settle();
    assert.ok(run.status.startsWith('local_coursegen:courseai_activity_reask_question_number:'), run.status);

    assert.ok(showRetryEvent(stateManager, 3, {type: 'step_retry', step: 'language', attempt: 2, of: 2, seconds: 0}));
    await settle();
    assert.ok(run.status.startsWith(STEP_RETRYING_NOW), run.status);

    assert.ok(!showRetryEvent(stateManager, 3, {type: 'token', text: 'x'}), 'other events are not retries');
});

test('activity mode: a part asked again is not written once the next event stopped it', async() => {
    const {run, stateManager} = activityRun();
    showRetryEvent(stateManager, 3, {type: 'activity_reask', part: 'page', number: null, attempt: 1, of: 2});
    stopRetry();
    run.status = 'Generating content';
    await settle();
    assert.equal(run.status, 'Generating content');
});
