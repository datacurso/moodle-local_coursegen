// What the person sees on the activity page while the service retries an activity, and when it still fails after
// its retries: a calm "Retrying…" notice that goes away as soon as the generation moves on, and a friendly
// "could not be generated" message with the Retry button and no technical detail.
import {test, beforeEach} from 'node:test';
import assert from 'node:assert/strict';
import {register} from 'node:module';

// The shared core/str stub has no get_string, which the translation of service messages uses: this file maps core/str
// to a stub that has every export and renders the string id with its arguments, and records what was preloaded.
const CORE_STR = `
    globalThis.preloadedStrings = globalThis.preloadedStrings || [];
    export const getStrings = async(requests) => {
        globalThis.preloadedStrings.push(...requests.map((request) => request.key));
        return requests.map((request) => request.key);
    };
    export const get_strings = getStrings;
    export const getString = async(key, component, args) => key + '|' + JSON.stringify(args || {});
    export const get_string = getString;
`;
const HOOKS = `
    export async function resolve(specifier, context, next) {
        if (specifier === 'core/str') {
            return {url: 'data:text/javascript,' + encodeURIComponent(${JSON.stringify(CORE_STR)}), shortCircuit: true};
        }
        return next(specifier, context);
    }
`;
register('data:text/javascript,' + encodeURIComponent(HOOKS));

const {default: RelaySource} = await import('./stubs/relay-source.mjs');
const {connectStream} = await import('../../amd/src/local/activityai/stream-session.js');
const {retryNoticeHtml, errorAlertHtml, revealNotice} = await import('../../amd/src/local/activityai/run-notices.js');

const RUN_ID = 7;
const UI_TEXTS = {
    activityai_status_generating_content: 'Generating content',
    activityai_status_completed: 'Completed',
    activityai_error_unknown: 'Unknown error',
    activityai_error_disconnected: 'Disconnected',
};
const TEXTS = {
    activity_retrying_label: 'Retrying…',
    activity_not_generated_label: 'Not generated',
    activityai_error_generation_failed: 'We could not generate the activity.',
    activityai_error_high_demand: 'High demand',
    activityai_error_disconnected: 'Disconnected',
    activityai_retry_action: 'Retry',
};

const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

let manager = null;
let created = 0;

const makeManager = () => {
    const runs = new Map();
    runs.set(RUN_ID, {
        id: RUN_ID, phase: 'generation', prompt: 'A quiz', markdown: '', status: 'Writing the activity',
        reviewneeded: false, completed: false, error: '', errorCode: '', retriable: false,
    });
    return {
        state: {runs, session: {streamingurl: 'https://example.test/stream', locked: true, phase: 'generation'}},
        setReadOnly: () => null,
    };
};

const run = () => manager.state.runs.get(RUN_ID);

const openStream = async() => {
    const before = RelaySource.instances.length;
    connectStream(manager, RUN_ID, {
        uiTexts: UI_TEXTS,
        createActivity: async() => {
            created += 1;
        },
        answerQuestions: async() => null,
    });
    while (RelaySource.instances.length === before) {
        await settle();
    }
    return RelaySource.instances[RelaySource.instances.length - 1];
};

const send = (source, payload) => source.onmessage({data: JSON.stringify(payload)});

const retrying = (attempt) => ({
    type: 'status',
    text: `Trying "Quiz" again (attempt ${attempt} of 3).`,
    message: {
        string_id: 'activity_retrying',
        string: `Trying "Quiz" again (attempt ${attempt} of 3).`,
        string_args: {title: 'Quiz', attempt: String(attempt), total: '3'},
    },
});

const notGenerated = {
    type: 'failed',
    message: {
        string_id: 'activity_not_generated',
        string: '"Quiz" could not be generated after several attempts.',
        string_args: {title: 'Quiz'},
    },
    code: 'activity_not_generated',
    retriable: true,
};

beforeEach(() => {
    manager = makeManager();
    created = 0;
});

