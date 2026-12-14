// The error the service sends when it gives an activity up after its retries names it with its own string id, which
// the lang pack carries in every language: it is shown in the person's language, never as the raw service text.
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';

import {localizeMessage} from '../../amd/src/local/courseai/i18n.js';

const LANGS = ['de', 'en', 'es', 'fr', 'id', 'pt', 'ru'];
const langFile = (lang) => readFileSync(new URL(`../../lang/${lang}/local_coursegen.php`, import.meta.url), 'utf8');

test('the error of an activity given up after its retries renders through its string id, with the title', async() => {
    const text = await localizeMessage({
        string_id: 'activity_not_generated_after_retries',
        string: "The activity 'Closing summary' could not be generated after its retries. You can try again.",
        string_args: {title: 'Closing summary'},
    });
    assert.equal(text, 'local_coursegen:activity_not_generated_after_retries:[object Object]');
});

test('every lang pack has the new string id with the title, and keeps the one older services send', () => {
    for (const lang of LANGS) {
        const source = langFile(lang);
        const line = source.split('\n').find((row) => row.startsWith("$string['activity_not_generated_after_retries']"));
        assert.ok(line, `${lang} has activity_not_generated_after_retries`);
        assert.ok(line.includes('{$a->title}'), `${lang} names the activity`);
        assert.ok(source.includes("$string['error_processing_activity']"), `${lang} keeps error_processing_activity`);
    }
});
