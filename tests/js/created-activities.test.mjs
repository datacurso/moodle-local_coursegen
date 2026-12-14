// The free course says what was really created: the counts come from the course Moodle built, not from the plan,
// the activities that could not be created are listed with why, and "Try again" creates only those.
import {test, beforeEach} from 'node:test';
import assert from 'node:assert/strict';

import {makeDocument, makeElement, findAll, buttons, settle} from './fake-dom.mjs';
import {buildCompletionSummary} from '../../amd/src/local/courseai/actions/summary.js';
import {showCreatedOutcome} from '../../amd/src/local/courseai/actions/created-activities.js';

const texts = {
    courseai_completion_title: 'Course generated successfully!',
    courseai_completion_title_partial: 'The course was created, but some activities are missing',
    courseai_completion_summary_no_images: 'Created {activities} activities in {units} sections.',
    courseai_completion_summary_with_images: 'Created {activities} activities in {units} sections and {images} images.',
    courseai_completion_summary_none: 'The course was created, but none of its activities could be created.',
    courseai_completion_failed_title: 'Could not be created:',
    courseai_completion_failed_retry: 'Try again',
    courseai_completion_failed_retrying: 'Trying again…',
    courseai_completion_failed_retry_error: 'Trying again did not work:',
};
const formatTemplate = (template, values) => template.replace(/\{(\w+)\}/g, (_, key) => String(values[key]));

// The plan promised 5 activities in 2 sections.
const planState = () => ({
    withImages: false,
    completionStats: {units: 2, activities: 5, images: 0},
});

const elements = () => ({
    title: makeElement('completionTitle'),
    summary: makeElement('completionSummary'),
    failedBox: makeElement('completionFailed'),
});

const texts0 = (root) => findAll(root, (node) => node.tag === 'li').map((node) => node.textContent);

beforeEach(() => {
    globalThis.document = makeDocument();
});

test('the summary counts what was created, not what was planned', () => {
    const result = {createdactivities: 3, createdsections: 1, failedactivities: []};
    assert.equal(buildCompletionSummary(planState(), texts, formatTemplate, result), 'Created 3 activities in 1 sections.');
});

test('a course where no activity could be created does not say it created any', () => {
    const result = {createdactivities: 0, createdsections: 0, failedactivities: [{key: 'a', title: 'Quiz', reason: 'r'}]};
    assert.equal(
        buildCompletionSummary(planState(), texts, formatTemplate, result),
        'The course was created, but none of its activities could be created.'
    );
});

test('a result that does not report counts (template, older server) keeps the stored stats', () => {
    assert.equal(buildCompletionSummary(planState(), texts, formatTemplate, {success: true}), 'Created 5 activities in 2 sections.');
});

test('images are only claimed when every activity was created', () => {
    const state = {withImages: true, completionStats: {units: 2, activities: 5, images: 4}};
    const partial = {createdactivities: 4, createdsections: 2, failedactivities: [{key: 'q', title: 'Quiz', reason: 'r'}]};
    assert.equal(buildCompletionSummary(state, texts, formatTemplate, partial), 'Created 4 activities in 2 sections.');
    const whole = {createdactivities: 5, createdsections: 2, failedactivities: []};
    assert.equal(buildCompletionSummary(state, texts, formatTemplate, whole), 'Created 5 activities in 2 sections and 4 images.');
});

test('a complete creation shows the success title and no failed list', () => {
    const els = elements();
    const failed = showCreatedOutcome({
        result: {createdactivities: 5, createdsections: 2, failedactivities: []},
        state: planState(), texts, formatTemplate, elements: els, retry: async() => assert.fail('nothing to retry'),
    });
    assert.equal(failed, 0);
    assert.equal(els.title.textContent, 'Course generated successfully!');
    assert.equal(els.failedBox.hidden, true);
    assert.equal(els.failedBox.children.length, 0);
});

test('the activities that failed are listed with why, under a title that does not celebrate', () => {
    const els = elements();
    const failed = showCreatedOutcome({
        result: {
            createdactivities: 3,
            createdsections: 2,
            failedactivities: [
                {key: 'u1', title: 'Quiz 1', reason: 'Its files are no longer available.'},
                {key: 'u2', title: 'Forum', reason: 'Moodle could not save it.'},
            ],
        },
        state: planState(), texts, formatTemplate, elements: els, retry: async() => null,
    });
    assert.equal(failed, 2);
    assert.equal(els.title.textContent, 'The course was created, but some activities are missing');
    assert.equal(els.summary.textContent, 'Created 3 activities in 2 sections.');
    assert.equal(els.failedBox.hidden, false);
    assert.ok(findAll(els.failedBox, (node) => node.textContent === 'Could not be created:').length === 1);
    assert.deepEqual(texts0(els.failedBox), ['«Quiz 1»: Its files are no longer available.', '«Forum»: Moodle could not save it.']);
    assert.deepEqual(buttons(els.failedBox).map((button) => button.textContent), ['Try again']);
});

test('trying again sends only the failed ones and shows what the course has now', async() => {
    const els = elements();
    const sent = [];
    const retry = async(keys) => {
        sent.push(keys);
        return {createdactivities: 4, createdsections: 2, failedactivities: [{key: 'u2', title: 'Forum', reason: 'Again.'}]};
    };
    showCreatedOutcome({
        result: {
            createdactivities: 3,
            createdsections: 2,
            failedactivities: [{key: 'u1', title: 'Quiz 1', reason: 'r1'}, {key: 'u2', title: 'Forum', reason: 'r2'}],
        },
        state: planState(), texts, formatTemplate, elements: els, retry,
    });
    buttons(els.failedBox)[0].click();
    await settle();
    assert.deepEqual(sent, [['u1', 'u2']]);
    assert.equal(els.summary.textContent, 'Created 4 activities in 2 sections.');
    assert.deepEqual(texts0(els.failedBox), ['«Forum»: Again.']);

    // When the last one is created the list goes away and the title stops saying something is missing.
    const done = async(keys) => {
        sent.push(keys);
        return {createdactivities: 5, createdsections: 2, failedactivities: []};
    };
    showCreatedOutcome({
        result: {createdactivities: 4, createdsections: 2, failedactivities: [{key: 'u2', title: 'Forum', reason: 'Again.'}]},
        state: planState(), texts, formatTemplate, elements: els, retry: done,
    });
    buttons(els.failedBox)[0].click();
    await settle();
    assert.deepEqual(sent[1], ['u2']);
    assert.equal(els.failedBox.hidden, true);
    assert.equal(els.title.textContent, 'Course generated successfully!');
    assert.equal(els.summary.textContent, 'Created 5 activities in 2 sections.');
});

test('a retry that cannot run says so and lets the person try again', async() => {
    const els = elements();
    let calls = 0;
    const retry = async() => {
        calls++;
        throw new Error('The AI service did not answer.');
    };
    showCreatedOutcome({
        result: {createdactivities: 0, createdsections: 0, failedactivities: [{key: 'u1', title: 'Quiz 1', reason: 'r1'}]},
        state: planState(), texts, formatTemplate, elements: els, retry,
    });
    const button = buttons(els.failedBox)[0];
    button.click();
    await settle();
    assert.equal(calls, 1);
    assert.equal(button.disabled, false);
    assert.equal(button.textContent, 'Try again');
    const error = findAll(els.failedBox, (node) => node.textContent === 'Trying again did not work: The AI service did not answer.');
    assert.equal(error.length, 1);
    assert.deepEqual(texts0(els.failedBox), ['«Quiz 1»: r1']);
});
