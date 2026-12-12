<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/models/SanPham.php';
require_once dirname(__DIR__, 2) . '/app/services/LiveKitConfig.php';
require_once dirname(__DIR__, 2) . '/app/controllers/LiveController.php';

final class LiveSynaCustomerCatalog extends SanPham
{
    public function __construct(private array $items) {}

    public function findManyByIds(array $ids, array $projection = []): array
    {
        $result = [];
        foreach ($ids as $id) {
            $id = (string)$id;
            if (isset($this->items[$id])) $result[$id] = $this->items[$id];
        }
        return $result;
    }

    public function isProductAvailable($product): bool
    {
        return is_array($product) && ($product['trang_thai'] ?? 'active') === 'active';
    }

    public function getProductStock(array $product): ?int
    {
        return isset($product['so_luong_ton_kho']) ? (int)$product['so_luong_ton_kho'] : null;
    }

    public function paginate(int $page, int $perPage, string $q = '', string $cap1Val = '', string $cap2Val = '', string $statusFilter = '', bool $onlyVisibleOnWebsite = false, string $stockStatusFilter = '', string $sort = 'default', array $extra = []): array
    {
        throw new RuntimeException('Live Syna must not search the global catalog');
    }
}

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$items = [
    '101' => ['ma_san_pham' => '101', 'ten_san_pham' => 'Sữa rửa mặt Hada Labo Gokujyun đỏ 100g', 'thuong_hieu' => 'Hada Labo', 'loai_san_pham' => 'sữa rửa mặt', 'gia_ban' => 120000, 'so_luong_ton_kho' => 15, 'trang_thai' => 'active',
        'xuat_xu' => 'Nhật Bản', 'thanh_phan_chinh' => 'Hyaluronic Acid, Glycerin', 'mo_ta' => 'Sữa rửa mặt dịu nhẹ cho mọi loại da.', 'hdsd' => 'Massage nhẹ với nước rồi rửa sạch.'],
    '102' => ['ma_san_pham' => '102', 'ten_san_pham' => 'Kem chống nắng La Roche-Posay Anthelios SPF 50', 'thuong_hieu' => 'La Roche-Posay', 'loai_san_pham' => 'kem chống nắng', 'gia_ban' => 450000, 'so_luong_ton_kho' => 0, 'trang_thai' => 'active'],
    '103' => ['ma_san_pham' => '103', 'ten_san_pham' => 'Serum Klairs Vitamin C', 'thuong_hieu' => 'Klairs', 'loai_san_pham' => 'serum', 'gia_ban' => 380000, 'so_luong_ton_kho' => 8, 'trang_thai' => 'active',
        'thanh_phan_chinh' => 'Ascorbic Acid, Sodium Hyaluronate', 'mo_ta' => 'Serum phù hợp da dầu, giúp làm sáng da.'],
    '104' => ['ma_san_pham' => '104', 'ten_san_pham' => 'Nước tẩy trang Bioderma Sensibio H2O 500ml', 'thuong_hieu' => 'Bioderma', 'loai_san_pham' => 'nước tẩy trang', 'gia_ban' => 420000, 'so_luong_ton_kho' => 20, 'trang_thai' => 'active'],
    '105' => ['ma_san_pham' => '105', 'ten_san_pham' => 'Kem dưỡng CeraVe Moisturising Cream 340g', 'thuong_hieu' => 'CeraVe', 'loai_san_pham' => 'kem dưỡng', 'gia_ban' => 390000, 'so_luong_ton_kho' => 5, 'trang_thai' => 'active'],
];
$prices = ['101' => 99000, '102' => 399000, '103' => 299000, '104' => 359000, '105' => 329000];
$catalog = new LiveSynaCustomerCatalog($items);
$controller = new LiveController(null);
$answerMethod = new ReflectionMethod($controller, 'liveSynaAnswer');
$buyMethod = new ReflectionMethod($controller, 'liveBuyReply');

$answer = static function (string $question) use ($controller, $answerMethod, $catalog, $prices): string {
    return (string)$answerMethod->invoke($controller, $catalog, [
        'ai_question' => $question,
        'ai_pinned_id' => '103',
        'live_product_ids' => array_keys($prices),
        'live_offer_prices' => $prices,
    ]);
};

