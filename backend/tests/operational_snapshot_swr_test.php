<?php
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../app/services/CacheService.php';
require __DIR__.'/../app/controllers/QuanTriController.php';
$actor=['id'=>1,'role'=>'admin'];
function current_user(): array {return $GLOBALS['actor'];}
function current_role(): string {return $GLOBALS['actor']['role'];}
class OperationalSnapshotFixture extends CacheService {
 public array $entries=[];
 public bool $available=true;
 public function __construct(){}
 public function isAvailable():bool{return $this->available;}
 public function rememberCatalogPage(string $key,int $ttl,callable $load,int $waitMs=150):array{return $this->entries[$key]??=$load();}
 public function refreshIfCurrent(string $key,array $expected,callable $build):bool {
  if(($this->entries[$key]??null)!==$expected)return false;
  [$value,$ttl]=$build();$this->entries[$key]=$value;return true;
 }
}
$cache=new OperationalSnapshotFixture();
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,$cache);
$controller=(new ReflectionClass(QuanTriController::class))->newInstanceWithoutConstructor();
$method=new ReflectionMethod(QuanTriController::class,'operationalSnapshot');
$reads=0;$number=100;
$load=static function()use(&$reads,&$number):array{$reads++;return ['value'=>$number,'date'=>new MongoDB\BSON\UTCDateTime(0)];};
$call=static fn($scope='reports',$parameters=[])=>$method->invoke($controller,$scope,$parameters,30,$load);
$check=static function(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;};
$check($call()['value']===100 && $call()['value']===100 && $reads===1,'fresh snapshot reuses one producer');
$key=array_key_first($cache->entries);$cache->entries[$key]['__fresh_until']=time()-1;$number=200;
$check($call()['value']===100 && $call()['date'] instanceof MongoDB\BSON\UTCDateTime && $reads===1,'expired freshness returns existing BSON snapshot before recomputing');
$call();
AfterResponse::run();
$check($call()['value']===200 && $reads===2,'queued refresh updates once after the response');
$cache->entries[$key]['__fresh_until']=time()-1;$number=250;
$_SERVER['HTTP_X_SS_REVALIDATE']='1';
$check($call()['value']===250 && $reads===3,'explicit browser revalidation returns newly computed data');
unset($_SERVER['HTTP_X_SS_REVALIDATE']);
foreach(['__ss_admin_fresh','__ss_home_fresh'] as $marker){
 $cache->entries[$key]['__fresh_until']=time()-1;$number++;
 $_GET[$marker]='1';$check($call()['value']===$number,'saved-preview URL marker '.$marker.' returns newly computed data');unset($_GET[$marker]);
}
$cache->entries[$key]['__fresh_until']=time()-1;$call();unset($cache->entries[$key]);AfterResponse::run();
$check(!isset($cache->entries[$key]) && $reads===5,'deleted snapshot cannot be restored by queued refresh');
$call();$actor=['id'=>2,'role'=>'admin'];$call();$actor=['id'=>2,'role'=>'nhanvien'];$call();$call('reports',['start_date'=>'2026-12-01']);
$check(count($cache->entries)===4,'account, role and filter boundaries remain separate');
$cache->available=false;$number=300;
$before=$reads;$check($call()['value']===300 && $reads===$before+1,'cache unavailable falls back to current data');
