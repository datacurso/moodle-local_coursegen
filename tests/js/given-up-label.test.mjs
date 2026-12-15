// An activity given up on after its retries reads "not generated" on its row (template) or card (free course) at the
// very moment the service says so, without waiting for any later step: the run fails right after and nothing may
// leave the last retry frozen on the screen.
import {test, beforeEach, afterEach} from 'node:test';
import assert from 'node:assert/strict';

import {makeDocument, makeElement, settle} from './fake-dom.mjs';
import {applyEvent} from '../../amd/src/local/courseai/template/generation_events.js';
import {forgetRowStatuses} from '../../amd/src/local/courseai/template/row_status.js';
import {clearRowLabels, rowLabelOf} from '../../amd/src/local/courseai/template/row_labels.js';
import {
    clearActivityLabel, handleActivityProgressFailed, handleActivityRetry,
} from '../../amd/src/local/courseai/stream/handlers-retry.js';
import {renderGenerationTracker} from '../../amd/src/local/courseai/stream/tracker-renderer.js';
import {forgetNotGeneratedText} from '../../amd/src/local/courseai/stream/retry-countdown.js';
import {showNotices} from '../../amd/src/local/courseai/template/generation_notices.js';

const NOT_GENERATED = 'local_coursegen:courseai_activity_not_generated:undefined';
const ROW_LABEL = '[data-region="local_coursegen/template/row-generation-label"]';
const CARD_LABEL = '[data-region="local_coursegen/stream/row-generation-label"]';
const noop = () => undefined;

const findByRegion = (element) => (selector) => element.children
    .find((child) => selector === `[data-region="${child.attrs['data-region']}"]`) || null;

beforeEach(() => {
    globalThis.document = makeDocument();
    forgetNotGeneratedText();
});

afterEach(() => {
    clearRowLabels();
});

// A template run with one row 'a', being written.
const templateRow = () => {
    const row = makeElement('a');
    const region = makeElement('');
    region.dataset.noticeUid = 'a';
    region.querySelector = findByRegion(region);
    forgetRowStatuses();
    clearRowLabels();
    document.querySelector = () => row;
    document.querySelectorAll = (selector) => (selector.includes('generation-notices') ? [region] : [row]);
    const progress = {total: 1, done: 0};
    applyEvent({type: 'activity_progress_init', total: 1}, progress, noop);
    applyEvent({type: 'activity_progress_start', uid: 'a', name: 'A'}, progress, noop);
    return {row, region, progress};
};

// A free course with one tracked activity and its card.
const freeCard = () => {
    const card = makeElement('x');
    card.querySelector = findByRegion(card);
    const root = makeElement('prvSections');
    root.querySelector = () => card;
    document.getElementById = (id) => (id === 'prvSections' ? root : makeElement(id));
    const state = {generationTracker: {flat: [{id: 'x', status: 'in_progress'}], currentIndex: 0}};
    return {card, state, ctx: {state, renderTracker: () => renderGenerationTracker(state)}};
};

test('template: the row reads not generated as soon as the activity is given up, its retry no longer shown', async() => {
    const {region, progress} = templateRow();
    applyEvent({type: 'activity_retry', uid: 'a', attempt: 10, of: 10, seconds: 120}, progress, noop);
    await settle();

    applyEvent({type: 'activity_progress_failed', uid: 'a', name: 'A', code: 'invalid_answer'}, progress, noop);

    const label = region.querySelector(ROW_LABEL);
    assert.equal(label.textContent, NOT_GENERATED, 'not generated at once, not the frozen retry');
    assert.equal(label.className, 'cg-gen-row-label is-failed');
    assert.equal(rowLabelOf('a').kind, 'failed');
    assert.equal(region.children.length, 1, 'one label on the row');
});

