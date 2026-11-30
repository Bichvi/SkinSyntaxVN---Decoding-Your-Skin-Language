// Run from repository root with the documented loopback test replica set running.
const { spawn } = require('node:child_process');
const { once } = require('node:events');
const { randomBytes } = require('node:crypto');
const fs = require('node:fs'), os = require('node:os'), path = require('node:path');
const assert = require('node:assert/strict');
const suffix = randomBytes(5).toString('hex');
const env = {...process.env, DB_MODE:'review_staging', REVIEW_INVITATION_BATCH_ID:'pilot-stage', MONGO_URI:'mongodb://127.0.0.1:27105/?directConnection=true',
 MONGO_DB_NAME:'skinsyntax_review_stage_'+suffix, PRODUCT_REVIEW_INVITATIONS_ENABLED:'1',PRODUCT_REVIEW_XU_ENABLED:'0',
 APP_URL:'http://127.0.0.1:18983', CACHE_DRIVER:'none', SS_REVIEW_FIXTURE_PASSWORD:randomBytes(18).toString('hex'),
 REVIEW_UPLOAD_DIR:fs.mkdtempSync(path.join(os.tmpdir(),'ss-review-stage-'))};
async function execute(command,args,settings=env){
 const child=spawn(command,args,{env:settings,windowsHide:true});
 let output='',errors='';
 child.stdout.on('data',d=>output+=d);child.stderr.on('data',d=>errors+=d);
 const [code]=await once(child,'exit');
 if(code!==0) throw Error(command+' '+args.join(' ')+' exit='+code+' '+errors+' '+output);
 return output.trim();
}
const fixture=(args,overrides={})=>execute('php',['backend/tests/integration/reviewPilotFixture.php',...args],{...env,...overrides});
async function run(){
 const server=spawn('php',['-S','127.0.0.1:18983','-t','frontend/public','backend/tests/integration/reviewPilotRouter.php'],{env,windowsHide:true,stdio:['ignore','ignore','pipe']});
 try {
  await new Promise((ok,fail)=>{server.stderr.on('data',d=>{if(d.toString().includes('started'))ok()});server.once('exit',n=>fail(Error('stage HTTP '+n)));});
  await fixture(['seed']);
  const initial=JSON.parse(await fixture(['check']));
  assert.equal(await fixture(['prepare','-59 days']), '0');
  await fixture(['mute']);assert.equal(await fixture(['prepare']),'0');await fixture(['unmute']);
  const gate={PRODUCT_REVIEW_XU_ENABLED:'1',REVIEW_STAGE_START_AT:String(Date.now()/1000+1)};
  const race=await Promise.all([fixture(['review-xu'],gate),fixture(['video-xu'],gate)]);
  const checks=JSON.parse(await fixture(['check']));assert.equal(checks.race_xu,300);
  console.log('Race starting at',initial.race_xu,'ending at',checks.race_xu,'review',race[0],'video',JSON.parse(race[1]).xu_awarded);
  for(const phase of ['prepare','publish']){
   const changes=(await Promise.all([fixture([phase]),fixture([phase])])).map(Number).sort((a,b)=>a-b);
   assert.deepEqual(changes,[0,6]);console.log(phase,changes);
  }
  console.log(await execute(process.execPath,['e2e/review-invitation-pilot.playwright.js']));
  console.log(await fixture(['verify-policy']));
  console.log(await execute('php',['scripts/process_review_invitations.php','pause','pilot-stage',env.MONGO_DB_NAME]));
  console.log(await fixture(['verify-paused']));
  const final=JSON.parse(await fixture(['check']));assert.deepEqual(initial.protected,final.protected);
  assert(final.displayed>=1);assert.equal(final.buyer_reviews,5);assert.equal(final.buyer_xu,0);
  const edgeEnv={MONGO_DB_NAME:env.MONGO_DB_NAME+'e'};
  await fixture(['seed'],edgeEnv);
  console.log(await fixture(['edges'],edgeEnv));
  console.log(JSON.stringify(final));
 }finally{server.kill();}
}
run().catch(e=>{console.error(e.message);process.exitCode=1;});
