const assert=require('node:assert/strict');
const http=require('node:http');
const fs=require('node:fs/promises');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const base='http://127.0.0.1:18125',upstream='http://127.0.0.1:18121';
const url=r=>base+'/index.php?r='+r;
let revision=1,hold=false,release,started=false,deny=false,fail=false;
const proxy=http.createServer(async(req,res)=>{
  const address=new URL(req.url,base),route=address.searchParams.get('r');
  const fresh=address.searchParams.has('__ss_admin_fresh');
  if(fresh && route==='admin_reports' && hold){started=true;await new Promise(r=>{release=r;});}
  if(fresh && route==='staff_dashboard' && deny){res.writeHead(403,{'content-type':'text/html'});return res.end('<!doctype html><html><body>Fixture access denied</body></html>');}
  if(fresh && route==='admin_reports' && fail){res.writeHead(503,{'content-type':'text/html'});return res.end('<!doctype html><html><body>Fixture server unavailable</body></html>');}
  const next=http.request(upstream+req.url,{method:req.method,headers:{...req.headers,host:new URL(base).host}},response=>{
    const chunks=[];response.on('data',x=>chunks.push(x));response.on('end',()=>{
      let body=Buffer.concat(chunks);const headers={...response.headers};delete headers['content-length'];delete headers['transfer-encoding'];
      if((headers['content-type']||'').includes('text/html') && ['admin_reports','staff_dashboard'].includes(route)){
        body=Buffer.from(body.toString().replace('</body>',`<p id="fixtureRevision">Fixture revision ${revision}</p></body>`));
      }
      res.writeHead(response.statusCode,headers);res.end(body);
    });
  });next.on('error',()=>{res.writeHead(502);res.end();});req.pipe(next);
});
const results=[];
async function cacheRecords(page){return page.evaluate(async()=>{
  const out=[];for(const name of await caches.keys())if(name.startsWith('skinsyntax-admin-preview-')){
    const c=await caches.open(name);for(const request of await c.keys())out.push(await(await c.match(request)).json());
  }return out;
});}
(async()=>{
  await new Promise((r,j)=>proxy.listen(18125,'127.0.0.1',r).on('error',j));
  const browser=await chromium.launch({channel:'chrome'});
  await fs.mkdir('output/admin-offline-preview',{recursive:true});
  try{
    for(const width of [1440,390]){
      revision=1;hold=false;deny=false;fail=false;started=false;
      const ctx=await browser.newContext({viewport:{width,height:950},serviceWorkers:'allow'});
      await ctx.route('**/*',r=>new URL(r.request().url()).origin===base?r.continue():r.abort());
      await ctx.route('**/index.php?r=admin_ai_idol_*',r=>r.abort());
      const errors=[];const page=await ctx.newPage();page.on('pageerror',e=>errors.push(e.message));
      const signedIn=await ctx.request.post(url('xulydangnhap'),{maxRedirects:0,form:{email:'admin@admin-perf.test',mat_khau:'AdminPerfOnly#2026'}});
      assert.equal(signedIn.status(),302);
      await page.goto(url('admin_reports'),{waitUntil:'domcontentloaded'});
      await page.waitForFunction(()=>document.documentElement.dataset.adminSnapshotSaved==='1',null,{timeout:20000}).catch(async e=>{
        console.error('PREVIEW_DIAGNOSTIC',await page.evaluate(async()=>({context:document.querySelector('meta[name="ss-admin-context"]')?.content?.length,cacheable:document.querySelector('meta[name="ss-admin-cacheable"]')?.content,cookieNames:document.cookie.split(';').map(x=>x.split('=')[0]),controller:navigator.serviceWorker.controller?.scriptURL,caches:await caches.keys(),scripts:[...document.scripts].filter(x=>x.src.includes('admin-preview')).map(x=>x.src)})),errors);
        for(const worker of ctx.serviceWorkers())console.error('WORKER_DIAGNOSTIC',await worker.evaluate(async()=>({scope:self.registration.scope,cookieStore:!!self.cookieStore,ctxLength:(await self.cookieStore?.get('ss_admin_context'))?.value?.length,preview:!!self.skinSyntaxAdminPreview})));
        throw e;
      });
      assert.ok(await page.evaluate(()=>!!navigator.serviceWorker.controller));
      const records=await cacheRecords(page);assert.equal(records.length,1);
      assert.doesNotMatch(JSON.stringify(records),/<script|<form|<input|csrf|admin_ai_idol_csrf|onclick/i);
      if(width===1440){
        await page.evaluate(()=>{const p=document.createElement('p');p.textContent='Fixture asynchronous content';document.querySelector('.admin-main').append(p);});
        await page.waitForFunction(async()=>{for(const n of await caches.keys())if(n.startsWith('skinsyntax-admin-preview-')){const c=await caches.open(n);for(const k of await c.keys())if((await(await c.match(k)).json()).body.includes('Fixture asynchronous content'))return true;}return false;},null,{timeout:16000});
        console.log('PASS asynchronously loaded content is saved after debounce');
      }
      revision=2;hold=true;started=false;
      const t=performance.now();
      const cached=await page.goto(url('admin_reports'),{waitUntil:'domcontentloaded'});
      const previewMs=Math.round(performance.now()-t);
      assert.equal(cached.headers()['x-ss-admin-preview'],'1');assert.ok(previewMs<1500,`preview ${previewMs}ms`);
      await page.locator('.admin-preview-notice').waitFor();
      assert.match(await page.locator('#fixtureRevision').innerText(),/revision 1/);
      console.log('PASS cached preview while response held',width,previewMs+'ms');
      assert.equal(await page.locator('form,input,textarea,select').count(),0);
      assert.equal(await page.locator('button:not(.admin-preview-notice button)').count(),0);
      await page.screenshot({path:`output/admin-offline-preview/preview-${width}.png`});
      await new Promise(r=>setTimeout(r,5000));assert.equal(started,true);
      assert.match(await page.locator('#fixtureRevision').innerText(),/revision 1/);
      hold=false;release();
      await page.waitForFunction(()=>!document.querySelector('meta[name="ss-admin-snapshot"]') && document.querySelector('#fixtureRevision')?.textContent.includes('revision 2'),null,{timeout:15000});
      assert.ok(await page.locator('form').count()>0);
      await page.waitForFunction(()=>document.documentElement.dataset.adminSnapshotSaved==='1');
      await page.goto(url('staff_dashboard'),{waitUntil:'domcontentloaded'});
      await page.waitForFunction(()=>document.documentElement.dataset.adminSnapshotSaved==='1');
      await ctx.setOffline(true);
      await page.goto(url('admin_reports'),{waitUntil:'domcontentloaded'});
      await page.locator('.admin-preview-notice').waitFor();
      assert.match(await page.locator('#fixtureRevision').innerText(),/revision 2/);
      await page.waitForFunction(()=>document.querySelector('.admin-preview-notice')?.textContent.includes('ngoại tuyến'));
      console.log('PASS offline saved page',width);
      assert.ok(await page.evaluate(()=>getComputedStyle(document.querySelector('.admin-preview-notice')).position==='sticky'));
      await page.screenshot({path:`output/admin-offline-preview/offline-${width}.png`});
      await page.locator('.admin-preview-notice summary').click();
      await page.locator('.admin-preview-notice nav a').filter({hasText:'Công việc'}).click();
      await page.locator('.admin-preview-notice').waitFor();assert.match(await page.locator('body').innerText(),/15 giây/);
      await page.goto(url('admin_categories'),{waitUntil:'domcontentloaded'});
      assert.match(await page.locator('body').innerText(),/chưa có bản lưu/);
      await ctx.setOffline(false);
      fail=true;
      await page.goto(url('admin_reports'),{waitUntil:'domcontentloaded'});
      await page.waitForFunction(()=>document.querySelector('.admin-preview-notice')?.textContent.includes('Chưa cập nhật'));
      assert.match(await page.locator('#fixtureRevision').innerText(),/revision 2/);assert.ok((await cacheRecords(page)).length>=2);
      fail=false;await page.getByRole('button',{name:'Cập nhật',exact:true}).click();
      await page.waitForFunction(()=>!document.querySelector('meta[name="ss-admin-snapshot"]'));
      // Navigate through the real logout endpoint, including on narrow screens
      // where the sidebar link is intentionally outside the viewport.
      await page.goto(url('dangxuat'),{waitUntil:'domcontentloaded'});
      await page.waitForURL(/r=home/,{timeout:15000});
      assert.equal((await cacheRecords(page)).length,0);
      assert.equal((await ctx.cookies()).some(c=>c.name==='ss_admin_context'),false);
      const staff=await ctx.request.post(url('xulydangnhap'),{maxRedirects:0,form:{email:'staff@admin-perf.test',mat_khau:'AdminPerfOnly#2026'}});
      assert.equal(staff.status(),302);
      await page.goto(url('staff_dashboard'),{waitUntil:'domcontentloaded'});
      await page.waitForFunction(()=>document.documentElement.dataset.adminSnapshotSaved==='1');
      const staffRecords=await cacheRecords(page);assert.equal(staffRecords.length,1);assert.notEqual(staffRecords[0].context,records[0].context);
      const forbidden=await page.goto(url('admin_reports'),{waitUntil:'domcontentloaded'});
      assert.equal(forbidden.status(),403);assert.equal(forbidden.headers()['x-ss-admin-preview'],undefined);
      deny=true;
      await page.goto(url('staff_dashboard'),{waitUntil:'domcontentloaded'});
      await page.waitForFunction(()=>document.body.textContent.includes('Fixture access denied'),null,{timeout:15000});
      assert.equal((await cacheRecords(page)).length,0);
      results.push({width,previewMs,oldViewWhileHeld:'PASS',backgroundUpdate:'PASS',offlineReloadAndNavigation:'PASS',tokensAndActionsStripped:'PASS',failedRefreshKeepsSnapshot:'PASS',logoutAndAccountIsolation:'PASS',revokedPermissionClears:'PASS',jsErrors:errors});
      assert.deepEqual(errors,[]);
      await ctx.close();
    }
    console.log(JSON.stringify({status:'PASS',results}));
    await fs.writeFile('output/admin-offline-preview/results.json',JSON.stringify(results,null,2));
  }finally{release?.();await browser.close();proxy.closeAllConnections();await new Promise(r=>proxy.close(r));}
})().catch(e=>{console.error(e);proxy.closeAllConnections();proxy.close();process.exitCode=1;});
