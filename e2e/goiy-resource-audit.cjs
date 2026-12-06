// Bounded metadata-only Docker sampler/log audit; never emits environment or raw logs.
const {spawnSync,spawn}=require('node:child_process'),fs=require('node:fs'),path=require('node:path');
const out='output/playwright/goiy-performance';fs.mkdirSync(out,{recursive:true});
const containers=['skinsyntax-php','skinsyntax-ai','skinsyntax-neo4j','skinsyntax-mongo','skinsyntax-redis','skinsyntax-catalog-worker','skinsyntax-ai-idol-agent','skinsyntax-chromadb','skinsyntax-nginx'];
if(process.argv.includes('--logs')){
 const rows=[];
 for(const name of containers){
  const r=spawnSync('docker',['logs','--since','2h','--timestamps',name],{encoding:'utf8',maxBuffer:24*1024*1024});const data=(r.stdout||'')+'\n'+(r.stderr||'');
  const tags=['WORKER TIMEOUT','MemoryError','OutOfMemory','OOMKilled','ConnectionTimeoutException','ServerSelectionTimeoutError','ServiceUnavailable','ReadTimeout','503','504','auth-throttle'];
  const counts=Object.fromEntries(tags.map(t=>[t,['503','504'].includes(t)?(data.match(new RegExp('(?:"\\s+|status[=:]\\s*)'+t+'(?:\\s|$)','gm'))||[]).length:data.split(t).length-1]));
  const httpErrors=[];
  for(const line of data.split('\n')){const match=line.match(/"(?:GET|POST) ([^ ]+) HTTP\/[^" ]+"\s+(50[234])\s+(\d+)/);if(!match)continue;
   const url=new URL(match[1],'http://audit.invalid'),route=url.searchParams.get('r')||url.pathname.replace(/\/\d+(?=\/|$)/g,'/:id');
   httpErrors.push({at:line.match(/^\d{4}-\d{2}-\d{2}T[^ ]+/)?.[0],route:/^[a-zA-Z0-9_/:.-]{1,100}$/.test(route)?route:'other',status:+match[2],bytes:+match[3]});
  }
  const exceptions=[...data.matchAll(/\b([A-Za-z_][A-Za-z0-9_.]*(?:Error|Exception))\b/g)].map(x=>x[1]);
  const byClass={};for(const x of exceptions)byClass[x]=(byClass[x]||0)+1;
  rows.push({name,exit:r.status,counts,exceptionClasses:byClass,httpErrors});
 }
 fs.writeFileSync(path.join(out,'logs-summary.json'),JSON.stringify(rows,null,2));console.log(JSON.stringify(rows));
}else{
 const duration=+(process.env.GOIY_SAMPLE_SECONDS||600),start=Date.now();let pending='',samples=0;
 const stream=fs.createWriteStream(path.join(out,'docker-stats.jsonl'),{flags:'a'});
 let child,stopped=false;
 const poll=()=>{
  pending='';child=spawn('docker',['stats','--no-stream','--format','{{json .}}',...containers],{stdio:['ignore','pipe','ignore']});
  child.stdout.on('data',buf=>{pending+=buf});
  child.on('exit',()=>{
   for(const line of pending.split(/[\r\n]+/)){const at=line.indexOf('{');if(at<0)continue;try{const row=JSON.parse(line.slice(at));stream.write(JSON.stringify({at:new Date().toISOString(),...row})+'\n');samples++}catch{}}
   if(!stopped&&Date.now()-start<duration*1000)setTimeout(poll,1000);
   else{stream.end();console.log(JSON.stringify({samples,seconds:Math.round((Date.now()-start)/1000)}))}
  });
 };
 process.on('SIGINT',()=>{stopped=true;child?.kill()});poll();
}
