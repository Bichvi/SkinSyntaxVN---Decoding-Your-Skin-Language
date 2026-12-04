<?php
require_once __DIR__.'/../../app/services/SupportKnowledge.php';
require_once __DIR__.'/../../app/services/ChatCatalogContext.php';
$n = 0;
$check = function ($condition, $label) use (&$n) {
    if (!$condition) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
    $n++;
};
$check(ChatCatalogContext::category('Gợi ý cho tui 5 serum phù hợp với da mặt') === 'Serum / Tinh Chất', 'serum leaf');
$check(ChatCatalogContext::isRecommendation('Tư vấn 5 serum cho da mặt'), 'recommendation paraphrase');
$check(!ChatCatalogContext::isRecommendation('hi'), 'greeting');
$check(ChatCatalogContext::productId('Hỏi kỹ hơn Skin1004 (mã 2334)', '191') === '2334', 'SKU wins over page context');
$check(ChatCatalogContext::productId('Klairs Vitamin C mã 191', null) === '191', 'Vietnamese SKU');
$row = ['ten_san_pham'=>'Serum', 'gia_ban'=>300000, 'so_luong_ton_kho'=>2];
$facts = ChatCatalogContext::facts('191', $row, []);
$check($facts['ingredients_verified'] === false && $facts['ingredients_text'] === '', 'missing INCI never verified');
$facts = ChatCatalogContext::facts('191', $row, ['thanh_phan_full'=>'Water, Glycerin']);
$check($facts['ingredients_verified'] && $facts['detail_url'] === 'index.php?r=chitiet&id=191', 'actual formula and canonical link');
$facts = ChatCatalogContext::facts('191', $row + ['link_hinh_anh'=>'https://example.test/front.jpg | https://example.test/back.jpg'], []);
$check($facts['image_url'] === 'https://example.test/front.jpg', 'gallery must not be sent as one broken image URL');
$check(ChatCatalogContext::load(null, 'Gợi ý 5 serum', null, []) === [], 'unit controller without DB');
echo "PASS: $n catalog context contracts\n";
