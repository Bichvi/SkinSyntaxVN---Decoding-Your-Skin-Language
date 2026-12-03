const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
(async()=>{
 const listeners={},dom={},timers=[];let fetches=0;
 const link={href:'https://store.test/index.php?r=chitiet&id=7'};
 const card={isConnected:true,dataset:{},matches:()=>false,querySelector:()=>link,contains:()=>false,closest:()=>card};
 const marker={dataset:{base:'https://store.test/index.php',prefetch:'on',privateScope:'a'.repeat(64)}};
 const worker={controller:null,addEventListener:(name,fn)=>listeners[name]=fn};
 const window={addEventListener(){}};
 const sandbox={window,URL,Map,WeakMap,Promise,Date,AbortSignal,
  location:{href:'https://store.test/'},navigator:{onLine:true,serviceWorker:worker},
  document:{hidden:false,querySelector:()=>marker,querySelectorAll:()=>[],addEventListener:(name,fn)=>dom[name]=fn},
  setTimeout:fn=>{timers.push(fn);return timers.length},clearTimeout(){},
  fetch:async()=>{fetches++;return new Response('html',{headers:{'X-SS-Prefetch-Stored':'1','X-SS-Tab-Page':marker.dataset.privateScope}})},
  DOMParser:class {parseFromString(){return {querySelector:()=>null}}}};
 vm.runInNewContext(fs.readFileSync('frontend/public/assets/js/product-prefetch.js','utf8'),sandbox);
 dom.pointerover({target:card});timers.shift()();await Promise.resolve();assert.equal(fetches,0);
 worker.controller={postMessage(){}};listeners.controllerchange();await new Promise(resolve=>setImmediate(resolve));
 assert.equal(fetches,1);assert.equal(card.dataset.previewReady,'1');console.log('PASS completed hover resumes after first worker activation');
 const api=window.SkinSyntaxProductPrefetch;let resolveOld;
 const old=api.remember('modal:7',()=>new Promise(resolve=>{resolveOld=resolve}));await Promise.resolve();
 listeners.message({data:{type:'skinsyntax-prefetch-cleared'}});
 const fresh=await api.remember('modal:7',async()=>({version:'new'}));resolveOld({version:'old'});
 assert.equal(await old,null);assert.equal(fresh.version,'new');
 const cached=await api.remember('modal:7',()=>{throw Error('Must reuse new generation')});assert.equal(cached.version,'new');
 console.log('PASS late prefetch cannot resurrect or delete a newer client entry');
})().catch(error=>{console.error(error);process.exitCode=1});
