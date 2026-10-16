#!/usr/bin/env node
// T-527-B: provision the store1 gateway credential for the development core.
//
// The credential is generated in memory and passed to the API container only
// through the environment of the single provisioning process. It is never
// written to the repository, compose files, .env files, images or logs.
//
// Usage:
//   node scripts/provision-store-gateway.mjs [--force-new]
//
// Reuses STORE1_GATEWAY_PUBLIC_ID / STORE1_GATEWAY_SECRET from the current
// shell when set (idempotent re-provision); --force-new generates a new pair.

import { spawnSync } from 'node:child_process';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';

const ROOT = fileURLToPath(new URL('..', import.meta.url));

function composeExec(args, { stdin = null } = {}) {
    const result = spawnSync('docker', [
        'compose',
        '-p',
        'beta-bos-core',
        '-f',
        'docker-compose.core.yml',
        'exec',
        '-T',
        'api',
        ...args,
    ], {
        cwd: ROOT,
        encoding: 'utf8',
        env: process.env,
        input: stdin ?? undefined,
    });

    return {
        ok: result.status === 0,
        output: ((result.stdout ?? '') + (result.stderr ?? ''))
            .split('\n')
            .filter((line) => ! line.startsWith('Warning: PHP Startup'))
            .join('\n'),
    };
}

function main() {
    const forceNew = process.argv.includes('--force-new');

    let publicId = forceNew ? '' : (process.env.STORE1_GATEWAY_PUBLIC_ID ?? '');
    let secret = forceNew ? '' : (process.env.STORE1_GATEWAY_SECRET ?? '');
    let reused = publicId !== '' && secret !== '';

    if (! reused) {
        publicId = `gw_${crypto.randomBytes(16).toString('hex')}`;
        secret = crypto.randomBytes(32).toString('hex');
        reused = false;
    }

    if (reused) {
        console.log('Reusing STORE1_GATEWAY_PUBLIC_ID / STORE1_GATEWAY_SECRET from the current shell.');
    }

    const migrate = composeExec(['php', 'artisan', 'migrate', '--force']);

    if (! migrate.ok) {
        console.error('Migration step failed:');
        console.error(migrate.output);

        process.exit(1);
    }

    // Credentials travel through the exec stdin into the container process
    // only; they never appear in argv, compose files or on disk.
    const provision = composeExec([
        'sh',
        '-c',
        'export $(cat); php artisan gateway:provision store1 '
            + '--host=store1.test --host=panel.store1.test '
            + '--name=store1-dev-gateway --ensure-tenant',
    ], {
        stdin: `GATEWAY_PROVISION_PUBLIC_ID=${publicId}\nGATEWAY_PROVISION_SECRET=${secret}\n`,
    });

    if (! provision.ok) {
        console.error('Provisioning failed:');
        console.error(provision.output);

        process.exit(1);
    }

    console.log(provision.output.trim());
    console.log();

    console.log(`Gateway provisioned. public_id=${publicId}`);
    console.log('The raw secret was not printed. Use start-store1-gateway-runtime.ps1 to recreate API and signer with one runtime credential.');
}

main();
