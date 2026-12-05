const test=require('node:test'),assert=require('node:assert/strict');
const {fixture}=require('./admin-preview-worker.test.cjs');
for(const profile of ['site','admin']){
 test(`${profile}: an existing view does not wait behind a background save`,async()=>{
  const f=await fixture(profile);await f.message(f.snapshot());let entered,release;
  const waiting=new Promise(r=>{entered=r;}),gate=new Promise(r=>{release=r;});
  f.setPutGate(async()=>{entered();await gate;});const save=f.message(f.snapshot());await waiting;
  let timer;
  try{const reply=await Promise.race([f.navigate(),new Promise((_,reject)=>{timer=setTimeout(()=>reject(new Error('Cached navigation blocked behind a save')),250);})]);
   assert.equal(reply.headers.get(profile==='site'?'X-SS-Site-Preview':'X-SS-Admin-Preview'),'1');
  }finally{clearTimeout(timer);release();await save;}
 });
 test(`${profile}: invalidation wins a concurrent cached read`,async()=>{
  const f=await fixture(profile);await f.message(f.snapshot());let entered,release;
  const waiting=new Promise(r=>{entered=r;}),gate=new Promise(r=>{release=r;}),open=f.caches.open;
  f.caches.open=async name=>{const c=await open(name);return {...c,match:async key=>{const value=await c.match(key);entered();await gate;return value;}};};
  const reading=f.navigate();await waiting;await f.message({type:`skinsyntax-${profile}-preview-purge`});release();
  assert.equal((await reading).headers.get(profile==='site'?'X-SS-Site-Preview':'X-SS-Admin-Preview'),null);
 });
}
