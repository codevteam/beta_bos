import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const root = path.resolve(import.meta.dirname, '..');

const read = (relativePath) => readFileSync(path.join(root, relativePath), 'utf8');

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
