// Every activity the service is trying again shows it, by name and with its attempt, several at the same time when
// several retry; the next done or failed event of that activity replaces it, and a failed one says it was not generated.
import {test, beforeEach} from 'node:test';
import assert from 'node:assert/strict';

import {makeDocument, makeElement, settle} from './fake-dom.mjs';
import {applyEvent} from '../../amd/src/local/courseai/template/generation_events.js';

const BOX_ID = 'cgTemplateRetryBox';

/** A row of the activities panel whose querySelector finds its children by class. */
const makeRow = (uid) => {
    const row = makeElement('');
    row.uid = uid;
    row.classList.add('courseai-checklist-item', 'is-loading');
    row.querySelector = (selector) => {
        const name = selector.replace(/^\./, '');
        return row.children.find((child) => child.classList.contains(name)) || null;
    };
    return row;
};

let rows = {};
let badges = {};

/** The badge of an activity card of the course structure in the centre ("The AI will generate it"). */
const makeBadge = () => {
    const badge = makeElement('');
    badge.textContent = 'La IA la generará';
    badge.title = 'tip';
    return badge;
};

beforeEach(() => {
    globalThis.document = makeDocument();
    rows = {a: makeRow('a'), b: makeRow('b')};
    badges = {a: makeBadge(), b: makeBadge()};
    document.querySelectorAll = (selector) => {
        const card = /data-generation-uid="([^"]+)"\] \.cg-tpl-instance-badge/.exec(selector);
        if (card) {
            return badges[card[1]] ? [badges[card[1]]] : [];
        }
        const match = /data-progress-uid="([^"]+)"/.exec(selector);
        return match && rows[match[1]] ? [rows[match[1]]] : [];
    };
});

const retrying = (uid, title, stringId = 'activity_retrying', extra = {}) => ({
    type: 'activity_retrying',
    index: 0,
    uid,
    cmid: -1,
    name: title,
    resource_type: 'h5pactivity',
    section: 1,
    message: {string_id: stringId, string: 'English', string_args: {title, attempt: 2, total: 3, ...extra}},
});

const notesOf = (node) => node.children.filter((child) => child.classList.contains('cg-template-retry'));
const textOf = (note, part) => note.children.find((child) => child.classList.contains(part))?.textContent;

/** Run the events of a pass in which a and b are being written. */
const start = (progress, paint) => {
    applyEvent({type: 'activity_progress_init', total: 2}, progress, paint);
    applyEvent({type: 'activity_progress_start', uid: 'a', name: 'Book'}, progress, paint);
    applyEvent({type: 'activity_progress_start', uid: 'b', name: 'Quiz'}, progress, paint);
};

test('two activities retrying at once both show the retrying state with their translated sentence', async() => {
    const progress = {total: 0, done: 0};
    start(progress, () => undefined);
    applyEvent(retrying('a', 'Book'), progress, () => undefined);
    applyEvent(retrying('b', 'Quiz', 'activity_retrying_wait', {seconds: 20}), progress, () => undefined);
    await settle();

    const box = document.getElementById(BOX_ID);
    assert.equal(box.hidden, false, 'the retries are in view in the thread');
    const notes = notesOf(box);
    assert.equal(notes.length, 2, 'one line per retrying activity');
    assert.ok(notes.every((note) => note.classList.contains('is-retrying')));
    assert.equal(textOf(notes[0], 'cg-template-retry-badge'), 'local_coursegen:activity_retrying_label');
    assert.equal(textOf(notes[0], 'cg-template-retry-text'), 'local_coursegen:activity_retrying');
    assert.equal(textOf(notes[1], 'cg-template-retry-text'), 'local_coursegen:activity_retrying_wait');
    for (const uid of ['a', 'b']) {
        assert.ok(rows[uid].classList.contains('cg-template-retry-row'), `row ${uid} is marked as retrying`);
        assert.ok(rows[uid].classList.contains('is-loading'), `row ${uid} is still in progress, not an error`);
        assert.equal(notesOf(rows[uid]).length, 1, `row ${uid} carries one retry line`);
    }
});

test('a higher attempt of the same activity updates its line instead of adding another', async() => {
    const progress = {total: 0, done: 0};
    start(progress, () => undefined);
    applyEvent(retrying('a', 'Book'), progress, () => undefined);
    applyEvent(retrying('a', 'Book', 'activity_retrying', {attempt: 3}), progress, () => undefined);
    await settle();

    assert.equal(notesOf(document.getElementById(BOX_ID)).length, 1);
    assert.equal(notesOf(rows.a).length, 1);
});

