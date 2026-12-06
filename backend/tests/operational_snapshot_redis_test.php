<?php
// Synthetic data only. No DB bootstrap, accounts, files or application invalidation.
if(PHP_SAPI!=='cli'||getenv('SS_OPERATIONAL_CACHE_TEST')!=='1')exit(2);
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/../app/services/CacheService.php';
require __DIR__.'/../app/controllers/QuanTriController.php';
function current_user():array{return ['id'=>'ssperf-operational-fixture'];}
function current_role():string{return 'admin';}
class TrackedOperationalRedis extends CacheService {
 public string $lastKey='';
 public function rememberCatalogPage(string $key,int $ttl,callable $load,int $waitMs=150):array {
  $this->lastKey=$key;return parent::rememberCatalogPage($key,$ttl,$load,$waitMs);
 }
}
$prefix='ssperf-operational:'.bin2hex(random_bytes(8)).':';
$cache=new TrackedOperationalRedis(prefix:$prefix);
if(!$cache->isAvailable())throw new RuntimeException('Configured Redis required');
if($cache->formatKey('probe')!==$prefix.'probe')throw new RuntimeException('Isolated namespace required');
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,$cache);
$controller=(new ReflectionClass(QuanTriController::class))->newInstanceWithoutConstructor();
$method=new ReflectionMethod(QuanTriController::class,'operationalSnapshot');
$reads=0;$number=100;
$load=static function()use(&$reads,&$number):array{$reads++;return ['value'=>$number,'date'=>new MongoDB\BSON\UTCDateTime(0)];};
$call=static function()use($method,$controller,$load,$cache):array{$cache->clearL1();return $method->invoke($controller,'fixture',[],30,$load);};
$check=static function(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;};
try {
 $check($call()['value']===100 && $call()['value']===100 && $reads===1,'Redis snapshot HIT avoids the producer');
 $key=$cache->lastKey;$entry=$cache->get($key);$entry['__fresh_until']=time()-1;$cache->set($key,$entry,150);
 $number=200;$t=microtime(true);$old=$call();
 $check($old['value']===100 && $reads===1 && microtime(true)-$t<0.2,'Redis stale response precedes refresh');
 AfterResponse::run();
 $check($call()['value']===200 && $reads===2,'Redis refresh supplies the next request with updated data');
 $entry=$cache->get($key);$entry['__fresh_until']=time()-1;$cache->set($key,$entry,150);
 $check($cache->get('lock:refresh:'.$key)===null,'completed Redis refresh releases its lease');
 $number=300;$_SERVER['HTTP_X_SS_REVALIDATE']='1';
 $new=$call();unset($_SERVER['HTTP_X_SS_REVALIDATE']);
 $check($new['value']===300 && $new['date'] instanceof MongoDB\BSON\UTCDateTime && $reads===3,'explicit Redis revalidation returns new BSON data');
 $cache->clearL1();$entry=$cache->get($key);$entry['__fresh_until']=time()-1;$cache->set($key,$entry,150);
 $call();$cache->delete($key);AfterResponse::run();$cache->clearL1();
 $check($cache->get($key)===null,'queued Redis refresh cannot revive a deleted snapshot');
} finally {$cache->deleteByPattern('*');}
