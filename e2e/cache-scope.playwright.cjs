const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const base='http://127.0.0.1:18195';
(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true});const results=[];
 try{
  const context=await browser.newContext();
  await context.addInitScript(()=>{
   sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');
   Object.defineProperty(navigator,'connection',{value:{saveData:true}});
  });
  const first=await context.newPage();
  await first.goto(base+'/index.php?r=tatca',{waitUntil:'load'});
  await first.waitForFunction(()=>!!navigator.serviceWorker.controller);
  const product=base+'/index.php?r=chitiet&id=6376';
  await first.goto(product,{waitUntil:'domcontentloaded'});await first.waitForTimeout(250);
  await first.goto(base+'/index.php?r=tatca',{waitUntil:'domcontentloaded'});
  const cached=await first.goto(product,{waitUntil:'domcontentloaded'});
  assert.equal(cached.headers()['x-ss-from-cache'],'1');
  const second=await context.newPage();
  const separate=await second.goto(product,{waitUntil:'domcontentloaded'});
  assert.equal(separate.headers()['x-ss-from-cache'],undefined);
  results.push({check:'guest HTML stays within its tab',result:'PASS'});
  await first.evaluate(async()=>{
   // Unknown dev URL returns 404. No cart, auth or product data is written.
   await fetch('/cache-scope-clear',{method:'POST'});
  });
  const cleared=await first.goto(product,{waitUntil:'domcontentloaded'});
  assert.equal(cleared.headers()['x-ss-from-cache'],undefined);
  results.push({check:'POST clears old browser snapshots',result:'PASS'});
  for(const route of ['giohang','goiy']){
   for(let i=0;i<2;i++){
    const response=await first.goto(base+'/index.php?r='+route,{waitUntil:'domcontentloaded'});
    assert.equal(response.headers()['x-ss-from-cache'],undefined);
   }
   results.push({check:route+' never uses shared HTML cache',result:'PASS'});
  }
  console.log(results);await context.close();
 }finally{await browser.close();await fs.writeFile('output/playwright/cache-restoration/scope.json',JSON.stringify(results,null,2))}
})().catch(error=>{console.error(error);process.exitCode=1});
