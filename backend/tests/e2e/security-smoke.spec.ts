import { expect, test, type Page } from '@playwright/test';

const domain = process.env.PLAYWRIGHT_DOMAIN_SUFFIX || 'beta-bos.test';
const apiPort = process.env.PLAYWRIGHT_API_PORT || '8000';
const storeAdminPort = process.env.PLAYWRIGHT_STORE_ADMIN_PORT || '5173';
const sitePort = process.env.PLAYWRIGHT_SITE_PORT || '5174';
const storefrontPort = process.env.PLAYWRIGHT_STOREFRONT_PORT || '5175';
const platformAdminPort = process.env.PLAYWRIGHT_PLATFORM_ADMIN_PORT || '5176';

const apiBase = `http://api.${domain}:${apiPort}`;
const siteBase = `http://${domain}:${sitePort}`;
const storeAdminBase = `http://panel.store-1.${domain}:${storeAdminPort}`;
const platformAdminBase = `http://admin.${domain}:${platformAdminPort}`;
const storefrontBase = `http://store-1.${domain}:${storefrontPort}`;

async function installCspCollector(page: Page): Promise<void> {
  await page.addInitScript(() => {
    const violations: Array<{ blockedURI: string; violatedDirective: string }> = [];
    document.addEventListener('securitypolicyviolation', (event) => {
      violations.push({
        blockedURI: event.blockedURI,
        violatedDirective: event.violatedDirective,
      });
    });
    (window as Window & { cspViolations?: unknown }).cspViolations = violations;
  });
}

async function expectNoCspViolations(page: Page): Promise<void> {
  await expect.poll(async () => page.evaluate(() => (
    (window as Window & { cspViolations?: unknown[] }).cspViolations || []
  ))).toEqual([]);
}

test.describe('API smoke tests', () => {
  test('API health uses the development API domain and returns 200', async ({ request }) => {
    const response = await request.get(`${apiBase}/api/v1/health`);

    expect(response.status()).toBe(200);
  });

  test('API returns enforced CSP without unsafe-eval', async ({ request }) => {
    const response = await request.get(`${apiBase}/api/v1/health`);
    const csp = response.headers()['content-security-policy'];

    expect(response.status()).toBe(200);
    expect(response.headers()['content-security-policy-report-only']).toBeUndefined();
    expect(csp).toContain("default-src 'self'");
    expect(csp).not.toContain("'unsafe-eval'");
  });

  test('API allows the site development origin with credentials', async ({ request }) => {
    const response = await request.get(`${apiBase}/api/v1/health`, {
      headers: { Origin: siteBase },
    });

    expect(response.status()).toBe(200);
    expect(response.headers()['access-control-allow-origin']).toBe(siteBase);
    expect(response.headers()['access-control-allow-credentials']).toBe('true');
  });
});

test.describe('Real browser SPA tests on development domains', () => {
  test('site registration route renders on beta-bos.test', async ({ page }) => {
    const response = await page.goto(`${siteBase}/store-register`, { waitUntil: 'domcontentloaded' });

    expect(response?.status()).toBe(200);
    await expect(page.locator('#app')).toBeVisible();
    await expect(page.locator('input[autocomplete="organization"]')).toBeVisible();
  });

  test('store-admin unauthenticated route redirects to setup on its tenant domain', async ({ page }) => {
    const response = await page.goto(`${storeAdminBase}/products`, { waitUntil: 'domcontentloaded' });

    expect(response?.status()).toBe(200);
    await expect(page).toHaveURL(`${storeAdminBase}/setup`);
    await expect(page.locator('#app')).toBeVisible();
  });

  test('platform admin login renders on admin.beta-bos.test', async ({ page }) => {
    const response = await page.goto(`${platformAdminBase}/login`, { waitUntil: 'domcontentloaded' });

    expect(response?.status()).toBe(200);
    await expect(page.locator('#app')).toBeVisible();
    await expect(page.locator('input[type="email"]')).toBeVisible();
  });

  test('storefront redirects to home on its tenant domain', async ({ page }) => {
    const response = await page.goto(`${storefrontBase}/`, { waitUntil: 'domcontentloaded' });

    expect(response?.status()).toBe(200);
    await expect(page).toHaveURL(`${storefrontBase}/home`);
    await expect(page.locator('#app')).toBeVisible();
  });
});

test.describe('CSP browser tests', () => {
  test('API CSP is enforced, SPA renders cleanly with no browser violations', async ({ page, request }) => {
    await installCspCollector(page);
    const apiResponse = await request.get(`${apiBase}/api/v1/health`);
    const apiCsp = apiResponse.headers()['content-security-policy'];

    // Verify the API CSP is structurally correct.
    expect(apiResponse.status()).toBe(200);
    expect(apiCsp).toContain("default-src 'self'");
    expect(apiCsp).toContain("frame-ancestors 'none'");
    expect(apiCsp).not.toContain("'unsafe-eval'");

    // SPA renders via Vite preview (static file server — no CSP headers
    // by design; CSP is enforced at API/reverse-proxy level).
    const response = await page.goto(`${storefrontBase}/`, { waitUntil: 'domcontentloaded' });
    expect(response?.status()).toBe(200);
    await expect(page.locator('#app')).toBeVisible();
    await expectNoCspViolations(page);
  });
});

test.describe('CSRF browser tests', () => {
  test('site obtains an API CSRF cookie and registers a store with the preserved XSRF token', async ({ page }) => {
    const pageResponse = await page.goto(`${siteBase}/store-register`, { waitUntil: 'domcontentloaded' });
    expect(pageResponse?.status()).toBe(200);

    const csrfStatus = await page.evaluate(async (url) => {
      const response = await fetch(url, { credentials: 'include' });
      return response.status;
    }, `${apiBase}/sanctum/csrf-cookie`);
    expect(csrfStatus).toBe(204);

    const cookies = await page.context().cookies([apiBase]);
    const xsrfCookie = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN');
    expect(xsrfCookie).toBeDefined();
    expect(xsrfCookie?.httpOnly).toBe(false);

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
          store_name: `Browser CSRF ${suffix}`,
          manager_first_name: 'Browser',
          manager_last_name: 'Verification',
          email: `browser-csrf-${suffix}@example.test`,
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
});
