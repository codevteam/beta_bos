// Beta BOS store gateway signer (T-527-B).
//
// The store gateway (Caddy) forwards /api and /sanctum traffic here instead of
// directly to the central API. This service signs every forwarded request with
// the T-527-A gateway HMAC contract (AuthenticateGateway) and strips any
// browser-supplied gateway, tenant or media identity headers before forwarding.
//
// Credentials exist only in the runtime environment of this process. They are
// never written to disk, images, the repository or logs.

import crypto from 'node:crypto';
import http from 'node:http';

function parsePrefixes(raw) {
    return (raw ?? '/api/v1/,/sanctum/')
        .split(',')
        .map((prefix) => prefix.trim())
        .filter((prefix) => prefix.length > 0);
}

// Browser-supplied identity and gateway headers are never forwarded. The
// signer is the only source of X-Gateway-* headers on store traffic.
const STRIPPED_REQUEST_HEADERS = new Set([
    'host',
    'connection',
    'keep-alive',
    'proxy-connection',
    'transfer-encoding',
    'te',
    'trailer',
    'upgrade',
    'expect',
    'content-length',
    'x-gateway-public-id',
    'x-gateway-timestamp',
    'x-gateway-nonce',
    'x-gateway-signature',
    'x-tenant-id',
    'x-tenant-slug',
    'x-beta-bos-tenant',
    'x-beta-bos-object',
    'x-beta-bos-timestamp',
    'x-beta-bos-signature',
]);

const STRIPPED_RESPONSE_HEADERS = new Set([
    'connection',
    'keep-alive',
    'proxy-connection',
    'transfer-encoding',
    'trailer',
    'upgrade',
]);

function json(res, status, code) {
    res.writeHead(status, { 'content-type': 'application/json; charset=utf-8' });
    res.end(JSON.stringify({ code }));
}

