<?php
// Refused local socket, synthetic data only; never stops shared Redis or reads Mongo.
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../app/services/CacheService.php';
$cache=new CacheService('redis','redis://127.0.0.1:1/0','ssperf-outage:'.getmypid().':');
$calls=0;
$start=microtime(true);
$value=$cache->rememberPublicData('catalog:fixture',30,30,static function() use (&$calls):array {
    $calls++;return ['synthetic'=>true];
});
if ($value!==['synthetic'=>true] || $calls!==1 || microtime(true)-$start>5) throw new RuntimeException('Read fallback failed');
echo "PASS Redis connection refusal falls back to the producer within the deadline\n";
