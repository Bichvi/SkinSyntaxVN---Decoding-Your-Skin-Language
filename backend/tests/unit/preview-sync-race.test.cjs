const test=require('node:test'),assert=require('node:assert/strict');
const {fixture}=require('./admin-preview-worker.test.cjs');
for(const profile of ['site','admin'])test(`${profile}: delayed sync never revokes a newer session`,async()=>{
 const f=await fixture(profile);let entered,release;
 const waiting=new Promise(r=>{entered=r;}),gate=new Promise(r=>{release=r;});
 f.self.clients.matchAll=async()=>{entered();await gate;return [{postMessage:m=>f.notices.push(m)}];};
 const sync=f.message({type:`skinsyntax-${profile}-preview-sync`,context:'a'.repeat(64)});
 await waiting;f.setContext('b'.repeat(64));release();await sync;
 assert.equal(f.notices.length,0,'A stale sync must not broadcast its old context');
});
