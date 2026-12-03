// Bounded sequential GETs, body discarded. No POSTs or provider requests.
const fs=require('node:fs/promises');
const base=process.env.GOIY_BASE||'http://localhost:8080',samples=+(process.env.GOIY_SAMPLES||3),route=process.env.GOIY_ROUTE||'goiy',rows=[];
(async()=>{for(let i=0;i<samples;i++){
 const start=performance.now();try{
  const r=await fetch(base+'/index.php?r='+encodeURIComponent(route),{headers:{Purpose:'prefetch'},signal:AbortSignal.timeout(90000)}),ttfb=performance.now()-start;
  const body=await r.arrayBuffer();rows.push({i,status:r.status,ttfb_ms:ttfb,total_ms:performance.now()-start,bytes:body.byteLength,contentType:r.headers.get('content-type'),server:r.headers.get('server'),cloudflare:!!r.headers.get('cf-ray'),cfCache:r.headers.get('cf-cache-status'),cacheControl:r.headers.get('cache-control'),encoding:r.headers.get('content-encoding')});
 }catch(e){rows.push({i,error:e.name,total_ms:performance.now()-start})}
 console.log(rows.at(-1));
}await fs.writeFile('output/playwright/goiy-performance/http-'+(process.env.GOIY_LABEL||new URL(base).port)+'-'+route+'.json',JSON.stringify(rows,null,2));})().catch(e=>{console.error(e.name);process.exitCode=1});
