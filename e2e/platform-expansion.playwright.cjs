const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = process.env.STOREFRONT_TEST_URL || 'http://127.0.0.1:8080';
const url = query => new URL('/index.php?' + query, base).href;

async function main() {
  assert.ok(['127.0.0.1', 'localhost'].includes(new URL(base).hostname));
  const browser = await chromium.launch({ executablePath: process.env.PLAYWRIGHT_CHROME_EXECUTABLE });
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    const goto = async query => {
      const response = await page.goto(url(query), { waitUntil: 'domcontentloaded' });
      assert.equal(response.status(), 200);
    };
    await goto('r=danhmuc');
    await page.locator('.header-nav-shell').getByRole('link', { name: 'Thương hiệu', exact: true }).click();
    await page.getByRole('heading', { name: 'Thương hiệu', exact: true }).waitFor();
    assert.equal(await page.locator('.header-nav-shell [aria-current="page"]').innerText(), 'Thương hiệu');
    await page.getByRole('link', { name: 'Trang sau' }).click();
    assert.equal(new URL(page.url()).searchParams.get('page'), '2');
    const brandLinks = page.locator('main a[href*="thuong_hieu"]');
    const firstBrand = await brandLinks.first().locator('span').innerText();
    await page.getByRole('searchbox', { name: 'Tìm thương hiệu' }).fill(firstBrand);
    await page.getByRole('button', { name: 'Tìm', exact: true }).click();
    await page.waitForURL(current => current.searchParams.get('q') === firstBrand);
    await brandLinks.filter({ hasText: firstBrand }).first().click();
    assert.equal(new URL(page.url()).searchParams.get('r'), 'tatca');
    assert.ok(new URL(page.url()).searchParams.get('thuong_hieu[0]'));
    await page.locator('input[name="thuong_hieu[]"]:checked').first().waitFor({ state: 'attached' });
    console.log('Brand navigation, directory paging/search and catalog filter PASS');

    await goto('r=flash_sale');
    await page.getByRole('heading', { name: 'Ưu đãi & Khuyến mãi' }).waitFor();
    await page.getByRole('heading', { name: 'Flash Sale', exact: true }).waitFor();
    assert.match(await page.getByRole('link', { name: 'Ví voucher của tôi' }).getAttribute('href'), /r=hoso#tab-vouchers$/u);
    await page.getByRole('link', { name: 'Ví voucher của tôi' }).click();
    await page.waitForURL(current => current.searchParams.get('auth') === 'login');
    console.log('Promotion landing and guest wallet access gate PASS');

    await goto('r=goiy&con_hang=1&sort=price_asc');
    const results = page.locator('#goiyResults');
    const productIds = () => results.locator('form input[name="product_id"]').evaluateAll(
      inputs => Array.from(new Set(inputs.map(input => input.value))));
    const first = await productIds();
    assert.equal(first.length, 24);
    await results.getByRole('link', { name: 'Trang sau' }).click();
    await page.waitForURL(current => current.searchParams.get('page') === '2');
    await results.getByText(/^Trang 2 /u).waitFor();
    const second = await productIds();
    assert.equal(second.length, 24);
    assert.ok(second.every(id => !first.includes(id)));
    assert.equal(new URL(page.url()).searchParams.get('con_hang'), '1');
    assert.equal(new URL(page.url()).searchParams.get('sort'), 'price_asc');
    assert.equal(await page.locator('#goiy-sort').inputValue(), 'price_asc');
    const add = results.locator('form[action*="r=them_gio_hang_ajax"] .btn-product-add:enabled').first();
    const [added] = await Promise.all([
      page.waitForResponse(response => response.request().method() === 'POST' && new URL(response.url()).searchParams.get('r') === 'them_gio_hang_ajax'),
      add.click(),
    ]);
    assert.equal(added.status(), 200);
    assert.ok((await added.json()).ok);
    console.log('Goiy public pagination, retained filters and real guest cart endpoint PASS');

    const api = await page.request.get(url('r=goiy_api'));
    assert.equal(api.status(), 405);
    await goto('r=live');
    await page.locator('#ssLivePage h1').first().waitFor();
    await goto('r=lichsuchat');
    assert.equal(new URL(page.url()).searchParams.get('auth'), 'login');
    console.log('Recommendation API method guard, public livestream and staff-chat guest gate PASS');
  } finally {
    await browser.close();
  }
}

main().catch(error => { console.error(error); process.exitCode = 1; });
