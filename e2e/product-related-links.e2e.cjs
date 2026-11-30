// Regression: stale association-rule IDs must never render clickable empty product cards.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = new URL(process.env.E2E_BASE_URL || 'http://127.0.0.1:8080/');
assert.ok(['127.0.0.1', 'localhost'].includes(base.hostname), 'Use a local test storefront');

(async () => {
  const executablePath = process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined;
  const viewport = {
    width: Number(process.env.E2E_VIEWPORT_WIDTH || 1366),
    height: Number(process.env.E2E_VIEWPORT_HEIGHT || 768),
  };
  const browser = await chromium.launch({ headless: true, executablePath });
  const context = await browser.newContext({ viewport });
  const page = await context.newPage();

  try {
    page.setDefaultTimeout(15000);
    const response = await page.goto(new URL('index.php?r=chitiet&id=5689', base).href, { waitUntil: 'domcontentloaded' });
    assert.equal(response.status(), 200);
    assert.equal(await page.getByText('Không tìm thấy sản phẩm.', { exact: true }).count(), 0);

    const welcomeClose = page.locator('[data-welcome-close]').first();
    if (await welcomeClose.isVisible().catch(() => false)) await welcomeClose.click();

    const block = page.locator('[data-routine-recommendation-block]');
    await block.waitFor({ state: 'visible' });
    assert.equal(await block.getByText('Sản phẩm liên quan', { exact: true }).count(), 0, 'Empty fallback title must not render');

    const productLink = block.locator('a.text-decoration-none[href*="r=chitiet"][href*="id="]').first();
    const href = await productLink.getAttribute('href');
    assert.ok(href && !href.includes('id=6378'), `Expected a current catalog link, received ${href}`);

    await productLink.click();
    await page.waitForLoadState('domcontentloaded');
    assert.notEqual(page.url(), new URL('index.php?r=chitiet&id=5689', base).href);
    assert.equal(await page.getByText('Không tìm thấy sản phẩm.', { exact: true }).count(), 0, 'Related product link must open an existing product');

    console.log(`Related product links PASS (${viewport.width}x${viewport.height})`);
  } finally {
    await context.close();
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
