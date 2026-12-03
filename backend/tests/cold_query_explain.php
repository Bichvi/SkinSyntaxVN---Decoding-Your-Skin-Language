<?php
// Opt-in Atlas read-only diagnostics: same public sections/facet commands, no DDL.
if(PHP_SAPI!=='cli'||getenv('SS_COLD_READ_AUDIT')!=='1')exit(2);
putenv('CACHE_PREFIX=ss-home-pipeline:cc-explain-'.bin2hex(random_bytes(5)).':');
require __DIR__.'/../vendor/autoload.php';require __DIR__.'/MongoReadOnlyProfile.php';
require __DIR__.'/../app/config/db.php';$db=$pdo;unset($client,$mongoClient);
require __DIR__.'/../app/models/SanPham.php';
$monitor=new class implements MongoDB\Driver\Monitoring\CommandSubscriber {
 public array $commands=[];private array $pending=[];
 public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event):void {
  $name=$event->getCommandName();if(!in_array($name,['find','aggregate'],true))return;
  $original=(array)$event->getCommand();$command=[$name=>$original[$name]];
  foreach(['filter','projection','sort','limit','pipeline'] as $key)if(isset($original[$key]))$command[$key]=$original[$key];
  if($name==='aggregate')$command['cursor']=new stdClass();
  $calls=[];foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,25) as $frame)if(($frame['class']??'')==='SanPham')$calls[]=$frame['function'];
  $this->pending[$event->getRequestId()]=['command'=>$command,'collection'=>$original[$name],'caller'=>$calls[0]??'unknown'];
 }
 public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event):void {
  $id=$event->getRequestId();if(!isset($this->pending[$id]))return;
  $row=$this->pending[$id];unset($this->pending[$id]);$row['driver_ms']=$event->getDurationMicros()/1000;$row['reply_bytes']=strlen(json_encode($event->getReply()));$this->commands[]=$row;
 }
 public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event):void {unset($this->pending[$event->getRequestId()]);}
};
MongoDB\Driver\Monitoring\addSubscriber($monitor);
$cache=CacheService::getInstance();
try {
 $model=new SanPham($pdo);$model->publicRecommendationSections(6);$model->catalogFacets('','','',[]);
 $rows=[];
 foreach($monitor->commands as $captured){
  $start=microtime(true);$explain=$pdo->command(['explain'=>$captured['command'],'verbosity'=>'executionStats','maxTimeMS'=>10000])->toArray();
  $stats=[];$stages=[];$walk=static function($item)use(&$walk,&$stats,&$stages):void {
   foreach((array)$item as $key=>$value){
    if($key==='executionStats')$stats[]=array_intersect_key((array)$value,array_flip(['executionTimeMillis','nReturned','totalDocsExamined','totalKeysExamined']));
    if($key==='stage'&&is_string($value))$stages[$value]=true;
    if(is_array($value)||is_object($value))$walk($value);
   }
  };$walk($explain);
  $rows[]=['command'=>array_key_first($captured['command']),'collection'=>$captured['collection'],'caller'=>$captured['caller'],'driver_ms'=>round($captured['driver_ms'],3),'reply_bytes'=>$captured['reply_bytes'],'explain_wall_ms'=>round((microtime(true)-$start)*1000,3),'execution_stats'=>$stats,'stages'=>array_keys($stages)];
 }
 echo json_encode(['mode'=>DB_MODE,'blocked_attempts'=>MongoCollectionGuard::$blockedWrites,'read_only'=>true,'rows'=>$rows],JSON_PRETTY_PRINT).PHP_EOL;
}finally{$cache->deleteByPattern('*');MongoDB\Driver\Monitoring\removeSubscriber($monitor);}
