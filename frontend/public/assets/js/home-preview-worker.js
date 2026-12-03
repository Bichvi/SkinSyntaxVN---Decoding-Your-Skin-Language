/* global skinSyntaxStorefront */
self.skinSyntaxHomePreview = (() => {
  const scope = new URL(self.registration.scope);
  const prefix = 'skinsyntax-storefront-preview-';
  const cacheName = prefix + 'v2';
  const maxAge = 12 * 60 * 60 * 1000;
  const maxEntries = 32;
  const { page, entries } = skinSyntaxStorefront;
  let writes = Promise.resolve();
  let bypassPrefetchUntil = 0;
  self.addEventListener('fetch', event => {
    const address = new URL(event.request.url);
    if (event.request.method !== 'GET' || /^(dangxuat|auth_|xulydangnhap)/.test(address.searchParams.get('r') || '')) {
      bypassPrefetchUntil = Date.now() + 15000;
    }
  });

  self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((names) => Promise.all(names.filter((name) =>
      name === 'skinsyntax-home-preview-v1' || (name.startsWith(prefix) && name !== cacheName)
    ).map((name) => caches.delete(name)))));
  });

  async function snapshotKey(key) {
    const hash = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(key));
    const digest = Array.from(new Uint8Array(hash), (value) => value.toString(16).padStart(2, '0')).join('');
    return new URL('__ss_storefront_snapshot__/' + digest, scope).href;
  }

  async function store(key, items) {
    const cache = await caches.open(cacheName);
    const address = await snapshotKey(key);
    if (!items.length) {
      await cache.delete(address);
      return;
    }
    // Replace in place so a concurrent navigation can always read one complete version.
    await cache.put(address, Response.json({ savedAt: Date.now(), items }));
    const keys = await cache.keys();
    if (keys.length > maxEntries) {
      const records = await Promise.all(keys.map(async (request) => {
        try {
          const response = await cache.match(request);
          return { request, savedAt: (await response?.json())?.savedAt || 0 };
        } catch {
          return { request, savedAt: 0 };
        }
      }));
      records.sort((a, b) => a.savedAt - b.savedAt);
      await Promise.all(records.slice(0, keys.length - maxEntries).map(({ request }) => cache.delete(request)));
    }
  }

  self.addEventListener('message', (event) => {
    if (event.data?.type !== 'skinsyntax-storefront-snapshot' || event.source?.type !== 'window') return;
    const current = page(event.source.url, scope);
    const supplied = page(event.data.url || scope, scope);
    if (!current || !supplied || current.key !== supplied.key) return;
    const items = entries(event.data.items, scope);
    writes = writes.then(() => store(current.key, items)).catch(() => undefined);
    event.waitUntil(writes);
  });

  async function readSnapshot(key) {
    try {
      const cache = await caches.open(cacheName);
      const address = await snapshotKey(key);
      const record = await cache.match(address);
      if (!record) return [];
      const { savedAt, items } = await record.json();
      const age = Date.now() - savedAt;
      if (!Number.isFinite(age) || age < 0 || age >= maxAge) {
        await cache.delete(address);
        return [];
      }
      return entries(items, scope);
    } catch {
      return [];
    }
  }

  function renderPreview(url, config, items, state = 'loading', status = 200) {
    return self.skinSyntaxLoadingShell.render(url, config, items, state, status);
  }

  function handleNavigation(event, url) {
    if (event.request.mode !== 'navigate') return false;
    const config = page(url, scope) || {route:'other',key:null,label:'SkinSyntaxVN',passthrough:true};
    event.respondWith(navigationResponse(event, url, config));
    return true;
  }

  // Shared by ordinary navigation and a discarded product prefetch. Both
  // paths preserve HTTP errors, stop after the same deadline and offer retry.
  async function navigationResponse(event, url, config = page(url, scope)) {
      const cacheVersion=self.skinSyntaxProductPrefetch.captureVersion?.();
      const snapshot=()=>config.key?readSnapshot(config.key):Promise.resolve([]);
      const controller = new AbortController();
      let timedOut = false;
      const timer = setTimeout(() => { timedOut = true; controller.abort(); }, skinSyntaxStorefront.navigationTimeoutMs || 45000);
      try {
        const response = await fetch(event.request, { cache: Date.now() < bypassPrefetchUntil ? 'reload' : 'default', signal: controller.signal });
        if ([404, 410].includes(response.status) && config.key) {
          event.waitUntil(store(config.key, []).catch(() => undefined));
        }
        if ([408, 504].includes(response.status)) return renderPreview(url, config, await snapshot(), 'timeout', response.status);
        if (response.status >= 500) return renderPreview(url, config, await snapshot(), 'server', response.status);
        if (response.type === 'opaqueredirect' || response.redirected || response.status >= 400) return response;
        if(config.passthrough)return response;
        if (!response.headers.get('Content-Type')?.includes('text/html')) return renderPreview(url, config, await snapshot(), 'invalid', 502);
        if (response.ok) event.waitUntil(self.skinSyntaxProductPrefetch.storeNavigation(event,url,response.clone(),cacheVersion).catch(()=>undefined));
        return response;
      } catch {
        return renderPreview(url, config, await snapshot(), timedOut ? 'timeout' : self.navigator.onLine === false ? 'offline' : 'server', timedOut ? 504 : 503);
      } finally {
        clearTimeout(timer);
      }
  }

  return { handleNavigation, navigationResponse };
})();
