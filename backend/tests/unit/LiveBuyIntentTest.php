<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/services/SupportKnowledge.php';
require_once __DIR__ . '/../../app/services/LiveBuyIntent.php';

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$products = [
    '901' => ['ma_san_pham' => '901', 'ten_san_pham' => 'Sữa rửa mặt Hada Labo đỏ', 'thuong_hieu' => 'Hada Labo', 'loai_san_pham' => 'sữa rửa mặt'],
    '902' => ['ma_san_pham' => '902', 'ten_san_pham' => 'Kem dưỡng Hada Labo', 'thuong_hieu' => 'Hada Labo', 'loai_san_pham' => 'kem dưỡng'],
    '903' => ['ma_san_pham' => '903', 'ten_san_pham' => 'Serum Klairs', 'thuong_hieu' => 'Klairs', 'loai_san_pham' => 'serum'],
];

$r = LiveBuyIntent::match('tui muốn mua 1 sản phẩm sữa rửa mặt hadalabo màu đỏ', $products);
$check('one_hadalabo_red', $r['status'] === 'one' && $r['product_id'] === '901' && $r['quantity'] === 1);

$r = LiveBuyIntent::match('chốt 2 serum klairs', $products);
$check('one_klairs_qty2', $r['status'] === 'one' && $r['product_id'] === '903' && $r['quantity'] === 2);

$r = LiveBuyIntent::match('cho mình mua hada labo', $products);
$ids = $r['product_ids'] ?? [];
sort($ids);
$check('many_brand_shared', $r['status'] === 'many' && $ids === ['901', '902']);

$r = LiveBuyIntent::match('mua 1 kem chống nắng', $products);
$check('none_no_match', $r['status'] === 'none');

$r = LiveBuyIntent::match('serum klairs giá bao nhiêu', $products);
$check('none_no_buy_word', $r['status'] === 'none');

$r = LiveBuyIntent::match('không mua serum klairs đâu', $products);
$check('none_negated', $r['status'] === 'none');

$r = LiveBuyIntent::match('mua 50 serum klairs', $products);
$check('qty_clamped_10', $r['status'] === 'one' && $r['quantity'] === 10);

echo PHP_EOL . "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail ? 1 : 0);
