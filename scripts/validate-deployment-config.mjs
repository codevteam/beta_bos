import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

const root = process.cwd();
const read = (relativePath) => readFileSync(join(root, relativePath), 'utf8');
const requireText = (text, fragment, source) => {
    assert.ok(text.includes(fragment), `${source} must contain: ${fragment}`);
};
const requireAll = (text, fragments, source) => fragments.forEach((fragment) => requireText(text, fragment, source));

const files = [
    '.github/workflows/ci.yml',
    '.github/workflows/deploy.yml',
    '.github/workflows/rollback.yml',
    'scripts/deploy-release.sh',
    'scripts/rollback-release.sh',
    'scripts/validate-release-artifacts.mjs',
];
files.forEach((file) => assert.ok(existsSync(join(root, file)), `missing ${file}`));

const ci = read('.github/workflows/ci.yml');
requireAll(ci, [
    'actions/checkout@v4',
    'shivammathur/setup-php',
    "php-version: '8.4'",
    'composer install',
    'php artisan config:clear',
    'php artisan test',
    'vendor/bin/pint --test',
    'actions/setup-node@v4',
    "node-version: '22'",
    'npm ci',
    'app: [site, store-admin, storefront, platform-admin]',
    'apps/${{ matrix.app }}',
    'gitleaks/gitleaks-action',
    'validate-deployment-config.mjs',
], 'ci.yml');

const deploy = read('.github/workflows/deploy.yml');
requireAll(deploy, [
    'workflow_dispatch:',
    'environment: staging',
    'environment: production',
    'needs: validate',
    'needs: [backend-artifact, frontend-artifacts, media-bridge-artifact]',
    'MEDIA_BRIDGE_SECRET',
    'MEDIA_BRIDGE_TENANT',
    'scripts/deploy-release.sh',
    'validate-release-artifacts.mjs',
    'backend',
    'site',
    'store-admin',
    'storefront',
    'platform-admin',
    'media-bridge',
    'migrate',
    'health',
], 'deploy.yml');
assert.ok(!deploy.includes('tenant_id:'), 'deploy.yml must not accept tenant_id input');
assert.ok(!deploy.includes('VITE_.*SECRET'), 'frontend build must not receive VITE secrets');

const rollback = read('.github/workflows/rollback.yml');
requireAll(rollback, [
    'workflow_dispatch:',
    'environment: production',
    'ROLLBACK_VERSION',
    'scripts/rollback-release.sh',
    'rollback',
], 'rollback.yml');

const compose = read('docker-compose.store1.yml');
requireAll(compose, ['MEDIA_ROOT', 'MEDIA_BRIDGE_SECRET', 'store1_media_data'], 'docker-compose.store1.yml');
assert.ok(!compose.includes('tenant_id:'), 'compose must not define client tenant_id input');

const packageJson = JSON.parse(read('package.json'));
assert.equal(packageJson.private, true, 'root package must remain private');
for (const workspace of ['apps/site', 'apps/store-admin', 'apps/storefront', 'apps/platform-admin']) {
    const app = JSON.parse(read(`${workspace}/package.json`));
    assert.equal(typeof app.scripts?.build, 'string', `${workspace} must define build`);
}

console.log('Deployment configuration validation passed.');
