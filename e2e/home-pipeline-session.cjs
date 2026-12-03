// Own anonymous dev session only. No tokens/cookies are written to artifacts.
const http=require('node:http'),assert=require('node:assert/strict'),fs=require('node:fs');
const start=performance.now(),metrics={},caseId='lock-'+Date.now().toString(36);
const headers={'X-Home-Audit-Case':caseId,'X-Home-Audit-Backend':'atlas'};
let sibling;
new Promise((resolve,reject)=>{
 const request=http.get('http://127.0.0.1:18206/',{headers},response=>{
  metrics.ttfb=performance.now()-start;assert.equal(response.headers['x-ss-streaming-page'],'1');
  const cookie=(response.headers['set-cookie']||[]).map(x=>x.split(';')[0]).join('; ');
  sibling=new Promise((done,fail)=>{
   http.get('http://127.0.0.1:18206/index.php?r=storefront_context',{headers:{...headers,Cookie:cookie}},r=>{
    r.resume();r.on('end',()=>{metrics.contextDone=performance.now()-start;metrics.contextStatus=r.statusCode;done()});
   }).on('error',fail);
  });
  response.resume();response.on('end',()=>{metrics.homeDone=performance.now()-start;resolve()});
 });request.on('error',reject);request.setTimeout(60000,()=>request.destroy(Error('Session check timeout')));
}).then(async()=>{
 await sibling;assert.equal(metrics.contextStatus,200);assert.ok(metrics.contextDone<metrics.homeDone,'same-session read was not blocked by remaining catalog rendering');
 metrics.result='PASS';fs.writeFileSync('output/playwright/home-pipeline/session-concurrency.json',JSON.stringify(metrics,null,2));console.log(metrics);
}).catch(e=>{console.error(e.message);process.exitCode=1});
