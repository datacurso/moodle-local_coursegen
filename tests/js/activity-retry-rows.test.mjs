// An activity the service tries again shows it on its row, with its attempt and the wait counted down, and one it gave
// up on reads "not generated" instead of waiting or done: a template run, and the shared countdown.
import {test, beforeEach, afterEach} from 'node:test';
import assert from 'node:assert/strict';

import {makeDocument, makeElement, settle} from './fake-dom.mjs';
import {applyEvent} from '../../amd/src/local/courseai/template/generation_events.js';
import {forgetRowStatuses, reapplyRowStatuses} from '../../amd/src/local/courseai/template/row_status.js';
import {clearRowLabels, rowLabelOf} from '../../amd/src/local/courseai/template/row_labels.js';
import {RetryCountdown, isRetryEvent, retryWording, secondsLeft,
} from '../../amd/src/local/courseai/stream/retry-countdown.js';

const LABEL = '[data-region="local_coursegen/template/row-generation-label"]';
const RETRYING = 'local_coursegen:courseai_activity_retrying:';
const RETRYING_NOW = 'local_coursegen:courseai_activity_retrying_now:';
const NOT_GENERATED = 'local_coursegen:courseai_activity_not_generated:undefined';
const noop = () => undefined;

let rows;
let regions;

// A region under the name of a row: it finds the label it holds by its data-region.
const makeRegion = (uid) => {
    const region = makeElement('');
    region.dataset.noticeUid = uid;
    region.querySelector = (selector) => region.children
        .find((child) => selector === `[data-region="${child.attrs['data-region']}"]`) || null;
    return region;
};

// The structure drawn (again): new rows and regions, with no class and no label.
const drawRows = (uids) => {
    rows = new Map(uids.map((uid) => [uid, makeElement(uid)]));
    regions = new Map(uids.map((uid) => [uid, makeRegion(uid)]));
};

const labelOf = (uid) => regions.get(uid).querySelector(LABEL);

beforeEach(() => {
    globalThis.document = makeDocument();
    forgetRowStatuses();
    clearRowLabels();
    drawRows(['a', 'b']);
    document.querySelector = (selector) => rows.get(/"(.+)"/.exec(selector)?.[1]) || null;
    document.querySelectorAll = (selector) => {
        if (selector.includes('generation-notices')) {
            return [...regions.values()];
        }
        return [...rows.values()];
    };
});

afterEach(() => {
    clearRowLabels();
});

const startRun = () => {
    const progress = {total: 2, done: 0};
    applyEvent({type: 'activity_progress_init', total: 2}, progress, noop);
    applyEvent({type: 'activity_progress_start', uid: 'a', name: 'A'}, progress, noop);
    applyEvent({type: 'activity_progress_start', uid: 'b', name: 'B'}, progress, noop);
    return progress;
};

test('template: an activity tried again shows retrying on its row with its attempt and wait', async() => {
    startRun();
    applyEvent({type: 'activity_retry', uid: 'a', name: 'A', attempt: 2, of: 10, seconds: 20, code: 'provider'}, {}, noop);
    await settle();

    assert.equal(rows.get('a').className, 'cg-gen-retrying');
    assert.equal(rowLabelOf('a').kind, 'retrying');
    assert.ok(labelOf('a').textContent.startsWith(RETRYING), labelOf('a').textContent);
    assert.equal(labelOf('a').className, 'cg-gen-row-label is-retrying');
});

test('template: a wait the AI service asks for inside one activity reads as a wait, without a counter of its own', async() => {
    startRun();
    applyEvent({type: 'activity_retry_wait', uid: 'b', name: 'B', attempt: 1, of: 10, seconds: 30}, {}, noop);
    await settle();

    assert.equal(rows.get('b').className, 'cg-gen-retrying');
    assert.ok(labelOf('b').textContent.startsWith('local_coursegen:courseai_activity_waiting:'));
});

