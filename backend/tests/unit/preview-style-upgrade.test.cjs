const test=require('node:test'),assert=require('node:assert/strict');
const {fixture}=require('./admin-preview-worker.test.cjs');
for(const profile of ['site','admin'])test(`${profile}: existing snapshots use the current notice stylesheet`,async()=>{
 const f=await fixture(profile);
 await f.message(f.snapshot({links:['https://store.test/assets/css/admin-preview.css?v=2']}));
 const html=await(await f.navigate()).text();
 assert.match(html,/admin-preview\.css\?v=3/);
 assert.doesNotMatch(html,/admin-preview\.css\?v=2/);
});
