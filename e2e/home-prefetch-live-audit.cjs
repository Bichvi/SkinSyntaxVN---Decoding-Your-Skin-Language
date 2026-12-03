// Read-only actual localhost:8080 audit. POSTs (including view beacons) are blocked.
const {chromium}=require('playwright'),assert=require('node:assert/strict'),fs=require('node:fs/promises');
(async()=>{
 const browser=await chromium.launch({channel:'chrome'});const base='http://localhost:8080';
 const context=await browser.newContext({viewport:{width:1440,height:950}});
 await context.route('**/*',route=>route.request().method()==='POST'?route.fulfill({status:204,body:''}):route.continue());
 await context.addInitScript(()=>{
  sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');
  window.addEventListener('pagehide',()=>sessionStorage.setItem('test-last-loader-visible',String(!!document.querySelector('[data-ss-loader]:not([hidden])'))));
 });
 const page=await context.newPage(),errors=[];page.on('pageerror',error=>errors.push(error.message));
 try{
  const start=Date.now();await page.goto(base+'/',{waitUntil:'domcontentloaded',timeout:90000});
  const homeMs=Date.now()-start;
  await page.waitForFunction(()=>!!navigator.serviceWorker.controller&&!!window.SkinSyntaxProductPrefetch);
  assert.equal(await page.evaluate(()=>SkinSyntaxProductPrefetch.eligible()),true,'Native connection allows prefetch');
  let link=page.locator('.product-card a[href*="r=chitiet"][href*="id=506"]').first();
  if(!await link.count())link=page.locator('.product-card a.name[href*="r=chitiet"]').first();
  const href=new URL(await link.getAttribute('href'),base),id=href.searchParams.get('id');
  const card=link.locator('xpath=ancestor::*[contains(concat(" ",normalize-space(@class)," ")," product-card ")][1]');
  await card.hover();
  const until=Date.now()+50000;while(await card.getAttribute('data-preview-ready')!=='1'&&Date.now()<until)await page.waitForTimeout(100);
  assert.equal(await card.getAttribute('data-preview-ready'),'1');
  const clicked=Date.now(),pending=page.waitForResponse(r=>r.request().isNavigationRequest()&&new URL(r.url()).searchParams.get('id')===id);
  await link.click();const reply=await pending;await page.locator('.detail-title').waitFor();
  assert.equal(reply.headers()['x-ss-from-prefetch'],'1');
  const metrics=await page.evaluate(()=>({ttfb:performance.getEntriesByType('navigation')[0].responseStart,
   outgoingLoaderShown:sessionStorage.getItem('test-last-loader-visible'),currentLoaderShown:!!document.querySelector('[data-ss-loader]:not([hidden])')}));
  assert.equal(metrics.outgoingLoaderShown,'false');assert.equal(metrics.currentLoaderShown,false);assert.deepEqual(errors,[]);
  const result={result:'PASS',base,width:1440,id,homeMs,detailReadyMs:Date.now()-clicked,...metrics};
  await fs.mkdir('output/playwright/session-prefetch',{recursive:true});
  await page.screenshot({path:'output/playwright/session-prefetch/actual-localhost-product.png'});
  await fs.writeFile('output/playwright/session-prefetch/actual-localhost.json',JSON.stringify(result,null,2));console.log(result);
 }finally{await context.close();await browser.close()}
})().catch(error=>{console.error(error.name+': '+error.message.split('\n')[0]);process.exitCode=1});
