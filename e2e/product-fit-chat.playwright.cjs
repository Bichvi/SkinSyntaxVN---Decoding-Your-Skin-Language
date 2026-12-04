const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');

(async () => {
  const browser = await chromium.launch({ channel: 'chrome' });
  const base = process.env.PERF_BASE || 'http://127.0.0.1:8080';
  const results = [];
  try {
    for (const product of [
      { id: '1400', name: /Ellips/, question: 'Tóc bạn đang khô xơ hay hư tổn do uốn nhuộm?', option: 'Tóc khô xơ, có nhuộm' },
      { id: '191', name: /Klairs/, question: 'Bạn thuộc loại da nào và đang quan tâm vấn đề gì?', option: 'Da dầu' },
    ]) {
    const question = product.question;
    for (const width of [1440, 390]) {
      for (const tokenFirst of [false, true]) {
        const context = await browser.newContext({ viewport: { width, height: 900 }, serviceWorkers: 'block' });
        const page = await context.newPage();
        const requests = [];
        await page.route('**/*r=ai_chat_agent_stream', async route => {
          requests.push(route.request().postDataJSON());
          const token = `event: token\ndata: ${JSON.stringify({ text: question })}\n\n`;
          const ui = `event: ui\ndata: ${JSON.stringify({ kind: 'clarify', payload: { question, options: [product.option] } })}\n\n`;
          await route.fulfill({ contentType: 'text/event-stream', body: (tokenFirst ? token + ui : ui + token) + 'event: done\ndata: {}\n\n' });
        });
        await page.goto(base + '/index.php?r=chitiet&id=' + product.id, { waitUntil: 'domcontentloaded' });
        await page.locator('[data-ai-product-fit]').click();
        await page.locator('[data-ai-chat-submit]').waitFor({ state: 'visible' });
        await page.waitForFunction(() => document.querySelector('[data-ai-chat-submit]')?.textContent === 'Gửi');
        await page.waitForFunction(() => getComputedStyle(document.querySelector('.ai-chat-widget__panel')).opacity === '1');
        assert.equal(requests[0].current_product_id, product.id);
        assert.match(requests[0].message, product.name);
        assert.doesNotMatch(requests[0].message, /phù hợp với da của tôi|thông tin về da của tôi/);
        assert.doesNotMatch(await page.locator('[data-ai-product-fit]').getAttribute('aria-label'), /với da/);
        const verify = async () => {
          const state = await page.locator('[data-ai-chat-stream]').evaluate((stream, question) => {
            const rows = [...stream.querySelectorAll('.ai-chat-widget__bubble-row--assistant')];
            return {
              matches: stream.innerText.split(question).length - 1,
              outside: [...stream.querySelectorAll('[data-ai-agent-ui]')].some(e => !e.closest('.ai-chat-widget__bubble')),
              empty: rows.some(e => !e.querySelector('.ai-chat-widget__bubble-text').textContent.trim() && !e.querySelector('[data-ai-agent-ui]')?.textContent.trim()),
              overflow: stream.scrollWidth > stream.clientWidth + 1,
            };
          }, question);
          assert.equal(state.matches, 1, JSON.stringify(state));
          assert.equal(state.outside, false);
          assert.equal(state.empty, false);
          assert.equal(state.overflow, false);
        };
        await verify();
        if (width === 1440) {
          await page.locator('[data-ai-chat-expand]').click();
          await page.waitForFunction(() => !document.querySelector('.ai-chat-widget__panel').getAnimations().length);
          await verify();
        }
        await fs.mkdir('output/playwright/product-fit-chat', { recursive: true });
        await page.screenshot({ path: `output/playwright/product-fit-chat/${product.id}-${width}-${tokenFirst ? 'token-first' : 'ui-first'}.png` });
        await page.locator('[data-ai-agent-ui] button', { hasText: product.option }).click();
        await page.waitForFunction(() => document.querySelector('[data-ai-chat-submit]')?.textContent === 'Gửi');
        assert.equal(requests[1].current_product_id, product.id);
        assert.equal(requests[1].message, product.option);
        results.push({ productId: product.id, width, tokenFirst, passed: true });
        await context.close();
      }
    }
    }
    console.log(JSON.stringify(results));
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
