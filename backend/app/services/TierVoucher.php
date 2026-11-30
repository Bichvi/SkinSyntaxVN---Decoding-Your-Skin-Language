<?php
declare(strict_types=1);

require_once __DIR__ . '/OrderTabs.php';

use MongoDB\BSON\UTCDateTime;

final class TierVoucher
{
    public const TIERS = [
        'vip' => ['label' => 'VIP', 'spend' => 2000000, 'orders' => 3, 'discount' => 50000, 'minimum' => 200000],
        'diamond' => ['label' => 'Kim Cương', 'spend' => 10000000, 'orders' => 10, 'discount' => 100000, 'minimum' => 500000],
    ];
    public const CLAIM_WINDOW = 30 * 86400;
    public const USE_WINDOW = 7 * 86400;

    public function __construct(private $db) {}

    public static function isCode(string $code): bool
    {
        return preg_match('/^HANG-[A-F0-9]{24}$/iD', trim($code)) === 1;
    }

    public static function earnedAt(array $orders, int $now): array
    {
        $completed = [];
        foreach ($orders as $order) {
            if (OrderTabs::tabOf($order) !== 'hoan_thanh') continue;
            $date = $order['ngay_hoan_thanh'] ?? $order['thoi_gian_hoan_thanh'] ?? null;
            $at = $date instanceof UTCDateTime ? $date->toDateTime()->getTimestamp()
                : (is_string($date) && trim($date) !== '' ? strtotime($date) : false);
            // With an unknown completion date we cannot establish the first day the tier was earned.
            if (!$at || $at > $now) return [];
            $completed[] = ['at' => $at, 'spend' => max(0, (int)($order['tong_tien'] ?? 0))];
        }
        usort($completed, static fn(array $a, array $b): int => $a['at'] <=> $b['at']);
        $earned = [];
        $spend = 0;
        foreach ($completed as $index => $order) {
            $spend += $order['spend'];
            foreach (self::TIERS as $key => $tier) {
                if ($index + 1 >= $tier['orders'] && $spend >= $tier['spend']) {
                    $earned[$key] ??= $order['at'];
                }
            }
        }
        return $earned;
    }

    public function claim(int $customerId, string $tier, array $earned, int $now): bool
    {
        $at = $earned[$tier] ?? null;
        if ($customerId <= 0 || !isset(self::TIERS[$tier]) || $at === null || $now >= $at + self::CLAIM_WINDOW) return false;
        $id = $customerId . ':' . $tier;
        try {
            $this->db->membership_vouchers->updateOne(['_id' => $id], ['$setOnInsert' => [
                'tier' => $tier, 'customer_id' => $customerId, 'earned_at' => $at,
                'discount' => self::TIERS[$tier]['discount'], 'minimum' => self::TIERS[$tier]['minimum'],
                'code' => 'HANG-' . strtoupper(bin2hex(random_bytes(12))),
                'claimed_at' => $now, 'expires_at' => $now + self::USE_WINDOW,
                'used_at' => null,
            ]], ['upsert' => true]);
        } catch (\MongoDB\Driver\Exception\BulkWriteException $error) {
            if ((int)$error->getCode() !== 11000 || !$this->db->membership_vouchers->findOne(['_id' => $id])) throw $error;
        }
        return true;
    }

    public function wallet(int $customerId, int $now): array
    {
        $rows = [];
        foreach ($this->db->membership_vouchers->find(['customer_id' => $customerId]) as $row) {
            $tier = self::TIERS[$row['tier']] ?? null;
            if (!$tier) continue;
            $rows[$row['tier']] = [
                'campaign_name' => 'Voucher lên hạng ' . $tier['label'], 'discount_type' => 'fixed',
                'discount_value' => $row['discount'], 'min_order_amount' => $row['minimum'],
                'voucher_code' => $row['code'], 'status' => $row['used_at'] ? 'USED'
                    : ($row['expires_at'] <= $now ? 'EXPIRED' : 'AVAILABLE'),
                'claimed_at' => date('d/m/Y H:i', $row['claimed_at']), 'end_date' => date('d/m/Y H:i', $row['expires_at']),
                'is_tier_voucher' => true,
            ];
        }
        return $rows;
    }

    public function validate(string $code, int $subtotal, int $customerId): array
    {
        $row = $customerId > 0 ? $this->db->membership_vouchers->findOne([
            'code' => strtoupper(trim($code)), 'customer_id' => $customerId,
        ]) : null;
        $tier = $row ? (self::TIERS[$row['tier']] ?? null) : null;
        if (!$tier || $row['used_at'] || $row['expires_at'] <= time()) {
            return ['ok' => false, 'message' => 'Voucher lên hạng không khả dụng cho tài khoản này.'];
        }
        if ($subtotal < $row['minimum']) {
            return ['ok' => false, 'message' => 'Đơn hàng chưa đạt giá trị tối thiểu để dùng voucher lên hạng.'];
        }
        return [
            'ok' => true, 'message' => 'Đã áp dụng voucher lên hạng.', 'discount' => (int)$row['discount'],
            'voucher' => ['ma_code' => $row['code'], 'ten_voucher' => 'Voucher lên hạng ' . $tier['label']],
        ];
    }

    public function reserve(string $code, int $customerId, int $subtotal, int $discount, string $reservation): bool
    {
        $validated = $this->validate($code, $subtotal, $customerId);
        if (!$validated['ok'] || $validated['discount'] !== $discount) return false;
        $now = time();
        return $this->db->membership_vouchers->updateOne([
            'code' => $validated['voucher']['ma_code'], 'customer_id' => $customerId,
            'used_at' => null, 'expires_at' => ['$gt' => $now],
        ], ['$set' => ['used_at' => $now, 'reservation' => $reservation]])->getModifiedCount() === 1;
    }

    public function release(string $reservation): void
    {
        $this->db->membership_vouchers->updateOne(['reservation' => $reservation], [
            '$unset' => ['reservation' => 1], '$set' => ['used_at' => null],
        ]);
    }
}
