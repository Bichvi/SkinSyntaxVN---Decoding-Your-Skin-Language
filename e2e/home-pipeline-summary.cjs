const fs=require('node:fs'),out='output/playwright/home-pipeline/';
const median=a=>a.length?a.slice().sort((a,b)=>a-b)[Math.floor(a.length/2)]:null;
const sum=(a,key)=>a.reduce((n,x)=>n+(+x[key]||0),0),round=x=>x==null?null:Math.round(x*100)/100;
const rows=['atlas','local'].flatMap(b=>JSON.parse(fs.readFileSync(out+'paired-'+b+'.json','utf8'))),groups=[];
for(const backend of ['atlas','local'])for(const role of ['guest','member'])for(const variant of ['legacy','progressive'])for(const state of ['cold','warm']){
 const rs=rows.filter(r=>r.backend===backend&&r.role===role&&r.variant===variant&&r.state===state);if(!rs.length)continue;
 const spans=name=>round(median(rs.map(r=>sum(r.server.spans.filter(s=>s.name===name),'ms'))));
 const metric=fn=>round(median(rs.map(fn))),hits=sum(rs.map(r=>r.server.cache),'hits'),misses=sum(rs.map(r=>r.server.cache),'misses');
 const initial=r=>r.waterfall.filter(q=>q.start_ms>=0&&q.start_ms<=r.dom);
 groups.push({backend,role,variant,state,n:rs.length,ttfb:metric(r=>r.ttfb),fcp:metric(r=>r.fcp),product:metric(r=>r.primary),dom:metric(r=>r.dom),
 server:metric(r=>r.server.response_ms),mongo:metric(r=>r.server.mongo_ms),mongoCount:metric(r=>r.server.mongo_count),cacheHits:hits,cacheMisses:misses,cacheHitPercent:round(100*hits/(hits+misses)),
 secondaryServer:metric(r=>r.auxiliary.secondary?.response_ms||0),secondaryMongoCount:metric(r=>r.auxiliary.secondary?.mongo_count||0),graphMongoCount:metric(r=>r.auxiliary.graph?.mongo_count||0),
 initialRequests:metric(r=>initial(r).length),initialScripts:metric(r=>initial(r).filter(q=>q.kind==='Script').length),initialImages:metric(r=>initial(r).filter(q=>q.kind==='Image').length),
 initialBytes:metric(r=>sum(initial(r),'bytes')),failedInitial:metric(r=>initial(r).filter(q=>q.failed||q.status>=400).length),longTasks:metric(r=>r.longTasks),
 components:Object.fromEntries(['shell.menu','public.menu','public.latest','public.recent','public.categories','public.brands','public.flash','public.campaign','home.public','home.profile','home.rcm','home.routine','home.discovery','home.live','view.header','view.header_intro','view.body','view.chatbot','view.support_chat','view.footer'].map(n=>[n,spans(n)]))});
}
fs.writeFileSync(out+'summary.json',JSON.stringify(groups,null,2));
const quote=v=>'"'+String(v??'').replaceAll('"','""')+'"';
function csv(name,headers,data){fs.writeFileSync(out+name,[headers,...data].map(row=>row.map(quote).join(',')).join('\n')+'\n')}
csv('mongo-timeline.csv',['backend','role','variant','state','trial','request','command','collection','start_ms','duration_ms','returned','bytes','calls'],rows.flatMap(r=>Object.entries({primary:r.server,...r.auxiliary}).flatMap(([request,t])=>(t.mongo||[]).map(q=>[r.backend,r.role,r.variant,r.state,r.trial,request,q.command,q.collection,q.start_ms,q.ms,q.returned,q.reply_bytes,q.calls.join(' > ')]))));
csv('network-waterfall.csv',['backend','role','variant','state','trial','kind','host','path','route','start_ms','headers_wait_ms','end_ms','bytes','status','failed'],rows.flatMap(r=>r.waterfall.map(q=>[r.backend,r.role,r.variant,r.state,r.trial,q.kind,q.host,q.path,q.route,q.start_ms,q.wait_ms,q.end_ms,q.bytes,q.status,q.failed])));
console.table(groups.map(({backend,role,variant,state,n,ttfb,product,dom,mongoCount,cacheHitPercent})=>({backend,role,variant,state,n,ttfb,product,dom,mongoCount,cacheHitPercent})));
