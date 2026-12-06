const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const source=fs.readFileSync('frontend/public/assets/js/product-prefetch-worker.js','utf8');
(async()=>{
 const url=new URL('https://store.test/index.php?r=chitiet&id=7'),scope='a'.repeat(64);let current=scope,reads=0,guards=0;
 const listeners={},messages=[];
 const self={registration:{scope:'https://store.test/'},addEventListener:(type,fn)=>listeners[type]=fn,
  clients:{get:async()=>({postMessage:m=>messages.push(m)}),matchAll:async()=>[]},
  skinSyntaxStorefront:{page:u=>new URL(u).searchParams.get('r')==='chitiet'?{key:'detail:7',route:'chitiet',fresh:false}:null},
  skinSyntaxHomePreview:{navigationResponse:async()=>{reads++;return new Response('authoritative current page')}}};
 const fixture={self,URL,Headers,Response,AbortSignal,Date,fetch:async address=>{
  if(new URL(address).searchParams.get('r')==='storefront_context'){guards++;return Response.json({scope:current,revision:1})}
  return Response.json({revision:1});
 }};
 vm.runInNewContext(source,fixture);const worker=self.skinSyntaxProductPrefetch;
 const event=(tab='tab')=>({clientId:tab,resultingClientId:'',request:{method:'GET',mode:'navigate',headers:new Headers()},pending:[],respondWith(p){this.response=Promise.resolve(p)},waitUntil(p){this.pending.push(p)}});
 listeners.message({source:{id:'tab'},data:{type:'skinsyntax-prefetch-context',scope}});
 const response=()=>new Response('<html>private customer</html>',{headers:{'Content-Type':'text/html','X-SS-Tab-Page':scope,'X-SS-Catalog-Revision':'1'}});
 await worker.storeNavigation(event(),url,response());
 let e=event();assert.equal(worker.handle(e,url),true);assert.match(await (await e.response).text(),/private customer/);await Promise.all(e.pending);
 assert.equal(guards,1);assert.equal(reads,0);console.log('PASS private HIT validates session and avoids full document request');
 e=event('another-tab');assert.equal(worker.handle(e,url),false);console.log('PASS private HTML cannot cross tabs');
 current='b'.repeat(64);e=event();worker.handle(e,url);assert.equal(await (await e.response).text(),'authoritative current page');await Promise.all(e.pending);
 assert.equal(reads,1);assert.equal(worker.handle(event(),url),false);console.log('PASS changed identity discards old HTML before replay');
 await worker.storeNavigation(event(),url,response());
 e=event();e.request.method='POST';assert.equal(worker.handle(e,new URL('https://store.test/index.php?r=them_gio_hang_ajax')),false);await Promise.all(e.pending);
 assert.equal(worker.handle(event(),url),false);console.log('PASS mutation clears private snapshots');
 await worker.storeNavigation(event(),url,new Response('flash',{headers:{'Content-Type':'text/html','X-SS-Tab-Page':scope,'X-SS-No-Store-Page':'1'}}));
 assert.equal(worker.handle(event(),url),false);console.log('PASS one-time flash responses cannot be stored');
 current=scope;
 await worker.storeNavigation(event('first-tab'),url,response());
 e=event('first-tab');assert.equal(worker.handle(e,url),true);assert.equal((await e.response).headers.get('X-SS-From-Cache'),'1');await Promise.all(e.pending);
 console.log('PASS first authenticated network page establishes its tab snapshot');
 const started=worker.captureVersion();
 e=event();e.request.method='POST';worker.handle(e,new URL('https://store.test/index.php?r=xulydangnhap'));await Promise.all(e.pending);
 await worker.storeNavigation(event(),url,response(),started);
 assert.equal(worker.handle(event(),url),false);console.log('PASS late document cannot restore a snapshot after login or mutation');
 const streamed=body=>new Response(body,{headers:{'Content-Type':'text/html','X-SS-Tab-Page':scope,'X-SS-Catalog-Revision':'1','X-SS-Streaming-Page':'1'}});
 await worker.storeNavigation(event(),url,streamed('<html>only the streamed header'));
 assert.equal(worker.handle(event(),url),false);console.log('PASS truncated streamed page is never replayed');
 await worker.storeNavigation(event(),url,streamed('<html><meta name="ss-home-complete" content="1">complete'));
 e=event();assert.equal(worker.handle(e,url),true);assert.match(await(await e.response).text(),/complete/);await Promise.all(e.pending);
 console.log('PASS complete streamed document remains cacheable');
})().catch(error=>{console.error(error);process.exitCode=1});
