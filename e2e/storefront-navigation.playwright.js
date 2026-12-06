const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const { mkdir } = require('node:fs/promises');
const path = require('node:path');

const base = process.env.STOREFRONT_TEST_URL || 'http://127.0.0.1:18082';
const output = path.join('output', 'playwright', 'storefront-navigation');
const viewports = [[390, 844], [430, 932], [768, 1024], [1024, 768], [1440, 900], [1920, 1080]];
const stocked = process.env.STOREFRONT_PRODUCT_ID || '6376';
const soldOut = process.env.STOREFRONT_SOLD_OUT_ID;
const email = process.env.STOREFRONT_TEST_EMAIL;
const password = process.env.STOREFRONT_TEST_PASSWORD;
const navigationOnly = process.env.STOREFRONT_NAV_ONLY === '1';
const cartResponse = response => response.request().method() === 'POST' && new URL(response.url()).searchParams.get('r') === 'them_gio_hang_ajax';
const favoriteResponse = response => response.request().method() === 'POST' && new URL(response.url()).searchParams.get('r') === 'favorite_toggle';
const detailUrl = id => '/index.php?r=chitiet&id=' + encodeURIComponent(id);

async function assertFits(page) {
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Page fits viewport');
}

async function go(page, url) {
  const response = await page.goto(base + url, { waitUntil: 'domcontentloaded' });
  assert.equal(response.status(), 200, url);
  await page.locator('.site-header').waitFor();
  // The first DOMContentLoaded can belong to the loading shell. Wait for
  // the real storefront's deferred menu handlers before sending keyboard input.
  await page.waitForLoadState('domcontentloaded');
}

