// What the picked template says of the guideline: whether the course creator may change it, and which one is tied.
import {test} from 'node:test';
import assert from 'node:assert/strict';

import {applyGuidelineSettings, onGuidelineSettings} from '../../amd/src/local/courseai/template/guideline_settings.js';
import {applyStructureResponse, createTemplateState} from '../../amd/src/local/courseai/template/state.js';

test('a fresh state does not let the course creator change the guideline until a template says so', () => {
    assert.equal(createTemplateState().guidelineallowchange, false);
});

test('a tied instruction the course creator may change comes preselected', () => {
    const state = createTemplateState({guidelineid: 4});
    applyGuidelineSettings(state, {allowchange: true, systeminstructionid: 9});
    assert.equal(state.guidelineallowchange, true);
    assert.equal(state.guidelineid, 9);
});

test('a tied instruction the course creator may not change is the guideline of the run', () => {
    const state = createTemplateState({guidelineid: 4});
    applyGuidelineSettings(state, {allowchange: false, systeminstructionid: 9});
    assert.equal(state.guidelineallowchange, false);
    assert.equal(state.guidelineid, 9);
});

test('no tied instruction and changing allowed keeps what the course creator chose', () => {
    const state = createTemplateState({guidelineid: 4});
    applyGuidelineSettings(state, {allowchange: true, systeminstructionid: 0});
    assert.equal(state.guidelineallowchange, true);
    assert.equal(state.guidelineid, 4);
});

test('no tied instruction and changing not allowed leaves the run without guideline', () => {
    const state = createTemplateState({guidelineid: 4});
    applyGuidelineSettings(state, {allowchange: false, systeminstructionid: 0});
    assert.equal(state.guidelineallowchange, false);
    assert.equal(state.guidelineid, 0);
});

test('a response without the settings neither allows changing nor keeps a guideline', () => {
    const state = createTemplateState({guidelineid: 4});
    applyGuidelineSettings(state, undefined);
    assert.equal(state.guidelineallowchange, false);
    assert.equal(state.guidelineid, 0);
    applyGuidelineSettings(state, {allowchange: false, systeminstructionid: 'x'});
    assert.equal(state.guidelineid, 0);
});

test('the structure response applies the settings and tells the listener', () => {
    const state = createTemplateState();
    const seen = [];
    onGuidelineSettings((applied) => seen.push(applied.guidelineid));
    applyStructureResponse(state, {sections: [], guideline: {allowchange: true, systeminstructionid: 3}});
    onGuidelineSettings(null);
    applyStructureResponse(state, {sections: [], guideline: {allowchange: false, systeminstructionid: 0}});
    assert.deepEqual(seen, [3]);
    assert.equal(state.guidelineid, 0);
    assert.equal(state.guidelineallowchange, false);
});
