<?php
// Synthetic order events only; no database or Redis connection.
require_once __DIR__ . '/../app/services/CatalogEvents.php';
final class SanPham {
    public static array $invalidated = [];
    public static bool $fail = false;
    public static function invalidateProductCache($id): void {
        if (self::$fail) throw new RuntimeException('Synthetic cache outage');
        self::$invalidated[] = $id;
    }
}
final class StockCacheRedis extends RedisLite {
    public array $events = [];
    public function __construct() { parent::__construct('redis://127.0.0.1:1'); }
    public function xadd(string $stream, array $fields, int $maxlen = self::STREAM_MAXLEN): ?string {
        $this->events[] = $fields;
        return '1-0';
    }
}
$check = static function(string $name, bool $ok): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    echo 'PASS ' . $name . PHP_EOL;
};
$redis = new StockCacheRedis();
$check('order stock edge invalidates public product data',
    CatalogEvents::publish(CatalogEvents::TYPE_STOCK,'synthetic',['source'=>'order'],$redis)
    && SanPham::$invalidated === ['synthetic']);
$check('admin mutation does not duplicate its own invalidation',
    CatalogEvents::publish(CatalogEvents::TYPE_STOCK,'synthetic',['source'=>'admin'],$redis)
    && count(SanPham::$invalidated) === 1);
SanPham::$fail = true;
$check('cache outage cannot prevent the existing order event',
    CatalogEvents::publish(CatalogEvents::TYPE_STOCK,'synthetic',['source'=>'order'],$redis)
    && count($redis->events) === 3);
