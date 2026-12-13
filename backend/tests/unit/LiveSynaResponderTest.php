<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/models/SanPham.php';
require_once dirname(__DIR__, 2) . '/app/services/LiveSyna.php';
require_once dirname(__DIR__, 2) . '/app/services/LiveSynaAiClient.php';
require_once dirname(__DIR__, 2) . '/app/services/LiveSynaGuard.php';
require_once dirname(__DIR__, 2) . '/app/services/LiveBuyIntent.php';
require_once dirname(__DIR__, 2) . '/app/services/LiveSynaResponder.php';

final class ResponderCatalog extends SanPham
{
    public array $search = [];
    public array $queries = [];
    public bool $brandsThrow = false;
    public function __construct(private array $items) {}
    public function findManyByIds(array $ids, array $projection = []): array
    {
        $r = [];
        foreach ($ids as $id) { $id = (string)$id; if (isset($this->items[$id])) $r[$id] = $this->items[$id]; }
        return $r;
    }
    public function getProductStock(array $product): ?int
    {
        return isset($product['so_luong_ton_kho']) ? (int)$product['so_luong_ton_kho'] : null;
    }
    public function searchSuggestions(string $q, int $limit = 8, bool $onlyVisibleOnWebsite = false, bool $includeIngredients = true): array
    {
        $this->queries[] = $q;
        if ($this->search) return array_map(fn($id) => ['ma_san_pham' => $id, 'id' => $id], $this->search);
        if (str_contains($q, 'cosrx')) return [['ma_san_pham' => '402', 'id' => '402']];
        if (str_contains($q, 'bioderma')) return [['ma_san_pham' => '104', 'id' => '104']];
        if (str_contains($q, 'kem chong nang')) return [['ma_san_pham' => '201', 'id' => '201'], ['ma_san_pham' => '202', 'id' => '202']];
        return [];
    }
    public function brandNames(): array
    {
        if ($this->brandsThrow) throw new RuntimeException('down');
        return ['Hada Labo', 'Klairs', 'CeraVe', 'Bioderma', 'La Roche-Posay', 'Cosrx', 'Cocoon', 'Unknown', 'OXY'];
    }
}

/** LiveSynaAiClient is final: the fake is a real client whose transport is programmable. */
final class FakeAi
{
    public int $calls = 0;
    public ?array $result = ['answer' => 'Serum Klairs hợp da dầu bạn nhé.', 'product_ids' => ['103']];
    public array $lastProducts = [];
    public LiveSynaAiClient $client;
    public function __construct()
    {
        $this->client = new LiveSynaAiClient('http://x', 't', 1000, 100, function (string $url, string $body): array {
            $this->calls++;
            $this->lastProducts = json_decode($body, true)['products'] ?? [];
            if ($this->result === null) return ['status' => 500, 'body' => '', 'error' => 'fake'];
            $result = $this->result;
            // shim: only applies when the default result is used and the payload was narrowed.
            // the default result cites 103; when the payload is narrowed to another product, cite what the AI was shown
            if (($result['product_ids'] ?? null) === ['103'] && $this->lastProducts && !in_array('103', array_column($this->lastProducts, 'id'), true)) {
                $result['product_ids'] = [(string)$this->lastProducts[0]['id']];
            }
            return ['status' => 200, 'body' => json_encode(['ok' => true] + $result, JSON_UNESCAPED_UNICODE)];
        });
    }
}

final class FakeCache
{
    public array $data = [];
    public function command(array $args)
    {
        if ($args[0] === 'GET') return $this->data[$args[1]] ?? null;
        if ($args[0] === 'SET') { $this->data[$args[1]] = $args[2]; return 'OK'; }
        return null;
    }
}

