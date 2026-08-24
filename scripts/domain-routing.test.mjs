import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), 'utf8');
const coreCaddy = read('infra/dev/core/Caddyfile');
const storeCaddy = read('infra/dev/store1/Caddyfile');
const storeCompose = read('docker-compose.store1.yml');
const coreCompose = read('docker-compose.core.yml');

test('shared edge routes independent store domains to the store gateway', () => {
    assert.match(coreCaddy, /http:\/\/store1\.test, http:\/\/panel\.store1\.test, http:\/\/media\.store1\.test/);
    assert.match(coreCaddy, /reverse_proxy store1-gateway:80/);
    assert.match(coreCaddy, /header_up Host \{host\}/);
    assert.match(coreCaddy, /respond 404/);
});

test('store gateway routes storefront, admin, media, and central API paths', () => {
    for (const host of ['store1.test', 'panel.store1.test', 'media.store1.test']) {
        assert.match(storeCaddy, new RegExp(`http://${host.replaceAll('.', '\\.')}`));
    }
    assert.match(storeCaddy, /reverse_proxy api:8000/);
    assert.match(storeCaddy, /reverse_proxy storefront:5175/);
    assert.match(storeCaddy, /reverse_proxy store-admin:5173/);
    assert.match(storeCaddy, /reverse_proxy media-bridge:8080/);
    assert.match(storeCaddy, /header_up Host \{host\}/);
    assert.match(storeCaddy, /respond 404/);
});

test('store compose keeps gateway and media bridge on the shared development network', () => {
    assert.match(storeCompose, /store1-gateway/);
    assert.match(storeCompose, /name: beta_bos_dev/);
    assert.doesNotMatch(storeCompose, /8088:8080/);
    assert.match(coreCompose, /127\.0\.0\.1:6379:6379/);
});
