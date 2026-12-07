<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/models/MascotDeal.php';

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$deal = new MascotDeal(null);
$base = ['gia_live' => 150000, 'so_suat' => 20, 'gioi_han_moi_khach' => 2, 'so_phut_mo' => 30];

$r = $deal->validateConfig($base, 200000, 0, 0);
$check('valid_ok', $r['ok'] === true && $r['errors'] === [] && $r['value']['gia_live'] === 150000);

$r = $deal->validateConfig(['gia_live' => 200000] + $base, 200000, 0, 0);
$check('gia_live_equals_gia_ban_error', $r['ok'] === false && count($r['errors']) >= 1);

$r = $deal->validateConfig(['gia_live' => 0] + $base, 200000, 0, 0);
$check('gia_live_zero_error', $r['ok'] === false);

$in = $base;
unset($in['gioi_han_moi_khach']);
$r = $deal->validateConfig($in, 200000, 0, 0);
$check('gioi_han_default_2', $r['ok'] === true && $r['value']['gioi_han_moi_khach'] === 2);

$r = $deal->validateConfig(['so_phut_mo' => 241] + $base, 200000, 0, 0);
$check('so_phut_mo_241_error', $r['ok'] === false);

$r = $deal->validateConfig(['so_phut_mo' => 240] + $base, 200000, 0, 0);
$check('so_phut_mo_240_ok', $r['ok'] === true);

$r = $deal->validateConfig(['so_suat' => 0] + $base, 200000, 0, 0);
$check('so_suat_zero_error', $r['ok'] === false);

$r = $deal->validateConfig(['gioi_han_moi_khach' => 21] + $base, 200000, 0, 0);
$check('gioi_han_above_so_suat_error', $r['ok'] === false);

$r = $deal->validateConfig(['so_suat' => 10] + $base, 200000, 6, 5);
$check('so_suat_below_sold_plus_held_error', $r['ok'] === false);

$r = $deal->validateConfig(['so_suat' => 11] + $base, 200000, 6, 5);
$check('so_suat_equal_sold_plus_held_ok', $r['ok'] === true);

$r = $deal->validateConfig(['so_suat' => 50] + $base, 200000, 0, 0, 20);
$check('so_suat_over_stock_warning', $r['ok'] === true && count($r['warnings']) === 1);

$r = $deal->validateConfig($base, 200000, 0, 0, 20);
$check('no_warning_within_stock', $r['ok'] === true && $r['warnings'] === []);

$now = 1000;
$d = [
    'so_suat' => 20,
    'sold' => 3,
    'holds' => [
        ['qty' => 2, 'order_id' => null, 'expires_at' => 1500],
        ['qty' => 4, 'order_id' => null, 'expires_at' => 900],
        ['qty' => 5, 'order_id' => 'o1', 'expires_at' => 1500],
        ['qty' => 6, 'order_id' => null, 'released' => true, 'expires_at' => 1500],
    ],
];
$c = $deal->counts($d, $now);
$check('counts_ignore_expired_ordered_released', $c['sold'] === 3 && $c['held'] === 2 && $c['remaining'] === 15);

$c = $deal->counts(['so_suat' => 2, 'sold' => 5, 'holds' => []], $now);
$check('counts_remaining_not_negative', $c['remaining'] === 0);

echo "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
