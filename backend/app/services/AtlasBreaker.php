<?php
/**
 * Circuit breaker for MongoDB server-selection failures.
 * Once Atlas is unreachable, later calls (this request and, via Redis, other requests
 * for a short TTL) fail instantly instead of each waiting for serverSelectionTimeoutMS.
 */
final class AtlasBreaker
{
    private const KEY = 'atlas:breaker:open';
    private const TTL = 15;

    private static ?bool $open = null;
    private static bool $tripped = false;

    public static function isSelectionFailure(Throwable $e): bool
    {
        if (self::isDnsFailure($e)) return true;
        if ($e instanceof \MongoDB\Driver\Exception\ConnectionTimeoutException) {
            return true;
        }
        return $e instanceof \MongoDB\Driver\Exception\ConnectionException
            && stripos($e->getMessage(), 'No suitable servers') !== false;
    }

    public static function isDnsFailure(Throwable $e): bool
    {
        return $e instanceof \MongoDB\Driver\Exception\Exception
            && preg_match('/Failed to look up (?:SRV|TXT) record/i', $e->getMessage()) === 1;
    }

    public static function trippedThisRequest(): bool
    {
        return self::$tripped;
    }

    public static function isOpen(): bool
    {
        if (self::$tripped) {
            return true;
        }
        if (self::$open !== null) {
            return self::$open;
        }
        self::$open = false;
        try {
            if (class_exists('CacheService')) {
                self::$open = (bool)CacheService::getInstance()->get(self::KEY, false);
            }
        } catch (Throwable $ignored) {
            self::$open = false;
        }
        return self::$open;
    }

    public static function trip(Throwable $e): void
    {
        if (self::$tripped) {
            return;
        }
        self::$tripped = true;
        self::$open = true;
        $ttl = self::isDnsFailure($e) ? 3 : self::TTL;
        error_log(json_encode(['event'=>'atlas_breaker_tripped','error_class'=>get_class($e),
            'error_code'=>(int)$e->getCode(),'dns'=>self::isDnsFailure($e),'ttl'=>$ttl]));
        try {
            if (class_exists('CacheService')) {
                CacheService::getInstance()->set(self::KEY, 1, $ttl);
            }
        } catch (Throwable $ignored) {
        }
    }
}
