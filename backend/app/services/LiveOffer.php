<?php

require_once __DIR__ . '/../models/PhienLive.php';

final class LiveOffer {
    public static function openDeals(array $live, int $now): array {
        $deals = array_filter($live['danh_sach_deal'] ?? [], static function (array $deal) use ($now): bool {
            $start = (int)($deal['starts_at'] ?? 0);
            $end = (int)($deal['ends_at'] ?? 0);
            return ($start === 0 || $start <= $now) && ($end === 0 || $now < $end);
        });
        $pinned = (string)($live['ma_san_pham_ghim'] ?? '');
        $start = strtotime((string)($live['deal_bat_dau'] ?? '')) ?: 0;
        $end = strtotime((string)($live['deal_ket_thuc'] ?? '')) ?: 0;
        if ($pinned !== '' && empty($live['pin_waiting_for_live']) && $start <= $now && ($end === 0 || $now < $end)) {
            array_unshift($deals, [
                'deal_id' => 'pinned', 'ma_san_pham' => $pinned,
                'gia_uu_dai_live' => $live['gia_uu_dai_live'] ?? 0,
                'so_luong_kho_deal' => $live['so_luong_kho_deal'] ?? 0, 'ends_at' => $end,
            ]);
        }
        return $deals;
    }

    public static function find(array $live, string $productId, int $now, string $dealId = ''): ?array {
        if (($live['status'] ?? '') !== 'live') return null;
        foreach (self::openDeals($live, $now) as $deal) {
            if ((string)($deal['ma_san_pham'] ?? '') !== $productId) continue;
            if ($dealId === '' || $dealId === (string)($deal['deal_id'] ?? '')) return $deal;
        }
        return null;
    }

    /** Mã chủ suất giữ: cùng quy tắc LiveController::mascotOwnerId (ma_kh rồi id). */
    public static function mascotOwnerId(?array $user = null): string {
        if ($user === null) {
            $user = function_exists('current_user') ? (current_user() ?? []) : [];
        }
        return trim((string)($user['ma_kh'] ?? $user['id'] ?? ''));
    }

    /** Kho suất mascot; $db có thể là CommerceSessionDatabase nên luôn lấy database thật. */
    public static function mascotStore($db) {
        require_once __DIR__ . '/../models/MascotDeal.php';
        if (is_object($db) && method_exists($db, 'raw')) $db = $db->raw();
        return new MascotDeal($db);
    }

    /**
     * Giá live mascot: chỉ khi chính $owner đang giữ suất còn hạn cho sản phẩm và qty <= số suất giữ.
     * Giá lấy từ hold (đã chụp lúc giữ), không dùng $_SESSION['live_cart_offers'].
     */
    public static function mascotPricing($db, string $productId, int $qty, array $pricing, string $owner, ?int $now = null, $store = null): array {
        if ($owner === '' || $qty < 1) return $pricing;
        try {
            $store = $store ?: self::mascotStore($db);
            $hold = $store->activeHoldForOwner($owner, $productId, $now ?? time());
        } catch (Throwable $error) {
            error_log('Mascot cart pricing unavailable: ' . get_class($error));
            return $pricing;
        }
        if (!$hold || $qty > (int)($hold['qty'] ?? 0)) return $pricing;
        $price = (int)round((float)($hold['gia_live'] ?? 0));
        if ($price <= 0 || $price >= (int)$pricing['effective_price']) return $pricing;
        $pricing['effective_price'] = $price;
        $pricing['is_live_offer'] = true;
        $pricing['is_mascot_live'] = true;
        $pricing['mascot_hold_id'] = (string)($hold['hold_id'] ?? '');
        return $pricing;
    }

    /**
     * Sửa số lượng dòng giỏ đang giữ suất. Trả ['allowed'=>bool,'message'=>string,'hold'=>?array].
     * Không có suất: allowed=true. Tăng quá suất: bị từ chối. Giảm: changeHoldQty. Bỏ dòng ($qty=0): trả suất.
     */
    public static function mascotCartChange($db, string $owner, string $productId, int $qty, ?int $now = null, $store = null): array {
        $result = ['allowed' => true, 'message' => '', 'hold' => null];
        if ($owner === '') return $result;
        $now = $now ?? time();
        try {
            $store = $store ?: self::mascotStore($db);
            $hold = $store->activeHoldForOwner($owner, $productId, $now);
            if (!$hold) return $result;
            $result['hold'] = $hold;
            $held = (int)($hold['qty'] ?? 0);
            if ($qty > $held) {
                return ['allowed' => false, 'message' => 'Giá live chỉ áp dụng cho số suất bạn đang giữ.', 'hold' => $hold];
            }
            if ($qty < $held) {
                $store->changeHoldQty((string)($hold['hold_id'] ?? ''), $owner, max(0, $qty), $now);
            }
        } catch (Throwable $error) {
            error_log('Mascot cart change failed: ' . get_class($error));
        }
        return $result;
    }

    /** Giỏ thanh toán có dòng giá live mascot (hold còn hạn, qty <= suất giữ, còn hiệu lực)? */
    public static function hasMascotLine($db, string $owner, array $items, ?int $now = null, $store = null): bool {
        foreach ($items as $productId => $qty) {
            $pricing = self::mascotPricing($db, (string)$productId, (int)$qty, ['effective_price' => PHP_INT_MAX], $owner, $now, $store);
            if (!empty($pricing['is_mascot_live'])) return true;
        }
        return false;
    }

    public static function cartPricing($db, string $productId, int $qty, array $pricing, ?string $owner = null, ?int $now = null, $store = null): array {
        $reference = $_SESSION['live_cart_offers'][$productId] ?? null;
        if ($owner !== null && $owner !== '') {
            $mascot = self::mascotPricing($db, $productId, $qty, $pricing, $owner, $now, $store);
            if (!empty($mascot['is_mascot_live'])) return $mascot;
        }
        if (($reference['kind'] ?? '') === 'mascot') return $pricing;
        if (($reference['quantity'] ?? 0) < $qty) return $pricing;
        try {
            $live = (new PhienLive($db))->findById((string)$reference['room']);
            $deal = $live ? self::find($live, $productId, time(), (string)$reference['deal']) : null;
        } catch (Throwable $error) {
            error_log('Live cart pricing unavailable: ' . get_class($error));
            return $pricing;
        }
        $limit = (int)($deal['so_luong_kho_deal'] ?? 0);
        $price = (int)round((float)($deal['gia_uu_dai_live'] ?? 0));
        if (($limit > 0 && $qty > $limit) || $price <= 0 || $price >= (int)$pricing['effective_price']) {
            return $pricing;
        }
        $pricing['effective_price'] = $price;
        $pricing['is_live_offer'] = true;
        return $pricing;
    }
}
