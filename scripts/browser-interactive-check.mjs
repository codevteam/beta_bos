import { chromium } from 'playwright';

const STOREFRONT_URL = 'http://store1.test/';
const STORE_ADMIN_URL = 'http://panel.store1.test/';
const CHROME_PATH = 'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe';

async function measurePage(url, label) {
  console.log(`\n=== ${label} ===`);
  console.log(`URL: ${url}`);

  const browser = await chromium.launch({
    executablePath: CHROME_PATH,
    headless: true,
    args: [
      '--no-sandbox',
      '--disable-background-networking',
      '--disable-dev-shm-usage',
      '--disable-gpu',
      '--disable-setuid-sandbox',
      '--disable-sync',
      '--disable-translate',
      '--metrics-recording-only',
      '--no-first-run',
      '--safebrowsing-disable-auto-update',
    ],
  });

  const context = await browser.newContext({
    viewport: { width: 1280, height: 720 },
  });

  const page = await context.newPage();

  const consoleMessages = [];
  const failedRequests = [];
  const requestTimings = [];

  page.on('console', (msg) => {
    consoleMessages.push(msg);
    console.log(`[console ${msg.type()}] ${msg.text()}`);
  });

  page.on('pageerror', (error) => {
    console.log(`[pageerror] ${error.message}`);
  });

  page.on('requestfailed', (request) => {
    failedRequests.push({
      url: request.url(),
      error: request.failure()?.errorText ?? 'unknown',
    });
  });

  page.on('response', (response) => {
    const request = response.request();
    requestTimings.push({ url: request.url(), status: response.status() });
  });

  const startTime = Date.now();
  let navigationError = null;

  try {
    await page.goto(url, {
      waitUntil: 'domcontentloaded',
      timeout: 30000,
    });
  } catch (error) {
    navigationError = error instanceof Error ? error.message : String(error);
    console.log(`[navigation error] ${navigationError}`);
  }

  const navigationTime = Date.now() - startTime;
  console.log(`[navigation] domcontentloaded in ${navigationTime}ms`);

  await page.waitForTimeout(4000);

  const bodyText = await page.evaluate(() => document.body.innerText).catch(() => '');
  const appExists = await page.evaluate(() => !!document.getElementById('app')).catch(() => false);
  const bodyHtml = await page.evaluate(() => document.body.innerHTML).catch(() => '');
  const hasContent = bodyText.trim().length > 0;
  const longTasks = await page.evaluate(() => {
    try {
      return performance.getEntriesByType('longtask').map((entry) => ({
        duration: entry.duration,
        startTime: entry.startTime,
      }));
    } catch {
      return [];
    }
  }).catch(() => []);

  console.log(`[content] body text length: ${bodyText.trim().length}`);
  console.log(`[content] has visible content: ${hasContent}`);
  console.log(`[content] #app exists: ${appExists}`);
  console.log(`[performance] long tasks: ${longTasks.length}`);
  for (const task of longTasks.slice(0, 5)) {
    console.log(`  - duration ${task.duration.toFixed(0)}ms, start ${task.startTime.toFixed(0)}ms`);
  }
  if (bodyHtml.length < 3000) {
    console.log(`[content] body html: ${bodyHtml}`);
  }

  const slowRequests = requestTimings
    .filter((r) => r.status && r.status >= 400)
    .slice(0, 10);
  console.log(`[requests] total: ${requestTimings.length}, failed/slow: ${slowRequests.length}`);
  for (const req of slowRequests) {
    console.log(`  - ${req.url} (status ${req.status})`);
  }

  if (failedRequests.length > 0) {
    console.log(`[failed requests] ${failedRequests.length}`);
    for (const req of failedRequests.slice(0, 10)) {
      console.log(`  - ${req.url}: ${req.error}`);
    }
  }

  await browser.close();
}

(async () => {
  try {
    await measurePage(STOREFRONT_URL, 'storefront store1.test');
    await measurePage(STORE_ADMIN_URL, 'store-admin panel.store1.test');
  } catch (error) {
    console.error('Fatal error:', error);
    process.exit(1);
  }
})();
