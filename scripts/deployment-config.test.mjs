import assert from 'node:assert/strict';
import { chmod, mkdtemp, mkdir, rm, writeFile } from 'node:fs/promises';
import { existsSync, readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';

const root = new URL('../', import.meta.url);
const read = (path) => readFileSync(new URL(path, root), 'utf8');
const mediaBridgeSecret = ['MEDIA', '_BRIDGE', '_SECRET'].join('');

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
        mediaBridgeSecret,
    ]) {
        assert.match(workflow, new RegExp(required.replace('-', '[-_]')));
    }
});

test('CI executes the focused deployment tests', () => {
    assert.match(read('.github/workflows/ci.yml'), /node --test scripts\/deployment-config\.test\.mjs/);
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
            [mediaBridgeSecret]: 'test-secret-must-not-print',
        },
    });

    assert.equal(deploy.status, 3);
    assert.match(deploy.stderr, /external deployment adapter is unavailable/);
    assert.doesNotMatch(`${deploy.stdout}\n${deploy.stderr}`, /test-secret-must-not-print/);
});

test('release validation scans large text artifacts and cleans its temporary fixture', async () => {
    const fixture = await mkdtemp(join(tmpdir(), 'beta-bos-release-test-'));

    try {
        for (const directory of ['backend', 'site/dist', 'store-admin/dist', 'storefront/dist', 'platform-admin/dist', 'media-bridge']) {
            await mkdir(join(fixture, directory), { recursive: true });
        }

        await writeFile(join(fixture, 'backend/artisan'), '#!/usr/bin/env php\n');
        await writeFile(join(fixture, 'backend/composer.json'), '{}\n');
        await writeFile(join(fixture, 'backend/composer.lock'), '{}\n');
        for (const app of ['site', 'store-admin', 'storefront', 'platform-admin']) {
            await writeFile(join(fixture, app, 'dist/index.html'), '<!doctype html>\n');
        }
        await writeFile(join(fixture, 'media-bridge/Dockerfile'), 'FROM scratch\n');
        await writeFile(
            join(fixture, 'backend/large.log'),
            `${'safe-content\n'.repeat(400_000)}${mediaBridgeSecret}=must-be-rejected\nhttp://localhost:8000/api/v1\n`,
        );

        const result = spawnSync(process.execPath, ['scripts/validate-release-artifacts.mjs', fixture], {
            cwd: new URL('../', import.meta.url),
            encoding: 'utf8',
        });

        assert.notEqual(result.status, 0, `${result.stdout}\n${result.stderr}`);
        assert.match(`${result.stdout}\n${result.stderr}`, /large\.log/);
    } finally {
        await rm(fixture, { recursive: true, force: true });
    }

    assert.equal(existsSync(fixture), false);
});

test('rollback accepts immutable SHAs and safe release identifiers', async (context) => {
    if (process.platform !== 'linux') {
        context.skip('rollback shell contract runs on the Linux deployment runner');
        return;
    }

    const fixture = await mkdtemp(join(tmpdir(), 'beta-bos-rollback-test-'));
    const marker = join(fixture, 'adapter-called');
    const adapter = join(fixture, 'adapter.sh');

    try {
        await writeFile(adapter, `#!/usr/bin/env bash\ntouch "${marker}"\n`, { encoding: 'utf8' });
        await chmod(adapter, 0o700);

        for (const version of ['0123456789abcdef0123456789abcdef01234567', 'release-2026.08.19', 'v1.2.3']) {
            const result = spawnSync('bash', ['scripts/rollback-release.sh'], {
                cwd: new URL('../', import.meta.url),
                encoding: 'utf8',
                env: { ...process.env, ROLLBACK_VERSION: version, ROLLBACK_ADAPTER: adapter, DEPLOY_TARGET: 'staging-host' },
            });
            assert.equal(result.status, 0, `${version}: ${result.stdout}\n${result.stderr}`);
        }

        for (const version of ['--help', '-release', '../release', '/tmp/release', 'C:\\release', 'release tag', 'release;touch', 'release$tag', 'release..candidate', 'release\nnext']) {
            if (existsSync(marker)) await rm(marker);
            const result = spawnSync('bash', ['scripts/rollback-release.sh'], {
                cwd: new URL('../', import.meta.url),
                encoding: 'utf8',
                env: { ...process.env, ROLLBACK_VERSION: version, ROLLBACK_ADAPTER: adapter, DEPLOY_TARGET: 'staging-host' },
            });
            assert.notEqual(result.status, 0, `${version} was accepted`);
            assert.equal(existsSync(marker), false, `${version} reached the adapter`);
        }
    } finally {
        await rm(fixture, { recursive: true, force: true });
    }
});
