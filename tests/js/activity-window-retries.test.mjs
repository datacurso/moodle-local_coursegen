// The window of an activity made with AI while the service tries it again and once it gives up: the countdown is one
// line that changes in place, a status worded by a language string is read in the person's language, the give-up is
// told in words with "Try again", and a failed creation of the activity in Moodle tells why and can be tried again.
import {test, afterEach} from 'node:test';
import assert from 'node:assert/strict';

import RelaySource from './stubs/relay-source.mjs';
import {handlers as ajaxHandlers, calls as ajaxCalls, reset as resetAjax} from './stubs/core-ajax.mjs';
import {addStatus} from '../../amd/src/local/activityai/status-history.js';
import {showRetryEvent, stopRetry} from '../../amd/src/local/activityai/stream-retry.js';
import {connectStream, closeStream} from '../../amd/src/local/activityai/stream-session.js';
import {createActivityFromJob, retryActivityCreation} from '../../amd/src/local/activityai/activity-creation.js';

const noop = () => undefined;
const tick = () => new Promise((resolve) => setTimeout(resolve, 0));

afterEach(() => {
    stopRetry();
    closeStream();
    RelaySource.instances.length = 0;
    resetAjax();
});

// A run of the window and the state manager that holds it, as the stream session sees them.
const activityWindow = () => {
    const run = {id: 7, phase: 'generation', status: '', statuskey: '', markdown: '', error: '', errorCode: '',
        retriable: false, completed: false, reviewneeded: false};
    const state = {
        runs: new Map([[7, run]]),
        session: {streamingurl: 'https://service/stream', locked: true, phase: 'generation', jobid: 'job-1'},
        page: {courseid: 5},
    };
    return {run, state, stateManager: {state, setReadOnly: noop}};
};

const lastSource = () => RelaySource.instances[RelaySource.instances.length - 1];

// Each message of the stream, as the relay hands it over.
const say = (payload) => lastSource().onmessage({data: JSON.stringify(payload)});

test('the countdown is one line changed in place; the next status is a line of its own', () => {
    const history = [];
    addStatus(history, 'Generating the plan', '');
    addStatus(history, 'Retrying (attempt 1 of 10)… in 10 s', 'retry-1');
    addStatus(history, 'Retrying (attempt 1 of 10)… in 9 s', 'retry-1');
    addStatus(history, 'Retrying (attempt 1 of 10)… in 8 s', 'retry-1');
    addStatus(history, 'Retrying (attempt 2 of 10)… in 20 s', 'retry-2');
    addStatus(history, 'Retrying (attempt 2 of 10)… in 19 s', 'retry-2');
    addStatus(history, 'Generating content', '');
    addStatus(history, 'Generating content', '');

    assert.deepEqual(history.map((entry) => entry.text), [
        'Generating the plan',
        'Retrying (attempt 1 of 10)… in 8 s',
        'Retrying (attempt 2 of 10)… in 19 s',
        'Generating content',
    ]);
});

test('the countdown writes its key on the run, and the next event leaves its line said once, without seconds', async() => {
    const {run, stateManager} = activityWindow();
    showRetryEvent(stateManager, 7, {type: 'activity_retry', attempt: 10, of: 10, seconds: 107});
    await tick();

    assert.match(run.status, /courseai_activity_retrying:/);
    assert.notEqual(run.statuskey, '', 'the line of the countdown is known by a key');
    const key = run.statuskey;

    stopRetry();
    assert.match(run.status, /courseai_activity_retrying_now:/, 'the line is finalized once, without the seconds');
    assert.equal(run.statuskey, key, 'the finalized sentence replaces the same line');
});

test('the activity given up after its retries reads "not generated", tells why in words and offers Try again', async() => {
    const {run, state, stateManager} = activityWindow();
    const ended = connectStream(stateManager, 7, {uiTexts: {activityai_error_unknown: 'Unknown'}, createActivity: noop});
    say({type: 'activity_retry', attempt: 10, of: 10, seconds: 120});
    await tick();
    say({
        type: 'failed', code: 'activity_not_generated', retriable: true,
        message: 'The activity \'Quiz\' could not be generated after its retries. You can try again.',
        string_id: 'activity_not_generated_after_retries', string_args: {title: 'Quiz'},
    });
    await ended;

    assert.match(run.error, /^local_coursegen:activity_not_generated_after_retries:/, 'the message is the language string');
    assert.equal(run.errorCode, 'activity_not_generated');
    assert.equal(run.retriable, true, 'Try again is offered');
    assert.equal(state.session.locked, false, 'nothing spins any more');
    const said = run.status;
    await new Promise((resolve) => setTimeout(resolve, 1100));
    assert.equal(run.status, said, 'the countdown stopped: no second is told any more');
});

test('a failure without a language string still reads its message', async() => {
    const {run, stateManager} = activityWindow();
    const ended = connectStream(stateManager, 7, {uiTexts: {activityai_error_unknown: 'Unknown'}, createActivity: noop});
    say({type: 'failed', code: 'generation_failed', retriable: true, message: 'Try again in a moment.'});
    await ended;

    assert.equal(run.error, 'Try again in a moment.');
    assert.equal(run.errorCode, 'generation_failed');
});

test('a status with a language string is read in the person\'s language; one without it reads its text', async() => {
    const {run, stateManager} = activityWindow();
    connectStream(stateManager, 7, {uiTexts: {}, createActivity: noop});
    say({type: 'status', text: 'Retrying the activity generation...', string_id: 'activity_retrying_generation'});
    await tick();
    assert.match(run.status, /^local_coursegen:activity_retrying_generation:/);
    assert.equal(run.statuskey, '');

    say({type: 'status', text: 'Writing the questions'});
    assert.equal(run.status, 'Writing the questions');
});

test('a language string read late does not cover the status that came after it', async() => {
    const {run, stateManager} = activityWindow();
    connectStream(stateManager, 7, {uiTexts: {}, createActivity: noop});
    say({type: 'status', text: 'Retrying the activity generation...', string_id: 'activity_retrying_generation'});
    say({type: 'status', text: 'Writing the questions'});
    await tick();
    assert.equal(run.status, 'Writing the questions');
});

test('a creation Moodle refused tells why and offers Try again, which creates it again', async() => {
    const {run, state, stateManager} = activityWindow();
    run.completed = true;
    state.session.locked = false;
    let answers = 0;
    ajaxHandlers.local_coursegen_create_mod = () => {
        answers++;
        return {ok: false, message: 'The activity could not be created: Invalid module name', retriable: true};
    };

    await createActivityFromJob(stateManager, {activityai_error_create_activity: 'Error creating activity.'}, 7);

    assert.equal(run.error, 'The activity could not be created: Invalid module name');
    assert.equal(run.errorCode, 'create_failed');
    assert.equal(run.retriable, true);
    assert.equal(run.completed, false);

    await retryActivityCreation(stateManager, {}, 7);
    assert.equal(answers, 2, 'Try again asks Moodle to create it again');
    assert.equal(ajaxCalls.filter((call) => call.methodname === 'local_coursegen_create_mod').length, 2);
    assert.equal(ajaxCalls[1].args.jobid, 'job-1');
});

test('a creation refused for good does not offer Try again', async() => {
    const {run, stateManager} = activityWindow();
    ajaxHandlers.local_coursegen_create_mod = () => ({ok: false, message: 'Sorry, no permission', retriable: false});

    await createActivityFromJob(stateManager, {}, 7);

    assert.equal(run.error, 'Sorry, no permission');
    assert.equal(run.retriable, false);
});
