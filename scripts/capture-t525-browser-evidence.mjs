import { mkdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { chromium } from 'playwright';

const runId = new Date().toISOString().replaceAll(':', '').replaceAll('.', '');
const outputDir = join('test-results', 't525-browser', runId);
const targets = [
    { name: 'storefront', url: 'http://store1.test/' },
    { name: 'store-admin', url: 'http://panel.store1.test/' },
];

await mkdir(outputDir, { recursive: true });

const executablePath = process.env.T525_BROWSER_EXECUTABLE;
const browser = await chromium.launch({
    headless: true,
    timeout: 15_000,
    ...(executablePath ? { executablePath } : {}),
});
const context = await browser.newContext();
const evidence = { runId, startedAt: new Date().toISOString(), pages: [] };

await context.tracing.start({ screenshots: true, snapshots: true, sources: false });

try {
    await Promise.all(targets.map(async (target) => {
        const page = await context.newPage();
        const pageEvidence = {
            name: target.name,
            url: target.url,
            console: [],
            requests: [],
            failures: [],
        };

        page.on('console', (message) => {
            pageEvidence.console.push({ type: message.type(), text: message.text() });
        });
        page.on('response', (response) => {
            pageEvidence.requests.push({
                method: response.request().method(),
                status: response.status(),
                url: response.url(),
            });
        });
        page.on('requestfailed', (request) => {
            pageEvidence.failures.push({ url: request.url(), failure: request.failure()?.errorText ?? 'unknown' });
        });

        const response = await page.goto(target.url, { waitUntil: 'domcontentloaded', timeout: 15_000 });
        await page.waitForTimeout(1_000);
        const performance = await page.evaluate(() => performance.getEntriesByType('resource').map((entry) => ({
            name: entry.name,
            durationMs: Math.round(entry.duration * 100) / 100,
            transferSize: entry.transferSize,
        })));

        pageEvidence.navigation = {
            status: response?.status() ?? null,
            finalUrl: page.url(),
            title: await page.title(),
            performance,
        };

        await page.screenshot({ path: join(outputDir, `${target.name}.png`), fullPage: true });
        evidence.pages.push(pageEvidence);
        await page.close();
    }));
} finally {
    evidence.finishedAt = new Date().toISOString();
    await context.tracing.stop({ path: join(outputDir, 'trace.zip') });
    await browser.close();
}

await writeFile(join(outputDir, 'evidence.json'), `${JSON.stringify(evidence, null, 2)}\n`);
console.log(`T-525 browser evidence: ${outputDir}`);
