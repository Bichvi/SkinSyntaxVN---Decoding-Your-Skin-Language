<?php
declare(strict_types=1);

/**
 * Logic thuần của giữ suất / chuyển đơn / trả suất (không chạm DB).
 * Phần nguyên tử thật chạy trong backend/tests/integration/mascot_deal_concurrency_test.php.
 */
require_once __DIR__ . '/../../app/models/MascotDeal.php';

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$now = 1_000_000;
$mk = static function (array $over = []): array {
    return $over + [
        'campaign_id' => 'c1', 'product_id' => 'p1', 'active' => true,
        'gia_live' => 100000, 'so_suat' => 3, 'gioi_han_moi_khach' => 2,
        'sold' => 0, 'sold_by' => [], 'holds' => [], 'holds_made' => [],
    ];
};
$hold = static function (string $owner, int $qty, int $exp, array $over = []): array {
    return $over + ['hold_id' => 'h_' . $owner, 'owner' => $owner, 'qty' => $qty, 'gia_live' => 100000,
        'created_at' => 0, 'expires_at' => $exp, 'order_id' => null, 'pay_by' => null, 'released' => false];
};

$check('constants', MascotDeal::HOLD_SECONDS === 600 && MascotDeal::MAX_HOLDS_PER_OWNER === 2);

// canGrant: trống thì cấp
$check('grant_empty', MascotDeal::canGrant($mk(), 'u1', 1, $now) === '');
$check('inactive', MascotDeal::canGrant($mk(['active' => false]), 'u1', 1, $now) === 'inactive');

// hết suất (đã bán + đang giữ)
$d = $mk(['so_suat' => 3, 'sold' => 1, 'sold_by' => ['u9' => 1], 'holds' => [$hold('u8', 2, $now + 100)], 'holds_made' => ['u8']]);
$check('sold_out', MascotDeal::canGrant($d, 'u1', 1, $now) === 'sold_out');

// hold hết hạn trả suất
$d = $mk(['so_suat' => 3, 'sold' => 1, 'holds' => [$hold('u8', 2, $now - 1)], 'holds_made' => ['u8']]);
$check('expired_hold_frees_slot', MascotDeal::canGrant($d, 'u1', 2, $now) === '');
$d['holds'][0]['released'] = true;
$d['holds'][0]['expires_at'] = $now + 100;
$check('released_hold_frees_slot', MascotDeal::canGrant($d, 'u1', 2, $now) === '');

// giới hạn mỗi khách tính cả đã mua
$d = $mk(['so_suat' => 10, 'gioi_han_moi_khach' => 2, 'sold' => 1, 'sold_by' => ['u1' => 1]]);
$check('limit_counts_purchased', MascotDeal::canGrant($d, 'u1', 2, $now) === 'limit');
$check('limit_ok_when_one_more', MascotDeal::canGrant($d, 'u1', 1, $now) === '');
$check('limit_other_owner_unaffected', MascotDeal::canGrant($d, 'u2', 2, $now) === '');

// hold_quota: lần giữ thứ 3
$d = $mk(['so_suat' => 10, 'holds_made' => ['u1', 'u1']]);
$check('third_hold_quota', MascotDeal::canGrant($d, 'u1', 1, $now) === 'hold_quota');
$check('quota_per_owner', MascotDeal::canGrant($d, 'u2', 1, $now) === '');

// bấm lại khi đang giữ: đổi số lượng, không bị quota, không cộng dồn
$d = $mk(['so_suat' => 3, 'holds' => [$hold('u1', 1, $now + 100)], 'holds_made' => ['u1', 'u1']]);
$check('reclick_bypasses_quota', MascotDeal::canGrant($d, 'u1', 2, $now) === '');
$check('reclick_not_double_counted_limit', MascotDeal::canGrant($d, 'u1', 3, $now) === 'limit');

// qty không hợp lệ
$check('qty_zero_rejected', MascotDeal::canGrant($mk(), 'u1', 0, $now) === 'limit');

// bấm lại không gia hạn expires_at
$d = $mk(['holds' => [$hold('u1', 1, $now + 100)], 'holds_made' => ['u1']]);
$r = MascotDeal::applyHold($d, 'u1', 2, 'newid', $now);
$check('reclick_keeps_expiry', $r['holds'][0]['expires_at'] === $now + 100 && $r['holds'][0]['qty'] === 2 && count($r['holds']) === 1 && $r['holds_made'] === ['u1']);
$r = MascotDeal::applyHold($mk(['gia_live' => 777]), 'u1', 1, 'newid', $now);
$check('new_hold_snapshots_price_and_expiry', $r['holds'][0]['gia_live'] === 777 && $r['holds'][0]['expires_at'] === $now + 600 && $r['holds'][0]['hold_id'] === 'newid' && $r['holds_made'] === ['u1']);

