<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/models/SanPham.php';
require_once dirname(__DIR__, 2) . '/app/services/LiveKitConfig.php';
require_once dirname(__DIR__, 2) . '/app/controllers/LiveController.php';

final class LiveSynaScopeCatalog extends SanPham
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

function liveSynaAnswerFor(string $question): string
{
    $catalog = new LiveSynaScopeCatalog([
        '901' => ['ma_san_pham' => '901', 'ten_san_pham' => 'Serum Live 901', 'thuong_hieu' => 'Simple', 'loai_san_pham' => 'serum', 'gia_ban' => 120000, 'so_luong_ton_kho' => 10, 'trang_thai' => 'active'],
        '902' => ['ma_san_pham' => '902', 'ten_san_pham' => 'Kem Live 902', 'thuong_hieu' => 'Simple', 'loai_san_pham' => 'kem duong', 'gia_ban' => 150000, 'so_luong_ton_kho' => 8, 'trang_thai' => 'active'],
        '999' => ['ma_san_pham' => '999', 'ten_san_pham' => 'Ngoài Phiên 999', 'loai_san_pham' => 'serum', 'gia_ban' => 90000, 'so_luong_ton_kho' => 4, 'trang_thai' => 'active'],
    ]);
    $controller = new LiveController(null);
    $method = new ReflectionMethod($controller, 'liveSynaAnswer');
    return (string)$method->invoke($controller, $catalog, [
        'ai_question' => $question,
        'ai_pinned_id' => '901',
        'live_product_ids' => ['901', '902'],
        'live_offers' => [
            ['ma_san_pham' => '901', 'gia_uu_dai_live' => 99000],
            ['ma_san_pham' => '902', 'gia_uu_dai_live' => 109000],
        ],
        'live_offer_prices' => ['901' => 99000, '902' => 109000],
    ]);
}

function checkLiveSyna(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$list = liveSynaAnswerFor('Trong phiên live có bao nhiêu sản phẩm?');
checkLiveSyna(str_contains($list, 'Serum Live 901'), 'missing pinned product in session list');
checkLiveSyna(str_contains($list, 'Kem Live 902'), 'missing queued product in session list');
checkLiveSyna(!str_contains($list, 'Ngoài Phiên 999'), 'outside product leaked into session list');

$pinned = liveSynaAnswerFor('Sản phẩm ghim giá bao nhiêu?');
checkLiveSyna(str_contains($pinned, 'Serum Live 901'), 'pinned product was not resolved');
checkLiveSyna(str_contains($pinned, '99.000 đ'), 'pinned live price was not used');

$outside = liveSynaAnswerFor('Sản phẩm "Ngoài Phiên 999" giá bao nhiêu?');
checkLiveSyna(str_contains($outside, 'trong phiên live này'), 'outside product did not get a session-scoped refusal');
checkLiveSyna(!str_contains($outside, '90.000 đ'), 'outside product price leaked');

foreach (['hi', 'hello!', 'xin chào bạn', 'ơi'] as $greeting) {
    checkLiveSyna(LiveSyna::question('@syna ' . $greeting) === '', 'greeting must get an immediate reply');
}
checkLiveSyna(LiveSyna::question('hello') === null, 'chat without a mention must not trigger Syna');
$outside = liveSynaAnswerFor('Ngoài Phiên 999 giá bao nhiêu?');
checkLiveSyna(str_contains($outside, 'Chat với Syna') && !str_contains($outside, '99.000 đ'), 'outside name fell back to the pinned product');
checkLiveSyna(str_contains(liveSynaAnswerFor('Serum Ngoài Phiên 999 có không?'), 'Chat với Syna'), 'outside SKU was mistaken for a generic category');
$brand = liveSynaAnswerFor('simple giá bao nhiêu');
checkLiveSyna(str_contains($brand, 'mã 901') && str_contains($brand, 'mã 902') && str_contains($brand, '99.000 đ') && str_contains($brand, '109.000 đ'), 'ambiguous brand should list room matches and prices');
$order = liveSynaAnswerFor('Chốt đơn với địa chỉ 123 Đường Mẫu');
checkLiveSyna(str_contains($order, 'Mua nhanh') && !str_contains($order, '123'), 'public assistant must never repeat an address');

echo "PASS Live Syna answers only pinned/session products and handles greetings\n";
