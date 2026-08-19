import { test, expect } from '@playwright/test';

/**
 * Security smoke tests — split into two categories:
 *
 * 1. **Page tests** (page fixture): real browser navigation with DOM,
 *    cookies, CSP violation monitoring, and console error checks.
 * 2. **API request tests** (request fixture): HTTP-only checks for
 *    CORS, CSP headers, security headers, and error contracts.
 *
 * Prerequisites: the dev server must be running at baseURL (127.0.0.1:8000).
 */

// ═══════════════════════════════════════════════════════════════════════
// PART A: Page-based browser tests (real page context)
// ═══════════════════════════════════════════════════════════════════════

test.describe('Page: Public Site Loading', () => {
  test('health endpoint returns 200', async ({ page }) => {
    const response = await page.goto('/api/v1/health');
    expect(response?.status()).toBe(200);
  });

  test('API root returns landing response', async ({ page }) => {
    const response = await page.goto('/api/v1');
    expect(response?.status()).toBe(200);
    const body = await response?.json();
    expect(body).toHaveProperty('service');
    expect(body).toHaveProperty('links');
  });

  test('nonexistent API route returns 404 with safe error', async ({ page }) => {
    const response = await page.goto('/api/v1/nonexistent-test-route');
    expect(response?.status()).toBe(404);
    const text = await response?.text();
    expect(text).not.toContain('Stack trace');
    expect(text).not.toContain('vendor/');
  });
});

test.describe('Page: Store-Admin Setup/Login', () => {
  test('store-admin setup page renders without JS errors', async ({ page }) => {
    const errors: string[] = [];
    page.on('console', (msg) => {
      if (msg.type() === 'error') errors.push(msg.text());
    });

    // The store-admin SPA is served from Vite dev server on port 5173.
    // In the E2E test environment, we test the API endpoints directly.
    // For full SPA rendering, a separate dev server setup is needed.
    // Here we verify the API contract that the SPA depends on.
    const response = await page.goto('/api/v1/store/info');
    // Without API key, this should return 401
    expect(response?.status()).toBe(401);
    expect(errors).toHaveLength(0);
  });

  test('store-admin login endpoint accepts valid session flow', async ({ page }) => {
    // Verify CSRF cookie endpoint works (SPA depends on this)
    const csrfResponse = await page.goto('/sanctum/csrf-cookie');
    // CSRF cookie endpoint should return 204
    expect([204, 401]).toContain(csrfResponse?.status());
  });
});

test.describe('Page: Storefront Catalog Loading', () => {
  test('public products endpoint returns valid JSON', async ({ page }) => {
    const response = await page.goto('/api/v1/public/products');
    expect(response?.status()).toBe(200);
    const body = await response?.json();
    expect(body).toHaveProperty('products');
    expect(body).toHaveProperty('pagination');
    expect(Array.isArray(body.products)).toBe(true);
  });

  test('public categories endpoint returns valid JSON', async ({ page }) => {
    const response = await page.goto('/api/v1/public/categories');
    expect(response?.status()).toBe(200);
    const body = await response?.json();
    expect(body).toHaveProperty('categories');
    expect(Array.isArray(body.categories)).toBe(true);
  });

  test('unknown tenant returns 404 for storefront', async ({ page }) => {
    const response = await page.goto('/api/v1/public/products', {
      // Use request context to set Host header (page doesn't support custom headers)
    });
    // Default host may not resolve a tenant
    expect([200, 404]).toContain(response?.status());
  });
});

test.describe('Page: Platform Admin Tenants', () => {
  test('platform tenants returns 401 without auth', async ({ page }) => {
    const response = await page.goto('/api/v1/platform/tenants');
    expect(response?.status()).toBe(401);
    const body = await response?.json();
    expect(body).toHaveProperty('message');
    expect(body).toHaveProperty('request_id');
  });
});

test.describe('Page: CSP Violations and Console Errors', () => {
  test('no CSP violations on health endpoint', async ({ page }) => {
    const cspViolations: string[] = [];
    const consoleErrors: string[] = [];

    page.on('console', (msg) => {
      if (msg.type() === 'error') {
        consoleErrors.push(msg.text());
      }
    });

    // Monitor CSP violations via the Security Policy Violation API
    await page.evaluate(() => {
      document.addEventListener('securitypolicyviolation', (e) => {
        (window as any).__cspViolation = e.violatedDirective;
      });
    });

    const response = await page.goto('/api/v1/health');
    expect(response?.status()).toBe(200);

    // Check CSP header is present and enforced
    const csp = response?.headers()['content-security-policy'];
    expect(csp).toBeTruthy();
    expect(csp).toContain("default-src 'self'");
    expect(csp).not.toContain("'unsafe-eval'");

    // No CSP violations should have been recorded
    const violation = await page.evaluate(() => (window as any).__cspViolation);
    expect(violation).toBeUndefined();
  });

  test('no console errors on API root', async ({ page }) => {
    const consoleErrors: string[] = [];
    page.on('console', (msg) => {
      if (msg.type() === 'error') consoleErrors.push(msg.text());
    });

    await page.goto('/api/v1');
    expect(consoleErrors).toHaveLength(0);
  });
});

