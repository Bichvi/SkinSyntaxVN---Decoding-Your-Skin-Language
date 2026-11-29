const CACHE_PREFIX = 'skinsyntax-static-';
const CACHE_NAME = CACHE_PREFIX + 'v2';
const ASSET_ROOT = new URL('assets/', self.registration.scope).pathname;
importScripts(
  new URL('assets/js/storefront-swr-contract.js?v=2', self.registration.scope).href,
  new URL('assets/js/home-preview-worker.js?v=2', self.registration.scope).href
);

self.addEventListener('install', (event) => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(
      keys.filter((key) => key.startsWith(CACHE_PREFIX) && key !== CACHE_NAME)
        .map((key) => caches.delete(key))
    )).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  if (request.mode === 'navigate' && url.pathname === new URL('index.php', self.registration.scope).pathname
    && url.searchParams.get('r') === 'dangxuat') {
    event.waitUntil(self.clients.matchAll({ type: 'window' }).then((windows) =>
      windows.forEach((client) => client.postMessage({ type: 'skinsyntax-private-clear' }))));
  }
  if (request.method !== 'GET' || request.headers.has('Range')) return;

  if (self.skinSyntaxHomePreview.handleNavigation(event, url)) return;

  // Do not cache other navigations or API/form responses: profile, consultation,
  // cart and checkout data must always come from the current server session.
  if (request.mode === 'navigate' || url.pathname.endsWith('/index.php')) return;

  const isStatic = url.pathname.startsWith(ASSET_ROOT)
    && ['style', 'script', 'image', 'font'].includes(request.destination);
  if (!isStatic) return;

  const cache = caches.open(CACHE_NAME).catch(() => null);
  const cached = cache.then((store) => store?.match(request)).catch(() => undefined);
  const network = fetch(request, { cache: 'no-cache' }).then((response) => {
    const policy = response.headers.get('Cache-Control') || '';
    const cacheable = response.status === 200 && !response.redirected
      && !/\b(?:private|no-store)\b/i.test(policy) && response.headers.get('Vary') !== '*';
    return { response, copy: cacheable ? response.clone() : null };
  });

  event.waitUntil(Promise.all([cache, network]).then(async ([store, { response, copy }]) => {
    if (store && copy) await store.put(request, copy);
    else if (store && (response.ok || [404, 410].includes(response.status))) await store.delete(request);
  }).catch(() => undefined));
  event.respondWith(cached.then((hit) => hit || network.then(({ response }) => response)));
});
