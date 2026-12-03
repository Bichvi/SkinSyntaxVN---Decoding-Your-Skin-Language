const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
(async()=>{
 const browser=await chromium.launch({channel:'chrome'});
 const results=[];
 try {
  for(const width of [390,820,1440]) for(const slow of [false,true]){
   const context=await browser.newContext({viewport:{width,height:900},serviceWorkers:'block'});
   const page=await context.newPage();
   if(slow){
    const cdp=await context.newCDPSession(page);
    await cdp.send('Network.enable');
    await cdp.send('Network.emulateNetworkConditions',{offline:false,latency:150,downloadThroughput:200000,uploadThroughput:93750});
   }
   const images=[];
   page.on('request',r=>{if(r.url().includes('syna-running'))images.push(r.url())});
   const start=Date.now();
   await page.goto((process.env.PERF_BASE||'http://127.0.0.1:8080')+'/index.php?r=tatca',{waitUntil:'domcontentloaded',timeout:60000});
   await page.waitForFunction(()=>!!window.SkinSyntaxLoading);
   const readyMs=Date.now()-start;
   assert.equal(images.length,0,'No mascot download during normal initial rendering');
   let delay=30, status=200, hang=false;
   await page.route('**/perf-test',async route=>{
    if(hang) return;
    await new Promise(resolve=>setTimeout(resolve,delay));
    await route.fulfill({status,contentType:'application/json',body:'{"ok":true}'});
   });
   for(const kind of ['fast','slow','error','timeout']){
    delay=kind==='fast'?30:800;
    status=kind==='error'?503:200;
    hang=kind==='timeout';
    const result=await page.evaluate(async ({kind})=>{
     const target=document.querySelector('#catalogResults');
     const start=performance.now();
     let onset;
     const nativeFetch=window.fetch;
     window.fetch=(...args)=>{
      const address=new URL(args[0] instanceof Request?args[0].url:args[0],location.href);
      if(address.pathname==='/perf-test' && onset===undefined)onset=performance.now()-start;
      return nativeFetch(...args);
     };
     const work=SkinSyntaxLoading.request('/perf-test',{},{
      target,type:'json',timeout:kind==='timeout'?400:5000,retry:()=>{}
     }).then(()=>true,()=>false);
     const initialBusy=!!target.querySelector('.ss-region-feedback');
     await new Promise(resolve=>setTimeout(resolve,150));
     const early=!!target.querySelector('.ss-region-feedback');
     if(kind==='slow') await new Promise(resolve=>setTimeout(resolve,180));
     const shown=!!target.querySelector('.ss-region-feedback');
     const ok=await work;
     window.fetch=nativeFetch;
     return {kind,onset,initialBusy,early,shown,ok,elapsed:performance.now()-start,
      busy:target.getAttribute('aria-busy'),global:!document.querySelector('[data-ss-loader]').hidden,
      error:!!target.querySelector('[role="alert"]')};
    },{kind});
    assert.ok(result.onset<80,'Fetch starts immediately');
    assert.equal(result.initialBusy,false);
    assert.equal(result.early,false);
    assert.equal(result.global,false);
    assert.equal(result.busy,'false');
    assert.equal(result.ok,kind==='fast'||kind==='slow');
    assert.equal(result.error,kind==='error'||kind==='timeout');
    if(kind==='slow')assert.ok(result.shown);
    results.push({width,network:slow?'Slow 4G':'fast',readyMs,...result,result:'PASS'});
   }
   assert.equal(images.length,0,'Local API loading never requests mascot');
   await page.evaluate(()=>{window.feedback=SkinSyntaxLoading.begin({timeout:false})});
   await page.locator('[data-ss-loader]').waitFor({state:'visible'});
   await page.locator('[data-ss-frame]').evaluate(img=>img.decode());
   await page.evaluate(()=>SkinSyntaxLoading.preload());
   assert.equal(new Set(images).size,6);
   const image=await page.locator('[data-ss-frame]').evaluate(img=>({width:img.naturalWidth,height:img.naturalHeight,src:img.src}));
   assert.equal(image.width,256);
   assert.ok(image.src.endsWith('.webp'));
   const animatedFrames=await page.evaluate(async()=>{
    const frames=new Set(),picture=document.querySelector('[data-ss-frame]');
    const observer=new MutationObserver(()=>frames.add(picture.dataset.ssFrameIndex));
    observer.observe(picture,{attributes:true,attributeFilter:['data-ss-frame-index']});
    await new Promise(resolve=>setTimeout(resolve,650));observer.disconnect();return frames.size;
   });
   assert.ok(animatedFrames>=4,'SYNA actually advances frames while requests remain pending');
   await page.evaluate(()=>{window.extraTasks=[SkinSyntaxLoading.begin({timeout:false}),SkinSyntaxLoading.begin({timeout:false})]});
   assert.equal(await page.locator('[data-ss-loader]').getAttribute('data-ss-pace'),'normal');
   await page.evaluate(()=>{feedback.end();extraTasks[0].end()});
   assert.equal(await page.locator('[data-ss-loader]').getAttribute('data-ss-pace'),'fast','pace follows actual pending task count');
   await page.screenshot({path:'output/playwright/performance/loader-'+width+'-'+slow+'.png'});
   await page.evaluate(()=>extraTasks[1].end());
   assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
   await page.emulateMedia({reducedMotion:'reduce'});
   assert.equal(await page.locator('.ss-loading__syna').evaluate(el=>getComputedStyle(el).animationName),'none');
   console.log(width,slow?'Slow 4G':'fast','PASS');
   await context.close();
  }
 }finally{
  await browser.close();
  await fs.writeFile('output/playwright/performance/loading-results.json',JSON.stringify(results,null,2));
 }
})().catch(e=>{console.error(e);process.exitCode=1});
