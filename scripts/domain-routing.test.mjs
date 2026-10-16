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

test('store gateway routes storefront, admin, media and signed API paths', () => {
    for (const host of ['store1.test', 'panel.store1.test', 'media.store1.test']) {
        assert.match(storeCaddy, new RegExp(`http://${host.replaceAll('.', '\\.')}`));
    }

    assert.match(storeCaddy, /reverse_proxy gateway-signer:8080/);
    assert.match(storeCaddy, /reverse_proxy storefront:5175/);
    assert.match(storeCaddy, /reverse_proxy store-admin:5173/);
    assert.match(storeCaddy, /reverse_proxy media-bridge:8080/);
    assert.match(storeCaddy, /header_up Host \{host\}/);
    assert.match(storeCaddy, /respond 404/);
});

test('store API paths reach Core only through the gateway signer', () => {
    for (const host of ['store1.test', 'panel.store1.test']) {
        const hostBlock = storeCaddy.match(new RegExp(`http://${host.replaceAll('.', '\\.')} \\{([\\s\\S]*?)\\n\\}`));

        assert.ok(hostBlock, `missing Caddy host block for ${host}`);

        for (const path of ['/api/*', '/sanctum/*']) {
            const handleBlock = hostBlock[1].match(new RegExp(`handle ${path.replaceAll('*', '\\*')} \\{([\\s\\S]*?)\\n    \\}`));

            assert.ok(handleBlock, `missing handle block for ${path} on ${host}`);
            assert.match(handleBlock[1], /reverse_proxy gateway-signer:8080/, `${path} on ${host} must route to the gateway signer`);
        }

        for (const rootPath of ['/api', '/sanctum']) {
            const rootBlock = hostBlock[1].match(new RegExp(`handle ${rootPath.replace('/', '\\/')} \\{([\\s\\S]*?)\\n    \\}`));

            assert.ok(rootBlock, `missing explicit root handler for ${rootPath} on ${host}`);
            assert.match(rootBlock[1], /respond 404/, `${rootPath} on ${host} must not fall through to Vite`);
        }
    }

    // The store gateway must never forward directly to the central API.
    assert.doesNotMatch(storeCaddy, /reverse_proxy api:8000/);
});

test('gateway signer runs with runtime-only credentials and a path allowlist', () => {
    assert.match(storeCompose, /gateway-signer:/);
    assert.match(storeCompose, /GATEWAY_PUBLIC_ID: \$\{STORE1_GATEWAY_PUBLIC_ID:\?set STORE1_GATEWAY_PUBLIC_ID\}/);
    assert.match(storeCompose, /GATEWAY_SECRET: \$\{STORE1_GATEWAY_SECRET:\?set STORE1_GATEWAY_SECRET\}/);
    assert.match(storeCompose, /GATEWAY_ALLOWED_PREFIXES: \/api\/v1\/,\/sanctum\//);
    assert.doesNotMatch(storeCompose, /gw_[0-9a-f]{20,}/);
});

test('core API is not reachable from the browser-facing network', () => {
    const apiBlock = coreCompose.match(/  api:\n([\s\S]*?)\n\n  site:/);

    assert.ok(apiBlock, 'missing api service block in core compose');
    assert.doesNotMatch(apiBlock[1], /devnet/, 'api service must not join the browser-facing devnet');
    assert.match(apiBlock[1], /api_internal/, 'api service must join the internal network only');
    assert.match(apiBlock[1], /GATEWAY_SECRETS: \$\{GATEWAY_SECRETS:-\}/);

    assert.match(coreCaddy, /http:\/\/api\.beta-bos\.test \{[\s\S]*?respond 404[\s\S]*?\}/, 'the public API hostname must not proxy browser traffic to Core');

    for (const service of ['queue', 'scheduler', 'postgres', 'redis']) {
        const block = coreCompose.match(new RegExp(`  ${service}:\\n([\\s\\S]*?)\\n\\n`));

        assert.ok(block, `missing ${service} service block`);
        assert.doesNotMatch(block[1], /devnet/, `${service} must not join the browser-facing devnet`);
    }

    // Only the core edge gateway bridges devnet and the internal API network.
    const gatewayBlock = coreCompose.match(/  gateway:\n([\s\S]*?)\n\n  api:/);

    assert.ok(gatewayBlock, 'missing gateway service block in core compose');
    assert.match(gatewayBlock[1], /- devnet/);
    assert.match(gatewayBlock[1], /- api_internal/);

    // Frontends stay browser-facing and have no API access.
    for (const service of ['site', 'platform-admin']) {
        const block = coreCompose.match(new RegExp(`  ${service}:\\n([\\s\\S]*?)\\n\\n`));

        assert.ok(block, `missing ${service} service block`);
        assert.doesNotMatch(block[1], /api_internal/, `${service} must not join the internal API network`);
    }
});

test('store gateway signer bridges the browser network and the internal API network', () => {
    const signerBlock = storeCompose.match(/  gateway-signer:\n([\s\S]*?)\n\n  storefront:/);

    assert.ok(signerBlock, 'missing gateway-signer service block');
    assert.match(signerBlock[1], /devnet:/);
    assert.match(signerBlock[1], /api_internal: \{\}/);

    // The internal Core network is declared external at project level.
    const storeNetworks = storeCompose.match(/\nnetworks:\n([\s\S]*?)$/);

    assert.ok(storeNetworks, 'missing top-level networks section in store compose');
    assert.match(storeNetworks[1], /api_internal:/);
    assert.match(storeNetworks[1], /name: beta_bos_api_internal/);
    assert.match(storeNetworks[1], /name: beta_bos_dev/);

    // Frontends and the media bridge stay on the browser-facing network only.
    for (const service of ['storefront', 'store-admin', 'media-bridge']) {
        const block = storeCompose.match(new RegExp(`  ${service}:\\n([\\s\\S]*?)\\n\\n`));

        assert.ok(block, `missing ${service} service block`);
        assert.doesNotMatch(block[1], /api_internal/, `${service} must not join the internal API network`);
    }
});

test('data volumes keep stable names across compose projects', () => {
    assert.match(coreCompose, /core_postgres_data:\n    name: beta_bos_core_postgres_data/);
    assert.match(coreCompose, /core_redis_data:\n    name: beta_bos_core_redis_data/);
    assert.match(coreCompose, /core_backend_vendor:\n    name: beta_bos_core_backend_vendor/);
    assert.match(storeCompose, /store1_media_data:\n    name: beta_bos_store1_media_data/);
});

test('store compose keeps gateway and media bridge on the shared development network', () => {
    assert.match(storeCompose, /store1-gateway/);
    assert.match(storeCompose, /name: beta_bos_dev/);
    assert.doesNotMatch(storeCompose, /8088:8080/);
});