async function checkNavigation(page, width) {
  const drawerMode = width < 992;
  const trigger = page.locator(drawerMode ? '.mobile-menu-toggle' : '#headerCatalogDropdown');
  const panel = page.locator(drawerMode ? '#mobileNavOffcanvas' : '#headerCatalogMenu');
  const nav = page.locator(drawerMode ? '#mobileNavOffcanvas nav[aria-label="Điều hướng cửa hàng"]' : '.utility-strip');

  await trigger.focus();
  await page.keyboard.press('Enter');
  await panel.waitFor();
  if (drawerMode && !await nav.getByText('Sản phẩm mới', { exact: true }).isVisible()) {
    await nav.locator('summary').filter({ hasText: /^Sản phẩm$/u }).click();
  }
  const labels = await nav.locator(drawerMode ? 'summary' : '[data-nav-trigger]').allTextContents();
  assert.deepEqual(labels.map(l => l.trim()).slice(0, 3), ['Sản phẩm', 'Thương hiệu', 'Ưu đãi']);
  assert.equal(labels.some(l => l.trim() === 'Trang chủ'), false);
  if (!drawerMode) {
    await panel.getByRole('link', { name: 'Mở gợi ý routine' }).waitFor();
    assert.ok(await panel.locator('.storefront-mega__card-title').count() > 0, 'Existing category cards are present');
    const expectedColumns = width < 1200 ? 3 : 4;
    assert.equal(await panel.locator('.storefront-mega__grid--categories').evaluate(grid => getComputedStyle(grid).gridTemplateColumns.split(' ').length), expectedColumns);
    assert.equal(await page.locator('.header-nav-shell [data-nav-trigger]').count(), 1);
    if (width === 1024 || width === 1440) {
      await page.screenshot({ path: path.join(output, 'header-catalog-' + width + '.png') });
    }
    const utility = await page.locator('.utility-strip__inner').evaluate(el => {
      const links = Array.from(el.querySelectorAll('.utility-links > :is(a,span,details,.utility-nav-section)'));
      const positions = links.filter(link => link.offsetWidth).map(link => link.getBoundingClientRect());
      const centers = positions.map(r => r.top + r.height / 2);
      const edge = el.getBoundingClientRect();
      return {
        phone: el.querySelector('a[href^="tel:"]')?.getAttribute('href'),
        delta: Math.max(...centers) - Math.min(...centers),
        fits: positions.every(r => r.left >= edge.left && r.right <= edge.right)
      };
    });
    assert.deepEqual(utility, { phone: 'tel:0398606281', delta: utility.delta, fits: true });
    assert.ok(utility.delta < 2, 'Utility text and social icons share a row');
    await page.keyboard.press('Escape');
    await panel.waitFor({ state: 'hidden' });
    await trigger.hover();
    await panel.waitFor();
    assert.equal(await panel.evaluate(menu => {
      const rect = document.querySelector('.detail-favorite--gallery').getBoundingClientRect();
      const x = rect.x + rect.width / 2;
      const y = rect.y + rect.height / 2;
      const bounds = menu.getBoundingClientRect();
      return x < bounds.left || x > bounds.right || y < bounds.top || y > bounds.bottom || menu.contains(document.elementFromPoint(x, y));
    }), true, 'Mega menu is above gallery controls');
    await page.locator('#headerBrandsDropdown').hover();
    const brands = page.locator('#headerBrandsMenu');
    await brands.waitFor();
    await panel.waitFor({ state: 'hidden' });
    assert.ok(await brands.locator('a[href*="thuong_hieu"]').count() > 0, 'Brands come from catalog');
    assert.equal(await brands.boundingBox().then(b => b.x + b.width <= width), true);
    if (width === 1440) {
      await brands.locator('input[name=q]').fill('La Roche');
      await Promise.all([page.waitForURL(/view=brands.*q=La\+Roche/u), brands.locator('button[type=submit]').click()]);
      await page.getByRole('heading', { name: 'Thương hiệu', exact: true }).waitFor();
      await page.locator('#headerBrandsDropdown.is-current').waitFor();
    }
    await page.locator('#headerOffersDropdown').click();
    const offers = page.locator('#headerOffersMenu');
    await offers.waitFor();
    await offers.getByRole('link', { name: /Flash Sale/u }).waitFor();
    await offers.getByRole('link', { name: /Voucher của tôi/u }).waitFor();
    await page.mouse.click(width - 30, page.viewportSize().height - 180);
    await offers.waitFor({ state: 'hidden' });
    const products = page.locator('#headerProductsMenu');
    await page.locator('#headerProductsDropdown').focus();
    await page.keyboard.press('ArrowDown');
    await products.getByRole('link', { name: 'Sản phẩm mới', exact: true }).waitFor();
    assert.match(await products.getByRole('link', { name: 'Mua theo thương hiệu' }).getAttribute('href'), /r=danhmuc&view=brands/);
    await page.keyboard.press('Escape');
    await products.waitFor({ state: 'hidden' });
    assert.equal(await page.locator('#headerProductsDropdown').evaluate(button => document.activeElement === button), true);
    const benefits = page.locator('.header-trust-bar');
    assert.match(await benefits.getByRole('link', { name: /Gợi ý routine/u }).getAttribute('href'), /r=goiy/u);
    const shippingLink = await benefits.getByRole('link', { name: /Giao hàng toàn quốc/u }).getAttribute('href');
    assert.equal((await page.request.get(new URL(shippingLink, base).href)).status(), 200);
    await benefits.getByRole('link', { name: /Chat với SYNA/u }).click();
    await page.locator('[data-ai-chat-panel]').waitFor();
    await page.locator('[data-ai-chat-close]').click();
    await page.locator('[data-ai-chat-panel]').waitFor({ state: 'hidden' });
  } else {
    await nav.getByRole('link', { name: 'Sản phẩm mới', exact: true }).waitFor();
    assert.match(await nav.getByRole('link', { name: 'Mua theo thương hiệu', exact: true }).getAttribute('href'), /r=danhmuc&view=brands/);
    const box = await panel.boundingBox();
    assert.ok(box.x >= -1 && box.x + box.width <= width + 1, 'Drawer fits viewport');
    await page.keyboard.press('Escape');
    await panel.waitFor({ state: 'hidden' });
    await page.waitForFunction(() => document.activeElement === document.querySelector('.mobile-menu-toggle'));
  }
  await assertFits(page);
}

async function scrollPastPurchase(page) {
  await page.evaluate(() => {
    const topBar = document.querySelector('.site-header');
    const controls = document.querySelector('[data-live-region="pd-buy"]');
    window.scrollBy(0, controls.getBoundingClientRect().bottom - topBar.offsetHeight + 20);
  });
  await page.locator('[data-detail-purchase-bar]').waitFor({ state: 'visible' });
}

async function expectNoWidgetOverlap(page, signedIn = false) {
  const bar = await page.locator('[data-detail-purchase-bar]').boundingBox();
  for (const selector of ['[data-ai-chat-widget]', '[data-support-chat-widget]']) {
    const widget = page.locator(selector);
    const expected = selector.includes('support') && !signedIn ? 0 : 1;
    assert.equal(await widget.count(), expected, selector);
    if (!expected) continue;
    const rect = await widget.boundingBox();
    assert.ok(rect && rect.y + rect.height <= bar.y + 1, selector + ' is above purchase bar');
  }
}