$pass = 0; $fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$items = [
    '101' => ['ma_san_pham' => '101', 'ten_san_pham' => 'Sữa rửa mặt Hada Labo Gokujyun đỏ 100g', 'thuong_hieu' => 'Hada Labo', 'loai_san_pham' => 'sữa rửa mặt', 'gia_ban' => 120000, 'so_luong_ton_kho' => 15, 'trang_thai' => 'active'],
    '103' => ['ma_san_pham' => '103', 'ten_san_pham' => 'Serum Klairs Vitamin C', 'thuong_hieu' => 'Klairs', 'loai_san_pham' => 'serum', 'gia_ban' => 380000, 'so_luong_ton_kho' => 8, 'trang_thai' => 'active',
        'thanh_phan_chinh' => str_repeat('a', 600), 'mo_ta' => str_repeat('b', 700), 'hdsd' => str_repeat('c', 500)],
    '105' => ['ma_san_pham' => '105', 'ten_san_pham' => 'Kem dưỡng CeraVe Moisturising Cream 340g', 'thuong_hieu' => 'CeraVe', 'loai_san_pham' => 'kem dưỡng', 'gia_ban' => 390000, 'so_luong_ton_kho' => 0, 'trang_thai' => 'active'],
    '104' => ['ma_san_pham' => '104', 'ten_san_pham' => 'Nước tẩy trang Bioderma Sensibio H2O 500ml', 'thuong_hieu' => 'Bioderma', 'loai_san_pham' => 'nước tẩy trang', 'gia_ban' => 420000, 'so_luong_ton_kho' => 20, 'link_hinh_anh' => '/img/104.jpg'],
    '201' => ['ma_san_pham' => '201', 'ten_san_pham' => 'Kem chống nắng Skin Aqua UV', 'thuong_hieu' => 'Skin Aqua', 'gia_ban' => 200000],
    '202' => ['ma_san_pham' => '202', 'ten_san_pham' => 'Kem chống nắng Anessa Perfect', 'thuong_hieu' => 'Anessa', 'gia_ban' => 500000],
    '401' => ['ma_san_pham' => '401', 'id' => '401', 'ten_san_pham' => 'Serum Vitamin B5 cho da dầu mụn', 'thuong_hieu' => 'Acme', 'gia_ban' => 250000],
    '402' => ['ma_san_pham' => '402', 'id' => '402', 'ten_san_pham' => 'Cosrx Snail Mucin Essence 100ml', 'thuong_hieu' => 'Cosrx', 'gia_ban' => 380000],
    '301' => ['ma_san_pham' => '301', 'ten_san_pham' => 'Toner Bioderma A', 'thuong_hieu' => 'Bioderma', 'gia_ban' => 100000],
    '302' => ['ma_san_pham' => '302', 'ten_san_pham' => 'Serum Bioderma B', 'thuong_hieu' => 'Bioderma', 'gia_ban' => 110000],
    '303' => ['ma_san_pham' => '303', 'ten_san_pham' => 'Gel Bioderma C', 'thuong_hieu' => 'Bioderma', 'gia_ban' => 120000],
    '304' => ['ma_san_pham' => '304', 'ten_san_pham' => 'Mask Bioderma D', 'thuong_hieu' => 'Bioderma', 'gia_ban' => 130000],
];
$session = array_intersect_key($items, array_flip(['101', '103', '105']));
$prices = ['101' => 99000.0, '103' => 299000.0, '105' => 329000.0];

$make = static function (?FakeAi $ai, $cache = null, bool $handoff = true, bool $outage = false) use ($items): array {
    $catalog = new ResponderCatalog($items);
    return [new LiveSynaResponder($catalog, $ai?->client, $cache, $handoff, $outage), $catalog];
};
$run = static function (LiveSynaResponder $r, string $q, callable $rule, ?array $livePrices = null) use ($session, $prices) {
    return $r->respond('room-1', $q, $session, $livePrices ?? $prices, '103', $rule);
};
$redirect = static fn() => LiveSyna::REDIRECT;

$check('const_redirect', LiveSyna::REDIRECT === 'Syna hỗ trợ các sản phẩm trong phiên live này. Nếu bạn đang tìm món khác, mời bạn mở Chat với Syna để được tư vấn thêm nhé!');
$check('const_generic', LiveSyna::GENERIC === 'Syna chưa trả lời chắc chắn được câu này. Bạn hỏi thêm chatbot Syna ở góc phải màn hình nhé!');

