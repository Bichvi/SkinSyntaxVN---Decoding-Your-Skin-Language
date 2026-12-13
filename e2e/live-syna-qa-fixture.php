<?php
declare(strict_types=1);

// Seeds catalog data and one live room for the @syna Q&A HTTP end-to-end run.
// Run after e2e/live-acceptance-fixture.php has created the base accounts:
//   MONGO_DB_NAME=skinsyntax_live_test_xxx php e2e/live-syna-qa-fixture.php [seed-output.json]
// Every run creates a fresh room so the AI answer cache starts empty.
$database = getenv('MONGO_DB_NAME') ?: '';
if (!preg_match('/^skinsyntax_live_test_[a-z0-9]+$/D', $database)) {
    throw new RuntimeException('A dedicated livestream test database is required.');
}
if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI only.');

require dirname(__DIR__) . '/vendor/autoload.php';
$db = (new MongoDB\Client('mongodb://127.0.0.1:27017'))->selectDatabase($database);
if (!$db->nhan_vien->countDocuments(['email' => 'host@live.skinsyntax.test'])) {
    throw new RuntimeException('Run e2e/live-acceptance-fixture.php first.');
}

$upsert = static function ($collection, array $key, array $doc): void {
    $collection->replaceOne($key, $doc + $key, ['upsert' => true]);
};

foreach ([[1, 'Klairs'], [2, 'Some By Mi'], [3, 'Cocoon'], [4, 'Cosrx']] as [$id, $name]) {
    $upsert($db->thuong_hieu, ['ma_thuong_hieu' => 9100 + $id], ['ten_thuong_hieu' => $name]);
}
foreach ([[1, 'Serum'], [2, 'Toner'], [3, 'Sữa rửa mặt'], [4, 'Tinh chất']] as [$id, $name]) {
    $upsert($db->danh_muc, ['ma_danh_muc' => 9100 + $id], ['ten_danh_muc' => $name]);
}
foreach ([[1, 'Hàn Quốc'], [2, 'Việt Nam']] as [$id, $name]) {
    $upsert($db->xuat_xu, ['ma_xuat_xu' => 9100 + $id], ['ten_xuat_xu' => $name]);
}

$products = [
    // id => [name, brand, category, origin, price, stock, ingredients, description, usage, skin type]
    911 => ['Klairs Freshly Juiced Vitamin Drop Serum', 1, 1, 1, 520000, 30,
        'Ascorbic Acid, Panthenol, Niacinamide', 'Serum vitamin C dịu nhẹ giúp da sáng và đều màu.', 'Dùng buổi sáng sau toner.', 'Da thường/Mọi loại da'],
    912 => ['Some By Mi AHA BHA PHA Toner', 2, 2, 1, 380000, 25,
        'Glycolic Acid, Salicylic Acid, Gluconolactone, Tea Tree', 'Toner tẩy tế bào chết nhẹ cho da dầu mụn.', 'Dùng buổi tối, 2 đến 3 lần mỗi tuần.', 'Da dầu/Hỗn hợp dầu'],
    913 => ['Cocoon Bí Đao Sữa Rửa Mặt', 3, 3, 2, 165000, 40,
        'Nước bí đao, Glycerin, Niacinamide', 'Sữa rửa mặt làm sạch dịu nhẹ, phù hợp da dầu.', 'Dùng sáng và tối.', 'Da dầu/Hỗn hợp dầu'],
    921 => ['Cosrx Advanced Snail 96 Mucin Power Essence', 4, 4, 1, 450000, 18,
        'Snail Secretion Filtrate 96%, Betaine, Panthenol', 'Tinh chất ốc sên phục hồi và cấp ẩm.', 'Dùng sau toner, sáng và tối.', 'Da thường/Mọi loại da'],
    922 => ['Cosrx Low pH Good Morning Gel Cleanser', 4, 3, 1, 210000, 22,
        'Tea Tree Leaf Oil, Betaine Salicylate', 'Sữa rửa mặt gel pH thấp buổi sáng.', 'Dùng buổi sáng.', 'Da dầu/Hỗn hợp dầu'],
    923 => ['Cosrx Aloe Soothing Sun Cream', 4, 4, 1, 295000, 15,
        'Aloe Barbadensis Leaf Water', 'Kem chống nắng dịu nhẹ cho da nhạy cảm.', 'Thoa bước cuối buổi sáng.', 'Da nhạy cảm'],
];
foreach ($products as $sku => [$name, $brand, $category, $origin, $price, $stock, $ingredients, $description, $usage, $skinType]) {
    $upsert($db->san_pham, ['ma_san_pham' => $sku], [
        'ten_san_pham' => $name, 'ma_thuong_hieu' => 9100 + $brand, 'ma_danh_muc' => 9100 + $category,
        'ma_xuat_xu' => 9100 + $origin, 'gia_ban' => $price, 'so_luong_ton_kho' => $stock,
        'trang_thai' => 'active', 'thanh_phan' => $ingredients, 'thanh_phan_chinh' => $ingredients,
        'mo_ta' => $description, 'hdsd' => $usage, 'loai_da' => $skinType, 'xuat_xu' => $origin === 1 ? 'Hàn Quốc' : 'Việt Nam',
        'link_hinh_anh' => 'assets/images/logo-header.webp', 'so_luong_da_ban' => 10,
    ]);
}