// commit: hold còn hạn mới được commit
$d = $mk(['holds' => [$hold('u1', 2, $now + 100)]]);
$check('commit_ok', MascotDeal::canCommit($d, 'h_u1', 'u1', 2, $now) === true);
$check('commit_partial_ok', MascotDeal::canCommit($d, 'h_u1', 'u1', 1, $now) === true);
$check('commit_over_qty_rejected', MascotDeal::canCommit($d, 'h_u1', 'u1', 3, $now) === false);
$check('commit_wrong_owner_rejected', MascotDeal::canCommit($d, 'h_u1', 'u2', 1, $now) === false);
$check('commit_expired_rejected', MascotDeal::canCommit($d, 'h_u1', 'u1', 1, $now + 100) === false);
$d['holds'][0]['released'] = true;
$check('commit_released_rejected', MascotDeal::canCommit($d, 'h_u1', 'u1', 1, $now) === false);
$d = $mk(['holds' => [$hold('u1', 2, $now + 100, ['order_id' => 5])]]);
$check('commit_already_ordered_rejected', MascotDeal::canCommit($d, 'h_u1', 'u1', 1, $now) === false);
$check('commit_zero_rejected', MascotDeal::canCommit($mk(['holds' => [$hold('u1', 2, $now + 100)]]), 'h_u1', 'u1', 0, $now) === false);

// commit + release trả suất đúng một lần
$d = $mk(['so_suat' => 5, 'holds' => [$hold('u1', 2, $now + 100)], 'holds_made' => ['u1']]);
$d = MascotDeal::applyCommit($d, 'h_u1', 'u1', 2, 77, $now + 900);
$check('commit_updates_sold', $d['sold'] === 2 && $d['sold_by']['u1'] === 2 && $d['holds'][0]['order_id'] === 77 && $d['holds'][0]['pay_by'] === $now + 900);
$c = (new MascotDeal(null))->counts($d, $now);
$check('commit_counts', $c['sold'] === 2 && $c['held'] === 0 && $c['remaining'] === 3);
[$d, $back] = MascotDeal::applyRelease($d, 77);
$check('release_first_returns_slots', $back === 2 && $d['sold'] === 0 && $d['sold_by']['u1'] === 0 && $d['holds'][0]['released'] === true);
[$d, $back2] = MascotDeal::applyRelease($d, 77);
$check('release_second_returns_zero', $back2 === 0 && $d['sold'] === 0);
[$d3, $back3] = MascotDeal::applyRelease($d, 12345);
$check('release_unknown_order_zero', $back3 === 0);
$c = (new MascotDeal(null))->counts($d, $now);
$check('release_frees_capacity', $c['remaining'] === 5);

// unbind (đơn ghi lỗi): hold về lại trạng thái giữ, vẫn còn hạn, có thể commit lại với đơn mới
$d = $mk(['so_suat' => 5, 'holds' => [$hold('u1', 2, $now + 100)], 'holds_made' => ['u1']]);
$d = MascotDeal::applyCommit($d, 'h_u1', 'u1', 2, 88, $now + 900);
[$d, $ub] = MascotDeal::applyUnbind($d, 88);
$h0 = $d['holds'][0];
$check('unbind_returns_hold_to_active', $ub === 2 && $h0['order_id'] === null && $h0['pay_by'] === null
    && $h0['released'] === false && $h0['expires_at'] === $now + 100 && $h0['qty'] === 2 && $d['holds_made'] === ['u1']);
$check('unbind_reduces_sold', $d['sold'] === 0 && $d['sold_by']['u1'] === 0);
$c = (new MascotDeal(null))->counts($d, $now);
$check('unbind_hold_counted_as_held', $c['held'] === 2 && $c['sold'] === 0 && $c['remaining'] === 3);
[$d, $ub2] = MascotDeal::applyUnbind($d, 88);
$check('unbind_second_returns_zero', $ub2 === 0 && $d['sold'] === 0);
$check('unbind_commit_again_ok', MascotDeal::canCommit($d, 'h_u1', 'u1', 2, $now) === true);
$d = MascotDeal::applyCommit($d, 'h_u1', 'u1', 2, 89, $now + 900);
$check('unbind_recommit_new_order', $d['holds'][0]['order_id'] === 89 && $d['sold'] === 2 && $d['sold_by']['u1'] === 2);
[$d, $ub3] = MascotDeal::applyUnbind($d, 12345);
$check('unbind_unknown_order_zero', $ub3 === 0 && $d['sold'] === 2);
$check('unbind_expired_hold_not_committable', MascotDeal::canCommit(MascotDeal::applyUnbind($d, 89)[0], 'h_u1', 'u1', 1, $now + 100) === false);

echo "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
