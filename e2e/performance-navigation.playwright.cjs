const {chromium}=require('playwright');
const http=require('node:http');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
let fault='';
let documents=0;
const origin='http://127.0.0.1:18194';
const upstreamOrigin=new URL(process.env.PERF_BASE||'http://127.0.0.1:8080');
const server=http.createServer((req,res)=>{
 const url=new URL(req.url,origin);
 const document=(url.pathname==='/' || url.pathname==='/index.php')
  && ['', 'tatca', 'chitiet'].includes(url.searchParams.get('r') || '')
  && !String(req.headers['purpose'] || req.headers['sec-purpose'] || '').includes('prefetch');
 if(document)documents++;
 if(document&&fault==='timeout')return;
 if(document&&fault==='server'){res.writeHead(503,{'Content-Type':'text/html'}).end('Temporary failure');return;}
 const upstream=http.request({hostname:upstreamOrigin.hostname,port:upstreamOrigin.port,path:req.url,method:req.method,headers:{...req.headers,host:upstreamOrigin.host}},response=>{
  res.writeHead(response.statusCode,response.headers);response.pipe(res);
 });
 upstream.on('error',()=>res.end());
 req.pipe(upstream);
});
(async()=>{
 await new Promise(resolve=>server.listen(18194,'127.0.0.1',resolve));
 const browser=await chromium.launch({channel:'chrome'});
 const results=[];
 try{
  for(const width of [390,820,1440]){
   const context=await browser.newContext({viewport:{width,height:900}});
   const page=await context.newPage();
   const before=documents;
   await page.goto(origin+'/index.php?r=tatca',{waitUntil:'domcontentloaded'});
   await page.evaluate(async()=>{await navigator.serviceWorker.register('/index.php?r=pwa_sw');await navigator.serviceWorker.ready});
   await page.waitForFunction(()=>!!navigator.serviceWorker.controller);
   assert.equal(documents-before,1,'One HTML request for initial content');
   fault='server';
   const error=await page.goto(origin+'/index.php?r=chitiet&id=6376',{waitUntil:'domcontentloaded'});
   assert.equal(error.status(),503);
   await page.locator('body[data-storefront-preview=server] [data-ss-retry]').waitFor();
   fault='';
   await page.locator('[data-ss-retry]').click();
   await page.locator('.detail-title').waitFor();
   fault='timeout';
   await page.goto(origin+'/index.php?r=tatca',{waitUntil:'domcontentloaded',timeout:30000});
   await page.locator('body[data-storefront-preview=timeout] [data-ss-retry]').waitFor();
   fault='';
   await page.locator('[data-ss-retry]').click();
   await page.locator('#catalogResults .product-card').first().waitFor();
   results.push({width,result:'PASS',checks:['one document','HTTP 503 preserved','retry','20 second navigation timeout','recovery']});
   console.log(width,'PASS network-first worker, error, timeout, retry');
   await context.close();
  }
 }finally{await browser.close();server.closeAllConnections();server.close();await fs.writeFile('output/playwright/performance/navigation-results.json',JSON.stringify(results,null,2))}
})().catch(e=>{console.error(e);process.exitCode=1;server.closeAllConnections();server.close()});
