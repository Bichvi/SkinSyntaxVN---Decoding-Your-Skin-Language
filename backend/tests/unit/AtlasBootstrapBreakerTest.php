<?php
require __DIR__.'/../../vendor/autoload.php';
require __DIR__.'/../../app/services/CacheService.php';
require __DIR__.'/../../app/services/AtlasBreaker.php';
final class BootstrapBreakerCache extends CacheService {
 public array $values=[];public int $ttl=0;
 public function get(string $key,mixed $default=null):mixed{return $this->values[$key]??$default;}
 public function set(string $key,mixed $value,?int $ttl=null):bool{$this->ttl=$ttl??0;$this->values[$key]=$value;return true;}
}
$cache=new BootstrapBreakerCache('none',null,'ss-goiy-breaker-unit:');
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,$cache);
$dns=new MongoDB\Driver\Exception\InvalidArgumentException('Failed to parse URI: Failed to look up SRV record canary-private.invalid');
if(!AtlasBreaker::isDnsFailure($dns)||!AtlasBreaker::isSelectionFailure($dns))throw new RuntimeException('SRV outage not recognized');
foreach([new MongoDB\Driver\Exception\InvalidArgumentException('Invalid projection option'),new RuntimeException('Failed to look up SRV record')] as $error)if(AtlasBreaker::isSelectionFailure($error))throw new RuntimeException('Programming errors must not open the breaker');
$log=tempnam(sys_get_temp_dir(),'ss-goiy-breaker-log-');$old=ini_set('error_log',$log);
try {
 AtlasBreaker::trip($dns);
 if(!AtlasBreaker::isOpen()||$cache->ttl!==3)throw new RuntimeException('DNS breaker must use a short TTL');
 if(str_contains(file_get_contents($log),'canary-private'))throw new RuntimeException('Sensitive error message logged');
 foreach(['open'=>null,'tripped'=>false] as $name=>$value)(new ReflectionProperty(AtlasBreaker::class,$name))->setValue(null,$value);
 $cache->values=[];AtlasBreaker::trip(new MongoDB\Driver\Exception\ConnectionTimeoutException('Synthetic selection failure'));
 if($cache->ttl!==15)throw new RuntimeException('Existing server-selection TTL changed');
 echo "PASS DNS classification, 3s DNS lease, existing 15s selection lease, redacted logging\n";
}finally{ini_set('error_log',$old);unlink($log);}