async function checkPurchase(page, width) {
  await go(page, detailUrl(stocked));
  const bar = page.locator('[data-detail-purchase-bar]');
  const galleryHeart = page.locator('.detail-favorite--gallery');
  const add = page.locator('[data-detail-purchase="add"]');
  const buy = page.locator('[data-detail-purchase="buy"]');
  assert.equal(await bar.isVisible(), false);
  assert.equal(await galleryHeart.getAttribute('aria-pressed'), 'false');
  await galleryHeart.click();
  await page.locator('#authModal').waitFor({ state: 'visible' });
  await page.locator('#authModal .auth-modal-close').click();
  await page.locator('#authModal').waitFor({ state: 'hidden' });
  await page.locator('#detailQuantity').fill('2');
  await scrollPastPurchase(page);
  assert.equal((await bar.locator('[data-sticky-price]').innerText()).trim(), (await page.locator('[data-live-region="pd-price"] .current').innerText()).trim());
  assert.ok(await bar.locator('.detail-purchase-bar__size').isVisible(), 'Real SKU volume is displayed');
  await expectNoWidgetOverlap(page);
  await assertFits(page);
  if (width === 390 || width === 1440) await page.screenshot({ path: path.join(output, 'purchase-' + width + '.png') });

  let requests = 0;
  await page.route('**/*r=them_gio_hang_ajax', async route => {
    requests++;
    await new Promise(resolve => setTimeout(resolve, 300));
    await route.continue();
  });
  const adding = page.waitForResponse(cartResponse);
  await add.click();
  await page.waitForFunction(() => document.querySelector('[data-detail-purchase="add"]').disabled);
  await page.evaluate(() => {
    const form = document.querySelector('[data-detail-cart="buy"]');
    form.requestSubmit(form.querySelector('button'));
  });
  const result = await (await adding).json();
  assert.equal(result.ok, true);
  assert.equal(result.cart_count, 2);
  await page.getByRole('status').filter({ hasText: /đã thêm/i }).waitFor();
  assert.equal(requests, 1, 'Only one POST across both purchase actions');
  await page.unroute('**/*r=them_gio_hang_ajax');

  await page.evaluate(() => window.scrollTo(0, 0));
  await bar.waitFor({ state: 'hidden' });
  await scrollPastPurchase(page);
  if (width === 390 || width === 1440) {
    await page.locator('[data-ai-chat-toggle]').click();
    await page.locator('[data-ai-chat-panel]').waitFor();
    await page.locator('[data-ai-chat-close]').click();
    await page.locator('[data-ai-chat-panel]').waitFor({ state: 'hidden' });
    const description = page.getByRole('tab', { name: 'Mô tả', exact: true });
    await description.focus();
    await page.keyboard.press('ArrowRight');
    await page.getByRole('tabpanel', { name: 'Thông số' }).waitFor();
    await page.keyboard.press('ArrowLeft');
    await page.getByRole('tabpanel', { name: 'Mô tả' }).waitFor();
  }
  if (width === 1440) {
    const quantity = page.locator('#detailQuantity');
    await quantity.fill(await quantity.getAttribute('max'));
    await scrollPastPurchase(page);
    const rejected = page.waitForResponse(cartResponse);
    await add.click();
    assert.equal((await (await rejected).json()).ok, false, 'Backend rejects quantity beyond remaining stock');
    await page.waitForFunction(() => !document.querySelector('[data-detail-purchase="add"]').disabled);
    await quantity.fill('2');
    await scrollPastPurchase(page);
  }
  const [buying] = await Promise.all([page.waitForResponse(cartResponse), page.waitForURL(/r=giohang/u), buy.click()]);
  assert.equal(buying.status(), 200);
  assert.equal((await page.locator('#headerCartCount').innerText()).trim(), '4');
  await assertFits(page);
}

async function checkSoldOut(page) {
  await go(page, detailUrl(soldOut));
  assert.equal(await page.locator('[data-detail-cart="add"] button').isDisabled(), true);
  await scrollPastPurchase(page);
  assert.equal(await page.locator('[data-detail-purchase="add"]').innerText(), 'Hết hàng');
  assert.equal(await page.locator('[data-detail-purchase="add"]').isDisabled(), true);
  assert.equal(await page.locator('[data-detail-purchase="buy"]').isDisabled(), true);
}

