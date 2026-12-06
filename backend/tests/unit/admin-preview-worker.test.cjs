const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const {webcrypto}=require('node:crypto');
const base='https://store.test/',cacheName='skinsyntax-admin-preview-v1:/';
const tick=()=>new Promise(r=>setImmediate(r));
async function fixture(profile='admin'){
  const site=profile==='site',route=site?'goiy':'admin_reports',namespace='skinsyntax-'+profile,
    cacheName=namespace+'-preview-v1:/';
  let ctx='a'.repeat(64),now=100000,gate,putGate,fetcher;
  const listeners={},buckets=new Map(),notices=[];
  class Clock extends Date {static now(){return now;}}
  const caches={async open(name){if(!buckets.has(name))buckets.set(name,new Map());const rows=buckets.get(name);
    return {async put(key,value){if(putGate)await putGate();rows.set(String(key.url||key),value.clone());},async match(key){return rows.get(String(key.url||key))?.clone();},async keys(){return [...rows.keys()];},async delete(key){return rows.delete(String(key.url||key));}};},async delete(name){return buckets.delete(name);}};
  const self={registration:{scope:base},cookieStore:{get:async()=>ctx?{value:ctx}:undefined},clients:{matchAll:async()=>[{postMessage:m=>notices.push(m)}]},addEventListener:(t,f)=>listeners[t]=f};
  const sandbox={self,globalThis:self,caches,CACHE_NAME:'static-test',URL,URLSearchParams,Response,AbortSignal,TextEncoder,crypto:webcrypto,Date:Clock,
    fetch:async(...args)=>{if(gate)await gate;return fetcher?fetcher(...args):new Response('');}};
  vm.runInNewContext(fs.readFileSync('frontend/public/assets/js/admin-preview-contract.js','utf8'),sandbox);
  vm.runInNewContext(fs.readFileSync('frontend/public/assets/js/admin-preview-worker.js','utf8'),sandbox);
  if(site)vm.runInNewContext(fs.readFileSync('frontend/public/assets/js/site-preview-contract.js','utf8'),sandbox);
  const worker=site?self.skinSyntaxCreateSavedPreview('site'):self.skinSyntaxAdminPreview;
  const event=(target=route,method='GET')=>({request:{method,mode:'navigate'},pending:[],waitUntil(p){this.pending.push(p);},respondWith(p){this.response=Promise.resolve(p);},url:new URL('index.php?r='+target,base)});
  async function message(data,target=route){
    let answer;const e={source:{type:'window',url:new URL('index.php?r='+target,base).href},data,pending:[],ports:[{postMessage:r=>{answer=r;}}],waitUntil(p){this.pending.push(p);}};
    listeners.message(e);await Promise.all(e.pending);return answer;
  }
  const snapshot=(extra={})=>({type:namespace+'-snapshot',url:base+'index.php?r='+route,context:ctx,body:'<main class="'+(site?'page-shell':'admin-main')+'">Saved display</main>',styles:[],links:[],...extra});
  const navigate=async(target=route)=>{const e=event(target);const handled=worker.handleNavigation(e,e.url);return handled?await e.response:null;};
  const records=()=>buckets.get(cacheName);
  return {worker,event,message,snapshot,navigate,records,notices,caches,self,setFetch:f=>{fetcher=f;},setContext:v=>{ctx=v;},advance:n=>{now+=n;},setGate:p=>{gate=p;},setPutGate:f=>{putGate=f;}};
}
module.exports={fixture};
if(require.main===module)(async()=>{
  let f=await fixture();
  assert.equal((await f.message(f.snapshot())).ok,true);
  assert.equal((await f.navigate()).headers.get('X-SS-Admin-Preview'),'1');
  assert.equal((await f.message(f.snapshot({body:'<main class="admin-main"><form><input name="csrf"></form></main>'}))).ok,false);
  assert.equal((await f.message(f.snapshot({url:base+'index.php?r=admin_orders'}))).ok,false);
  f.setContext('b'.repeat(64));assert.equal((await f.navigate()).headers.get('X-SS-Admin-Preview'),null);
  assert.equal((await f.message({type:'skinsyntax-admin-preview-sync',context:'b'.repeat(64)})).ok,true);
  assert.equal(f.records().size,0);console.log('PASS body/URL validation and account partition isolation');

  f=await fixture();await f.message(f.snapshot());f.advance(24*60*60*1000);
  assert.equal((await f.navigate()).headers.get('X-SS-Admin-Preview'),null);assert.equal(f.records().size,0);
  for(let i=0;i<19;i++){f.advance(1);await f.message(f.snapshot({url:base+'index.php?r=admin_reports&page='+i}), 'admin_reports&page='+i);}
  assert.equal(f.records().size,16);assert.equal((await f.navigate('admin_reports&page=0')).headers.get('X-SS-Admin-Preview'),null);
  console.log('PASS 24-hour expiry and bounded LRU-style eviction');

  f=await fixture();
  const large='<main class="admin-main">'+'á'.repeat(900000)+'</main>';
  for(let i=0;i<8;i++){f.advance(1);await f.message(f.snapshot({body:large,url:base+'index.php?r=admin_reports&page='+i}),'admin_reports&page='+i);}
  let bytes=0;for(const r of f.records().values())bytes+=Buffer.byteLength(await r.clone().text(),'utf8');
  assert.ok(bytes<=12000000);assert.equal(f.records().size,6);
  console.log('PASS 12 MB budget counts UTF-8 bytes, including Vietnamese text');

  f=await fixture();let release;f.setGate(new Promise(r=>{release=r;}));
  const saving=f.message(f.snapshot());
  for(let i=0;i<50 && !f.records()?.size;i++)await tick();
  const response=await Promise.race([f.navigate(),new Promise((_,j)=>setTimeout(()=>j(new Error('Asset warming blocked saved navigation')),500))]);
  assert.equal(response.headers.get('X-SS-Admin-Preview'),'1');
  await f.message({type:'skinsyntax-admin-preview-purge'});release();assert.equal((await saving).ok,false);
  assert.equal(f.records()?.size||0,0);console.log('PASS slow assets do not block preview; purge revokes late acknowledgements');

  f=await fixture();let started,finish;const began=new Promise(r=>{started=r;}),held=new Promise(r=>{finish=r;});
  f.setPutGate(async()=>{started();await held;});const late=f.message(f.snapshot());await began;
  const purge=f.message({type:'skinsyntax-admin-preview-purge'});finish();await Promise.all([late,purge]);
  assert.equal(f.records()?.size||0,0);console.log('PASS in-flight writes cannot restore snapshots after logout');
  const e=f.event('admin_orders','POST');f.worker.beforeFetch(e,e.url);assert.equal(f.worker.handleNavigation(e,e.url),false);await Promise.all(e.pending);
  assert.equal(f.notices.length,1); // Only the explicit logout purge notifies the live page.
  f.self.cookieStore=undefined;assert.equal((await f.navigate()).headers.get('X-SS-Admin-Preview'),null);
  console.log('PASS mutations bypass replay and unavailable Cookie Store fails closed');
})().catch(e=>{console.error(e);process.exitCode=1;});