$deals = [];
foreach ($prices as $id => $price) {
    $deals[] = ['deal_id' => 'd' . $id, 'ma_san_pham' => (string)$id, 'gia_uu_dai_live' => $price, 'so_luong_kho_deal' => 0, 'starts_at' => 0, 'ends_at' => 0];
}
$live = ['status' => 'live', 'danh_sach_deal' => $deals];
$liveProducts = $catalog->findManyByIds(array_keys($prices));
$buy = static function (string $question) use ($controller, $buyMethod, $catalog, $live, $liveProducts): ?array {
    return $buyMethod->invoke($controller, $catalog, $live, $liveProducts, $question, 'owner-1', 'room-1');
};

$r = $answer('thành phần serum klairs là gì');
$check('ingredients_tail', str_contains($r, 'Serum Klairs Vitamin C') && str_contains($r, 'Ascorbic'));
$check('origin_tail', str_contains($answer('sữa rửa mặt hada labo xuất xứ ở đâu'), 'Nhật Bản'));
$check('suitability_tail', str_contains($answer('serum klairs có phù hợp da dầu không'), 'Mô tả từ danh mục'));
$r = $answer('bioderma 500ml giá nhiêu');
$check('price_slang', str_contains($r, 'Bioderma') && str_contains($r, '359.000'));
$check('price_cerave', str_contains($answer('cerave 340g bao nhiêu tiền'), 'CeraVe'));
$check('brightening_tail', str_contains($answer('serum vitamin c klairs có làm sáng da không'), 'Serum Klairs'));
$r = $answer('sp ghim còn hàng k');
$check('pinned_abbrev', str_contains($r, 'Serum Klairs') && str_contains($r, 'còn 8'));
$check('category_out_of_stock', str_contains($answer('có kem chống nắng không'), 'hết hàng'));
$check('unknown_product_redirects', str_contains($answer('son môi giá bao nhiêu'), 'Chat với Syna'));
$privacy = 'Bạn chọn món trong giỏ sản phẩm Live rồi bấm Mua nhanh để xác nhận địa chỉ và thanh toán riêng. Đừng gửi địa chỉ hoặc số điện thoại trong chat công khai nhé.';
$shipNote = ' Phí và thời gian giao hàng hiện ở bước Mua nhanh.';
$check('cod_privacy_reminder', $answer('thanh toán cod được không') === $privacy);
$check('ship_privacy_reminder_with_note', $answer('ship bao lâu') === $privacy . $shipNote);
$check('delivery_privacy_reminder_with_note', $answer('giao hàng mấy ngày') === $privacy . $shipNote);
$check('m6_freeship_reminder_with_note', $answer('có freeship không?') === $privacy . $shipNote);
$check('m6_shipping_reminder_with_note', $answer('phí shipping bao nhiêu') === $privacy . $shipNote);
$check('order_privacy_reminder_no_note', $answer('đặt hàng sao bạn') === $privacy);

$r = $buy('mua kem chống nắng la roche posay');
$check('buy_out_of_stock', is_array($r) && $r['offer'] === null && str_contains($r['answer'], 'hết hàng'));
$r = $buy('mua 9 kem dưỡng cerave');
$check('buy_quantity_capped_by_stock', is_array($r) && ($r['offer']['quantity'] ?? 0) === 5 && str_contains($r['answer'], 'chỉ còn 5'));
$r = $buy('lấy 1 hada labo với 1 cerave');
$check('buy_multi_asks_one_by_one', is_array($r) && $r['offer'] === null && str_contains($r['answer'], 'từng sản phẩm một'));
$r = $buy('mua 2 serum klairs');
$check('buy_one_ok', is_array($r) && ($r['offer']['product_id'] ?? '') === '103' && ($r['offer']['quantity'] ?? 0) === 2);
$check('buy_no_intent_null', $buy('serum klairs giá bao nhiêu') === null);
$check('buy_fp_cho_minh_hoi_null', $buy('cho mình hỏi thêm về serum klairs dùng thế nào') === null);
$check('buy_fp_dat_expensive_null', $buy('serum klairs có đắt không?') === null);

$check('greeting_shop', LiveSyna::question('@syna xin chào shop') === '');
$check('greeting_hi_shop_oi', LiveSyna::question('@syna hi shop ơi') === '');

echo PHP_EOL . "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail ? 1 : 0);
