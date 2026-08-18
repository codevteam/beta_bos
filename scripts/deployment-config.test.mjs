import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import test from 'node:test';

const root = new URL('../', import.meta.url);
const read = (path) => readFileSync(new URL(path, root), 'utf8');

test('deployment configuration validator passes the checked-in pipeline', () => {
    const result = spawnSync(process.execPath, ['scripts/validate-deployment-config.mjs'], {
        cwd: new URL('../', import.meta.url),
        encoding: 'utf8',
    });

    assert.equal(result.status, 0, `${result.stdout}\n${result.stderr}`);
});

test('pipeline defines all required release boundaries', () => {
    const workflow = read('.github/workflows/deploy.yml');

    for (const required of [
        'backend',
        'site',
        'store-admin',
        'storefront',
        'media-bridge',
        'staging',
        'production',
        'MEDIA_BRIDGE_SECRET',
    ]) {
        assert.match(workflow, new RegExp(required.replace('-', '[-_]')));
    }
});

test('required pipeline files are checked in', () => {
    for (const path of [
        '.github/workflows/ci.yml',
        '.github/workflows/deploy.yml',
        '.github/workflows/rollback.yml',
        'scripts/validate-deployment-config.mjs',
    ]) {
        assert.equal(existsSync(new URL(path, root)), true, path);
    }
});

test('deployment adapters fail closed without an external target adapter', (context) => {
    if (process.platform !== 'linux') {
        context.skip('adapter shell contract runs on the Linux deployment runner');
        return;
    }
    const bash = spawnSync('bash', ['--version'], { encoding: 'utf8' });
    if (bash.error || bash.status !== 0) {
        context.skip('bash is not available on this workstation');
        return;
    }

    const deploy = spawnSync('bash', ['scripts/deploy-release.sh'], {
        cwd: new URL('../', import.meta.url),
        encoding: 'utf8',
        env: {
            ...process.env,
            DEPLOY_ENV: 'staging',
            RELEASE_BUNDLE: 'scripts/deploy-release.sh',
            DEPLOY_TARGET: 'staging-host',
            DEPLOY_ADAPTER: '/no/such/deploy-adapter',
            MEDIA_BRIDGE_TENANT: 'store-1',
            MEDIA_BRIDGE_SECRET: 'test-secret-must-not-print',
        },
    });

    assert.equal(deploy.status, 3);
    assert.match(deploy.stderr, /external deployment adapter is unavailable/);
    assert.doesNotMatch(`${deploy.stdout}\n${deploy.stderr}`, /test-secret-must-not-print/);
});