test('done clears the retrying state of that activity only', async() => {
    const progress = {total: 0, done: 0};
    start(progress, () => undefined);
    applyEvent(retrying('a', 'Book'), progress, () => undefined);
    applyEvent(retrying('b', 'Quiz'), progress, () => undefined);
    await settle();
    applyEvent({type: 'activity_progress_done', uid: 'a', name: 'Book'}, progress, () => undefined);
    await settle();

    assert.equal(progress.done, 1, 'the written activity is counted as before');
    assert.ok(!rows.a.classList.contains('cg-template-retry-row'));
    assert.equal(notesOf(rows.a).length, 0, 'no retry line on a written activity');
    assert.equal(notesOf(rows.b).length, 1, 'the other one is still retrying');
    assert.equal(notesOf(document.getElementById(BOX_ID)).length, 1);
});

test('the box hides once no activity is retrying', async() => {
    const progress = {total: 0, done: 0};
    start(progress, () => undefined);
    applyEvent(retrying('a', 'Book'), progress, () => undefined);
    await settle();
    applyEvent({type: 'activity_progress_done', uid: 'a'}, progress, () => undefined);
    await settle();

    assert.equal(document.getElementById(BOX_ID).hidden, true);
});

test('failed clears the retrying state and says the activity was not generated', async() => {
    const progress = {total: 0, done: 0};
    start(progress, () => undefined);
    applyEvent(retrying('a', 'Book'), progress, () => undefined);
    await settle();
    applyEvent({type: 'activity_progress_failed', uid: 'a'}, progress, () => undefined);
    await settle();

    assert.equal(progress.done, 0, 'a failed activity is still not counted');
    assert.ok(!rows.a.classList.contains('cg-template-retry-row'), 'it is no longer retrying');
    const [note] = notesOf(rows.a);
    assert.ok(note.classList.contains('is-failed'));
    assert.equal(textOf(note, 'cg-template-retry-badge'), 'local_coursegen:activity_not_generated_label');
    assert.equal(textOf(note, 'cg-template-retry-text'), 'local_coursegen:activity_not_generated');
    const [boxNote] = notesOf(document.getElementById(BOX_ID));
    assert.ok(boxNote.classList.contains('is-failed'));
});

test('a done event that arrives while a retry sentence is still loading wins', async() => {
    const progress = {total: 0, done: 0};
    start(progress, () => undefined);
    applyEvent(retrying('a', 'Book'), progress, () => undefined);
    applyEvent({type: 'activity_progress_done', uid: 'a'}, progress, () => undefined);
    await settle();

    assert.equal(notesOf(rows.a).length, 0);
    assert.equal(document.getElementById(BOX_ID).hidden, true);
});

test('a run that ends stops showing activities as retrying, and a new pass starts empty', async() => {
    const progress = {total: 0, done: 0};
    start(progress, () => undefined);
    applyEvent(retrying('a', 'Book'), progress, () => undefined);
    applyEvent(retrying('b', 'Quiz'), progress, () => undefined);
    await settle();
    applyEvent({type: 'activity_progress_failed', uid: 'b'}, progress, () => undefined);
    await settle();
    assert.equal(applyEvent({type: 'failed'}, progress, () => undefined), 'failed');
    await settle();

    const notes = notesOf(document.getElementById(BOX_ID));
    assert.equal(notes.length, 1, 'only the activity that was not generated stays');
    assert.ok(notes[0].classList.contains('is-failed'));
    assert.equal(notesOf(rows.a).length, 0);

    applyEvent({type: 'activity_progress_init', total: 2}, progress, () => undefined);
    await settle();
    assert.equal(document.getElementById(BOX_ID).hidden, true);
    assert.equal(notesOf(document.getElementById(BOX_ID)).length, 0);
});

test('the card of the activity in the course structure says it is retrying, then not generated or back to its badge', async() => {
    const progress = {total: 0, done: 0};
    start(progress, () => undefined);
    applyEvent(retrying('a', 'Book'), progress, () => undefined);
    applyEvent(retrying('b', 'Quiz'), progress, () => undefined);
    await settle();
    assert.equal(badges.a.textContent, 'local_coursegen:activity_retrying_label');
    assert.ok(badges.a.classList.contains('cg-tpl-instance-badge--retrying'));
    assert.equal(badges.a.title, 'local_coursegen:activity_retrying');

    applyEvent({type: 'activity_progress_failed', uid: 'a', name: 'Book'}, progress, () => undefined);
    applyEvent({type: 'activity_progress_done', uid: 'b', name: 'Quiz'}, progress, () => undefined);
    await settle();
    assert.equal(badges.a.textContent, 'local_coursegen:activity_not_generated_label', 'the failed card no longer says the AI will generate it');
    assert.ok(badges.a.classList.contains('cg-tpl-instance-badge--failed'));
    assert.ok(!badges.a.classList.contains('cg-tpl-instance-badge--retrying'));
    assert.equal(badges.b.textContent, 'La IA la generará', 'a card written after its retry gets its own badge back');
    assert.equal(badges.b.title, 'tip');
    assert.ok(!badges.b.classList.contains('cg-tpl-instance-badge--retrying'));
});
