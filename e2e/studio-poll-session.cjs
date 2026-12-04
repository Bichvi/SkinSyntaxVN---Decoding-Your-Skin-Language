const {spawn,execFileSync}=require('node:child_process');
const {randomBytes}=require('node:crypto');
const assert=require('node:assert/strict');
const container='skinsyntax-admin-throughput-web';
const run=(...args)=>new Promise((resolve,reject)=>{
  const p=spawn('docker',['exec',container,'php','tests/integration/StudioPollSessionProbe.php',...args]);
  let out='',err='';p.stdout.on('data',x=>out+=x);p.stderr.on('data',x=>err+=x);
  p.on('close',code=>code===0?resolve(out):reject(new Error(err||out)));
});
(async()=>{
  const results=[];
  for(const mode of ['before','after']) for(const method of ['getJobStatus','listAgentRuns','getAgentRun','getCampaign']) {
    const id='ss-poll-fixture-'+randomBytes(8).toString('hex');
    const started=performance.now();let settled=false;
    const pending=run(mode,id,method).then(x=>{settled=true;return x;});
    await new Promise(r=>setTimeout(r,600));
    const t=performance.now();const read=await run('read',id);const readMs=Math.round(performance.now()-t);
    assert.equal(read,'SESSION_READ_PASS');
    if(mode==='before') assert.ok(readMs>2000,`${method}: ${readMs}`);
    else {assert.ok(readMs<1500,`${method}: ${readMs}`);assert.equal(settled,false);}
    assert.deepEqual(JSON.parse(await pending),{ok:true});
    assert.ok(performance.now()-started>3500);
    results.push({mode,method,sessionReadMs:readMs});
  }
  console.log(JSON.stringify({status:'PASS',results}));
})().catch(e=>{console.error(e);process.exitCode=1;});
