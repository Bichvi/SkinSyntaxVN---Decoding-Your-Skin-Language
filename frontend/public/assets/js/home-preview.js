/* global skinSyntaxStorefront */
(() => {
  const marker = document.querySelector('[data-storefront-client]');
  if (!marker || !globalThis.skinSyntaxStorefront) return;
  const scope = new URL('.', new URL(marker.dataset.base, location.href));
  const { page, entries, freshParam } = skinSyntaxStorefront;
  const cachePrefix = 'skinsyntax:private-summary:v1:';
  let privateScope = marker.dataset.privateScope || '';
  let activeRequest = null;
  let lastCheck = Date.now();
  let revision = 0;

  const current = new URL(location.href);
  const resumed = current.searchParams.get(freshParam) === '1' && page(current, scope);
  if (resumed) {
    current.searchParams.delete(freshParam);
    history.replaceState(history.state, '', current);
  }

  function clearPrivate(keepScope = '') {
    try {
      for (let i = sessionStorage.length - 1; i >= 0; i--) {
        const key = sessionStorage.key(i);
        if (key?.startsWith(cachePrefix) && key !== cachePrefix + keepScope) sessionStorage.removeItem(key);
      }
    } catch {
      // Storage can be disabled by the browser.
    }
  }

  function syncCartBadge(doc) {
    const badge = doc.querySelector('#headerCartCount');
    const count = badge ? Number(badge.textContent.trim()) : NaN;
    if (!Number.isSafeInteger(count) || count < 0 || count > 9999) return;
    if (doc !== document && document.getElementById('headerCartCount')?.textContent.trim() !== String(count)) {
      window.updateSkinSyntaxCartCount?.(count);
    }
    if (!privateScope) return;
    try {
      sessionStorage.setItem(cachePrefix + privateScope, JSON.stringify({ count, savedAt: Date.now() }));
    } catch {
      // Keep the live badge usable if storage is full or disabled.
    }
  }

  function restorePrivateBadge() {
    if (!privateScope) return;
    try {
      const record = JSON.parse(sessionStorage.getItem(cachePrefix + privateScope) || 'null');
      const age = Date.now() - record?.savedAt;
      if (age >= 0 && age <= 5 * 60 * 1000 && Number.isSafeInteger(record?.count)
        && record.count >= 0 && record.count <= 9999) {
        window.updateSkinSyntaxCartCount?.(record.count);
      } else {
        sessionStorage.removeItem(cachePrefix + privateScope);
      }
    } catch {
      // A previous tab's malformed data cannot affect the page.
    }
  }

  function revokePrivate() {
    privateScope = '';
    clearPrivate();
    activeRequest?.abort();
    revision++;
  }

  clearPrivate(privateScope);
  syncCartBadge(document);
  navigator.serviceWorker?.addEventListener('message', (event) => {
    if (event.data?.type === 'skinsyntax-private-clear') revokePrivate();
  });
  document.addEventListener('click', (event) => {
    const link = event.target.closest?.('a[href]');
    if (link && new URL(link.href).origin === scope.origin && new URL(link.href).searchParams.get('r') === 'dangxuat') {
      revokePrivate();
    }
    revision++;
  }, true);
  document.addEventListener('input', () => revision++, true);
  document.addEventListener('submit', () => revision++, true);
  const badge = document.getElementById('headerCartCount');
  if (badge) new MutationObserver(() => syncCartBadge(document)).observe(badge, { childList: true, subtree: true });
  window.addEventListener('offline', restorePrivateBadge);

  function href(link, address) {
    try { return new URL(link.getAttribute('href'), address).href; } catch { return ''; }
  }

  function products(doc, selector, address) {
    return [...doc.querySelectorAll(selector)].map((link) => ({ label: link.textContent, href: href(link, address) }));
  }

  function snapshot(doc, config, address) {
    let items;
    switch (config.route) {
      case 'home':
        items = [...doc.querySelectorAll('.home-catalog-section .home-category-visual-card, .home-brand-visual-section .home-brand-visual-card')]
          .map((link) => ({
            label: link.querySelector('.home-category-visual-card__title, .home-brand-visual-card__copy strong')?.textContent,
            href: href(link, address),
          }));
        break;
      case 'danhmuc':
        items = [...doc.querySelectorAll('.danhmuc-card__head')].map((link) => ({
          label: link.querySelector('strong')?.textContent, href: href(link, address),
        }));
        break;
      case 'chitiet':
        items = [{ label: doc.querySelector('.detail-title')?.textContent, href: address }];
        break;
      default:
        items = products(doc, [
          '#catalogResults .product-card a.name',
          '#collectionResults .product-card a.name',
          '#collectionResults .rcm-product-name a',
          '#collectionResults .flash-product__name a',
        ].join(', '), address);
        break;
    }
    return entries(items, scope);
  }

  function capture(doc = document) {
    const address = location.href;
    const config = page(address, scope);
    if (!config || !navigator.serviceWorker) return;
    const items = snapshot(doc, config, address);
    navigator.serviceWorker.ready.then((registration) => {
      if (location.href === address) registration.active?.postMessage({
        type: 'skinsyntax-storefront-snapshot', url: address, items,
      });
    }).catch(() => undefined);
  }

  const regions = {
    home: ['.home-category-visual-grid'],
    danhmuc: ['.danhmuc-grid'],
    tatca: ['#catalogResults', '#catalogSummary'],
    danhsach: ['#catalogResults', '#catalogSummary'],
    timkiem: ['#catalogResults', '#catalogSummary'],
    product_collection: ['#collectionResults'],
    chitiet: ['.detail-title'],
  };

  function refreshRegion(old, next) {
    const top = old.scrollTop;
    const left = old.scrollLeft;
    const fragment = document.createDocumentFragment();
    for (const child of next.childNodes) fragment.append(document.importNode(child, true));
    for (const node of fragment.querySelectorAll('script, iframe, object, embed, base')) node.remove();
    old.replaceChildren(fragment);
    old.scrollLeft = left;
    old.scrollTop = top;
  }

  async function revalidate(force = false) {
    const address = location.href;
    const config = page(address, scope);
    if (!config || activeRequest || document.hidden || !navigator.onLine || (!force && Date.now() - lastCheck < 120000)) return;
    lastCheck = Date.now();
    const started = revision;
    const controller = new AbortController();
    activeRequest = controller;
    const timer = setTimeout(() => controller.abort(), 15000);
    try {
      const response = await fetch(address, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
      if (!response.ok || response.redirected || !response.headers.get('Content-Type')?.includes('text/html')) return;
      const html = await response.text();
      if (started !== revision || address !== location.href) return;
      const fresh = new DOMParser().parseFromString(html, 'text/html');
      const freshMarker = fresh.querySelector('[data-storefront-client]');
      if (!freshMarker) return;
      capture(fresh);
      if ((freshMarker.dataset.privateScope || '') !== privateScope) {
        revokePrivate();
        return;
      }
      // A result can change while the user is editing or activating a control.
      // Leave that region alone until a later idle refresh.
      const { scrollX, scrollY } = window;
      let changed = false;
      for (const selector of regions[config.route] || []) {
        const old = document.querySelector(selector);
        const next = fresh.querySelector(selector);
        if (!old || !next || old.contains(document.activeElement) || old.getAttribute('aria-busy') === 'true') continue;
        const markup = next.innerHTML;
        if (markup !== old.innerHTML) {
          refreshRegion(old, next);
          changed = true;
        }
      }
      if (changed) window.scrollTo({ left: scrollX, top: scrollY, behavior: 'instant' });
      syncCartBadge(fresh);
    } catch {
      // Offline and transient failures leave the last rendered page in place.
    } finally {
      clearTimeout(timer);
      activeRequest = null;
    }
  }

  const config = page(location.href, scope);
  if (!config) return;
  // Store one position per tab. Route parameters, including search terms, stay
  // out of storage; the digest lets a reload identify its previous page.
  if (crypto.subtle) crypto.subtle.digest('SHA-256', new TextEncoder().encode(config.key)).then((digest) => {
    const routeId = [...new Uint8Array(digest)].join('-');
    const key = 'skinsyntax:storefront-scroll:v1';
    if (resumed) {
      try {
        const saved = JSON.parse(sessionStorage.getItem(key) || 'null');
        if (saved?.routeId === routeId && Date.now() - saved.time < 120000) {
          requestAnimationFrame(() => window.scrollTo({ top: saved.y, behavior: 'instant' }));
        }
      } catch {}
    }
    const address = location.href;
    window.addEventListener('pagehide', () => {
      if (location.href !== address) return;
      try { sessionStorage.setItem(key, JSON.stringify({ routeId, y: scrollY, time: Date.now() })); } catch {}
    });
  }).catch(() => undefined);
  capture();
  document.addEventListener('live-filter:updated', () => {
    revision++;
    capture();
  });
  window.addEventListener('online', () => revalidate(true));
  window.addEventListener('pageshow', (event) => { if (event.persisted) revalidate(true); });
  document.addEventListener('visibilitychange', () => revalidate());
  setInterval(() => revalidate(), 120000);
})();