async function checkWishlist(page) {
  await go(page, '/index.php?r=home&auth=login');
  await page.locator('#authLoginEmail').fill(email);
  await page.locator('#authLoginPassword').fill(password);
  await Promise.all([
    page.waitForResponse(response => response.request().method() === 'POST' && response.url().includes('r=xulydangnhap')),
    page.locator('[data-auth-panel="login"] button[type=submit]').click()
  ]);
  await page.waitForFunction(() => window.SkinSyntaxFavoriteConfig?.loggedIn === true);
  await go(page, detailUrl(stocked));
  const hearts = page.locator('.detail-favorite');
  const gallery = page.locator('.detail-favorite--gallery');
  assert.equal(await gallery.getAttribute('aria-pressed'), 'false');
  const saving = page.waitForResponse(favoriteResponse);
  await gallery.click();
  assert.equal((await (await saving).json()).favorite, true);
  await page.waitForFunction(() => Array.from(document.querySelectorAll('.detail-favorite')).every(button => button.getAttribute('aria-pressed') === 'true'));
  await page.reload({ waitUntil: 'domcontentloaded' });
  assert.deepEqual(await hearts.evaluateAll(list => list.map(button => button.getAttribute('aria-pressed'))), ['true', 'true']);
  await scrollPastPurchase(page);
  await expectNoWidgetOverlap(page, true);
  await page.locator('[data-support-chat-widget] [data-support-chat-toggle]').click();
  await page.locator('[data-support-chat-panel]').waitFor();
  await page.locator('[data-support-chat-close]').click();
  await page.locator('[data-support-chat-panel]').waitFor({ state: 'hidden' });
  const removing = page.waitForResponse(favoriteResponse);
  await page.locator('.detail-favorite--bar').click();
  assert.equal((await (await removing).json()).favorite, false);
  await page.waitForFunction(() => Array.from(document.querySelectorAll('.detail-favorite')).every(button => button.getAttribute('aria-pressed') === 'false'));
}

async function run() {
  assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname), 'Use an isolated local storefront');
  assert.ok(!email || email.endsWith('@skinsyntax.test'), 'Use an isolated fixture account');
  await mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: process.env.STOREFRONT_HEADED !== '1' });
  try {
    for (const [width, height] of viewports) {
      const page = await browser.newPage({ viewport: { width, height }, reducedMotion: 'reduce', serviceWorkers: 'block' });
      page.setDefaultTimeout(10000);
      try {
        await go(page, detailUrl(stocked));
        await checkNavigation(page, width);
        if (navigationOnly) {
          console.log(width + '×' + height + ' PASS navigation');
          continue;
        }
        await checkPurchase(page, width);
        if (soldOut) await checkSoldOut(page);
        if (email && password) await checkWishlist(page);
        console.log(width + '×' + height + ' PASS navigation, purchase' + (soldOut ? ', stock' : '') + (email && password ? ', wishlist' : ''));
      } finally {
        await page.close();
      }
    }
    if (navigationOnly) return;
    if (!soldOut) console.log('BLOCKED out of stock: no fixture SKU provided');
    if (!email || !password) console.log('BLOCKED wishlist persistence: no isolated fixture account provided');
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
    try {
      await go(page, '/index.php?r=cam_nang');
      if (await page.getByText('Chưa có bài viết được xuất bản.').isVisible()) {
        assert.equal(await page.locator('#headerGuideDropdown').count(), 0);
        console.log('PASS CMS empty: Guide excluded from navigation');
      } else {
        await page.locator('#headerGuideDropdown').click();
        await page.locator('#headerGuideMenu').getByRole('link', { name: 'Bài viết mới nhất' }).waitFor();
        console.log('PASS CMS published: Guide included in navigation');
      }
      const popup = page.locator('#topSalesToast:not([inert])');
      await popup.waitFor();
      const allOffers = popup.getByRole('link', { name: 'Xem tất cả' });
      const isPersonalized = (await popup.locator('#topSalesToastLabel').innerText()).includes('GỢI Ý CHO BẠN');
      const destination = isPersonalized ? /r=goiy/u : /r=product_collection&type=discount/u;
      assert.match(await allOffers.getAttribute('href'), destination);
      await allOffers.click();
      await page.waitForURL(destination);
      console.log('PASS popup opens existing ' + (isPersonalized ? 'recommendations' : 'discount collection'));
    } finally {
      await page.close();
    }
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error); process.exitCode = 1; });
