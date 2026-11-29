// Free course page: an activity that is retried says so on its card (several at once when several retry), one that
// still fails says it was not generated (no check, not counted as written), the run-level "service busy" waits stay
// visible while the course is written, and the end of the run lists the activities that could not be generated.
import {test, beforeEach} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';

import {makeDocument, makeElement, findAll} from './fake-dom.mjs';
import {state as indicator} from './stubs/feedback-progress.mjs';
import {createGenerationTracker, markAllTrackerActivitiesDone, updateGeneratingProgressFromStructuredState}
    from '../../amd/src/local/courseai/stream/tracker.js';
import {renderGenerationTracker} from '../../amd/src/local/courseai/stream/tracker-renderer.js';
import {
    handleActivityProgressInit,
    handleActivityProgressStart,
    handleActivityProgressDone,
    handleActivityProgressFailed,
    handleActivityRetrying,
} from '../../amd/src/local/courseai/stream/handlers-progress.js';
import {reportNotGenerated, notGeneratedMarkdown} from '../../amd/src/local/courseai/stream/not-generated.js';
import {isRunRetryStatus, showRunRetryNotice, clearRunRetryNotice}
    from '../../amd/src/local/courseai/stream/retry-notices.js';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

const TITLES = ['Welcome forum', 'Intro quiz', 'Final task'];

let rows = null;
let ctx = null;
let progress = null;
let turns = null;

const retrying = (index, attempt, extra = {}) => ({
    type: 'activity_retrying',
    index,
    title: TITLES[index],
    message: {
        string_id: 'activity_retrying',
        string: `Trying ${TITLES[index]} again`,
        string_args: {title: TITLES[index], attempt, total: 3},
    },
    ...extra,
});

const failed = (index) => ({
    type: 'activity_progress_failed',
    index,
    title: TITLES[index],
    message: {string_id: 'activity_not_generated', string: 'x', string_args: {title: TITLES[index]}},
});

/** The note shown on a card, or null when the card has none. */
const noteOf = (row) => {
    const notes = findAll(row, (node) => node !== row && node.classList
        && node.classList.contains('cg-course-activity-note'));
    assert.ok(notes.length <= 1, 'a card never shows two notes');
    return notes[0] || null;
};

const textsOf = (node) => findAll(node, (child) => child !== node).map((child) => child.textContent).join(' | ');

beforeEach(() => {
    const doc = makeDocument();
    globalThis.document = doc;
    globalThis.window = {getComputedStyle: () => ({display: 'block'})};
    indicator.shown = false;
    indicator.text = '';
    rows = {};
    const root = doc.getElementById('prvSections');
    root.querySelector = (selector) => {
        const match = /data-activity-id="([^"]+)"/.exec(selector);
        if (!match) {
            return null;
        }
        return rows[match[1]] || null;
    };
    const activities = TITLES.map((title, i) => ({id: `a${i}`, title, activity_type: 'forum'}));
    activities.forEach((activity) => {
        rows[activity.id] = makeElement(`row-${activity.id}`);
    });
    const state = {
        currentStage: 'generating',
        latestInitialSections: [{name: 'Unit 1', activities}],
    };
    state.generationTracker = createGenerationTracker(state, {courseai_section_label: 'Unit'});
    progress = [];
    turns = [];
    const stepsUi = {setProgress: (value) => progress.push(value)};
    ctx = {
        state,
        stepsUi,
        texts: {courseai_finalizing_course: 'Finalizing'},
        localizeMessage: async(message) => `${message.string_id}(${JSON.stringify(message.string_args || {})})`,
        updateProgress: () => updateGeneratingProgressFromStructuredState(state, stepsUi),
        renderTracker: () => renderGenerationTracker(state),
        markAllDone: () => markAllTrackerActivitiesDone(state, () => renderGenerationTracker(state)),
        emitLog: (turn) => turns.push(turn),
        prvHeaderSub: doc.getElementById('prvHeaderSub'),
    };
    handleActivityProgressInit({type: 'activity_progress_init', total: 3}, ctx);
});

