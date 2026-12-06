const test=require('node:test'),assert=require('node:assert/strict');
const {fixture}=require('./admin-preview-worker.test.cjs');
for(const profile of ['site','admin'])test(`${profile}: failed inline login does not revoke the current document`,async()=>{
 const f=await fixture(profile);await f.message(f.snapshot());
 const e=f.event('xulydangnhap','POST');e.request.headers=new Headers({'X-Requested-With':'XMLHttpRequest'});
 f.worker.beforeFetch(e,e.url);await Promise.all(e.pending);
 assert.equal(f.notices.length,0);
 const logout=f.event('dangxuat');f.worker.beforeFetch(logout,logout.url);await Promise.all(logout.pending);
 assert.equal(f.notices.length,1,'Explicit logout still revokes every previous account display');
});
