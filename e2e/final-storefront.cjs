// Real local pages. Proxy changes only fault/delay and hidden test markers.
const {chromium}=require('playwright'),http=require('node:http'),assert=require('node:assert/strict'),fs=require('node:fs/promises');
const base='http://127.0.0.1:18211',rows=[];let fault=false,version=1,secondary=0,delayDetail=false;const documents=[];
const server=http.createServer((req,res)=>{
 const u=new URL(req.url,base),section=u.searchParams.get('home_sections_fragment')==='1';
 if(req.method!=='GET'&&u.searchParams.get('r')!=='xulydangnhap'){res.writeHead(204);return res.end()}
 if(section){secondary++;if(fault){res.writeHead(503);return res.end('Controlled local test fault')}}
 const detail=u.searchParams.get('r')==='chitiet';if(detail)documents.push(u.searchParams.get('id'));
 const generation=version,forward=()=>{
  const upstream=http.request({hostname:'127.0.0.1',port:18195,path:req.url,method:req.method,headers:{...req.headers,host:'127.0.0.1:18195',...(detail?{purpose:'prefetch'}:{})}},reply=>{
   if(!section){res.writeHead(reply.statusCode,reply.headers);return reply.pipe(res)}
   const parts=[];reply.on('data',x=>parts.push(x));reply.on('end',()=>{
    try{const data=JSON.parse(Buffer.concat(parts));for(const key of Object.keys(data.sections))data.sections[key]+=`<span hidden data-final-slot="${key}" data-final-version="${generation}"></span>`;
     const headers={...reply.headers};delete headers['content-length'];res.writeHead(reply.statusCode,headers).end(JSON.stringify(data));
    }catch{res.writeHead(502).end()}
   });
  });upstream.on('error',()=>res.writeHead(502).end());req.pipe(upstream);
 };
 if(detail&&delayDetail)setTimeout(forward,1500);else forward();
});
async function verifyCards(page){
 const failures=await page.evaluate(()=>[...document.querySelectorAll('[data-home-secondary] .product-card')].flatMap(card=>{
  const link=card.querySelector('a.name');if(!link)return ['missing product link'];const id=new URL(link.href).searchParams.get('id');
  return [...card.querySelectorAll('input[name=product_id],input[name=ma_san_pham]')].filter(x=>x.value!==id).map(()=>`SKU mismatch ${id}`);
 }));assert.deepEqual(failures,[]);
}
(async()=>{
 await new Promise(r=>server.listen(18211,'127.0.0.1',r));const browser=await chromium.launch({channel:'chrome'});
 try{for(const width of [390,820,1440])for(const network of ['fast','slow4g']){
  fault=false;version=1;secondary=0;delayDetail=false;
  const context=await browser.newContext({viewport:{width,height:950}}),page=await context.newPage(),errors=[];
  page.on('pageerror',e=>errors.push(e.message));await context.addInitScript(({network})=>{sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');Object.defineProperty(navigator,'connection',{configurable:true,value:network==='fast'?{effectiveType:'4g',downlink:10,rtt:0}:{effectiveType:'3g',downlink:1.6,rtt:300}})},{network});
  const cdp=await context.newCDPSession(page);await cdp.send('Network.enable');
  if(network==='slow4g')await cdp.send('Network.emulateNetworkConditions',{offline:false,latency:150,downloadThroughput:200000,uploadThroughput:93750});
  await page.goto(base+'/',{waitUntil:'domcontentloaded'});await page.waitForFunction(()=>!!navigator.serviceWorker.controller);
  assert.equal(await page.locator('[data-home-secondary]').count(),10);
  await page.locator('[data-home-secondary=for-you]').scrollIntoViewIfNeeded();await page.mouse.move(1,1);
  await page.waitForFunction(()=>document.querySelectorAll('[data-final-version="1"]').length===10,null,{timeout:60000});await verifyCards(page);
  assert.equal(secondary,1,'one request fills all ten sections');
  fault=true;await page.evaluate(()=>document.dispatchEvent(new CustomEvent('storefront:revalidated')));
  await page.waitForFunction(()=>document.querySelectorAll('[data-home-secondary-retry]').length===10);
  assert.equal(await page.locator('[data-final-version="1"]').count(),10,'error preserves existing content');
  fault=false;version=2;await page.locator('[data-home-secondary-retry] button').first().click();await page.mouse.move(1,1);
  await page.waitForFunction(()=>document.querySelectorAll('[data-final-version="2"]').length===10,null,{timeout:60000});await verifyCards(page);
  await page.locator('[data-home-secondary=today]').scrollIntoViewIfNeeded();await page.mouse.move(1,1);await page.waitForTimeout(300);
  const before=await page.evaluate(()=>document.querySelector('[data-home-secondary=today]').getBoundingClientRect().top);
  version=3;await page.evaluate(()=>document.dispatchEvent(new CustomEvent('storefront:revalidated')));
  await page.waitForFunction(()=>document.querySelectorAll('[data-final-version="3"]').length===10,null,{timeout:60000});await verifyCards(page);
  const shift=Math.abs(before-await page.evaluate(()=>document.querySelector('[data-home-secondary=today]').getBoundingClientRect().top));assert.ok(shift<80,`scroll displacement ${shift}`);
  const card=page.locator('[data-home-secondary=for-you] .product-card').first(),link=card.locator('a.name');await card.scrollIntoViewIfNeeded();await page.mouse.move(1,1);
  const id=new URL(await link.getAttribute('href'),base).searchParams.get('id');const count=()=>documents.filter(x=>x===id).length;const initial=count();delayDetail=true;
  if(width===390)await link.dispatchEvent('pointerdown',{pointerType:'touch',isPrimary:true});else await card.hover();
  await page.waitForFunction(()=>!!window.SkinSyntaxProductPrefetch);
  if(network==='fast'){let waited=0;while(count()===initial&&waited<15000){await page.waitForTimeout(50);waited+=50}assert.equal(count()-initial,1)}
  else {await page.waitForTimeout(2400);assert.equal(count()-initial,0,'slow connection skips speculative work')}
  const start=Date.now();const [response]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded',timeout:60000}),link.click()]);await page.locator('.detail-title').waitFor();
  await page.waitForFunction(()=>typeof window.SkinSyntaxPurchase?.mount==='function'&&typeof window.bootstrap?.Modal==='function');
  assert.equal(count()-initial,1,'in-flight hover/touch is reused by navigation');assert.equal(await page.locator('meta[name=ss-product-id]').getAttribute('content'),id);
  assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);assert.equal(response.status(),200);
  const timing=await page.evaluate(()=>{const n=performance.getEntriesByType('navigation')[0];return {ttfb:n.responseStart,htmlComplete:n.responseEnd,domInteractive:n.domInteractive,domReady:n.domContentLoadedEventEnd,scriptReadyMs:performance.now()}});
  rows.push({width,network,result:'PASS',secondaryRequests:secondary,scrollShiftPx:shift,detailReadyAfterClickMs:Date.now()-start,detailRequests:count()-initial,timing,errors});assert.deepEqual(errors,[]);console.log(rows.at(-1));
  await context.close();
 }}finally{await browser.close();server.closeAllConnections();server.close();await fs.writeFile('output/playwright/goiy-performance/final-storefront.json',JSON.stringify(rows,null,2))}
})().catch(e=>{console.error(e.stack);process.exitCode=1;server.closeAllConnections();server.close()});
