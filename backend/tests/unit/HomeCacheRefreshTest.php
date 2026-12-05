<?php

require_once __DIR__ . '/../../app/services/CacheService.php';

final class HomeCacheRedisFixture
{
    public array $entries = [];
    public ?int $ttl = null;

    public function get(string $key): ?string
    {
        return $this->entries[$key] ?? null;
    }

    public function executeRaw(array $args): string|int|null
    {
        if ($args[0] === 'SET') {
            [, $key, $owner, $condition, $expiry, $seconds] = $args;
            if ([$condition, $expiry] !== ['NX', 'EX'] || !ctype_digit((string)$seconds) || (int)$seconds<1 || (int)$seconds>180) {
                throw new LogicException('Refresh must use a bounded Redis lock.');
            }
            if (isset($this->entries[$key])) {
                return null;
            }
            $this->entries[$key] = $owner;
            return 'OK';
        }

        if ($args[2] === '1' && count($args) === 5) {
            [, , , $key, $owner] = $args;
            if ($this->get($key) !== $owner) return 0;
            unset($this->entries[$key]);return 1;
        }
        if ($args[2] === '1') {
            [, , , $key, $owner, $ttl, $value] = $args;
            if ($this->get($key) !== $owner) return 0;
            if ($value === '') {
                unset($this->entries[$key]);
                return 0;
            }
            $this->ttl = (int)$ttl;
            $this->entries[$key] = $value;
            return 1;
        }
        [, , , $key, $lock, $owner, $expected, $ttl, $value] = $args;
        if ($this->get($lock) !== $owner || $this->get($key) !== $expected) {
            return 0;
        }
        $this->ttl = (int)$ttl;
        $this->entries[$key] = $value;
        return 1;
    }
}

$cache = new class('redis', '', 'test:') extends CacheService {
    public function isBypassedDueToFailedInvalidation(string $key): bool
    {
        return false;
    }
};
$redis = new HomeCacheRedisFixture();
foreach (['client' => $redis, 'isAvailable' => true, 'connectionAttempted' => true] as $name => $value) {
    (new ReflectionProperty(CacheService::class, $name))->setValue($cache, $value);
}

$key = 'home:sample';
$full = 'test:' . $key;
$lock = 'test:lock:refresh:' . $key;
$old = ['latest' => ['old']];
$fresh = ['latest' => ['new']];
$seed = json_encode(['__ss_cached_data' => $old]);
$build = static fn(): array => [$fresh, 29];
$check = static function (string $label, bool $ok): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if (!$ok) {
        exit(1);
    }
};

$redis->entries = [$full => $seed];
$check('refresh replaces the expected entry with the supplied TTL',
    $cache->refreshIfCurrent($key, $old, $build)
    && $redis->ttl === 29
    && json_decode($redis->get($full), true)['__ss_cached_data'] === $fresh);
$check('completed refresh releases its own lease immediately', $redis->get($lock) === null);

$built = false;
$redis->entries = [$full => $seed, $lock => 'worker-2'];
$check('a second worker skips building when the lock is held',
    !$cache->refreshIfCurrent($key, $old, static function () use (&$built, $build): array {
        $built = true;
        return $build();
    }) && !$built);

$redis->entries = [$full => $seed];
$check('invalidation during rebuild cannot restore the deleted entry',
    !$cache->refreshIfCurrent($key, $old, static function () use ($redis, $full, $build): array {
        unset($redis->entries[$full]);
        return $build();
    }) && $redis->get($full) === null);

$redis->entries = [$full => $seed];
$check('a worker that loses its lease cannot replace the current entry',
    !$cache->refreshIfCurrent($key, $old, static function () use ($redis, $lock, $build): array {
        $redis->entries[$lock] = 'replacement-worker';
        return $build();
    }) && $redis->get($full) === $seed && $redis->get($lock) === 'replacement-worker');

$key = 'catalog:page';
$full = 'test:' . $key;
$listing = ['items' => [['id' => 7]], 'total' => 1];
$reads = 0;
$load = static function () use (&$reads, $listing): array { $reads++; return $listing; };
$redis->entries = [];
$cache->clearL1();
$check('catalog miss writes one entry for its requested TTL', $cache->rememberCatalogPage($key, 300, $load) === $listing
    && $redis->ttl === 300 && $reads === 1);
$cache->clearL1();
$check('catalog Redis hit avoids the producer', $cache->rememberCatalogPage($key, 300, $load) === $listing && $reads === 1);
$redis->entries = [];
$cache->clearL1();
$check('catalog invalidation during load prevents a stale refill',
    $cache->rememberCatalogPage($key, 300, static function () use ($redis, $full, $listing): array {
        unset($redis->entries[$full]);
        return $listing;
    }) === $listing && $redis->get($full) === null);
$redis->entries = [$full => 'catalog-loading:other-worker'];
$cache->clearL1();
$check('catalog waiter falls back without overwriting another worker',
    $cache->rememberCatalogPage($key, 300, $load) === $listing && $redis->get($full) === 'catalog-loading:other-worker');
