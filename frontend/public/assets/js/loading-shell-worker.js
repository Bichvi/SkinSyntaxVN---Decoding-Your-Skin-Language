/* HTML shared with PHP and the live-page component; never caches authenticated HTML. */
self.skinSyntaxLoadingShell = (() => {
  const base = new URL(ASSET_ROOT, self.registration.scope);
  const escape = value => String(value).replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
  async function template(name) {
    const url = new URL('loading/' + name + '.html', base).href;
    const cached = await caches.match(url, { cacheName: CACHE_NAME }).catch(() => null);
    const response = cached || await fetch(url, { cache: 'no-cache', signal: AbortSignal.timeout(4000) });
    if (!response.ok) throw new Error('Loading template unavailable');
    return response.text();
  }
  async function render(url, config, items, state = 'loading', status = 200) {
    if(state!=='loading')return renderError(url,config,items,state,status);
    const retry = new URL(url);
    retry.searchParams.set(skinSyntaxStorefront.freshParam, '1');
    const messages = {
      loading: ['SYNA đang chuẩn bị trải nghiệm cho bạn...', 'Đang tải nội dung, vui lòng chờ một chút'],
      offline: ['Kết nối mạng đang bị gián đoạn', 'Vui lòng kiểm tra kết nối rồi thử tải lại.'],
      timeout: ['Máy chủ phản hồi lâu hơn dự kiến', 'Yêu cầu đã hết thời gian chờ. Bạn có thể thử tải lại.'],
      server: ['Chưa thể tải nội dung lúc này', 'Máy chủ đang gặp sự cố. Vui lòng thử lại sau một chút.'],
      invalid: ['Nội dung trả về chưa hợp lệ', 'Vui lòng thử tải lại để lấy nội dung mới.'],
    };
    try {
      const [shell, loader, skeleton] = await Promise.all(['shell', 'syna', 'skeleton'].map(template));
      const values = {
        __SS_ASSETS__: escape(base.href.replace(/\/$/, '')), __SS_MODE__: 'ss-loading--shell', __SS_HIDDEN__: '',
        __SS_STATE__: state, __SS_ROUTE__: escape(config.route), __SS_PAGE_TITLE__: escape(config.label),
        __SS_TITLE__: messages[state][0], __SS_SUBTITLE__: messages[state][1], __SS_RETRY__: escape(retry.href),
        __SS_HOME__: escape(new URL('index.php', self.registration.scope).href),
        __SS_NOSCRIPT_REFRESH__: state === 'loading'
          ? '<noscript><meta http-equiv="refresh" content="1;url=' + escape(retry.href) + '"></noscript>' : '',
        __SS_PRELOADS__: '',
        __SS_SKELETON__: skeleton,
        __SS_SNAPSHOT__: items.length ? '<ul data-storefront-snapshot aria-label="Nội dung đã lưu">' + items.map(item =>
          '<li><a href="' + escape(item.href) + '">' + escape(item.label) + '</a></li>').join('') + '</ul>' : '',
      };
      const fill = html => html.replace(/__SS_[A-Z_]+__/g, key => values[key] ?? '');
      values.__SS_LOADER__ = fill(loader);
      return new Response(fill(shell), { status, headers: {
        'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store', 'X-SS-No-Store-Page': '1',
        'X-SS-Loading-Shell': state,
        'Content-Security-Policy': "default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'",
      } });
    } catch {
      return new Response('<!doctype html><html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>SkinSyntaxVN</title>'
        + '<body style="font:16px/1.6 system-ui;color:#183b2b;padding:24px"><h1>Chưa thể tải nội dung lúc này</h1>'
        + '<p>Vui lòng kiểm tra kết nối rồi thử lại.</p><a href="' + escape(retry.href) + '">Thử tải lại</a></body></html>',
      { status: status === 200 ? 503 : status, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } });
    }
  }
  async function renderError(url,config,items,state,status) {
    const retry=new URL(url);retry.searchParams.set(skinSyntaxStorefront.freshParam,'1');
    const home=new URL('index.php',self.registration.scope).href;
    const messages={
      offline:['Mất kết nối mạng','Offline','Mình tạm mất kết nối rồi.','Kết nối mạng đang gián đoạn nên SYNA chưa thể mở trang này. Kết nối lại Wi-Fi hoặc dữ liệu di động rồi thử lại nhé.','Thử kết nối lại','Nội dung đã lưu vẫn được giữ nguyên.'],
      timeout:['Máy chủ phản hồi chậm','Chờ chút','Trang này đang cần thêm chút thời gian.','Máy chủ chưa trả lời kịp. SYNA đã dừng lần chờ này để bạn có thể thử lại khi sẵn sàng.','Thử tải lại','Bạn có thể về trang chủ hoặc thử lại sau một chút.'],
      server:['Tạm thời chưa kết nối được','503','SYNA chưa kết nối được.','Trang đang gặp sự cố tạm thời. Bạn có thể thử tải lại hoặc quay về trang chủ.','Thử tải lại','Giỏ hàng và thông tin tài khoản của bạn không bị xóa.'],
      invalid:['Nội dung chưa tải được','Oops','Mình chưa mở được nội dung này.','Phản hồi từ máy chủ chưa hợp lệ. Cùng SYNA thử lại nhé.','Thử tải lại','Bạn cũng có thể tiếp tục từ trang chủ.'],
    };
    const copy=messages[state]||messages.server;
    try {
      const html=await template('error');
      const values={
        __SS_ASSETS__:escape(base.href.replace(/\/$/,'')),__SS_HOME__:escape(home),__SS_CATALOG__:escape(home+'?r=tatca'),
        __SS_PAGE_TITLE__:escape(copy[0]),__SS_KIND__:escape(state),__SS_STATE__:escape(state),__SS_CODE__:escape(copy[1]),
        __SS_HEADING__:escape(copy[2]),__SS_COPY__:escape(copy[3]),__SS_HINT__:escape(copy[5]),
        __SS_PRIMARY_HREF__:escape(retry.href),__SS_PRIMARY_TEXT__:escape(copy[4]),
        __SS_SECONDARY_HREF__:escape(home),__SS_SECONDARY_TEXT__:'Về trang chủ',
        __SS_SAVED_HIDDEN__:items.length?'':'hidden',
        __SS_SNAPSHOT__:items.map(item=>'<li><a href="'+escape(item.href)+'">'+escape(item.label)+'</a></li>').join(''),
      };
      return new Response(html.replace(/__SS_[A-Z_]+__/g,key=>values[key]??''),{status:status===200?503:status,headers:{
        'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store','X-SS-No-Store-Page':'1',
        'X-SS-Loading-Shell':state,
        'Content-Security-Policy':"default-src 'self'; style-src 'self'; img-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'",
      }});
    } catch {
      return new Response('<!doctype html><html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>SkinSyntaxVN</title><h1>Chưa thể kết nối</h1><p>Kiểm tra kết nối rồi thử lại.</p><a href="'+escape(retry.href)+'">Thử tải lại</a></html>',{status:503,headers:{'Content-Type':'text/html; charset=utf-8','Cache-Control':'no-store'}});
    }
  }
  async function precache(cacheName) {
    const paths = ['loading/shell.html', 'loading/syna.html', 'loading/skeleton.html',
      'css/loading-ui.css?v=7', 'js/loading-ui.js?v=8', 'js/loading-shell.js?v=4',
      'loading/error.html','css/error-page.css?v=1','js/error-page.js?v=1','images/syna-running/syna-loader-v1.webp'];
    const cache = await caches.open(cacheName);
    // Optional frame downloads must never delay worker activation or invalidate
    // the offline templates. The static handler stores frames as they are used.
    await cache.addAll(paths.map(path => new Request(new URL(path, base), { cache: 'no-cache' })));
  }
  return { render, precache };
})();
