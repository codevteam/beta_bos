import { test, expect } from '@playwright/test';

test('user can register a new store', async ({ page }) => {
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
