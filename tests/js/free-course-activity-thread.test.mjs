// A free course tells what happens to each activity in ONE message of the thread: retries stay on the card, an
// activity given up is one message changed in place, and a manual retry that generates it says so. Every manual retry
// that fails again offers «Intentar de nuevo» again with its count, and the person may go on without the activities
// given up: before the course is created without them, a modal lists them.
import {test, beforeEach} from 'node:test';
import assert from 'node:assert/strict';

import * as ajax from './stubs/core-ajax.mjs';
import {createLog, turns} from './stubs/log.mjs';
import {modals} from './stubs/core-modal-save-cancel.mjs';
import {makeDocument, findAll, settle} from './fake-dom.mjs';
import {handleError, handleFailed} from '../../amd/src/local/courseai/stream/handlers-failure.js';
import {handleCompleted} from '../../amd/src/local/courseai/stream/handlers-lifecycle.js';
import {
    handleActivityProgressFailed, handleActivityRetry, handleActivitySkipped, clearActivityLabel,
} from '../../amd/src/local/courseai/stream/handlers-retry.js';
import {handleActivityProgressDone} from '../../amd/src/local/courseai/stream/handlers-progress.js';
import {makeCreateCourseCallback} from '../../amd/src/courseai/bootstrap/create-course-callback.js';

const RESOLVED = 'local_coursegen:courseai_activity_resolved_manual:';
const MANUAL = 'local_coursegen:courseai_manual_retry_number:';
const MANUAL_FAILED = 'local_coursegen:courseai_manual_retry_failed:';
const SKIPPED_NOTE = 'local_coursegen:courseai_activity_skipped_note:';
const SKIPPED_LABEL = 'local_coursegen:courseai_activity_skipped:undefined';
const GIVEN_UP_TEXT = "No se pudo generar la actividad 'Closing' tras sus reintentos. Puedes intentarlo de nuevo.";
const noop = () => undefined;

let doc = null;

beforeEach(() => {
    doc = makeDocument();
    globalThis.document = doc;
    globalThis.window = {requestAnimationFrame: (fn) => fn(), setTimeout, clearTimeout};
    turns.length = 0;
    modals.length = 0;
    ajax.reset();
    ajax.handlers.local_coursegen_skip_failed_activities = () => ({skipped: [{uid: '', index: 4, name: 'Closing'}]});
});

// What the free course hands every handler: the thread is the log stub, and a reopened stream is recorded.
const freeCourse = () => {
    const log = createLog();
    const opened = [];
    const activity = {id: 'x', status: 'in_progress', name: 'Closing'};
    const state = {
        activities: [], isStreaming: true, streamingurl: '/relay', sessionid: 42,
        generationTracker: {flat: [{}, {}, {}, {}, activity], currentIndex: 4},
    };
    const ctx = {
        state,
        stepsUi: {setStepState: noop, updateFlowNav: noop},
        detailedUi: {},
        texts: {courseai_error_generic: 'Error generating the course.', courseai_state_error: 'Error'},
        streamMode: 'generating',
        emitLog: (entry) => log.add(entry),
        markAllDone: noop,
        closeStream: noop,
        setCompactChatState: noop,
        deps: {},
        localizeMessage: async(message) => message.string || '',
        renderTracker: noop,
        updateProgress: noop,
        openSSEStream: (...args) => opened.push(args),
    };
    return {ctx, state, activity, opened};
};

const givenUpError = {
    type: 'error',
    message: {string_id: 'activity_not_generated_after_retries', string: GIVEN_UP_TEXT, string_args: {title: 'Closing'}},
};
const giveUp = async(ctx) => {
    await handleError(givenUpError, ctx);
    await handleActivityProgressFailed({type: 'activity_progress_failed', index: 4, name: 'Closing'}, ctx);
    await handleFailed({type: 'failed', retryable: true, message: {string_id: 'course_failed', string: 'x'}}, ctx);
    await settle();
};
const offer = () => findAll(doc.elements.cgLogAfter, (node) => node.dataset?.region === 'local_coursegen/stream/retry-offer')
    .filter((node) => !node.removed)[0];
const buttonIn = (root, className) => findAll(root, (node) => node.tag === 'button' && node.className.includes(className))[0];
const counterIn = (root) => findAll(root, (node) => node.dataset?.region === 'local_coursegen/stream/manual-retry-count')[0];
const userTurns = () => turns.filter((turn) => turn.actor === 'user').map((turn) => turn.message);
const dangerTurns = () => turns.filter((turn) => turn.kind === 'danger');

test('free course (a): the retries of an activity stay on its card, never one thread message per retry', async() => {
    const {ctx, activity} = freeCourse();
    handleActivityRetry({index: 4, name: 'Closing', attempt: 1, of: 10, seconds: 0}, ctx);
    handleActivityRetry({index: 4, name: 'Closing', attempt: 2, of: 10, seconds: 0}, ctx);
    handleActivityRetry({index: 4, name: 'Closing', attempt: 3, of: 10, seconds: 0}, ctx);
    await settle();
    clearActivityLabel(ctx.state, 4);

    assert.deepEqual(turns, []);
    assert.equal(activity.status, 'retrying');
});

test('free course (a): an error the service repeats while it retries is said once, even between other errors', async() => {
    const {ctx} = freeCourse();
    for (const text of ['Failed to generate Page parameters', 'Other', 'Failed to generate Page parameters']) {
        // eslint-disable-next-line no-await-in-loop
        await handleError({type: 'error', message: {string: text}}, ctx);
    }
    assert.deepEqual(dangerTurns().map((turn) => turn.message), ['Failed to generate Page parameters', 'Other']);
});