// rule routes
foreach ([['rule_for_list', 'phiên live có những sản phẩm nào', 'LIST'], ['rule_for_pinned_price', 'sp ghim giá bao nhiêu', 'PRICE'], ['routes_slang_price_to_rules', 'klairs bao nhieu tien', 'PRICE'], ['category_not_handoff', 'kem chống nắng nào', 'CATEGORY']] as [$n, $q, $ans]) {
    $ai = new FakeAi(); [$r] = $make($ai);
    $res = $run($r, $q, fn() => $ans);
    $check($n, $res['source'] === 'rule' && $res['answer'] === $ans && $res['handoff'] === null && $ai->calls === 0);
}

// ai routes
foreach ([['ai_for_advice', 'da dầu mụn dùng klairs được không'], ['ai_for_compare', 'klairs với hada labo khác gì'], ['ai_for_advice_with_price', 'klairs giá bao nhiêu, có hợp da dầu không'], ['ai_for_off_topic', 'hôm nay trời đẹp ha'], ['mixed_session_and_foreign_goes_ai', 'klairs với bioderma cái nào tốt hơn'], ['category_redirect_goes_ai', 'kem chống nắng nào']] as [$n, $q]) {
    $ai = new FakeAi(); [$r] = $make($ai);
    $res = $run($r, $q, $redirect);
    $check($n, $res['source'] === 'ai' && $res['answer'] === 'Serum Klairs hợp da dầu bạn nhé.' && $ai->calls === 1 && $res['handoff'] === null);
}

$ai = new FakeAi(); [$r] = $make($ai);
$res = $run($r, 'cerave có hợp da dầu không', $redirect);
$p105 = null; foreach ($ai->lastProducts as $p) if ($p['id'] === '105') $p105 = $p;
$check('sold_out_session_product_not_handoff', $res['source'] === 'ai' && $p105 !== null && $p105['stock'] === 0);

// handoff
$ai = new FakeAi(); [$r] = $make($ai);
$res = $run($r, 'có bioderma không', $redirect);
$h = $res['handoff']['products'] ?? [];
$check('handoff_single', $res['source'] === 'handoff' && str_starts_with($res['answer'], 'Tiếc quá, hôm nay phiên live chưa có Nước tẩy trang Bioderma')
    && ($h[0]['id'] ?? '') === '104' && str_ends_with($h[0]['detail_url'] ?? '', 'r=chitiet&id=104') && ($h[0]['price'] ?? 0) === 420000 && $ai->calls === 0
    && str_contains($res['answer'], 'bạn có thể hỏi thêm về sản phẩm này') === true);
$check('handoff_card_keys', array_keys($h[0] ?? []) === ['id', 'name', 'brand', 'image_url', 'detail_url', 'price'] && ($h[0]['image_url'] ?? '') !== '');

$ai = new FakeAi(); [$r, $cat] = $make($ai);
$cat->search = ['301', '302', '303', '304'];
$res = $run($r, 'có bioderma không', $redirect);
$check('handoff_many', $res['source'] === 'handoff' && count($res['handoff']['products']) === 3 && substr_count($res['answer'], 'Bioderma') === 3
    && str_contains($res['answer'], 'Bạn có thể hỏi thêm ở chatbot Syna góc phải màn hình nhé!'));

$ai = new FakeAi(); [$r] = $make($ai, null, false);
$res = $run($r, 'có bioderma không', $redirect);
$check('handoff_disabled', $res['source'] !== 'handoff' && $res['source'] === 'ai');

// TC38 and generic descriptive questions must reach offSession (rule says REDIRECT) and still not hand off
foreach (['category_not_handoff' => ['kem chống nắng nào', ['201', '202']],
          'generic_serum_da_dau_mun' => ['serum nào cho da dầu mụn', ['401']],
          'generic_srm_da_dau_mun' => ['sữa rửa mặt nào cho da dầu mụn', ['401']],
          'generic_kem_duong_da_dau_mun' => ['kem dưỡng cho da dầu mụn', ['401']]] as $n => [$q, $found]) {
    $ai = new FakeAi(); [$r, $cat] = $make($ai);
    $cat->search = $found;
    $res = $run($r, $q, $redirect);
    $check($n, $res['source'] !== 'handoff' && $res['handoff'] === null);
}
$ai = new FakeAi(); [$r, $cat] = $make($ai);
$cat->search = ['402'];
$res = $run($r, 'có bán Cosrx Snail Mucin không', $redirect);
$check('named_foreign_brand_still_handoff', $res['source'] === 'handoff' && ($res['handoff']['products'][0]['id'] ?? '') === '402');

