// Controlled HTTP waterfall; same machine/catalog, fresh browser for each sample.
const {chromium}=require('playwright'),fs=require('node:fs/promises');
const base='http://127.0.0.1:18206',label=process.env.HOME_AUDIT_LABEL||'before',results=[];
(async()=>{
 await fs.mkdir('output/playwright/home-pipeline',{recursive:true});const browser=await chromium.launch({channel:'chrome'});
 try{
  for(const role of ['guest','member']){
   const context=await browser.newContext({viewport:{width:1440,height:950},serviceWorkers:'block'});
   await context.addInitScript(()=>{sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');window.hp={lcp:0,longTasks:0};new PerformanceObserver(l=>l.getEntries().forEach(e=>hp.lcp=e.startTime)).observe({type:'largest-contentful-paint',buffered:true});new PerformanceObserver(l=>l.getEntries().forEach(e=>hp.longTasks+=e.duration)).observe({type:'longtask',buffered:true})});
   await context.route('**/*',route=>{
    const r=route.request();if(new URL(r.url()).origin!==base)return route.continue();
    if(r.method()==='POST'&&!r.url().includes('xulydangnhap'))return route.fulfill({status:204,body:''});return route.continue();
   });
   let page=await context.newPage();
   if(role==='member'){
    await page.goto(base+'/index.php?auth=login',{waitUntil:'load'});
    const form=page.locator('form[action*="xulydangnhap"]').first();await form.locator('[name=email]').fill('home.pipeline@profile.skinsyntax.test');await form.locator('[name=mat_khau]').fill('LocalPipeline#2026');
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[type=submit]').click()]);
   }
   for(const state of ['cold','warm']){
    const caseId=label+'-'+role;await context.setExtraHTTPHeaders({'X-Home-Audit-Case':caseId});
    const waterfall=[],errors=[];page.on('pageerror',e=>errors.push(e.message));const cdp=await context.newCDPSession(page);await cdp.send('Network.enable');
    cdp.on('Network.responseReceived',({type,response})=>{const u=new URL(response.url);waterfall.push({type,host:u.hostname,path:u.pathname,route:u.searchParams.get('r'),status:response.status,start:response.timing?.requestTime,wait:response.timing?response.timing.receiveHeadersEnd-response.timing.sendEnd:null})});
    const started=Date.now();const reply=await page.goto(base+'/',{waitUntil:'domcontentloaded',timeout:90000});const domMs=Date.now()-started;
    await page.waitForTimeout(1800);
    const metrics=await page.evaluate(()=>{const n=performance.getEntriesByType('navigation')[0];return {...hp,ttfb:n.responseStart,fcp:performance.getEntriesByName('first-contentful-paint')[0]?.startTime,dom:n.domContentLoadedEventEnd,resources:performance.getEntriesByType('resource').map(r=>({path:new URL(r.name).pathname,start:r.startTime,ms:r.duration,bytes:r.transferSize})),primaryCards:document.querySelectorAll('.product-card').length}});
    const trace=await context.request.get(base+'/__audit_report__?case='+caseId+'&route=home').then(r=>r.json());
    const row={role,state,status:reply.status(),domMs,...metrics,server:trace,waterfall,errors};results.push(row);
    console.log({role,state,ttfb:Math.round(metrics.ttfb),domMs,server:trace.total_ms,commands:trace.mongo_count});await cdp.detach();
   }await context.close();
  }
 }finally{await browser.close();await fs.writeFile('output/playwright/home-pipeline/'+label+'-http.json',JSON.stringify(results,null,2))}
})().catch(error=>{console.error(error.name+': '+error.message.split('\n')[0]);process.exitCode=1});
