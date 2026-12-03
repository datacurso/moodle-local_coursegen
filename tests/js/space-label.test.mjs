// The label of a space row: the name of each option, the same rule as template_row_options::space_label().
import {test} from 'node:test';
import assert from 'node:assert/strict';

import {optionLabel, spaceLabel} from '../../amd/src/local/template/template_space_label.js';

test('a named H5P option shows its name followed by the type', () => {
    assert.equal(optionLabel('Tarjetas de estudio: {name}', 'H5P'), 'Tarjetas de estudio H5P');
    assert.equal(optionLabel('Deslizador de imágenes: {name}', 'H5P'), 'Deslizador de imágenes H5P');
});

test('a name equal to or containing its type is used as is', () => {
    assert.equal(optionLabel('Tarea: {name}', 'Tarea'), 'Tarea');
    assert.equal(optionLabel('Mi tarea semanal {N}', 'Tarea'), 'Mi tarea semanal');
});

test('an option without a name, or with only markers, shows the type', () => {
    assert.equal(optionLabel('', 'H5P'), 'H5P');
    assert.equal(optionLabel('{name}', 'H5P'), 'H5P');
    assert.equal(optionLabel(' : {#} ', 'Book'), 'Book');
    assert.equal(optionLabel(undefined, 'Book'), 'Book');
});

test('a plain name gets the type appended', () => {
    assert.equal(optionLabel('Glosario del tema', 'Glossary'), 'Glosario del tema Glossary');
});

test('several options are joined with a comma', () => {
    assert.equal(spaceLabel([
        {name: 'Tarjetas de estudio: {name}', title: 'H5P'},
        {name: 'Tarea: {name}', title: 'Tarea'},
    ]), 'Tarjetas de estudio H5P, Tarea');
});
