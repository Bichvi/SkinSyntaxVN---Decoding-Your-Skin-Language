const {chromium}=require('playwright');const assert=require('node:assert/strict');const fs=require('node:fs/promises');
const base='http://127.0.0.1:18195';
(async()=>{
 const browser=await chromium.launch({channel:'chrome'});const results=[];
 try{
  for(const width of [390,820,1440]){
   const context=await browser.newContext({viewport:{width,height:950},serviceWorkers:'block'});
   await context.addInitScript(()=>sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1'));
   const page=await context.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
   let requests=0,fail=false;
   await page.route('**/index.php?*home_graph_fragment*',async route=>{
    requests++;await new Promise(resolve=>setTimeout(resolve,1200));
    if(fail)return route.fulfill({status:503,body:'Temporary failure'});
    try { const response=await route.fetch();return await route.fulfill({response}); }
    catch { await route.abort().catch(()=>{}); }
   });
   await page.goto(base+'/',{waitUntil:'load'});
   await page.locator('.home-category-visual-card').first().waitFor();
   await page.screenshot({path:'output/playwright/comprehensive-performance/home-'+width+'.png'});
   assert.equal(requests,0);assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
   results.push({width,check:'main products render without requesting optional AI',result:'PASS'});
   const slot=page.locator('[data-home-graph-slot="concern"]');await slot.scrollIntoViewIfNeeded();
   await page.waitForFunction(()=>document.querySelector('[data-home-graph-slot="concern"]').getAttribute('aria-busy')==='true');
   assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
   await page.locator('#home-graph-concern').waitFor({timeout:30000});
   assert.equal(requests,1);
   assert.equal(await page.locator('#home-graph-concern').getAttribute('data-concern-bound'),'1');
   const chip=page.locator('#home-graph-concern [data-concern-key][aria-selected="false"]').first();
   await chip.click();await page.waitForFunction(()=>document.querySelector('#home-graph-concern-grid')?.getAttribute('aria-busy')!=='true');
   results.push({width,check:'one lazy request restores real sections and chip interactions',result:'PASS'});
   await page.goto(base+'/',{waitUntil:'load'});fail=true;
   await page.locator('[data-home-graph-slot="concern"]').scrollIntoViewIfNeeded();
   const retry=page.locator('[data-home-graph-slot="concern"] button').first();await retry.waitFor();
   assert.equal(await page.locator('[data-home-graph-slot="concern"]').getAttribute('aria-busy'),'false');
   fail=false;await retry.click();await page.locator('#home-graph-concern').waitFor({timeout:30000});
   results.push({width,check:'optional failure stops skeleton and retry recovers',result:'PASS'});
   await page.goto(base+'/',{waitUntil:'load'});
   await page.locator('[data-home-graph-slot="concern"]').scrollIntoViewIfNeeded();
   await page.waitForFunction(()=>document.querySelector('[data-home-graph-slot="concern"]').getAttribute('aria-busy')==='true');
   const aborted=page.waitForEvent('requestfailed',request=>request.url().includes('home_graph_fragment'));
   await page.evaluate(()=>navigator.serviceWorker.dispatchEvent(new MessageEvent('message',{data:{type:'skinsyntax-private-clear'}})));
   await aborted;
   assert.equal(await page.locator('#home-graph-concern').count(),0);
   assert.equal(await page.locator('[data-home-graph-slot="concern"]').getAttribute('aria-busy'),'false');
   results.push({width,check:'private-scope revocation aborts late recommendations',result:'PASS'});
   await page.goto(base+'/index.php?auth=login',{waitUntil:'load'});await page.locator('#authModal.show').waitFor();
   assert.equal(await page.locator('.home-category-visual-card').count(),0);
   assert.ok(await page.locator('#authLoginEmail').isVisible());
   assert.equal(await page.evaluate(()=>document.fonts.check('16px Quicksand')),true);
   await page.waitForFunction(()=>getComputedStyle(document.querySelector('#authModal')).opacity==='1');
   await page.screenshot({path:'output/playwright/comprehensive-performance/auth-'+width+'.png'});
   results.push({width,check:'auth modal works without building the homepage',result:'PASS'});
   await page.evaluate(()=>{
    window.labInteractions=[];
    new PerformanceObserver(list=>list.getEntries().forEach(event=>{if(event.interactionId)labInteractions.push(event.duration)}))
     .observe({type:'event',buffered:false,durationThreshold:16});
   });
   const close=page.locator('#authModal [data-bs-dismiss="modal"]').filter({visible:true}).first();
   await close.click();await page.locator('#authModal').waitFor({state:'hidden'});
   await page.getByRole('button',{name:'Mở biểu mẫu tài khoản',exact:true}).click();await page.locator('#authModal.show').waitFor();
   await page.locator('#authModal [data-bs-dismiss="modal"]').filter({visible:true}).first().click();
   await page.waitForTimeout(350);
   const longest=await page.evaluate(()=>Math.max(0,...labInteractions));
   results.push({width,check:'three real auth interactions measured in the lab',result:'PASS',maxEventDurationMs:longest||'<16',scope:'lab sample, not production field INP p75'});
   assert.deepEqual(errors,[]);await context.unrouteAll({behavior:'ignoreErrors'});await context.close();
  }
  console.log(results);
 }finally{await browser.close();await fs.writeFile('output/playwright/comprehensive-performance/deferred-home-results.json',JSON.stringify(results,null,2))}
})().catch(error=>{console.error(error);process.exitCode=1});
