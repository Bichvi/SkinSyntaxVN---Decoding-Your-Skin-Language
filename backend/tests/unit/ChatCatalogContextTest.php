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
$check(ChatCatalogContext::isRecommendation('rcm của cocoon cho tui'), 'brand recommendation abbreviation');
$brandOptions = [['ten_thuong_hieu'=>'Cocoon'], ['ten_thuong_hieu'=>'Simple'], ['ten_thuong_hieu'=>'La Roche-Posay']];
$check(ChatCatalogContext::requestedBrands('Gợi ý 3 sữa rửa mặt simple', $brandOptions) === ['Simple'], 'brand is case insensitive');
$check(ChatCatalogContext::requestedBrands('rcm của cocoon', $brandOptions) === ['Cocoon'], 'dynamic registry brand');
$check(ChatCatalogContext::requestedBrands('Gợi ý la roche posay', $brandOptions) === ['La Roche-Posay'], 'brand punctuation');
$check(ChatCatalogContext::requestedBrands('Gợi ý simplest', $brandOptions) === [], 'whole brand name');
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
$db = new stdClass();
$db->thuong_hieu = new class {
    public function find($filter, $options) { return [['ma_thuong_hieu'=>12, 'ten_thuong_hieu'=>'Simple']]; }
};
$db->san_pham = new class {
    public array $filter = [];
    public function find($filter, $options) { $this->filter = $filter; return []; }
};
$context = ChatCatalogContext::load($db, 'Gợi ý 3 sữa rửa mặt Simple', null, []);
$check(($context['requested_brands'] ?? []) === ['Simple'], 'resolved brand remains explicit when no product is eligible');
$brandFilter = $db->san_pham->filter['$and'][1]['$or'] ?? [];
$check(($brandFilter[1]['ma_thuong_hieu']['$in'] ?? []) === [12, '12'], 'brand ID filter covers stored numeric and string IDs before the candidate limit');
$check(isset($brandFilter[0]['thuong_hieu']) && $brandFilter[0]['thuong_hieu']->getPattern() === '^(?:Simple)$', 'legacy brand text is exact, not a substring');
echo "PASS: $n catalog context contracts\n";