// fallback / generic
$ai = new FakeAi(); $ai->result = null; [$r] = $make($ai);
$res = $run($r, 'klairs có hợp da dầu không', fn() => 'MO_TA');
$check('staff_when_ai_fails_on_advice', $res['source'] === 'staff' && $res['answer'] === '' && $res['handoff'] === null);
$ai = new FakeAi(); $ai->result = null; [$r] = $make($ai);
$res = $run($r, 'hôm nay trời đẹp ha', $redirect);
$check('generic_when_fallback_is_redirect', $res['source'] === 'generic' && $res['answer'] === LiveSyna::GENERIC && $res['handoff'] === ['products' => []]);

foreach ([
    ['guard_rejects_price', ['answer' => 'Serum Klairs giá 260k nhé.', 'product_ids' => ['103']]],
    ['guard_rejects_brand', ['answer' => 'Bioderma cũng hợp da dầu đó bạn.', 'product_ids' => []]],
    ['guard_rejects_id', ['answer' => 'Mình gợi ý món này nhé.', 'product_ids' => ['999']]],
    ['guard_rejects_medical', ['answer' => 'Serum này chữa khỏi mụn cho bạn.', 'product_ids' => ['103']]],
] as [$n, $result]) {
    $ai = new FakeAi(); $ai->result = $result; [$r] = $make($ai);
    $res = $run($r, 'klairs có hợp da dầu không', fn() => 'MO_TA');
    $check($n, $res['source'] === 'staff' && $res['answer'] === '' && $res['handoff'] === null);
}

// Redis down (aiOutage): câu tư vấn chờ nhân viên, câu dữ kiện/mua/ngoài phiên giữ nguyên
[$r] = $make(null, null, true, true);
$res = $run($r, 'klairs có hợp da dầu không', fn() => 'MO_TA');
$check('outage_advice_to_staff', $res['source'] === 'staff' && $res['answer'] === '' && $res['handoff'] === null);
$res = $run($r, 'klairs giá bao nhiêu', fn() => 'Klairs giá 299.000đ');
$check('outage_price_keeps_rule', $res['source'] === 'rule' && $res['answer'] === 'Klairs giá 299.000đ');
$res = $run($r, 'có bioderma không', $redirect);
$check('outage_off_session_keeps_handoff', $res['source'] === 'handoff' && ($res['handoff']['products'][0]['id'] ?? '') === '104');
$res = $run($r, 'ship bao lâu', fn() => 'SHIP_RULE');
$check('outage_shipping_keeps_rule', $res['source'] === 'rule' && $res['answer'] === 'SHIP_RULE');

// cache
$ai = new FakeAi(); $cache = new FakeCache(); [$r] = $make($ai, $cache);
$a = $run($r, 'da dầu mụn dùng klairs được không', $redirect);
$b = $run($r, 'da dầu mụn dùng klairs được không', $redirect);
$check('cache_hit', $a['source'] === 'ai' && $b['source'] === 'cache' && $ai->calls === 1 && $b['answer'] === $a['answer']);
$run($r, 'da dầu mụn dùng klairs được không', $redirect, ['101' => 99000.0, '103' => 289000.0, '105' => 329000.0]);
$check('cache_invalidates_on_price', $ai->calls === 2);

$ai = new FakeAi(); [$r] = $make($ai, null);
$res = $run($r, 'da dầu mụn dùng klairs được không', $redirect);
$check('works_without_cache', $res['source'] === 'ai');

