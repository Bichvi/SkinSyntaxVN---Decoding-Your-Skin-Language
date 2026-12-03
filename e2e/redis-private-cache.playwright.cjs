const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const base=process.env.REDIS_PERF_URL||'http://127.0.0.1:18195';
(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true});
 const results=[];
 try{
  const context=await browser.newContext();
  await context.addInitScript(()=>{
   sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');
   Object.defineProperty(navigator,'connection',{configurable:true,value:{saveData:true}});
  });
  const page=await context.newPage();
  // Seed an old cache before installing the current worker. A public JSON
  // route establishes the origin without the footer registering a worker.
  await page.goto(base+'/index.php?r=pwa_manifest');
  await page.evaluate(async()=>{
   const cache=await caches.open('skinsyntax-pages-v1');
   await cache.put('/index.php?r=goiy',new Response('synthetic old private document',{
    headers:{'Content-Type':'text/html','X-SS-Cached-At':String(Date.now())}}));
  });
  await page.evaluate(async()=>{
   await navigator.serviceWorker.register('/index.php?r=pwa_sw',{scope:'/'});
   await navigator.serviceWorker.ready;
  });
  await page.waitForFunction(()=>!!navigator.serviceWorker.controller);
  assert.equal(await page.evaluate(async()=>(await caches.keys()).includes('skinsyntax-pages-v1')),false);
  results.push({check:'worker activation removes legacy private HTML',result:'PASS'});
  // Also prove that even a legacy document introduced after activation
  // cannot be served by the current navigation handler.
  await page.evaluate(async()=>{
   const cache=await caches.open('skinsyntax-pages-v1');
   await cache.put('/index.php?r=goiy',new Response('synthetic old private document',{
    headers:{'Content-Type':'text/html','X-SS-Cached-At':String(Date.now())}}));
  });
  for(const route of ['goiy','goiy','giohang']){
   const response=await page.goto(base+'/index.php?r='+route,{waitUntil:'domcontentloaded'});
   assert.equal(response.status(),200);
   assert.equal(response.headers()['x-ss-from-cache'],undefined);
   assert.ok(!(await page.content()).includes('synthetic old private document'));
   results.push({route,result:'PASS',legacyHtmlReused:false});
  }
  console.log(results);
  await context.close();
 }finally{
  await browser.close();
  await fs.writeFile('output/playwright/redis-performance/private-cache.json',JSON.stringify(results,null,2));
 }
})().catch(e=>{console.error(e);process.exitCode=1});