function rawurlencode(value) {
    return encodeURIComponent(value).replace(/[!'()*]/g, (char) => `%${char.charCodeAt(0).toString(16).toUpperCase()}`);
}

function compareValues(a, b) {
    const na = Number(a);
    const nb = Number(b);

    if (a !== '' && b !== '' && !Number.isNaN(na) && !Number.isNaN(nb)) {
        return na === nb ? 0 : (na < nb ? -1 : 1);
    }

    return a < b ? -1 : (a > b ? 1 : 0);
}

// Mirrors AuthenticateGateway::canonicalQueryString: repeated keys ending in
// [] become a sorted array under the bare key, repeated plain keys keep the
// last value, keys sort byte-wise and every key/value is rawurlencoded.
export function canonicalQueryString(search) {
    if (search === '' || search === '?') {
        return '';
    }

    const params = new URLSearchParams(search);
    const arrays = new Map();
    const plain = new Map();

    for (const [rawKey, value] of params.entries()) {
        if (rawKey.endsWith('[]')) {
            const key = rawKey.slice(0, -2);

            if (! arrays.has(key)) {
                arrays.set(key, []);
            }

            arrays.get(key).push(value);
        } else {
            plain.set(rawKey, value);
        }
    }

    const keys = [...new Set([...arrays.keys(), ...plain.keys()])].sort();
    const parts = [];

    for (const key of keys) {
        if (arrays.has(key)) {
            const values = [...arrays.get(key)].sort(compareValues);

            for (const value of values) {
                parts.push(`${rawurlencode(key)}=${rawurlencode(value)}`);
            }
        } else {
            parts.push(`${rawurlencode(key)}=${rawurlencode(plain.get(key))}`);
        }
    }

    return parts.join('&');
}

// Mirrors AuthenticateGateway::bodyHash: GET/HEAD/DELETE sign an empty body
// hash, POST/PATCH/... sign the SHA-256 hex digest of the raw request body.
export function bodyHash(method, body) {
    const upper = method.toUpperCase();

    if (upper === 'GET' || upper === 'HEAD' || upper === 'DELETE' || body.length === 0) {
        return '';
    }

    return crypto.createHash('sha256').update(body).digest('hex');
}

export function buildSigner(config = {}) {
    const publicId = config.publicId ?? process.env.GATEWAY_PUBLIC_ID ?? '';
    const secret = config.secret ?? process.env.GATEWAY_SECRET ?? '';
    const upstreamHost = config.upstreamHost ?? process.env.GATEWAY_UPSTREAM_HOST ?? 'api';
    const upstreamPort = Number(config.upstreamPort ?? process.env.GATEWAY_UPSTREAM_PORT ?? 8000);
    const upstreamTimeoutMs = Number(config.upstreamTimeoutMs ?? process.env.GATEWAY_UPSTREAM_TIMEOUT_MS ?? 30000);
    const allowedPrefixes = config.allowedPrefixes ?? parsePrefixes(process.env.GATEWAY_ALLOWED_PREFIXES);

    if (publicId.length === 0 || secret.length === 0) {
        throw new Error('gateway-signer: GATEWAY_PUBLIC_ID and GATEWAY_SECRET runtime secrets are required.');
    }

    if (allowedPrefixes.length === 0) {
        throw new Error('gateway-signer: GATEWAY_ALLOWED_PREFIXES must list at least one allowed path prefix.');
    }

    function isAllowedPath(pathname) {
        return allowedPrefixes.some((prefix) => pathname.startsWith(prefix));
    }

    function signatureHeaders(method, rawPath, rawSearch, body) {
        const timestamp = String(Math.floor(Date.now() / 1000));
        const nonce = crypto.randomBytes(32).toString('hex');
        const canonical = [
            publicId,
            timestamp,
            nonce,
            method.toUpperCase(),
            rawPath,
            canonicalQueryString(rawSearch),
            bodyHash(method, body),
        ].join('\n');
        const signature = crypto.createHmac('sha256', secret).update(canonical, 'utf8').digest('base64');

        return {
            'x-gateway-public-id': publicId,
            'x-gateway-timestamp': timestamp,
            'x-gateway-nonce': nonce,
            'x-gateway-signature': signature,
        };
    }

    function forward(req, res, body) {
        const rawUrl = req.url ?? '/';
        const queryIndex = rawUrl.indexOf('?');
        const rawPath = queryIndex === -1 ? rawUrl : rawUrl.slice(0, queryIndex);
        const rawSearch = queryIndex === -1 ? '' : rawUrl.slice(queryIndex);

        // Allowlist the normalized path so encoded or relative traversal cannot
        // reach an unlisted route; sign and forward the raw path as received.
        let normalizedPath;

        try {
            normalizedPath = new URL(rawUrl, 'http://gateway-signer.invalid').pathname;
        } catch {
            json(res, 400, 'gateway.bad_request');

            return;
        }

        if (! isAllowedPath(normalizedPath)) {
            json(res, 404, 'gateway.route_not_allowed');

            return;
        }

        const headers = {};

        for (const [name, value] of Object.entries(req.headers)) {
            if (STRIPPED_REQUEST_HEADERS.has(name.toLowerCase())) {
                continue;
            }

            headers[name] = value;
        }

        // Preserve the original store host so Core can verify gateway host binding.
        headers.host = req.headers.host ?? '';
        Object.assign(headers, signatureHeaders(req.method, rawPath, rawSearch, body));

        if (body.length > 0) {
            headers['content-length'] = String(body.length);
        }

        const upstream = http.request(
            {
                host: upstreamHost,
                port: upstreamPort,
                method: req.method,
                path: rawUrl,
                headers,
                timeout: upstreamTimeoutMs,
            },
            (upstreamResponse) => {
                const responseHeaders = {};

                for (const [name, value] of Object.entries(upstreamResponse.headers)) {
                    if (STRIPPED_RESPONSE_HEADERS.has(name.toLowerCase())) {
                        continue;
                    }

                    responseHeaders[name] = value;
                }

                res.writeHead(upstreamResponse.statusCode ?? 502, responseHeaders);
                upstreamResponse.pipe(res);
            },
        );

        upstream.on('timeout', () => {
            upstream.destroy(new Error('upstream_timeout'));
        });

        upstream.on('error', () => {
            if (! res.headersSent) {
                json(res, 502, 'gateway.upstream_unavailable');
            } else {
                res.end();
            }
        });

        upstream.end(body);
    }

    const server = http.createServer((req, res) => {
        let url;

        try {
            url = new URL(req.url ?? '/', 'http://gateway-signer.invalid');
        } catch {
            json(res, 400, 'gateway.bad_request');

            return;
        }

        if (url.pathname === '/healthz') {
            json(res, 200, 'ok');

            return;
        }

        const chunks = [];

        req.on('data', (chunk) => {
            chunks.push(chunk);
        });

        req.on('error', () => {
            if (! res.headersSent) {
                json(res, 400, 'gateway.bad_request');
            }
        });

        req.on('end', () => {
            forward(req, res, Buffer.concat(chunks));
        });
    });

    return { server, isAllowedPath };
}

export function createSignerServer() {
    return buildSigner().server;
}

if (process.env.GATEWAY_SIGNER_NO_LISTEN !== '1') {
    try {
        const { server } = buildSigner();

        server.listen(Number(process.env.PORT ?? 8080), () => {
            console.log(`gateway-signer: listening on :${process.env.PORT ?? 8080}, upstream ${process.env.GATEWAY_UPSTREAM_HOST ?? 'api'}:${process.env.GATEWAY_UPSTREAM_PORT ?? 8000}`);
        });
    } catch (error) {
        console.error(error instanceof Error ? error.message : error);
        process.exit(1);
    }
}