test('free course (b): an activity given up twice has one message, which the manual retry that generates it resolves',
    async() => {
        const {ctx} = freeCourse();
        await giveUp(ctx);
        buttonIn(offer(), 'cg-retry-btn').click();
        await settle();
        await giveUp(ctx);
        assert.equal(dangerTurns().length, 1, 'given up twice, still one message');

        buttonIn(offer(), 'cg-retry-btn').click();
        await settle();
        handleActivityProgressDone({type: 'activity_progress_done', index: 4}, ctx);
        await settle();

        const notes = turns.filter((turn) => turn.actor === 'ai');
        assert.equal(notes.length, 1, 'one message for the activity');
        assert.equal(notes[0].kind, 'success', 'no longer an error');
        assert.ok(notes[0].message.startsWith(RESOLVED), 'it says it was generated on the manual retry');
    });

test('free course (c): every manual retry that fails again offers «Intentar de nuevo» again, with its count', async() => {
    const {ctx, opened} = freeCourse();
    await giveUp(ctx);
    assert.equal(counterIn(offer()), undefined, 'no count before the first manual retry');
    buttonIn(offer(), 'cg-retry-btn').click();
    await settle();
    assert.deepEqual(userTurns(), [MANUAL + '1']);
    assert.equal(opened.length, 1, 'the stream opens again');

    await giveUp(ctx);
    assert.ok(buttonIn(offer(), 'cg-retry-btn'), '«Intentar de nuevo» again');
    assert.equal(counterIn(offer()).textContent, MANUAL_FAILED + '1');
    buttonIn(offer(), 'cg-retry-btn').click();
    await settle();
    assert.deepEqual(userTurns(), [MANUAL + '1', MANUAL + '2'], 'the count goes on');
    assert.equal(opened.length, 2);
});

test('free course S11: «Continuar sin estas actividades» sets them aside in the service and opens the stream', async() => {
    const {ctx, opened} = freeCourse();
    await giveUp(ctx);
    buttonIn(offer(), 'cg-skip-btn').click();
    await settle();

    assert.deepEqual(ajax.calls.map((call) => [call.methodname, call.args]),
        [['local_coursegen_skip_failed_activities', {sessionid: 42, mode: 'course'}]]);
    assert.equal(opened.length, 1);
});

test('free course S11: a failure without activities given up offers no way to go on without them', async() => {
    const {ctx} = freeCourse();
    await handleFailed({type: 'failed', retryable: true}, ctx);
    await settle();
    assert.ok(buttonIn(offer(), 'cg-retry-btn'));
    assert.equal(buttonIn(offer(), 'cg-skip-btn'), undefined);
});

test('free course S11: an activity set aside reads «Se omitirá» and its one message says it will not be created',
    async() => {
        const {ctx, activity} = freeCourse();
        await giveUp(ctx);
        await handleActivitySkipped({type: 'activity_skipped', index: 4, name: 'Closing', reason: 'not_generated'}, ctx);

        assert.deepEqual(activity.label, {kind: 'skipped', text: SKIPPED_LABEL});
        const notes = turns.filter((turn) => turn.actor === 'ai');
        assert.equal(notes.length, 1);
        assert.equal(notes[0].kind, 'neutral');
        assert.ok(notes[0].message.startsWith(SKIPPED_NOTE));
    });

test('free course S11: the end of the run hands the activities left out to the creation of the course', async() => {
    const {ctx} = freeCourse();
    const created = [];
    Object.assign(ctx, {
        setCompletionStatsFromGeneratedResult: noop,
        createCourseFromSession: async(skipped) => created.push(skipped),
    });
    await handleCompleted({type: 'completed', result: [], skipped_activities: [{index: 4, name: 'Closing'}]}, ctx);
    assert.deepEqual(created, [[{index: 4, name: 'Closing'}]]);
});

/** The creation of a free course, with the review panel confirmed. */
const creation = () => {
    const done = {created: 0, retried: 0};
    const actions = {
        showCourseReviewPanel: async() => ({}),
        createCourseFromSession: async() => {
            done.created++;
        },
    };
    const create = makeCreateCourseCallback({
        elements: {}, stepsUi: {setStepState: noop, updateFlowNav: noop, setProgress: noop}, texts: {}, getActions: () => actions,
        retrySkipped: async() => {
            done.retried++;
        },
    });
    return {create, done};
};

test('free course S11: creating the course without some activities lists them in a modal first', async() => {
    const {create, done} = creation();
    const finished = create([{index: 4, name: 'Closing'}]);
    await settle();

    assert.equal(modals.length, 1);
    assert.equal(modals[0].options.title, 'local_coursegen:courseai_skipped_modal_title');
    assert.match(modals[0].options.body, /local_coursegen:courseai_skipped_modal_body/);
    assert.match(modals[0].options.body, /<li>Closing<\/li>/);
    assert.equal(done.created, 0, 'nothing is created before the person chooses');
    modals[0].save();
    await finished;
    assert.equal(done.created, 1);
});

test('free course S11: «Volver» creates nothing, and «Intentar de nuevo» in the modal tries them again', async() => {
    const first = creation();
    const backed = first.create([{index: 4, name: 'Closing'}]);
    await settle();
    modals[0].cancel();
    await backed;
    assert.deepEqual(first.done, {created: 0, retried: 0});

    const second = creation();
    const retried = second.create([{index: 4, name: 'Closing'}]);
    await settle();
    modals[1].click('[data-action="local_coursegen/skipped/retry"]');
    await retried;
    assert.deepEqual(second.done, {created: 0, retried: 1});
});

test('free course S11: a course with nothing left out is created without a modal', async() => {
    const {create, done} = creation();
    await create([]);
    assert.equal(modals.length, 0);
    assert.equal(done.created, 1);
});
