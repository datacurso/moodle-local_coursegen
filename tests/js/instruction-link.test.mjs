// The link of the template form that opens the selected system instruction in its edit page.
import {test} from 'node:test';
import assert from 'node:assert/strict';

import {editUrl} from '../../amd/src/local/template/instruction_link.js';

const BASE = 'http://example.test/local/coursegen/edit_system_instruction.php';

test('a selected instruction opens its own edit page', () => {
    assert.equal(editUrl(BASE, '3'), `${BASE}?id=3`);
});

test('no instruction selected gives no address, so the link is hidden', () => {
    assert.equal(editUrl(BASE, '0'), '');
    assert.equal(editUrl(BASE, ''), '');
    assert.equal(editUrl(BASE, 'abc'), '');
});