test('the retry messages of the service are preloaded so they are translated in order', async() => {
    await openStream();

    for (const key of ['ai_retrying', 'activity_retrying', 'activity_retrying_wait', 'activity_not_generated']) {
        assert.ok(globalThis.preloadedStrings.includes(key), `${key} is preloaded`);
    }
});

test('a retry of the activity shows the translated notice and keeps the current step', async() => {
    const source = await openStream();

    send(source, retrying(2));
    await settle();

    assert.equal(run().retrynotice, 'activity_retrying|{"title":"Quiz","attempt":"2","total":"3"}');
    assert.equal(run().status, 'Writing the activity', 'the step being worked on stays as it was');
    assert.equal(run().error, '', 'a retry is not an error');
});

test('each new retry updates the notice with its attempt', async() => {
    const source = await openStream();

    send(source, retrying(2));
    await settle();
    send(source, retrying(3));
    await settle();

    assert.match(run().retrynotice, /"attempt":"3"/);
});

test('a wait of the activity and a busy service are shown as retries too', async() => {
    const source = await openStream();

    send(source, {type: 'status', message: {
        string_id: 'activity_retrying_wait', string: 'busy',
        string_args: {title: 'Quiz', seconds: '10', attempt: '2', total: '3'},
    }});
    await settle();
    assert.match(run().retrynotice, /^activity_retrying_wait\|.*"seconds":"10"/);

    send(source, {type: 'status', message: {
        string_id: 'ai_retrying', string: 'busy', string_args: {retry: '1', total: '3', seconds: '5'},
    }});
    await settle();
    assert.match(run().retrynotice, /^ai_retrying\|/);
});

test('the notice goes away when the generation moves on to a new step', async() => {
    const source = await openStream();

    send(source, retrying(2));
    await settle();
    send(source, {type: 'status', message: {string_id: 'writing_activity', string: 'Writing'}});
    await settle();

    assert.equal(run().retrynotice, '');
    assert.match(run().status, /^writing_activity/);
});

test('the notice goes away when content arrives, even before its translation is ready', async() => {
    const source = await openStream();

    send(source, retrying(2));
    send(source, {type: 'token', text: 'Hello'});
    await settle();

    assert.equal(run().retrynotice, '', 'a late translation does not bring the notice back');
    assert.equal(run().markdown, 'Hello');
});

test('the notice goes away when the activity is completed', async() => {
    const source = await openStream();

    send(source, retrying(2));
    await settle();
    send(source, {type: 'completed', result: {resource_type: 'quiz'}});
    await settle();

    assert.equal(run().retrynotice, '');
    assert.equal(run().completed, true);
    assert.equal(created, 1);
});

test('an activity not generated after its retries is a friendly retriable failure without the notice', async() => {
    const source = await openStream();

    send(source, retrying(3));
    await settle();
    send(source, notGenerated);
    await settle();

    assert.equal(run().retrynotice, '');
    assert.equal(run().errorCode, 'activity_not_generated');
    assert.equal(run().retriable, true);
    assert.equal(run().error, 'activity_not_generated|{"title":"Quiz"}');
    assert.equal(manager.state.session.locked, false);
});

test('a lost connection clears the notice', async() => {
    const source = await openStream();

    send(source, retrying(2));
    await settle();
    source.fail();

    assert.equal(run().retrynotice, '');
    assert.equal(run().errorCode, 'stream_error');
});

test('a status without a message keeps setting the step as before', async() => {
    const source = await openStream();

    send(source, {type: 'status', text: 'Planning'});

    assert.equal(run().status, 'Planning');
    assert.equal(run().retrynotice || '', '');
});

test('the retry notice is a calm status with the Retrying label and the escaped text', () => {
    const html = retryNoticeHtml('Trying <Quiz> again', TEXTS);

    assert.match(html, /data-region="local_coursegen\/activity\/retry-notice"/);
    assert.match(html, /role="status"/);
    assert.match(html, /aria-live="polite"/);
    assert.match(html, /cg-activity-retry/);
    assert.match(html, /Retrying…/);
    assert.match(html, /Trying &lt;Quiz&gt; again/);
    assert.doesNotMatch(html, /alert-danger|alert-warning|exclamation/, 'it does not look like an error');
});

