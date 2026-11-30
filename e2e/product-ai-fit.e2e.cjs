// Guest regression: the product-fit CTA opens Syna in place and sends product context.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = new URL(process.env.E2E_BASE_URL || 'http://127.0.0.1:8080/');
assert.ok(['127.0.0.1', 'localhost'].includes(base.hostname), 'Use a local test storefront');

(async () => {
  const executablePath = process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined;
  const browser = await chromium.launch({ headless: true, executablePath });
  const viewport = {
    width: Number(process.env.E2E_VIEWPORT_WIDTH || 1366),
    height: Number(process.env.E2E_VIEWPORT_HEIGHT || 768),
  };
  const context = await browser.newContext({ viewport });
  const page = await context.newPage();
  let sentMessage = '';

  try {
    page.setDefaultTimeout(15000);
    await page.route('**/index.php?r=ai_chat_*', async route => {
      const request = route.request();
      const payload = request.postDataJSON?.() || {};
      sentMessage = String(payload.message || sentMessage);
      const routeName = new URL(request.url()).searchParams.get('r') || '';

      if (routeName === 'ai_chat_agent_stream') {
        await route.fulfill({
          status: 200,
          contentType: 'text/event-stream; charset=utf-8',
          body: 'event: token\ndata: {"text":"Đã nhận câu hỏi."}\n\nevent: done\ndata: {"survey_eligible":false}\n\n',
        });
        return;
      }

      await route.fulfill({
        status: 200,
        contentType: 'application/json; charset=utf-8',
        body: JSON.stringify({ ok: true, answer: 'Đã nhận câu hỏi.', products: [], conflicts: [] }),
      });
    });

    const listingResponse = await page.goto(new URL('index.php?r=tatca', base).href, { waitUntil: 'domcontentloaded' });
    assert.equal(listingResponse.status(), 200);
    const detailHref = await page.locator('a[href*="r=chitiet"][href*="id="]').first().getAttribute('href');
    assert.ok(detailHref, 'Expected at least one product detail link');

    const detailResponse = await page.goto(new URL(detailHref, base).href, { waitUntil: 'domcontentloaded' });
    assert.equal(detailResponse.status(), 200);
    const beforeClickUrl = page.url();

    const welcomeClose = page.locator('[data-welcome-close]').first();
    if (await welcomeClose.isVisible().catch(() => false)) await welcomeClose.click();

    const fitButton = page.locator('[data-ai-product-fit]');
    const productName = await fitButton.getAttribute('data-product-name');
    const productId = await fitButton.getAttribute('data-product-id');
    assert.ok(productName && productId, 'Product-fit CTA must carry product context');

    await fitButton.click();
    await page.locator('[data-ai-chat-widget].is-open [data-ai-chat-panel]').waitFor({ state: 'visible' });
    await page.waitForFunction(() => {
      const bubble = document.querySelector('[data-ai-chat-widget] .ai-chat-widget__bubble--user');
      return Boolean(bubble && bubble.textContent && bubble.textContent.includes('có phù hợp với da của tôi không'));
    });

    const userMessage = await page.locator('[data-ai-chat-widget] .ai-chat-widget__bubble--user').last().innerText();
    assert.match(userMessage, new RegExp(productId.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')));
    assert.ok(userMessage.includes(productName), 'The chat question must include the product name');
    assert.equal(page.url(), beforeClickUrl, 'The CTA must not navigate away from the product page');
    await page.waitForFunction(() => document.querySelector('[data-ai-chat-submit]')?.disabled === false);
    assert.ok(sentMessage.includes(productName) && sentMessage.includes(productId), 'The AI request must include product context');

    console.log(`Guest product-fit chat CTA PASS (${viewport.width}x${viewport.height})`);
  } finally {
    await context.close();
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
