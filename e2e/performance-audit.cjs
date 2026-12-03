const {chromium}=require('playwright');
const fs=require('node:fs/promises');
const path=require('node:path');
const base=process.env.PERF_BASE||'http://127.0.0.1:8080';
const label=process.env.PERF_LABEL||'before';
(async()=>{
 await fs.mkdir('output/playwright/performance',{recursive:true});
 const browser=await chromium.launch({channel:'chrome',headless:true});
 const results=[];
 try {
  for(const [route,selector] of [['/','.home-category-visual-card'],['/index.php?r=chitiet&id=6376','.detail-title'],['/index.php?r=tatca','#catalogResults']]){
   const context=await browser.newContext();
   const page=await context.newPage();
   const documents=[];
   page.on('response',r=>{if(r.request().isNavigationRequest())documents.push({status:r.status(),url:r.url(),ttfb:r.request().timing().responseStart-r.request().timing().requestStart})});
   const start=Date.now();
   await page.goto(base+route,{waitUntil:'commit',timeout:60000});
   await page.locator(selector).first().waitFor({state:'attached',timeout:60000});
   await page.waitForLoadState('domcontentloaded');
   const readyMs=Date.now()-start;
   await page.waitForTimeout(2000);
   const metrics=await page.evaluate(()=>({navigation:performance.getEntriesByType('navigation').map(n=>({ttfb:n.responseStart,dom:n.domContentLoadedEventEnd})),resources:performance.getEntriesByType('resource').map(r=>({url:r.name,bytes:r.transferSize,duration:r.duration})),images:document.images.length,html:document.documentElement.outerHTML.length}));
   results.push({route,readyMs,documents,...metrics});
   console.log(JSON.stringify({label,route,readyMs,documents}));
   await context.close();
  }
 }finally{await browser.close();await fs.writeFile(path.join('output/playwright/performance',label+'.json'),JSON.stringify(results,null,2))}
})().catch(e=>{console.error(e);process.exitCode=1});
