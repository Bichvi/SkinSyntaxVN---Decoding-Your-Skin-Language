<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/RewardLedger.php';
require_once __DIR__ . '/RewardRules.php';

use MongoDB\BSON\UTCDateTime;

final class ProductReviewReward
{
    public const BASE_XU = 100;
    public const BONUS_XU = 50;
    public const MIN_DETAIL_CHARACTERS = 100;

    public function __construct(private $db) {}

    public static function enabled(): bool
    {
        return (function_exists('ss_env') ? ss_env('PRODUCT_REVIEW_XU_ENABLED') : getenv('PRODUCT_REVIEW_XU_ENABLED')) === '1';
    }

    public static function amount(string $content, array $images): int
    {
        $characters = mb_strlen(preg_replace('/[\p{Z}\s]+/u', '', $content) ?? '', 'UTF-8');
        return self::BASE_XU
            + ($characters >= self::MIN_DETAIL_CHARACTERS ? self::BONUS_XU : 0)
            + ($images !== [] ? self::BONUS_XU : 0);
    }

    /** Settle only a committed review that opted into the new recovery flow. */
    public function settle(string $purchaseKey, int $customerId): int
    {
        if (!self::enabled()) return 0;
        $filter = [
            '_id' => $purchaseKey, 'ma_khach_hang' => $customerId,
            'review_source' => 'customer_order', 'xu_reward_status' => 'pending',
        ];
        $review = $this->db->danh_gia_san_pham->findOne($filter, ['projection' => [
            'ma_danh_gia' => 1, 'ma_san_pham' => 1, 'ma_hoa_don' => 1,
            'ma_chi_tiet_hoa_don' => 1, 'ngay_danh_gia' => 1, 'xu_reward_amount' => 1,
        ]]);
        if (!$review) return 0;
        $date = $review['ngay_danh_gia'] ?? null;
        $orderId = (string)($review['ma_hoa_don'] ?? '');
        $itemId = (string)($review['ma_chi_tiet_hoa_don'] ?? '');
        $reviewId = (int)($review['ma_danh_gia'] ?? 0);
        $productId = (string)($review['ma_san_pham'] ?? '');
        if (!$date instanceof UTCDateTime || $customerId <= 0 || $reviewId <= 0 || $productId === ''
            || $orderId === '' || $itemId === '' || $purchaseKey !== (new DanhGia($this->db))->reviewPurchaseKey($orderId, $itemId)) {
            throw new UnexpectedValueException('Invalid committed review reward reference');
        }

        $ledger = new RewardLedger($this->db, false);
        $sourceKey = 'review:' . $purchaseKey;
        $reward = $ledger->award([
            'customer_id' => (string)$customerId,
            'ma_kh' => $customerId,
            'source' => 'review',
            'source_key' => $sourceKey,
            'amount_xu' => in_array($review['xu_reward_amount'] ?? null, [100, 150, 200], true)
                ? $review['xu_reward_amount'] : self::BASE_XU,
            'date_vn' => RewardRules::dateVn($date->toDateTime()->getTimestamp()),
            'meta' => ['review_id' => $reviewId, 'product_id' => $productId],
        ]);
        $status = match ($reward['code'] ?? '') {
            'OK', 'DUPLICATE' => 'granted',
            'DAILY_CAP_REACHED' => $ledger->hasKey($sourceKey) ? 'granted' : 'capped',
            default => throw new RuntimeException('Review reward settlement rejected'),
        };
        $this->db->danh_gia_san_pham->updateOne($filter, ['$set' => ['xu_reward_status' => $status]]);
        return (int)$reward['xu_awarded'];
    }
}
