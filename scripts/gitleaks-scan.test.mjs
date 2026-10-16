import assert from 'node:assert/strict';
import { mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { spawnSync } from 'node:child_process';

const tempRoot = mkdtempSync(join(tmpdir(), 'beta-bos-gitleaks-'));
const marker = join(tempRoot, 'fallback-hit.txt');

const result = spawnSync(process.execPath, ['scripts/gitleaks-scan.mjs'], {
    cwd: process.cwd(),
    env: {
        ...process.env,
        GITLEAKS_BIN: 'gitleaks-not-installed',
        SECRET_SCAN_MARKER: marker,
    },
    encoding: 'utf8',
});

assert.equal(result.status, 0, result.stderr);
assert.match(result.stdout, /Secret scan passed for \d+ tracked files\./);

rmSync(tempRoot, { recursive: true, force: true });
