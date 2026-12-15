// The Activity AI window tells the retries of its activity in ONE line changed in place, which leaves once the
// activity is generated; a run given up keeps one note that follows its manual retry («Se generó en el reintento manual
// N»); and every manual retry that fails again offers «Intentar de nuevo» again with its count.
import {test, afterEach} from 'node:test';
import assert from 'node:assert/strict';

import {addStatus, dropStatus} from '../../amd/src/local/activityai/status-history.js';
import {ACTIVITY_RETRY_KEY, showRetryEvent, stopRetry} from '../../amd/src/local/activityai/stream-retry.js';
import {openRetryRun, settleRetryRun} from '../../amd/src/local/activityai/manual-retry.js';
import {runNoticeHtml, scrollsIntoView} from '../../amd/src/local/activityai/components/run-notice.js';
import {connectStream, closeStream} from '../../amd/src/local/activityai/stream-session.js';
import RelaySource from './stubs/relay-source.mjs';
import {mutations} from '../../amd/src/local/activityai/mutations.js';

const noop = () => undefined;
const tick = () => new Promise((resolve) => setTimeout(resolve, 0));
const TEXTS = {
    activityai_retry_action: 'Intentar de nuevo',
    activityai_error_generation_failed: 'Failed',
    courseai_activity_not_generated: 'No se generó',
    courseai_manual_retry_number: 'Reintento manual {$a}',
    courseai_manual_retry_failed: 'El reintento manual {$a} no lo logró. Puedes intentarlo de nuevo.',
    activityai_manual_retry_running: 'No se generó tras sus reintentos. Reintento manual {$a} en curso…',
    activityai_manual_retry_resolved: 'Se generó en el reintento manual {$a}.',
};

afterEach(() => {
    stopRetry();
});

// A window with one generation run given up after its retries.
const givenUpWindow = () => {
    const run = {id: 1, phase: 'generation', prompt: 'p', status: '', statuskey: '', markdown: '', completed: false,
        reviewneeded: false, error: 'No se pudo generar la actividad', errorCode: 'activity_not_generated', retriable: true};
    const state = {runs: new Map([[1, run]]), session: {locked: false, phase: 'idle', jobid: 'job'}};
    return {run, state, stateManager: {state, setReadOnly: noop}};
};

test('activity (a): three retries of the activity are one line of the run, changed in place', async() => {
    const {run, stateManager} = givenUpWindow();
    const history = [];
    addStatus(history, 'Generating the content', '');
    for (const attempt of [1, 2, 3]) {
        showRetryEvent(stateManager, 1, {type: 'activity_retry', attempt, of: 10, seconds: 5});
        // eslint-disable-next-line no-await-in-loop
        await tick();
        addStatus(history, run.status, run.statuskey);
        stopRetry();
        addStatus(history, run.status, run.statuskey);
    }

    assert.equal(run.statuskey, ACTIVITY_RETRY_KEY, 'every retry of the activity writes on the same line');
    assert.equal(history.length, 2, 'the step before it and one line for the retries');
    assert.match(history[1].text, /courseai_activity_retrying_now/);
});

test('activity (a): a keyed line said again moves to the end, and leaves once what it told is over', () => {
    const history = [];
    addStatus(history, 'Retrying (attempt 1 of 10)…', ACTIVITY_RETRY_KEY);
    addStatus(history, 'Fixing chapter 2 (attempt 2 of 2)…', 'reask-chapter-2');
    addStatus(history, 'Retrying (attempt 2 of 10)…', ACTIVITY_RETRY_KEY);
    assert.deepEqual(history.map((line) => line.text), ['Fixing chapter 2 (attempt 2 of 2)…', 'Retrying (attempt 2 of 10)…']);

    dropStatus(history, ACTIVITY_RETRY_KEY);
    assert.deepEqual(history.map((line) => line.text), ['Fixing chapter 2 (attempt 2 of 2)…']);
});

test('activity (b): the run given up keeps one note that follows its manual retry to «Se generó»', () => {
    const {run, state, stateManager} = givenUpWindow();
    assert.match(runNoticeHtml(run, TEXTS, 1), /data-action="local_coursegen\/activity\/retry-run"/);

    const retryId = openRetryRun(stateManager, run, TEXTS, 2);
    const retry = state.runs.get(retryId);
    assert.equal(retry.status, 'Reintento manual 1', 'the new run says which manual retry it is');
    const running = runNoticeHtml(run, TEXTS, 1);
    assert.match(running, /Reintento manual 1 en curso/);
    assert.doesNotMatch(running, /retry-run/, 'no second «Intentar de nuevo» on the run taken over');

    retry.completed = true;
    settleRetryRun(stateManager, 1, retryId);
    const resolved = runNoticeHtml(run, TEXTS, 1);
    assert.match(resolved, /alert-success/);
    assert.match(resolved, /Se generó en el reintento manual 1\./);
});

