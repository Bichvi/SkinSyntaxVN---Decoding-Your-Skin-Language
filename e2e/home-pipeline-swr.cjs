// Actual homepage + worker; version markers/delay exist only in proxy responses.
const {chromium}=require('playwright'),http=require('node:http'),assert=require('node:assert/strict'),fs=require('node:fs/promises');
const base='http://127.0.0.1:18208',rows=[];let version=1,sections=0,graphs=0;
const server=http.createServer((req,res)=>{
 if(req.method!=='GET'){res.writeHead(204);return res.end()}
 const secondary=new URL(req.url,base).searchParams.get('home_sections_fragment')==='1',generation=version;
 if(secondary)sections++;
 if(new URL(req.url,base).searchParams.get('home_graph_fragment')==='1')graphs++;
 const upstream=http.get({hostname:'127.0.0.1',port:18195,path:req.url,headers:{...req.headers,host:'127.0.0.1:18195',purpose:'prefetch'}},reply=>{
  if(!secondary){res.writeHead(reply.statusCode,reply.headers);return reply.pipe(res)}
  const parts=[];reply.on('data',x=>parts.push(x));reply.on('end',()=>{
   const data=JSON.parse(Buffer.concat(parts));data.sections['for-you']+='<span hidden data-test-secondary-version="'+generation+'"></span>';
   const headers={...reply.headers};delete headers['content-length'];delete headers['content-encoding'];
   setTimeout(()=>res.writeHead(reply.statusCode,headers).end(JSON.stringify(data)),generation===2?1800:0);
  });
 });upstream.on('error',()=>{res.writeHead(502);res.end()});
});
(async()=>{await new Promise(r=>server.listen(18208,'127.0.0.1',r));const browser=await chromium.launch({channel:'chrome'});
 try{for(const width of [390,820,1440]){
  version=1;sections=0;graphs=0;const context=await browser.newContext({viewport:{width,height:950}}),page=await context.newPage();
  await context.addInitScript(()=>{sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1');window.refreshes=0;document.addEventListener('storefront:revalidated',()=>{refreshes++;window.cardPreservedOnRevalidate=document.querySelector('[data-home-secondary="for-you"] .product-card')===window.originalCard})});
  await page.goto(base+'/',{waitUntil:'domcontentloaded'});await page.waitForFunction(()=>!!navigator.serviceWorker.controller);
  await page.locator('[data-home-secondary="for-you"]').scrollIntoViewIfNeeded();await page.locator('[data-test-secondary-version="1"]').waitFor({state:'attached'});
  await page.locator('[data-home-graph-slot="concern"]').scrollIntoViewIfNeeded();await page.waitForFunction(()=>!document.querySelector('[data-home-graph-placeholder]'));
  assert.equal(graphs,1);
  assert.equal(sections,1);await page.evaluate(()=>window.originalCard=document.querySelector('[data-home-secondary="for-you"] .product-card'));
  version=2;const graph=page.waitForResponse(r=>r.url().includes('home_graph_fragment=1'));await page.evaluate(()=>window.dispatchEvent(new Event('online')));await page.waitForFunction(()=>refreshes===1);
  assert.equal(await page.evaluate(()=>cardPreservedOnRevalidate),true,'primary SWR cannot replace hydrated personalized cards by numeric index');
  await page.locator('[data-test-secondary-version="2"]').waitFor({state:'attached',timeout:30000});assert.equal(sections,2,'one refresh of secondary sections');
  assert.equal((await graph).status(),200);await(await graph).finished();assert.equal(graphs,2,'one graph refresh after the new sections settle');
  assert.equal(await page.locator('[data-ss-loader]').isVisible(),false);rows.push({width,result:'PASS',check:'native online/SWR preserves hydrated rail then refreshes secondary exactly once'});console.log(rows.at(-1));
  await context.close();
 }}finally{await browser.close();server.closeAllConnections();server.close();await fs.writeFile('output/playwright/home-pipeline/swr-tests.json',JSON.stringify(rows,null,2))}
})().catch(e=>{console.error(e.stack);process.exitCode=1;server.closeAllConnections();server.close()});
