/* Shared browser/worker contract. Only these storefront GET routes have snapshots. */
globalThis.skinSyntaxStorefront = (() => {
  const freshParam = '__ss_home_fresh';
  const routes = {
    home: 'Trang chủ',
    tatca: 'Sản phẩm',
    danhmuc: 'Danh mục',
    danhsach: 'Sản phẩm',
    timkiem: 'Kết quả tìm kiếm',
    product_collection: 'Bộ sưu tập',
    chitiet: 'Chi tiết sản phẩm',
  };
  const filters = new Set([
    'cap1', 'cap2', 'ma_danh_muc', 'loai', 'loai[]', 'loai_da', 'loai_da[]', 'thuong_hieu', 'thuong_hieu[]',
    'gia_tu', 'gia_den', 'danh_gia', 'giam_gia', 'con_hang', 'page', 'trang', 'sort', 'danh_muc', 'type',
  ]);

  function page(rawUrl, rawScope) {
    const url = new URL(rawUrl);
    const scope = new URL(rawScope);
    const index = new URL('index.php', scope);
    if (url.origin !== scope.origin || ![scope.pathname, index.pathname].includes(url.pathname)) return null;
    const params = new URLSearchParams(url.search);
    const fresh = params.get(freshParam) === '1';
    if (fresh) params.delete(freshParam);
    const route = params.get('r') || 'home';
    if (!Object.hasOwn(routes, route) || params.size > 40 || params.getAll('r').length > 1) return null;
    const allowed = route === 'home' || route === 'danhmuc' ? []
      : route === 'chitiet' ? ['id'] : [...filters, 'q', 'keyword'];
    for (const [key, value] of params) {
      if (key === 'r') continue;
      if (!allowed.includes(key) || value.length > 150) return null;
    }
    if (route === 'chitiet' && !/^[a-zA-Z0-9_-]{1,64}$/.test(params.get('id') || '')) return null;
    if (route === 'chitiet' && params.getAll('id').length !== 1) return null;
    const label = params.has('thuong_hieu') || params.has('thuong_hieu[]') ? 'Sản phẩm theo thương hiệu' : routes[route];
    if (route === 'home') params.set('r', route);
    params.sort();
    return { route, fresh, label, key: params.toString() };
  }

  function entries(items, scope, limit = 24) {
    if (!Array.isArray(items)) return [];
    const result = new Map();
    for (const item of items.slice(0, limit * 2)) {
      const label = typeof item?.label === 'string' ? item.label.replace(/\s+/g, ' ').trim().slice(0, 180) : '';
      if (!label || typeof item.href !== 'string' || item.href.length > 1400) continue;
      let url;
      try { url = new URL(item.href); } catch { continue; }
      const target = page(url, scope);
      // Search terms, account URLs and actions must never appear in cached values.
      if (!target || !['chitiet', 'tatca', 'product_collection', 'danhmuc'].includes(target.route)
        || target.fresh || url.searchParams.has('q') || url.searchParams.has('keyword') || url.username || url.password) continue;
      url.hash = '';
      result.set(url.href, { label, href: url.href });
      if (result.size >= limit) break;
    }
    return [...result.values()];
  }

  return { page, entries, freshParam, navigationTimeoutMs:45000 };
})();
