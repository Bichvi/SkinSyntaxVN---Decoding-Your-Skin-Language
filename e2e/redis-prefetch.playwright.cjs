const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const base=process.env.REDIS_PERF_URL||'http://127.0.0.1:18195';
(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true});
 const results=[];
 try{
  for(const width of [390,820,1440]) for(const slow of [false,true]){
   const context=await browser.newContext({viewport:{width,height:950}});
   await context.addInitScript(({slow})=>{
    sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');
    Object.defineProperty(navigator,'connection',{configurable:true,value:{effectiveType:'4g',downlink:slow?1.6:10,rtt:slow?150:0,saveData:false,addEventListener(){}}});
   },{slow});
   const page=await context.newPage();
   if(slow){
    const cdp=await context.newCDPSession(page);
    await cdp.send('Network.enable');
    await cdp.send('Network.emulateNetworkConditions',{offline:false,latency:150,downloadThroughput:200000,uploadThroughput:93750});
   }
   const prefetches=[];
   page.on('request',r=>{if((r.headers()['sec-purpose']||r.headers()['purpose']||'').includes('prefetch'))prefetches.push(r.url())});
   const started=Date.now();
   await page.goto(base+'/',{waitUntil:'load',timeout:90000});
   const homeMs=Date.now()-started;
   if(slow){
    await page.waitForTimeout(1500);
    assert.equal(prefetches.length,0,'Slow 4G must not prefetch');
    results.push({width,slow,result:'PASS',homeMs,prefetches:0});
   }else{
    await page.waitForFunction(()=>!!navigator.serviceWorker?.controller);
    await page.waitForTimeout(1500);
    const urls=[...prefetches];
    assert.ok(urls.length<=3 && urls.length>0);
    await page.waitForTimeout(3500);
    const wanted=urls[0];
    assert.ok(prefetches.length<=3 && prefetches.length>0);
    const clickStart=Date.now();
    const responsePromise=page.waitForResponse(response=>response.request().isNavigationRequest() && response.url().includes('r=chitiet'));
    await page.locator('main .product-card a.name[href="'+new URL(wanted).pathname+new URL(wanted).search+'"]').first().click();
    const cachedResponse=await responsePromise;
    await page.locator('.detail-title').waitFor();
    await page.waitForLoadState('domcontentloaded');
    const detailMs=Date.now()-clickStart;
    const delivery=await page.evaluate(()=>({type:performance.getEntriesByType('navigation')[0].deliveryType,
      transferSize:performance.getEntriesByType('navigation')[0].transferSize,
      ttfb:performance.getEntriesByType('navigation')[0].responseStart}));
    assert.ok(delivery.transferSize===0 || delivery.type==='navigational-prefetch', 'Click reuses prefetched document');
    assert.equal(cachedResponse.headers()['x-ss-from-prefetch'],'1');
    assert.ok(cachedResponse.fromServiceWorker());
    assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
    await page.goBack({waitUntil:'domcontentloaded'});
    await page.locator('.home-category-visual-card').first().waitFor();
    assert.ok(prefetches.length<=3);
    results.push({width,slow,result:'PASS',homeMs,detailMs,delivery,prefetches:prefetches.length});
   }
   console.log(results[results.length-1]);
   await page.screenshot({path:'output/playwright/redis-performance/flow-'+width+'-'+slow+'.png'});
   await context.close();
  }
 }finally{await browser.close();await fs.writeFile('output/playwright/redis-performance/prefetch-results.json',JSON.stringify(results,null,2))}
})().catch(e=>{console.error(e);process.exitCode=1});
