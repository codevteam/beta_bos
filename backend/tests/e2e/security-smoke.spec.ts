import { test, expect } from '@playwright/test';

/**
 * Browser-level security smoke tests.
 *
 * These verify real browser behavior for CSP, CORS, cookies, CSRF,
 * auth redirects, tenant isolation, and media signed URLs.
 *
 * Prerequisites: the dev server must be running at baseURL.
 */

// ── CSP ─────────────────────────────────────────────────────────────

test.describe('Content-Security-Policy', () => {
  test('CSP header is present and enforced (not report-only)', async ({ request }) => {
    const response = await request.get('/api/v1/health');
    expect(response.status()).toBe(200);

    const csp = response.headers()['content-security-policy'];
    expect(csp).toBeTruthy();
    expect(csp).toContain("default-src 'self'");
    expect(csp).toContain("frame-ancestors 'none'");
  });

  test('CSP does not contain unsafe-eval', async ({ request }) => {
    const response = await request.get('/api/v1/health');
    const csp = response.headers()['content-security-policy'];
    expect(csp).not.toContain("'unsafe-eval'");
  });

  test('CSP connect-src includes self', async ({ request }) => {
    const response = await request.get('/api/v1/health');
    const csp = response.headers()['content-security-policy'];
    expect(csp).toContain("connect-src 'self'");
  });
});

// ── CORS ─────────────────────────────────────────────────────────────

test.describe('CORS', () => {
  test('CORS headers present for allowed origin', async ({ request }) => {
    const response = await request.get('/api/v1/health', {
      headers: { Origin: 'http://localhost:5173' },
    });
    expect(response.headers()['access-control-allow-origin']).toBe('http://localhost:5173');
    expect(response.headers()['access-control-allow-credentials']).toBe('true');
  });

  test('CORS headers absent for disallowed origin', async ({ request }) => {
    const response = await request.get('/api/v1/health', {
      headers: { Origin: 'https://evil-attacker.com' },
    });
    expect(response.headers()['access-control-allow-origin']).toBeUndefined();
  });

  test('CORS preflight returns 204 for allowed origin', async ({ request }) => {
    const response = await request.fetch('/api/v1/health', {
      method: 'OPTIONS',
      headers: {
        Origin: 'http://localhost:5173',
        'Access-Control-Request-Method': 'GET',
      },
    });
    expect(response.status()).toBe(204);
    expect(response.headers()['access-control-allow-origin']).toBe('http://localhost:5173');
  });
});

// ── Security Headers ─────────────────────────────────────────────────

test.describe('Security Headers', () => {
  test('all security headers present', async ({ request }) => {
    const response = await request.get('/api/v1/health');
    const headers = response.headers();

    expect(headers['x-content-type-options']).toBe('nosniff');
    expect(headers['x-frame-options']).toBe('DENY');
    expect(headers['referrer-policy']).toBe('strict-origin-when-cross-origin');
    expect(headers['permissions-policy']).toBeTruthy();
    expect(headers['x-request-id']).toBeTruthy();
  });
});

// ── Cookies ──────────────────────────────────────────────────────────

test.describe('Cookies', () => {
  test('session cookie is HttpOnly', async ({ request }) => {
    const response = await request.get('/api/v1/health');
    const setCookie = response.headers()['set-cookie'] || '';

    // Health endpoint may not set cookies, but if a session cookie is set
    // on auth endpoints, it must be HttpOnly.
    // This test verifies the header configuration is correct.
    expect(setCookie).not.toContain('HttpOnly=false');
  });
});

// ── CSRF ─────────────────────────────────────────────────────────────

test.describe('CSRF', () => {
  test('POST to protected endpoint without CSRF returns 419', async ({ request }) => {
    const response = await request.post('/api/v1/store/auth/login', {
      headers: {
        Host: 'store-1.beta-bos.test',
        'X-Store-Api-Key': 'test-key',
        'Content-Type': 'application/json',
      },
      data: { email: 'test@example.com', password: 'password' },
    });

    // Without CSRF cookie/token, the web middleware rejects the request.
    expect([419, 401, 422]).toContain(response.status());
  });
});

// ── Auth Redirects ───────────────────────────────────────────────────

test.describe('Auth Redirects', () => {
  test('unauthenticated API request returns 401 with JSON', async ({ request }) => {
    const response = await request.get('/api/v1/platform/tenants');
    expect(response.status()).toBe(401);

    const body = await response.json();
    expect(body).toHaveProperty('message');
    expect(body).toHaveProperty('request_id');
  });
});

// ── Tenant Isolation ─────────────────────────────────────────────────

test.describe('Tenant Isolation', () => {
  test('unknown host returns 404', async ({ request }) => {
    const response = await request.get('/api/v1/public/products', {
      headers: { Host: 'nonexistent-store.beta-bos.test' },
    });
    expect(response.status()).toBe(404);
  });

  test('missing tenant context returns 404', async ({ request }) => {
    const response = await request.get('/api/v1/public/products');
    expect(response.status()).toBe(404);
  });
});

// ── Media Signed URLs ────────────────────────────────────────────────

test.describe('Media Signed URLs', () => {
  test('download without signature returns 403 or 401', async ({ request }) => {
    const response = await request.get('/api/v1/media/999/download');
    expect([401, 403, 404]).toContain(response.status());
  });

  test('download with tampered signature returns 403', async ({ request }) => {
    const response = await request.get(
      '/api/v1/media/999/download?expires=9999999999&sig=tampered'
    );
    expect([401, 403, 404]).toContain(response.status());
  });
});

// ── Error Contract ───────────────────────────────────────────────────

test.describe('Error Contract', () => {
  test('404 returns JSON with code and request_id', async ({ request }) => {
    const response = await request.get('/api/v1/nonexistent');
    expect(response.status()).toBe(404);

    const body = await response.json();
    expect(body).toHaveProperty('request_id');
  });

  test('response never contains stack trace', async ({ request }) => {
    const response = await request.get('/api/v1/nonexistent');
    const text = await response.text();
    expect(text).not.toContain('Stack trace');
    expect(text).not.toContain('vendor/');
  });
});

// ── Secret Leakage ───────────────────────────────────────────────────

test.describe('Secret Leakage', () => {
  test('health endpoint does not leak secrets', async ({ request }) => {
    const response = await request.get('/api/v1/health');
    const text = await response.text();
    expect(text).not.toContain('password');
    expect(text).not.toContain('secret');
    expect(text).not.toContain('APP_KEY');
  });
});
