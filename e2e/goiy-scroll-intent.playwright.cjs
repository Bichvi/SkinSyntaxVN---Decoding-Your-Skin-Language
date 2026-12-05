// Real recommendation client, synthetic routine; no API/model/database calls.
const {chromium}=require('playwright');
const fs=require('node:fs/promises'),http=require('node:http'),assert=require('node:assert/strict');
(async()=>{
 const script=await fs.readFile('frontend/public/assets/js/goiy-recommendation.js','utf8');
 const server=http.createServer((req,res)=>{
  if(req.url==='/routine.js'){res.setHeader('Content-Type','application/javascript');return res.end(script);}
  res.setHeader('Content-Type','text/html; charset=utf-8');
  res.end(`<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0}article{height:400px}.spacer{height:1100px}.is-active{outline:2px solid green}</style>
  <main data-recommendation-root><nav><button data-layer-index="0">Step 1</button><button data-layer-index="1">Step 2</button></nav>
  <div class="spacer"></div><section data-session-panel="am"><article data-step-card data-step-key="am-1">First</article><article data-step-card data-step-key="am-2">Second</article></section><div class="spacer"></div></main>
  <script type="application/json" id="recommendation-page-data">{}</script><script src="/routine.js"></script>`);
 });
 await new Promise(r=>server.listen(0,'127.0.0.1',r));const browser=await chromium.launch({channel:'chrome'}),results=[];
 try{for(const width of [1440,390]){
  const context=await browser.newContext({viewport:{width,height:850}}),page=await context.newPage(),errors=[];
  page.on('pageerror',e=>errors.push(e.message));await page.goto('http://127.0.0.1:'+server.address().port);
  await page.locator('[data-layer-index="0"]').hover();await page.waitForTimeout(600);
  assert.equal(await page.evaluate(()=>scrollY),0,'Hovering a routine layer must not scroll the page');
  await page.locator('[data-layer-index="1"]').focus();await page.waitForTimeout(600);
  assert.equal(await page.evaluate(()=>scrollY),0,'Keyboard focus must not jump to a product');
  assert.equal(await page.locator('[data-step-key="am-2"]').evaluate(el=>el.classList.contains('is-active')),true);
  await page.keyboard.press('Enter');await page.waitForTimeout(700);
  assert.ok(await page.evaluate(()=>scrollY)>0,'Enter explicitly navigates to the selected step');
  await page.evaluate(()=>scrollTo(0,0));await page.locator('[data-layer-index="0"]').click();await page.waitForTimeout(700);
  assert.ok(await page.evaluate(()=>scrollY)>0,'Click explicitly navigates to the selected step');
  await page.evaluate(()=>scrollTo(0,0));await page.locator('[data-layer-index="1"]').focus();await page.keyboard.press('Space');await page.waitForTimeout(700);
  assert.ok(await page.evaluate(()=>scrollY)>0,'Space explicitly navigates to the selected step');
  assert.deepEqual(errors,[]);results.push({width,hoverAndFocusStationary:true,explicitNavigation:true});await context.close();
 }console.log(JSON.stringify(results));}finally{await browser.close();server.closeAllConnections();await new Promise(r=>server.close(r));}
})().catch(e=>{console.error(e);process.exitCode=1;});
