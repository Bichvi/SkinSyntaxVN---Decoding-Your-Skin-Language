// Real PHP/auth storefront in the isolated local commerce database. No Atlas writes.
const {chromium}=require('playwright');
const http=require('node:http');const assert=require('node:assert/strict');
const fs=require('node:fs/promises');const {execFileSync}=require('node:child_process');
const origin='http://127.0.0.1:18202',requests=[],results=[];
let delay=0,failContext=false,contextFailures=0;
const server=http.createServer((req,res)=>{
 const url=new URL(req.url,origin),route=url.searchParams.get('r')||'home';
 if(route==='chitiet')requests.push({id:url.searchParams.get('id'),purpose:req.headers.purpose||'',time:Date.now()});
 if(route==='storefront_context'&&failContext){contextFailures++;return res.writeHead(503,{'Content-Type':'application/json'}).end('{}')}
 // The commerce fixture mounts PHP/views only; reuse the existing dev PWA entrypoint.
 const upstream=http.request({hostname:'127.0.0.1',port:['pwa_sw','pwa_manifest'].includes(route)?18195:18089,path:req.url,method:req.method,headers:{...req.headers,host:'127.0.0.1:18202'}},reply=>{
  const chunks=[];reply.on('data',part=>chunks.push(part));reply.on('end',()=>{
   const headers={...reply.headers};delete headers['transfer-encoding'];
   setTimeout(()=>{if(!res.destroyed)res.writeHead(reply.statusCode,headers).end(Buffer.concat(chunks))},route==='chitiet'?delay:0);
  });
 });upstream.on('error',()=>{if(!res.destroyed)res.writeHead(502).end()});req.pipe(upstream);
});
const record=(width,check,data={})=>{const row={width,check,result:'PASS',...data};results.push(row);console.log(row)};
(async()=>{
 assert.equal(execFileSync('docker',['exec','commerce-audit-web','printenv','DB_MODE','MONGO_DB_NAME'],{encoding:'utf8'}).trim(),'audit\nskinsyntax_commerce_audit');
 assert.equal(execFileSync('docker',['exec','commerce-audit-web','php','-r',"echo parse_url(getenv('MONGO_URI'),PHP_URL_HOST);"],{encoding:'utf8'}).trim(),'commerce-audit-mongo');
 await fs.mkdir('output/playwright/session-prefetch',{recursive:true});
 await new Promise(resolve=>server.listen(18202,'127.0.0.1',resolve));
 execFileSync('docker',['exec','commerce-audit-web','php','/var/www/html/tests/prefetch_session_fixture.php','--create-admin']);
 const browser=await chromium.launch({channel:'chrome'});
 try{
  for(const width of (process.env.SESSION_WIDTH?[+process.env.SESSION_WIDTH]:[390,820,1440])){
   for(const role of ['customer','admin']){
   const context=await browser.newContext({viewport:{width,height:950}});
   await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
   await context.addInitScript(()=>{
    sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');
    Object.defineProperty(navigator,'connection',{configurable:true,value:{effectiveType:'4g',downlink:10,rtt:0}});
   });
   const page=await context.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
   await page.goto(origin+'/index.php?auth=login',{waitUntil:'load'});
   const form=page.locator('form[action*="xulydangnhap"]').first();
   await form.locator('[name=email]').fill(role==='admin'?'prefetch.admin@audit.skinsyntax.test':'buyer@audit.skinsyntax.test');
   await form.locator('[name=mat_khau]').fill('AuditOnly#82fixture');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[type=submit]').click()]);
   await page.goto(origin+'/index.php?r=home',{waitUntil:'load'});
   await page.evaluate(()=>navigator.serviceWorker.register('/index.php?r=pwa_sw').then(()=>navigator.serviceWorker.ready));
   await page.waitForFunction(()=>!!navigator.serviceWorker.controller);
   const card=page.locator('.product-card').filter({has:page.locator('a[href*="r=chitiet"][href*="id=990001"]')}).first();
   const link=card.locator('a[href*="r=chitiet"]').first();
   const href=new URL(await link.getAttribute('href'),origin).href,id=new URL(href).searchParams.get('id');
   const count=()=>requests.filter(row=>row.id===id).length;
   let before=count();await card.hover();await page.waitForTimeout(500);await page.mouse.move(1,1);await page.waitForTimeout(2300);
   assert.equal(count(),before);record(width,'signed-in short home hover cancels');
   await card.hover();
   try{await page.waitForFunction(()=>!!document.querySelector('.product-card[data-preview-ready="1"]'),{},{timeout:15000})}
   catch(error){console.log({prefetchRequests:count()-before,client:await page.locator('[data-storefront-client]').getAttribute('data-prefetch'),eligible:await page.evaluate(()=>SkinSyntaxProductPrefetch.eligible()),errors});throw error}
   assert.equal(count(),before+1);record(width,'signed-in home hover 2.2s fetches once');
   const start=Date.now();const nav=page.waitForResponse(r=>r.request().isNavigationRequest()&&new URL(r.url()).searchParams.get('id')===id);
   await link.click();const reply=await nav;await page.locator('.detail-title').waitFor();
   assert.equal(reply.headers()['x-ss-from-prefetch'],'1');
   // This fixture has no RedisLite generation. A separate background refresh is
   // allowed; clicking must never issue another foreground product request.
   assert.ok(count()<=before+2);assert.ok(requests.filter(row=>row.id===id).slice(before).every(row=>row.purpose==='prefetch'));
   assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
   record(width,'signed-in click reuses prefetched HTML without loader',{readyMs:Date.now()-start,foregroundRequests:0,backgroundRefreshes:count()-before-1});
   await page.goto(origin+'/index.php?r=home',{waitUntil:'load'});
   await page.evaluate(()=>navigator.serviceWorker.controller.postMessage({type:'ss-purge-pages'}));
   before=count();delay=1500;
   const waitingCard=page.locator('.product-card').filter({has:page.locator('a[href*="r=chitiet"][href*="id=990001"]')}).first();
   await waitingCard.hover();
   const waitUntil=Date.now()+10000;while(count()===before&&Date.now()<waitUntil)await page.waitForTimeout(50);
   assert.equal(count(),before+1);
   const pendingReply=page.waitForResponse(r=>r.request().isNavigationRequest()&&new URL(r.url()).searchParams.get('id')===id);
   await waitingCard.locator('a[href*="r=chitiet"]').first().click();const joined=await pendingReply;
   await page.locator('.detail-title').waitFor();delay=0;
   assert.equal(joined.headers()['x-ss-prefetch-stored'],'1');assert.equal(count(),before+1);
   record(width,'signed-in click joins the same unfinished hover request');
   const previousFailures=contextFailures;failContext=true;
   const refused=await page.reload({waitUntil:'domcontentloaded'});
   assert.ok(contextFailures>previousFailures);
   assert.equal(refused.headers()['x-ss-from-prefetch'],undefined);
   assert.ok(await page.locator('.detail-title').count());
   record(width,'failed context guard never replays private HTML');failContext=false;
   for(const route of ['giohang','hoso','admin']){
    const response=await page.goto(origin+'/index.php?r='+route,{waitUntil:'domcontentloaded'});
    assert.equal(response.headers()['x-ss-from-prefetch'],undefined);
   }
   record(width,'cart account and admin are never tab HTML snapshots');
   results.filter(row=>row.width===width && !row.role).forEach(row=>row.role=role);
   assert.deepEqual(errors,[]);await context.close();
   }
  }
 }finally{await browser.close();server.closeAllConnections();server.close();execFileSync('docker',['exec','commerce-audit-web','php','/var/www/html/tests/prefetch_session_fixture.php','--remove-admin']);await fs.writeFile('output/playwright/session-prefetch/results.json',JSON.stringify(results,null,2))}
})().catch(error=>{console.error(error.name+': '+error.message.split('\n')[0]);process.exitCode=1;server.closeAllConnections();server.close()});
