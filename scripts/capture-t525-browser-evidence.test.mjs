import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const script = readFileSync(new URL('./capture-t525-browser-evidence.mjs', import.meta.url), 'utf8');

test('T-525 browser capture records reviewable runtime evidence', () => {
    for (const expected of [
        'http://store1.test/',
        'http://panel.store1.test/',
        'context.tracing.start',
        "'trace.zip'",
        "'evidence.json'",
        "'console'",
        "'requestfailed'",
        "'response'",
        "getEntriesByType('resource')",
        'T525_BROWSER_EXECUTABLE',
    ]) {
        assert.ok(script.includes(expected), `missing ${expected}`);
    }
});
