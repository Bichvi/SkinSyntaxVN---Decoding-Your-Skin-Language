<?php
// Redis microbenchmark: one owned ephemeral key, no FLUSHDB/global mutation.
if(PHP_SAPI!=='cli'||getenv('SS_HOME_PROFILE_FIXTURE')!=='1')exit;
require __DIR__.'/../vendor/autoload.php';
$redis=new Predis\Client('redis://skinsyntax-redis:6379/0');$key='ss-home-pipeline:redis-probe:'.getmypid();$times=['set'=>[],'get'=>[]];
try{
 $redis->ping();
 for($i=0;$i<30;$i++){
  $t=hrtime(true);$redis->setex($key,30,str_repeat('x',256));$times['set'][]=(hrtime(true)-$t)/1e6;
  $t=hrtime(true);if(strlen($redis->get($key))!==256)throw new RuntimeException('Redis roundtrip failed');$times['get'][]=(hrtime(true)-$t)/1e6;
 }
 $out=[];foreach($times as $name=>$values){sort($values);$out[$name]=['median_ms'=>round($values[15],3),'p95_ms'=>round($values[28],3),'n'=>30];}
 echo json_encode($out).PHP_EOL;
}finally{$redis->del([$key]);}
require __DIR__.'/../app/services/CacheService.php';
$down=new CacheService('redis','redis://127.0.0.1:1/0','ss-home-pipeline:connection-refused:'.getmypid().':');
$value=$down->rememberPublicData('catalog:fixture',5,5,static fn()=>['source'=>'authoritative-fixture']);
if($value!==['source'=>'authoritative-fixture'] || $down->isAvailable())throw new RuntimeException('Redis outage fallback failed');
echo "PASS a real refused Redis socket falls back without blocking content\n";
