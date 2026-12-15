// A template run that failed because activities ran out of their ten retries is not retried by the page again: the
// person is offered "Try again" at once, with the activities that were not generated. Other failures are still
// retried by the page by itself.
import {test, beforeEach} from 'node:test';
import assert from 'node:assert/strict';

import RelaySource from './stubs/relay-source.mjs';
import * as ajax from './stubs/core-ajax.mjs';
import {makeDocument, findAll, settle} from './fake-dom.mjs';
import {setPauseForTests} from '../../amd/src/local/courseai/template/retry_schedule.js';

const RETRY_LABEL = 'local_coursegen:courseai_template_retry';
const GAVE_UP_TEXT = 'local_coursegen:courseai_template_error_not_generated';

let doc = null;
let stream = null;

beforeEach(async() => {
    RelaySource.instances.length = 0;
    ajax.reset();
    setPauseForTests(() => Promise.resolve());
    doc = makeDocument();
    globalThis.document = doc;
    globalThis.window = {requestAnimationFrame: (fn) => fn(), setTimeout, clearTimeout};
    ajax.handlers.local_coursegen_retry_template_generation = () => ({ok: true});
    stream = await import('../../amd/src/local/courseai/template/generation_stream.js');
    stream.abortGenerationView('');
});

const context = {template: 'T', language: 'es', syllabus: '', instruction: ''};
const retryCalls = () => ajax.calls.filter((call) => call.methodname === 'local_coursegen_retry_template_generation');
const byId = (id) => findAll(doc.elements.cgNoticeDock, (node) => node.id === id);
const manualCard = () => byId('cgRetryCard')[0];
const retryButton = () => findAll(manualCard(), (node) => node.tag === 'button' && node.textContent === RETRY_LABEL)[0];
const failRetriable = (source) => source.emit('message', {
    type: 'failed', message: 'x', code: 'generation_failed', retriable: true,
});
const giveUp = (source, uid, name) => source.emit('message', {
    type: 'activity_progress_failed', index: 4, uid, cmid: -1, name, code: 'invalid_answer',
});

test('activities given up after their retries: no retry by the page, the person is offered Try again at once', async() => {
    const run = stream.runGenerationStream('/relay', async() => ({}), 7, context);
    await settle();
    const source = RelaySource.instances[0];
    giveUp(source, 'u4', 'Closing summary');
    giveUp(source, 'u5', 'Practice guide');
    failRetriable(source);
    await settle();

    assert.equal(retryCalls().length, 0, 'the page does not retry the run by itself');
    assert.equal(RelaySource.instances.length, 1, 'and does not open the stream again');
    assert.equal(byId('cgAutoRetryCard').length, 0, 'no automatic retry card');
    assert.ok(manualCard(), 'the manual retry card is offered');
    assert.ok(retryButton(), 'with its Try again button');
    assert.ok(findAll(manualCard(), (node) => node.textContent === GAVE_UP_TEXT).length > 0, 'saying why');
    const names = findAll(manualCard(), (node) => node.tag === 'li').map((node) => node.textContent);
    assert.deepEqual(names, ['Closing summary', 'Practice guide'], 'listing the activities not generated');
    run.catch(() => undefined);
});

test('after Try again, a failure that is not a give-up is retried by the page by itself again', async() => {
    const run = stream.runGenerationStream('/relay', async() => ({courseurl: '/course'}), 7, context);
    await settle();
    giveUp(RelaySource.instances[0], 'u4', 'Closing summary');
    failRetriable(RelaySource.instances[0]);
    await settle();

    retryButton().click();
    await settle();
    assert.equal(retryCalls().length, 1, 'the person asked for the retry');
    assert.equal(RelaySource.instances.length, 2);

    failRetriable(RelaySource.instances[1]);
    await settle();
    assert.equal(retryCalls().length, 2, 'the page retried this one by itself');
    assert.equal(RelaySource.instances.length, 3);
    RelaySource.instances[2].emit('message', {type: 'completed', result: {}});
    assert.deepEqual(await run, {courseurl: '/course'});
});

test('an activity given up then started again and written in the same pass is no longer a give-up', async() => {
    const run = stream.runGenerationStream('/relay', async() => ({}), 7, context);
    await settle();
    const source = RelaySource.instances[0];
    giveUp(source, 'u4', 'Closing summary');
    source.emit('message', {type: 'activity_progress_start', uid: 'u4', name: 'Closing summary'});
    source.emit('message', {type: 'activity_progress_done', uid: 'u4', name: 'Closing summary'});
    failRetriable(source);
    await settle();

    assert.equal(retryCalls().length, 1, 'retried by the page by itself');
    assert.equal(manualCard(), undefined, 'the person is not asked');
    run.catch(() => undefined);
});
