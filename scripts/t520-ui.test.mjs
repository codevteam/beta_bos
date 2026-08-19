import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import typescript from 'typescript';

const root = path.resolve(import.meta.dirname, '..');

const read = (relativePath) => readFileSync(path.join(root, relativePath), 'utf8');

async function loadTranslations(app) {
    const compile = (source) => typescript.transpileModule(source, {
        compilerOptions: {
            module: typescript.ModuleKind.ESNext,
            target: typescript.ScriptTarget.ES2022,
        },
    }).outputText;
    const toDataUrl = (source) => `data:text/javascript;base64,${Buffer.from(source).toString('base64')}`;
    const fa = toDataUrl(compile(read(`apps/${app}/src/i18n/fa.ts`)));
    const en = toDataUrl(compile(read(`apps/${app}/src/i18n/en.ts`)));
    const index = compile(read(`apps/${app}/src/i18n/index.ts`))
        .replace(/from ['"]\.\/fa['"]/g, `from '${fa}'`)
        .replace(/from ['"]\.\/en['"]/g, `from '${en}'`);

    return import(toDataUrl(index));
}

test('translation boundaries translate known error keys and suppress unknown code or path values', async () => {
    const cases = [
        ['site', 'common.error'],
        ['store-admin', 'server.error'],
        ['storefront', 'common.error'],
    ];

    for (const [app, fallbackKey] of cases) {
        const i18n = await loadTranslations(app);
        const fallback = i18n.t(fallbackKey);

        assert.notEqual(i18n.t('validation.unknown'), 'validation.unknown');
        assert.equal(i18n.t('validation.unknown'), fallback);
        assert.equal(i18n.t('/storage/tenant/private/object'), fallback);
        assert.equal(i18n.t('Invalid credentials.'), 'Invalid credentials.');
    }
});

test('site provides an accessible mobile navigation and translated feature copy', () => {
    const app = read('apps/site/src/App.vue');
    const landing = read('apps/site/src/views/LandingView.vue');

    assert.match(app, /aria-controls="site-mobile-menu"/);
    assert.match(app, /:aria-expanded="menuOpen"/);
    assert.match(app, /id="site-mobile-menu"/);
    assert.match(app, /t\('nav\.menu'\)/);
    assert.doesNotMatch(landing, /Independent Storefront|Fast Onboarding|Secure by Default/);
    assert.match(landing, /landing\.features\.(independent|onboarding|secure)/);
});

test('site documentation has translated loading, error, and retry states', () => {
    const docs = read('apps/site/src/views/DocsIndexView.vue');

    assert.match(docs, /const loading = ref\(true\)/);
    assert.match(docs, /function loadDocs/);
    assert.match(docs, /t\('docs\.retry'\)/);
    assert.match(docs, /role="status"/);
    assert.match(docs, /role="alert"/);
    assert.match(docs, /JSON\.stringify\(docs/);
});

test('store-admin tables keep all visible copy in translations', () => {
    const categories = read('apps/store-admin/src/views/CategoriesView.vue');

    for (const label of ['Name', 'Slug', 'Sort', 'Status', 'Delete']) {
        assert.doesNotMatch(categories, new RegExp(`>${label}<`));
    }
    assert.match(categories, /t\('fields\.category_name'\)/);
    assert.match(categories, /t\('categories\.delete'\)/);
    assert.match(categories, /t\('common\.retry'\)/);
});

test('storefront list views expose retryable errors and accessible loading states', () => {
    for (const file of [
        'apps/storefront/src/views/HomeView.vue',
        'apps/storefront/src/views/ProductsView.vue',
        'apps/storefront/src/views/CategoriesView.vue',
    ]) {
        const source = read(file);
        assert.match(source, /role="alert"/);
        assert.match(source, /t\('common\.retry'\)/);
        assert.match(source, /aria-busy="true"/);
    }
});

test('all polished app shells define visible keyboard focus and reduced-motion styles', () => {
    for (const file of [
        'apps/site/src/styles.css',
        'apps/store-admin/src/styles.css',
        'apps/storefront/src/styles.css',
    ]) {
        const source = read(file);
        assert.match(source, /focus-visible/);
        assert.match(source, /prefers-reduced-motion/);
    }
});

test('store-admin ProductFormView renders all error messages through t()', () => {
    const source = read('apps/store-admin/src/views/ProductFormView.vue');

    // All field errors must be wrapped with t()
    assert.match(source, /\{\{ t\(formError\) \}\}/);
    assert.match(source, /\{\{ t\(fieldErrors\.name\) \}\}/);
    assert.match(source, /\{\{ t\(fieldErrors\.slug\) \}\}/);
    assert.match(source, /\{\{ t\(fieldErrors\.description\) \}\}/);
    assert.match(source, /\{\{ t\(fieldErrors\.category_id\) \}\}/);
    assert.match(source, /\{\{ t\(fieldErrors\.status\) \}\}/);
    assert.match(source, /\{\{ t\(variantError\) \}\}/);
    assert.match(source, /\{\{ t\(uploadError\) \}\}/);

    // Must NOT render raw keys without t()
    assert.doesNotMatch(source, /\{\{ formError \}\}/);
    assert.doesNotMatch(source, /\{\{ fieldErrors\.name \}\}/);
    assert.doesNotMatch(source, /\{\{ variantError \}\}/);
    assert.doesNotMatch(source, /\{\{ uploadError \}\}/);
});

test('store-admin ApiKeysView renders all error messages through t()', () => {
    const source = read('apps/store-admin/src/views/ApiKeysView.vue');

    assert.match(source, /\{\{ t\(error\) \}\}/);
    assert.match(source, /\{\{ t\(createError\) \}\}/);

    assert.doesNotMatch(source, /\{\{ error \}\}/);
    assert.doesNotMatch(source, /\{\{ createError \}\}/);
});

test('store-admin list views render errors through t()', () => {
    for (const file of [
        'apps/store-admin/src/views/ProductsView.vue',
        'apps/store-admin/src/views/CategoriesView.vue',
    ]) {
        const source = read(file);
        assert.match(source, /\{\{ t\(error\) \}\}/);
        assert.doesNotMatch(source, /\{\{ error \}\}/);
    }
});

test('storefront http.ts exports translateBackendMessage for safe error mapping', () => {
    const http = read('apps/storefront/src/http.ts');

    assert.match(http, /translateBackendMessage/);
    assert.match(http, /Invalid credentials\./);
    assert.match(http, /auth\.invalid_credentials/);
});

test('store-admin http.ts exports translateBackendMessage for safe error mapping', () => {
    const http = read('apps/store-admin/src/http.ts');

    assert.match(http, /translateBackendMessage/);
    assert.match(http, /Invalid credentials\./);
    assert.match(http, /auth\.invalid_credentials/);
});

test('storefront form views render errors through t()', () => {
    const register = read('apps/storefront/src/views/RegisterView.vue');
    assert.match(register, /\{\{ t\(formError\) \}\}/);
    assert.doesNotMatch(register, /\{\{ formError \}\}/);

    const login = read('apps/storefront/src/views/LoginView.vue');
    assert.match(login, /\{\{ t\(formError\) \}\}/);
    assert.doesNotMatch(login, /formError \?/);
});

test('storefront list and detail views render errors through t()', () => {
    for (const file of [
        'apps/storefront/src/views/CartView.vue',
        'apps/storefront/src/views/CheckoutView.vue',
        'apps/storefront/src/views/OrdersView.vue',
        'apps/storefront/src/views/OrderDetailView.vue',
    ]) {
        const source = read(file);
        assert.match(source, /\{\{ t\(error\) \}\}/);
        assert.doesNotMatch(source, /\{\{ error \}\}/);
    }
});

test('all i18n files contain error mapping keys used by serverErrorMessage', () => {
    const storefrontEn = read('apps/storefront/src/i18n/en.ts');
    const storefrontFa = read('apps/storefront/src/i18n/fa.ts');
    const storeAdminEn = read('apps/store-admin/src/i18n/en.ts');
    const storeAdminFa = read('apps/store-admin/src/i18n/fa.ts');

    // store-admin uses 'auth.unauthorized'; storefront uses 'error.unauthorized'
    for (const bundle of [storeAdminEn, storeAdminFa]) {
        assert.match(bundle, /'auth\.unauthorized'/);
        assert.match(bundle, /'auth\.access_denied'/);
        assert.match(bundle, /'rate_limited'/);
        assert.match(bundle, /'server\.error'/);
    }
    for (const bundle of [storefrontEn, storefrontFa]) {
        assert.match(bundle, /'error\.unauthorized'/);
        assert.match(bundle, /'auth\.access_denied'/);
        assert.match(bundle, /'rate_limited'/);
        assert.match(bundle, /'common\.error'/);
    }
});

test('store-admin RegisterView and ResetPasswordView missing i18n keys are now present', () => {
    const adminEn = read('apps/store-admin/src/i18n/en.ts');
    const adminFa = read('apps/store-admin/src/i18n/fa.ts');

    for (const bundle of [adminEn, adminFa]) {
        assert.match(bundle, /'auth\.register\.success'/);
        assert.match(bundle, /'auth\.reset_password\.token'/);
        assert.match(bundle, /'nav\.profile'/);
    }
});

test('ErrorView components render translated content not raw status codes as text', () => {
    for (const file of [
        'apps/store-admin/src/views/ErrorView.vue',
        'apps/storefront/src/views/ErrorView.vue',
    ]) {
        const source = read(file);
        assert.match(source, /role="alert"/);
        assert.match(source, /t\('error\.(page_not_found|unauthorized|forbidden|server_error)'/);
    }
});
