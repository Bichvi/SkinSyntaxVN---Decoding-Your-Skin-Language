// Reuses an existing local live room and the actual PHP view/API. No streaming,
// account creation, purchase, fixture seed or cloud connection is performed.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const base='http://127.0.0.1:18195';
(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true});const results=[];
 try{
  for(const width of [390,820,1440]){
   const context=await browser.newContext({viewport:{width,height:950},serviceWorkers:'block'});
   await context.addInitScript(()=>{
    sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');
    Object.defineProperty(navigator,'connection',{value:{effectiveType:'4g',downlink:10,rtt:0}});
   });
   const page=await context.newPage();let calls=0;
   await page.route('**/*',async route=>{
    const url=new URL(route.request().url());
    if(url.origin!==base)return route.abort();
    if(url.searchParams.get('r')==='api_live_products' && url.searchParams.has('product_detail')){
     calls++;
     const response=await route.fetch();const payload=await response.json();
     payload.details=payload.details||[];payload.details.push({label:'Cache fixture',text:'Payload version '+calls});
     if(calls>1)await new Promise(resolve=>setTimeout(resolve,700));
     return route.fulfill({response,json:payload});
    }
    if(url.searchParams.get('r')==='api_live_products' && !url.searchParams.has('product_detail')) {
     // Existing legacy rooms are ready, not broadcasting. Change only this
     // browser's reply so modal controls can be exercised without starting a stream.
     const response=await route.fetch();const payload=await response.json();
     if(payload.data){payload.data.status='live';for(const item of payload.data.deals||[])item.available_now=true;}
     return route.fulfill({response,json:payload});
    }
    if(route.request().method()!=='GET')return route.fulfill({status:200,contentType:'application/json',body:'{"ok":true}'});
    return route.continue();
   });
   await page.goto(base+'/index.php?r=live&id=1',{waitUntil:'domcontentloaded'});
   await page.locator('#btnLiveDeals').waitFor();await page.locator('#btnLiveDeals').click();
   const card=page.locator('#liveDealsList .ss-deal').first();
   await card.hover();await page.waitForTimeout(300);await page.mouse.move(1,1);await page.waitForTimeout(2200);
   assert.equal(calls,0);
   await card.hover();await page.waitForFunction(()=>!!document.querySelector('#liveDealsList .ss-deal.is-preview-ready'));
   assert.equal(calls,1);
   await card.locator('.ss-deal__meta').click();
   await page.locator('#liveProductModal').waitFor({state:'visible'});
   await page.waitForFunction(()=>!document.querySelector('#liveProductDetails').textContent.includes('Đang tải'));
   assert.equal(calls,1);
   results.push({width,result:'PASS',shortHoverRequests:0,hoverAndModalRequests:1});console.log(results.at(-1));
   if(width===1440){
    await page.locator('#btnCloseLiveProductModal').click();
    await page.evaluate(()=>{const now=Date.now.bind(Date);Date.now=()=>now()+31000});
    await card.locator('.ss-deal__meta').click();
    await page.waitForFunction(()=>document.querySelector('#liveProductDetails')?.textContent.includes('Payload version 1'));
    await page.waitForFunction(()=>document.querySelector('#liveProductDetails')?.textContent.includes('Payload version 2'));
    assert.equal(calls,2);
    results.push({width,result:'PASS',check:'stale modal payload appears then background refresh replaces it'});
    console.log(results.at(-1));
   }
   await page.unrouteAll({behavior:'ignoreErrors'});
   await page.unrouteAll({behavior:'ignoreErrors'});
   await context.close();
  }
 }finally{await browser.close();await fs.writeFile('output/playwright/cache-restoration/live-modal.json',JSON.stringify(results,null,2))}
})().catch(error=>{console.error(error);process.exitCode=1});
