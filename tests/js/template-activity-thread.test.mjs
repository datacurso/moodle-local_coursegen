// A template run tells what happens to each activity in ONE entry of the thread: its retries change that entry in
// place, a give-up turns it into one failure message, and a manual retry that generates it turns that message into a
// resolved note. Every manual retry that fails again offers «Intentar de nuevo» again with its count, and the person
// may go on without the activities given up: accepting the review then lists the ones that will not be created.
import {test, beforeEach, afterEach} from 'node:test';
import assert from 'node:assert/strict';

import RelaySource from './stubs/relay-source.mjs';
import * as ajax from './stubs/core-ajax.mjs';
import {turns} from './stubs/log.mjs';
import {modals} from './stubs/core-modal-save-cancel.mjs';
import {makeDocument, findAll, settle} from './fake-dom.mjs';
import {setPauseForTests} from '../../amd/src/local/courseai/template/retry_schedule.js';
import {forgetActivityNotes} from '../../amd/src/local/courseai/template/activity_notes.js';
import {forgetManualRetries} from '../../amd/src/local/courseai/ui/manual_retries.js';
import {forgetRowStatuses} from '../../amd/src/local/courseai/template/row_status.js';
import {clearRowLabels, rowLabelOf} from '../../amd/src/local/courseai/template/row_labels.js';

const RETRY_LABEL = 'local_coursegen:courseai_template_retry';
const SKIP_LABEL = 'local_coursegen:courseai_skip_failed_activities';
const RETRYING = 'local_coursegen:courseai_template_activity_retrying:';
const FAILED = 'local_coursegen:courseai_template_activity_failed:';
const RESOLVED = 'local_coursegen:courseai_activity_resolved_manual:';
const MANUAL = 'local_coursegen:courseai_manual_retry_number:';
const MANUAL_FAILED = 'local_coursegen:courseai_manual_retry_failed:';
const SKIPPED_NOTE = 'local_coursegen:courseai_activity_skipped_note:';
const SKIPPED_LABEL = 'local_coursegen:courseai_activity_skipped:undefined';

let doc = null;
let stream = null;

beforeEach(async() => {
    RelaySource.instances.length = 0;
    ajax.reset();
    turns.length = 0;
    modals.length = 0;
    forgetActivityNotes();
    forgetManualRetries();
    forgetRowStatuses();
    clearRowLabels();
    setPauseForTests(() => Promise.resolve());
    doc = makeDocument();
    globalThis.document = doc;
    globalThis.window = {requestAnimationFrame: (fn) => fn(), setTimeout, clearTimeout};
    ajax.handlers.local_coursegen_retry_template_generation = () => ({reset: true});
    ajax.handlers.local_coursegen_skip_failed_activities = () => ({skipped: [{uid: 'u4', index: -1, name: 'Closing'}]});
    ajax.handlers.local_coursegen_template_review_feedback = () => ({ok: true});
    stream = await import('../../amd/src/local/courseai/template/generation_stream.js');
    stream.abortGenerationView('');
});

afterEach(() => {
    forgetActivityNotes();
    clearRowLabels();
});

const context = {template: 'T', language: 'es', syllabus: '', instruction: ''};
const notes = () => turns.filter((turn) => turn.note);
const userTurns = () => turns.filter((turn) => turn.actor === 'user').map((turn) => turn.message);
const card = () => findAll(doc.elements.cgNoticeDock, (node) => node.id === 'cgRetryCard')[0];
const buttonOf = (label) => findAll(card(), (node) => node.tag === 'button' && node.textContent === label)[0];
const counterOf = () => findAll(card(), (node) => node.dataset?.region === 'local_coursegen/template/manual-retry-count')[0];
const callsOf = (name) => ajax.calls.filter((call) => call.methodname === name);
const say = (source, payload) => source.emit('message', payload);
const retry = (source, attempt) => say(source, {
    type: 'activity_retry', uid: 'u4', name: 'Closing', attempt, of: 10, seconds: 0, code: 'invalid_answer',
});
const giveUp = (source) => say(source, {type: 'activity_progress_failed', uid: 'u4', name: 'Closing', code: 'invalid_answer'});
const failRun = (source) => say(source, {type: 'failed', message: 'x', code: 'generation_failed', retriable: true});

/** A run that gave up on 'Closing' after its retries, with the card that offers to try again. */
const givenUpRun = async() => {
    const run = stream.runGenerationStream('/relay', async() => ({courseurl: '/course'}), 7, context);
    run.catch(() => undefined);
    await settle();
    const source = RelaySource.instances[0];
    retry(source, 1);
    retry(source, 2);
    giveUp(source);
    failRun(source);
    await settle();
};

test('template (a): an activity tried again three times has one entry in the thread, changed in place', async() => {
    stream.runGenerationStream('/relay', async() => ({}), 7, context).catch(() => undefined);
    await settle();
    const source = RelaySource.instances[0];
    retry(source, 1);
    await settle();
    retry(source, 2);
    await settle();
    retry(source, 3);
    await settle();

    assert.equal(notes().length, 1, 'one entry for the activity, not one per retry');
    assert.ok(notes()[0].message.startsWith(RETRYING), 'it tells the retry, its wait and the last problem');
    assert.equal(notes()[0].kind, 'info');
});

test('template (a): the entry of the retries leaves the thread once the activity is generated', async() => {
    stream.runGenerationStream('/relay', async() => ({}), 7, context).catch(() => undefined);
    await settle();
    const source = RelaySource.instances[0];
    retry(source, 1);
    await settle();
    say(source, {type: 'activity_progress_done', uid: 'u4'});
    await settle();

    assert.deepEqual(notes(), []);
});

