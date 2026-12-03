const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const assets = new Set(['home-preview.js', 'home-preview-worker.js', 'storefront-swr-contract.js',
  'loading-ui.js', 'loading-shell.js', 'loading-shell-worker.js']);
let version = 1;
let delay = 0;

const server = http.createServer((req, res) => {
  const url = new URL(req.url, 'http://127.0.0.1:8182');
  const route = url.searchParams.get('r') || 'home';
  const account = /(?:^|;\s*)fixture=(a|b)(?:;|$)/.exec(req.headers.cookie || '')?.[1] || '';
  const send = (body, contentType) => {
    res.setHeader('Content-Type', contentType);
    // Match the public static asset policy used by nginx. Documents and
    // fixture controls still revalidate for every version and account change.
    res.setHeader('Cache-Control', url.pathname.startsWith('/assets/') ? 'public, max-age=60' : 'no-store');
    res.end(body);
  };
  if (url.pathname === '/fixture/control' && req.method === 'POST') {
    version = Number(url.searchParams.get('version')) || version;
    delay = Math.min(5000, Number(url.searchParams.get('delay')) || 0);
    return send('ok', 'text/plain');
  }
  if (url.pathname === '/fixture/account') {
    const next = url.searchParams.get('id');
    if (next === 'a' || next === 'b') res.setHeader('Set-Cookie', 'fixture=' + next + '; Path=/; HttpOnly');
    res.writeHead(302, { Location: '/index.php' }).end();
    return;
  }
  if (route === 'dangxuat') {
    res.setHeader('Set-Cookie', 'fixture=; Path=/; Max-Age=0; HttpOnly');
    res.writeHead(302, { Location: '/index.php' }).end();
    return;
  }
  if (route === 'pwa_sw') return send(fs.readFileSync(path.join(root, 'backend/sw.js')), 'text/javascript');
  if (/^\/assets\/(loading\/(shell|skeleton|syna)\.html|css\/loading-ui\.css|images\/syna-running\/frames\/frame-0[1-6]\.png)$/.test(url.pathname)) {
    const types = { '.html': 'text/html', '.css': 'text/css', '.png': 'image/png' };
    return send(fs.readFileSync(path.join(root, 'frontend/public', url.pathname)), types[path.extname(url.pathname)]);
  }
  const asset = /^\/assets\/js\/([a-z-]+\.js)$/.exec(url.pathname)?.[1];
  if (asset && assets.has(asset)) {
    return send(fs.readFileSync(path.join(root, 'frontend/public/assets/js', asset)), 'text/javascript');
  }
  if (!['/', '/index.php'].includes(url.pathname)) return res.writeHead(404).end();
  const name = 'Sản phẩm phiên ' + version;
  let content;
  if (route === 'home') {
    content = '<section class="home-catalog-section"><div class="home-category-visual-grid">'
      + '<a class="home-category-visual-card" href="/index.php?r=tatca&amp;cap1=Serum"><span class="home-category-visual-card__title">Danh mục bản ' + version + '</span></a></div></section>';
  } else if (route === 'danhmuc') {
    content = '<div class="danhmuc-grid"><a class="danhmuc-card__head" href="/index.php?r=tatca"><strong>Danh mục bản ' + version + '</strong></a></div>';
  } else if (route === 'chitiet') {
    content = '<h2 class="detail-title">' + name + '</h2>';
  } else {
    const id = route === 'product_collection' ? 'collectionResults' : 'catalogResults';
    content = '<div id="' + id + '"><article class="product-card"><a class="name" href="/index.php?r=chitiet&amp;id=7">'
      + name + '</a><span>100000đ</span></article></div>';
  }
  const heading = '<header><span id="headerCartCount">' + (account === 'a' ? 3 : account === 'b' ? 8 : 0) + '</span>'
    + '<a href="/index.php?r=dangxuat">Đăng xuất</a></header>';
  const scope = account ? 'fixture-account-' + account : '';
  const html = '<!doctype html><html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
    + '<body data-fixture-live><style>body{min-height:2400px}</style>' + heading + '<main>' + content + '</main>'
    + '<script>window.updateSkinSyntaxCartCount=n=>document.querySelector("#headerCartCount").textContent=String(n);'
    + 'navigator.serviceWorker.register("/index.php?r=pwa_sw");</script>'
    + '<script src="/assets/js/storefront-swr-contract.js?v=2" defer></script>'
    + '<script src="/assets/js/home-preview.js?v=2" data-storefront-client data-base="/index.php" data-private-scope="' + scope + '" defer></script></body></html>';
  setTimeout(() => {
    if (!res.destroyed) send(html, 'text/html; charset=utf-8');
  }, delay);
});

server.listen(8182, '127.0.0.1', () => console.log('Storefront fixture listening on 127.0.0.1:8182'));
