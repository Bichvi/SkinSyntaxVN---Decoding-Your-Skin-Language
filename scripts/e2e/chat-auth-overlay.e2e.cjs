// Run against the local storefront; no account creation or form submission.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = new URL(process.env.E2E_BASE_URL || 'http://127.0.0.1:8080/');
assert.ok(['127.0.0.1', 'localhost'].includes(base.hostname), 'Use a local storefront');

async function assertUncovered(locator) {
  await locator.scrollIntoViewIfNeeded();
  assert.ok(await locator.evaluate(element => {
    const rect = element.getBoundingClientRect();
    const hit = document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2);
    return hit === element || element.contains(hit);
  }), 'A form control is covered by another layer');
}

async function checkViewport(browser, width, height) {
  const context = await browser.newContext({
    viewport: { width, height }, reducedMotion: 'reduce',
  });
  try {
    await context.route('**/*', route => {
      const url = new URL(route.request().url());
      return url.origin === base.origin ? route.continue() : route.abort();
    });
    const page = await context.newPage();
    page.setDefaultTimeout(8000);
    page.setDefaultNavigationTimeout(60000);
    await page.goto(new URL('index.php?r=tatca', base).href, { waitUntil: 'domcontentloaded' });
    const widget = page.locator('[data-ai-chat-widget]');
    const input = page.locator('[data-ai-chat-input]');
    const modal = page.locator('#authModal');
    await page.locator('[data-ai-chat-toggle]').click();
    await page.locator('[data-ai-chat-expand]').click();
    await input.fill('Giữ lại nội dung đang soạn');
    const conversation = await page.locator('.ai-chat-widget__stream').innerText();

    for (const mode of ['login', 'register']) {
      if (width >= 768) {
        // Keyboard activation also avoids the guest menu's hover toggle.
        await page.locator('#headerAccountDropdown').focus();
        await page.locator('#headerAccountDropdown').press('Space');
        await page.locator(`.header-account-menu [data-auth-tab="${mode}"]`).click();
      } else {
        // Mobile expanded chat covers the header; exercise the same modal lifecycle.
        await page.evaluate(mode => {
          document.querySelector(`.header-account-menu [data-auth-tab="${mode}"]`).click();
        }, mode);
      }
      await modal.waitFor({ state: 'visible' });
      await modal.evaluate(element => Promise.allSettled(
        element.getAnimations({ subtree: true }).map(animation => animation.finished)
      ));
      const field = modal.locator(`[data-auth-panel="${mode}"] input:not([type="hidden"])`).first();
      await assertUncovered(field);
      await field.fill(mode === 'login' ? 'overlay-check@example.test' : 'Kiểm tra giao diện');
      await field.press('Tab');
      assert.ok(await modal.evaluate(element => element.contains(document.activeElement)), 'Focus left the modal');
      assert.equal(await widget.evaluate(element => getComputedStyle(element).visibility), 'hidden');
      const headerBelowBackdrop = await page.evaluate(() => Number(getComputedStyle(
        document.querySelector('.site-header')
      ).zIndex) < Number(getComputedStyle(document.querySelector('.modal-backdrop')).zIndex));
      assert.ok(headerBelowBackdrop, 'Header covers the modal backdrop');
      await assertUncovered(modal.locator('.auth-modal-close'));
      await modal.locator('.auth-modal-close').click();
      await modal.waitFor({ state: 'hidden' });
      assert.equal(await widget.evaluate(element => getComputedStyle(element).visibility), 'visible');
      assert.ok(await widget.evaluate(element => element.classList.contains('is-expanded')));
      assert.equal(await input.inputValue(), 'Giữ lại nội dung đang soạn');
      assert.equal(await page.locator('.ai-chat-widget__stream').innerText(), conversation);
      await assertUncovered(input);
    }
    await page.locator('[data-ai-chat-expand]').click();
    await assertUncovered(input);
    await page.locator('[data-ai-chat-close]').click();
    await page.locator('#aiChatPanel').waitFor({ state: 'hidden' });
  } finally {
    await context.close();
  }
}

async function main() {
  const browser = await chromium.launch({ channel: 'chrome', timeout: 20000 });
  let failures = 0;
  try {
    for (const [width, height] of [[1920, 1080], [1366, 768], [768, 1024], [390, 844]]) {
      try {
        console.log(`CHECK chat/auth overlay ${width}x${height}`);
        await checkViewport(browser, width, height);
        console.log(`PASS chat/auth overlay ${width}x${height}`);
      } catch (error) {
        failures++;
        console.error(`FAIL chat/auth overlay ${width}x${height}: ${error.message}`);
      }
    }
  } finally {
    await browser.close();
  }
  process.exitCode = failures ? 1 : 0;
}

main().catch(error => { console.error(error); process.exitCode = 1; });
