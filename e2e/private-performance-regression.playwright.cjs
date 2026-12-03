// Every request is intercepted and sent to the existing isolated commerce fixture.
const {chromium}=require('playwright');const assert=require('node:assert/strict');const {execFileSync}=require('node:child_process');const fs=require('node:fs/promises');
const base='http://localhost:8080',fixture='http://127.0.0.1:18089';
(async()=>{
 const mode=execFileSync('docker',['exec','commerce-audit-web','printenv','DB_MODE','MONGO_DB_NAME'],{encoding:'utf8'}).trim();
 assert.equal(mode,'audit\nskinsyntax_commerce_audit');
 assert.equal(execFileSync('docker',['exec','commerce-audit-web','php','-r',"echo parse_url(getenv('MONGO_URI'),PHP_URL_HOST);"],{encoding:'utf8'}).trim(),'commerce-audit-mongo');
 const browser=await chromium.launch({channel:'chrome'});const results=[];
 try{
  for(const width of [390,820,1440]){
   const context=await browser.newContext({viewport:{width,height:950},serviceWorkers:'block'});
   await context.addInitScript(()=>sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1'));
   await context.route('**/*',async route=>{
    const url=new URL(route.request().url());if(url.origin!==base)return route.abort();
    try {
     const response=await route.fetch({url:fixture+url.pathname+url.search,maxRedirects:0,headers:{...route.request().headers(),host:'localhost:8080'}});
     return await route.fulfill({response,headers:{...response.headers(),'x-perf-fixture':'isolated'}});
    } catch { await route.abort().catch(()=>{}); }
   });
   const page=await context.newPage();const errors=[];page.on('pageerror',error=>errors.push(error.message));
   await page.goto(base+'/index.php?auth=register',{waitUntil:'load'});await page.locator('#authModal.show').waitFor();
   assert.ok(await page.locator('#authRegisterForm').isVisible());
   results.push({width,check:'signup form and shared auth UI render',result:'PASS'});
   await page.goto(base+'/index.php?auth=login',{waitUntil:'load'});
   const form=page.locator('form[action*="xulydangnhap"]').first();
   await form.locator('[name=email]').fill('buyer@audit.skinsyntax.test');
   await form.locator('[name=mat_khau]').fill('AuditOnly#82fixture');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[type=submit]').click()]);
   assert.match(page.url(),/r=home/);
   await page.goto(base+'/index.php?r=hoso',{waitUntil:'domcontentloaded'});assert.match(page.url(),/r=hoso/);
   results.push({width,check:'real fixture login and private account access',result:'PASS'});
   await page.goto(base+'/index.php?r=chitiet&id=990001',{waitUntil:'load'});
   const add=page.locator('form[data-detail-cart="add"]');
   const response=page.waitForResponse(r=>new URL(r.url()).searchParams.get('r')==='them_gio_hang_ajax'&&r.request().method()==='POST');
   await add.locator('button[type=submit]').click();const reply=await response;
   assert.equal(reply.headers()['x-perf-fixture'],'isolated');assert.equal(reply.status(),200);
   const data=await reply.json();assert.equal(data.ok,true);
   await page.goto(base+'/index.php?r=giohang',{waitUntil:'load'});
   assert.ok(await page.locator('[data-product-id="990001"],input[value="990001"]').count());
   results.push({width,check:'add to cart persists through private cart navigation',result:'PASS'});
   assert.deepEqual(errors,[]);await context.unrouteAll({behavior:'ignoreErrors'});await context.close();
  }
  console.log(results);
 }finally{await browser.close();await fs.writeFile('output/playwright/comprehensive-performance/private-regression.json',JSON.stringify(results,null,2))}
})().catch(error=>{console.error(error.name+': '+error.message.split('\n')[0]);process.exitCode=1});
