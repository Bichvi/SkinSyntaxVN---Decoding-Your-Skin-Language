// Acceptance against the running PHP dev app. Faults only alter proxy replies;
// no catalog, price, inventory, Atlas, or Redis generation is mutated.
const {chromium}=require('playwright');
const http=require('node:http');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const origin='http://127.0.0.1:18197';
let generation=1,version=1,delay=0,fault='',redisDown=false;
const requests=[];
const server=http.createServer((req,res)=>{
 const address=new URL(req.url,origin),route=address.searchParams.get('r')||'home';
 // Match the real server: capture before reading the document, so a mutation
 // while PHP renders never labels an old body with the new generation.
 const requestRevision=generation,requestVersion=version;
 if(address.pathname==='/test/critical')return setTimeout(()=>res.writeHead(200,{'Content-Type':'application/json'}).end('{"ok":true}'),Number(address.searchParams.get('delay')));
 if(route==='catalog_revision')return res.writeHead(redisDown?503:200,{'Content-Type':'application/json'}).end(JSON.stringify({revision:generation}));
 const detail=route==='chitiet';
 if(detail)requests.push({id:address.searchParams.get('id'),purpose:req.headers.purpose,time:Date.now(),fault,generation});
 if(detail && fault==='error')return res.writeHead(503,{'Content-Type':'text/html'}).end('Synthetic error');
 if(detail && fault==='hidden')return res.writeHead(404,{'Content-Type':'text/html'}).end('Synthetic hidden product');
 const upstream=http.request({hostname:'127.0.0.1',port:18195,path:req.url,method:req.method,headers:{...req.headers,host:'127.0.0.1:18195'}},reply=>{
  if(!detail){res.writeHead(reply.statusCode,{...reply.headers,...(reply.headers['x-ss-public-page']?{'x-ss-catalog-revision':String(requestRevision)}:{})});reply.pipe(res);return;}
  const chunks=[];
  reply.on('data',part=>chunks.push(part));reply.on('end',()=>{
   let body=Buffer.concat(chunks).toString();
   body=body.replace(/(<div\b[^>]*data-live-region="pd-price"[^>]*>)/,'$1<span data-test-price>Price version '+requestVersion+'</span>');
   body=body.replace(/(<span\b[^>]*data-live-region="pd-stock"[^>]*>)[\s\S]*?<\/span>/,'$1Stock version '+requestVersion+'</span>');
   const headers={...reply.headers,'x-ss-catalog-revision':String(requestRevision)};
   delete headers['content-length'];delete headers['content-encoding'];
   setTimeout(()=>res.writeHead(reply.statusCode,headers).end(body),delay);
  });
 });
 upstream.on('error',()=>res.writeHead(502).end());req.pipe(upstream);
});
const results=[];
const record=(width,check,data={})=>{const row={width,check,result:'PASS',...data};results.push(row);console.log(row)};
(async()=>{
 await fs.mkdir('output/playwright/cache-restoration',{recursive:true});
 await new Promise(resolve=>server.listen(18197,'127.0.0.1',resolve));
 const browser=await chromium.launch({channel:'chrome',headless:true});
 try{
  for(const width of (process.env.RESTORE_WIDTH?[Number(process.env.RESTORE_WIDTH)]:[390,820,1440])){
   generation=1;version=1;delay=0;fault='';redisDown=false;
   const context=await browser.newContext({viewport:{width,height:950}});
   await context.addInitScript(()=>{
    sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');
    navigator.serviceWorker.addEventListener('message',event=>{
     if(event.data?.type!=='skinsyntax-page-revalidated')return;
     const trace=JSON.parse(sessionStorage.getItem('test-swr-messages')||'[]');
     trace.push({id:new URL(event.data.url).searchParams.get('id'),status:event.data.status,savedAt:event.data.savedAt,time:Date.now()});
     sessionStorage.setItem('test-swr-messages',JSON.stringify(trace.slice(-15)));
    });
    Object.defineProperty(navigator,'connection',{configurable:true,value:{effectiveType:'4g',downlink:10,rtt:0}});
   });
   const page=await context.newPage();
   const errors=[];page.on('pageerror',error=>errors.push(error.message));
   await page.goto(origin+'/index.php?r=tatca',{waitUntil:'load'});
   await page.waitForFunction(()=>!!navigator.serviceWorker.controller);
   let card=page.locator('#catalogResults .product-card').first();
   const href=await card.locator('a.name').getAttribute('href');
   const target=new URL(href,origin).href,id=new URL(target).searchParams.get('id');
   const count=()=>requests.filter(r=>r.id===id).length;
   let before=count();
   await card.hover();await page.waitForTimeout(350);await page.mouse.move(1,1);await page.waitForTimeout(2300);
   assert.equal(count(),before);record(width,'short hover cancels');
   await card.hover();await card.waitFor({state:'visible'});
   await page.waitForFunction(()=>document.querySelector('#catalogResults .product-card')?.dataset.previewReady==='1');
   assert.equal(count()-before,1);record(width,'2.2s hover fetches once and preloads image');
   const start=Date.now();
   const [response]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),card.locator('a.name').click()]);
   await page.locator('.detail-title').waitFor();
   assert.equal(await page.locator('meta[name="ss-product-id"]').getAttribute('content'),id);
   assert.equal(response.headers()['x-ss-from-cache'],'1');
   assert.equal(count()-before,1);
   const navigation=await page.evaluate(()=>{const n=performance.getEntriesByType('navigation')[0];return {ttfb:n.responseStart,transferSize:n.transferSize}});
   record(width,'prefetched click', {openMs:Date.now()-start,...navigation,detailRequests:count()-before});
   version=2;generation++;
   await page.goto(origin+'/index.php?r=tatca',{waitUntil:'domcontentloaded'});
   delay=1000;before=count();
   const cached=await page.goto(target,{waitUntil:'domcontentloaded'});
   assert.equal(cached.headers()['x-ss-from-cache'],'1');
   assert.match(await page.locator('[data-test-price]').textContent(),/1/);
   await page.waitForFunction(()=>document.querySelector('[data-test-price]')?.textContent.includes('2'));
   assert.match(await page.locator('[data-live-region="pd-stock"]').textContent(),/2/);
   await page.screenshot({path:'output/playwright/cache-restoration/product-'+width+'.png'});
   assert.equal(count()-before,1);record(width,'stale first then background price and stock update');
   await page.goto(origin+'/index.php?r=tatca',{waitUntil:'domcontentloaded'});delay=1800;
   card=page.locator('#catalogResults .product-card').nth(1);
   const second=new URL(await card.locator('a.name').getAttribute('href'),origin).href;
   const secondId=new URL(second).searchParams.get('id');
   const secondBefore=requests.filter(r=>r.id===secondId).length;
   await card.locator('a.name').focus();
   for(let attempt=0;attempt<35 && requests.filter(r=>r.id===secondId).length===secondBefore;attempt++)await page.waitForTimeout(100);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),card.locator('a.name').press('Enter')]);
   await page.locator('.detail-title').waitFor();
   assert.equal(requests.filter(r=>r.id===secondId).length-secondBefore,1);
   record(width,'click joins in-flight hover request');delay=0;
   await page.goto(origin+'/index.php?r=tatca',{waitUntil:'domcontentloaded'});
   redisDown=true;const offlineCache=await page.goto(target,{waitUntil:'domcontentloaded'});
   assert.equal(offlineCache.headers()['x-ss-from-cache'],'1');
   assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
   record(width,'Redis unavailable leaves cached product usable');redisDown=false;
   await page.goto(origin+'/index.php?r=tatca',{waitUntil:'domcontentloaded'});
   fault='error';generation++;
   await page.goto(target,{waitUntil:'domcontentloaded'});
   await page.locator('[data-swr-retry]').waitFor();
   assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
   assert.ok(await page.locator('.detail-title').count());record(width,'API 503 keeps stale data');fault='';
   await page.goto(origin+'/index.php?r=tatca',{waitUntil:'domcontentloaded'});
   fault='hidden';generation++;
   await page.goto(target,{waitUntil:'domcontentloaded'});
   await page.waitForFunction(()=>document.querySelector('[data-live-region="pd-stock"]')?.textContent.includes('không còn'));
   assert.ok(await page.locator('[data-live-region="pd-buy"] button[disabled]').count());record(width,'hidden product invalidation disables purchase');fault='';
   // Re-seed a valid snapshot after removal so expiry really tests a cached product.
   await page.goto(target,{waitUntil:'domcontentloaded'});
   await page.waitForTimeout(200);
   await page.goto(origin+'/index.php?r=tatca',{waitUntil:'domcontentloaded'});
   // Manipulate only the worker clock, not application TTLs or database data.
   const worker=context.serviceWorkers()[0];
   await worker.evaluate(()=>{const now=Date.now.bind(Date);Date.now=()=>now()+130000});
   before=count();const expired=await page.goto(target,{waitUntil:'domcontentloaded'});
   assert.equal(expired.headers()['x-ss-from-cache'],undefined);assert.equal(count()-before,1);
   record(width,'hard TTL returns authoritative response');
   await page.goto(origin+'/index.php',{waitUntil:'domcontentloaded'});
   await page.waitForTimeout(250);
   await page.goto(target,{waitUntil:'domcontentloaded'});
   const homeStart=Date.now();const home=await page.goto(origin+'/index.php',{waitUntil:'domcontentloaded'});
   assert.equal(home.headers()['x-ss-from-cache'],'1');
   await page.locator('.home-category-visual-card').first().waitFor();
   record(width,'homepage cache survives product navigation',{openMs:Date.now()-homeStart});
   assert.deepEqual(errors,[]);await context.close();
  }
  const context=await browser.newContext({viewport:{width:390,height:950},isMobile:true,hasTouch:true});
  await context.addInitScript(()=>{
   sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');
   Object.defineProperty(navigator,'connection',{value:{effectiveType:'4g',downlink:10,rtt:0}});
  });
  const page=await context.newPage();await page.goto(origin+'/index.php?r=tatca',{waitUntil:'load'});
  await page.waitForFunction(()=>!!navigator.serviceWorker.controller);
  const link=page.locator('#catalogResults .product-card a.name').first();
  const mobileId=new URL(await link.getAttribute('href'),origin).searchParams.get('id');
  const before=requests.filter(r=>r.id===mobileId).length;
  await link.tap();await page.locator('.detail-title').waitFor();
  await page.waitForFunction(()=>!!window.SkinSyntaxLoading);
  assert.equal(requests.filter(r=>r.id===mobileId).length-before,1);record(390,'touch navigation single request');
  const animationAssets=[];page.on('request',r=>{if(r.url().includes('/run-0'))animationAssets.push(r.url())});
  await page.evaluate(()=>{
   window.frameChanges=[];
   const picture=document.querySelector('[data-ss-frame]');
   new MutationObserver(()=>frameChanges.push(picture.dataset.ssFrameIndex)).observe(picture,{attributeFilter:['src']});
   window.critical=Promise.all([500,800,1800].map(delay=>SkinSyntaxLoading.request('/test/critical?delay='+delay,{}, {type:'json'})));
  });
  await page.waitForTimeout(1200);
  assert.equal(await page.locator('[data-ss-loader]').getAttribute('data-ss-pace'),'fast');
  assert.ok(await page.evaluate(()=>new Set(frameChanges).size>=4));
  await page.evaluate(()=>critical);
  assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
  assert.equal(new Set(animationAssets).size,6);record(390,'six WebP frames and real-task acceleration',{assets:6});
  await page.emulateMedia({reducedMotion:'reduce'});
  await page.evaluate(()=>{window.reducedTask=SkinSyntaxLoading.begin()});await page.waitForTimeout(350);
  const frame=await page.locator('[data-ss-frame]').getAttribute('src');await page.waitForTimeout(300);
  assert.equal(await page.locator('[data-ss-frame]').getAttribute('src'),frame);
  await page.evaluate(()=>reducedTask.end());record(390,'reduced motion');await context.close();
 }catch(error){
  const page=browser.contexts().at(-1)?.pages().at(-1);
  if(page){
    console.log('Failure context',await page.evaluate(()=>({url:location.href,messages:JSON.parse(sessionStorage.getItem('test-swr-messages')||'[]'),
    stock:document.querySelector('[data-live-region="pd-stock"]')?.textContent,
    cached:document.querySelector('meta[name="ss-swr-cache"]')?.content,
    busy:document.querySelector('[data-ss-loader]')?.dataset.ssState})).catch(()=>({})));
   await page.screenshot({path:'output/playwright/cache-restoration/failure.png'}).catch(()=>{});
  }
  console.log('Last product requests',requests.slice(-8));
  throw error;
 }finally{
  await browser.close();server.closeAllConnections();server.close();
  await fs.mkdir('output/playwright/cache-restoration',{recursive:true});
  await fs.writeFile('output/playwright/cache-restoration/results.json',JSON.stringify(results,null,2));
 }
})().catch(error=>{console.error(error);process.exitCode=1;server.closeAllConnections();server.close()});
