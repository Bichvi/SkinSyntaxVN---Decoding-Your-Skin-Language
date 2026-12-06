// Fresh data must not wait for worker registration/sync/history maintenance.
const {chromium}=require('playwright'),assert=require('node:assert/strict'),http=require('node:http'),fs=require('node:fs/promises');
(async()=>{
 const ctx='a'.repeat(64);let freshRequests=0,release;
 const server=http.createServer(async(req,res)=>{
  const u=new URL(req.url,'http://fixture.test');
  if(u.pathname==='/client.js'){res.setHeader('Content-Type','text/javascript; charset=utf-8');return res.end(await fs.readFile('frontend/public/assets/js/admin-preview.js'));}
  if(u.pathname==='/notice.css'){res.setHeader('Content-Type','text/css');return res.end(await fs.readFile('frontend/public/assets/css/admin-preview.css'));}
  if(u.pathname!=='/index.php'){res.writeHead(404);return res.end();}
  res.setHeader('Content-Type','text/html; charset=utf-8');
  if(u.searchParams.has('__ss_site_fresh')){freshRequests++;return new Promise(r=>{release=()=>{res.end('<!doctype html><html><head><meta name="ss-site-context" content="'+ctx+'"></head><body><main class="page-shell" id="fresh">Fresh storefront</main></body></html>');r();};});}
  res.setHeader('Set-Cookie','ss_site_context='+ctx+';Path=/');
  res.end(`<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="ss-site-context" content="${ctx}"><meta name="ss-site-snapshot" content="${Date.now()}"><link rel="stylesheet" href="/notice.css"><style>body{margin:0}header{height:70px;background:#183b2b;color:white}main{padding:20px}</style></head><body class="site-saved-view"><header>SkinSyntax</header><main class="page-shell">Saved storefront</main><script>
   window.skinSyntaxSitePreviewContract={page:(raw,scope)=>({url:new URL(raw,scope).href,key:'home',label:'Trang chủ'})};
   window.__messages=[];const worker={postMessage:data=>window.__messages.push(data.type)};
   Object.defineProperty(navigator,'serviceWorker',{value:Object.assign(new EventTarget(),{controller:worker,register:()=>new Promise(()=>{}),ready:Promise.resolve()})});
  </script><script src="/client.js" data-site-preview-client data-base="/"></script></body></html>`);
 });
 await new Promise(r=>server.listen(0,'127.0.0.1',r));const base='http://127.0.0.1:'+server.address().port;
 const browser=await chromium.launch({channel:'chrome'}),results=[];
 try{for(const width of [1440,390]){
  const context=await browser.newContext({viewport:{width,height:850}}),page=await context.newPage(),start=freshRequests;
  await page.goto(base+'/index.php?r=home');const until=Date.now()+700;
  while(freshRequests===start && Date.now()<until)await page.waitForTimeout(20);
  assert.equal(freshRequests,start+1,'Fresh request starts even if worker registration and acknowledgements never finish');
  assert.equal(await page.evaluate(()=>document.querySelector('.admin-preview-notice').hidden),true,'Fast refresh is quiet');
  assert.equal(await page.evaluate(()=>window.__messages.includes('skinsyntax-site-preview-list')),false,'History is lazy');
  const top=await page.locator('main').evaluate(e=>e.getBoundingClientRect().top);
  await page.locator('.admin-preview-notice').waitFor({state:'visible',timeout:3000});
  assert.equal(await page.locator('main').evaluate(e=>e.getBoundingClientRect().top),top,'Slow notice does not shift page layout');
  const box=await page.locator('.admin-preview-notice').boundingBox();assert.ok(box.height<=64 && box.x>=0 && box.x+box.width<=width);
  await page.locator('.admin-preview-notice summary').click();
  assert.equal(await page.getByRole('button',{name:'Cập nhật',exact:true}).isVisible(),true);
  assert.equal(await page.getByRole('button',{name:'Xóa bản lưu',exact:true}).isVisible(),true);
  await page.waitForFunction(()=>window.__messages.includes('skinsyntax-site-preview-list'));
  await page.locator('.admin-preview-notice summary').click();await fs.mkdir('output/preview-refresh-priority',{recursive:true});
  await page.screenshot({path:'output/preview-refresh-priority/notice-'+width+'.png'});
  release();await page.locator('#fresh').waitFor();results.push({width,freshWithoutWorkerAck:'PASS',quietFirstPaint:'PASS',noLayoutShift:'PASS',compactOptions:'PASS'});await context.close();
 }
 console.log(JSON.stringify(results));
 }finally{release?.();await browser.close();server.closeAllConnections();await new Promise(r=>server.close(r));}
})().catch(e=>{console.error(e);process.exitCode=1;});
