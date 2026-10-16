import { readFileSync, existsSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const root = join(__dirname, '..');

function assert(condition, message) {
    if (!condition) {
        console.error(`FAIL: ${message}`);
        process.exit(1);
    }
    console.log(`PASS: ${message}`);
}

function checkEnvFile(app, expectedHost) {
    const envPath = join(root, 'apps', app, '.env');
    assert(existsSync(envPath), `${app}/.env exists`);

    const content = readFileSync(envPath, 'utf-8');
    const match = content.match(/^VITE_APP_HOST=(.+)$/m);
    assert(match !== null, `${app}/.env contains VITE_APP_HOST`);

    const actualHost = match[1].trim();
    assert(actualHost === expectedHost, `${app} VITE_APP_HOST is ${actualHost} (expected ${expectedHost})`);
}

function checkRouterGuard(app, expectedRedirect) {
    const routerPath = join(root, 'apps', app, 'src', 'router', 'index.ts');
    assert(existsSync(routerPath), `${app} router exists`);

    const content = readFileSync(routerPath, 'utf-8');

    // Extract the beforeEach guard block
    const guardMatch = content.match(/router\.beforeEach\(async\s*\(to\)\s*=>\s*\{([\s\S]*?)\n\s*\}\)/);
    assert(guardMatch !== null, `${app} has beforeEach guard`);

    const guardBody = guardMatch[1];

    // Must not redirect to '/' from the host guard
    assert(!guardBody.includes("path: '/'"), `${app} router guard does not redirect to '/' for invalid host`);

    // Must redirect to the dedicated error path
    assert(guardBody.includes(`path: '${expectedRedirect}'`), `${app} router guard redirects to '${expectedRedirect}' for invalid host`);
}

function checkHostErrorRoute(app) {
    const routerPath = join(root, 'apps', app, 'src', 'router', 'index.ts');
    const content = readFileSync(routerPath, 'utf-8');
    assert(content.includes("path: '/host-error'"), `${app} router has /host-error route`);
}

function checkHostErrorView(app) {
    const viewPath = join(root, 'apps', app, 'src', 'views', 'HostErrorView.vue');
    assert(existsSync(viewPath), `${app} HostErrorView.vue exists`);
}

function checkTranslationKeys(app) {
    const enPath = join(root, 'apps', app, 'src', 'i18n', 'en.ts');
    const faPath = join(root, 'apps', app, 'src', 'i18n', 'fa.ts');

    const enContent = readFileSync(enPath, 'utf-8');
    const faContent = readFileSync(faPath, 'utf-8');

    assert(enContent.includes("'error.invalid_host'"), `${app} en.ts has error.invalid_host`);
    assert(faContent.includes("'error.invalid_host'"), `${app} fa.ts has error.invalid_host`);
    assert(enContent.includes("'error.invalid_host_detail'"), `${app} en.ts has error.invalid_host_detail`);
    assert(faContent.includes("'error.invalid_host_detail'"), `${app} fa.ts has error.invalid_host_detail`);
}

console.log('Running T-525 regression checks...\n');

checkEnvFile('storefront', 'store1.test');
checkEnvFile('store-admin', 'panel.store1.test');

checkRouterGuard('storefront', '/host-error');
checkRouterGuard('store-admin', '/host-error');

checkHostErrorRoute('storefront');
checkHostErrorRoute('store-admin');

checkHostErrorView('storefront');
checkHostErrorView('store-admin');

checkTranslationKeys('storefront');
checkTranslationKeys('store-admin');

console.log('\nAll T-525 regression checks passed.');
