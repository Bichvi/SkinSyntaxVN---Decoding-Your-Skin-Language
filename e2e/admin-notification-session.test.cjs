const assert = require('node:assert/strict');
const {execFileSync,spawn} = require('node:child_process');
const fs = require('node:fs/promises');
const container = 'skinsyntax-admin-perf-web';
const fixture = 'tests/integration/AdminNotificationSessionTest.php';
const run = (version,action) => execFileSync('docker',['exec',container,'php',fixture,version,action],{encoding:'utf8'});
const delay = ms => new Promise(resolve=>setTimeout(resolve,ms));
(async()=>{
  // Existing local fixture containers only; no production network or account is used.
  const started = spawn('docker',['exec',container,'php','-S','127.0.0.1:8001',fixture],{stdio:'ignore'});
  const results = [];
  try {
    for (const version of ['baseline','verify']) {
      run(version,'prepare');
      const poll = spawn('docker',['exec',container,'php',fixture,version,'poll']);
      let stdout='',stderr='';
      poll.stdout.on('data',data=>{stdout+=data;});
      poll.stderr.on('data',data=>{stderr+=data;});
      const complete = new Promise(resolve=>poll.on('close',code=>resolve(code)));
      const deadline=Date.now()+10000;
      while (Date.now()<deadline) {
        const ready=spawn('docker',['exec',container,'test','-f','/tmp/admin-notice-upstream-started']);
        const code=await new Promise(resolve=>ready.on('close',resolve));
        if (code===0) break;
        await delay(75);
      }
      assert.ok(Date.now()<deadline,'Slow upstream was not reached: '+stderr);
      const probe=JSON.parse(run(version,'probe'));
      assert.equal(probe.role,'admin');assert.equal(probe.saved,'fixture');
      assert.equal(await complete,0,stderr);assert.deepEqual(JSON.parse(stdout),{campaigns:[]});
      console.log(version,JSON.stringify(probe));
      if(version==='baseline') assert.ok(probe.sessionWaitMs>1000,'Baseline must reproduce the session lock');
      else assert.ok(probe.sessionWaitMs<500,'Background poll still blocks the next request');
      results.push({version,...probe});
    }
    run('verify','prepare');
    assert.equal(JSON.parse(run('verify','anonymous')).status,302);
    console.log('PASS anonymous poll still redirects before contacting AI');
    await fs.writeFile('output/admin-performance/session-concurrency.json',JSON.stringify(results,null,2));
    console.log('PASS concurrent session probe during a 2-second AI response',JSON.stringify(results));
  } finally {
    started.kill();
    try { execFileSync('docker',['exec',container,'pkill','-f','php -S 127.0.0.1:8001 '+fixture],{stdio:'ignore'}); } catch {}
  }
})().catch(error=>{console.error(error);process.exitCode=1;});
