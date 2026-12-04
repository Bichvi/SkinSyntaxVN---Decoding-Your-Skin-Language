<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_perf_fixture'
    || getenv('REDIS_URL') !== 'redis://admin-demo-redis:6379/0') throw new RuntimeException('Local fixture required.');
require_once __DIR__ . '/../../vendor/autoload.php';
define('CACHE_DRIVER', 'valkey');
define('VALKEY_URL', 'redis://admin-demo-redis:6379/0');
require_once __DIR__ . '/../../app/services/CacheService.php';
require_once __DIR__ . '/../../app/controllers/QuanTriController.php';
function current_user(): array { return $GLOBALS['fixtureUser']; }
function current_role(): string { return $GLOBALS['fixtureRole']; }
$GLOBALS['fixtureUser'] = ['ma_nv' => 1];
$GLOBALS['fixtureRole'] = 'admin';
$method = new ReflectionMethod(QuanTriController::class, 'operationalSnapshot');
$controller = (new ReflectionClass(QuanTriController::class))->newInstanceWithoutConstructor();
$scope = 'fixture-' . bin2hex(random_bytes(12));
$calls = 0;
$objectId = new MongoDB\BSON\ObjectId();
$load = static function () use (&$calls, $objectId): array {
    return ['version' => ++$calls, 'document' => new MongoDB\Model\BSONDocument(['_id' => $objectId])];
};
$read = static fn($filters = []) => $method->invoke($controller, $scope, $filters, 1, $load);
if (!CacheService::getInstance()->isAvailable()) throw new RuntimeException('Fixture Redis unavailable.');
$a = $read();
CacheService::resetInstance(); // Prove shared Redis hit across separate request-local caches.
$b = $read();
if ($calls !== 1 || (string)$b['document']['_id'] !== (string)$objectId) throw new RuntimeException('Cache hit/BSON roundtrip failed.');
$read(['date' => '2026-12-01']);
$GLOBALS['fixtureRole'] = 'nhanvien'; $read();
$GLOBALS['fixtureUser'] = ['ma_nv' => 2]; $read();
if ($calls !== 4) throw new RuntimeException('Filters/role/user isolation failed.');
usleep(1200000);
CacheService::resetInstance(); $read();
if ($calls !== 5) throw new RuntimeException('TTL failed.');
$_GET['cache'] = 'off'; CacheService::resetInstance(); $read(); $read();
if ($calls !== 7) throw new RuntimeException('Unavailable cache fallback failed.');
echo "PASS shared Redis hit, BSON roundtrip, filter/role/user isolation, TTL, disabled fallback\n";
