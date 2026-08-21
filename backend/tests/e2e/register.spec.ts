import { test, expect } from '@playwright/test';

/**
 * Cross-domain CSRF rejection test host.
 * Requires `register-csrf-e2e.beta-bos.test` in the system hosts file
 * (see docs/v1/13-dev-environments-and-domains.md).
 * Set PLAYWRIGHT_CSRF_TEST_HOST to override.
 */
const csrfTestHost = process.env.PLAYWRIGHT_CSRF_TEST_HOST || 'register-csrf-e2e.beta-bos.test';

test('user can register a new store with CSRF', async ({ page }) => {
  await page.goto('/panel/register');

  await page.fill('input[autocomplete="organization"]', 'My Test Store');
  await page.fill('input[autocomplete="given-name"]', 'Test');
  await page.fill('input[autocomplete="family-name"]', 'User');
  await page.fill('input[autocomplete="email"]', `test${Date.now()}@example.test`);
  await page.fill('input[autocomplete="new-password"]', 'StrongPass1!');
  await page.fill('input[autocomplete="new-password"]:nth-of-type(2)', 'StrongPass1!');

  await page.click('button[type="submit"]');

  await expect(page).toHaveURL('/panel/dashboard');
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

  const response = await request.post(`http://${host}/api/v1/store/register`, {
    data: payload,
    headers: {
      Host: host,
    },
  });

  expect(response.status()).toBe(419);
});
