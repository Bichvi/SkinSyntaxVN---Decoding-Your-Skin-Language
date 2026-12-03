// Native worker + real homepage PHP from the existing local catalog fixture.
const {chromium}=require('playwright'),http=require('node:http'),assert=require('node:assert/strict'),fs=require('node:fs/promises');
const base='http://127.0.0.1:18207',rows=[],requests=[],role=process.env.HOME_PREFETCH_ROLE||'guest';
const server=http.createServer((req,res)=>{
 if(req.method!=='GET' && !(role==='member' && new URL(req.url,base).searchParams.get('r')==='xulydangnhap')){res.writeHead(204);return res.end()}
 const url=new URL(req.url,base);if(url.searchParams.get('r')==='chitiet')requests.push(url.searchParams.get('id'));
 const headers={...req.headers,host:'127.0.0.1:18195'};
 if(url.searchParams.get('r')==='chitiet')headers.purpose='prefetch';
 const upstream=http.request({hostname:'127.0.0.1',port:18195,path:req.url,method:req.method,headers},reply=>{res.writeHead(reply.statusCode,reply.headers);reply.pipe(res)});req.pipe(upstream);
 upstream.on('error',()=>{res.writeHead(502);res.end()});
});
(async()=>{await new Promise(r=>server.listen(18207,'127.0.0.1',r));const browser=await chromium.launch({channel:'chrome'});
try{for(const width of [390,820,1440]){
 const context=await browser.newContext({viewport:{width,height:950}}),page=await context.newPage();
 await context.addInitScript(()=>{sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');Object.defineProperty(navigator,'connection',{configurable:true,value:{effectiveType:'4g',downlink:10,rtt:0}})});
 if(role==='member'){
  await page.goto(base+'/index.php?auth=login',{waitUntil:'domcontentloaded'});
  const form=page.locator('form[action*="xulydangnhap"]').first();await form.locator('[name=email]').fill('goiy.member@profile.skinsyntax.test');await form.locator('[name=mat_khau]').fill('LocalGoiy#2026Fixture');
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[type=submit]').click()]);
  assert.notEqual(await page.locator('meta[name="ss-auth-tag"]').getAttribute('content'),'guest');
 }
 await page.goto(base+'/',{waitUntil:'domcontentloaded'});await page.waitForFunction(()=>!!navigator.serviceWorker.controller&&!!window.SkinSyntaxProductPrefetch);
 const card=page.locator('[data-home-secondary="for-you"] .product-card').first(),link=card.locator('a.name');await card.waitFor();
 let id=new URL(await link.getAttribute('href'),base).searchParams.get('id');const count=()=>requests.filter(x=>x===id).length;let before=count();
 await card.hover();await page.waitForTimeout(350);await page.mouse.move(1,1);await page.waitForTimeout(2300);assert.equal(count(),before);
 id=new URL(await link.getAttribute('href'),base).searchParams.get('id');before=count();
 await card.hover();await page.waitForFunction(()=>document.querySelector('[data-home-secondary="for-you"] .product-card')?.dataset.previewReady==='1',{timeout:30000});
 assert.equal(count()-before,1);const start=Date.now();
 const [response]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),link.click()]);await page.locator('.detail-title').waitFor();
 assert.equal(await page.locator('meta[name="ss-product-id"]').getAttribute('content'),id);assert.equal(response.headers()['x-ss-from-prefetch'],'1');assert.equal(count()-before,1);
 assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
 const ready=Date.now()-start;const home=await page.goto(base+'/',{waitUntil:'domcontentloaded'});
 // The first ever document predates worker activation. Its first return can
 // need a network navigation; that controlled navigation must then be cached.
 const firstReturnCached=home.headers()['x-ss-from-cache']==='1';
 await page.goto(base+'/index.php?r=chitiet&id='+id,{waitUntil:'domcontentloaded'});
 const secondHome=await page.goto(base+'/',{waitUntil:'domcontentloaded'});assert.equal(secondHome.headers()['x-ss-from-cache'],'1');
 assert.ok(await page.locator('[data-home-secondary="for-you"] .product-card').count());
 const row={width,role,result:'PASS',checks:['short hover cancels','homepage hover prefetches once through hydration','click consumes exact prefetched SKU','controlled home snapshot returns after detail'],firstReturnCached,detailReadyMs:ready};rows.push(row);console.log(row);
 await context.close();
}}finally{await browser.close();server.closeAllConnections();server.close();await fs.writeFile('output/playwright/home-pipeline/native-prefetch'+(role==='member'?'-member':'')+'.json',JSON.stringify(rows,null,2))}
})().catch(e=>{console.error(e.stack);process.exitCode=1;server.closeAllConnections();server.close()});
