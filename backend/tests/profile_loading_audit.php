<?php
// CLI-only, no query values, credentials, identities or raw documents in output.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../vendor/autoload.php';
$monitor=new class implements MongoDB\Driver\Monitoring\CommandSubscriber {
    private array $running=[];
    public array $commands=[];
    public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event):void {
        $command=$event->getCommand();$name=$event->getCommandName();
        $calls=[];
        foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,35) as $frame){
            if(str_contains(str_replace('\\','/',$frame['file']??''),'/app/'))$calls[]=($frame['class']??'').'::'.($frame['function']??'');
        }
        $this->running[$event->getRequestId()]=[$name,is_string($command->$name??null)?$command->$name:'',implode(' > ',array_slice($calls,0,9))];
    }
    public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event):void {
        $info=$this->running[$event->getRequestId()]??[];unset($this->running[$event->getRequestId()]);
        $this->commands[]=['command'=>$info[0]??'','collection'=>$info[1]??'','callers'=>$info[2]??'','ms'=>round($event->getDurationMicros()/1000,2)];
    }
    public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event):void {unset($this->running[$event->getRequestId()]);}
};
MongoDB\Driver\Monitoring\addSubscriber($monitor);
parse_str($argv[1]??'r=home',$_GET);
$_SERVER+=['REQUEST_METHOD'=>'GET','SCRIPT_NAME'=>'/index.php','HTTP_HOST'=>'localhost',
    'REQUEST_URI'=>'/index.php?'.($argv[1]??'r=home'),'HTTP_SEC_PURPOSE'=>'prefetch'];
$start=microtime(true);ob_start(static fn($html)=>'');
register_shutdown_function(static function() use($monitor,$start):void {
    fwrite(STDERR,json_encode(['ms'=>round((microtime(true)-$start)*1000,2),'mongo'=>$monitor->commands,
        'cache'=>class_exists('CacheService')?CacheService::getInstance()->getMetrics():[]]).PHP_EOL);
});
require __DIR__.'/../public/index.php';