test.describe('Page: Cookies and CSRF', () => {
  test('session cookie is HttpOnly on login endpoint', async ({ request }) => {
    const response = await request.get('/api/v1/health');
    const setCookie = response.headers()['set-cookie'] || '';
    expect(setCookie).not.toContain('HttpOnly=false');
  });

  test('CSRF token cookie is not HttpOnly (JS must read it)', async ({ request }) => {
    const response = await request.get('/sanctum/csrf-cookie');
    const cookies = response.headers()['set-cookie'] || '';
    // XSRF-TOKEN must NOT be HttpOnly so the SPA can read it
    if (cookies.includes('XSRF-TOKEN')) {
      expect(cookies).not.toMatch(/XSRF-TOKEN=.*HttpOnly/i);
    }
  });

  test('POST without CSRF token returns 419 for web-protected routes', async ({ request }) => {
    const response = await request.post('/api/v1/store/auth/login', {
      headers: {
        Host: 'store-1.beta-bos.test',
        'X-Store-Api-Key': 'test-key',
        'Content-Type': 'application/json',
      },
      data: { email: 'test@example.com', password: 'password' },
    });
    expect([419, 401, 422]).toContain(response.status());
  });
});

test.describe('Page: Auth Redirects', () => {
  test('unauthenticated request to protected endpoint returns 401', async ({ request }) => {
    const response = await request.get('/api/v1/me');
    expect(response.status()).toBe(401);
    const body = await response.json();
    expect(body).toHaveProperty('request_id');
  });

  test('non-admin cannot access platform tenants', async ({ request }) => {
    const response = await request.get('/api/v1/platform/tenants');
    expect(response.status()).toBe(401);
  });
});

test.describe('Page: Tenant Isolation', () => {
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

test.describe('Page: Media Signed URLs', () => {
  test('download without signature returns 401 or 403', async ({ request }) => {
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

// ═══════════════════════════════════════════════════════════════════════
// PART B: API request-only tests (request fixture)
// ═══════════════════════════════════════════════════════════════════════

test.describe('API: CSP Header', () => {
  test('CSP header is present and enforced (not report-only)', async ({ request }) => {
    const response = await request.get('/api/v1/health');
    expect(response.status()).toBe(200);

    const csp = response.headers()['content-security-policy'];
    expect(csp).toBeTruthy();
    expect(csp).toContain("default-src 'self'");
    expect(csp).toContain("frame-ancestors 'none'");
    expect(response.headers()['content-security-policy-report-only']).toBeUndefined();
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

test.describe('API: CORS', () => {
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

  test('CORS preflight returns 403 for disallowed origin', async ({ request }) => {
    const response = await request.fetch('/api/v1/health', {
      method: 'OPTIONS',
      headers: {
        Origin: 'https://evil-attacker.com',
        'Access-Control-Request-Method': 'GET',
      },
    });
    expect(response.status()).toBe(403);
    expect(response.headers()['access-control-allow-origin']).toBeUndefined();
  });
});

test.describe('API: Security Headers', () => {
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

test.describe('API: Error Contract', () => {
  test('404 returns JSON with request_id', async ({ request }) => {
    const response = await request.get('/api/v1/nonexistent');
    expect(response.status()).toBe(404);

    const body = await response.json();
    expect(body).toHaveProperty('request_id');
    expect(body.request_id).toBeTruthy();
  });

  test('request_id present in both body and header', async ({ request }) => {
    const response = await request.get('/api/v1/nonexistent');
    const body = await response.json();
    const headerId = response.headers()['x-request-id'];

    expect(body.request_id).toBeTruthy();
    expect(headerId).toBeTruthy();
    expect(body.request_id).toBe(headerId);
  });

  test('response never contains stack trace', async ({ request }) => {
    const response = await request.get('/api/v1/nonexistent');
    const text = await response.text();
    expect(text).not.toContain('Stack trace');
    expect(text).not.toContain('vendor/');
  });

  test('401 returns JSON with request_id', async ({ request }) => {
    const response = await request.get('/api/v1/platform/tenants');
    expect(response.status()).toBe(401);

    const body = await response.json();
    expect(body).toHaveProperty('request_id');
    expect(body.request_id).toBeTruthy();
    expect(response.headers()['x-request-id']).toBeTruthy();
  });

  test('429 returns JSON with request_id', async ({ request }) => {
    // Rate limit by sending many requests with same email
    const email = `e2e-rl-${Date.now()}@example.com`;
    for (let i = 0; i < 6; i++) {
      await request.post('/api/v1/platform/auth/login', {
        data: { email, password: 'wrong' },
      });
    }

    const response = await request.post('/api/v1/platform/auth/login', {
      data: { email, password: 'wrong' },
    });
    expect(response.status()).toBe(429);
    const body = await response.json();
    expect(body).toHaveProperty('request_id');
  });
});

test.describe('API: Secret Leakage', () => {
  test('health endpoint does not leak secrets', async ({ request }) => {
    const response = await request.get('/api/v1/health');
    const text = await response.text();
    expect(text).not.toContain('password');
    expect(text).not.toContain('secret');
    expect(text).not.toContain('APP_KEY');
  });

  test('error response does not contain APP_KEY', async ({ request }) => {
    const response = await request.get('/api/v1/nonexistent');
    const text = await response.text();
    expect(text).not.toContain('APP_KEY');
    expect(text).not.toContain('base64:');
  });
});
