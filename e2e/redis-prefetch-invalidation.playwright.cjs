// Real dev pages + worker; only the Redis revision HTTP response is fault-injected.
// Never edits products, sessions on disk, or the shared Redis generation.
const {chromium}=require('playwright');
const http=require('node:http');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const origin='http://127.0.0.1:18196';
let fault='';
let revisionChecks=0;
const server=http.createServer((req,res)=>{
 const url=new URL(req.url,origin);
 if(url.searchParams.get('r')==='catalog_revision'){
  revisionChecks++;
  if(fault==='timeout')return;
  if(fault==='unavailable')return res.writeHead(503).end('{}');
  if(['changed','backend-error','backend-timeout'].includes(fault))return res.writeHead(200,{'Content-Type':'application/json'}).end('{"revision":-1}');
 }
 if(url.searchParams.get('r')==='chitiet' && req.headers.purpose!=='prefetch'){
  if(fault==='backend-error')return res.writeHead(503,{'Content-Type':'text/html'}).end('Synthetic upstream outage');
  if(fault==='backend-timeout')return;
 }
 const upstream=http.request({hostname:'127.0.0.1',port:18195,path:req.url,method:req.method,
  headers:{...req.headers,host:'127.0.0.1:18195'}},response=>{
   res.writeHead(response.statusCode,response.headers);response.pipe(res);
  });
 upstream.on('error',()=>res.writeHead(502).end());
 res.on('close',()=>upstream.destroy());
 req.pipe(upstream);
});
(async()=>{
 await new Promise(resolve=>server.listen(18196,'127.0.0.1',resolve));
 const browser=await chromium.launch({channel:'chrome',headless:true});
 const results=[];
 try{
  for(const mode of ['unchanged','changed','unavailable','timeout','expired','missing','backend-error','backend-timeout']){
   fault='';
   const context=await browser.newContext({viewport:{width:390,height:950}});
   await context.addInitScript(()=>{
    sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');
    Object.defineProperty(navigator,'connection',{configurable:true,value:{effectiveType:'4g',downlink:10,rtt:0}});
   });
   const page=await context.newPage();
   const ready=[];
   page.on('response',response=>{
    if(response.headers()['x-ss-prefetch-ticket'])ready.push(response.url());
   });
   await page.goto(origin+'/',{waitUntil:'load'});
   await page.waitForFunction(()=>!!navigator.serviceWorker?.controller);
   for(let attempt=0;attempt<50 && !ready.length;attempt++)await page.waitForTimeout(100);
   assert.ok(ready.length,'A guest product is ready in worker memory');
   const target=ready[0];
   const captcha=await page.locator('#authRegisterCaptchaCode').textContent();
   const probe=await context.request.get(target,{headers:{Purpose:'prefetch'}});
   const html=await probe.text();
   assert.equal(html.match(/id="authRegisterCaptchaCode"[^>]*>([^<]+)/)?.[1],captcha,
    'Background prefetch preserves the registration captcha');
   if(mode==='expired')await page.waitForTimeout(16000);
   if(mode==='missing'){
    await page.evaluate(()=>navigator.serviceWorker.controller.postMessage({type:'ss-purge-pages'}));
    await page.waitForTimeout(100);
   }
   fault=mode;
   const before=revisionChecks;
   const responsePromise=page.waitForResponse(r=>r.request().isNavigationRequest()&&r.url().includes('r=chitiet'));
   await page.locator('main .product-card a.name[href="'+new URL(target).pathname+new URL(target).search+'"]').first().click();
   const response=await responsePromise;
   if(mode.startsWith('backend-')){
    assert.equal(response.status(),mode==='backend-timeout'?504:503);
    await page.locator('body[data-storefront-preview="'+(mode==='backend-timeout'?'timeout':'server')+'"] [data-ss-retry]').waitFor();
    fault='';
    await page.locator('[data-ss-retry]').click();
    await page.locator('.detail-title').waitFor();
    assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
    results.push({mode,result:'PASS',recovery:true});
    console.log(results[results.length-1]);
    await context.close();
    continue;
   }
   await page.locator('.detail-title').waitFor();
   await page.waitForLoadState('domcontentloaded');
   assert.equal(response.status(),200);
   assert.equal(response.headers()['x-ss-from-prefetch'],mode==='unchanged'?'1':undefined);
   assert.equal(revisionChecks-before,['expired','missing'].includes(mode)?0:1);
   assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
   assert.equal(new URL(page.url()).searchParams.has('__ss_prefetch'),false);
   results.push({mode,result:'PASS',captchaUnchanged:true,revisionChecks:revisionChecks-before,
    reused:response.headers()['x-ss-from-prefetch']==='1'});
   console.log(results[results.length-1]);
   await context.close();
  }
 }finally{
  await browser.close();server.closeAllConnections();server.close();
  await fs.writeFile('output/playwright/redis-performance/prefetch-invalidation.json',JSON.stringify(results,null,2));
 }
})().catch(e=>{console.error(e);process.exitCode=1;server.closeAllConnections();server.close()});
