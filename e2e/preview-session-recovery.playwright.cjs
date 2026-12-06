// Deliberate context changes with the actual browser client, without accounts or DB.
const {chromium}=require('playwright'),http=require('node:http'),fs=require('node:fs/promises'),assert=require('node:assert/strict');
(async()=>{
 const a='a'.repeat(64),b='b'.repeat(64);let current=a,requests=0,inconsistent=false,holdFresh=false,releaseFresh=null;
 const server=http.createServer(async(req,res)=>{
  const u=new URL(req.url,'http://fixture.test');
  if(u.pathname==='/assets/client.js'){res.setHeader('Content-Type','text/javascript');return res.end((await fs.readFile('frontend/public/assets/js/admin-preview.js','utf8'))+';window.__clientLoaded=true;');}
  if(u.pathname!=='/index.php'){res.writeHead(404);return res.end();}
  if(u.searchParams.get('r')==='fixture_login'){current=b;res.writeHead(302,{'Set-Cookie':'ss_site_context=;Path=/;Max-Age=0',Location:'/index.php?r=home'});return res.end();}
  requests++;
  if(holdFresh && u.searchParams.has('__ss_site_fresh'))await new Promise(resolve=>{releaseFresh=resolve;});
  res.setHeader('Content-Type','text/html; charset=utf-8');res.setHeader('Set-Cookie','ss_site_context='+current+';Path=/');
  res.end(`<!doctype html><html><head><meta charset="utf-8"><meta name="ss-site-context" content="${inconsistent?b:current}"><meta name="ss-site-cacheable" content="0"></head><body><main class="page-shell"><h1 id="content">Current storefront</h1></main><script>
   window.skinSyntaxSitePreviewContract={page:(raw,scope)=>{const u=new URL(raw,scope);return {url:u.href,key:u.search,route:'home'}}};
   const worker={postMessage:(data,ports)=>ports[0]?.postMessage({ok:true})};
   Object.defineProperty(navigator,'serviceWorker',{value:Object.assign(new EventTarget(),{controller:worker,register:async()=>({active:worker}),ready:Promise.resolve()})});
   </script><script src="/assets/client.js" data-site-preview-client data-base="/"></script></body></html>`);
 });
 await new Promise(r=>server.listen(0,'127.0.0.1',r));const base='http://127.0.0.1:'+server.address().port;
 const browser=await chromium.launch({channel:'chrome'}),results=[];
 try{for(const width of [1440,390]){
  const context=await browser.newContext({viewport:{width,height:850}}),page=await context.newPage();
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  current=a;await page.goto(base+'/index.php?r=home');
  await page.evaluate(old=>navigator.serviceWorker.dispatchEvent(new MessageEvent('message',{data:{type:'skinsyntax-site-preview-revoked',keepContext:old}})),b);
  assert.equal(await page.locator('#content').count(),1,'Delayed notification must keep the current matching page');
  current=b;const before=requests;holdFresh=true;
  const pending=await page.evaluate(next=>{
   document.cookie='ss_site_context='+next+';Path=/';window.dispatchEvent(new Event('focus'));
   return {oldContent:!!document.querySelector('#content'),text:document.body.innerText,buttons:document.querySelectorAll('button').length};
  },b);
  let until=Date.now()+7000;while(requests===before&&Date.now()<until)await page.waitForTimeout(50);
  assert.ok(requests>before,'Online context changes automatically fetch a fresh page');
  assert.equal(pending.oldContent,false,'Previous account content is hidden during recovery');
  assert.equal(/Đang tải lại trang theo phiên hiện tại/.test(pending.text),false,'Fast online recovery has no full-page technical notice');
  assert.equal(pending.buttons,0,'Fast online recovery has no interstitial controls');
  holdFresh=false;releaseFresh();releaseFresh=null;
  await page.waitForFunction(expected=>window.__clientLoaded && document.querySelector('meta[name="ss-site-context"]')?.content===expected,b);
  await page.locator('#content').waitFor();assert.equal(await page.locator('meta[name="ss-site-context"]').getAttribute('content'),b);
  await context.setOffline(true);
  await page.evaluate(next=>{document.cookie='ss_site_context='+next+';Path=/';window.dispatchEvent(new Event('focus'));},a);
  assert.equal(await page.locator('#content').count(),0,'Old account content is removed immediately while offline');
  assert.equal(await page.getByRole('button',{name:'Tải lại trang',exact:true}).count(),1,'Recovery remains actionable offline');
  current=a;await context.setOffline(false);await page.locator('#content').waitFor({timeout:7000});
  assert.equal(await page.locator('meta[name="ss-site-context"]').getAttribute('content'),a);
  await page.goto(base+'/index.php?r=fixture_login');await page.locator('#content').waitFor();
  assert.equal(await page.locator('meta[name="ss-site-context"]').getAttribute('content'),b);
  assert.deepEqual(errors,[]);results.push({width,staleNotification:'PASS',onlineRecovery:'PASS',offlineRevocationAndReconnect:'PASS',loginNavigation:'PASS'});await context.close();
 }
 for(const blockedStorage of [false,true]){
  const context=await browser.newContext(),page=await context.newPage();inconsistent=true;current=a;const before=requests;
  if(blockedStorage)await page.addInitScript(()=>Object.defineProperty(window,'sessionStorage',{get(){throw new DOMException('Fixture storage blocked','SecurityError');}}));
  await page.goto(base+'/index.php?r=home');
  await page.getByRole('button',{name:'Tải lại trang',exact:true}).waitFor();await page.waitForTimeout(300);
  assert.ok(requests-before<=2,'Persistent cookie errors must not reload forever');
  assert.equal(await page.locator('#content').count(),0);await context.close();results.push({blockedStorage,reloadLoopGuard:'PASS'});
 }
 console.log(JSON.stringify(results));
 }finally{holdFresh=false;releaseFresh?.();await browser.close();server.closeAllConnections();await new Promise(r=>server.close(r));}
})().catch(e=>{console.error(e);process.exitCode=1;});