// AI disabled
[$r] = $make(null);
$res = $run($r, 'da dầu mụn dùng klairs được không', fn() => 'MO_TA');
$check('ai_disabled_keeps_old_behavior', in_array($res['source'], ['rule', 'fallback'], true) && $res['answer'] === 'MO_TA');
$res = $run($r, 'hôm nay trời đẹp ha', $redirect);
$check('ai_disabled_redirect', $res['source'] === 'rule' && $res['answer'] === LiveSyna::REDIRECT && $res['handoff'] === null);

// payload
$many = [];
for ($i = 1; $i <= 20; $i++) $many[(string)$i] = ['ma_san_pham' => (string)$i, 'ten_san_pham' => "P$i", 'gia_ban' => 1000 * $i];
$many['103'] = $items['103'];
[$r] = $make(new FakeAi());
$payload = $r->aiProducts($many, ['103' => 299000.0], '103');
$byId = []; foreach ($payload as $p) $byId[$p['id']] = $p;
$check('payload_limits', count($payload) === 15 && isset($byId['103']) && mb_strlen($byId['103']['ingredients']) === 400
    && mb_strlen($byId['103']['description']) === 500 && mb_strlen($byId['103']['usage']) === 300
    && $byId['103']['pinned'] === true && count(array_filter($payload, fn($p) => $p['pinned'])) === 1
    && $byId['103']['live_price'] === 299000 && $byId['103']['price'] === 380000 && $byId['103']['stock'] === 8);
$noLive = $r->aiProducts($session, [], '');
$check('payload_live_price_null', $noLive[0]['live_price'] === null);
// skin type (loai_da) reaches the AI payload
$skinItems = [
    'S1' => ['ma_san_pham' => 'S1', 'ten_san_pham' => 'S1', 'loai_da' => 'Da dầu/Hỗn hợp dầu'],
    'S2' => ['ma_san_pham' => 'S2', 'ten_san_pham' => 'S2', 'loai_da' => 'Unknown'],
    'S3' => ['ma_san_pham' => 'S3', 'ten_san_pham' => 'S3'],
    'S4' => ['ma_san_pham' => 'S4', 'ten_san_pham' => 'S4', 'loai_da' => ['Da dầu', 'Da mụn']],
    'S5' => ['ma_san_pham' => 'S5', 'ten_san_pham' => 'S5', 'loai_da' => '  N/A '],
    'S6' => ['ma_san_pham' => 'S6', 'ten_san_pham' => 'S6', 'loai_da' => 'Không rõ'],
];
$skinPayload = []; foreach ($r->aiProducts($skinItems, [], '') as $p) $skinPayload[$p['id']] = $p;
$check('skin_type_present', ($skinPayload['S1']['skin_type'] ?? null) === 'Da dầu/Hỗn hợp dầu');
$check('skin_type_unknown_empty', ($skinPayload['S2']['skin_type'] ?? null) === '');
$check('skin_type_missing_empty', ($skinPayload['S3']['skin_type'] ?? null) === '');
$check('skin_type_array_joined', ($skinPayload['S4']['skin_type'] ?? null) === 'Da dầu, Da mụn');
$check('skin_type_placeholders_empty', ($skinPayload['S5']['skin_type'] ?? null) === '' && ($skinPayload['S6']['skin_type'] ?? null) === '');
$check('isAdvice', LiveSynaResponder::isAdvice('klairs co hop da dau khong') && !LiveSynaResponder::isAdvice('sp ghim gia bao nhieu'));