$room = (string)random_int(1700000000, 1999999999);
$now = date('Y-m-d H:i:s');
$deal = static fn(int $sku, int $price): array => [
    'deal_id' => 'deal_' . bin2hex(random_bytes(6)), 'ma_san_pham' => (string)$sku, 'gia_uu_dai_live' => $price,
    'so_luong_kho_deal' => 10, 'khung_gio_bat_dau' => '', 'khung_gio_ket_thuc' => '',
    'starts_at' => 0, 'ends_at' => 0, 'trang_thai' => 'active',
];
$db->phien_live->insertOne([
    'ma_phong' => (int)$room, 'tieu_de' => 'Syna Q&A E2E ' . $room, 'streamer' => 'Host E2E',
    'khung_gio_bat_dau' => $now, 'khung_gio_ket_thuc' => '',
    'ma_san_pham_ghim' => '911', 'gia_uu_dai_live' => 439000, 'so_luong_kho_deal' => 10,
    'pin_waiting_for_live' => false, 'deal_bat_dau' => date('Y-m-d H:i:s', time() - 60), 'deal_ket_thuc' => '',
    'pin_duration_minutes' => 0,
    'danh_sach_deal' => [$deal(912, 329000), $deal(913, 139000)],
    'bat_ai_cohost' => true, 'syna_revision' => bin2hex(random_bytes(12)),
    'trang_thai' => 'live', 'stream_state' => 'live', 'stream_last_seen' => time() + 86400,
    'stream_source' => 'camera', 'publisher_staff_id' => '2', 'quyen_xem' => 'public', 'live_staff' => [],
    'cho_phep_guest_chat' => true, 'cho_phep_tha_tim' => true, 'cho_phep_voucher' => true,
    'tu_dong_recording' => false, 'active_voucher' => null, 'recording_status' => 'not_started',
    'luot_xem' => 0, 'reaction_count' => 0, 'created_at' => $now, 'updated_at' => $now,
]);

