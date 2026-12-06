const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const http=require('node:http');
const base=process.env.LOCAL_RECOVERY_URL||'http://127.0.0.1:18199';
const proxy=http.createServer((req,res)=>{
 const url=new URL(req.url,base);
 const forward=()=>{
  const upstream=http.request({hostname:'127.0.0.1',port:8080,path:req.url,method:req.method,headers:{...req.headers,host:'127.0.0.1:8080'}},reply=>{
   res.writeHead(reply.statusCode,reply.headers);reply.pipe(res);
  });
  upstream.on('error',()=>res.writeHead(502).end());req.pipe(upstream);
 };
 if(url.searchParams.get('slow')==='1')setTimeout(forward,3500);else forward();
});
const results=[];
(async()=>{
 await new Promise(resolve=>proxy.listen(18199,'127.0.0.1',resolve));
 await fs.mkdir('output/playwright/loading-recovery',{recursive:true});
 const browser=await chromium.launch({channel:'chrome',headless:true});
 try{
  for(const width of [390,820,1440]){
   const context=await browser.newContext({viewport:{width,height:950}});
   await context.addInitScript(()=>sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1'));
   const page=await context.newPage();const errors=[];
   let gotFeedback;
   const feedback=new Promise(resolve=>gotFeedback=resolve);
   page.on('console',message=>{if(message.text().startsWith('UI_FEEDBACK '))gotFeedback(JSON.parse(message.text().slice(12)))});
   page.on('pageerror',error=>errors.push(error.message));
   page.on('console',message=>{if(message.type()==='error' && /Content Security|Refused|error-page/.test(message.text()))console.log('UI_CSP',message.text().slice(0,350))});
   // Prevent analytics or customer writes in the application being audited.
   await page.route('**/*',route=>route.request().method()==='POST'
    ?route.fulfill({status:204,body:''}):route.continue());
   let response=await page.goto(base+'/index.php?r=404',{waitUntil:'load'});
   assert.equal(response.status(),404);
   await page.locator('.ss-error__syna').evaluate(image=>image.decode());
   assert.equal(await page.locator('h1').textContent(),'Hình như mình đi lạc rồi.');
   assert.equal(await page.locator('.ss-error__button').count(),2);
   assert.equal(await page.locator('[data-ss-loader]').count(),0);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
   await page.screenshot({path:'output/playwright/loading-recovery/404-'+width+'.png',fullPage:true});
   results.push({width,check:'404 has SYNA and real recovery links',result:'PASS'});
   await page.locator('.ss-error__button--quiet').click();
   await page.locator('#catalogResults').waitFor({timeout:60000});
   await page.waitForLoadState('load');
   await page.waitForFunction(()=>!!navigator.serviceWorker?.controller);
   await page.evaluate(async()=>{await navigator.serviceWorker.ready});
   // A real pending navigation, with only the test transport delayed.
   await page.evaluate(()=>{const a=document.createElement('a');a.href='index.php?r=404&slow=1';a.textContent='Mở trang kiểm tra';a.id='pending-test';document.querySelector('main').prepend(a)});
   const cdp=await context.newCDPSession(page);
   await page.evaluate(()=>{
    const root=document.querySelector('[data-ss-loader]');
    new MutationObserver(()=>{
     if(root.hidden)return;
     const r=root.getBoundingClientRect();console.log('UI_FEEDBACK '+JSON.stringify({height:r.height,width:r.width,catalogVisible:!!document.querySelector('#catalogResults')}));
    }).observe(root,{attributes:true,attributeFilter:['hidden','class']});
   });
   const nav=page.waitForNavigation({waitUntil:'domcontentloaded'});nav.catch(()=>{});
   await page.evaluate(()=>document.querySelector('#pending-test').click());
   const rectangle=await Promise.race([feedback,new Promise((_,reject)=>setTimeout(()=>reject(Error('Navigation feedback missing')),5000))]);
   assert.ok(rectangle.height>=900 && rectangle.width===width);
   assert.ok(rectangle.catalogVisible);
   await page.waitForTimeout(200);
   const screenshot=await cdp.send('Page.captureScreenshot',{format:'png'});
   await fs.writeFile('output/playwright/loading-recovery/navigation-'+width+'.png',Buffer.from(screenshot.data,'base64'));
   await nav;
   results.push({width,check:'navigation uses fullscreen SYNA with skeleton while request is pending',result:'PASS',loaderHeight:rectangle.height});
   await context.setOffline(true);
   response=await page.goto(base+'/index.php?r=tatca&cap2=offline-audit',{waitUntil:'load'});
   assert.equal(response.status(),503);
   await page.locator('[data-ss-error="offline"]').waitFor();
   await page.locator('.ss-error__syna').evaluate(image=>image.decode());
   assert.equal(await page.locator('[data-ss-loader]').count(),0);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
   await page.screenshot({path:'output/playwright/loading-recovery/offline-'+width+'.png',fullPage:true});
   await page.locator('[data-error-primary]').click();
   await page.waitForFunction(()=>document.querySelector('[data-error-status]').textContent.includes('vẫn chưa kết nối'));
   results.push({width,check:'offline has cached CSS/mascot and no endless loader',result:'PASS'});
   await context.setOffline(false);
   await page.locator('[data-error-primary]').click();
   await page.locator('#catalogResults').waitFor({timeout:60000});
   assert.equal(await page.locator('[data-ss-error]').count(),0);
   results.push({width,check:'reconnection and retry restore the application',result:'PASS'});
   // Private pages get recovery HTML on loss of network, never shared cart HTML.
   await context.setOffline(true);
   await page.goto(base+'/index.php?r=giohang',{waitUntil:'load'});
   await page.locator('[data-ss-error="offline"]').waitFor();
   results.push({width,check:'offline recovery also covers cart navigation safely',result:'PASS'});
   assert.deepEqual(errors,[]);
   console.log(results.filter(row=>row.width===width));
   await context.close();
  }
 }catch(error){
  const page=browser.contexts().at(-1)?.pages().at(-1);
  if(page){console.log('UI_FAILURE',await page.evaluate(()=>({url:location.href,h1:document.querySelector('h1')?.textContent,loader:document.querySelector('[data-ss-loader]')?.className})).catch(()=>({})));await page.screenshot({path:'output/playwright/loading-recovery/failure.png'}).catch(()=>{});}
  throw error;
 }finally{
  await browser.close();proxy.closeAllConnections();proxy.close();
  await fs.writeFile('output/playwright/loading-recovery/results.json',JSON.stringify(results,null,2));
 }
})().catch(error=>{console.error(error);process.exitCode=1;proxy.closeAllConnections();proxy.close()});
