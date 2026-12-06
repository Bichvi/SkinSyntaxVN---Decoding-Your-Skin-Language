<?php
declare(strict_types=1);

/** Public menu metadata only; article bodies and authorization remain live reads. */
final class ContentNavigationCache
{
    public static function read(string $part, callable $load): mixed
    {
        if (!class_exists('CacheService')) require_once __DIR__ . '/CacheService.php';
        // Cache false/empty topics too. A cold menu must not force an Atlas
        // connection on every otherwise fully cached storefront response.
        $entry = CacheService::getInstance()->rememberPublicData(
            'catalog:cms:' . $part, 30, 120,
            static fn(): array => ['value' => $load()]
        );
        return $entry['value'];
    }

    public static function invalidate(): void
    {
        if (!class_exists('CacheService')) require_once __DIR__ . '/CacheService.php';
        // Includes an in-flight lease, so a reader cannot republish a value
        // computed before this write. Existing failed-invalidation bypass applies.
        CacheService::getInstance()->deleteByPattern('catalog:cms:*');
    }
}