// Optional filler room for the long-history Q&A checks: E2E_FILLER_CHATS=N makes one customer1 question,
// N plain chats, then a Syna reply to that question (same field names LiveController::apiLiveSyna saves).
$fillerRoom = null;
$fillerCount = (int)(getenv('E2E_FILLER_CHATS') ?: 0);
if ($fillerCount > 0) {
    $fillerRoom = (string)random_int(1700000000, 1999999999);
    while ($fillerRoom === $room) $fillerRoom = (string)random_int(1700000000, 1999999999);
    $db->phien_live->insertOne([
        'ma_phong' => (int)$fillerRoom, 'tieu_de' => 'Syna Q&A filler ' . $fillerRoom, 'streamer' => 'Host E2E',
        'khung_gio_bat_dau' => $now, 'khung_gio_ket_thuc' => '',
        'ma_san_pham_ghim' => '911', 'gia_uu_dai_live' => 439000, 'so_luong_kho_deal' => 10,
        'pin_waiting_for_live' => false, 'deal_bat_dau' => date('Y-m-d H:i:s', time() - 60), 'deal_ket_thuc' => '',
        'pin_duration_minutes' => 0, 'danh_sach_deal' => [],
        'bat_ai_cohost' => true, 'syna_revision' => bin2hex(random_bytes(12)),
        'trang_thai' => 'live', 'stream_state' => 'live', 'stream_last_seen' => time() + 86400,
        'stream_source' => 'camera', 'publisher_staff_id' => '2', 'quyen_xem' => 'public', 'live_staff' => [],
        'cho_phep_guest_chat' => true, 'cho_phep_tha_tim' => true, 'cho_phep_voucher' => true,
        'tu_dong_recording' => false, 'active_voucher' => null, 'recording_status' => 'not_started',
        'luot_xem' => 0, 'reaction_count' => 0, 'created_at' => $now, 'updated_at' => $now,
    ]);
    // liveAudience() builds the sender id as "<role>:<ma_kh>"; customer1 is ma_kh 11 in live-acceptance-fixture.php.
    $askerId = 'khach_hang:11';
    $askerName = 'Customer1 E2E';
    $questionText = '@syna da dầu mụn dùng ' . $products[911][0] . ' được không?';
    $questionId = 'chat-' . bin2hex(random_bytes(16));
    $baseMs = (int)(microtime(true) * 1000) - ($fillerCount + 5) * 1000;
    $chats = [[
        '_id' => $questionId, 'room_id' => $fillerRoom, 'sender_id' => $askerId, 'sender_type' => 'customer',
        'sender_name' => $askerName, 'message' => $questionText, 'client_message_id' => 'fill' . bin2hex(random_bytes(6)),
        'sender_avatar' => '', 'is_question' => true, 'reply_to' => '', 'reply_to_sender_name' => '',
        'ai_state' => 'answered', 'ai_pending' => false, 'answered' => true,
        'created_at' => date(DATE_ATOM), 'timestamp_ms' => $baseMs,
    ]];
    for ($i = 1; $i <= $fillerCount; $i++) {
        $chats[] = [
            '_id' => 'chat-' . bin2hex(random_bytes(16)), 'room_id' => $fillerRoom, 'sender_id' => $askerId,
            'sender_type' => 'customer', 'sender_name' => $askerName, 'message' => 'Tin nhắn thường số ' . $i,
            'client_message_id' => 'fill' . bin2hex(random_bytes(6)), 'sender_avatar' => '', 'is_question' => false,
            'reply_to' => '', 'reply_to_sender_name' => '', 'created_at' => date(DATE_ATOM), 'timestamp_ms' => $baseMs + $i * 1000,
        ];
    }
    $chats[] = [
        '_id' => 'syna-' . substr($questionId, 5), 'room_id' => $fillerRoom, 'sender_id' => 'syna',
        'sender_type' => 'ai', 'sender_name' => 'SYNA',
        'message' => 'Klairs Vitamin Drop Serum dịu nhẹ, bạn dùng buổi sáng sau toner nhé.',
        'is_ai' => true, 'reply_to' => $questionId, 'reply_to_sender_name' => $askerName,
        'reply_to_message' => mb_substr($questionText, 0, 120), 'created_at' => date(DATE_ATOM), 'timestamp_ms' => $baseMs + ($fillerCount + 1) * 1000,
    ];
    $db->phien_live_chats->insertMany($chats);
}

$seed = ['room_id' => $room, 'db' => $database, 'X' => '911', 'Y' => '912', 'Z' => '913', 'W' => '921',
    'W_extra' => ['922', '923'], 'brand_out' => 'Cosrx', 'filler_room_id' => $fillerRoom];
$out = $argv[1] ?? null;
if ($out) file_put_contents($out, json_encode($seed, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo json_encode($seed, JSON_UNESCAPED_UNICODE), "\n";