// F3: natural wording reaches the out-of-session handoff with a clean lookup
foreach ([['f3_co_ban_bioderma', 'có bán bioderma không', 'bioderma', '104'],
          ['f3_shop_oi', 'shop ơi có bioderma không ạ', 'bioderma', '104'],
          ['f3_ben_minh_cosrx', 'bên mình có Cosrx Snail Mucin không bạn', 'cosrx snail mucin', '402']] as [$n, $q, $lookup, $id]) {
    $ai = new FakeAi(); [$r, $cat] = $make($ai);
    $res = $run($r, $q, $redirect);
    $check($n, $res['source'] === 'handoff' && ($res['handoff']['products'][0]['id'] ?? '') === $id && $cat->queries === [$lookup] && $ai->calls === 0);
}
$cocoon = ['501' => ['ma_san_pham' => '501', 'ten_san_pham' => 'Nước tẩy trang bí đao Cocoon 500ml', 'thuong_hieu' => 'Cocoon', 'loai_san_pham' => 'nước tẩy trang', 'gia_ban' => 200000, 'so_luong_ton_kho' => 5]];
$ai = new FakeAi(); [$r, $cat] = $make($ai);
$res = $r->respond('room-1', 'có nước tẩy trang Bioderma không', $cocoon, [], '501', $redirect);
$check('f3_generic_words_foreign_brand_handoff', $res['source'] === 'handoff' && ($res['handoff']['products'][0]['id'] ?? '') === '104' && $cat->queries === ['bioderma']);
$ai = new FakeAi(); $ai->result = ['answer' => 'Cocoon bí đao hợp da dầu bạn nhé.', 'product_ids' => ['501']]; [$r, $cat] = $make($ai);
$res = $r->respond('room-1', 'cocoon bí đao có hợp da dầu không', $cocoon, [], '501', $redirect);
$check('f3_own_brand_not_handoff', $res['source'] === 'ai' && $res['handoff'] === null && $cat->queries === []);
$ai = new FakeAi(); [$r, $cat] = $make($ai);
$res = $r->respond('room-1', 'nước tẩy trang bí đao dùng sao', $cocoon, [], '501', $redirect);
$check('f3_own_name_tokens_not_handoff', $res['source'] !== 'handoff');
foreach ([['f3_generic_serum', 'serum nào cho da dầu mụn'], ['f3_generic_kcn', 'kem chống nắng nào']] as [$n, $q]) {
    $ai = new FakeAi(); [$r, $cat] = $make($ai);
    $cat->search = ['401', '201'];
    $res = $run($r, $q, $redirect);
    $check($n, $res['source'] !== 'handoff');
}
$ai = new FakeAi(); [$r, $cat] = $make($ai);
$res = $run($r, 'vitamin c chống oxy hóa có hợp da dầu không', $redirect);
$check('f3_ambiguous_brand_not_detected_in_question', $res['source'] === 'ai' && !in_array('oxy', $cat->queries, true));

// F5: usage questions about a session product are advice
foreach (['f5_buoi_sang' => 'klairs dùng buổi sáng được không', 'f5_co_mui' => 'klairs có mùi không', 'f5_cho_nam' => 'klairs dùng cho nam được không'] as $n => $q) {
    $ai = new FakeAi(); [$r] = $make($ai);
    $res = $run($r, $q, fn() => 'PRICE_LINE');
    $check($n, $res['source'] === 'ai' && $ai->calls === 1);
}
$check('f5_cach_dung_still_rule', !LiveSynaResponder::isAdvice('klairs cach dung the nao'));
$check('f5_isAdvice_punct', LiveSynaResponder::isAdvice(SupportKnowledge::fold('klairs dùng được không?')));

// F12: brand list failure is visible but fail-open
$logFile = sys_get_temp_dir() . '/live_syna_responder_' . getmypid() . '.log';
@unlink($logFile);
$prevLog = ini_set('error_log', $logFile);
$ai = new FakeAi(); [$r, $cat] = $make($ai);
$cat->brandsThrow = true;
$res = $run($r, 'da dầu mụn dùng klairs được không', $redirect);
ini_set('error_log', (string)$prevLog);
$logged = is_file($logFile) ? (string)file_get_contents($logFile) : '';
@unlink($logFile);
$check('f12_brand_failure_logged_failopen', $res['source'] === 'ai' && substr_count($logged, '[LIVE_SYNA] brand list unavailable: RuntimeException') === 1 && !str_contains($logged, 'klairs'));

// F2a: placeholder brands are not brand names
$check('f2_placeholder_brand', SanPham::isPlaceholderBrandName('Unknown') && SanPham::isPlaceholderBrandName(' khác ') && SanPham::isPlaceholderBrandName('N/A') && !SanPham::isPlaceholderBrandName('Klairs'));