test('template: several activities retry at once, each with its own label', async() => {
    startRun();
    applyEvent({type: 'activity_retry', uid: 'a', attempt: 1, of: 10, seconds: 10}, {}, noop);
    applyEvent({type: 'activity_retry_wait', uid: 'b', attempt: 3, of: 10, seconds: 40}, {}, noop);
    await settle();

    assert.equal(rowLabelOf('a').kind, 'retrying');
    assert.equal(rowLabelOf('b').kind, 'retrying');
    assert.notEqual(labelOf('a'), labelOf('b'));
    assert.equal(regions.get('a').children.length, 1, 'one label per row');
});

test('template: an activity given up on reads not generated, is not counted and does not go back to waiting', async() => {
    const stages = [];
    const progress = startRun();
    applyEvent({type: 'activity_retry', uid: 'a', attempt: 10, of: 10, seconds: 120}, progress, noop);
    applyEvent({type: 'activity_progress_failed', uid: 'a', name: 'A', code: 'provider'}, progress, (key) => stages.push(key));
    await settle();

    assert.equal(rows.get('a').className, 'cg-gen-failed');
    assert.equal(rowLabelOf('a').kind, 'failed');
    assert.equal(labelOf('a').textContent, NOT_GENERATED);
    assert.equal(labelOf('a').className, 'cg-gen-row-label is-failed');
    assert.equal(progress.done, 0);
    assert.ok(!stages.includes('saving'));
});

test('template: the not generated label stays after the run fails and the structure is drawn again', async() => {
    startRun();
    applyEvent({type: 'activity_progress_failed', uid: 'a'}, {}, noop);
    await settle();

    // The run failed: the page forgets the statuses, then the structure is drawn again.
    forgetRowStatuses();
    drawRows(['a', 'b']);
    reapplyRowStatuses();

    assert.equal(labelOf('a').textContent, NOT_GENERATED);
    assert.equal(labelOf('b'), null);
});

test('template: an activity started again or made loses its label', async() => {
    const progress = startRun();
    applyEvent({type: 'activity_progress_failed', uid: 'a'}, progress, noop);
    applyEvent({type: 'activity_retry_wait', uid: 'b', attempt: 1, of: 10, seconds: 10}, progress, noop);
    await settle();

    applyEvent({type: 'activity_progress_start', uid: 'a', name: 'A'}, progress, noop);
    applyEvent({type: 'activity_progress_done', uid: 'b', name: 'B'}, progress, noop);
    await settle();

    assert.equal(rowLabelOf('a'), null);
    assert.equal(rowLabelOf('b'), null);
    assert.equal(labelOf('a'), null);
    assert.equal(labelOf('b'), null);
    assert.equal(rows.get('a').className, 'cg-gen-active');
    assert.equal(rows.get('b').className, 'cg-gen-done');
});

test('countdown: the wording carries the attempt and the seconds left, and drops them once the wait is over', () => {
    assert.deepEqual(retryWording({attempt: 2, of: 10}, 18),
        {key: 'courseai_activity_retrying', param: {attempt: 2, of: 10, seconds: 18}});
    assert.deepEqual(retryWording({attempt: 2, of: 10}, 0),
        {key: 'courseai_activity_retrying_now', param: {attempt: 2, of: 10}});
    assert.equal(secondsLeft(20000, 4500), 16);
    assert.equal(secondsLeft(20000, 25000), 0);
    assert.ok(isRetryEvent({type: 'activity_retry'}));
    assert.ok(isRetryEvent({type: 'activity_retry_wait'}));
    assert.ok(!isRetryEvent({type: 'activity_progress_failed'}));
    assert.ok(!isRetryEvent(null));
});

test('countdown: it tells the wait each tick and stops by itself when the wait is over', async() => {
    const texts = [];
    const countdown = new RetryCountdown({attempt: 1, of: 10, seconds: 2}, (text) => texts.push(text), 0);
    await countdown.tick(1000);
    await countdown.tick(2000);
    await countdown.tick(3000);

    assert.equal(texts.length, 2, 'nothing is told after the wait is over');
    assert.ok(texts[0].startsWith(RETRYING) && !texts[0].startsWith(RETRYING_NOW));
    assert.ok(texts[1].startsWith(RETRYING_NOW));
});
