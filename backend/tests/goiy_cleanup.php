<?php
// Only namespaces created by the opt-in goiy audit. No global flush/session deletion.
if(PHP_SAPI!=='cli'||getenv('SS_GOIY_FIXTURE')!=='1')exit(2);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/../app/services/CacheService.php';
$count=0;
$cache=new CacheService('redis','redis://redis:6379/0','ss-home-pipeline:');
if(!$cache->ping())throw new RuntimeException('Existing local Redis required for verified cleanup');
foreach(['gp-*','gl-*'] as $pattern)$count+=$cache->deleteByPattern($pattern);
$browser=new CacheService('redis','redis://redis:6379/0','ss-goiy-browser-20261203:');
$count+=$browser->deleteByPattern('*');
$files=0;
foreach(['/tmp/ss-home-profile-gp-*.json','/tmp/ss-home-profile-gl-*.json','/tmp/ss-simple-profile-gp-*.json','/tmp/ss-simple-profile-gl-*.json'] as $pattern)foreach(glob($pattern)?:[] as $file)if(is_file($file)&&unlink($file))$files++;
echo json_encode(['owned_cache_entries_deleted'=>$count,'owned_trace_files_deleted'=>$files,'global_flush'=>false,'sessions_deleted'=>false]).PHP_EOL;
