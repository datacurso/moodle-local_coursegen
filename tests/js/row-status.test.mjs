// The preview rows keep the state of their generation (waiting, writing, done) across every re-render of the structure,
// and the review marks every written activity as done, whether or not it was counted before.
import {test, beforeEach} from 'node:test';
import assert from 'node:assert/strict';

import {makeDocument, makeElement} from './fake-dom.mjs';
import Templates from 'core/templates';
import {applyEvent} from '../../amd/src/local/courseai/template/generation_events.js';
import {renderStructure} from '../../amd/src/local/courseai/template/render.js';
import {forgetRowStatuses} from '../../amd/src/local/courseai/template/row_status.js';

let rows;

const drawRows = (uids) => {
    rows = new Map(uids.map((uid) => [uid, makeElement(uid)]));
};

beforeEach(() => {
    globalThis.document = makeDocument();
    forgetRowStatuses();
    drawRows(['a', 'b']);
    document.querySelector = (selector) => rows.get(/"(.+)"/.exec(selector)?.[1]) || null;
    document.querySelectorAll = () => [...rows.values()];
});

// The structure drawn again: the old rows go and new ones, with no class, take their place.
const rerender = async(uids) => {
    const original = Templates.replaceNodeContents;
    Templates.replaceNodeContents = () => drawRows(uids);
    try {
        await renderStructure(makeElement('container'), {sections: []});
    } finally {
        Templates.replaceNodeContents = original;
    }
};

const classesOf = (uid) => rows.get(uid).className;
const noop = () => undefined;

test('a re-render of the structure gives back to each row the state it had', async() => {
    const progress = {total: 2, done: 0};
    applyEvent({type: 'activity_progress_init', total: 2}, progress, noop);
    applyEvent({type: 'activity_progress_start', uid: 'a'}, progress, noop);
    applyEvent({type: 'activity_progress_done', uid: 'a'}, progress, noop);
    applyEvent({type: 'activity_progress_start', uid: 'b'}, progress, noop);

    await rerender(['a', 'b']);

    assert.equal(classesOf('a'), 'cg-gen-done');
    assert.equal(classesOf('b'), 'cg-gen-active');
});

test('the review marks as done an activity that was counted but whose row was drawn again without a state', () => {
    const progress = {total: 2, done: 0};
    applyEvent({type: 'activity_progress_init', total: 2}, progress, noop);
    applyEvent({type: 'activity_progress_done', uid: 'a'}, progress, noop);
    // The structure was drawn again: the row lost its class.
    drawRows(['a', 'b']);

    applyEvent({type: 'review_needed', generated_activities: [{uid: 'a'}, {uid: 'b'}]}, progress, noop);

    assert.equal(classesOf('a'), 'cg-gen-done');
    assert.equal(classesOf('b'), 'cg-gen-done');
    assert.equal(progress.done, 2);
});

test('a row drawn after the review for a uid the review named is still done', async() => {
    const progress = {total: 1, done: 0};
    applyEvent({type: 'review_needed', generated_activities: [{uid: 'copy-1'}]}, progress, noop);
    await rerender(['copy-1']);

    assert.equal(classesOf('copy-1'), 'cg-gen-done');
});

test('a new run forgets what the rows of the previous one had', async() => {
    const progress = {total: 1, done: 0};
    applyEvent({type: 'activity_progress_done', uid: 'a'}, progress, noop);
    forgetRowStatuses();
    await rerender(['a']);

    assert.equal(classesOf('a'), '');
});
