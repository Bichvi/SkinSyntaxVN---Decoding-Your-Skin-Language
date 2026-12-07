<?php
declare(strict_types=1);
// Trợ giúp DB cho e2e/mascot-live-deals.e2e.cjs. Chỉ dùng database test cục bộ.
// php e2e/mascot-live-deals-db.php expire <campaign_id> <owner> <order_id>
// php e2e/mascot-live-deals-db.php order <order_id>
$database = getenv('MONGO_DB_NAME') ?: '';
if (!preg_match('/^skinsyntax_live_test_[a-z0-9]+$/D', $database)) {
    fwrite(STDERR, "test database required\n");
    exit(2);
}
require dirname(__DIR__) . '/vendor/autoload.php';
$db = (new MongoDB\Client('mongodb://127.0.0.1:27017'))->selectDatabase($database);
$cmd = $argv[1] ?? '';
if ($cmd === 'expire') {
    [$campaignId, $owner, $orderId] = [$argv[2], $argv[3], (int)$argv[4]];
    $deal = $db->ai_live_deals->findOne(['campaign_id' => $campaignId, 'product_id' => '901']);
    $hold = null;
    foreach (($deal['holds'] ?? []) as $h) {
        if ((string)$h['owner'] === $owner && empty($h['order_id'])) $hold = $h;
    }
    if (!$hold) { echo json_encode(['ok' => false]); exit(0); }
    $db->hoa_don->insertOne(['ma_hoa_don' => $orderId, 'ma_kh' => (int)$owner, 'trang_thai' => 'pending',
        'hinh_thuc_thanh_toan' => 'bank_transfer_qr', 'trang_thai_thanh_toan' => 'chua_thanh_toan',
        'tong_tien' => 89000, 'ngay_dat' => new MongoDB\BSON\UTCDateTime()]);
    $db->ai_live_deals->updateOne(['_id' => $deal['_id'], 'holds.hold_id' => $hold['hold_id']],
        ['$set' => ['holds.$.order_id' => $orderId, 'holds.$.pay_by' => time() - 60],
         '$inc' => ['sold' => (int)$hold['qty'], 'sold_by.' . $owner => (int)$hold['qty']]]);
    echo json_encode(['ok' => true]);
} elseif ($cmd === 'order') {
    $o = $db->hoa_don->findOne(['ma_hoa_don' => (int)$argv[2]]);
    echo json_encode($o ? ['trang_thai' => (string)($o['trang_thai'] ?? ''), 'ly_do' => (string)($o['ly_do_huy'] ?? '')] : null);
}
