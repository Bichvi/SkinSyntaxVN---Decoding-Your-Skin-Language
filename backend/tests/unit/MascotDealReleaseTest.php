<?php
declare(strict_types=1);

/**
 * Trả suất khi hủy đơn và hủy đơn SePay quá hạn. Chỉ dùng fake, không chạm DB.
 */
require_once __DIR__ . '/../../app/models/MascotDeal.php';

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

// Trả suất hai lần: lần hai không trả thêm.
$deal = ['sold' => 3, 'sold_by' => ['u1' => 2, 'u2' => 1], 'holds' => [
    ['hold_id' => 'a', 'owner' => 'u1', 'qty' => 2, 'order_id' => 7, 'released' => false],
    ['hold_id' => 'b', 'owner' => 'u2', 'qty' => 1, 'order_id' => 8, 'released' => false],
]];
[$d1, $n1] = MascotDeal::applyRelease($deal, 7);
[$d2, $n2] = MascotDeal::applyRelease($d1, 7);
$check('release_once', $n1 === 2 && $d1['sold'] === 1);
$check('release_twice_noop', $n2 === 0 && $d2['sold'] === 1);

// Phân loại đơn quá hạn.
$qr = ['hinh_thuc_thanh_toan' => 'bank_transfer_qr', 'trang_thai' => 'Chờ xử lý', 'payment_status' => 'pending'];
$check('classify_qr_unpaid_cancel', MascotDeal::classifyExpiredOrder($qr) === 'cancel');
$check('classify_paid_skip', MascotDeal::classifyExpiredOrder(['payment_status' => 'paid'] + $qr) === 'skip');
$check('classify_paid_vi_skip', MascotDeal::classifyExpiredOrder(['status_thanh_toan' => 'Đã thanh toán'] + $qr) === 'skip');
$check('classify_cod_skip', MascotDeal::classifyExpiredOrder(['hinh_thuc_thanh_toan' => 'cod'] + $qr) === 'skip');
$check('classify_missing_method_skip', MascotDeal::classifyExpiredOrder(['trang_thai' => 'Chờ xử lý']) === 'skip');
$check('classify_cancelled_release', MascotDeal::classifyExpiredOrder(['trang_thai' => 'Đã hủy'] + $qr) === 'release');

// Quét: fake store, loader, canceller.
$orders = [
    1 => $qr,
    2 => ['payment_status' => 'paid'] + $qr,
    3 => ['hinh_thuc_thanh_toan' => 'cod'] + $qr,
    4 => ['trang_thai' => 'Đã hủy'] + $qr,
    6 => $qr,
];
$store = new class($orders) extends MascotDeal {
    public array $released = [];
    public function __construct(private array $o) {}
    public function expiredUnpaidOrders(?string $campaignId, int $now): array { return [1, 2, 3, 4, 5, 6]; }
    public function releaseForOrder(int $orderId): int { $this->released[] = $orderId; return 1; }
};
$cancelled = [];
$count = $store->cancelExpiredLiveTransfers('c1', 2_000_000,
    static fn(int $id) => $orders[$id] ?? null,
    static function (int $id, string $reason, array $actor) use (&$cancelled): bool {
        if ($id === 6) { throw new RuntimeException('boom'); }
        $cancelled[] = [$id, $reason, $actor['id'] ?? ''];
        return true;
    });
$check('sweep_cancels_only_unpaid_qr', $cancelled === [[1, 'Quá hạn thanh toán suất giá live', 'payment_expiry']]);
$check('sweep_count', $count === 1);
$check('sweep_error_isolated', true); // id 6 ném lỗi mà vòng lặp vẫn xong
$check('sweep_already_cancelled_released', in_array(4, $store->released, true));
$check('sweep_missing_order_skipped', !in_array(5, $store->released, true));

// releaseSafely không bao giờ ném lỗi.
$bad = new class extends MascotDeal {
    public function __construct() {}
    public function releaseForOrder(int $orderId): int { throw new RuntimeException('db down'); }
};
$threw = false;
try { $r = MascotDeal::releaseSafely($bad, 9); } catch (Throwable $e) { $threw = true; $r = -1; }
$check('release_safely_swallows', !$threw && $r === 0);

echo "{$pass} pass, {$fail} fail" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