test('two activities retrying at the same time both show that they are being retried, with their attempt', async() => {
    handleActivityProgressStart({index: 0}, ctx);
    handleActivityProgressStart({index: 2}, ctx);
    await handleActivityRetrying(retrying(0, 2), ctx);
    await handleActivityRetrying(retrying(2, 2), ctx);

    [rows.a0, rows.a2].forEach((row, i) => {
        assert.ok(row.classList.contains('cg-course-retry'), 'the card is marked as retrying');
        assert.ok(row.classList.contains('cg-gen-active'), 'still visibly in progress');
        assert.ok(!row.classList.contains('cg-gen-done'));
        assert.ok(!row.classList.contains('cg-course-failed'), 'a retry is not an error');
        const note = noteOf(row);
        assert.ok(note, 'the card shows a note');
        assert.ok(note.classList.contains('cg-course-retry-note'));
        const text = textsOf(note);
        assert.match(text, /activity_retrying_label/, 'friendly "Retrying…" badge');
        assert.match(text, /activity_retrying\(/, 'the localized retry text');
        assert.match(text, new RegExp(TITLES[i * 2]));
        assert.match(text, /"attempt":2/);
    });
    assert.equal(noteOf(rows.a1), null, 'an activity that is not retrying shows nothing');
});

test('a repeated retry updates the same note with the higher attempt and the wait', async() => {
    await handleActivityRetrying(retrying(1, 2), ctx);
    const wait = retrying(1, 3);
    wait.message = {string_id: 'activity_retrying_wait', string: 'w',
        string_args: {title: TITLES[1], attempt: 3, total: 3, seconds: 20}};
    await handleActivityRetrying(wait, ctx);
    const text = textsOf(noteOf(rows.a1));
    assert.match(text, /activity_retrying_wait/);
    assert.match(text, /"attempt":3/);
    assert.match(text, /"seconds":20/);
});

test('a retry without a message still shows a retry text built from the event', async() => {
    await handleActivityRetrying({type: 'activity_retrying', index: 1, title: 'Intro quiz'}, ctx);
    assert.match(textsOf(noteOf(rows.a1)), /activity_retrying\(\{"title":"Intro quiz"/);
});

test('a retrying card goes to done on the next event: the note goes away and it gets the check', async() => {
    await handleActivityRetrying(retrying(0, 2), ctx);
    handleActivityProgressStart({index: 0}, ctx);
    assert.ok(rows.a0.classList.contains('cg-course-retry'), 'a start while retrying keeps the retry visible');
    handleActivityProgressDone({index: 0}, ctx);
    assert.ok(rows.a0.classList.contains('cg-gen-done'));
    assert.ok(!rows.a0.classList.contains('cg-course-retry'));
    assert.equal(noteOf(rows.a0), null);
    assert.equal(ctx.state.activityProgressDone, 1);
});

test('a failed activity is not generated: no check, its own note, and it is not counted as written', async() => {
    await handleActivityRetrying(retrying(1, 3), ctx);
    await handleActivityProgressFailed(failed(1), ctx);

    assert.ok(rows.a1.classList.contains('cg-course-failed'));
    assert.ok(!rows.a1.classList.contains('cg-gen-done'), 'no check mark');
    assert.ok(!rows.a1.classList.contains('cg-gen-active'));
    assert.ok(!rows.a1.classList.contains('cg-course-retry'));
    const note = noteOf(rows.a1);
    assert.ok(note.classList.contains('cg-course-failed-note'));
    assert.match(textsOf(note), /activity_not_generated_label/);
    assert.match(textsOf(note), /activity_not_generated\(\{"title":"Intro quiz"\}\)/);
    assert.equal(ctx.state.activityProgressDone, 0, 'a failed activity is not counted as done');
    assert.equal(ctx.state.generationTracker.flat[1].status, 'failed');
});

test('a repeated failure, or a late retry, does not change a finished card', async() => {
    await handleActivityProgressFailed(failed(1), ctx);
    await handleActivityProgressFailed(failed(1), ctx);
    await handleActivityRetrying(retrying(1, 3), ctx);
    assert.ok(rows.a1.classList.contains('cg-course-failed'));
    handleActivityProgressDone({index: 0}, ctx);
    await handleActivityRetrying(retrying(0, 2), ctx);
    assert.ok(rows.a0.classList.contains('cg-gen-done'));
    assert.equal(noteOf(rows.a0), null);
});

test('an event for an index outside the course is ignored', async() => {
    await handleActivityRetrying(retrying(9, 2), ctx);
    await handleActivityProgressFailed({index: -1}, ctx);
    assert.equal(ctx.state.activityProgressDone, 0);
    Object.values(rows).forEach((row) => assert.equal(noteOf(row), null));
});

test('the bar and the header treat a failed activity as finished, so the run is not stuck', async() => {
    handleActivityProgressDone({index: 0}, ctx);
    handleActivityProgressDone({index: 2}, ctx);
    assert.equal(progress.at(-1), 59);
    await handleActivityProgressFailed(failed(1), ctx);
    assert.equal(progress.at(-1), 90, 'every activity is finished');
    assert.equal(ctx.prvHeaderSub.textContent, 'Finalizing');
    assert.equal(ctx.state.activityProgressDone, 2);
});

test('the end of the run keeps a failed card as not generated and finishes the others', async() => {
    await handleActivityRetrying(retrying(0, 2), ctx);
    await handleActivityProgressFailed(failed(1), ctx);
    ctx.markAllDone();
    assert.equal(ctx.state.generationTracker.flat[1].status, 'failed');
    assert.ok(rows.a1.classList.contains('cg-course-failed'));
    assert.ok(rows.a0.classList.contains('cg-gen-done'));
    assert.equal(noteOf(rows.a0), null);
});

test('completed with activities not generated shows one friendly list with the heading and the hint', async() => {
    await handleActivityProgressFailed(failed(1), ctx);
    await reportNotGenerated({type: 'completed', not_generated: [
        {index: 1, title: 'Intro quiz', activity_type: 'quiz'},
        {index: 2, title: 'Final *task*', activity_type: 'assign'},
    ]}, ctx);
    assert.equal(turns.length, 1);
    const [turn] = turns;
    assert.equal(turn.markdown, true);
    assert.notEqual(turn.kind, 'danger', 'friendly, not an alarm');
    assert.match(turn.message, /activity_not_generated_heading/);
    assert.match(turn.message, /activity_not_generated_hint/);
    assert.match(turn.message, /- Intro quiz/);
    assert.match(turn.message, /- Final \\\*task\\\*/, 'titles are shown as text, never as formatting');
    assert.ok(rows.a2.classList.contains('cg-course-failed'), 'a card the stream did not mark is marked now');
    assert.equal(ctx.state.generationTracker.flat[0].status, 'pending', 'the others are untouched');
});

test('completed with an empty or missing list shows nothing new', async() => {
    await reportNotGenerated({type: 'completed', not_generated: []}, ctx);
    await reportNotGenerated({type: 'completed'}, ctx);
    await reportNotGenerated({type: 'completed', not_generated: 'nope'}, ctx);
    await reportNotGenerated({type: 'completed', not_generated: [{index: 1}, null]}, ctx);
    assert.equal(turns.length, 0);
    assert.equal(rows.a1.classList.contains('cg-course-failed'), false);
});

test('the list of activities not generated is markdown with one line per title', () => {
    const text = notGeneratedMarkdown('Heading', ['A [b]', 'C'], 'Hint');
    assert.equal(text, '**Heading**\n\n- A \\[b\\]\n- C\n\nHint');
});

test('the service-busy wait stays visible while the course is written and goes away on the next progress', () => {
    ctx.prvHeaderSub.textContent = 'Writing your course';
    assert.equal(isRunRetryStatus({type: 'status', message: {string_id: 'ai_retrying'}}), true);
    assert.equal(isRunRetryStatus({type: 'status', message: {string_id: 'generating_activity'}}), false);
    assert.equal(isRunRetryStatus({type: 'status'}), false);
    assert.equal(isRunRetryStatus(null), false);

    showRunRetryNotice(ctx, 'The AI service is busy: retry 1 of 3');
    assert.equal(indicator.shown, true);
    assert.equal(indicator.text, 'The AI service is busy: retry 1 of 3');
    assert.equal(ctx.prvHeaderSub.textContent, 'The AI service is busy: retry 1 of 3');
    showRunRetryNotice(ctx, 'The AI service is busy: retry 2 of 3');
    assert.equal(ctx.prvHeaderSub.textContent, 'The AI service is busy: retry 2 of 3');

    handleActivityProgressDone({index: 0}, ctx);
    assert.equal(indicator.shown, false);
    assert.equal(ctx.prvHeaderSub.textContent, 'Writing your course', 'the header text from before comes back');
    clearRunRetryNotice(ctx);
    assert.equal(ctx.prvHeaderSub.textContent, 'Writing your course');
});

test('the stream routes the retry event, keeps retry statuses visible and reports what was not generated', () => {
    const handlers = read('amd/src/local/courseai/stream/handlers.js');
    assert.match(handlers, /activity_retrying: handleActivityRetrying/);
    const status = read('amd/src/local/courseai/stream/handlers-lifecycle.js');
    assert.match(status, /isRunRetryStatus\(data\)/);
    assert.match(status, /showRunRetryNotice\(/);
    const terminal = read('amd/src/local/courseai/stream/handlers-terminal.js');
    assert.match(terminal, /await reportNotGenerated\(data, ctx\)/);
});
