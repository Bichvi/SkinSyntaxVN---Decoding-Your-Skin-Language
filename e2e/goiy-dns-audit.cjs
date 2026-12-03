// Query DNS only; keep the configured URI/hostname out of artifacts and console.
const {execFileSync}=require('node:child_process'),dns=require('node:dns').promises,fs=require('node:fs');
(async()=>{
 const host=execFileSync('docker',['exec','skinsyntax-php','php','-r',"require '/var/www/html/app/config/config.php';echo parse_url(ss_env('MONGO_URI',''),PHP_URL_HOST);"],{encoding:'utf8'}).trim();
 if(!/^[a-z0-9.-]+\.mongodb\.net$/i.test(host))throw Error('Expected configured Atlas hostname');
 const rows=[];
 for(let n=0;n<3;n++){
  for(const server of ['system','1.1.1.1','8.8.8.8']){
   const resolver=server==='system'?dns:new dns.Resolver({timeout:1500,tries:1});if(server!=='system')resolver.setServers([server]);
   const start=Date.now();try{let a=await resolver.resolveSrv('_mongodb._tcp.'+host);rows.push({n,target:'windows',resolver:server,ms:Date.now()-start,records:a.length})}catch(e){rows.push({n,target:'windows',resolver:server,ms:Date.now()-start,error:e.code})}
  }
  const result=execFileSync('docker',['exec','skinsyntax-php','php','-r',"$s=microtime(true);$a=@dns_get_record('_mongodb._tcp.'.$argv[1],DNS_SRV);echo json_encode(['ms'=>round((microtime(true)-$s)*1000,2),'records'=>is_array($a)?count($a):0]);",host],{encoding:'utf8'});
  rows.push({n,target:'php-container',resolver:'current',...JSON.parse(result)});
 }
 fs.writeFileSync('output/playwright/goiy-performance/dns.json',JSON.stringify(rows,null,2));console.log(rows);
})().catch(e=>{console.error(e.code||e.name);process.exitCode=1});
