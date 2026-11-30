<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/services/TierVoucher.php';
require_once __DIR__ . '/../../app/services/ProductReviewReward.php';

function checkRewardRule(bool $condition, string $description): void
{
    if (!$condition) throw new RuntimeException($description);
    echo 'PASS ' . $description . PHP_EOL;
}

$now = time();
$orders = [];
for ($i = 0; $i < 10; $i++) {
    $orders[] = ['trang_thai' => 'Hoàn thành', 'tong_tien' => 1000000, 'ngay_hoan_thanh' => gmdate(DATE_ATOM, $now - 10000 + $i)];
}
$orders[] = ['trang_thai' => 'Đã hủy', 'tong_tien' => 90000000];
$earned = TierVoucher::earnedAt(array_reverse($orders), $now);
checkRewardRule($earned === ['vip' => $now - 9998, 'diamond' => $now - 9991], 'tier uses first completed order crossing both thresholds');
$missingDate = $orders;
unset($missingDate[0]['ngay_hoan_thanh']);
checkRewardRule(TierVoucher::earnedAt($missingDate, $now) === [], 'unknown completion date cannot invent eligibility');
checkRewardRule(TierVoucher::isCode('HANG-' . str_repeat('A', 24)) && !TierVoucher::isCode('HANG-SUMMER'), 'voucher routing is specific to generated codes');
checkRewardRule(ProductReviewReward::amount(str_repeat('ạ ', 99), []) === 100, 'whitespace does not qualify for detail bonus');
checkRewardRule(ProductReviewReward::amount(str_repeat('ạ ', 100), []) === 150, '100 Vietnamese characters qualify for detail bonus');
checkRewardRule(ProductReviewReward::amount('Nhận xét', ['stored.webp']) === 150, 'stored photo alone qualifies for photo bonus');
checkRewardRule(ProductReviewReward::amount(str_repeat('ạ ', 100), ['stored.webp']) === 200, 'detail and photo bonuses combine');

// Optional integration scope uses the local Compose Mongo service directly, never app DB configuration.
if (in_array('--local-mongo', $argv, true)) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    $db = (new MongoDB\Client('mongodb://skinsyntax-mongo:27017', ['serverSelectionTimeoutMS' => 3000]))
        ->selectDatabase('codex_tier_voucher_test_' . bin2hex(random_bytes(6)));
    try {
        $service = new TierVoucher($db);
        checkRewardRule(!$service->claim(4, 'vip', ['vip' => $now - TierVoucher::CLAIM_WINDOW], $now), 'cannot claim at 30-day cutoff');
        checkRewardRule($service->claim(4, 'vip', $earned, $now), 'customer can save earned voucher');
        $saved = $service->wallet(4, $now)['vip'];
        $code = $saved['voucher_code'];
        $service->claim(4, 'vip', $earned, $now + 5);
        checkRewardRule($service->wallet(4, $now)['vip'] === $saved, 'repeated claim preserves code and expiry');
        checkRewardRule($service->wallet(4, $now + TierVoucher::USE_WINDOW)['vip']['status'] === 'EXPIRED', 'wallet expires at seven days');
        checkRewardRule(!$service->validate($code, 200000, 5)['ok'] && !$service->validate($code, 199999, 4)['ok'], 'checkout enforces owner and minimum spend');
        checkRewardRule(!$service->reserve($code, 4, 200000, 1, 'wrong-amount'), 'order rejects mismatched discount');
        checkRewardRule($service->reserve($code, 4, 200000, 50000, 'order-one'), 'checkout reserves one use');
        checkRewardRule(!$service->reserve($code, 4, 200000, 50000, 'order-two'), 'second checkout cannot reuse voucher');
        checkRewardRule($service->wallet(4, $now)['vip']['status'] === 'USED', 'wallet shows voucher used');
        $service->release('order-one');
        checkRewardRule($service->validate($code, 200000, 4)['discount'] === 50000, 'failed checkout can release exactly its own reservation');
    } finally {
        $db->membership_vouchers->drop();
    }
}
