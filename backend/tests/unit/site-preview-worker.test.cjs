const assert=require('node:assert/strict');
const {fixture}=require('./admin-preview-worker.test.cjs');
(async()=>{
 let f=await fixture('site');await f.message(f.snapshot());
 assert.equal((await f.navigate()).headers.get('X-SS-Site-Preview'),'1');
 for(const route of ['dathang','xulydathang','vnpay_return','payment_autocheck','dangnhap','ai_chat_api'])assert.equal(await f.navigate(route),null);
 assert.equal((await f.message(f.snapshot({body:'<main class="page-shell"><input name="csrf"></main>'}))).ok,false);
 const post=f.event('giohang','POST');f.worker.beforeFetch(post,post.url);await Promise.all(post.pending);
 assert.equal(f.records()?.size||0,0);assert.equal(f.notices.length,0);
 await f.message(f.snapshot());const passive=f.event('product_view_activate','POST');f.worker.beforeFetch(passive,passive.url);await Promise.all(passive.pending);assert.equal(f.records().size,1);
 console.log('PASS customer actions/payments/APIs bypass replay; cart writes purge; view beacon preserves saved browsing');
 f.setContext('b'.repeat(64));assert.equal((await f.navigate()).headers.get('X-SS-Site-Preview'),null);
 await f.message({type:'skinsyntax-site-preview-sync',context:'b'.repeat(64)});assert.equal(f.records().size,0);
 await f.message(f.snapshot());f.advance(24*60*60*1000);assert.equal((await f.navigate()).headers.get('X-SS-Site-Preview'),null);
 for(let i=0;i<43;i++){f.advance(1);await f.message(f.snapshot({url:'https://store.test/index.php?r=goiy&page='+i}),'goiy&page='+i);}
 assert.equal(f.records().size,40);assert.equal((await f.navigate('goiy&page=0')).headers.get('X-SS-Site-Preview'),null);
 console.log('PASS customer identity/version partition, 24h expiry and 40-entry budget');
 f=await fixture('site');let start,finish;const began=new Promise(r=>{start=r;}),hold=new Promise(r=>{finish=r;});
 f.setPutGate(async()=>{start();await hold;});const saving=f.message(f.snapshot());await began;
 const purging=f.message({type:'skinsyntax-site-preview-purge'});finish();await Promise.all([saving,purging]);assert.equal(f.records()?.size||0,0);
 assert.equal(f.notices[0].type,'skinsyntax-site-preview-revoked');f.self.cookieStore=undefined;
 assert.equal((await f.navigate()).headers.get('X-SS-Site-Preview'),null);
 console.log('PASS site logout wins in-flight writes and Cookie Store fallback uses live server');
})().catch(e=>{console.error(e);process.exitCode=1;});