// F13: invalid UTF-8 in a catalog string does not disable the AI
$bad = $items; $bad['103']['mo_ta'] = "m\xB1o ta";
$ai = new FakeAi(); $catalog = new ResponderCatalog($bad);
$r = new LiveSynaResponder($catalog, $ai->client, new FakeCache(), true);
$res = $r->respond('room-1', 'da dầu mụn dùng klairs được không', array_intersect_key($bad, ['101' => 1, '103' => 1]), ['103' => 299000.0], '103', $redirect);
$check('f13_invalid_utf8_still_answers', $res['source'] === 'ai' && $ai->calls === 1);

// Follow-up: buy/checkout/shipping questions stay with the deterministic rule
foreach (['mua ngay được không', 'đặt hàng được không', 'thanh toán cod được không', 'mua 2 klairs được không', 'ship bao lâu'] as $q) {
    $ai = new FakeAi(); [$r] = $make($ai);
    $res = $run($r, $q, fn() => 'CHECKOUT_GUIDE');
    $check('buy_intent_rule_' . $q, $res['source'] === 'rule' && $res['answer'] === 'CHECKOUT_GUIDE' && $ai->calls === 0 && !LiveSynaResponder::isAdvice(SupportKnowledge::fold($q)));
}

// Task 1: free-form question about one session product goes to AI, AI sees only that product
$ffItems = [
    '911' => ['ma_san_pham' => '911', 'ten_san_pham' => 'Serum Klairs Freshly Juiced Vitamin Drop', 'thuong_hieu' => 'Klairs', 'loai_san_pham' => 'serum', 'gia_ban' => 450000, 'so_luong_ton_kho' => 9],
    '912' => ['ma_san_pham' => '912', 'ten_san_pham' => 'Toner Some By Mi AHA BHA PHA 150ml', 'thuong_hieu' => 'Some By Mi', 'loai_san_pham' => 'toner', 'gia_ban' => 300000, 'so_luong_ton_kho' => 9],
    '913' => ['ma_san_pham' => '913', 'ten_san_pham' => 'Sữa rửa mặt Cocoon bí đao 140ml', 'thuong_hieu' => 'Cocoon', 'loai_san_pham' => 'sữa rửa mặt', 'gia_ban' => 150000, 'so_luong_ton_kho' => 9],
];
$ffPrices = ['911' => 439000.0, '912' => 290000.0, '913' => 140000.0];
$ffRun = static function (string $q, array $ids = ['911']) use ($ffItems, $ffPrices): array {
    $ai = new FakeAi();
    $ai->result = ['answer' => 'Serum này dùng được bạn nhé.', 'product_ids' => ['911']];
    $catalog = new ResponderCatalog($ffItems);
    $r = new LiveSynaResponder($catalog, $ai->client, null, true);
    $rules = 0;
    $res = $r->respond('room-ff', $q, $ffItems, $ffPrices, '911', function () use (&$rules) { $rules++; return 'RULE'; });
    return [$res, $ai, $rules];
};
$idsOf = static fn(FakeAi $ai): array => array_map(static fn($p) => (string)$p['id'], $ai->lastProducts);
[$res, $ai, $rules] = $ffRun('serum Klairs có chống oxy hóa không?');
$check('freeform_one_product_goes_ai', $res['source'] === 'ai' && $rules === 0);
[$res] = $ffRun('serum Klairs');
$check('plain_name_stays_rule', $res['source'] === 'rule');
[$res] = $ffRun('serum Klairs giá bao nhiêu');
$check('fact_question_stays_rule', $res['source'] === 'rule');
[$res, $ai] = $ffRun('da dầu mụn dùng Klairs serum được không');
$check('single_product_payload_only_x', $res['source'] === 'ai' && $idsOf($ai) === ['911']);
[$res, $ai] = $ffRun('Klairs với Some By Mi khác gì?');
$check('compare_keeps_all', $res['source'] === 'ai' && in_array('911', $idsOf($ai), true) && in_array('912', $idsOf($ai), true));
[$res, $ai] = $ffRun('da khô nên chọn món nào trong phiên?');
$check('recommend_keeps_all', $res['source'] === 'ai' && count($ai->lastProducts) === 3);
[$res, $ai] = $ffRun('Klairs giá bao nhiêu, có hợp da dầu không?');
$check('tc41_still_ai_with_live_price', $res['source'] === 'ai' && $idsOf($ai) === ['911'] && ($ai->lastProducts[0]['live_price'] ?? null) === 439000);
[$res, $ai] = $ffRun('sp ghim có mùi không?');
$check('pinned_freeform_goes_ai_focus_pinned', $res['source'] === 'ai' && $idsOf($ai) === ['911']);
[$res, $ai, $rules] = $ffRun('sp này dùng sao ạ?');
$check('pinned_freeform_no_advice_word', $res['source'] === 'ai' && $idsOf($ai) === ['911'] && $rules === 0);
[$res] = $ffRun('mua ngay được không?');
$check('buy_intent_still_rule', $res['source'] === 'rule');
[$res] = $ffRun('mua 2 Klairs được không?');
$check('buy_with_name_still_rule', $res['source'] === 'rule');

