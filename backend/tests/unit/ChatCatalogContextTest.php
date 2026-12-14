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
$check(ChatCatalogContext::productId('Hủy giúp mình đơn hàng mã 12345 nhé', '191') === null, 'order code is not a product id nor the page product');
$check(ChatCatalogContext::productId('kiểm tra đơn #555', null) === null, 'order hash code');
$check(ChatCatalogContext::productId('đơn hàng mã 12345 có sản phẩm mã 191 không', null) === '191', 'product code after an order code');
$check(ChatCatalogContext::productId('Serum London mã 191', null) === '191', 'order word must be a whole word');
$check(ChatCatalogContext::category('recommend a moisturizer under 300k') === 'Kem / Gel / Dầu Dưỡng', 'English moisturizer');
$check(ChatCatalogContext::category('best cleanser for oily skin') === 'Sữa Rửa Mặt', 'English cleanser');
$check(ChatCatalogContext::category('which sunscreen do you have') === 'Chống Nắng Da Mặt', 'English sunscreen');
$check(ChatCatalogContext::category('micellar water please') === 'Tẩy Trang Mặt', 'English micellar');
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
$prev = 'Gợi ý serum trị mụn và mờ thâm cho mình';
foreach (['da mình da khô nhé', 'da tui dầu', 'da hỗn hợp, hay bị mụn', 'khô', 'dầu nha', 'hỗn hợp', 'nhạy cảm ạ', 'mình da dầu',
          'oily skin', 'dry skin', 'combination skin', 'sensitive skin', 'my skin is oily', 'i have oily skin', 'da của mình là da khô'] as $answer) {
    $check(ChatCatalogContext::isRecommendationFollowUp($answer, $prev), "skin-type follow-up: $answer");
}
foreach (['cho mình hỏi phí ship', 'shop ở đâu', 'thêm vào giỏ', 'da mình da khô mã 191', 'Gợi ý serum cho da khô',
          'da mình da khô nhé, cho mình hỏi thêm về chính sách đổi trả của shop mình với nhé các bạn ơi'] as $answer) {
    $check(!ChatCatalogContext::isRecommendationFollowUp($answer, $prev), "not a follow-up: $answer");
}
$check(!ChatCatalogContext::isRecommendationFollowUp('da mình da khô nhé', null), 'follow-up needs a previous message');
$check(!ChatCatalogContext::isRecommendationFollowUp('da mình da khô nhé', ''), 'follow-up needs a non-empty previous message');
$check(!ChatCatalogContext::isRecommendationFollowUp('da mình da khô nhé', 'shop mở cửa mấy giờ'), 'previous must be a recommendation');
$check(!ChatCatalogContext::isRecommendationFollowUp('da mình da khô nhé', 'Gợi ý serum mã 191'), 'previous with a product code is not a recommendation request');
$db->san_pham->filter = [];
$context = ChatCatalogContext::load($db, 'da mình da khô nhé', null, [], $prev);
$check(($context['kind'] ?? '') === 'recommend' && ($context['category'] ?? '') === 'Serum / Tinh Chất', 'follow-up becomes a serum recommendation');
$check(isset($db->san_pham->filter['$or'][0]['loai_san_pham']), 'follow-up filters by the previous category');
$check(ChatCatalogContext::load($db, 'da mình da khô nhé', null, []) === [], 'same answer without previous stays empty');
$check(ChatCatalogContext::load($db, 'da mình da khô nhé', null, [], 'shop mở cửa mấy giờ') === [], 'non-recommendation previous stays empty');
$context = ChatCatalogContext::load($db, 'da mình da khô nhé', '191', [], $prev);
$check(($context['kind'] ?? '') === 'recommend' && array_key_exists('requested_id', $context) && $context['requested_id'] === null, 'product page does not turn the follow-up into a product lookup');
echo "PASS: $n catalog context contracts\n";
