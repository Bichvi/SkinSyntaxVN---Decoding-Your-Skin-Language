async (page) => {
  const origin = new URL(page.url()).origin;
  if (!['http://127.0.0.1:8080', 'https://skinsyntaxvn.app'].includes(origin)) {
    throw new Error('Open the SkinSyntax storefront first');
  }
  const context = page.context();
  const routes = [
    ['/', '.home-category-visual-card'],
    ['/index.php?r=chitiet&id=3879', '.detail-title'],
    ['/index.php?r=danhmuc', '.danhmuc-card__head'],
    ['/index.php?r=product_collection&type=best_seller&thuong_hieu=Cocoon', '#collectionResults .product-card'],
    ['/index.php?r=timkiem&q=niacinamide', '#catalogResults .product-card'],
  ];
  const itemCount = async () => {
    const cache = await caches.open('skinsyntax-storefront-preview-v2');
    return (await cache.keys()).length;
  };
  const checks = [];
  for (const [path, selector] of routes) {
    await page.goto(origin + path, { waitUntil: 'commit', timeout: 45000 });
    const content = page.locator(selector).first();
    await content.waitFor({ state: 'attached', timeout: 45000 });
    const label = (await content.innerText()).trim();
    if (!label) throw new Error('Missing live catalog content for ' + path);
    await page.waitForFunction(async () => {
      const config = window.skinSyntaxStorefront?.page(location.href, location.origin + '/');
      if (!config) return false;
      const hash = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(config.key));
      const digest = Array.from(new Uint8Array(hash), value => value.toString(16).padStart(2, '0')).join('');
      const cache = await caches.open('skinsyntax-storefront-preview-v2');
      return Boolean(await cache.match(location.origin + '/__ss_storefront_snapshot__/' + digest));
    }, null, { timeout: 15000 });
    checks.push({ path, hasData: true });
  }
  await page.waitForFunction(async (expected) => {
    const cache = await caches.open('skinsyntax-storefront-preview-v2');
    return (await cache.keys()).length >= expected;
  }, checks.length, { timeout: 15000 });
  await context.setOffline(true);
  try {
    for (const { path } of checks) {
      const response = await page.goto(origin + path, { waitUntil: 'commit' });
      const cached = page.locator('[data-storefront-preview="offline"] [data-storefront-snapshot] a');
      try {
        await cached.first().waitFor({ state: 'visible', timeout: 15000 });
      } catch {
        const detail = await page.evaluate(() => ({
          url: location.href, online: navigator.onLine, mode: document.body.dataset.storefrontPreview,
          hasSnapshot: Boolean(document.querySelector('[data-storefront-snapshot]')),
        }));
        detail.workerResponse = response?.fromServiceWorker() ?? null;
        throw new Error('Offline snapshot missing for ' + path + ': ' + JSON.stringify(detail));
      }
      const check = checks.find(item => item.path === path);
      check.offlineEntries = await cached.count();
    }
    await page.setViewportSize({ width: 390, height: 844 });
    if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) throw new Error('Mobile viewport overflow');
  } finally {
    await context.setOffline(false);
  }
  await page.locator('#catalogResults .product-card').first().waitFor({ state: 'attached', timeout: 45000 });
  return { origin, checks, cachedRoutes: await page.evaluate(itemCount), recovered: true, mobile: true };
}
