const CACHE_PREFIX = 'skinsyntax-static-';
const CACHE_NAME = CACHE_PREFIX + 'v26';
const ASSET_ROOT = new URL(self.skinSyntaxAssetPath || 'assets/', self.registration.scope).pathname;
importScripts(
  ASSET_ROOT + 'js/product-prefetch-worker.js?v=6',
  ASSET_ROOT + 'js/loading-shell-worker.js?v=9',
  ASSET_ROOT + 'js/storefront-swr-contract.js?v=3',
  ASSET_ROOT + 'js/home-preview-worker.js?v=10',
  ASSET_ROOT + 'js/admin-preview-contract.js?v=1',
  ASSET_ROOT + 'js/admin-preview-worker.js?v=7',
  ASSET_ROOT + 'js/site-preview-contract.js?v=1'
);
self.skinSyntaxSitePreview=self.skinSyntaxCreateSavedPreview('site');

self.addEventListener('install', (event) => {
  event.waitUntil(Promise.allSettled([self.skinSyntaxLoadingShell.precache(CACHE_NAME),self.skinSyntaxAdminPreview.precache(),self.skinSyntaxSitePreview.precache()]));
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(
      keys.filter((key) => key === 'skinsyntax-pages-v1' || (key.startsWith(CACHE_PREFIX) && key !== CACHE_NAME))
        .map((key) => caches.delete(key))
    )).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const url = new URL(request.url);
  if (self.skinSyntaxSitePreview.handleImage(event,url)) return;
  if (url.origin !== self.location.origin) return;
  self.skinSyntaxAdminPreview.beforeFetch(event,url);
  if (self.skinSyntaxAdminPreview.handleNavigation(event,url)) return;
  self.skinSyntaxSitePreview.beforeFetch(event,url);
  // Consume prepared product HTML before the general saved-page handler.
  if (self.skinSyntaxProductPrefetch.handle(event, url)) return;
  if (self.skinSyntaxSitePreview.handleNavigation(event,url)) return;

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
