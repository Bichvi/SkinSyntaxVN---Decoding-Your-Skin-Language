<?php
// Read-only page profiler. Use an isolated CACHE_PREFIX and a development database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../app/services/ProductQueryCache.php';
if (getenv('PROFILE_REDIS') !== '1') {
    ProductQueryCache::setDirectory(sys_get_temp_dir() . '/ss-perf-' . hash('sha256', getenv('CACHE_PREFIX') ?: 'audit'));
}
$monitor = new class implements MongoDB\Driver\Monitoring\CommandSubscriber {
    public array $commands = [];
    public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event): void {}
    public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event): void {}
    public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event): void {
        $name = $event->getCommandName();
        $this->commands[$name]['count'] = ($this->commands[$name]['count'] ?? 0) + 1;
        $this->commands[$name]['ms'] = ($this->commands[$name]['ms'] ?? 0) + $event->getDurationMicros()/1000;
    }
};
MongoDB\Driver\Monitoring\addSubscriber($monitor);
parse_str($argv[1] ?? 'r=home', $_GET);
$_SERVER += ['REQUEST_METHOD'=>'GET','SCRIPT_NAME'=>'/index.php','REQUEST_URI'=>'/index.php?' . ($argv[1] ?? ''),'HTTP_HOST'=>'localhost','HTTP_SEC_PURPOSE'=>'prefetch'];
$start = microtime(true);
ob_start(static fn($html) => '');
register_shutdown_function(static function () use ($monitor,$start): void {
    fwrite(STDERR,json_encode(['route'=>$_GET['r'] ?? 'home','ms'=>round((microtime(true)-$start)*1000,2),
        'mongo'=>$monitor->commands,'cache'=>class_exists('CacheService') ? CacheService::getInstance()->getMetrics() : []]) . PHP_EOL);
});
require __DIR__ . '/../public/index.php';
