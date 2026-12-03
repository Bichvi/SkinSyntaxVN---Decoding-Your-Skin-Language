<?php
// Read-only guest profiling; isolated Redis namespace. Never logs identities/documents.
if(PHP_SAPI!=='cli' && !(PHP_SAPI==='cli-server' && getenv('SS_HOME_PROFILE_FIXTURE')==='1' && getenv('DB_MODE')==='local')
 && !(PHP_SAPI==='fpm-fcgi' && getenv('SS_HOME_PROFILE_FCGI')==='1')){http_response_code(404);exit;}
if(PHP_SAPI!=='cli'){
 $case=$_SERVER['HTTP_X_HOME_AUDIT_CASE']??'default';
 if(!preg_match('/^[a-z0-9-]{1,70}$/D',$case))throw new RuntimeException('Invalid audit case');
 $partition=(getenv('SS_GOIY_FIXTURE')==='1' && getenv('DB_MODE')==='local')?(getenv('SS_GOIY_CACHE_PARTITION')?:$case):$case;
 if(!preg_match('/^[a-z0-9-]{1,70}$/D',$partition))throw new RuntimeException('Invalid audit partition');
 putenv('CACHE_PREFIX=ss-home-pipeline:'.$partition.':');
 putenv('SS_SIMPLE_RCM_PROFILE_FILE=/tmp/ss-simple-profile-'.$partition.'.json');
 if(isset($_GET['__home_profile_report__'])){
  $route=$_GET['report_route']??'home';if(!preg_match('/^[a-z0-9_]{1,60}$/D',$route)){http_response_code(400);exit;}
  header('Content-Type: application/json');header('Cache-Control: no-store');$file='/tmp/ss-home-profile-'.$case.'-'.$route.'.json';
  if(is_file($file))readfile($file);else{http_response_code(404);echo '{}';}exit;
 }
}
putenv('SS_STOREFRONT_PROFILE=1');
$_SERVER['REQUEST_TIME_FLOAT']=microtime(true);
require __DIR__.'/../vendor/autoload.php';
if(PHP_SAPI==='fpm-fcgi' && in_array(getenv('SS_COLD_SNAPSHOT'),['baseline','candidate','final-before','final-after'],true)){
 $snapshotRoot=in_array(getenv('SS_COLD_SNAPSHOT'),['final-before','final-after'],true)?'/tmp/ss-'.getenv('SS_COLD_SNAPSHOT'):'/tmp/ss-cold-'.getenv('SS_COLD_SNAPSHOT');
 define('VIEW_DIR',$snapshotRoot.'/frontend/views');
}
require __DIR__.'/../app/config/config.php';
require __DIR__.'/../app/services/StorefrontTiming.php';
require __DIR__.'/../app/services/CacheService.php';
if(PHP_SAPI==='fpm-fcgi' && getenv('SS_HOME_PROFILE_FCGI')==='1' && isset($_GET['__cold_index_probe'])) {
 require __DIR__.'/../app/models/ProductVideo.php';require __DIR__.'/../app/models/VideoRewardCampaign.php';
 $fake=new class {public int $indexes=0;public function __get($name){return $this;}public function createIndex(...$args){$this->indexes++;}};
 new ProductVideo($fake);new VideoRewardCampaign($fake);
 header('Content-Type: application/json');echo json_encode(['index_calls'=>$fake->indexes,'sapi'=>PHP_SAPI]);exit;
}
// Production data is observed through the existing dev FPM only. Refuse Mongo
// mutations in this profiling entrypoint, including deferred analytics/DDL.
if(PHP_SAPI==='fpm-fcgi' && getenv('SS_HOME_PROFILE_FCGI')==='1') require __DIR__.'/MongoReadOnlyProfile.php';
class HomeProfileCache extends CacheService {
 public function get(string $key,mixed $default=null):mixed{return StorefrontTiming::measure('cache.get',fn()=>parent::get($key,$default));}
 public function set(string $key,mixed $value,?int $ttl=null):bool{return StorefrontTiming::measure('cache.set',fn()=>parent::set($key,$value,$ttl));}
 public function mget(array $keys,mixed $default=null):array{return StorefrontTiming::measure('cache.mget',fn()=>parent::mget($keys,$default));}
}
$prefix=getenv('CACHE_PREFIX');
if(!str_starts_with($prefix?:'','ss-home-pipeline:'))throw new RuntimeException('Isolated CACHE_PREFIX required');
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,new HomeProfileCache(prefix:$prefix));
if(CacheService::getInstance()->formatKey('__probe')!==$prefix.'__probe')throw new RuntimeException('Profiling cache must be isolated');
if(isset($_GET['__goiy_cache_probe'])){
 header('Content-Type: application/json');echo json_encode(['isolated'=>CacheService::getInstance()->formatKey('__probe')===$prefix.'__probe','available'=>CacheService::getInstance()->isAvailable()]);exit;
}
$monitor=new class implements MongoDB\Driver\Monitoring\CommandSubscriber {
 public array $rows=[];private array $pending=[];
 public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event):void{
  $name=$event->getCommandName();$cmd=$event->getCommand();$calls=[];
  foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,30) as $f)if(str_contains($f['file']??'','/app/'))$calls[]=($f['class']??'').'::'.($f['function']??'');
  $this->pending[$event->getRequestId()]=['command'=>$name,'collection'=>is_string($cmd->$name??null)?$cmd->$name:(string)($cmd->collection??''),'connection_id'=>(string)$event->getServerConnectionId(),'calls'=>array_slice($calls,0,10),'start_ms'=>round((microtime(true)-$_SERVER['REQUEST_TIME_FLOAT'])*1000,2)];
 }
 public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event):void{
  $row=$this->pending[$event->getRequestId()]??[];unset($this->pending[$event->getRequestId()]);
  $row['ms']=round($event->getDurationMicros()/1000,3);
  if(getenv('SS_HOME_PROFILE_LIGHT')==='1'){$this->rows[]=$row;return;}
  $reply=$event->getReply();$batch=$reply->cursor->firstBatch??$reply->cursor->nextBatch??[];
  $row['returned']=count((array)$batch);$row['reply_bytes']=strlen(json_encode($reply));
  $sizes=[];foreach($batch as $doc)foreach((array)$doc as $field=>$value)$sizes[$field]=($sizes[$field]??0)+strlen(json_encode($value));
  arsort($sizes);$row['largest_fields']=array_slice($sizes,0,8,true);$this->rows[]=$row;
 }
 public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event):void{
  $row=$this->pending[$event->getRequestId()]??[];unset($this->pending[$event->getRequestId()]);
  $error=$event->getError();$row+=['ms'=>round($event->getDurationMicros()/1000,3),'failed'=>true,'error_class'=>get_class($error),'error_code'=>$error->getCode()];$this->rows[]=$row;
 }
};
MongoDB\Driver\Monitoring\addSubscriber($monitor);
if(PHP_SAPI==='fpm-fcgi' && getenv('SS_HOME_PROFILE_FCGI')==='1') {
 require_once __DIR__.'/../app/config/db.php';
 $db=$pdo; // Legacy models using the global DB get the same read-only facade.
 unset($client,$mongoClient);
}
// Only a trusted FastCGI test invocation may initialize a synthetic session.
// The normal application auth/account guards still execute on measured pages.
if(PHP_SAPI==='fpm-fcgi' && getenv('SS_GOIY_FIXTURE')==='1' && isset($_GET['__goiy_session_init'])){
 if(getenv('DB_MODE')!=='local')throw new RuntimeException('Local fixture mode required');
 require_once __DIR__.'/../app/config/db.php';require_once __DIR__.'/../app/services/AccountAccess.php';
 if(DB_MODE!=='local'||MONGO_DB_NAME!=='skinsyntax'||!in_array(parse_url(MONGO_URI,PHP_URL_HOST),['mongodb','skinsyntax-mongo'],true))throw new RuntimeException('Only the local snapshot is allowed');
 $actor=getenv('SS_GOIY_ACTOR');$staff=$actor==='admin';if(!in_array($actor,['guest','member','admin'],true))throw new RuntimeException('Invalid test actor');
 session_start();$_SESSION=[];
 if($actor!=='guest'){
  $collection=$staff?'nhan_vien':'nguoidung';$field=$staff?'ma_nv':'id';$id=$staff?998042:998041;
  $row=$pdo->$collection->findOne([$field=>$id,'is_test_account'=>true,'acceptance_run'=>'goiy-performance-20261203']);
  if(!$row)throw new RuntimeException('Owned fixture identity required');$row=(array)$row;
  $_SESSION['user']=['id'=>$staff?'staff-'.$id:$id,'email'=>$row['email'],'ho_ten'=>$row['ho_ten'],'role'=>$staff?'admin':'khach_hang','vai_tro'=>$staff?'admin':'khach_hang'];
  if($staff)$_SESSION['user']['ma_nv']=$id;
  $_SESSION['auth_context']=(new AccountAccess($pdo))->contextForAccount($collection,$row);
 }
 session_write_close();header('Content-Type: application/json');header('Cache-Control: no-store');echo json_encode(['ok'=>true,'actor'=>$actor]);exit;
}
if(PHP_SAPI==='fpm-fcgi' && getenv('SS_HOME_PROFILE_FCGI')==='1' && isset($_GET['__cold_metadata_prewarm'])) {
 require_once __DIR__.'/../app/config/db.php';require_once __DIR__.'/../app/models/SanPham.php';
 $start=microtime(true);$counts=(new SanPham($pdo))->prewarmPublicLookupMetadata();
 header('Content-Type: application/json');header('Cache-Control: no-store');
 echo json_encode(['counts'=>$counts,'ms'=>round((microtime(true)-$start)*1000,2),'mongo_count'=>count($monitor->rows),'db_mode'=>DB_MODE]);exit;
}
$control=PHP_SAPI==='cli'?($argv[1]??'normal'):'normal';
if($control==='rcm-off')StorefrontTiming::control('home.rcm',static fn()=>[]);
if($control==='profile-off')StorefrontTiming::control('home.profile',static fn()=>null);
if($control==='chatbot-off'){
 StorefrontTiming::control('view.chatbot',static fn()=>null);StorefrontTiming::control('view.support_chat',static fn()=>null);
}
if(PHP_SAPI==='cli' && getenv('HOME_PROFILE_USER')==='member'){
 if(getenv('SS_HOME_PROFILE_FIXTURE')!=='1'||getenv('DB_MODE')!=='local')throw new RuntimeException('Member profiling requires isolated local fixture');
 session_start();$_SESSION['user']=['id'=>998031,'email'=>'home.pipeline@profile.skinsyntax.test','ho_ten'=>'Home pipeline fixture','role'=>'khach_hang'];
}
if(PHP_SAPI==='cli')parse_str($argv[2]??'r=home',$_GET);
$_SERVER['SCRIPT_FILENAME']=realpath(__DIR__.'/../public/index.php');
$_SERVER+=['REQUEST_METHOD'=>'GET','SCRIPT_NAME'=>'/index.php','HTTP_HOST'=>'localhost','REQUEST_URI'=>'/index.php?r=home','HTTP_PURPOSE'=>'prefetch'];
if(PHP_SAPI==='cli')ob_start(static fn($html)=>'');
$emit=static function(string $phase)use($monitor,$control){
 static $responseMs=null;
 if($phase==='response')$responseMs=round((microtime(true)-$_SERVER['REQUEST_TIME_FLOAT'])*1000,2);
 $rows=$monitor->rows;$spans=StorefrontTiming::spans();
 $report=json_encode(['phase'=>$phase,'control'=>$control,'db_mode'=>defined('DB_MODE')?DB_MODE:getenv('DB_MODE'),'authenticated'=>!empty($_SESSION['user']),'process_id'=>getmypid(),'response_ms'=>$responseMs,'blocked_mongo_writes'=>property_exists('MongoCollectionGuard','blockedWrites')?MongoCollectionGuard::$blockedWrites:0,'total_ms'=>round((microtime(true)-$_SERVER['REQUEST_TIME_FLOAT'])*1000,2),
  'mongo_ms'=>round(array_sum(array_column($rows,'ms')),2),'mongo_count'=>count($rows),'mongo'=>$rows,'spans'=>$spans,'cache'=>CacheService::getInstance()->getMetrics()],JSON_UNESCAPED_SLASHES).PHP_EOL;
 if(PHP_SAPI==='cli')fwrite(STDERR,$report);
 else{
  $case=$_SERVER['HTTP_X_HOME_AUDIT_CASE']??'default';$route=preg_replace('/[^a-z0-9_]/','',(string)($_GET['r']??'home'));
  if(isset($_GET['sale_toast']))$route.='_toast';
  if(isset($_GET['home_graph_fragment']))$route.='_graph';
  if(isset($_GET['home_sections_fragment']))$route.='_sections';
  file_put_contents('/tmp/ss-home-profile-'.$case.'-'.$route.'.json',$report);
 }
};
register_shutdown_function(static function()use($emit){$emit('response');register_shutdown_function(static fn()=> $emit('final'));});
require __DIR__.'/../public/index.php';
