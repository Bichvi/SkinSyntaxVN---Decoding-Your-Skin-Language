// Paired legacy/progressive execution on the same code, machine, dataset and cache protocol.
const {chromium}=require('playwright'),fs=require('node:fs/promises'),assert=require('node:assert/strict');
const base='http://127.0.0.1:18206',backend=process.env.HOME_BENCH_BACKEND||'local',reps=+(process.env.HOME_BENCH_REPS||3);
const batch='pair-'+Date.now().toString(36),results=[];
const label=process.env.HOME_BENCH_LABEL||'';if(!/^[a-z0-9-]*$/.test(label))throw Error('Invalid benchmark label');
const output='output/playwright/home-pipeline/paired-'+backend+(label?'-'+label:'')+'.json';
let memberState;
(async()=>{
 const browser=await chromium.launch({channel:'chrome'});
 try{
  for(const role of (process.env.HOME_BENCH_ROLE?[process.env.HOME_BENCH_ROLE]:backend==='atlas'?['guest']:['guest','member']))for(let trial=0;trial<reps;trial++){
   for(const variant of (trial%2?['progressive','legacy']:['legacy','progressive'])){
    const context=await browser.newContext({viewport:{width:1440,height:950},serviceWorkers:'block',...(role==='member'&&memberState?{storageState:memberState}:{})});
    const caseId=batch+'-'+backend+'-'+role+'-'+trial+'-'+variant;
    const headers={'X-Home-Audit-Case':caseId,...(backend==='atlas'?{'X-Home-Audit-Backend':'atlas'}:{})};
    await context.setExtraHTTPHeaders(headers);
    await context.addInitScript(()=>{
     sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');window.hp={lcp:0,longTasks:0,primary:0,secondary:0};
     new PerformanceObserver(l=>l.getEntries().forEach(e=>hp.lcp=e.startTime)).observe({type:'largest-contentful-paint',buffered:true});
     new PerformanceObserver(l=>l.getEntries().forEach(e=>hp.longTasks+=e.duration)).observe({type:'longtask',buffered:true});
     const obs=new MutationObserver(()=>{if(!hp.primary&&document.querySelector('.product-card')){hp.primary=performance.now();obs.disconnect()}});obs.observe(document,{childList:true,subtree:true});
     document.addEventListener('home-secondary:ready',()=>{if(!hp.secondary)hp.secondary=performance.now()});
    });
    // The local workbench router blocks analytics. Avoid browser interception:
    // it disables browser HTTP cache and can suspend canceled old-page fetches.
    const page=await context.newPage();
    if(role==='member'&&!memberState){
     // Login outside the measured cache namespace; retain auth but clear HTTP cache.
     await context.setExtraHTTPHeaders({'X-Home-Audit-Case':'login-prime'});
     await page.goto(base+'/index.php?auth=login',{waitUntil:'load'});const form=page.locator('form[action*="xulydangnhap"]').first();
     await form.locator('[name=email]').fill('home.pipeline@profile.skinsyntax.test');await form.locator('[name=mat_khau]').fill('LocalPipeline#2026');
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[type=submit]').click()]);
     assert.notEqual(await page.locator('meta[name="ss-auth-tag"]').getAttribute('content'),'guest','Real fixture login must succeed; URL='+page.url());
     memberState=await context.storageState();
     await context.setExtraHTTPHeaders(headers);
    }
    const cdp=await context.newCDPSession(page);await cdp.send('Network.enable');await cdp.send('Network.clearBrowserCache');
    const report=async route=>{for(let i=0;i<30;i++){const r=await context.request.get(base+'/__audit_report__?case='+caseId+'&route='+route);const x=r.ok()?await r.json():{};if(x.phase==='final')return x;await page.waitForTimeout(100)}throw Error('Final trace missing: '+route)};
    for(const state of ['cold','warm']){
     const waterfall=[],inFlight=new Map(),errors=[];let documentStart;let secondaryReply,graphReply;
     const onRequest=event=>{
      const u=new URL(event.request.url);if(event.type==='Document'&&documentStart==null)documentStart=event.timestamp;
      if(['Fetch','XHR'].includes(event.type)&&u.origin===base)inFlight.set(event.requestId,u.pathname+u.search);
      waterfall.push({id:event.requestId,kind:event.type,host:u.hostname,path:u.pathname,route:u.searchParams.get('r'),queryKeys:[...u.searchParams.keys()],start_ms:documentStart==null?0:(event.timestamp-documentStart)*1000});
     };
     const onResponse=event=>{const row=waterfall.find(r=>r.id===event.requestId);if(row){row.status=event.response.status;row.wait_ms=event.response.timing?event.response.timing.receiveHeadersEnd-event.response.timing.sendEnd:null}};
     const onFinish=event=>{inFlight.delete(event.requestId);const row=waterfall.find(r=>r.id===event.requestId);if(row){row.end_ms=(event.timestamp-documentStart)*1000;row.bytes=event.encodedDataLength}};
     const onFail=event=>{inFlight.delete(event.requestId);const row=waterfall.find(r=>r.id===event.requestId);if(row){row.failed=event.errorText;row.end_ms=(event.timestamp-documentStart)*1000}};
     const onPageResponse=r=>{const p=new URL(r.url()).searchParams;if(p.get('home_sections_fragment')==='1')secondaryReply=r;if(p.get('home_graph_fragment')==='1')graphReply=r};
     const onError=e=>errors.push(e.message);
     cdp.on('Network.requestWillBeSent',onRequest);cdp.on('Network.responseReceived',onResponse);cdp.on('Network.loadingFinished',onFinish);cdp.on('Network.loadingFailed',onFail);
     page.on('response',onPageResponse);page.on('pageerror',onError);
     const start=Date.now();const response=await page.goto(base+'/'+(variant==='legacy'?'?home_sections_eager=1':''),{waitUntil:'domcontentloaded',timeout:90000});const domMs=Date.now()-start;
     assert.equal(response.status(),200);await page.waitForTimeout(1800);
     assert.equal((await page.locator('meta[name="ss-auth-tag"]').getAttribute('content'))!=='guest',role==='member','Measured identity matches cohort');
     const metrics=await page.evaluate(()=>{const n=performance.getEntriesByType('navigation')[0];return {...hp,ttfb:n.responseStart,fcp:performance.getEntriesByName('first-contentful-paint')[0]?.startTime,dom:n.domContentLoadedEventEnd,htmlBytes:document.documentElement.outerHTML.length,loader:!!document.querySelector('[data-ss-loader]:not([hidden])'),resources:performance.getEntriesByType('resource').map(r=>({host:new URL(r.name).hostname,path:new URL(r.name).pathname,start_ms:r.startTime,ms:r.duration,bytes:r.transferSize}))}});
     const server=await report('home');const auxiliary={};
     if(variant==='progressive'){
      await page.locator('[data-home-secondary="for-you"]').scrollIntoViewIfNeeded();
      const deadline=Date.now()+60000;while(!secondaryReply&&Date.now()<deadline)await page.waitForTimeout(100);
      assert.ok(secondaryReply,'Secondary request really ran');assert.equal(secondaryReply.status(),200);await secondaryReply.finished();auxiliary.secondary=await report('home_sections');
     }
     await page.locator('[data-home-graph-slot="concern"]').scrollIntoViewIfNeeded();
     const graphDeadline=Date.now()+30000;while(!graphReply&&Date.now()<graphDeadline)await page.waitForTimeout(100);
     assert.ok(graphReply,'Optional graph request really ran');assert.equal(graphReply.status(),200);await graphReply.finished();
     await page.waitForFunction(()=>!document.querySelector('[data-home-graph-placeholder]'),{timeout:30000});auxiliary.graph=await report('home_graph');
     const settle=Date.now()+20000;while(inFlight.size&&Date.now()<settle)await page.waitForTimeout(100);
     if(inFlight.size)await fs.writeFile('output/playwright/home-pipeline/pending-debug.json',JSON.stringify({caseId,pending:[...inFlight],waterfall},null,2));
     assert.equal(inFlight.size,0,'Unfinished APIs: '+[...inFlight.values()]);assert.deepEqual(errors,[]);assert.equal(metrics.loader,false);
     results.push({backend,role,variant,trial,state,caseId,status:response.status(),domMs,...metrics,server,auxiliary,waterfall,errors});
     await fs.writeFile(output,JSON.stringify(results,null,2));
     console.log({backend,role,variant,trial,state,ttfb:Math.round(metrics.ttfb),primary:Math.round(metrics.primary),dom:Math.round(metrics.dom),server:server.response_ms,mongo:server.mongo_count,secondary:auxiliary.secondary?.response_ms});
     cdp.off('Network.requestWillBeSent',onRequest);cdp.off('Network.responseReceived',onResponse);cdp.off('Network.loadingFinished',onFinish);cdp.off('Network.loadingFailed',onFail);
     page.off('response',onPageResponse);page.off('pageerror',onError);
    }
    await cdp.detach();await context.close();
   }
  }
 }finally{await browser.close();await fs.writeFile(output,JSON.stringify(results,null,2))}
})().catch(error=>{console.error(error.name+': '+error.message.split('\n')[0]);process.exitCode=1});
