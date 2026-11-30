async (initialPage) => {
  const origin = 'http://127.0.0.1:8182';
  const context = initialPage.context();
  const live = '[data-fixture-live] [data-storefront-client]';
  const cachedList = '[data-storefront-preview] [data-storefront-snapshot]';
  const keys = page => page.evaluate(() => Object.keys(sessionStorage).filter(key => key.startsWith('skinsyntax:private-summary:')));
  const pause = async (version, delay = 0) => {
    if (!(await context.request.post(origin + '/fixture/control?version=' + version + '&delay=' + delay)).ok()) {
      throw new Error('Fixture control failed');
    }
  };
  const cacheSize = (page, n) => page.waitForFunction(async (count) => {
    const cache = await caches.open('skinsyntax-storefront-preview-v2');
    return (await cache.keys()).length >= count;
  }, n);
  const exact = (actual, expected, label) => {
    if (JSON.stringify(actual) !== JSON.stringify(expected)) throw new Error(label + ': ' + JSON.stringify(actual));
  };
  const assertSnapshot = async (page, value) => {
    await page.locator(cachedList).getByText(value, { exact: true }).waitFor();
  };
  const waitForStoredLabel = (page, label) => page.waitForFunction(async (text) => {
    const cache = await caches.open('skinsyntax-storefront-preview-v2');
    for (const request of await cache.keys()) {
      const record = await cache.match(request);
      if (record && (await record.json()).items.some(item => item.label === text)) return true;
    }
    return false;
  }, label);
  await context.addInitScript(() => {
    document.addEventListener('DOMContentLoaded', () => {
      const snapshot = document.querySelector('[data-storefront-snapshot]');
      if (snapshot) {
        sessionStorage.setItem('fixture-preview-paint', String(Date.now()));
        sessionStorage.setItem('fixture-preview-text', snapshot.textContent);
      }
    });
  });

  await pause(1, 1500);
  let start = Date.now();
  await initialPage.goto(origin + '/');
  await initialPage.locator('.home-category-visual-card').getByText('Danh mục bản 1', { exact: true }).waitFor();
  const firstMs = Date.now() - start;
  await waitForStoredLabel(initialPage, 'Danh mục bản 1');

  await pause(2, 1500);
  const page = await context.newPage();
  await initialPage.close();
  start = Date.now();
  const warm = await page.goto(origin + '/', { waitUntil: 'commit' });
  if (!warm.fromServiceWorker()) throw new Error('Warm page bypassed the service worker');
  await page.locator('.home-category-visual-card').getByText('Danh mục bản 2', { exact: true }).waitFor();
  exact(await page.evaluate(() => sessionStorage.getItem('fixture-preview-text')), 'Danh mục bản 1', 'Warm DOM before the fresh response');
  const warmedAt = await page.evaluate(() => Number(sessionStorage.getItem('fixture-preview-paint')));
  const warmMs = warmedAt - start;
  if (warmMs < 0 || warmMs >= firstMs || warmMs > 1200) throw new Error('Warm snapshot was not shown before the slow response');
  await page.waitForURL(origin + '/');
  await waitForStoredLabel(page, 'Danh mục bản 2');
  await page.evaluate(() => scrollTo(0, 410));
  const reload = await page.reload({ waitUntil: 'commit' });
  if (!reload.fromServiceWorker()) throw new Error('Reload bypassed the service worker');
  await page.locator(live).waitFor({ state: 'attached' });
  exact(await page.evaluate(() => sessionStorage.getItem('fixture-preview-text')), 'Danh mục bản 2', 'Reload uses the refreshed snapshot');
  await page.waitForFunction(() => scrollY >= 400);

  await pause(2);
  const routes = [
    ['/index.php?r=chitiet&id=7', 'Sản phẩm phiên 2'],
    ['/index.php?r=danhmuc', 'Danh mục bản 2'],
    ['/index.php?r=tatca&thuong_hieu=Fixture', 'Sản phẩm phiên 2'],
    ['/index.php?r=product_collection&type=best_seller&thuong_hieu=Fixture', 'Sản phẩm phiên 2'],
    ['/index.php?r=timkiem&q=fixture-sensitive-query', 'Sản phẩm phiên 2'],
  ];
  for (const [path] of routes) {
    await page.goto(origin + path);
    await page.locator(live).waitFor({ state: 'attached' });
  }
  await cacheSize(page, routes.length + 1);
  await context.setOffline(true);
  for (const [path, label] of routes) {
    await page.goto(origin + path);
    await assertSnapshot(page, label);
    exact(await page.locator('[data-storefront-preview]').getAttribute('data-storefront-preview'), 'offline', path);
    if ((await page.locator('main').innerText()).includes('100000')) throw new Error('Price leaked into offline preview');
  }
  const cachedKeys = await page.evaluate(async () =>
    (await (await caches.open('skinsyntax-storefront-preview-v2')).keys()).map(key => key.url)
  );
  if (cachedKeys.some(url => url.includes('fixture-sensitive-query') || url.includes('q='))) throw new Error('Search terms persisted');
  await pause(3);
  await context.setOffline(false);
  await page.locator('.product-card a.name').getByText('Sản phẩm phiên 3', { exact: true }).waitFor();

  await page.evaluate(() => { window.storefrontUnchangedHeader = document.querySelector('header'); scrollTo(0, 600); });
  await context.setOffline(true);
  await pause(4);
  await context.setOffline(false);
  await page.locator('.product-card a.name').getByText('Sản phẩm phiên 4', { exact: true }).waitFor();
  exact(await page.evaluate(() => window.storefrontUnchangedHeader === document.querySelector('header') && scrollY === 600), true,
    'Live refresh preserves document and scroll');

  await page.goto(origin + '/fixture/account?id=a');
  await page.locator('#headerCartCount').getByText('3', { exact: true }).waitFor();
  await page.waitForFunction(() => Object.keys(sessionStorage).includes('skinsyntax:private-summary:v1:fixture-account-a'));
  const a = await keys(page);
  exact(a.length, 1, 'A cache');
  await page.getByRole('link', { name: 'Đăng xuất' }).click();
  await page.locator(live).waitFor({ state: 'attached' });
  exact(await keys(page), [], 'Cleared on logout');
  await page.goto(origin + '/fixture/account?id=b');
  await page.locator('#headerCartCount').getByText('8', { exact: true }).waitFor();
  await page.waitForFunction(() => Object.keys(sessionStorage).includes('skinsyntax:private-summary:v1:fixture-account-b'));
  const b = await keys(page);
  if (b.length !== 1 || b[0] === a[0]) throw new Error('Account cache was not partitioned');
  await page.setViewportSize({ width: 390, height: 844 });
  await context.setOffline(true);
  await page.goto(origin + '/');
  await assertSnapshot(page, 'Danh mục bản 4');
  exact(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth && !document.querySelector('#headerCartCount')),
    true, 'Mobile snapshot does not expose private UI or overflow');
  await context.setOffline(false);
  return { firstMs, warmMs, result: 'PASS storefront reconnect, reload, scroll, routes, privacy, desktop and mobile' };
}
