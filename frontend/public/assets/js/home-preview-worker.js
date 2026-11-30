/* global skinSyntaxStorefront */
self.skinSyntaxHomePreview = (() => {
  const scope = new URL(self.registration.scope);
  const index = new URL('index.php', scope);
  const prefix = 'skinsyntax-storefront-preview-';
  const cacheName = prefix + 'v2';
  const maxAge = 12 * 60 * 60 * 1000;
  const maxEntries = 32;
  const { page, entries, freshParam } = skinSyntaxStorefront;
  let writes = Promise.resolve();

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

  function escapeHtml(value) {
    return value.replace(/[&<>"']/g, (char) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[char]);
  }

  function renderPreview(url, config, items, offline = false) {
    const refresh = new URL(url);
    refresh.searchParams.set(freshParam, '1');
    const nonce = crypto.randomUUID();
    const list = items.map(({ label, href }) =>
      '<li><a href="' + escapeHtml(href) + '">' + escapeHtml(label) + '</a></li>').join('');
    const styles = 'body{margin:0;color:#183b2b;background:#f7faf8;font:16px/1.5 system-ui,sans-serif}'
      + 'header{background:#183b2b;padding:1rem;color:#fff}header a{color:inherit;font-weight:750}'
      + 'main{max-width:72rem;margin:auto;padding:1rem 1rem 2rem}h1{margin:0;font-size:clamp(1.8rem,4vw,2.6rem)}'
      + 'ul{padding:0;list-style:none;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,15rem),1fr));gap:.75rem}'
      + 'li a{display:block;padding:.8rem 1rem;border:1px solid #d6e3db;background:white;color:inherit;border-radius:.6rem;overflow-wrap:anywhere}'
      + 'a{color:#174c3a;text-underline-offset:.18em}a:focus-visible{outline:3px solid #72937b;outline-offset:3px}'
      + '.skeleton{background:#e7efe9;height:4.5rem;border-radius:.6rem}.status{min-height:1.5em;color:#425b4a}';
    const empty = offline ? '<p>Trang này chưa có dữ liệu đã lưu.</p>'
      : '<ul aria-hidden="true"><li class="skeleton"></li><li class="skeleton"></li><li class="skeleton"></li></ul>';
    const status = offline ? (items.length ? 'Đang xem bản đã lưu. Trang sẽ tự cập nhật khi có mạng.' : 'Bạn đang ngoại tuyến.')
      : (items.length ? 'Đang cập nhật dữ liệu…' : 'Đang tải dữ liệu…');
    const startup = '<script nonce="' + nonce + '">const link=document.getElementById("refresh-storefront");'
      + 'function markOffline(){document.body.dataset.storefrontPreview="offline";'
      + 'document.querySelector("[role=status]").textContent=document.querySelector("[data-storefront-snapshot]")'
      + '?"Đang xem bản đã lưu. Trang sẽ tự cập nhật khi có mạng.":"Bạn đang ngoại tuyến.";}'
      + 'function reconcile(){if(!navigator.onLine){markOffline();return;}const next=new URL(link.href);next.hash=location.hash;location.replace(next.href);}'
      + 'addEventListener("online",reconcile);'
      + 'addEventListener("offline",markOffline);if(!navigator.onLine)markOffline();'
      + (offline ? '' : 'requestAnimationFrame(()=>requestAnimationFrame(reconcile));')
      + '</script>';
    const html = '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
      + '<title>' + config.label + ' · SkinSyntaxVN</title><style>' + styles + '</style></head>'
      + '<body data-storefront-preview="' + (offline ? 'offline' : 'loading') + '"><header><a href="' + escapeHtml(index.href) + '">SkinSyntaxVN</a></header>'
      + '<main><h1>' + config.label + '</h1><p class="status" role="status">' + status + '</p>'
      + (list ? '<ul data-storefront-snapshot>' + list + '</ul>' : empty)
      + '<a id="refresh-storefront" href="' + escapeHtml(refresh.href) + '">Thử tải lại</a></main>' + startup + '</body></html>';
    return new Response(html, { headers: {
      'Content-Type': 'text/html; charset=utf-8',
      'Cache-Control': 'no-store',
      'Content-Security-Policy': "default-src 'none'; script-src 'nonce-" + nonce
        + "'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'",
    } });
  }

  function handleNavigation(event, url) {
    if (event.request.mode !== 'navigate') return false;
    const config = page(url, scope);
    if (!config) return false;
    event.respondWith((async () => {
      const items = await readSnapshot(config.key);
      if (!config.fresh) return renderPreview(url, config, items, self.navigator.onLine === false);
      try {
        const response = await fetch(event.request, { cache: 'no-store' });
        if ([404, 410].includes(response.status)) {
          writes = writes.then(() => store(config.key, [])).catch(() => undefined);
          await writes;
        }
        if (response.status < 500) return response;
      } catch {
        // The shell only renders the validated catalog fields.
      }
      return renderPreview(url, config, items, true);
    })());
    return true;
  }

  return { handleNavigation };
})();
