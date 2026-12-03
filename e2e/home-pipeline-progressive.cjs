// Local fixture only. Delay/fail secondary HTTP responses, never change catalog.
const {chromium}=require('playwright'),assert=require('node:assert/strict'),fs=require('node:fs/promises');
const base='http://127.0.0.1:18206',rows=[];
let memberState;
(async()=>{const browser=await chromium.launch({channel:'chrome'});
 try{for(const width of [390,820,1440])for(const role of ['guest','member']){
  const context=await browser.newContext({viewport:{width,height:950},serviceWorkers:'block',...(role==='member'&&memberState?{storageState:memberState}:{})}),page=await context.newPage();
  await context.setExtraHTTPHeaders({'X-Home-Audit-Case':'functional-'+width+'-'+role+'-'+Date.now().toString(36)});
  await context.addInitScript(()=>sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1'));
  if(role==='member'&&!memberState){
   await page.goto(base+'/index.php?auth=login',{waitUntil:'load'});const form=page.locator('form[action*="xulydangnhap"]').first();
   await form.locator('[name=email]').fill('home.pipeline@profile.skinsyntax.test');await form.locator('[name=mat_khau]').fill('LocalPipeline#2026');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[type=submit]').click()]);
   assert.notEqual(await page.locator('meta[name="ss-auth-tag"]').getAttribute('content'),'guest','Fixture is really authenticated');
   assert.equal(await page.evaluate(()=>window.SkinSyntaxLastUsedLogin?.successfulMethod),'email','Login success marker reaches the streamed footer');
   memberState=await context.storageState();
  }
  const cdp=await context.newCDPSession(page);await cdp.send('Network.enable');
  if(width===390)await cdp.send('Network.emulateNetworkConditions',{offline:false,latency:150,downloadThroughput:200000,uploadThroughput:100000,connectionType:'cellular4g'});
  let sectionCount=0,graphCount=0,fail=true,release;const gate=new Promise(r=>release=r),errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  await context.route('**/*home_sections_fragment=1*',async r=>{sectionCount++;if(fail){await gate;return r.fulfill({status:503,contentType:'application/json',body:'{"error":"controlled"}'})}return r.continue()});
  await context.route('**/*home_graph_fragment=1*',r=>{graphCount++;return r.continue()});
  await page.goto(base+'/',{waitUntil:'domcontentloaded',timeout:90000});
  assert.equal((await page.locator('meta[name="ss-auth-tag"]').getAttribute('content'))!=='guest',role==='member');
  if(role==='member')assert.equal(await page.evaluate(()=>window.SkinSyntaxLastUsedLogin?.successfulMethod),null,'Login marker is consumed exactly once');
  await page.locator('[data-home-secondary="for-you"] .product-card').first().waitFor();
  assert.equal(await page.locator('header.site-header').count(),1);
  assert.equal(await page.locator('[data-home-primary-stream-placeholder]').count(),0);
  assert.equal(await page.locator('[data-ss-loader]:not([hidden])').count(),0);
  assert.ok(await page.locator('[data-home-secondary="for-you"] .product-card').count()>=4);
  await page.locator('[data-home-graph-slot="concern"]').scrollIntoViewIfNeeded();
  await page.waitForFunction(()=>document.querySelector('[data-home-sections-request]'));
  for(let n=0;n<50&&!sectionCount;n++)await page.waitForTimeout(100);
  assert.equal(sectionCount,1);assert.equal(graphCount,0,'graph waits for displayed row exclusions');
  release();await page.locator('[data-home-secondary-retry] button').first().waitFor({timeout:30000});
  assert.ok(await page.locator('[data-home-secondary="for-you"] .product-card').count()>=4,'failed secondary preserves real shopping cards');
  fail=false;const reply=page.waitForResponse(r=>r.url().includes('home_sections_fragment=1'));
  await page.locator('[data-home-secondary-retry] button').first().click();assert.equal((await reply).status(),200);
  await page.waitForFunction(()=>!document.querySelector('[data-home-secondary-placeholder],[data-home-secondary-retry]'),{timeout:30000});
  assert.equal(sectionCount,2,'one initial request and one explicit retry');
  await page.waitForFunction(()=>!document.querySelector('[data-home-graph-placeholder]'),{timeout:30000});
  assert.equal(graphCount,1,'no repeated full-ranking graph request');
  const csrf=await page.locator('[data-ai-chat-widget]').getAttribute('data-chat-csrf');assert.ok(csrf);
  assert.equal((await context.request.post(base+'/index.php?r=chat_purchase_action',{data:{csrf}})).status(),422);
  assert.equal((await context.request.post(base+'/index.php?r=chat_purchase_action',{data:{csrf:'invalid'}})).status(),403);
  if(role==='guest'){
   const token=await page.locator('form[action*="home_quick_profile"] input[name=csrf]').first().getAttribute('value');
   const q=await context.request.post(base+'/index.php?r=home_quick_profile',{form:{csrf:token,skin:'da_dau',concern:'mun'},maxRedirects:0});
   assert.ok([302,303].includes(q.status()),'streamed quiz CSRF persisted');
  }
  assert.deepEqual(errors,[]);const row={width,role,network:width===390?'Slow 4G':'fast',sectionCount,graphCount,result:'PASS'};rows.push(row);console.log(row);
  await page.screenshot({path:'output/playwright/home-pipeline/progressive-'+width+'-'+role+'.png'});
  if(width===390&&role==='guest'){
   await context.unroute('**/*home_sections_fragment=1*');
   await context.route('**/*home_sections_fragment=1*',async r=>{await new Promise(resolve=>setTimeout(resolve,22000));await r.abort().catch(()=>{})});
   await page.goto(base+'/',{waitUntil:'domcontentloaded',timeout:90000});
   await page.locator('[data-home-secondary="for-you"]').scrollIntoViewIfNeeded();
   await page.locator('[data-home-secondary-retry] button').first().waitFor({timeout:30000});
   assert.ok(await page.locator('[data-home-secondary="for-you"] .product-card').count()>=4);
   assert.equal(await page.locator('[data-ss-loader]:not([hidden])').count(),0);
   rows.push({width,role,check:'real 20s browser request deadline preserves shopping content and exposes retry',result:'PASS'});
  }
  await context.unrouteAll({behavior:'ignoreErrors'});await context.close();
 }}finally{await browser.close();await fs.writeFile('output/playwright/home-pipeline/progressive-tests.json',JSON.stringify(rows,null,2))}
})().catch(e=>{console.error(e.stack);process.exitCode=1});
