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

// Số nằm trong tên sản phẩm không phải số lượng.
$numbered = $products + [
    '904' => ['ma_san_pham' => '904', 'ten_san_pham' => 'Tinh chất Some By Mi 30 Days', 'thuong_hieu' => 'Some By Mi', 'loai_san_pham' => 'tinh chất'],
    '905' => ['ma_san_pham' => '905', 'ten_san_pham' => 'Sản phẩm thử nghiệm 905', 'thuong_hieu' => '', 'loai_san_pham' => ''],
];
$r = LiveBuyIntent::match('cho mình mua sản phẩm thử nghiệm 905', $numbered);
$check('qty_ignores_product_code', $r['status'] === 'one' && $r['product_id'] === '905' && $r['quantity'] === 1);

$r = LiveBuyIntent::match('mua tinh chất some by mi 30 days', $numbered);
$check('qty_ignores_number_in_name', $r['status'] === 'one' && $r['product_id'] === '904' && $r['quantity'] === 1);

$r = LiveBuyIntent::match('mua 2 tinh chất some by mi 30 days', $numbered);
$check('qty_after_buy_word_with_number_in_name', $r['status'] === 'one' && $r['quantity'] === 2);

$r = LiveBuyIntent::match('lấy some by mi 3 chai', $numbered);
$check('qty_before_unit_word', $r['status'] === 'one' && $r['product_id'] === '904' && $r['quantity'] === 3);

$r = LiveBuyIntent::match('mua serum klairs số lượng 4', $numbered);
$check('qty_after_so_luong', $r['status'] === 'one' && $r['product_id'] === '903' && $r['quantity'] === 4);

$r = LiveBuyIntent::identify('thành phần serum klairs là gì', $products);
$check('identify_brand_with_tail', $r['status'] === 'one' && $r['product_id'] === '903');

$r = LiveBuyIntent::identify('serum ngoài phiên', $products);
$check('identify_type_alone_is_none', $r['status'] === 'none');

$r = LiveBuyIntent::match('mua 1 sữa rửa mặt hada labo với 1 serum klairs', $products);
$check('multi_two_products', $r['status'] === 'multi' && ($r['product_ids'] ?? []) === ['901', '903']);

echo PHP_EOL . "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail ? 1 : 0);
