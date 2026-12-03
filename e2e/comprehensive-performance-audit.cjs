// Read-only browser audit; browser cache/SW are isolated from server measurements.
const {chromium}=require('playwright');
const fs=require('node:fs/promises');
const base=process.env.PERF_BASE||'http://127.0.0.1:8080';
const label=process.env.PERF_LABEL||'baseline';
const routes=[['home','/'],['catalog','/index.php?r=tatca'],['search','/index.php?r=tatca&q=kem'],
 ['detail','/index.php?r=chitiet&id=6376'],['categories','/index.php?r=danhmuc'],
 ['login','/index.php?r=dangnhap'],['signup','/index.php?r=dangky'],
 ['cart','/index.php?r=giohang'],['routine','/index.php?r=goiy'],['account','/index.php?r=hoso']];
(async()=>{
 await fs.mkdir('output/playwright/comprehensive-performance',{recursive:true});
 const browser=await chromium.launch({channel:'chrome'});const results=[];
 try{
  for(const width of (process.env.PERF_WIDTH?[+process.env.PERF_WIDTH]:[390,820,1440])){
   for(const [name,route] of routes.filter(([name])=>!process.env.PERF_ONLY||process.env.PERF_ONLY.split(',').includes(name))){
    const context=await browser.newContext({viewport:{width,height:950},serviceWorkers:'block'});
    await context.addInitScript(()=>{
     sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');
     window.audit={lcp:null,cls:0,interaction:null};
     for(const [type,accept] of [['largest-contentful-paint',e=>audit.lcp=e.startTime],
      ['layout-shift',e=>{if(!e.hadRecentInput)audit.cls+=e.value}],
      ['event',e=>{if(e.interactionId)audit.interaction=Math.max(audit.interaction||0,e.duration)}]]){
      try{new PerformanceObserver(list=>list.getEntries().forEach(accept)).observe({type,buffered:true,durationThreshold:16})}catch{}
     }
    });
    const page=await context.newPage();const errors=[],requests=[];
    page.on('pageerror',e=>errors.push(e.message));
    page.on('request',r=>{if(r.resourceType()==='fetch'||r.resourceType()==='xhr')requests.push(new URL(r.url()).pathname+'?r='+(new URL(r.url()).searchParams.get('r')||''))});
    await page.route('**/*',r=>r.request().method()==='POST'?r.fulfill({status:204,body:''}):r.continue());
    const start=Date.now();
    try{
     const response=await page.goto(base+route,{waitUntil:'domcontentloaded',timeout:60000});
     const domReadyMs=Date.now()-start;
     await page.waitForTimeout(1800);
     const metrics=await page.evaluate(()=>{
      const n=performance.getEntriesByType('navigation')[0];
      return {...audit,ttfb:n.responseStart,fcp:performance.getEntriesByName('first-contentful-paint')[0]?.startTime??null,
       dom:n.domContentLoadedEventEnd,htmlBytes:document.documentElement.outerHTML.length,
       resources:performance.getEntriesByType('resource').map(r=>({path:new URL(r.name).pathname,ms:r.duration,bytes:r.transferSize})),
       content:!!document.querySelector('main,form,.detail-title'),loaderVisible:!!document.querySelector('[data-ss-loader]:not([hidden])')};
     });
     const row={name,width,status:response.status(),domReadyMs,...metrics,requests,errors};
     results.push(row);console.log(JSON.stringify({name,width,status:row.status,ttfb:Math.round(row.ttfb),fcp:row.fcp,lcp:row.lcp}));
    }catch(error){results.push({name,width,error:error.message});console.log(name,width,'FAIL',error.message.slice(0,120));}
    finally{await context.close();}
   }
  }
 }finally{await browser.close();await fs.writeFile('output/playwright/comprehensive-performance/'+label+'.json',JSON.stringify(results,null,2));}
})().catch(error=>{console.error(error);process.exitCode=1});
