// An activity the service tries again shows it on its card (free course) or status line (single activity), with its
// attempt and the wait counted down, and one it gave up on reads "not generated" instead of done.
import {test, beforeEach, afterEach} from 'node:test';
import assert from 'node:assert/strict';

import {makeDocument, makeElement, settle} from './fake-dom.mjs';
import {
    clearActivityLabel, handleActivityProgressFailed, handleActivityRetry,
} from '../../amd/src/local/courseai/stream/handlers-retry.js';
import {renderGenerationTracker} from '../../amd/src/local/courseai/stream/tracker-renderer.js';
import {markAllTrackerActivitiesDone} from '../../amd/src/local/courseai/stream/tracker.js';
import {showRetry, stopRetry} from '../../amd/src/local/activityai/stream-retry.js';

const RETRYING = 'local_coursegen:courseai_activity_retrying:';
const NOT_GENERATED = 'local_coursegen:courseai_activity_not_generated:undefined';

beforeEach(() => {
    globalThis.document = makeDocument();
});

afterEach(() => {
    stopRetry();
});

// A free course: a tracker of two activities and the cards of the plan.
const freeContext = () => {
    const cards = new Map([['x', makeElement('x')], ['y', makeElement('y')]]);
    for (const card of cards.values()) {
        card.querySelector = (selector) => card.children
            .find((child) => selector === `[data-region="${child.attrs['data-region']}"]`) || null;
    }
    const root = makeElement('prvSections');
    root.querySelector = (selector) => cards.get(/"(.+)"/.exec(selector)?.[1]) || null;
    document.getElementById = (id) => (id === 'prvSections' ? root : makeElement(id));
    const state = {
        activityProgressDone: 0,
        generationTracker: {flat: [{id: 'x', status: 'in_progress'}, {id: 'y', status: 'in_progress'}], currentIndex: 0},
    };
    const ctx = {state, renderTracker: () => renderGenerationTracker(state)};
    return {cards, state, ctx};
};

const cardLabel = (card) => card.querySelector('[data-region="local_coursegen/stream/row-generation-label"]');

test('free course: an activity tried again shows retrying on its card with its attempt and wait', async() => {
    const {cards, state, ctx} = freeContext();
    handleActivityRetry({type: 'activity_retry', index: 0, attempt: 2, of: 10, seconds: 20}, ctx);
    handleActivityRetry({type: 'activity_retry_wait', index: 1, attempt: 1, of: 10, seconds: 5}, ctx);
    await settle();

    assert.equal(state.generationTracker.flat[0].status, 'retrying');
    assert.equal(cards.get('x').className, 'cg-gen-retrying');
    assert.ok(cardLabel(cards.get('x')).textContent.startsWith(RETRYING));
    assert.ok(cardLabel(cards.get('y')).textContent.startsWith('local_coursegen:courseai_activity_waiting:'),
        'each card has its own label; a wait has no counter of its own');
    clearActivityLabel(state, 0);
    clearActivityLabel(state, 1);
});

test('free course: an activity given up on reads not generated, is not done and is not counted', async() => {
    const {cards, state, ctx} = freeContext();
    handleActivityRetry({type: 'activity_retry', index: 0, attempt: 10, of: 10, seconds: 60}, ctx);
    await handleActivityProgressFailed({type: 'activity_progress_failed', index: 0}, ctx);

    assert.equal(state.generationTracker.flat[0].status, 'failed');
    assert.equal(state.activityProgressDone, 0);
    assert.equal(cards.get('x').className, 'cg-gen-failed');
    assert.equal(cardLabel(cards.get('x')).textContent, NOT_GENERATED);

    // The run fails: the others are closed as before, the one not generated keeps saying so.
    markAllTrackerActivitiesDone(state, ctx.renderTracker);
    assert.equal(state.generationTracker.flat[0].status, 'failed');
    assert.equal(state.generationTracker.flat[1].status, 'done');
    assert.equal(cardLabel(cards.get('x')).textContent, NOT_GENERATED);
});

test('free course: a card started again loses its label', async() => {
    const {cards, state, ctx} = freeContext();
    await handleActivityProgressFailed({type: 'activity_progress_failed', index: 0}, ctx);
    clearActivityLabel(state, 0);
    state.generationTracker.flat[0].status = 'in_progress';
    ctx.renderTracker();

    assert.equal(cardLabel(cards.get('x')), null);
    assert.equal(cards.get('x').className, 'cg-gen-active');
});

test('activity mode: a retry writes its attempt and wait on the status line of the run, until it is stopped', async() => {
    const run = {status: 'Generating'};
    const writes = [];
    const stateManager = {
        state: {runs: new Map([[7, run]])},
        setReadOnly: (value) => writes.push(value),
    };
    showRetry(stateManager, 7, {type: 'activity_retry', attempt: 3, of: 10, seconds: 40});
    await settle();

    assert.ok(run.status.startsWith(RETRYING), run.status);
    assert.deepEqual(writes.slice(0, 2), [false, true], 'the state is written and locked again');

    stopRetry();
    run.status = 'Generating content';
    await settle();
    assert.equal(run.status, 'Generating content', 'a stopped countdown writes nothing more');
});
