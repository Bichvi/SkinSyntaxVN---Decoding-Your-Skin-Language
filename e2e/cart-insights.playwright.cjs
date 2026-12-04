const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');

// Local guest sessions only; no orders, account changes or catalog writes.
(async () => {
  const browser = await chromium.launch({ channel: 'chrome' });
  const base = process.env.E2E_BASE_URL || 'http://127.0.0.1:8080';
  const out = 'output/playwright/cart-insights';
  await fs.mkdir(out, { recursive: true });
  const results = [];
  try {
    for (const width of [1440, 390]) {
      const context = await browser.newContext({ viewport: { width, height: 1000 }, serviceWorkers: 'block' });
      const add = async id => {
        const res = await context.request.post(base + '/index.php?r=them_gio_hang_ajax', {
          form: { action: 'add_to_cart', product_id: id, quantity: '1' },
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        });
        assert.equal((await res.json()).ok, true);
      };
      await add('1624');
      await add('299');
      const page = await context.newPage();
      const errors = [];
      page.on('pageerror', e => errors.push(e.message));
      let mode = 'live';
      let failures = 0;
      await page.route('**/*r=cart_analyze', async route => {
        if (mode === 'unavailable') {
          failures++;
          await route.fulfill({status: 204, headers: {'X-Cart-Insights-State': 'unavailable'}});
        } else {
          const res = await route.fetch();
          await new Promise(resolve => setTimeout(resolve, 500));
          await route.fulfill({ response: res });
        }
      });
      await page.goto(base + '/index.php?r=giohang', { waitUntil: 'domcontentloaded' });
      const root = page.locator('[data-cart-insights]');
      await page.locator('.cin-loading').waitFor({ state: 'visible' });
      assert.equal(await root.getAttribute('aria-busy'), 'true');
      assert.equal(await page.locator('#checkoutButton').isEnabled(), true);
      await root.scrollIntoViewIfNeeded();
      await page.screenshot({ path: `${out}/loading-${width}.png` });
      await page.locator('.cin-conflicts').waitFor({ state: 'visible', timeout: 20000 });
      assert.match(await root.innerText(), /Glycolic Acid.*Retinol/);
      assert.match(await root.innerText(), /Obagi Retinol 0.5%/);
      assert.equal(await page.locator('#shippingValue').innerText(), 'Miễn phí');
      assert.equal(await root.getAttribute('aria-busy'), 'false');
      await page.screenshot({ path: `${out}/conflicts-${width}.png` });
      assert.equal(await root.evaluate(el => el.scrollWidth <= el.clientWidth + 1), true);

      let navigations = 0;
      page.on('framenavigated', frame => { if (frame === page.mainFrame()) navigations++; });
      // Unavailable is distinct from a successfully checked cart with no warnings.
      mode = 'unavailable';
      await page.locator('[data-product-id="299"] .btn-qty-plus').click();
      await page.locator('[data-cin-retry]').waitFor({ state: 'visible', timeout: 15000 });
      assert.equal(failures, 2, 'One automatic retry before manual recovery');
      assert.equal(await page.locator('#checkoutButton').isEnabled(), true);
      await page.screenshot({ path: `${out}/unavailable-${width}.png` });
      mode = 'live';
      await page.locator('[data-cin-retry]').focus();
      await page.keyboard.press('Enter');
      await page.locator('.cin-conflicts').waitFor({ state: 'visible', timeout: 15000 });

      await page.locator('[data-product-id="299"] .btn-delete').click();
      await page.waitForFunction(() => !document.querySelector('#cartItems [data-product-id="299"]'));
      await page.waitForFunction(() => document.querySelector('[data-cart-insights]').getAttribute('aria-busy') === 'false');
      assert.equal(await page.locator('.cin-conflicts').count(), 0);

      // Existing AJAX add handlers use fetch; rows, totals and analysis must update together.
      await page.locator('[data-product-id="1624"] .item-select').uncheck();
      await page.evaluate(async () => {
        const res = await fetch('/index.php?r=them_gio_hang_ajax', {
          method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded', Accept: 'application/json'},
          body: 'action=add_to_cart&product_id=299&quantity=1'
        });
        if (!(await res.json()).ok) throw new Error('Add failed');
      });
      await page.locator('#cartItems [data-product-id="299"]').waitFor();
      await page.locator('.cin-conflicts').waitFor({ state: 'visible', timeout: 15000 });
      assert.equal(await page.locator('[data-product-id="1624"] .item-select').isChecked(), false);
      assert.equal(await page.locator('#selectedCount').innerText(), '1');
      assert.equal(await page.locator('#shippingValue').innerText(), 'Miễn phí');
      assert.equal(navigations, 0, 'Cart changes must not reload the page');

      // A delayed warning from the old cart must never replace the current analysis.
      let release;
      let started;
      const gate = new Promise(resolve => { release = resolve; });
      const entered = new Promise(resolve => { started = resolve; });
      let held = false;
      await page.route('**/*r=cart_analyze', async route => {
        if (held) return route.fallback();
        held = true;
        started();
        await gate;
        await route.fulfill({ status: 200, contentType: 'text/html', body: '<div data-ssf>STALE_CART_WARNING</div>' }).catch(() => {});
      });
      await page.evaluate(() => document.dispatchEvent(new CustomEvent('cart:changed')));
      await entered;
      await page.locator('[data-product-id="299"] .btn-delete').click();
      await page.waitForFunction(() => !document.querySelector('#cartItems [data-product-id="299"]'));
      release();
      await page.waitForFunction(() => document.querySelector('[data-cart-insights]').getAttribute('aria-busy') === 'false');
      assert.doesNotMatch(await root.innerText(), /STALE_CART_WARNING/);
      assert.equal(await page.locator('.cin-conflicts').count(), 0);
      await page.emulateMedia({ reducedMotion: 'reduce' });
      await page.evaluate(() => document.dispatchEvent(new CustomEvent('cart:changed')));
      await page.locator('.cin-spinner').waitFor();
      assert.equal(await page.locator('.cin-spinner').evaluate(el => getComputedStyle(el).animationName), 'none');
      assert.deepEqual(errors, []);
      results.push({ width, liveConflicts: true, loading: true, retry: true, ajaxAddDelete: true, staleResponse: true, reducedMotion: true });
      await context.close();
    }
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, serviceWorkers: 'block' });
    const add = await context.request.post(base + '/index.php?r=them_gio_hang_ajax', {
      form: { action: 'add_to_cart', product_id: '191', quantity: '1' },
      headers: { Accept: 'application/json' }
    });
    assert.equal((await add.json()).ok, true);
    const page = await context.newPage();
    await page.goto(base + '/index.php?r=giohang', { waitUntil: 'domcontentloaded' });
    const row = page.locator('#cartItems [data-product-id="191"]');
    const unit = Number(await row.getAttribute('data-unit-price'));
    assert.ok(unit > 0 && unit < 700000, 'Shipping fixture must start below threshold');
    const fee = page.locator('#shippingValue');
    const digits = text => Number(text.replace(/\D/g, ''));
    assert.equal(digits(await fee.innerText()), 30000);
    const target = Math.ceil(700000 / unit);
    for (let qty = 2; qty <= target; qty++) {
      await row.locator('.btn-qty-plus').click();
      await page.waitForFunction(qty => document.querySelector('#cartItems .qty-input').value === String(qty), qty);
    }
    assert.equal(await fee.innerText(), 'Miễn phí');
    // Compare the PHP-rendered summary against the live JS summary as well.
    let server = await context.request.get(base + '/index.php?r=giohang');
    assert.match(await server.text(), /id="shippingValue">Miễn phí/);
    await row.locator('.btn-qty-minus').click();
    await page.waitForFunction(qty => document.querySelector('#cartItems .qty-input').value === String(qty), target - 1);
    assert.equal(digits(await fee.innerText()), 30000);
    server = await context.request.get(base + '/index.php?r=giohang');
    assert.match(await server.text(), /id="shippingValue">30\.000/);
    await row.locator('.item-select').uncheck();
    assert.equal(digits(await page.locator('#totalValue').innerText()), 0);
    assert.equal(await page.locator('#checkoutButton').isDisabled(), true);
    results.push({ shippingBelowAboveThreshold: true, serverAndBrowserAgree: true, emptySelection: true });
    await context.close();
    console.log(JSON.stringify(results));
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
