/* Real Chrome/service-worker integration with isolated HTTP fixtures and production assets. */
const assert=require('node:assert/strict'),http=require('node:http'),fs=require('node:fs/promises'),path=require('node:path');
const {createHash}=require('node:crypto');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const root=path.resolve(__dirname,'..'),base='http://127.0.0.1:18126';
let version=1,held=false,release,denied=false,failed=false;
const contexts=id=>createHash('sha256').update('fixture-'+id).digest('hex');
const server=http.createServer(async(req,res)=>{
 try{
  const u=new URL(req.url,base),route=u.searchParams.get('r')||'home';
  if(u.pathname.startsWith('/assets/')){
    const target=path.resolve(root,'frontend/public','.'+u.pathname);
    if(!target.startsWith(path.join(root,'frontend/public/assets')+path.sep))return res.writeHead(404).end();
    const b=await fs.readFile(target);res.writeHead(200,{'content-type':target.endsWith('.js')?'text/javascript':target.endsWith('.css')?'text/css':target.endsWith('.svg')?'image/svg+xml':'application/octet-stream','cache-control':'public,max-age=60'});return res.end(b);
  }
  if(route==='pwa_sw'){res.writeHead(200,{'content-type':'text/javascript','cache-control':'no-cache'});return res.end(await fs.readFile(path.join(root,'sw.js')));}
  if(route==='fixture_login' || route==='dangxuat'){
    res.writeHead(302,{'set-cookie':['fixture_identity='+(route==='dangxuat'?'guest':u.searchParams.get('id'))+';Path=/;SameSite=Lax','ss_site_context=;Path=/;Max-Age=0','ss_admin_context=;Path=/;Max-Age=0'],location:base+'/index.php?r=home'});return res.end();
  }
  const id=req.headers.cookie?.match(/(?:^|;\s*)fixture_identity=([^;]+)/)?.[1]||'guest',ctx=contexts(id);
  const admin=route.startsWith('admin_')||route==='staff_dashboard',profile=admin?'admin':'site';
  if(u.searchParams.has('__ss_site_fresh') && held)await new Promise(r=>{release=r;});
  if(u.searchParams.has('__ss_site_fresh') && denied){res.writeHead(403,{'content-type':'text/html'});return res.end('<html><body>Fixture access denied</body></html>');}
  if(u.searchParams.has('__ss_site_fresh') && failed){res.writeHead(503,{'content-type':'text/html'});return res.end('<html><body>Fixture unavailable</body></html>');}
  res.writeHead(200,{'content-type':'text/html; charset=utf-8','cache-control':'private,no-store','set-cookie':'ss_'+profile+'_context='+ctx+';Path=/;SameSite=Lax'});
  // Catalog pages include noscript markup as text and inert template contents.
  // querySelectorAll('button') alone cannot sanitize either representation.
  const finish=res.end.bind(res);res.end=html=>finish(html.replace('</main>','<noscript><button type="submit">Apply fallback</button></noscript><template><form><input name="csrf" value="NEVER_STORE_TEMPLATE"></form></template></main>'));
  const links=['home','tatca','danhmuc','giohang','hoso','lichsuchat','thanhtoan'].map(r=>`<a href="/index.php?r=${r}">${r}</a>`).join(' ');
  res.end(`<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="ss-${profile}-context" content="${ctx}"><meta name="ss-${profile}-cacheable" content="1"><link rel="stylesheet" href="/assets/css/admin-preview.css?v=2"><link rel="stylesheet" href="/assets/css/bootstrap.min.css"><style>body{font-family:Arial,sans-serif;color:#183b2b}main{max-width:1000px;margin:auto;padding:2rem}.fixture-card{border:1px solid #ccd9d1;padding:1rem;margin:1rem 0}nav{padding:1rem}a{margin-right:.5rem}img{width:70px}</style></head><body class="${admin?'admin-body':'site-body'}"><header><nav>${links}<a href="/index.php?r=dangxuat">Đăng xuất</a></nav></header><main class="${admin?'admin-main':'page-shell'}"><h1>SkinSyntax · ${route}</h1><p id="fixtureVersion">Phiên ${version}</p><p id="fixtureOwner">${id}</p><article class="fixture-card"><img src="/assets/images/favicon.svg" alt="Sản phẩm"><h2>Sản phẩm đã xem</h2><p>100.000 đ · Số lượng 2</p><p id="fixtureHistory">Tin nhắn hỗ trợ đã lưu</p></article><form><label>Họ tên<input name="ho_ten" value="Khách hàng mẫu"></label><input type="hidden" name="csrf" value="NEVER_STORE_CSRF"><input type="password" name="password" value="NEVER_STORE_PASSWORD"><button type="submit">Lưu thay đổi</button></form><a href="/index.php?r=xulydathang">Đặt hàng</a><video src="/private/video"></video></main><script src="/assets/js/${profile}-preview-contract.js?v=1" defer></script><script src="/assets/js/admin-preview.js?v=2" data-${profile}-preview-client data-base="/" defer></script></body></html>`);
 }catch{res.writeHead(404);res.end();}
});
const url=r=>base+'/index.php?r='+r;
async function records(page){return page.evaluate(async()=>{const rows=[];for(const n of await caches.keys())if(n.startsWith('skinsyntax-site-preview-')){const c=await caches.open(n);for(const k of await c.keys())rows.push(await(await c.match(k)).json());}return rows;});}
(async()=>{
 await new Promise(r=>server.listen(18126,'127.0.0.1',r));
 const browser=await chromium.launch({channel:'chrome'}),results=[];
 await fs.mkdir('output/site-saved-preview',{recursive:true});
 try{
  for(const width of [1440,390]){
   version=1;held=false;denied=false;failed=false;
   const ctx=await browser.newContext({viewport:{width,height:950},serviceWorkers:'allow'}),page=await ctx.newPage(),errors=[];
   page.on('pageerror',e=>errors.push(e.message));
   const saved=()=>page.waitForFunction(()=>document.documentElement.dataset.siteSnapshotSaved==='1',null,{timeout:15000});
   await page.goto(url('home'),{waitUntil:'domcontentloaded'});await saved();
   const guest=(await records(page))[0].context;
   version=2;held=true;const start=performance.now();
   const reply=await page.goto(url('home'),{waitUntil:'domcontentloaded'}),previewMs=Math.round(performance.now()-start);
   assert.equal(reply.headers()['x-ss-site-preview'],'1');assert.ok(previewMs<1500);
   assert.equal(await page.locator('#fixtureVersion').innerText(),'Phiên 1');
   assert.equal(await page.locator('form,input,select,textarea,video').count(),0);
   assert.equal(await page.locator('a[href*="xulydathang"]').count(),0);
   await page.screenshot({path:`output/site-saved-preview/held-${width}.png`});
   await new Promise(r=>setTimeout(r,3000));assert.equal(await page.locator('#fixtureVersion').innerText(),'Phiên 1');
   held=false;release();await page.waitForFunction(()=>!document.querySelector('meta[name="ss-site-snapshot"]'));await saved();
   assert.equal(await page.locator('#fixtureVersion').innerText(),'Phiên 2');assert.equal(await page.locator('form').count(),1);
   if(width===1440){
    await page.goto(url('tatca'),{waitUntil:'domcontentloaded'});await saved();
    await page.evaluate(()=>{history.pushState({},'','/index.php?r=tatca&q=dynamic-filter');const p=document.createElement('p');p.textContent='Dynamically filtered results';document.querySelector('main').append(p);});
    // This bundled runner resolves async waitForFunction predicates immediately;
    // poll the returned cache records explicitly instead of accepting a Promise.
    const deadline=Date.now()+16000;
    while(!(await records(page)).some(r=>r.url.includes('dynamic-filter')&&r.body.includes('Dynamically filtered results'))){
      if(Date.now()>deadline)throw new Error('Dynamic filter snapshot was not saved');
      await new Promise(r=>setTimeout(r,200));
    }
   }
   const routes=['tatca&thuong_hieu=Fixture','danhmuc&view=brands','chitiet&id=7','timkiem&q=serum','product_collection&type=new',
    'flash_sale','cam_nang','cam_nang_bai_viet&slug=article','he_thong_cua_hang','goiy','giohang','thanhtoan','hoso','phan_thuong','khaosat','khaosatnhanh','lichsuchat','live','yeu_thich','beauty_swipe'];
   for(const r of routes){await page.goto(url(r),{waitUntil:'domcontentloaded'});await saved();}
   const entries=await records(page);assert.equal(entries.length,routes.length+(width===1440?3:1));
   for(const e of entries)assert.doesNotMatch(e.body,/<script|<form|<input|NEVER_STORE|onclick|javascript:|<video/i);
   await ctx.setOffline(true);
   for(const r of ['tatca&thuong_hieu=Fixture','chitiet&id=7','giohang','thanhtoan','hoso','lichsuchat']){
    const offline=await page.goto(url(r),{waitUntil:'domcontentloaded'});assert.equal(offline.headers()['x-ss-site-preview'],'1');
    await page.waitForFunction(()=>document.querySelector('.admin-preview-notice')?.textContent.includes('ngoại tuyến'));
    assert.equal(await page.locator('#fixtureVersion').innerText(),'Phiên 2');assert.equal(await page.locator('form,input,select,textarea').count(),0);
    assert.equal(await page.locator('button:not(.admin-preview-notice button)').count(),0);
    assert.equal(await page.locator('img').evaluate(e=>e.complete&&e.naturalWidth>0),true);
   }
   await page.screenshot({path:`output/site-saved-preview/offline-${width}.png`});
   await page.goto(url('timkiem&q=never-opened'),{waitUntil:'domcontentloaded'});assert.match(await page.locator('body').innerText(),/chưa có bản lưu/);
   await ctx.setOffline(false);failed=true;await page.goto(url('home'),{waitUntil:'domcontentloaded'});
   await page.waitForFunction(()=>document.querySelector('.admin-preview-notice')?.textContent.includes('Chưa cập nhật'));assert.equal(await page.locator('#fixtureVersion').innerText(),'Phiên 2');
   failed=false;await page.goto(url('fixture_login&id=customer-a'));await saved();assert.equal((await records(page)).length,1);assert.notEqual((await records(page))[0].context,guest);
   await page.goto(url('fixture_login&id=customer-b'));await saved();assert.equal((await records(page)).length,1);assert.equal(await page.locator('#fixtureOwner').innerText(),'customer-b');
   denied=true;await page.goto(url('home'),{waitUntil:'domcontentloaded'});await page.waitForFunction(()=>document.body.textContent.includes('Fixture access denied'));
   assert.equal((await records(page)).length,0);denied=false;
   await page.goto(url('dangxuat'));await saved();assert.equal((await records(page))[0].context,guest);
   // The same factory still runs the admin profile with its own namespace/cache.
   await page.goto(url('admin_reports'),{waitUntil:'domcontentloaded'});await page.waitForFunction(()=>document.documentElement.dataset.adminSnapshotSaved==='1');
   const admin=await page.goto(url('admin_reports'),{waitUntil:'domcontentloaded'});assert.equal(admin.headers()['x-ss-admin-preview'],'1');
   results.push({width,previewMs,displayRoutes:routes.length+1,slowFreshUpdate:'PASS',offlineProductCartAccountHistory:'PASS',secretsAndActionsStripped:'PASS',filterIsolation:'PASS',failedFreshRetention:'PASS',accountIsolationAndRevocation:'PASS',adminProfile:'PASS',jsErrors:errors});
   assert.deepEqual(errors,[]);await ctx.close();console.log('PASS site saved views',width,previewMs+'ms');
  }
  await fs.writeFile('output/site-saved-preview/results.json',JSON.stringify(results,null,2));console.log(JSON.stringify({status:'PASS',results}));
 }finally{release?.();await browser.close();server.closeAllConnections();await new Promise(r=>server.close(r));}
})().catch(e=>{console.error(e);server.closeAllConnections();server.close();process.exitCode=1;});
