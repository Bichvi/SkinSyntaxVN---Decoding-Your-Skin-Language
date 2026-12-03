<?php
// Read-only CLI profiler. Reports aggregate timings without queries or identities.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/vendor/autoload.php';
$subscriber = new class implements MongoDB\Driver\Monitoring\CommandSubscriber {
    public array $commands = [];
    private array $collections = [];
    public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event): void {
        $command = $event->getCommand();
        $name = $event->getCommandName();
        $this->collections[$event->getRequestId()] = is_string($command->$name ?? null) ? $command->$name : '';
    }
    public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event): void {
        $name = $event->getCommandName() . ':' . ($this->collections[$event->getRequestId()] ?? '');
        unset($this->collections[$event->getRequestId()]);
        $this->commands[$name]['count'] = ($this->commands[$name]['count'] ?? 0) + 1;
        $this->commands[$name]['ms'] = ($this->commands[$name]['ms'] ?? 0) + $event->getDurationMicros()/1000;
    }
    public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event): void {}
};
MongoDB\Driver\Monitoring\addSubscriber($subscriber);
parse_str($argv[1] ?? 'r=home', $_GET);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/index.php?' . ($argv[1] ?? 'r=home');
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['HTTP_SEC_PURPOSE'] = 'prefetch';
$start = microtime(true);
ob_start(static fn($body) => '');
register_shutdown_function(static function () use ($subscriber, $start): void {
    $cacheStart = microtime(true);
    $cacheReady = class_exists('CacheService') && CacheService::getInstance()->ping();
    $cacheMs = (microtime(true)-$cacheStart)*1000;
    fwrite(STDERR, json_encode(['total_ms'=>(microtime(true)-$start)*1000, 'redis_ping_ms'=>$cacheMs, 'redis_ok'=>$cacheReady,
        'mongo'=>$subscriber->commands, 'cache'=>class_exists('CacheService') ? CacheService::getInstance()->getMetrics() : []]) . PHP_EOL);
});
require dirname(__DIR__) . '/public/index.php';