test('template: a row given up on with no retry before takes the frozen label away until it reads not generated',
    async() => {
        const {region, progress} = templateRow();
        applyEvent({type: 'activity_reask', uid: 'a', part: 'page', number: 1, attempt: 2, of: 2}, progress, noop);
        await settle();
        forgetNotGeneratedText();

        applyEvent({type: 'activity_progress_failed', uid: 'a', name: 'A'}, progress, noop);
        assert.equal(region.querySelector(ROW_LABEL), null, 'the sentence of the part asked again is not left on the row');

        await settle();
        assert.equal(region.querySelector(ROW_LABEL).textContent, NOT_GENERATED);
    });

test('free course: the card reads not generated as soon as the activity is given up', async() => {
    const {card, state, ctx} = freeCard();
    handleActivityRetry({type: 'activity_retry', index: 0, attempt: 10, of: 10, seconds: 120}, ctx);
    await settle();

    handleActivityProgressFailed({type: 'activity_progress_failed', index: 0, name: 'Closing summary'}, ctx);

    assert.equal(state.generationTracker.flat[0].status, 'failed');
    assert.equal(card.querySelector(CARD_LABEL).textContent, NOT_GENERATED, 'not generated at once, not an empty card');
    assert.equal(card.className, 'cg-gen-failed');
    clearActivityLabel(state, 0);
});

test('free course: a card given up on before any retry still reads not generated once the sentence is known',
    async() => {
        const {card, ctx} = freeCard();
        await handleActivityProgressFailed({type: 'activity_progress_failed', index: 0}, ctx);
        assert.equal(card.querySelector(CARD_LABEL).textContent, NOT_GENERATED);
    });

test('template: a row set aside keeps «Se omitirá» when the review draws the notices of the rows again', async() => {
    const {region, progress} = templateRow();
    applyEvent({type: 'activity_progress_failed', uid: 'a', name: 'A'}, progress, noop);
    applyEvent({type: 'activity_skipped', uid: 'a', name: 'A', reason: 'not_generated'}, progress, noop);
    await settle();
    assert.match(region.querySelector(ROW_LABEL).textContent, /courseai_activity_skipped/);

    await showNotices([{uid: 'b', warnings: []}]);

    const label = region.querySelector(ROW_LABEL);
    assert.ok(label, 'the label is still on the row after the review');
    assert.match(label.textContent, /courseai_activity_skipped/);
    assert.equal(label.className, 'cg-gen-row-label is-skipped');
});

test('template: a row set aside keeps «Se omitirá» when the pass that goes on without it starts', async() => {
    const {region, progress} = templateRow();
    applyEvent({type: 'activity_progress_failed', uid: 'a', name: 'A'}, progress, noop);
    applyEvent({type: 'activity_skipped', uid: 'a', name: 'A', reason: 'not_generated'}, progress, noop);
    await settle();

    // The stream that goes on starts a new pass over the activities left: the row set aside is not one of them.
    applyEvent({type: 'activity_progress_init', total: 0}, progress, noop);

    assert.equal(rowLabelOf('a')?.kind, 'skipped');
    assert.match(region.querySelector(ROW_LABEL).textContent, /courseai_activity_skipped/);
});

test('template: the review labels every row set aside «Se omitirá», from its skipped_activities', async() => {
    const {region, progress} = templateRow();
    clearRowLabels();

    applyEvent({type: 'review_needed', generated_activities: [], skipped_activities: [{uid: 'a', name: 'A'}]},
        progress, noop);
    await settle();

    assert.equal(rowLabelOf('a')?.kind, 'skipped');
    assert.match(region.querySelector(ROW_LABEL).textContent, /courseai_activity_skipped/);
});

test('template: an activity set aside and then started again loses «Se omitirá»', async() => {
    const {region, progress} = templateRow();
    applyEvent({type: 'activity_skipped', uid: 'a', name: 'A', reason: 'not_generated'}, progress, noop);
    await settle();

    applyEvent({type: 'activity_progress_init', total: 1}, progress, noop);
    applyEvent({type: 'activity_progress_start', uid: 'a', name: 'A'}, progress, noop);

    assert.equal(rowLabelOf('a'), null);
    assert.equal(region.querySelector(ROW_LABEL), null);
});
