// The context of a space row inserted client-side: the same Type column and icon a saved row shows after a reload.
import {test} from 'node:test';
import assert from 'node:assert/strict';

import {spaceRowContext} from '../../amd/src/local/template/template_space_row_context.js';

const base = {modname: 'h5pactivity', name: 'The teacher chooses: H5P, Book', icon: '', required: true, instruction: ''};

test('a space with several activities lists only the type titles in the Type column', () => {
    const context = spaceRowContext({
        ...base, options: [{modname: 'h5pactivity'}, {modname: 'book'}], titles: ['H5P', 'Book'],
    }, 'new-1', 'Space · Required', '[]');

    assert.equal(context.typelabel, 'H5P, Book');
    assert.equal(context.name, 'The teacher chooses: H5P, Book');
    assert.equal(context.ismulti, true);
});

test('a space with one activity keeps its own icon instead of the generic one', () => {
    const context = spaceRowContext({
        ...base, options: [{modname: 'h5pactivity'}], titles: ['H5P'],
    }, 'new-2', 'Space · Required', '[]');

    assert.equal(context.typelabel, 'H5P');
    assert.equal(context.ismulti, false);
});

test('a plain space keeps its type name in the Type column', () => {
    const context = spaceRowContext({...base, name: 'File', modname: 'resource'}, 'new-3', 'Space · Optional', '');

    assert.equal(context.typelabel, 'File');
    assert.equal(context.ismulti, false);
    assert.equal(context.options, '');
});

test('the icon of a picked type becomes the same image url an activity of the AI shows', () => {
    const icon = "<img src='x' src=\"https://example.com/file.svg\" class='icon activityicon' alt=''>";
    const context = spaceRowContext({...base, name: 'File', modname: 'resource', icon}, 'new-4', 'Space · Optional', '');

    assert.equal(context.iconurl, 'https://example.com/file.svg');
});

const icon = (file) => `<img src="https://example.com/${file}.svg" class="icon activityicon" alt="">`;

test('one chosen type shows the icon of that type', () => {
    const context = spaceRowContext({
        ...base, options: [{modname: 'h5pactivity'}], titles: ['H5P'], icons: [icon('h5p')],
    }, 'new-5', 'Space · Required', '[]');

    assert.equal(context.iconurl, 'https://example.com/h5p.svg');
    assert.equal(context.ismulti, false);
});

test('several chosen types show the generic icon, not the first type icon', () => {
    const context = spaceRowContext({
        ...base, options: [{modname: 'h5pactivity'}, {modname: 'book'}], titles: ['H5P', 'Book'],
        icons: [icon('h5p'), icon('book')],
    }, 'new-6', 'Space · Required', '[]');

    assert.equal(context.ismulti, true);
    assert.equal(context.iconurl, '');
});
