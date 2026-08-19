import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import test from 'node:test';

const root = path.resolve(import.meta.dirname, '..');
const restoreScript = 'scripts/restore-redis.sh';

const toWslPath = (value) => {
    const normalized = path.resolve(value).replaceAll('\\', '/');
    const match = normalized.match(/^([A-Za-z]):\/(.*)$/);

    return match ? `/mnt/${match[1].toLowerCase()}/${match[2]}` : normalized;
};

const shellQuote = (value) => `'${String(value).replaceAll("'", "'\\''")}'`;

const withFakeRedis = (failCommand, callback) => {
    const tempRoot = mkdtempSync(path.join(os.tmpdir(), 'beta-bos-redis-'));
    const bin = path.join(tempRoot, 'bin');
    const data = path.join(tempRoot, 'data');
    mkdirSync(bin);
    mkdirSync(data);

    writeFileSync(path.join(bin, 'redis-cli'), `#!/usr/bin/env bash
set -u
if [[ " $* " == *" FLUSHALL "* ]] && [[ "\${FAKE_FAIL_COMMAND:-}" == "FLUSHALL" ]]; then exit 21; fi
if [[ " $* " == *" SHUTDOWN NOSAVE "* ]] && [[ "\${FAKE_FAIL_COMMAND:-}" == "SHUTDOWN" ]]; then exit 22; fi
if [[ " $* " == *" DBSIZE "* ]] && [[ "\${FAKE_FAIL_COMMAND:-}" == "DBSIZE" ]]; then exit 23; fi
if [[ " $* " == *" DBSIZE "* ]]; then echo 1; fi
exit 0
`, { mode: 0o700 });
    writeFileSync(path.join(bin, 'sleep'), '#!/usr/bin/env bash\nexit 0\n', { mode: 0o700 });
    writeFileSync(path.join(tempRoot, 'backup.rdb'), 'non-empty backup');

    try {
        return callback({
            data,
            env: {
                ...process.env,
                BACKUP_FILE: path.join(tempRoot, 'backup.rdb'),
                REDIS_DIR: data,
                REDIS_HOST: '127.0.0.1',
                REDIS_PORT: '6379',
                TARGET_ENV: 'staging',
                FAKE_FAIL_COMMAND: failCommand ?? '',
                PATH: `${bin}${path.delimiter}${process.env.PATH ?? ''}`,
            },
        });
    } finally {
        rmSync(tempRoot, { recursive: true, force: true });
    }
};

const runRestore = ({ env, data }) => {
    try {
        let command;
        let args;
        let options;

        if (process.platform === 'win32') {
            const linuxEnv = {
                BACKUP_FILE: toWslPath(env.BACKUP_FILE),
                REDIS_DIR: toWslPath(env.REDIS_DIR),
                REDIS_HOST: env.REDIS_HOST,
                REDIS_PORT: env.REDIS_PORT,
                TARGET_ENV: env.TARGET_ENV,
                FAKE_FAIL_COMMAND: env.FAKE_FAIL_COMMAND,
                PATH: `${toWslPath(env.PATH.split(path.delimiter)[0])}:/usr/bin:/bin`,
            };
            const assignments = Object.entries(linuxEnv)
                .map(([key, value]) => `${key}=${shellQuote(value)}`)
                .join(' ');

            command = `cd ${shellQuote(toWslPath(root))} && ${assignments} bash ${shellQuote(restoreScript)}`;
            args = ['--exec', 'bash', '-lc', command];
            options = { cwd: root };
        } else {
            command = 'bash';
            args = [restoreScript];
            options = { cwd: root, env };
        }

        const output = execFileSync(process.platform === 'win32' ? 'wsl.exe' : command, args, {
            ...options,
            input: '127.0.0.1:6379\n',
            encoding: 'utf8',
            stdio: ['pipe', 'pipe', 'pipe'],
        });

        return { status: 0, output };
    } catch (error) {
        return {
            status: error.status ?? 1,
            output: `${error.stdout ?? ''}${error.stderr ?? ''}`,
        };
    }
};

test('restore-redis stops on FLUSHALL failure and never reports completion', () => {
    withFakeRedis('FLUSHALL', (context) => {
        const result = runRestore(context);

        assert.notEqual(result.status, 0);
        assert.doesNotMatch(result.output, /completed/);
    });
});

test('restore-redis rejects a shutdown failure while Redis remains reachable', () => {
    withFakeRedis('SHUTDOWN', (context) => {
        const result = runRestore(context);

        assert.notEqual(result.status, 0);
        assert.match(result.output, /shutdown failed/i);
        assert.doesNotMatch(result.output, /completed/);
    });
});

test('restore-redis stops on DBSIZE verification failure', () => {
    withFakeRedis('DBSIZE', (context) => {
        const result = runRestore(context);

        assert.notEqual(result.status, 0);
        assert.match(result.output, /DBSIZE verification failed/i);
        assert.doesNotMatch(result.output, /completed/);
    });
});

test('restore-redis reports completion only after successful verification', () => {
    withFakeRedis(null, (context) => {
        const result = runRestore(context);

        assert.equal(result.status, 0);
        assert.match(result.output, /completed/);
    });
});
