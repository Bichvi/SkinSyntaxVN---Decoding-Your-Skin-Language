const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true});const results=[];
 try{
  for(const width of [390,820,1440]){
   const context=await browser.newContext({viewport:{width,height:950}});
   await context.addInitScript(()=>{
    sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');
    Object.defineProperty(navigator,'connection',{value:{effectiveType:'4g',downlink:1.6,rtt:150}});
   });
   const page=await context.newPage();const cdp=await context.newCDPSession(page);
   await cdp.send('Network.enable');
   await cdp.send('Network.emulateNetworkConditions',{offline:false,latency:150,downloadThroughput:200000,uploadThroughput:93750});
   const prefetch=[],animation=[];
   page.on('request',request=>{
    if(request.headers().purpose==='prefetch')prefetch.push(request.url());
    if(/run-0[1-6].*webp/.test(request.url()))animation.push(request.url());
   });
   const started=Date.now();await page.goto('http://127.0.0.1:18195/index.php?r=tatca',{waitUntil:'load',timeout:90000});
   const loadMs=Date.now()-started;
   await page.waitForFunction(()=>!!navigator.serviceWorker.controller);
   await page.locator('#catalogResults .product-card').first().hover();await page.waitForTimeout(2500);
   assert.equal(prefetch.length,0);assert.equal(animation.length,0);
   await page.locator('#catalogResults .product-card a.name').first().click();
   await page.locator('.detail-title').waitFor({timeout:60000});
   assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
   results.push({width,result:'PASS',loadMs,prefetches:0,animationBeforeLoader:0});console.log(results.at(-1));
   await context.close();
  }
 }finally{await browser.close();await fs.writeFile('output/playwright/cache-restoration/slow4g.json',JSON.stringify(results,null,2))}
})().catch(error=>{console.error(error);process.exitCode=1});
