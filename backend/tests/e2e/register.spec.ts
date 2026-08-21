import { test, expect } from '@playwright/test';

const domain = process.env.PLAYWRIGHT_DOMAIN_SUFFIX || 'beta-bos.test';
const apiPort = process.env.PLAYWRIGHT_API_PORT || '8000';
const sitePort = process.env.PLAYWRIGHT_SITE_PORT || '5174';

const siteBase = `http://${domain}:${sitePort}`;
const apiBase = `http://api.${domain}:${apiPort}`;

/**
 * Cross-domain CSRF rejection test host.
 * Requires `register-csrf-e2e.beta-bos.test` in the system hosts file
 * (see docs/v1/13-dev-environments-and-domains.md).
 * Set PLAYWRIGHT_CSRF_TEST_HOST to override.
 */
const csrfTestHost = process.env.PLAYWRIGHT_CSRF_TEST_HOST || 'register-csrf-e2e.beta-bos.test';

test('user can register a new store with CSRF', async ({ page }) => {
  // Navigate to the site registration page (SPA on port sitePort).
  const pageResponse = await page.goto(`${siteBase}/store-register`, { waitUntil: 'domcontentloaded' });
  expect(pageResponse?.status()).toBe(200);

  // Obtain the CSRF cookie from the API (cross-origin, via browser fetch).
  const csrfStatus = await page.evaluate(async (url) => {
    const response = await fetch(url, { credentials: 'include' });
    return response.status;
  }, `${apiBase}/sanctum/csrf-cookie`);
  expect(csrfStatus).toBe(204);

  // Read the XSRF-TOKEN cookie set by the API.
  const cookies = await page.context().cookies([apiBase]);
  const xsrfCookie = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN');
  expect(xsrfCookie).toBeDefined();
  expect(xsrfCookie?.httpOnly).toBe(false);

  // Submit the registration form via browser fetch (preserves cookie context).
  const registration = await page.evaluate(async ({ url, token, suffix }) => {
    const response = await fetch(url, {
      method: 'POST',
      credentials: 'include',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': decodeURIComponent(token),
      },
      body: JSON.stringify({
        store_name: `E2E CSRF ${suffix}`,
        manager_first_name: 'E2E',
        manager_last_name: 'CSRF',
        email: `e2e-csrf-${suffix}@example.test`,
        password: 'StrongPass1!',
        password_confirmation: 'StrongPass1!',
      }),
    });

    return { status: response.status, body: await response.json() };
  }, {
    url: `${apiBase}/api/v1/store/register`,
    token: xsrfCookie!.value,
    suffix: Date.now(),
  });

  expect(registration.status).toBe(200);
  expect(registration.body.tenant.slug).toBeTruthy();
});

test('register API rejects request without CSRF token', async ({ request }) => {
  const host = csrfTestHost;
  const payload = {
    store_name: 'CSRF Fail Store',
    manager_first_name: 'CSRF',
    manager_last_name: 'Fail',
    email: `register-csrf-e2e-${Date.now()}@example.test`,
    password: 'StrongPass1!',
    password_confirmation: 'StrongPass1!',
  };

  const response = await request.post(`http://${host}:${apiPort}/api/v1/store/register`, {
    data: payload,
    headers: {
      Host: host,
    },
  });

  expect(response.status()).toBe(419);
});
