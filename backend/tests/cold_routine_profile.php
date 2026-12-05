<?php
// Opt-in, read-only public catalog benchmark. Never loads a real account.
if (PHP_SAPI !== 'cli' || getenv('SS_COLD_ROUTINE_PROBE') !== '1') exit(1);
$mode=$argv[1]??'baseline';$nonce=$argv[2]??'';
if(!in_array($mode,['baseline','zlib','snappy','secondary','candidate'],true)||!preg_match('/^[a-z0-9-]{1,50}$/D',$nonce))throw new RuntimeException('Explicit probe mode/namespace required');
$appRoot=getenv('SS_COLD_PROBE_ROOT')?:dirname(__DIR__);
require $appRoot.'/vendor/autoload.php';
require $appRoot.'/app/config/config.php';
require getenv('SS_COLD_PROBE_GUARD')?:$appRoot.'/tests/MongoReadOnlyProfile.php';
require $appRoot.'/app/config/db.php';
require getenv('SS_COLD_PROBE_MODEL')?:$appRoot.'/app/models/GoiYContentBased.php';
require $appRoot.'/app/services/StorefrontLoadingShell.php';
$options=['serverSelectionTryOnce'=>false,'serverSelectionTimeoutMS'=>3000,'connectTimeoutMS'=>3000];
if($mode==='zlib')$options['compressors']='zlib';
if($mode==='snappy')$options['compressors']='snappy,zstd,zlib';
if($mode==='secondary')$options['readPreference']='secondaryPreferred';
$probeClient=new MongoDB\Client(MONGO_URI,$options);
$probeDb=new MongoDatabaseCompat($probeClient->selectDatabase(MONGO_DB_NAME));
$cache=new CacheService(prefix:'ss-home-pipeline:cold-routine-probe:'.$nonce.':'.$mode.':');
if(!$cache->isAvailable())throw new RuntimeException('Isolated Redis required');
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,$cache);
$monitor=new class implements MongoDB\Driver\Monitoring\CommandSubscriber {
    public array $commands=[];
    public array $fences=[];
    public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event):void {
        if($event->getCommandName()==='aggregate') {
            $command=$event->getCommand();
            $this->fences[]=['after_cluster_time'=>isset($command->readConcern->afterClusterTime),'majority'=>($command->readConcern->level??null)==='majority','session'=>isset($command->lsid)];
        }
    }
    public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event):void {
        $reply=$event->getReply();$batch=$reply->cursor->firstBatch??$reply->cursor->nextBatch??[];
        $this->commands[]=['name'=>$event->getCommandName(),'ms'=>round($event->getDurationMicros()/1000,2),'rows'=>count((array)$batch),'reply_bytes'=>strlen(json_encode($reply))];
    }
    public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event):void {$this->commands[]=['name'=>$event->getCommandName(),'failed'=>true];}
};
MongoDB\Driver\Monitoring\addSubscriber($monitor);
$before=StorefrontLoadingShell::catalogRevision();$started=microtime(true);
$model=new GoiYContentBased($probeDb);
$rows=$model->recommendFromPost(['skin_type'=>'Da dầu','concerns'=>['mụn'],'is_routine'=>true,'routine_alternatives'=>3],28);
echo json_encode(['mode'=>$mode,'ms'=>round((microtime(true)-$started)*1000,2),'scored'=>$model->lastScoredCount(),'returned'=>count($rows),
    'result_sha256'=>hash('sha256',serialize($rows)),'catalog_before'=>$before,'catalog_after'=>StorefrontLoadingShell::catalogRevision(),
    'commands'=>$monitor->commands,'fences'=>$monitor->fences,'blocked_writes'=>MongoCollectionGuard::$blockedWrites,'cache'=>$cache->getMetrics()],JSON_UNESCAPED_SLASHES),PHP_EOL;
