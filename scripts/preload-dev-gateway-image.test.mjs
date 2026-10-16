import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const script = readFileSync(new URL('./preload-dev-gateway-image.ps1', import.meta.url), 'utf8');

test('gateway pre-load requires an approved archive, checksum, and exact project tag', () => {
    assert.match(script, /Get-FileHash/);
    assert.match(script, /SHA256/);
    assert.match(script, /caddy:2\.9-alpine/);
    assert.match(script, /docker load --input/);
    assert.match(script, /docker image inspect/);
});
