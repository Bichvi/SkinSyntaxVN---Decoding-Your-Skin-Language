// Only the new icon stylesheet differs. Real local PHP pages and original assets.
const {chromium}=require('playwright'),http=require('node:http'),fs=require('node:fs/promises'),assert=require('node:assert/strict');
const base='http://127.0.0.1:18213',rows=[],glyphs=[];let variant='before';
const server=http.createServer((req,res)=>{
 if(req.method!=='GET'){res.writeHead(204);return res.end()}
 const port=req.url.startsWith('/assets/')?8080:18195;
 const upstream=http.get({hostname:'127.0.0.1',port,path:req.url,headers:{...req.headers,host:'127.0.0.1:'+port,purpose:'prefetch'}},reply=>{
  if(!String(reply.headers['content-type']).includes('text/html')){res.writeHead(reply.statusCode,reply.headers);return reply.pipe(res)}
  const parts=[];reply.on('data',x=>parts.push(x));reply.on('end',()=>{
   let html=Buffer.concat(parts).toString();if(variant==='before')html=html.replace(/<link\b[^>]*href="[^"]*storefront-icons\.css[^"]*"[^>]*>/g,'');
   const headers={...reply.headers};delete headers['content-length'];res.writeHead(reply.statusCode,headers).end(html);
  });
 });upstream.on('error',()=>res.writeHead(502).end());
});
(async()=>{
 await new Promise(r=>server.listen(18213,'127.0.0.1',r));const browser=await chromium.launch({channel:'chrome'});
 const manifest=JSON.parse(await fs.readFile('frontend/public/assets/fonts/icons/manifest.json','utf8'));
 try{
  // Balanced five-round cold HTTP-cache samples; application Redis stays warm.
  for(let round=0;round<5;round++)for(const width of [390,820,1440])for(const v of (round%2?['after','before']:['before','after'])){
   variant=v;const context=await browser.newContext({viewport:{width,height:950},serviceWorkers:'block'}),page=await context.newPage();
   await context.addInitScript(()=>{sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');window.probe={fcp:0};new PerformanceObserver(l=>{for(const e of l.getEntries())if(e.name==='first-contentful-paint')probe.fcp=e.startTime}).observe({type:'paint',buffered:true})});
   const cdp=await context.newCDPSession(page);await cdp.send('Network.enable');await cdp.send('Network.emulateNetworkConditions',{offline:false,latency:150,downloadThroughput:200000,uploadThroughput:93750});
   const response=await page.goto(base+'/index.php?r=goiy',{waitUntil:'domcontentloaded',timeout:90000});assert.equal(response.status(),200);
   await page.evaluate(()=>document.fonts.ready);const data=await page.evaluate(()=>{const n=performance.getEntriesByType('navigation')[0];return {ttfb:n.responseStart,dom:n.domContentLoadedEventEnd,fcp:probe.fcp,fontsReady:performance.now(),fonts:performance.getEntriesByType('resource').filter(r=>/\.woff2(?:\?|$)/.test(r.name)).map(r=>({path:new URL(r.name).pathname,bytes:r.transferSize,ms:r.duration})),overflow:document.documentElement.scrollWidth>innerWidth+2}});
   assert.equal(data.overflow,false);assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);
   const iconBytes=data.fonts.filter(x=>/icons|fa-(solid|regular|brands)/.test(x.path)).reduce((n,x)=>n+x.bytes,0);rows.push({round,width,variant:v,network:'slow4g',httpCache:'cold',applicationCache:'warm',...data,iconBytes});console.log({round,width,variant:v,dom:Math.round(data.dom),fontsReady:Math.round(data.fontsReady),iconBytes});
   if(round===0)await page.screenshot({path:`output/playwright/goiy-performance/icons-${v}-${width}.png`});await context.close();
  }
  // Exact canvas raster equality of all subset glyphs, plus a dynamic rare icon
  // absent from each subset. Run after timing so the fallback cannot skew bytes.
  for(const v of ['before','after']){
   variant=v;const context=await browser.newContext({viewport:{width:1440,height:950},serviceWorkers:'block'}),page=await context.newPage();await page.goto(base+'/index.php?r=tatca',{waitUntil:'domcontentloaded'});
   const hashes=await page.evaluate(async manifest=>{
    const result=[];
    for(const m of manifest)for(const kind of ['subset','fallback']){
     const points=kind==='subset'?m.codepoints:[m.fallback_probe];const text=String.fromCodePoint(...points),font=`${m.weight} 48px '${m.family}'`;
     await document.fonts.load(font,text);const canvas=document.createElement('canvas');canvas.width=1024;canvas.height=Math.ceil(points.length/16)*64;const ctx=canvas.getContext('2d');ctx.font=font;ctx.fillStyle='#134832';points.forEach((p,i)=>ctx.fillText(String.fromCodePoint(p),(i%16)*64,Math.floor(i/16)*64+52));
     const bytes=ctx.getImageData(0,0,canvas.width,canvas.height).data;const digest=[...new Uint8Array(await crypto.subtle.digest('SHA-256',bytes))].map(x=>x.toString(16).padStart(2,'0')).join('');result.push({family:m.family,weight:m.weight,kind,count:points.length,hash:digest});
    }return result;
   },manifest);glyphs.push({variant:v,hashes});await context.close();
  }
  assert.deepEqual(glyphs[0].hashes,glyphs[1].hashes,'all icons retain identical raster, including original-font fallback');
 }finally{await browser.close();server.closeAllConnections();server.close();await fs.writeFile('output/playwright/goiy-performance/final-icons-ab.json',JSON.stringify({rows,glyphs},null,2))}
})().catch(e=>{console.error(e.stack);process.exitCode=1;server.closeAllConnections();server.close()});
