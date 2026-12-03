const fs=require('node:fs');const dir='output/playwright/goiy-performance/';
const read=n=>JSON.parse(fs.readFileSync(dir+n+'.json','utf8').replace(/^\uFEFF/,''));
const percentile=(values,p)=>{const a=[...values].sort((a,b)=>a-b);return a[Math.ceil(a.length*p)-1]};
const out={catalog:{},pages:[],load:[],containers:[]};
for(const mode of ['atlas','local']){
 const rows=read('catalog-pair-'+mode);out.catalog[mode]={};
 for(const variant of ['before','after']){const a=rows.filter(x=>x.variant===variant);out.catalog[mode][variant]={n:a.length,p50:percentile(a.map(x=>x.ms),.5),p95:percentile(a.map(x=>x.ms),.95),commands:a[0].commands,reply_bytes:a[0].reply_bytes}}
 const before=read('pages-'+mode+'-before'),after=read('pages-'+mode+'-verified');
 for(const b of before){const a=after.find(x=>x.actor===b.actor&&x.route===b.route&&x.state===b.state);if(a)out.pages.push({mode,actor:b.actor,route:b.route,state:b.state,before_ms:b.response.total_ms,after_ms:a.response.total_ms,status:a.response.status,commands_before:b.server?.mongo_count,commands_after:a.server?.mongo_count,cache:a.server?.cache})}
}
for(const actor of ['guest','member'])for(const variant of ['before','verified'])for(const concurrency of [10,25,50])for(const phase of ['cold','warm']){
 const a=read('load-'+actor+'-'+variant).filter(x=>x.concurrency===concurrency&&(phase==='cold'?x.round===0:x.round>0));const responses=a.flatMap(x=>x.responses);const times=responses.map(x=>x.total_ms);
 out.load.push({actor,variant,concurrency,phase,n:times.length,p50:percentile(times,.5),p95:percentile(times,.95),p99:percentile(times,.99),rps:responses.length/a.reduce((s,x)=>s+x.seconds,0),errors:responses.filter(x=>x.error_class||x.status!==200).length});
}
const samples=fs.readFileSync(dir+'docker-stats.jsonl','utf8').trim().split('\n').flatMap(x=>{try{return[JSON.parse(x)]}catch{return[]}});
for(const name of [...new Set(samples.map(x=>x.Name))]){const a=samples.filter(x=>x.Name===name);out.containers.push({name,samples:a.length,cpu_peak:Math.max(...a.map(x=>parseFloat(x.CPUPerc))),mem_peak_pct:Math.max(...a.map(x=>parseFloat(x.MemPerc))),start_mem:a[0].MemUsage,end_mem:a.at(-1).MemUsage})}
out.graph_cache=read('graph-redis-final');out.bootstrap=read('bootstrap-http');
fs.writeFileSync(dir+'summary.json',JSON.stringify(out,null,2));
console.log(JSON.stringify({catalog:out.catalog,load:out.load.filter(x=>x.variant==='verified'),containers:out.containers},null,2));
