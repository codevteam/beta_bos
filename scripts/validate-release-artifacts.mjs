import assert from 'node:assert/strict';
import { createReadStream, existsSync, readdirSync } from 'node:fs';
import { join, relative } from 'node:path';

const root = process.argv[2] ?? 'release';
const requiredFiles = [
    'backend/artisan',
    'backend/composer.json',
    'backend/composer.lock',
    'site/dist/index.html',
    'store-admin/dist/index.html',
    'storefront/dist/index.html',
    'platform-admin/dist/index.html',
    'media-bridge/Dockerfile',
];

for (const file of requiredFiles) {
    assert.ok(existsSync(join(root, file)), `missing release artifact: ${file}`);
}

const forbiddenNames = (name) => name.startsWith('.env');
const forbiddenContent = [
    { pattern: /-----BEGIN [A-Z ]+PRIVATE KEY-----/, label: 'private key' },
    { pattern: /MEDIA_BRIDGE_SECRET[ \t]*[:=]/, label: 'media bridge secret' },
    { pattern: /APP_KEY[ \t]*[:=][ \t]*(?!<from-secret-store>)/, label: 'application key' },
    { pattern: /DB_PASSWORD[ \t]*[:=]/, label: 'database password' },
    {
        pattern: /(?:127\.0\.0\.1(?::\d+)?|localhost(?::\d+|\/(?:api|sanctum|health|v\d+)))/i,
        label: 'local endpoint',
    },
    {
        pattern: /\bstorage[\\/]app[\\/]private[\\/][^\s"'`]+/i,
        label: 'raw private storage path',
    },
    {
        pattern: /(?:\/var\/lib\/beta-bos-media|\/srv\/beta-bos\/private|\/data\/media)(?:\/|$)/i,
        label: 'raw private storage path',
    },
];

const streamChunkSize = 64 * 1024;
const scanCarrySize = 4096;

const scanFile = async (filePath) => {
    const stream = createReadStream(filePath, { highWaterMark: streamChunkSize });
    let carry = '';

    for await (const chunk of stream) {
        // Latin-1 preserves every byte while keeping memory bounded. The
        // checks are ASCII markers, so this scans text and binary artifacts
        // without loading an entire file or trusting its extension.
        const window = carry + chunk.toString('latin1');

        for (const { pattern, label } of forbiddenContent) {
            assert.ok(!pattern.test(window), `${label} found in ${filePath}`);
        }

        carry = window.slice(-scanCarrySize);
    }
};

const walk = async (directory) => {
    for (const entry of readdirSync(directory, { withFileTypes: true })) {
        const filePath = join(directory, entry.name);
        const relativePath = relative(root, filePath).replaceAll('\\', '/');

        assert.ok(!forbiddenNames(entry.name), `environment file included: ${relativePath}`);
        assert.ok(
            !relativePath.startsWith('backend/tests/') && relativePath !== 'backend/tests',
            `backend test file included: ${relativePath}`,
        );

        if (entry.isDirectory()) {
            await walk(filePath);
        } else if (entry.isFile()) {
            await scanFile(filePath);
        }
    }
};

await walk(root);
console.log(`Release artifact validation passed: ${root}`);
