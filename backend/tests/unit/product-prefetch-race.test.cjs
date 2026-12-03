// Exercise the public worker API with a controlled in-flight HTTP response.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync('frontend/public/assets/js/product-prefetch-worker.js','utf8');
async function scenario(revision) {
 const address='https://store.test/index.php?r=chitiet&id=1';
 let release,reads=0;
 const notices=[];
 const reply=(generation,status=200)=>new Response('<html>generation '+generation+'</html>',{status,headers:{
  'Content-Type':'text/html','X-SS-Public-Page':'1','X-SS-Catalog-Revision':String(generation)}});
 const self={registration:{scope:'https://store.test/'},addEventListener(){},
  clients:{get:async()=>({postMessage:message=>notices.push(message)})},
  skinSyntaxStorefront:{page:url=>({key:'product:1',route:'chitiet',fresh:new URL(url).searchParams.has('__ss_home_fresh')})}};
 const sandbox={self,URL,Headers,Response,AbortSignal,Date,console,fetch:async url=>{
  if(new URL(url).searchParams.get('r')==='catalog_revision')return Response.json({revision});
  reads++;
  if(reads===1)return new Promise(resolve=>{release=()=>resolve(reply(2))});
  return reply(revision,503);
 }};
 vm.runInNewContext(source,sandbox);
 const worker=self.skinSyntaxProductPrefetch;
 function event(speculative=false){return {clientId:'tab',resultingClientId:speculative?'':'next',
  request:{method:'GET',mode:speculative?'cors':'navigate',headers:new Headers(speculative?{Purpose:'prefetch'}:{})},
  pending:[],respondWith(value){this.response=Promise.resolve(value)},waitUntil(value){this.pending.push(value)}};}
 await worker.storeNavigation(event(),new URL(address),reply(1));
 const hover=event(true);
 assert.equal(worker.handle(hover,new URL(address+'&__ss_home_fresh=1')),true);
 const click=event();assert.equal(worker.handle(click,new URL(address)),true);
 assert.ok((await click.response).headers.get('X-SS-From-Cache'));
 release();await hover.response;await Promise.all(click.pending);
 if(revision===2){assert.equal(reads,1);assert.equal(notices.at(-1).status,200);}
 else {assert.equal(reads,2);assert.equal(notices.at(-1).status,503);}
}
(async()=>{
 await scenario(2);console.log('PASS same-generation click shares the hover flight');
 await scenario(3);console.log('PASS changed generation refreshes after the old flight and reports failure');
})().catch(error=>{console.error(error);process.exitCode=1});
