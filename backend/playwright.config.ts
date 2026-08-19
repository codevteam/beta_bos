import { defineConfig, devices } from '@playwright/test';

/**
 * Playwright configuration for security smoke tests.
 *
 * webServer starts:
 *   1. Laravel backend on :8000
 *   2. store-admin SPA (Vite dev) on :5173
 *   3. platform-admin SPA (Vite dev) on :5174
 *   4. storefront SPA (Vite dev) on :5175
 *
 * Tests navigate to the real SPA pages via browser context.
 * API-only tests are labeled separately.
 */
export default defineConfig({
  testDir: './tests/e2e',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  workers: process.env.CI ? 1 : 1,
  reporter: 'list',
  timeout: 30_000,
  use: {
    baseURL: 'http://127.0.0.1:5173',
    trace: 'on-first-retry',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
  webServer: [
    {
      command: '"C:\\php\\php-8.4.24\\php.exe" -S 127.0.0.1:8000 -t public',
      url: 'http://127.0.0.1:8000/up',
      reuseExistingServer: true,
      cwd: '.',
    },
    {
      command: 'npx vite --port 5173',
      url: 'http://127.0.0.1:5173',
      reuseExistingServer: true,
      cwd: '../apps/store-admin',
    },
    {
      command: 'npx vite --port 5174',
      url: 'http://127.0.0.1:5174',
      reuseExistingServer: true,
      cwd: '../apps/platform-admin',
    },
    {
      command: 'npx vite --port 5175',
      url: 'http://127.0.0.1:5175',
      reuseExistingServer: true,
      cwd: '../apps/storefront',
    },
  ],
});
