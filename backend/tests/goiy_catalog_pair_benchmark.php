<?php
// Sequential, alternating A/B on the SAME connection/data. No Mongo writes/DDL.
if(PHP_SAPI!=='cli'||getenv('SS_GOIY_WIRE_AUDIT')!=='1')exit(2);
require __DIR__.'/../app/config/db.php';require __DIR__.'/../app/models/SanPham.php';
$prefix='ss-goiy-pair:'.bin2hex(random_bytes(5)).':';
$cache=new CacheService(prefix:$prefix);(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,$cache);
$model=new SanPham($pdo);
$monitor=new class implements MongoDB\Driver\Monitoring\CommandSubscriber {
 public array $rows=[];
 public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $e):void{}
 public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $e):void{}
 public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $e):void{
  $r=$e->getReply();$this->rows[]=['ms'=>$e->getDurationMicros()/1000,'bytes'=>strlen(json_encode($r)),'records'=>count((array)($r->cursor->firstBatch??$r->cursor->nextBatch??[]))];
 }
};MongoDB\Driver\Monitoring\addSubscriber($monitor);
$old=static fn()=>['best_seller'=>$model->getBestSellerProducts([],6),'top_rated'=>$model->getTopRatedProducts([],6),'discount'=>$model->getDiscountProducts([],6),'most_viewed'=>$model->getMostViewedProducts([],6),'new'=>$model->getNewProducts([],6)];
$new=static fn()=>$model->publicRecommendationSections(6);
$results=[];$hash=null;
try {
 for($round=0;$round<5;$round++)foreach($round%2?['after','before']:['before','after'] as $variant){
  $cache->deleteByPattern('*');$cache->clearL1();SanPham::clearLookupCache();$monitor->rows=[];
  $start=microtime(true);$value=$variant==='before'?$old():$new();$ms=(microtime(true)-$start)*1000;
  $digest=hash('sha256',json_encode($value));if($hash!==null&&$hash!==$digest)throw new RuntimeException('Output changed during comparison');$hash=$digest;
  $results[]=['mode'=>DB_MODE,'round'=>$round,'variant'=>$variant,'ms'=>round($ms,3),'mongo_ms'=>round(array_sum(array_column($monitor->rows,'ms')),3),'commands'=>count($monitor->rows),'reply_bytes'=>array_sum(array_column($monitor->rows,'bytes')),'records'=>array_sum(array_column($monitor->rows,'records')),'same_records_and_order'=>true];
 }
 echo json_encode($results,JSON_PRETTY_PRINT).PHP_EOL;
}finally{$cache->deleteByPattern('*');}
