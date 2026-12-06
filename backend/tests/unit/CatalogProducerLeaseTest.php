<?php
require_once __DIR__.'/../../app/services/CacheService.php';
final class ExpiringCatalogRedis {
    public int $now=0;
    private array $data=[];
    public function seed(string $key,string $value,int $ttl=300):void {$this->data[$key]=[$value,$this->now+$ttl];}
    public function get(string $key):?string {if(($this->data[$key][1]??0)<=$this->now)unset($this->data[$key]);return $this->data[$key][0]??null;}
    public function remove(string $key):void {unset($this->data[$key]);}
    public function executeRaw(array $args):mixed {
        if($args[0]==='SET'){
            [, $key,$value,$nx,$ex,$ttl]=$args;
            if($nx!=='NX'||$ex!=='EX'||(int)$ttl>180)throw new RuntimeException('Lease must stay bounded');
            if($this->get($key)!==null)return null;$this->seed($key,$value,(int)$ttl);return 'OK';
        }
        if($args[2]==='1'){
            [$key,$owner]=array_slice($args,3,2);if($this->get($key)!==$owner)return 0;
            if(count($args)===5 || $args[6]===''){$this->remove($key);return 1;}
            $this->seed($key,$args[6],(int)$args[5]);return 1;
        }
        [, , ,$key,$lock,$owner,$expected,$ttl,$value]=$args;
        if($this->get($lock)!==$owner || $this->get($key)!==$expected)return 0;
        $this->seed($key,$value,(int)$ttl);return 1;
    }
}
$cache=new class('redis','','lease-test:') extends CacheService {public function isBypassedDueToFailedInvalidation(string $key):bool{return false;}};
$redis=new ExpiringCatalogRedis();
foreach(['client'=>$redis,'isAvailable'=>true,'connectionAttempted'=>true]as $name=>$value)(new ReflectionProperty(CacheService::class,$name))->setValue($cache,$value);
$check=static function(string $label,bool $ok):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;};
$reads=0;$value=['items'=>['catalog-frame']];
$producer=static function()use($redis,&$reads,$value):array{$reads++;$redis->now+=48;return $value;};
$cache->rememberCatalogPage('catalog:slow',300,$producer);$cache->clearL1();
$check('48-second catalog producer is persisted and reused',$cache->rememberCatalogPage('catalog:slow',300,$producer)===$value && $reads===1);
$old=['items'=>['old']];$redis->seed('lease-test:catalog:refresh',json_encode(['__ss_cached_data'=>$old]));$cache->clearL1();
$check('60-second refresh completes before its safety lease expires',$cache->refreshIfCurrent('catalog:refresh',$old,static function()use($redis,$value):array{$redis->now+=60;return [$value,300];}));
$check('completed long refresh releases its own lock',$redis->get('lease-test:lock:refresh:catalog:refresh')===null);
$cache->clearL1();$cache->rememberCatalogPage('catalog:invalidated',300,static function()use($redis,$value):array{$redis->now+=48;$redis->remove('lease-test:catalog:invalidated');return $value;});
$check('invalidation during a long producer still prevents stale refill',$redis->get('lease-test:catalog:invalidated')===null);
$cache->clearL1();$cache->rememberCatalogPage('catalog:replacement',300,static function()use($redis,$value):array{$redis->now+=48;$redis->seed('lease-test:catalog:replacement','new-owner');return $value;});
$check('a long producer cannot replace a newer owner',$redis->get('lease-test:catalog:replacement')==='new-owner');