foreach ([['fact_price_tien', 'Klairs bao nhiêu tiền?', 'rule'], ['fact_price_trailing_bao_nhieu', 'serum Klairs bao nhiêu?', 'rule'],
          ['fact_stock_con_khong', 'Klairs còn không?', 'rule'], ['fact_stock_con_khong_a', 'Klairs còn không ạ?', 'rule'],
          ['fact_stock_het_chua', 'Klairs hết chưa?', 'rule'], ['volume_stays_ai', 'Klairs mấy ml?', 'ai'],
          ['bao_nhieu_mid_sentence_stays_ai', 'Klairs dùng bao nhiêu lần một ngày?', 'ai']] as [$n, $q, $src]) {
    [$res] = $ffRun($q);
    $check($n, $res['source'] === $src);
}

// I1: trailing particles after the question word still make a free-form question
foreach ([['q_khong_a', 'serum Klairs có chống oxy hóa không ạ'], ['q_ko_a', 'serum Klairs có chống oxy hóa ko ạ'],
          ['q_khong_vay', 'Klairs chống oxy hóa không vậy'], ['q_khong_shop', 'Klairs chống oxy hóa không shop'],
          ['q_no_diacritics', 'serum klairs co chong oxy hoa khong a'], ['q_lam_kho_da', 'Klairs có làm khô da không ạ']] as [$n, $q]) {
    [$res] = $ffRun($q);
    $check($n, $res['source'] === 'ai');
}
[$res] = $ffRun('serum Klairs');
$check('q_bare_name_stays_rule', $res['source'] === 'rule');
[$res] = $ffRun('Klairs nhé');
$check('q_name_nhe_stays_rule', $res['source'] === 'rule');
[$res] = $ffRun('Klairs còn không ạ');
$check('q_stock_no_qmark_stays_rule', $res['source'] === 'rule');

// M1: bare "tien"/"gia" inside other words must not look like a price question
foreach ([['m1_dau_tien', 'Klairs dùng đầu tiên trong routine không?'], ['m1_tien_mang', 'Klairs có tiện mang đi du lịch không?'],
          ['m1_hang_gia', 'Klairs có hàng giả không?'], ['m1_da_gia', 'da già dùng Klairs ổn không?'],
          ['m1_tham_gia', 'Klairs có tham gia live không?']] as [$n, $q]) {
    [$res] = $ffRun($q);
    $check($n, $res['source'] === 'ai');
}
foreach ([['m1_gia_bao_nhieu', 'Klairs giá bao nhiêu?'], ['m1_bao_nhieu_tien', 'Klairs bao nhiêu tiền?']] as [$n, $q]) {
    [$res] = $ffRun($q);
    $check($n, $res['source'] === 'rule');
}

$responderSrc = (string)file_get_contents(__DIR__ . '/../../app/services/LiveSynaResponder.php');
$check('checkout_pattern_shared', str_contains($responderSrc, 'LiveSyna::CHECKOUT_PATTERN') && !str_contains($responderSrc, 'chot don|dat hang'));

echo PHP_EOL . "{$pass} passed, {$fail} failed" . PHP_EOL;
exit($fail ? 1 : 0);
