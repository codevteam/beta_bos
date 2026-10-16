import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import crypto from 'node:crypto';
import http from 'node:http';
import { test } from 'node:test';

const PUBLIC_ID = 'gw_testpublicid00000000000000000000';
const SECRET = 'test-secret-for-gateway-signer-0123456789';

// Golden vectors produced by the PHP project runtime with hash_hmac('sha256', ...)
// over the AuthenticateGateway canonical string. They prove the Node signer and
// the PHP middleware compute byte-identical signatures.
const GOLDEN_SECRET = 'golden-vector-secret-0123456789abcdef';
const GOLDEN_GET = 'dA9LV7rTNDYNmpa3uRfMQucqaUqkU5WrF1r/kUEB+TA=';
const GOLDEN_POST = '838HfG1ksZ292tYNj6nSRFD8jnas5iKVShQS2B0hnss=';

process.env.GATEWAY_SIGNER_NO_LISTEN = '1';

const { canonicalQueryString, bodyHash, buildSigner } = await import('../docker/gateway-signer/server.js');

test('canonical query string matches the PHP middleware contract', () => {
    assert.equal(canonicalQueryString(''), '');
    assert.equal(canonicalQueryString('?'), '');
    assert.equal(canonicalQueryString('?page=2'), 'page=2');
    // Keys sort byte-wise regardless of arrival order.
    assert.equal(canonicalQueryString('?b=2&a=1'), 'a=1&b=2');
    // Encoded values round-trip through rawurlencode exactly like PHP.
    assert.equal(canonicalQueryString('?page=2&category=books%20%26%20more'), 'category=books%20%26%20more&page=2');
    // Repeated plain keys keep the last value (PHP query->all() semantics).
    assert.equal(canonicalQueryString('?a=1&a=2'), 'a=2');
    // Repeated [] keys become a sorted array under the bare key.
    assert.equal(canonicalQueryString('?tag[]=z&tag[]=a'), 'tag=a&tag=z');
});

test('body hash matches the PHP middleware contract', () => {
    assert.equal(bodyHash('GET', Buffer.from('{}')), '');
    assert.equal(bodyHash('HEAD', Buffer.from('{}')), '');
    assert.equal(bodyHash('DELETE', Buffer.from('{}')), '');
    assert.equal(bodyHash('POST', Buffer.alloc(0)), '');
    assert.equal(
        bodyHash('POST', Buffer.from('{}')),
        crypto.createHash('sha256').update('{}').digest('hex'),
    );
});

test('allowlist rejects paths outside the store route prefixes', () => {
    const { isAllowedPath } = buildSigner({
        publicId: PUBLIC_ID,
        secret: SECRET,
        upstreamHost: '127.0.0.1',
        upstreamPort: 1,
    });

    assert.ok(isAllowedPath('/api/v1/public/products'));
    assert.ok(isAllowedPath('/sanctum/csrf-cookie'));
    assert.ok(! isAllowedPath('/'));
    assert.ok(! isAllowedPath('/api'));
    assert.ok(! isAllowedPath('/api/v2/health'));
    assert.ok(! isAllowedPath('/horizon'));
});

test('signatures match PHP golden vectors from the backend runtime', () => {
    const getCanonical = [
        'gw_goldenvector0000000000000000000',
        '1700000000',
        'a'.repeat(64),
        'GET',
        '/api/v1/public/products',
        canonicalQueryString('?page=2&category=books%20%26%20more'),
        '',
    ].join('\n');
    const getSignature = crypto.createHmac('sha256', GOLDEN_SECRET).update(getCanonical, 'utf8').digest('base64');
    assert.equal(getSignature, GOLDEN_GET);

    const postCanonical = [
        'gw_goldenvector0000000000000000000',
        '1700000001',
        'b'.repeat(64),
        'POST',
        '/api/v1/store/auth/login',
        '',
        bodyHash('POST', Buffer.from('{"email":"a@b.test"}')),
    ].join('\n');
    const postSignature = crypto.createHmac('sha256', GOLDEN_SECRET).update(postCanonical, 'utf8').digest('base64');
    assert.equal(postSignature, GOLDEN_POST);
});

function startMockUpstream(port) {
    const captured = [];

    const server = http.createServer((req, res) => {
        const chunks = [];

        req.on('data', (chunk) => chunks.push(chunk));
        req.on('end', () => {
            captured.push({ req, body: Buffer.concat(chunks) });
            res.writeHead(200, { 'content-type': 'application/json' });
            res.end('{"upstream":true}');
        });
    });

    return new Promise((resolve) => {
        server.listen(port, () => resolve({ server, captured }));
    });
}

function signerRequest(port, method, path, { headers = {}, body = null } = {}) {
    return new Promise((resolve, reject) => {
        const req = http.request(
            { host: '127.0.0.1', port, method, path, headers },
            (res) => {
                const chunks = [];

                res.on('data', (chunk) => chunks.push(chunk));
                res.on('end', () => resolve({ status: res.statusCode, headers: res.headers, body: Buffer.concat(chunks).toString('utf8') }));
            },
        );

        req.on('error', reject);

        if (body !== null) {
            req.write(body);
        }

        req.end();
    });
}

