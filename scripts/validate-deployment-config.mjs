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
    'actions/checkout@11bd71901bbe5b1630ceea73d27597364c9af683',
    'shivammathur/setup-php@bf6b4fbd49ca58e4608c9c89fba0b8d90bd2a39f',
    "php-version: '8.4'",
    'composer install',
    'php artisan config:clear',
    'php artisan test',
    'vendor/bin/pint --test',
    'actions/setup-node@49933ea5288caeca8642d1e84afbd3f7d6820020',
    "node-version: '22'",
    'npm ci',
    'app: [site, store-admin, storefront, platform-admin]',
    'apps/${{ matrix.app }}',
    'gitleaks/gitleaks-action@ff98106e4c7b2bc287b24eaf42907196329070c7',
    'validate-deployment-config.mjs',
    'node --test scripts/deployment-config.test.mjs',
    'rhysd/actionlint@sha256:887a259a5a534f3c4f36cb02dca341673c6089431057242cdc931e9f133147e9',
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
    'actions/checkout@11bd71901bbe5b1630ceea73d27597364c9af683',
    'actions/setup-node@49933ea5288caeca8642d1e84afbd3f7d6820020',
    'actions/upload-artifact@ea165f8d65b6e75b540449e92b4886f43607fa02',
    'actions/download-artifact@d3f86a106a0bac45b974a628896c90dbdf5c8093',
    'rhysd/actionlint@sha256:887a259a5a534f3c4f36cb02dca341673c6089431057242cdc931e9f133147e9',
], 'deploy.yml');
assert.ok(!deploy.includes('tenant_id:'), 'deploy.yml must not accept tenant_id input');
assert.ok(!deploy.includes('VITE_.*SECRET'), 'frontend build must not receive VITE secrets');

for (const workflow of [ci, deploy, read('.github/workflows/rollback.yml')]) {
    assert.doesNotMatch(workflow, /uses:\s+[^\s]+@v\d+(?:\s|$)/, 'workflow action must use a pinned version');
    assert.match(workflow, /permissions:\s+contents:\s+read/, 'workflow permissions must be least privilege');
}

const artifactValidator = read('scripts/validate-release-artifacts.mjs');
requireAll(artifactValidator, [
    'createReadStream',
    'site/dist/index.html',
    'store-admin/dist/index.html',
    'storefront/dist/index.html',
    'platform-admin/dist/index.html',
    'media-bridge/Dockerfile',
    'backend/tests/',
    '.env',
    'MEDIA_BRIDGE_SECRET',
    'DB_PASSWORD',
    'raw private storage path',
], 'validate-release-artifacts.mjs');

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
