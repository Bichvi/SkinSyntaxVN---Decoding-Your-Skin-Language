// Test-process-only controls; production functions and flags are left intact.
const fs=require('node:fs');
const rows=[],batch=Date.now().toString(36);
// PHP reports on STDERR; capture it without printing raw diagnostics/identities.
function sample(role,trial,control){
 const {spawnSync}=require('node:child_process');let args;
 // Build the same argument vector directly; no shell interpolation.
 const key='control-'+batch+'-'+role+'-'+trial;
 args=['exec','-e','CACHE_PREFIX=ss-home-pipeline:'+key+':','-e','SS_SIMPLE_RCM_PROFILE_FILE=/tmp/ss-simple-profile-'+key+'.json','-e','HOME_PROFILE_USER='+role,'-e','HOME_GRAPH_ENABLED='+(control==='graph-disabled'?'0':'1'),'skinsyntax-home-profile','php','/var/www/html/tests/home_pipeline_profile.php', ['rcm-off','profile-off','chatbot-off'].includes(control)?control:'normal','r=home&home_sections_eager=1'+(control.startsWith('graph-')?'&home_graph_eager=1':'')];
 const p=spawnSync('docker',args,{encoding:'utf8',timeout:90000});if(p.status!==0)throw Error('Control process failed: '+control);
 const reports=p.stderr.split(/\r?\n/).filter(x=>x.startsWith('{"phase"')).map(x=>JSON.parse(x));const report=reports.at(-1);if(report?.phase!=='final')throw Error('Missing final control trace');
 return {...report,role,trial,control};
}
for(const role of ['guest','member'])for(let trial=0;trial<3;trial++){
 const prime=sample(role,trial,'prime');rows.push(prime);
 const controls=['normal','rcm-off','chatbot-off','profile-off','graph-eager','graph-disabled'];
 for(const c of [...controls.slice(trial),...controls.slice(0,trial)]){const row=sample(role,trial,c);rows.push(row);console.log(role,trial,c,row.response_ms,row.mongo_count)}
 fs.writeFileSync('output/playwright/home-pipeline/controls-local.json',JSON.stringify(rows,null,2));
}
