// Both variants are frozen native Linux snapshots; local DB, SW disabled.
const {chromium}=require('playwright'),fs=require('node:fs/promises');
(async()=>{
 const browser=await chromium.launch({channel:'chrome'}),rows=[];let context;
 try{for(let n=0;n<10;n++)for(const variant of n%2?['after','before']:['before','after']){
  context=await browser.newContext({viewport:{width:1440,height:950},serviceWorkers:'block',extraHTTPHeaders:{'X-SS-Final-Variant':variant,'X-Home-Audit-Case':`cc-final-paint-${n}-${variant}`}});
  await context.addInitScript(()=>{sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');window.firstCardDomMs=null;new MutationObserver(()=>{if(firstCardDomMs===null&&document.querySelector('.home-shell .product-card'))firstCardDomMs=performance.now()}).observe(document,{subtree:true,childList:true})});
  const page=await context.newPage();
  for(const state of ['cold','warm']){
   await page.goto('http://127.0.0.1:18195/',{waitUntil:'domcontentloaded',timeout:60000});await page.locator('.home-shell .product-card').first().waitFor();
   const base=await page.evaluate(()=>{const n=performance.getEntriesByType('navigation')[0];return {ttfb:n.responseStart,htmlComplete:n.responseEnd,domInteractive:n.domInteractive,domReady:n.domContentLoadedEventEnd,cardDomMs:firstCardDomMs}});
   const card=page.locator('.home-shell .product-card').first();await card.scrollIntoViewIfNeeded();
   const image=await card.locator('img').first().evaluate(async img=>{try{await img.decode()}catch{}await new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)));return {visibleAfterControlledScrollMs:performance.now(),imageDecoded:img.complete&&img.naturalWidth>0}});
   rows.push({round:n,variant,state,...base,...image});
  }await context.close();context=null;
 }}finally{await context?.close();await browser.close();await fs.writeFile('output/playwright/goiy-performance/final-paint-ab.json',JSON.stringify(rows,null,2))}
 console.log('A/B browser samples',rows.length);
})().catch(e=>{console.error(e.stack);process.exitCode=1});