test('there is no retry notice without a retry', () => {
    assert.equal(retryNoticeHtml('', TEXTS), '');
    assert.equal(retryNoticeHtml(undefined, TEXTS), '');
});

test('an activity not generated shows the headline, the activity, the label and the Retry button only', () => {
    const html = errorAlertHtml({
        id: RUN_ID, error: '"Quiz" could not be generated. Nothing was created in its place.',
        errorCode: 'activity_not_generated', retriable: true,
    }, TEXTS);

    assert.match(html, /We could not generate the activity\./);
    assert.match(html, /&quot;Quiz&quot; could not be generated\. Nothing was created in its place\./);
    assert.match(html, /Not generated/);
    assert.match(html, /data-action="local_coursegen\/activity\/retry-run" data-run-id="7"/);
    assert.match(html, /alert-warning/);
    assert.doesNotMatch(html, /alert-danger/);
    assert.doesNotMatch(html, /reference|code:/i, 'no technical detail');
});

test('other failures keep their headlines, detail and buttons', () => {
    const highDemand = errorAlertHtml({id: 1, error: 'Busy', errorCode: 'high_demand', retriable: true}, TEXTS);
    assert.match(highDemand, /High demand/);
    assert.match(highDemand, /Busy/);
    assert.match(highDemand, /retry-run/);
    assert.doesNotMatch(highDemand, /Not generated/);

    const lost = errorAlertHtml({id: 1, error: 'Disconnected', errorCode: 'stream_error', retriable: false}, TEXTS);
    assert.match(lost, /alert-danger/);
    assert.doesNotMatch(lost, /retry-run/);
    assert.equal(lost.split('Disconnected').length - 1, 1, 'a detail equal to the headline is not repeated');

    const other = errorAlertHtml({id: 1, error: 'Oops', errorCode: 'internal_error', retriable: false}, TEXTS);
    assert.match(other, /We could not generate the activity\./);
    assert.match(other, /Oops/);
});

test('a run without an error has no alert', () => {
    assert.equal(errorAlertHtml({id: 1, error: ''}, TEXTS), '');
});

test('the image progress events keep setting the step of the run as before', async() => {
    const texts = {
        ...UI_TEXTS,
        activityai_status_generating_images_progress: 'Images {done} of {total} {missing}',
        activityai_status_generating_images_simple: 'Generating images',
        activityai_status_images_generated: 'Images generated',
    };
    const source = await openStream();
    connectStream(manager, RUN_ID, {uiTexts: texts, createActivity: async() => null, answerQuestions: async() => null});
    while (RelaySource.instances[RelaySource.instances.length - 1] === source) {
        await settle();
    }
    const stream = RelaySource.instances[RelaySource.instances.length - 1];

    send(stream, retrying(2));
    send(stream, {type: 'image_progress_init', total_images: 3});
    assert.equal(run().status, 'Images 0 of 3 {missing}');
    assert.equal(run().retrynotice, '', 'images moving on clears the retry notice');

    send(stream, {type: 'image_progress_init'});
    assert.equal(run().status, 'Generating images');

    send(stream, {type: 'image_progress_tick', done: 5, total: 2});
    assert.equal(run().status, 'Images 5 of 5 {missing}', 'the total is never below what is done');

    send(stream, {type: 'image_progress_tick', done: -1});
    assert.equal(run().status, 'Images 0 of 0 {missing}');

    send(stream, {type: 'image_progress_done'});
    assert.equal(run().status, 'Images generated');
});

test('the retry notice or the failure box is brought into view inside the window', () => {
    const seen = [];
    const notice = {scrollIntoView: (options) => seen.push(options)};
    const wrapper = {querySelector: (selector) => (selector.includes('.cg-activity-retry') ? notice : null)};
    revealNotice(wrapper);
    assert.deepEqual(seen, [{block: 'nearest', behavior: 'smooth'}]);
    assert.doesNotThrow(() => revealNotice({querySelector: () => null}), 'nothing to show is no error');
});
