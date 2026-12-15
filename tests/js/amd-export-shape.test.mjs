// Moodle's AMD build returns only the default export of a module that has one, so a module that mixes a
// default export with named exports hands `undefined` to every named import in the browser.
import {test} from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const root = path.resolve(import.meta.dirname, '../../amd/src');

const modules = (dir) => fs.readdirSync(dir, {withFileTypes: true}).flatMap((entry) => {
    const full = path.join(dir, entry.name);
    return entry.isDirectory() ? modules(full) : (entry.name.endsWith('.js') ? [full] : []);
});

test('no AMD module mixes a default export with named exports', () => {
    const mixed = modules(root).filter((file) => {
        const source = fs.readFileSync(file, 'utf8');
        const hasDefault = /^export default /m.test(source);
        const hasNamed = /^export (const|let|function|async function|class) /m.test(source) || /^export \{/m.test(source);
        return hasDefault && hasNamed;
    }).map((file) => path.relative(root, file));
    assert.deepEqual(mixed, []);
});
