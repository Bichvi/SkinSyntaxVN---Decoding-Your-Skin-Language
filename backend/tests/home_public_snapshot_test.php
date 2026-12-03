<?php
// Local Mongo + isolated keys in existing Redis. No database writes.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
function fastcgi_finish_request(): bool { return true; }
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../app/services/CacheService.php';
require __DIR__.'/../app/controllers/HomeController.php';
$cache=new CacheService('redis','redis://redis:6379/0','ssperf-home-snapshot:'.getmypid().':');
if(!$cache->ping())throw new RuntimeException('Existing Redis required');
(new ReflectionProperty(CacheService::class,'instance'))->setValue(null,$cache);
$db=(new MongoDB\Client('mongodb://skinsyntax-mongo:27017'))->selectDatabase('skinsyntax');
$monitor=new class implements MongoDB\Driver\Monitoring\CommandSubscriber {
    public int $reads=0;
    public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event):void{$this->reads++;}
    public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event):void{}
    public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event):void{}
};
MongoDB\Driver\Monitoring\addSubscriber($monitor);
try{
    $controller=new HomeController($db);$primary=$controller->getHomepagePublicData(true);
    if(empty($primary['latest']) || !empty($primary['brand_cards']) || !empty($primary['primary_campaign']))throw new RuntimeException('Primary snapshot includes optional producers or lacks catalog');
    $before=$monitor->reads;$cache->clearL1();$again=$controller->getHomepagePublicData(true);
    if($monitor->reads!==$before)throw new RuntimeException('Warm primary read Mongo');
    if(json_encode($again['latest'])!==json_encode($primary['latest']))throw new RuntimeException('Warm primary payload changed');
    echo 'PASS primary Redis snapshot bypasses optional producers and warm Mongo reads'.PHP_EOL;
    $first=$controller->getHomepagePublicData();
    if(empty($first['latest']))throw new RuntimeException('Cold public snapshot is empty');
    $before=$monitor->reads;$cache->clearL1();$warm=$controller->getHomepagePublicData();
    if($monitor->reads!==$before || json_encode($first)!==json_encode($warm))throw new RuntimeException('Warm snapshot did not bypass Mongo');
    echo 'PASS Redis public home HIT returns the same payload with zero Mongo reads'.PHP_EOL;
    $before=$monitor->reads;$cache->clearL1();$ready=$controller->getHomepagePublicData(true);
    if(empty($ready['__public_ready']) || json_encode($ready['latest'])!==json_encode($first['latest']) || $monitor->reads!==$before)throw new RuntimeException('Primary did not reuse full snapshot');
    echo 'PASS primary reuses a ready full snapshot without querying Mongo'.PHP_EOL;
    $warm['__next_transition_ts']=time()-1;
    $cache->set('home:composite_public:v6',['items'=>$warm],300);$before=$monitor->reads;
    $fresh=$controller->getHomepagePublicData();
    if($monitor->reads<=$before || ($fresh['__next_transition_ts']??null)=== $warm['__next_transition_ts'])throw new RuntimeException('Campaign boundary did not rebuild');
    echo 'PASS flash campaign boundary overrides the cached snapshot TTL'.PHP_EOL;
    $fresh['__refresh_after']=time()-1;
    $cache->set('home:composite_public:v6',['items'=>$fresh],300);$cache->clearL1();$before=$monitor->reads;
    $stale=$controller->getHomepagePublicData();
    if($monitor->reads!==$before || $stale['__refresh_after']!==$fresh['__refresh_after'])throw new RuntimeException('Home SWR waited for Mongo');
    AfterResponse::run();$cache->clearL1();$refreshed=$cache->get('home:composite_public:v6');
    if(($refreshed['items']['__refresh_after']??0)<=time() || $monitor->reads<=$before)throw new RuntimeException('Deferred home refresh did not publish');
    echo 'PASS public home serves stale immediately and publishes its deferred refresh'.PHP_EOL;
}finally{$cache->deleteByPattern('*');}
