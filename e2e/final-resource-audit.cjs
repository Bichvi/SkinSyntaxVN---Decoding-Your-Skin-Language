const {spawnSync}=require('node:child_process'),fs=require('node:fs');
const names=['skinsyntax-php','skinsyntax-ai','skinsyntax-neo4j','skinsyntax-mongo','skinsyntax-redis','skinsyntax-catalog-worker','skinsyntax-ai-idol-agent'];
const args=['--config','C:/Users/ACER/AppData/Local/Temp','-H','npipe:////./pipe/dockerDesktopLinuxEngine'];
(async()=>{const rows=[];for(let i=0;i<40;i++){
 const result=spawnSync('docker',[...args,'stats','--no-stream','--format','{{json .}}',...names],{encoding:'utf8',timeout:15000});
 if(result.status!==0)throw Error('Docker metadata sampler failed');
 for(const line of result.stdout.trim().split(/\r?\n/))rows.push({at:new Date().toISOString(),...JSON.parse(line)});
 await new Promise(r=>setTimeout(r,1000));
}fs.writeFileSync('output/playwright/goiy-performance/final-docker-stats.json',JSON.stringify(rows,null,2));console.log('Metadata samples',rows.length)})().catch(e=>{console.error(e);process.exitCode=1});
