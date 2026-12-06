<?php
// Test thuần PHP (không DB, không mạng) cho M5 chụp bảng thành phần: client label/analyze, presenter, controller, route.
// Chạy: php backend/tests/unit/LabelScanTest.php
require_once __DIR__ . '/../../app/services/SearchRecommendClient.php';
require_once __DIR__ . '/../../app/services/LabelScanPresenter.php';
require_once __DIR__ . '/../../app/controllers/LabelScanController.php';

if (!defined('BASE_URL')) { define('BASE_URL', ''); }

$fail = 0;
$pass = 0;
$check = function (string $name, bool $ok) use (&$fail, &$pass) {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

$sample = [
    'status' => 'ok', 'evil' => 'x',
    'product' => ['name' => 'Toner A', 'brand' => 'B', 'product_type' => 'toner', 'matched_product_id' => '12', 'match_score' => 0.9, 'extra' => 1],
    'ingredients' => ['source' => 'photo', 'total' => 2, 'recognized' => 2, 'raw_text' => str_repeat('a', 7000),
        'items' => [['key' => 'water', 'name' => 'Water', 'name_vi' => null, 'role' => null, 'rank' => 1, 'highlight' => false, 'zzz' => 1]]],
    'conflicts' => [
        ['cart_product_id' => '5', 'cart_product_name' => 'Retinol', 'severity' => 'high', 'timing' => 'same_session', 'ingredients' => ['a', 'b'], 'advice_vi' => 'x', 'rule_id' => 'r1', 'evidence' => 'e'],
        ['cart_product_id' => '6', 'severity' => 'critical', 'timing' => 'same_session'],
        ['cart_product_id' => '7', 'severity' => 'low', 'timing' => 'ok_alternate_days', 'ingredients' => [], 'advice_vi' => '', 'rule_id' => 'r2', 'evidence' => ''],
    ],
    'schedule' => [], 'skin_fit' => ['verdict' => 'caution', 'profile' => ['skin_type' => 'dau', 'sensitive' => true, 'concerns' => ['mun']],
        'good' => [], 'caution' => [['rule_id' => 'c1', 'reason_vi' => 'r', 'ingredients' => ['AHA']]], 'avoid' => []],
    'alternatives' => [
        ['product_id' => '20', 'reason_code' => 'gentler_fits_skin', 'reason_params' => ['x'], 'overlaps' => [
            ['group' => 'retinoids', 'label_vi' => 'retinoid', 'cart_product_id' => '5', 'cart_product_name' => ''],
            ['group' => 'bogus', 'label_vi' => 'x', 'cart_product_id' => '5', 'cart_product_name' => 'n'],
            ['group' => 'vitamin_c', 'label_vi' => 'vitamin C', 'cart_product_id' => 'bad id!', 'cart_product_name' => 'n'],
            ['group' => 'exfoliating_acids', 'label_vi' => str_repeat('l', 100), 'cart_product_id' => '5', 'cart_product_name' => str_repeat('n', 300)],
        ]],
        ['product_id' => '21', 'reason_code' => 'no_cart_conflict', 'reason_params' => []],
        ['product_id' => '22', 'reason_code' => 'no_cart_conflict', 'reason_params' => []],
        ['product_id' => '23', 'reason_code' => 'no_cart_conflict', 'reason_params' => []],
    ],
    'warnings' => ['cart_empty', 'internal_error', 'bogus', 'cart_empty'], 'summary_vi' => str_repeat('s', 900),
    'sunscreen_note' => true, 'took_ms' => 42,
];

// ---------- validateLabelResponse ----------
$v = SearchRecommendClient::validateLabelResponse($sample);
$check('validate: bỏ khóa lạ ở gốc / product / items', is_array($v) && !isset($v['evil']) && !isset($v['product']['extra']) && !isset($v['ingredients']['items'][0]['zzz']));
$check('validate: kẹp raw_text 6000, summary 600', mb_strlen($v['ingredients']['raw_text']) === 6000 && mb_strlen($v['summary_vi']) === 600);
$check('validate: bỏ xung đột severity lạ, giữ cart_product_name', count($v['conflicts']) === 2 && $v['conflicts'][0]['cart_product_name'] === 'Retinol' && !isset($v['conflicts'][1]['cart_product_name']));
$check('validate: alternatives ≤ 3, warnings lọc + bỏ trùng, giữ internal_error', count($v['alternatives']) === 3 && $v['warnings'] === ['cart_empty', 'internal_error']);
$check('validate: sunscreen_note + took_ms + skin_fit', $v['sunscreen_note'] === true && $v['took_ms'] === 42 && $v['skin_fit']['profile']['skin_type'] === 'dau' && $v['skin_fit']['caution'][0]['rule_id'] === 'c1');
$bad = $sample; $bad['status'] = 'weird';
$check('validate: status sai -> null', SearchRecommendClient::validateLabelResponse($bad) === null);
$bad = $sample; $bad['conflicts'] = 'x';
$check('validate: sai kiểu conflicts -> null', SearchRecommendClient::validateLabelResponse($bad) === null);
$bad = $sample; $bad['ingredients'] = 'x';
$check('validate: sai kiểu ingredients -> null', SearchRecommendClient::validateLabelResponse($bad) === null);
$many = $sample;
$many['ingredients']['items'] = array_fill(0, 200, ['key' => 'k', 'name' => 'n', 'name_vi' => null, 'role' => null, 'rank' => null, 'highlight' => false]);
$many['conflicts'] = array_fill(0, 40, $sample['conflicts'][0]);
$many['warnings'] = array_fill(0, 30, 'cart_empty');
$vm = SearchRecommendClient::validateLabelResponse($many);
$check('validate: items ≤ 120, conflicts ≤ 20', count($vm['ingredients']['items']) === 120 && count($vm['conflicts']) === 20);

$ov = $v['alternatives'][0]['overlaps'];
$check('validate: overlaps bỏ group lạ / id sai, kẹp độ dài', count($ov) === 2 && $ov[0]['group'] === 'retinoids' && mb_strlen($ov[1]['label_vi']) === 80 && mb_strlen($ov[1]['cart_product_name']) === 200);
$check('validate: thiếu overlaps -> []', $v['alternatives'][1]['overlaps'] === []);
$lvRaw = $sample;
$lvRaw['alternatives'][0]['overlaps'] = [
    ['group' => 'retinoids', 'label_vi' => 'retinoid', 'cart_product_id' => '5', 'cart_product_name' => 'n', 'level' => 'info'],
    ['group' => 'vitamin_c', 'label_vi' => 'vitamin C', 'cart_product_id' => '5', 'cart_product_name' => 'n', 'level' => 'zzz'],
    ['group' => 'exfoliating_acids', 'label_vi' => 'axit', 'cart_product_id' => '5', 'cart_product_name' => 'n'],
];
$lvOv = SearchRecommendClient::validateLabelResponse($lvRaw)['alternatives'][0]['overlaps'];
$check('validate: overlap level giữ warn/info, lạ hoặc thiếu -> warn', array_column($lvOv, 'level') === ['info', 'warn', 'warn']);
$check('validate: overlaps mặc định level warn', $ov[0]['level'] === 'warn');

// ---------- labelAnalyze với transport giả ----------
$store = [];
$stateStore = [
    'get' => function ($key) use (&$store) { return $store[$key] ?? null; },
    'set' => function ($key, $val) use (&$store) { $store[$key] = $val; },
];
$seen = [];
$status = 200;
$body = json_encode($sample);
$transport = function ($url, $b, $headers, $timeoutMs, $connectMs, $method = 'POST') use (&$seen, &$status, &$body) {
    $seen = compact('url', 'b', 'headers', 'timeoutMs', 'method');
    return ['status' => $status, 'body' => $body, 'error' => ''];
};
$c = new SearchRecommendClient('http://ai-service:5001/api/search/recommend', 'tok', 1200, 300, $transport, $stateStore);
$out = $c->labelAnalyze(['ingredients_text' => 'Water, Glycerin'], 'req-12345678');
$check('client: 200 -> mảng đã validate', is_array($out) && $out['status'] === 'ok' && !isset($out['evil']));
$check('client: URL /api/label/analyze, POST, timeout 25000', $seen['url'] === 'http://ai-service:5001/api/label/analyze' && $seen['method'] === 'POST' && $seen['timeoutMs'] === 25000);
$check('client: token + X-Request-Id + body JSON', in_array('X-Internal-Token: tok', $seen['headers'], true) && in_array('X-Request-Id: req-12345678', $seen['headers'], true) && json_decode($seen['b'], true) === ['ingredients_text' => 'Water, Glycerin']);
foreach ([413 => 'too_large', 429 => 'rate_limited', 404 => 'disabled'] as $st => $code) {
    $status = $st; $body = '{}';
    $r = $c->labelAnalyze(['ingredients_text' => 'x']);
    $check("client: HTTP $st -> __error $code", $r === ['__error' => $code]);
}
$status = 500; $body = '{}';
$check('client: 500 -> null', $c->labelAnalyze(['ingredients_text' => 'x']) === null);
$status = 0;
$check('client: timeout -> null', $c->labelAnalyze(['ingredients_text' => 'x']) === null);
$status = 200; $body = '{"status":"nope"}';
$check('client: 200 sai cấu trúc -> null', $c->labelAnalyze(['ingredients_text' => 'x']) === null);
$store = [];
$calls = 0;
$down = function () use (&$calls) { $calls++; return ['status' => 0, 'body' => '', 'error' => 'refused']; };
$cd = new SearchRecommendClient('http://x/api/search/recommend', '', 1200, 300, $down, $stateStore);
$res = [];
for ($i = 0; $i < 4; $i++) { $res[] = $cd->labelAnalyze(['ingredients_text' => 'x']); }
$check('breaker label: 3 lỗi mở breaker riêng, lần 4 không gọi', $res === [null, null, null, null] && $calls === 3 && $cd->isOpen('label:breaker:v1') && !$cd->isOpen() && !$cd->isOpen('search:cart:breaker:v1'));

// ---------- presenter ----------
$rows = [
    '12' => ['ma_san_pham' => '12', 'ten_san_pham' => 'Toner <A>', 'gia_ban' => 100000, 'hinh_anh' => 'http://img/a.jpg|http://img/b.jpg'],
    '5' => ['ma_san_pham' => '5', 'ten_san_pham' => 'Retinol', 'gia_ban' => '250000', 'hinh_anh' => ''],
    '20' => ['ma_san_pham' => '20', 'ten_san_pham' => 'Alt 20', 'gia_ban' => 90000, 'hinh_anh' => 'i20.jpg'],
];
$asked = null;
$lookup = function (array $ids) use ($rows, &$asked) { $asked = $ids; return array_intersect_key($rows, array_flip($ids)); };
$pr = LabelScanPresenter::present($v, $lookup);
$check('presenter: gắn cart_product, bỏ xung đột thiếu sản phẩm', count($pr['conflicts']) === 1 && $pr['conflicts'][0]['cart_product']['id'] === '5' && $pr['conflicts'][0]['cart_product']['name'] === 'Retinol' && $pr['conflicts'][0]['cart_product']['price'] == 250000);
$check('presenter: alternatives hydrate, bỏ thiếu', count($pr['alternatives']) === 1 && $pr['alternatives'][0]['id'] === '20' && $pr['alternatives'][0]['reason_code'] === 'gentler_fits_skin' && $pr['alternatives'][0]['reason_params'] === ['x'] && strpos($pr['alternatives'][0]['url'], 'r=chitiet&id=20') !== false);
$check('presenter: overlaps đi qua, tên rỗng lấy từ lookup', count($pr['alternatives'][0]['overlaps']) === 2 && $pr['alternatives'][0]['overlaps'][0]['cart_product_name'] === 'Retinol' && in_array('5', $asked, true));
$check('presenter: product.url khi khớp, chuỗi giữ nguyên (không escape)', strpos($pr['product']['url'] ?? '', 'r=chitiet&id=12') !== false);
$check('presenter: lookup gọi một lần với id duy nhất', is_array($asked) && count($asked) === count(array_unique($asked)) && in_array('12', $asked, true));
$pr2 = LabelScanPresenter::present($v, fn(array $ids) => []);
$check('presenter: không tìm thấy -> không url, matched null', !isset($pr2['product']['url']) && $pr2['product']['matched_product_id'] === null && $pr2['conflicts'] === [] && $pr2['alternatives'] === []);

// ---------- presentHistory (mở lại hội thoại đã đăng nhập) ----------
$stored = $sample; unset($stored['evil']); $stored['usage'] = [['provider' => 'groq', 'model' => 'm', 'ok' => true]];
$msgs = [
    ['role' => 'user', 'content' => 'u', 'label_thumb' => true],
    ['role' => 'assistant', 'content' => 'a', 'products' => [], 'label_scan' => $stored],
    ['role' => 'assistant', 'content' => 'bad', 'label_scan' => ['status' => 'zzz']],
    ['role' => 'assistant', 'content' => 'str', 'label_scan' => 'x'],
    ['role' => 'assistant', 'content' => 'plain'],
];
$ph = LabelScanPresenter::presentHistory($msgs, ['SearchRecommendClient', 'validateLabelResponse'], $lookup);
$check('history: tin có label_scan hợp lệ được present (cart_product, không usage)', isset($ph[1]['label_scan']['conflicts'][0]['cart_product']['name']) && !isset($ph[1]['label_scan']['usage']) && $ph[1]['content'] === 'a');
$check('history: label_scan sai contract / không phải mảng -> bỏ khóa', !array_key_exists('label_scan', $ph[2]) && !array_key_exists('label_scan', $ph[3]) && $ph[2]['content'] === 'bad');
$check('history: tin thường và label_thumb giữ nguyên', $ph[0] === $msgs[0] && $ph[4] === $msgs[4]);
$noUsage = $stored; unset($noUsage['usage']);
$ph2 = LabelScanPresenter::presentHistory([['label_scan' => $noUsage]], ['SearchRecommendClient', 'validateLabelResponse'], $lookup);
$check('history: dữ liệu lưu không có usage vẫn hợp lệ', isset($ph2[0]['label_scan']['product']['url']));
$ph3 = LabelScanPresenter::presentHistory([['label_scan' => $stored]], ['SearchRecommendClient', 'validateLabelResponse'], function () { throw new RuntimeException('db'); });
$check('history: lookup ném lỗi -> bỏ label_scan, không ném', !array_key_exists('label_scan', $ph3[0]));

// ---------- controller helpers ----------
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
[$mime, $err] = LabelScanController::checkImage($png, 1024 * 1024);
$check('image: PNG thật được nhận', $mime === 'image/png' && $err === null);
[$mime, $err] = LabelScanController::checkImage('this is plain text pretending to be a jpg', 1024 * 1024);
$check('image: text giả .jpg -> bad_type', $mime === null && $err === 'bad_type');
[$mime, $err] = LabelScanController::checkImage($png, 10);
$check('image: vượt giới hạn -> too_large', $err === 'too_large');
$check('image: giới hạn hiệu dụng = min(5MB upload, 4MB Flask)', LabelScanController::maxImageBytes('5', '4') === 4 * 1048576 && LabelScanController::maxImageBytes('3', '4') === 3 * 1048576);
$check('text: <20 và >6000 bị từ chối, trim', LabelScanController::checkText('short')[1] === 'bad_text' && LabelScanController::checkText(str_repeat('a', 6001))[1] === 'bad_text' && LabelScanController::checkText('  ' . str_repeat('a', 20) . '  ') === [str_repeat('a', 20), null]);
$check('override: chỉ giữ giá trị hợp lệ', LabelScanController::parseOverride('{"skin_type":"dau","sensitive":true,"x":1}') === ['skin_type' => 'dau', 'sensitive' => true] && LabelScanController::parseOverride('{"skin_type":"xx"}') === null && LabelScanController::parseOverride('garbage') === null);
$check('csrf: so khớp / lệch / rỗng', LabelScanController::csrfOk('abc', 'abc') && !LabelScanController::csrfOk('abd', 'abc') && !LabelScanController::csrfOk('', ''));

// ---------- controller process() với hook giả ----------
$lastPayload = null;
$mkClient = function (int $httpStatus, string $respBody) use (&$lastPayload, $stateStore) {
    return new SearchRecommendClient('http://x/api/search/recommend', 't', 1200, 300, function ($url, $b) use (&$lastPayload, $httpStatus, $respBody) {
        $lastPayload = json_decode($b, true);
        return ['status' => $httpStatus, 'body' => $respBody, 'error' => ''];
    }, $stateStore);
};
$store = [];
$fakeClient = $mkClient(200, json_encode($sample));
$mk = function (array $over = []) use ($fakeClient, $lookup) {
    return new LabelScanController(null, $over + [
        'env' => fn($k, $d) => $k === 'LABEL_SCAN_ENABLED' ? '1' : $d,
        'csrf' => fn() => 'tok123',
        'rate_limit' => fn() => 0,
        'context' => fn() => ['cart_ids' => ['5', '6'], 'email' => 'a@b.c', 'skin_profile' => ['skin_type' => 'da_dau', 'concerns' => []]],
        'client' => fn() => $fakeClient,
        'lookup' => $lookup,
    ]);
};
$srv = ['REQUEST_METHOD' => 'POST'];
$text = str_repeat('Water, Glycerin, ', 3);
[$st, $b] = $mk(['env' => fn($k, $d) => $d])->process(['csrf' => 'tok123', 'ingredients_text' => $text], [], $srv);
$check('controller: cờ tắt -> 404 disabled', $st === 404 && $b['code'] === 'disabled' && $b['ok'] === false);
[$st, $b] = $mk()->process(['csrf' => 'wrong', 'ingredients_text' => $text], [], $srv);
$check('controller: CSRF lệch -> 403 csrf', $st === 403 && $b['code'] === 'csrf');
[$st, $b] = $mk()->process(['csrf' => 'tok123', 'ingredients_text' => $text], [], ['REQUEST_METHOD' => 'GET']);
$check('controller: GET -> 405', $st === 405);
[$st, $b, $h] = $mk(['rate_limit' => fn() => 42])->process(['csrf' => 'tok123', 'ingredients_text' => $text], [], $srv);
$check('controller: rate limit -> 429 + Retry-After', $st === 429 && $b['code'] === 'rate_limited' && $h === ['Retry-After: 42']);
[$st, $b] = $mk()->process(['csrf' => 'tok123', 'ingredients_text' => 'ngắn'], [], $srv);
$check('controller: chữ ngắn -> 400 bad_text', $st === 400 && $b['code'] === 'bad_text');
[$st, $b] = $mk()->process(['csrf' => 'tok123'], [], $srv);
$check('controller: không ảnh không chữ -> 400', $st === 400);
[$st, $b] = $mk()->process(['csrf' => 'tok123', 'ingredients_text' => $text, 'product_type' => 'serum', 'product_name' => 'N', 'conversation_id' => 'conv-1',
    'skin_type_override' => '{"skin_type":"kho","sensitive":false}'], [], $srv);
$p = $lastPayload;
$check('controller: thành công -> ok + result đã hydrate', $st === 200 && $b['ok'] === true && $b['result']['conflicts'][0]['cart_product']['id'] === '5');
$check('controller: payload gửi Flask đúng khóa, giỏ/hồ sơ/email từ server', $p['ingredients_text'] === trim($text) && $p['product_ids'] === ['5', '6'] && $p['skin_profile']['skin_type'] === 'da_dau'
    && $p['email'] === 'a@b.c' && $p['conversation_id'] === 'conv-1' && $p['product_type'] === 'serum' && $p['product_name'] === 'N' && $p['skin_type_override'] === ['skin_type' => 'kho', 'sensitive' => false]);
[$st, $b] = $mk(['context' => fn() => ['cart_ids' => [], 'email' => '', 'skin_profile' => null]])->process(['csrf' => 'tok123', 'ingredients_text' => $text, 'conversation_id' => 'conv-1', 'product_type' => 'bogus'], [], $srv);
$p = $lastPayload;
$check('controller: khách vãng lai không gửi email/conversation_id/skin_profile; product_type sai bị bỏ', !isset($p['email']) && !isset($p['conversation_id']) && !isset($p['skin_profile']) && !isset($p['product_type']) && $p['product_ids'] === []);
$tmp = tempnam(sys_get_temp_dir(), 'lbl');
file_put_contents($tmp, $png);
[$st, $b] = $mk()->process(['csrf' => 'tok123'], ['image' => ['error' => UPLOAD_ERR_OK, 'size' => strlen($png), 'tmp_name' => $tmp]], $srv);
$p = $lastPayload;
$check('controller: ảnh -> image_b64 + image_mime, không có ingredients_text', $st === 200 && $p['image_mime'] === 'image/png' && base64_decode($p['image_b64']) === $png && !isset($p['ingredients_text']));
file_put_contents($tmp, 'not an image at all');
[$st, $b] = $mk()->process(['csrf' => 'tok123'], ['image' => ['error' => UPLOAD_ERR_OK, 'size' => 19, 'tmp_name' => $tmp]], $srv);
$check('controller: file text -> 415 bad_type', $st === 415 && $b['code'] === 'bad_type');
[$st, $b] = $mk()->process(['csrf' => 'tok123'], ['image' => ['error' => UPLOAD_ERR_OK, 'size' => 9 * 1048576, 'tmp_name' => $tmp]], $srv);
$check('controller: file quá lớn -> 413 too_large', $st === 413 && $b['code'] === 'too_large');
[$st, $b] = $mk()->process(['csrf' => 'tok123'], ['image' => ['error' => UPLOAD_ERR_INI_SIZE, 'size' => 0, 'tmp_name' => '']], $srv);
$check('controller: UPLOAD_ERR_INI_SIZE -> 413', $st === 413);
@unlink($tmp);
$store = [];
[$st, $b] = $mk(['client' => fn() => $mkClient(500, '{}')])->process(['csrf' => 'tok123', 'ingredients_text' => $text], [], $srv);
$check('controller: Flask lỗi -> 200 unavailable + thông báo Vi', $st === 200 && $b['code'] === 'unavailable' && strpos($b['message_vi'], 'Syna tạm thời chưa đọc được ảnh') === 0);
[$st, $b] = $mk(['client' => fn() => $mkClient(413, '{}')])->process(['csrf' => 'tok123', 'ingredients_text' => $text], [], $srv);
$check('controller: Flask 413 -> 413 too_large', $st === 413 && $b['code'] === 'too_large');
[$st, $b, $h] = $mk(['client' => fn() => $mkClient(429, '{}')])->process(['csrf' => 'tok123', 'ingredients_text' => $text], [], $srv);
$check('controller: Flask 429 -> 429 rate_limited', $st === 429 && $b['code'] === 'rate_limited');
[$st, $b] = $mk(['client' => fn() => $mkClient(404, '{}')])->process(['csrf' => 'tok123', 'ingredients_text' => $text], [], $srv);
$check('controller: Flask 404 -> 404 disabled', $st === 404 && $b['code'] === 'disabled');
[$st, $b] = $mk(['client' => function () { throw new RuntimeException('boom'); }])->process(['csrf' => 'tok123', 'ingredients_text' => $text], [], $srv);
$check('controller: exception -> unavailable, không vỡ', $st === 200 && $b['code'] === 'unavailable');


// ---------- fix round 1 ----------
[$st, $b] = $mk()->process(['csrf' => ['x'], 'ingredients_text' => $text], [], $srv);
$check('fix: csrf là mảng -> 403, không warning', $st === 403 && $b['code'] === 'csrf');
$mk(['context' => fn() => ['cart_ids' => ['5', 'bad id!', '../x', 6, '5'], 'email' => str_repeat('a', 250) . '@b.cc', 'skin_profile' => null]])
    ->process(['csrf' => 'tok123', 'ingredients_text' => $text, 'conversation_id' => 'conv-1'], [], $srv);
$p = $lastPayload;
$check('fix: lọc id giỏ theo pattern + bỏ trùng', $p['product_ids'] === ['5', '6']);
$check('fix: email > 254 -> không gửi email/conversation_id', !isset($p['email']) && !isset($p['conversation_id']));
[$st, $b] = $mk()->process(['csrf' => 'tok123', 'ingredients_text' => ['x']], [], $srv);
$check('fix: ingredients_text là mảng -> 400, không warning', $st === 400);

// ---------- ghi nhớ lần chụp cho agent chat (session snapshot) ----------
$resOk = [
    'status' => 'ok',
    'product' => ['name' => '  NIVEA PEARL WHITE  ', 'brand' => 'NIVEA', 'product_type' => 'weird', 'matched_product_id' => '12', 'url' => '/x'],
    'ingredients' => ['items' => array_merge(
        [['name' => 'Aqua', 'highlight' => false], ['name' => '', 'name_vi' => 'Nước', 'highlight' => true], ['name' => '', 'name_vi' => ''], ['name' => 'Glycerin', 'highlight' => true]],
        array_map(fn($n) => ['name' => 'I' . $n . str_repeat('z', 100), 'highlight' => true], range(1, 70))
    )],
    'skin_fit' => ['verdict' => 'caution', 'profile' => ['skin_type' => 'dau', 'sensitive' => true, 'concerns' => ['mun']],
        'good' => [['rule_id' => 'g', 'reason_vi' => str_repeat('é', 400), 'ingredients' => ['Glycerin', 'a', 'b', 'c', 'd', 'e', 'f', '']]],
        'caution' => [['rule_id' => 'c', 'reason_vi' => 'r', 'ingredients' => ['AHA']]], 'avoid' => []],
    'conflicts' => array_fill(0, 5, ['cart_product_name' => 'Retinol', 'cart_product' => ['name' => 'ignored'], 'severity' => 'high', 'advice_vi' => str_repeat('a', 500), 'ingredients' => ['retinol']]),
];
$snap = LabelScanController::sessionSnapshot($resOk, 1000);
$check('snapshot: tên trim, product_type sai -> other, in_shop theo matched id', $snap['name'] === 'NIVEA PEARL WHITE' && $snap['product_type'] === 'other' && $snap['in_shop'] === true && $snap['matched_product_id'] === '12' && $snap['scanned_at'] === 1000);
$check('snapshot: thành phần giữ thứ tự, fallback name_vi, bỏ rỗng, tối đa 60 x 80 ký tự', $snap['ingredients'][0] === 'Aqua' && $snap['ingredients'][1] === 'Nước' && $snap['ingredients'][2] === 'Glycerin' && count($snap['ingredients']) === 60 && max(array_map('mb_strlen', $snap['ingredients'])) <= 80);
$check('snapshot: highlights tối đa 8', count($snap['highlights']) === 8 && $snap['highlights'][0] === 'Nước');
$check('snapshot: skin_fit findings có verdict, reason cắt 300, ingredients <= 6 không rỗng', $snap['skin_fit']['verdict'] === 'caution' && $snap['skin_fit']['profile'] === ['skin_type' => 'dau', 'sensitive' => true]
    && count($snap['skin_fit']['findings']) === 2 && $snap['skin_fit']['findings'][0]['verdict'] === 'caution'
    && $snap['skin_fit']['findings'][1]['verdict'] === 'good' && mb_strlen($snap['skin_fit']['findings'][1]['reason_vi']) === 300 && count($snap['skin_fit']['findings'][1]['ingredients']) === 6);
$check('snapshot: conflicts tối đa 3, advice cắt 300', count($snap['conflicts']) === 3 && mb_strlen($snap['conflicts'][0]['advice_vi']) === 300 && $snap['conflicts'][0]['cart_product_name'] === 'Retinol');
$noMatch = $resOk;
$noMatch['product']['matched_product_id'] = null;
$check('snapshot: không khớp shop -> in_shop false, id rỗng', ($s2 = LabelScanController::sessionSnapshot($noMatch, 1))['in_shop'] === false && $s2['matched_product_id'] === '');
$badId = $resOk;
$badId['product']['matched_product_id'] = 'bad id!';
$check('snapshot: id sai pattern bị bỏ', LabelScanController::sessionSnapshot($badId, 1)['matched_product_id'] === '');
$check('snapshot: status khác ok -> null', LabelScanController::sessionSnapshot(['status' => 'not_label'] + $resOk, 1) === null);
$check('snapshot: không có thành phần -> null', LabelScanController::sessionSnapshot(['ingredients' => ['items' => [['name' => '']]]] + $resOk, 1) === null);

$remembered = [];
$mkR = function (array $over = []) use ($mk, &$remembered) { return $mk(['remember' => function (array $s) use (&$remembered) { $remembered[] = $s; }] + $over); };
$mkR()->remember(['ok' => true, 'result' => $resOk], 5000);
$check('remember: ok -> hook nhận snapshot', count($remembered) === 1 && $remembered[0]['scanned_at'] === 5000 && $remembered[0]['name'] === 'NIVEA PEARL WHITE');
$remembered = [];
$mkR()->remember(['ok'=>true,'result'=>$resOk], 5000, 'ls-a-1');
$check('remember: binds result to the image message, not the previous conversation', ($remembered[0]['message_id'] ?? '') === 'ls-a-1');
$remembered = [];
$mkR()->remember(LabelScanController::error('unavailable'), 5000);
$mkR()->remember(['ok' => true, 'result' => ['status' => 'not_label'] + $resOk], 5000);
$check('remember: lỗi / not_label -> không ghi', $remembered === []);
$thrower = new LabelScanController(null, ['remember' => function () { throw new RuntimeException('x'); }]);
$check('remember: hook ném lỗi -> nuốt, trả false', $thrower->remember(['ok' => true, 'result' => $resOk], 1) === false);
$remembered = [];
[$st, $b] = $mkR()->process(['csrf' => 'tok123', 'ingredients_text' => $text], [], $srv);
$mkR()->remember($b, 7);
$check('remember: kết quả process() thật (sample) -> snapshot có thành phần Water', $st === 200 && count($remembered) === 1 && $remembered[0]['ingredients'] === ['Water']);

// ---------- route / cấu hình ----------
$rootDir = dirname(__DIR__, 3);
foreach (['backend/public/index.php', 'frontend/public/index.php'] as $idx) {
    $src = (string)file_get_contents($rootDir . '/' . $idx);
    $check("route chat_label_scan có trong $idx", preg_match("/case 'chat_label_scan':\s*\/\/[^\n]*\n\s*require_once \\\$backendRoot \. '\/app\/controllers\/LabelScanController\.php';\s*\(new LabelScanController\(\\\$pdo\)\)->scan\(\);/", $src) === 1);
}
$env = (string)file_get_contents($rootDir . '/.env.example');
$check('.env.example có LABEL_ANALYZE_TIMEOUT_MS=25000', preg_match('/^LABEL_ANALYZE_TIMEOUT_MS=25000\s*$/m', $env) === 1);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
