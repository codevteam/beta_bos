import { defineConfig } from '@playwright/test';
import { existsSync } from 'fs';
import { platform } from 'os';
import { join } from 'path';

/**
 * Local defaults use PHP from PATH, system Chrome when available, and the
 * development domains listed in docs/v1/13-dev-environments-and-domains.md.
 *
 * Set PHP_BIN for a PHP CLI outside PATH. Set PLAYWRIGHT_BROWSER_CHANNEL to
 * chrome or msedge, or PLAYWRIGHT_BROWSER_EXECUTABLE_PATH for an explicit
 * browser. Set PLAYWRIGHT_VITE_BIN when `npx vite` is not available.
 */
const isWindows = platform() === 'win32';
const isLinux = platform() === 'linux';
const isMac = platform() === 'darwin';
const domain = process.env.PLAYWRIGHT_DOMAIN_SUFFIX || 'beta-bos.test';
const apiPort = Number(process.env.PLAYWRIGHT_API_PORT || '8000');
const storeAdminPort = Number(process.env.PLAYWRIGHT_STORE_ADMIN_PORT || '5173');
const sitePort = Number(process.env.PLAYWRIGHT_SITE_PORT || '5174');
const storefrontPort = Number(process.env.PLAYWRIGHT_STOREFRONT_PORT || '5175');
const platformAdminPort = Number(process.env.PLAYWRIGHT_PLATFORM_ADMIN_PORT || '5176');
const apiBase = `http://api.${domain}:${apiPort}`;
const siteBase = `http://${domain}:${sitePort}`;
const storefrontBase = `http://store-1.${domain}:${storefrontPort}`;
const platformAdminBase = `http://admin.${domain}:${platformAdminPort}`;
const storeAdminBase = `http://panel.store-1.${domain}:${storeAdminPort}`;

/**
 * Environment-driven CSP that matches the multi-domain development topology.
 * connect-src includes every SPA origin that needs to reach the API.
 * style-src includes Google Fonts origin used by storefront and site apps.
 * font-src includes Google Fonts static asset origin.
 */
const cspHeader = process.env.PLAYWRIGHT_CSP_HEADER
  || [
    "default-src 'self'",
    "script-src 'self' 'unsafe-inline'",
    "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
    "img-src 'self' data: https:",
    "font-src 'self' data: https://fonts.gstatic.com",
    `connect-src 'self' ${apiBase} ${siteBase} ${storefrontBase} ${storeAdminBase} ${platformAdminBase} http://127.0.0.1:${apiPort}`,
    "frame-ancestors 'none'",
  ].join('; ');

function resolveBrowserPath(): string | undefined {
  const explicitPath = process.env.PLAYWRIGHT_BROWSER_EXECUTABLE_PATH;
  if (explicitPath) return explicitPath;

  const requestedChannel = process.env.PLAYWRIGHT_BROWSER_CHANNEL;
  const candidates: string[] = [];

  if (isWindows) {
    const chrome = [
      'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
      'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
    ];
    const edge = [
      'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
      'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
    ];
    candidates.push(...(requestedChannel === 'msedge' ? edge : requestedChannel === 'chrome' ? chrome : [...chrome, ...edge]));
  } else if (isLinux) {
    candidates.push('/usr/bin/google-chrome', '/usr/bin/google-chrome-stable', '/usr/bin/chromium', '/usr/bin/microsoft-edge');
  } else if (isMac) {
    candidates.push('/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge');
  }

  return candidates.find(existsSync);
}

const browserPath = resolveBrowserPath();
const phpBin = process.env.PHP_BIN || 'php';
const phpIni = process.env.PHP_INI || join('..', '.php', 'php.ini');
const viteBin = process.env.PLAYWRIGHT_VITE_BIN || 'npx vite';
const reuseExistingServer = process.env.PLAYWRIGHT_REUSE_EXISTING_SERVER === 'true';
const phpCommand = `"${phpBin}" -c "${phpIni}" -S 0.0.0.0:${apiPort} -t public`;
const serverEnv = {
  APP_ENV: 'production',
  CORS_ALLOWED_ORIGINS: [
    siteBase,
    `http://admin.${domain}:${platformAdminPort}`,
    `http://store-1.${domain}:${storefrontPort}`,
    `http://panel.store-1.${domain}:${storeAdminPort}`,
  ].join(','),
  SANCTUM_STATEFUL_DOMAINS: [
    domain,
    `${domain}:${sitePort}`,
    `api.${domain}`,
    `api.${domain}:${apiPort}`,
    `admin.${domain}:${platformAdminPort}`,
    `store-1.${domain}:${storefrontPort}`,
    `panel.store-1.${domain}:${storeAdminPort}`,
  ].join(','),
  VITE_CSP_HEADER: cspHeader,
  CSP_HEADER: cspHeader,
};

function previewCommand(port: number): string {
  return `npm run build && ${viteBin} preview --host 0.0.0.0 --strictPort --port ${port}`;
}

export default defineConfig({
  testDir: './tests/e2e',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  workers: 1,
  reporter: 'list',
  timeout: 60_000,
  use: {
    baseURL: `http://panel.store-1.${domain}:${storeAdminPort}`,
    trace: 'on-first-retry',
    viewport: { width: 1280, height: 720 },
    launchOptions: {
      executablePath: browserPath,
      args: ['--headless=new', '--no-sandbox', '--disable-background-networking', '--disable-dev-shm-usage', '--disable-gpu'],
    },
  },
  projects: [{ name: 'chromium', use: {} }],
  webServer: [
    { command: phpCommand, url: `${apiBase}/up`, reuseExistingServer, cwd: '.', env: serverEnv },
    { command: previewCommand(storeAdminPort), url: `http://panel.store-1.${domain}:${storeAdminPort}`, reuseExistingServer, cwd: '../apps/store-admin', env: { ...serverEnv, VITE_APP_HOST: `panel.store-1.${domain}`, VITE_API_BASE_URL: apiBase + '/api/v1', VITE_AUTH_BASE_URL: apiBase } },
    { command: previewCommand(sitePort), url: siteBase, reuseExistingServer, cwd: '../apps/site', env: { ...serverEnv, VITE_API_BASE_URL: apiBase + '/api/v1', VITE_AUTH_BASE_URL: apiBase } },
    { command: previewCommand(platformAdminPort), url: `http://admin.${domain}:${platformAdminPort}`, reuseExistingServer, cwd: '../apps/platform-admin', env: serverEnv },
    { command: previewCommand(storefrontPort), url: `http://store-1.${domain}:${storefrontPort}`, reuseExistingServer, cwd: '../apps/storefront', env: { ...serverEnv, VITE_APP_HOST: `store-1.${domain}`, VITE_API_BASE_URL: apiBase + '/api/v1', VITE_AUTH_BASE_URL: apiBase } },
  ],
});
