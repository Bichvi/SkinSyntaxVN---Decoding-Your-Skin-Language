// Real browser regression without DB: delay navigation and the streamed widget's trailing CSS.
const {chromium}=require('playwright');
const assert=require('node:assert/strict'),http=require('node:http'),fs=require('node:fs/promises');
const path=require('node:path');
(async()=>{
 const out=process.env.FLASH_OUTPUT||'output/playwright/product-navigation-flash';
 await fs.mkdir(out,{recursive:true});
 const source=await fs.readFile('frontend/views/components/ai_chat_widget.php','utf8');
 const start=source.indexOf('<?php if ($pdo !== null): ?>')+'<?php if ($pdo !== null): ?>'.length;
 const prefix=source.slice(start,source.indexOf('<section class="ai-chat-widget__panel"',start)).replace(/<\?[\s\S]*?\?>/g,'');
 const styleStart=source.indexOf('  <style>',source.indexOf('<section class="ai-chat-widget__panel"'));
 const fullStyle=source.slice(styleStart,source.indexOf('  </style>',styleStart)+10);
 const loader=(await fs.readFile('frontend/public/assets/loading/syna.html','utf8')).replace('__SS_HIDDEN__','hidden').replace('__SS_MODE__','ss-loading--global').replace(/__SS_[A-Z_]+__/g,'');
 const server=http.createServer(async(req,res)=>{
  const url=new URL(req.url,'http://fixture.test');
  if(url.pathname.startsWith('/assets/')){
   const file=path.resolve('frontend/public','.'+url.pathname);
   if(!file.startsWith(path.resolve('frontend/public')+path.sep)){res.writeHead(404);return res.end();}
   try{const bytes=await fs.readFile(file);res.setHeader('Content-Type',file.endsWith('.js')?'text/javascript':file.endsWith('.css')?'text/css':'image/png');return res.end(bytes);}catch{res.writeHead(404);return res.end();}
  }
  res.setHeader('Content-Type','text/html; charset=utf-8');
  if(url.pathname==='/widget'){
   res.write('<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>*{box-sizing:border-box}</style></head><body><main>Product content is already visible</main>'+prefix);
   return setTimeout(()=>res.end('</div>'+fullStyle+'</body></html>'),1600);
  }
  const body='<!doctype html><html><head><link rel="stylesheet" href="/assets/css/loading-ui.css"></head><body>'+loader+'<main><a id="product" href="/index.php?r=chitiet&id=18">Prepared product</a><a id="other" href="/index.php?r=goiy">Other page</a></main><script src="/assets/js/loading-ui.js" data-ss-assets="/assets" defer></script></body></html>';
  if(url.searchParams.get('r') && url.searchParams.get('r')!=='home')return setTimeout(()=>res.end(body),1100);
  res.end(body);
 });
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
 const base='http://127.0.0.1:'+server.address().port;
 const browser=await chromium.launch({channel:'chrome'}),results=[];
 try{
  for(const width of (process.env.FLASH_WIDTH?[Number(process.env.FLASH_WIDTH)]:[1440,390])){
   const context=await browser.newContext({viewport:{width,height:900},serviceWorkers:'block'});
   const page=await context.newPage();
   await page.goto(base+'/widget',{waitUntil:'commit'});
   await page.locator('.ai-chat-widget__trigger img').waitFor({state:'visible'});
   await page.waitForTimeout(200);
   const early=await page.locator('.ai-chat-widget__trigger img').evaluate(e=>({width:e.getBoundingClientRect().width,height:e.getBoundingClientRect().height}));
   await page.screenshot({path:path.join(out,'widget-early-'+width+'.png')});
   await page.waitForLoadState('load');
   const late=await page.locator('.ai-chat-widget__trigger img').evaluate(e=>({width:e.getBoundingClientRect().width,height:e.getBoundingClientRect().height}));
   results.push({case:'streamed-chatbot',width,early,late,pass:early.width<=36 && early.height<=36 && early.width===late.width && early.height===late.height});
   for(const fallback of [false,true]){
    if(fallback)await page.addInitScript(()=>Object.defineProperty(window,'navigation',{value:undefined,configurable:true}));
    await page.goto(base+'/index.php?r=home');
    assert.equal(await page.evaluate(()=>!window.navigation),fallback,'Fallback really disables the Navigation API');
    assert.equal(await page.evaluate(()=>!!window.SkinSyntaxLoading),true,'Shared loading script is running');
    const clickStart=Date.now();await page.evaluate(()=>{
     sessionStorage.removeItem('navigation-covered');const root=document.querySelector('[data-ss-loader]');
     new MutationObserver(()=>{if(!root.hidden)sessionStorage.setItem('navigation-covered','1');}).observe(root,{attributes:true,attributeFilter:['hidden']});
     document.getElementById('product').click();
    });
    await page.waitForURL('**/index.php?r=chitiet&id=18');
    const productCovered=await page.evaluate(()=>sessionStorage.getItem('navigation-covered')==='1');
    results.push({case:'product-navigation',width,fallback,covered:productCovered,elapsed:Date.now()-clickStart,pass:!productCovered});
    await page.goto(base+'/index.php?r=home');
    await page.evaluate(()=>{
     sessionStorage.removeItem('navigation-covered');const root=document.querySelector('[data-ss-loader]');
     new MutationObserver(()=>{if(!root.hidden)sessionStorage.setItem('navigation-covered','1');}).observe(root,{attributes:true,attributeFilter:['hidden']});
     document.getElementById('other').click();
    });
    await page.waitForURL('**/index.php?r=goiy');
    const otherCovered=await page.evaluate(()=>sessionStorage.getItem('navigation-covered')==='1');
    results.push({case:'other-navigation',width,fallback,covered:otherCovered,pass:otherCovered});
   }
   await context.close();
  }
  console.log(JSON.stringify(results,null,2));
  await fs.writeFile(path.join(out,'results.json'),JSON.stringify(results,null,2));
  assert.ok(results.every(r=>r.pass),'First paint and navigation feedback regressions');
 }finally{await browser.close();await new Promise(resolve=>server.close(resolve));}
})().catch(e=>{console.error(e);process.exitCode=1;});