function verifySignature(captured, method, path, search, body) {
    const canonical = [
        captured.req.headers['x-gateway-public-id'],
        captured.req.headers['x-gateway-timestamp'],
        captured.req.headers['x-gateway-nonce'],
        method.toUpperCase(),
        path,
        canonicalQueryString(search),
        bodyHash(method, body),
    ].join('\n');

    return crypto.createHmac('sha256', SECRET).update(canonical, 'utf8').digest('base64');
}

function closeQuietly(server) {
    server.close();
    server.closeAllConnections();
}

test('signer forwards signed requests to the upstream API', async () => {
    const upstreamPort = 18124;
    const signerPort = 18123;
    const { server: upstream, captured } = await startMockUpstream(upstreamPort);
    const { server: signer } = buildSigner({
        publicId: PUBLIC_ID,
        secret: SECRET,
        upstreamHost: '127.0.0.1',
        upstreamPort,
    });
    await new Promise((resolve) => signer.listen(signerPort, resolve));

    try {
        const response = await signerRequest(signerPort, 'GET', '/api/v1/public/products?page=2&category=books%20%26%20more');

        assert.equal(response.status, 200);
        assert.equal(response.body, '{"upstream":true}');
        assert.equal(captured.length, 1);

        const forwarded = captured[0];
        assert.equal(forwarded.req.headers['x-gateway-public-id'], PUBLIC_ID);
        assert.match(forwarded.req.headers['x-gateway-nonce'], /^[0-9a-f]{64}$/);
        assert.equal(
            forwarded.req.headers['x-gateway-signature'],
            verifySignature(forwarded, 'GET', '/api/v1/public/products', '?page=2&category=books%20%26%20more', Buffer.alloc(0)),
        );

        await signerRequest(signerPort, 'POST', '/api/v1/store/auth/login', {
            headers: { 'content-type': 'application/json' },
            body: '{"email":"a@b.test"}',
        });

        const post = captured[1];
        assert.equal(
            post.req.headers['x-gateway-signature'],
            verifySignature(post, 'POST', '/api/v1/store/auth/login', '', Buffer.from('{"email":"a@b.test"}')),
        );
    } finally {
        closeQuietly(signer);
        closeQuietly(upstream);
    }
});

test('signer strips browser-supplied gateway, tenant and media identity headers', async () => {
    const upstreamPort = 18134;
    const signerPort = 18133;
    const { server: upstream, captured } = await startMockUpstream(upstreamPort);
    const { server: signer } = buildSigner({
        publicId: PUBLIC_ID,
        secret: SECRET,
        upstreamHost: '127.0.0.1',
        upstreamPort,
    });
    await new Promise((resolve) => signer.listen(signerPort, resolve));

    try {
        await signerRequest(signerPort, 'GET', '/api/v1/public/products', {
            headers: {
                'x-gateway-public-id': 'gw_forged000000000000000000000000',
                'x-gateway-signature': 'forged-signature',
                'x-tenant-id': '999',
                'x-tenant-slug': 'other-store',
                'x-beta-bos-tenant': 'other-store',
            },
        });

        assert.equal(captured.length, 1);
        const forwarded = captured[0].req.headers;

        assert.equal(forwarded['x-gateway-public-id'], PUBLIC_ID);
        assert.notEqual(forwarded['x-gateway-signature'], 'forged-signature');
        assert.equal(forwarded['x-tenant-id'], undefined);
        assert.equal(forwarded['x-tenant-slug'], undefined);
        assert.equal(forwarded['x-beta-bos-tenant'], undefined);
    } finally {
        closeQuietly(signer);
        closeQuietly(upstream);
    }
});

test('signer rejects paths outside the allowlist without contacting the API', async () => {
    const upstreamPort = 18144;
    const signerPort = 18143;
    const { server: upstream, captured } = await startMockUpstream(upstreamPort);
    const { server: signer } = buildSigner({
        publicId: PUBLIC_ID,
        secret: SECRET,
        upstreamHost: '127.0.0.1',
        upstreamPort,
    });
    await new Promise((resolve) => signer.listen(signerPort, resolve));

    try {
        for (const path of ['/', '/api', '/api/v2/health', '/horizon', '/api/v1/../secret']) {
            const response = await signerRequest(signerPort, 'GET', path);

            assert.equal(response.status, 404, `expected 404 for ${path}`);
        }

        assert.equal(captured.length, 0);

        const health = await signerRequest(signerPort, 'GET', '/healthz');

        assert.equal(health.status, 200);
    } finally {
        closeQuietly(signer);
        closeQuietly(upstream);
    }
});

test('signer refuses to start without runtime credentials', async () => {
    const childEnv = { ...process.env };

    delete childEnv.GATEWAY_SIGNER_NO_LISTEN;
    delete childEnv.GATEWAY_PUBLIC_ID;
    delete childEnv.GATEWAY_SECRET;

    const child = spawn(process.execPath, ['docker/gateway-signer/server.js'], {
        env: childEnv,
        stdio: ['ignore', 'pipe', 'pipe'],
    });

    let stderr = '';

    child.stderr.on('data', (chunk) => {
        stderr += chunk.toString('utf8');
    });

    const code = await new Promise((resolve) => child.on('close', resolve));

    assert.equal(code, 1);
    assert.match(stderr, /GATEWAY_PUBLIC_ID and GATEWAY_SECRET/);
});
