// Real local storefront, isolated browser contexts; no real users or purchases.
const {chromium}=require('playwright'),http=require('node:http'),fs=require('node:fs/promises'),assert=require('node:assert/strict');
const base='http://127.0.0.1:18209',rows=[],label=process.env.GOIY_BROWSER_LABEL||'browser',nginxAssets=process.env.GOIY_NGINX_ASSETS==='1',blocking=process.env.GOIY_BLOCKING_SCRIPTS==='1';
const server=http.createServer((req,res)=>{
 const url=new URL(req.url,base);
 if(req.method!=='GET'&&url.searchParams.get('r')!=='xulydangnhap'){res.writeHead(204);return res.end()}
 const port=nginxAssets&&url.pathname.startsWith('/assets/')?8080:18195;
 const upstream=http.request({hostname:'127.0.0.1',port,path:req.url,method:req.method,headers:{...req.headers,host:'127.0.0.1:'+port,purpose:'prefetch'}},reply=>{
  if(url.searchParams.get('r')!=='goiy'||!String(reply.headers['content-type']).includes('text/html')){res.writeHead(reply.statusCode,reply.headers);return reply.pipe(res)}
  // Same buffering in both cohorts. Only restore the six original parser-blocking tags.
  const chunks=[];reply.on('data',x=>chunks.push(x));reply.on('end',()=>{
   let html=Buffer.concat(chunks).toString();
   if(blocking)html=html.replace(/<script\b[^>]*>/gi,tag=>/\/assets\/js\/(?:bootstrap\.bundle\.min|live-search|smart-search|live-filter|favorites|chat-purchase)\.js\b/.test(tag)?tag.replace(/\sdefer\b/gi,''):tag);
   const headers={...reply.headers};delete headers['content-length'];res.writeHead(reply.statusCode,headers).end(html);
  });
 });
 upstream.on('error',()=>res.writeHead(502).end());req.pipe(upstream);
});
(async()=>{
 await new Promise(r=>server.listen(18209,'127.0.0.1',r));const browser=await chromium.launch({channel:'chrome'});
 try{for(const width of [390,820,1440])for(const network of ['fast','slow4g']){
  const context=await browser.newContext({viewport:{width,height:950},serviceWorkers:'block'}),page=await context.newPage();
  await context.addInitScript(()=>{sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');window.audit={lcp:0,cls:0};new PerformanceObserver(l=>l.getEntries().forEach(e=>audit.lcp=e.startTime)).observe({type:'largest-contentful-paint',buffered:true});new PerformanceObserver(l=>l.getEntries().forEach(e=>{if(!e.hadRecentInput)audit.cls+=e.value})).observe({type:'layout-shift',buffered:true})});
  const cdp=await context.newCDPSession(page);await cdp.send('Network.enable');
  if(network==='slow4g')await cdp.send('Network.emulateNetworkConditions',{offline:false,latency:150,downloadThroughput:1.6e6/8,uploadThroughput:750e3/8});
  for(const actor of ['guest','member']){
   if(actor==='member'){
    await page.goto(base+'/index.php?auth=login',{waitUntil:'domcontentloaded'});
    const form=page.locator('form[action*="xulydangnhap"]').first();await form.locator('[name=email]').fill('goiy.member@profile.skinsyntax.test');await form.locator('[name=mat_khau]').fill('LocalGoiy#2026Fixture');
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[type=submit]').click()]);
    assert.notEqual(await page.locator('meta[name="ss-auth-tag"]').getAttribute('content'),'guest');
   }
   const waterfall=[],errors=[];page.on('pageerror',e=>errors.push(e.message));
   const listener=({type,response})=>{const u=new URL(response.url);waterfall.push({type,host:u.hostname,path:u.pathname,route:u.searchParams.get('r'),status:response.status,wait:response.timing?response.timing.receiveHeadersEnd-response.timing.sendEnd:null})};cdp.on('Network.responseReceived',listener);
   const response=await page.goto(base+'/index.php?r=goiy',{waitUntil:'domcontentloaded',timeout:90000});assert.equal(response.status(),200);
   await page.locator(actor==='guest'?'.goiy-product-grid .product-card':'[data-recommendation-root]').first().waitFor();
   await page.waitForTimeout(1800);
   assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
   const metrics=await page.evaluate(()=>{const n=performance.getEntriesByType('navigation')[0];return {...audit,ttfb:n.responseStart,dom:n.domContentLoadedEventEnd,fcp:performance.getEntriesByName('first-contentful-paint')[0]?.startTime,images:document.images.length,imageRequests:performance.getEntriesByType('resource').filter(r=>r.initiatorType==='img').length,overflow:document.documentElement.scrollWidth>innerWidth+2,resources:performance.getEntriesByType('resource').map(r=>({host:new URL(r.name).hostname,path:new URL(r.name).pathname,ms:r.duration,bytes:r.transferSize,kind:r.initiatorType}))}});
   assert.equal(await page.evaluate(()=>typeof window.bootstrap?.Modal),'function');
   assert.equal(await page.evaluate(()=>typeof window.SkinSyntaxPurchase?.mount),'function');
   rows.push({width,network,actor,blocking,nginxAssets,status:response.status(),...metrics,waterfall,errors});console.log({width,network,actor,dom:Math.round(metrics.dom),fcp:Math.round(metrics.fcp),errors:errors.length});
   await page.screenshot({path:`output/playwright/goiy-performance/${label}-${width}-${network}-${actor}.png`,fullPage:false});cdp.off('Network.responseReceived',listener);
  }
  await context.close();
 }}finally{await browser.close();server.closeAllConnections();server.close();await fs.writeFile('output/playwright/goiy-performance/'+label+'.json',JSON.stringify(rows,null,2))}
})().catch(e=>{console.error(e.stack);process.exitCode=1;server.closeAllConnections();server.close()});
