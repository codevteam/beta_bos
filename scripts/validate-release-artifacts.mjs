import assert from 'node:assert/strict';
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';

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

const forbiddenNames = new Set(['.env', '.env.production', '.env.local']);
const forbiddenContent = [
    /-----BEGIN [A-Z ]+PRIVATE KEY-----/,
    /MEDIA_BRIDGE_SECRET\s*[:=]/,
    /APP_KEY\s*[:=]\s*(?!<from-secret-store>)/,
    /DB_PASSWORD\s*[:=]/,
];

const walk = (directory) => {
    const entries = readdirSync(directory, { withFileTypes: true });
    for (const entry of entries) {
        const path = join(directory, entry.name);
        if (entry.isDirectory()) walk(path);
        else {
            assert.ok(!forbiddenNames.has(entry.name), `secret environment file in artifact: ${path}`);
            if (statSync(path).size > 5_000_000) continue;
            const content = readFileSync(path, 'utf8');
            for (const pattern of forbiddenContent) {
                assert.ok(!pattern.test(content), `forbidden secret or private credential in artifact: ${path}`);
            }
        }
    }
};

walk(root);

for (const app of ['site', 'store-admin', 'storefront', 'platform-admin']) {
    const dist = join(root, app, 'dist');
    const files = readdirSync(dist, { withFileTypes: true });
    const scanDist = (directory) => {
        for (const entry of readdirSync(directory, { withFileTypes: true })) {
            const path = join(directory, entry.name);
            if (entry.isDirectory()) scanDist(path);
            else if (statSync(path).size <= 5_000_000) {
                const content = readFileSync(path, 'utf8');
                assert.ok(!/APP_KEY|DB_PASSWORD|MEDIA_BRIDGE_SECRET|127\.0\.0\.1(?::\d+)?|BEGIN .*PRIVATE KEY/i.test(content), `private value or local endpoint in frontend artifact: ${path}`);
            }
        }
    };
    assert.ok(files.length > 0, `empty frontend artifact: ${app}`);
    scanDist(dist);
}

console.log(`Release artifact validation passed: ${root}`);