test('activity (c): a manual retry that fails again offers «Intentar de nuevo» again, with its count', () => {
    const {run, state, stateManager} = givenUpWindow();
    const firstId = openRetryRun(stateManager, run, TEXTS, 2);
    const first = state.runs.get(firstId);
    Object.assign(first, {error: 'No se pudo generar la actividad', errorCode: 'activity_not_generated', retriable: true});
    settleRetryRun(stateManager, 1, firstId);

    assert.equal(runNoticeHtml(run, TEXTS, 1), '', 'the run taken over leaves its note: the newer run tells it');
    const offer = runNoticeHtml(first, TEXTS, firstId);
    assert.match(offer, /Intentar de nuevo/);
    assert.match(offer, /El reintento manual 1 no lo logró/);

    const secondId = openRetryRun(stateManager, first, TEXTS, 3);
    assert.equal(state.runs.get(secondId).status, 'Reintento manual 2', 'the count goes on');
});

test('activity (c): «Intentar de nuevo» on a given-up generation run opens a counted manual retry', async() => {
    const {run, state, stateManager} = givenUpWindow();
    const connected = [];
    const host = {
        connectStream: async(manager, {runid}) => {
            connected.push(runid);
            state.runs.get(runid).completed = true;
        },
    };
    await mutations.retryRun.call(host, stateManager, {runid: 1});

    assert.equal(connected.length, 1, 'the stream is opened again for the new run');
    const retry = state.runs.get(connected[0]);
    assert.equal(retry.manualnumber, 1);
    assert.equal(run.retriedas, 1);
    assert.equal(run.retryoutcome, 'resolved', 'the run given up says it was generated on the retry');
    assert.equal(run.retriable, false);
});

test('activity (b): the run given up reads «Se generó» before the activity is created and the window leaves', async() => {
    const {run, state, stateManager} = givenUpWindow();
    const seen = [];
    const host = {
        connectStream: async(manager, {runid, beforeCreate}) => {
            state.runs.get(runid).completed = true;
            // The stream creates the activity only after the window had its moment to show the note.
            await beforeCreate(runid);
            seen.push(run.retryoutcome);
        },
    };
    await mutations.retryRun.call(host, stateManager, {runid: 1}, {wait: async() => seen.push('shown')});

    assert.deepEqual(seen, ['shown', 'resolved'], 'the note is drawn and left on screen before the creation');
    assert.match(runNoticeHtml(run, TEXTS, 1), /Se generó en el reintento manual 1\./);
});

test('activity (b): the stream waits for the note to be shown before it creates the activity', async() => {
    const run = {id: 9, phase: 'generation', status: '', statuskey: '', markdown: '', error: '', errorCode: '',
        retriable: false, completed: false, reviewneeded: false};
    const state = {runs: new Map([[9, run]]), page: {courseid: 5},
        session: {streamingurl: 'https://service/stream', locked: true, phase: 'generation', jobid: 'job-1'}};
    const order = [];
    const ended = connectStream({state, setReadOnly: noop}, 9, {
        uiTexts: {},
        beforeCreate: async() => {
            await tick();
            order.push('note');
        },
        createActivity: async() => order.push('create'),
    });
    const source = RelaySource.instances[RelaySource.instances.length - 1];
    source.onmessage({data: JSON.stringify({type: 'completed', result: {resource_type: 'page'}})});
    await ended;

    assert.deepEqual(order, ['note', 'create']);
    closeStream();
    RelaySource.instances.length = 0;
});

test('activity (c): only the newest run, or a note that turned to «Se generó», brings itself into view', () => {
    const {run, state, stateManager} = givenUpWindow();
    const retryId = openRetryRun(stateManager, run, TEXTS, 2);
    Object.assign(state.runs.get(retryId), {error: 'No se pudo', errorCode: 'activity_not_generated', retriable: true});
    settleRetryRun(stateManager, 1, retryId);

    assert.equal(scrollsIntoView(run, state.runs), false, 'the failed run drawn again does not pull the view up');
    assert.equal(scrollsIntoView(state.runs.get(retryId), state.runs), true, 'the new «Intentar de nuevo» is shown');

    run.retryoutcome = 'resolved';
    assert.equal(scrollsIntoView(run, state.runs), true, 'the resolved note is brought into view');
});