test('template (b): a give-up turns the entry into one failure message, worded as not generated', async() => {
    await givenUpRun();

    assert.equal(notes().length, 1);
    assert.equal(notes()[0].kind, 'danger');
    assert.ok(notes()[0].message.startsWith(FAILED));
});

test('template (b): the manual retry that generates it turns that message into a resolved note', async() => {
    await givenUpRun();
    buttonOf(RETRY_LABEL).click();
    await settle();
    const source = RelaySource.instances[1];
    say(source, {type: 'activity_progress_start', uid: 'u4', name: 'Closing'});
    say(source, {type: 'activity_progress_done', uid: 'u4'});
    await settle();

    assert.equal(notes().length, 1, 'still one message for the activity');
    assert.equal(notes()[0].kind, 'success', 'no longer an error');
    assert.ok(notes()[0].message.startsWith(RESOLVED), 'it says it was generated on the manual retry');
});

test('template (c): a manual retry that fails again offers «Intentar de nuevo» again, with its count', async() => {
    await givenUpRun();
    assert.equal(counterOf(), undefined, 'no count before the first manual retry');
    buttonOf(RETRY_LABEL).click();
    await settle();
    assert.deepEqual(userTurns(), [MANUAL + '1'], 'the thread says «Reintento manual 1»');

    const second = RelaySource.instances[1];
    retry(second, 1);
    giveUp(second);
    failRun(second);
    await settle();

    assert.ok(buttonOf(RETRY_LABEL), '«Intentar de nuevo» is offered again');
    assert.equal(counterOf().textContent, MANUAL_FAILED + '1', 'saying which manual retry did not make it');
    assert.equal(notes().length, 1, 'still one message for the activity');
    buttonOf(RETRY_LABEL).click();
    await settle();
    assert.deepEqual(userTurns(), [MANUAL + '1', MANUAL + '2'], 'the count goes on');
});

test('template S11: the card offers to go on without the activities, which sets them aside and opens the stream', async() => {
    await givenUpRun();
    buttonOf(SKIP_LABEL).click();
    await settle();

    assert.deepEqual(callsOf('local_coursegen_skip_failed_activities').map((call) => call.args),
        [{sessionid: 7, mode: 'template'}]);
    assert.equal(callsOf('local_coursegen_retry_template_generation').length, 0);
    assert.equal(RelaySource.instances.length, 2, 'the stream opens again');
});

test('template S11: an activity set aside reads «Se omitirá» and its one entry says it will not be created', async() => {
    await givenUpRun();
    buttonOf(SKIP_LABEL).click();
    await settle();
    say(RelaySource.instances[1], {type: 'activity_skipped', uid: 'u4', name: 'Closing', reason: 'not_generated'});
    await settle();

    assert.deepEqual(rowLabelOf('u4'), {kind: 'skipped', text: SKIPPED_LABEL});
    assert.equal(notes().length, 1);
    assert.equal(notes()[0].kind, 'neutral');
    assert.ok(notes()[0].message.startsWith(SKIPPED_NOTE));
});

/** A run at its review, with 'Closing' left out. */
const reviewWithSkipped = async() => {
    stream.runGenerationStream('/relay', async() => ({}), 7, context).catch(() => undefined);
    await settle();
    say(RelaySource.instances[0], {
        type: 'review_needed', generated_activities: [], skipped_activities: [{uid: 'u4', name: 'Closing'}],
    });
    await settle();
};

test('template S11: accepting the review with activities left out lists them in a modal before going on', async() => {
    await reviewWithSkipped();
    doc.elements.cgDecisionAccept.click();
    await settle();

    assert.equal(modals.length, 1, 'the modal is shown');
    assert.equal(modals[0].options.title, 'local_coursegen:courseai_skipped_modal_title');
    assert.match(modals[0].options.body, /<li>Closing<\/li>/, 'listing the activities that will not be created');
    assert.equal(modals[0].options.buttons.save, 'local_coursegen:courseai_skipped_modal_create');
    assert.equal(modals[0].options.buttons.cancel, 'local_coursegen:courseai_skipped_modal_back');
    assert.equal(callsOf('local_coursegen_template_review_feedback').length, 0, 'nothing is sent yet');

    modals[0].save();
    await settle();
    assert.deepEqual(callsOf('local_coursegen_template_review_feedback').map((call) => call.args.action), ['accept']);
});

test('template S11: «Volver» keeps the review, and «Intentar de nuevo» in the modal is a manual retry', async() => {
    await reviewWithSkipped();
    doc.elements.cgDecisionAccept.click();
    await settle();
    modals[0].cancel();
    await settle();
    assert.equal(callsOf('local_coursegen_template_review_feedback').length, 0, 'going back sends nothing');

    doc.elements.cgDecisionAccept.click();
    await settle();
    assert.equal(modals.length, 2, 'accepting again asks again');
    modals[1].click('[data-action="local_coursegen/skipped/retry"]');
    await settle();

    assert.equal(callsOf('local_coursegen_template_review_feedback').length, 0);
    assert.equal(callsOf('local_coursegen_retry_template_generation').length, 1, 'the activities are tried again');
    assert.deepEqual(userTurns(), [MANUAL + '1']);
    assert.equal(RelaySource.instances.length, 2, 'and the stream opens again');
});

test('template S11: accepting a review with nothing left out shows no modal', async() => {
    stream.runGenerationStream('/relay', async() => ({}), 7, context).catch(() => undefined);
    await settle();
    say(RelaySource.instances[0], {type: 'review_needed', generated_activities: []});
    await settle();
    doc.elements.cgDecisionAccept.click();
    await settle();

    assert.equal(modals.length, 0);
    assert.equal(callsOf('local_coursegen_template_review_feedback').length, 1);
});
