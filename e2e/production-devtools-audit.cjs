// Explicitly requested production observation. Public GET only, no credentials.
const {chromium}=require('playwright');
const fs=require('node:fs/promises');
const path=require('node:path');
(async()=>{
 const output=path.resolve('output/playwright/comprehensive-performance');
 await fs.mkdir(output,{recursive:true});
 const headless=process.env.PROD_AUDIT_HEADLESS==='1';
 const artifact=process.env.PROD_AUDIT_ONLY?'production-devtools-'+process.env.PROD_AUDIT_ONLY+'.json':'production-devtools.json';
 const browser=await chromium.launch({channel:'chrome',headless,args:headless?[]:['--auto-open-devtools-for-tabs']});
 const context=await browser.newContext({viewport:{width:1440,height:950}});
 let blockedWrites=0;
 await context.route('**/*',route=>{
  if(!['GET','HEAD','OPTIONS'].includes(route.request().method())){blockedWrites++;return route.fulfill({status:204,body:''})}
  return route.continue();
 });
 await context.addInitScript(()=>{
  window.productionAudit={lcp:null,cls:0};
  for(const [type,accept] of [['largest-contentful-paint',e=>productionAudit.lcp=e.startTime],['layout-shift',e=>{if(!e.hadRecentInput)productionAudit.cls+=e.value}]]){
   try{new PerformanceObserver(list=>list.getEntries().forEach(accept)).observe({type,buffered:true})}catch{}
  }
 });
 const page=await context.newPage();
 const cdp=await context.newCDPSession(page);await cdp.send('Network.enable');
 let network=[],consoleErrors=[];
 cdp.on('Network.responseReceived',({type,response})=>{
  const address=new URL(response.url);
  network.push({type,host:address.host,path:address.pathname,route:address.searchParams.get('r'),
   status:response.status,fromDiskCache:!!response.fromDiskCache,fromServiceWorker:!!response.fromServiceWorker,
   query:Object.fromEntries(['r','id','__ss_home_fresh','__ss_prefetch'].filter(key=>address.searchParams.has(key)).map(key=>[key,address.searchParams.get(key)])),
   serverWaitMs:response.timing?response.timing.receiveHeadersStart-response.timing.sendEnd:null});
 });
 page.on('pageerror',error=>consoleErrors.push(error.message.slice(0,300)));
 const results=[];
 for(const [name,route] of [['home','/'],['catalog','/index.php?r=tatca'],['detail','/index.php?r=chitiet&id=6376']].filter(([name])=>!process.env.PROD_AUDIT_ONLY||name===process.env.PROD_AUDIT_ONLY)){
  network=[];consoleErrors=[];
  try{
   const start=Date.now();
   const response=await page.goto('https://skinsyntaxvn.app'+route,{waitUntil:'domcontentloaded',timeout:60000});
   if(name==='detail')await page.locator('.detail-title').waitFor({state:'attached',timeout:60000});
   const contentReadyMs=Date.now()-start;
   await page.waitForTimeout(3000);
   const metrics=await page.evaluate(()=>{
    const n=performance.getEntriesByType('navigation')[0];return {...productionAudit,
     ttfb:n.responseStart,serverWait:n.responseStart-n.requestStart,dns:n.domainLookupEnd-n.domainLookupStart,
     connect:n.connectEnd-n.connectStart,fcp:performance.getEntriesByName('first-contentful-paint')[0]?.startTime??null,
     dom:n.domContentLoadedEventEnd,htmlBytes:document.documentElement.outerHTML.length,
     resources:performance.getEntriesByType('resource').map(r=>({path:new URL(r.name).pathname,ms:r.duration,bytes:r.transferSize}))};
   });
   results.push({name,status:response.status(),contentReadyMs,...metrics,network:[...network],consoleErrors:[...consoleErrors]});
   await page.screenshot({path:path.join(output,'production-'+name+'.png')});
  }catch(error){results.push({name,error:error.message.slice(0,350),network:[...network]})}
  await fs.writeFile(path.join(output,artifact),JSON.stringify({blockedWrites,results},null,2));
 }
 console.log('Production DevTools audit saved. Chrome remains open for review.');
 // Leave the requested Chrome/DevTools window visible; user can close it.
 if(headless)await browser.close();else await new Promise(resolve=>browser.on('disconnected',resolve));
})().catch(error=>{console.error(error);process.exitCode=1});
