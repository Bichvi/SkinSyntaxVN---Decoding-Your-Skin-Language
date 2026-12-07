<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/MascotDeal.php';

/**
 * Đồng hồ chương trình cho phiên live mascot Syna (hàm thuần, không đụng DB/đồng hồ hệ thống).
 * `position` là bản PHP của `livePosition` trong frontend/public/assets/js/ai-idol-live.js.
 */
final class MascotLiveClock
{
    public static function position(int $now, int $startedAt, float $duration): float
    {
        if (!is_finite($duration) || $duration <= 0) {
            return 0.0;
        }
        $elapsed = (float) ($now - $startedAt);
        if ($elapsed <= 0) {
            return 0.0;
        }
        $pos = fmod($elapsed, $duration);

        return $pos < 0 ? 0.0 : $pos;
    }

    /** product_id của đoạn kind=product có start <= position < end, hoặc null. */
    public static function currentProduct(array $campaign, int $now): ?string
    {
        $segments = self::segments($campaign);
        if ($segments === null) {
            return null;
        }
        $started = self::ts($campaign['started_at_ts'] ?? 0);
        $ends = self::ts($campaign['ends_at_ts'] ?? 0);
        if ($now < $started || ($ends > 0 && $now >= $ends)) {
            return null;
        }
        $pos = self::position($now, $started, (float) ($campaign['duration_seconds'] ?? 0));
        foreach ($segments as $seg) {
            if ($seg['kind'] === 'product' && $seg['product_id'] !== '' && $seg['start'] <= $pos && $pos < $seg['end']) {
                return $seg['product_id'];
            }
        }

        return null;
    }

    /**
     * @return array{opens_at:int, closes_at:int}|null null khi sản phẩm không có đoạn nào trong program.
     */
    public static function dealWindow(array $campaign, string $productId, int $soPhutMo): ?array
    {
        $started = self::ts($campaign['started_at_ts'] ?? 0);
        $ends = self::ts($campaign['ends_at_ts'] ?? 0);
        $segments = self::segments($campaign);
        if ($segments === null) {
            return ['opens_at' => $started, 'closes_at' => $ends];
        }
        $first = null;
        foreach ($segments as $seg) {
            if ($seg['kind'] === 'product' && $seg['product_id'] === $productId) {
                if ($first === null || $seg['start'] < $first) {
                    $first = $seg['start'];
                }
            }
        }
        if ($first === null) {
            return null;
        }
        $opens = $started + (int) floor($first);

        return ['opens_at' => $opens, 'closes_at' => min($opens + max(0, $soPhutMo) * 60, $ends)];
    }

    /**
     * @return array{open:bool, upcoming:bool, closes_in:int}
     */
    public static function dealState(array $campaign, array $deal, int $now): array
    {
        $closed = ['open' => false, 'upcoming' => false, 'closes_in' => 0];
        if (strtoupper((string) ($campaign['status'] ?? '')) !== 'LIVE' || empty($deal['active'])) {
            return $closed;
        }
        $window = self::dealWindow($campaign, (string) ($deal['product_id'] ?? ''), (int) ($deal['so_phut_mo'] ?? 0));
        if ($window === null) {
            return $closed;
        }
        $remaining = (new MascotDeal(null))->counts($deal, $now)['remaining'];
        if ($remaining <= 0) {
            return $closed;
        }
        if ($now < $window['opens_at']) {
            return ['open' => false, 'upcoming' => true, 'closes_in' => 0];
        }
        if ($now >= $window['closes_at']) {
            return $closed;
        }

        return ['open' => true, 'upcoming' => false, 'closes_in' => $window['closes_at'] - $now];
    }

    /**
     * Chuẩn hóa program; null khi thiếu hoặc không có đoạn hợp lệ nào (định dạng cũ/sai dạng).
     *
     * @return list<array{kind:string, product_id:string, start:float, end:float}>|null
     */
    private static function segments(array $campaign): ?array
    {
        $program = $campaign['program'] ?? null;
        if (!is_array($program)) {
            return null;
        }
        $out = [];
        foreach ($program as $seg) {
            if (!is_array($seg)) {
                continue;
            }
            $start = $seg['start'] ?? null;
            $end = $seg['end'] ?? null;
            if (!is_numeric($start) || !is_numeric($end) || !is_string($seg['kind'] ?? null)) {
                continue;
            }
            $start = (float) $start;
            $end = (float) $end;
            if (!is_finite($start) || !is_finite($end) || $end <= $start) {
                continue;
            }
            $pid = $seg['product_id'] ?? '';
            $out[] = [
                'kind' => (string) $seg['kind'],
                'product_id' => is_scalar($pid) ? (string) $pid : '',
                'start' => $start,
                'end' => $end,
            ];
        }

        return $out === [] ? null : $out;
    }

    private static function ts($v): int
    {
        return is_numeric($v) ? (int) $v : 0;
    }
}
