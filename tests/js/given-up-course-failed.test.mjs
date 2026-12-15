// A free course that stopped because an activity was given up already told so in its own line: the end of the run
// does not add the generic "Error generating the course." under it. Other failures still say it.
import {test, beforeEach} from 'node:test';
import assert from 'node:assert/strict';

import {makeDocument} from './fake-dom.mjs';
import {handleFailed} from '../../amd/src/local/courseai/stream/handlers-lifecycle.js';
import {handleActivityProgressFailed} from '../../amd/src/local/courseai/stream/handlers-retry.js';

const noop = () => undefined;

beforeEach(() => {
    globalThis.document = makeDocument();
});

// What the free course hands every handler, with the lines it writes in the thread.
const freeCourse = () => {
    const lines = [];
    const ctx = {
        state: {activities: [], isStreaming: true},
        stepsUi: {setStepState: noop, updateFlowNav: noop},
        detailedUi: {},
        texts: {courseai_error_generic: 'Error generating the course.', courseai_state_error: 'Error'},
        streamMode: 'planning',
        emitLog: (entry) => lines.push(entry),
        markAllDone: noop,
        closeStream: noop,
        setCompactChatState: noop,
        deps: {},
        localizeMessage: async(message) => message.string || '',
        renderTracker: noop,
    };
    return {ctx, lines};
};

test('the run that stops after an activity was given up does not add the generic failure line', async() => {
    const {ctx, lines} = freeCourse();
    await handleActivityProgressFailed({type: 'activity_progress_failed', index: 4, name: 'Closing summary'}, ctx);
    await handleFailed({type: 'failed', retryable: true}, ctx);

    assert.deepEqual(lines.filter((line) => line.kind === 'danger'), []);
});

test('a run that fails for another reason still says the generic failure, and the next run starts clean', async() => {
    const {ctx, lines} = freeCourse();
    await handleActivityProgressFailed({type: 'activity_progress_failed', index: 4, name: 'Closing summary'}, ctx);
    await handleFailed({type: 'failed', retryable: true}, ctx);
    await handleFailed({type: 'failed', retryable: true}, ctx);

    assert.deepEqual(lines.filter((line) => line.kind === 'danger').map((line) => line.message),
        ['Error generating the course.']);
});

test('the generic course failure the service sends is not drawn again after an activity was given up', async() => {
    const {ctx, lines} = freeCourse();
    await handleActivityProgressFailed({type: 'activity_progress_failed', index: 4, name: 'Closing summary'}, ctx);
    await handleFailed({type: 'failed', retryable: true,
        message: {string_id: 'course_failed', string: 'Error al generar el curso.'}}, ctx);
    assert.deepEqual(lines.filter((line) => line.kind === 'danger').map((line) => line.message), []);
});

test('a failure with its own message is said even after an activity was given up', async() => {
    const {ctx, lines} = freeCourse();
    await handleActivityProgressFailed({type: 'activity_progress_failed', index: 4, name: 'Closing summary'}, ctx);
    await handleFailed({type: 'failed', retryable: true, message: {string: 'The plan could not be saved.'}}, ctx);

    assert.deepEqual(lines.filter((line) => line.kind === 'danger').map((line) => line.message),
        ['The plan could not be saved.']);
});
