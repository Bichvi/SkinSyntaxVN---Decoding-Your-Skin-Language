<?php
declare(strict_types=1);

use MongoDB\BSON\UTCDateTime;

// Requires the isolated review staging bootstrap and an empty test database.
if (getenv('MONGO_DB_NAME') !== 'skinsyntax_review_staging_20261129'
    || getenv('MONGO_URI') !== 'mongodb://127.0.0.1:27097/?directConnection=true'
    || getenv('PRODUCT_REVIEW_INVITATIONS_ENABLED') !== '1') {
    fwrite(STDERR, "Isolated review staging environment required.\n");
    exit(2);
}
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/models/QuanTri.php';

$service = new ProductReviewInvitations($pdo);
$reviews = new DanhGia($pdo);
$mode = $argv[1] ?? '';
$failures = 0;
$check = static function (string $label, bool $condition) use (&$failures): void {
    echo ($condition ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if (!$condition) $failures++;
};
$snapshot = static function () use ($db): array {
    $catalog = [];
    foreach ($db->san_pham->find([], ['projection' => ['_id' => 0, 'ma_san_pham' => 1, 'diem_danh_gia' => 1,
        'so_luong_danh_gia' => 1, 'gia_ban' => 1, 'so_luong_ton_kho' => 1], 'sort' => ['ma_san_pham' => 1]]) as $product) {
        $catalog[] = (array)$product;
    }
    return $catalog;
};
$first = '990101';
$second = '990102';
$firstItem = '990201';
$secondItem = '990202';
$sku = '990001';
$secondKey = $reviews->reviewPurchaseKey($second, $secondItem);
$stateFor = static function (string $item) use ($service): ?string {
    $map = array_column($service->pendingItems(81), 'state', 'order_item_id');
    return $map[$item] ?? null;
};

if ($mode === 'prepare') {
    if ($db->hoa_don->countDocuments([]) || $db->khach_hang->countDocuments([])) exit(3);
    $password = getenv('SS_REVIEW_FIXTURE_PASSWORD');
    if (!$password) exit(4);
    $hash = password_hash($password, PASSWORD_BCRYPT);
    foreach ([81 => 'buyer', 82 => 'empty'] as $id => $label) {
        $profile = ['email' => $label . '@review-staging.test', 'ho_ten' => 'Khách staging ' . $id, 'is_test_account' => true];
        $db->khach_hang->insertOne($profile + ['ma_kh' => $id]);
        $db->nguoidung->insertOne($profile + ['id' => $id, 'mat_khau' => $hash]);
    }
    $db->nhan_vien->insertOne([
        'ma_nv' => 89, 'ma_vai_tro' => 1, 'email' => 'admin@review-staging.test',
        'ho_ten' => 'Admin staging', 'mat_khau' => $hash, 'is_test_account' => true,
    ]);
    foreach ([[990001, 4.8, 298, 'active'], ['990002', 4.1, 23, 'active'], [990003, 4.5, 9, 'hidden']] as [$id, $rating, $count, $status]) {
        $db->san_pham->insertOne(['ma_san_pham' => $id, 'ten_san_pham' => 'Sản phẩm staging ' . $id, 'dung_tich' => '100 ml',
            'gia_ban' => 39000, 'so_luong_ton_kho' => 20, 'diem_danh_gia' => $rating,
            'so_luong_danh_gia' => $count, 'trang_thai' => $status]);
    }
    foreach ([
        [990101, 81, 'completed', '990201', '990001'], [990102, 81, 'shipping', 990202, 990001],
        [990103, 81, 'pending', 990203, '990002'], [990104, 81, 'completed', 990204, 990001],
        [990105, 81, 'completed', 990205, 990003], [990106, 81, 'completed', 990206, 999999],
        ['990107', '81', 'completed', 990207, '990002'], [990108, 999, 'completed', 990208, 990001],
    ] as [$order, $customer, $status, $item, $product]) {
        $db->hoa_don->insertOne(['ma_hoa_don' => $order, 'ma_kh' => $customer, 'trang_thai' => $status,
            'ngay_dat' => new UTCDateTime(), 'tong_tien' => 39000, 'hinh_thuc_thanh_toan' => 'cod']);
        $db->chi_tiet_hoa_don->insertOne(['ma_hoa_don' => (int)$order, 'id' => $item,
            'ma_san_pham' => $product, 'so_luong' => 1, 'don_gia' => 39000]);
    }
    $db->danh_gia->insertOne(['ma_danh_gia' => 77, 'ma_kh' => 81, 'ma_san_pham' => 990001, 'ma_hoa_don' => 990104,
        'order_item_id' => 990204, 'so_sao' => 4, 'trang_thai' => 'xoa']);
    $check('historical, mixed BSON IDs resolve and reviewed/hidden/missing/pending lines are excluded',
        count($service->pendingItems(81)) === 2 && $stateFor($firstItem) === 'not_sent' && $stateFor('990207') === 'not_sent');
    $check('customer without orders has empty pending list', $service->pendingItems(82) === []);
    $service->inviteCompletedOrder((int)$second);
    $check('incomplete order yields no invitation', $db->review_invitations->countDocuments([]) === 0);
    $orders = new QuanTri($pdo);
    $check('shared order status writer transitions staged order to completed', $orders->updateOrderStatus((int)$second, 'completed'));
    $firstSent = $db->review_invitations->findOne(['_id' => $secondKey])['account_sent_at'] ?? null;
    $service->inviteCompletedOrder((int)$second);
    $service->inviteCompletedOrder(990108);
    $check('retry does not duplicate or reset sent time and orphan order is not invited',
        $firstSent instanceof UTCDateTime && $db->review_invitations->countDocuments([]) === 1
        && (string)$db->review_invitations->findOne(['_id' => $secondKey])['account_sent_at'] === (string)$firstSent);
    $check('foreign customer/SKU cannot acknowledge the invitation',
        !$service->markSeen(82, $second, $secondItem, $sku) && !$service->markSeen(81, $second, $secondItem, '990002'));
    $check('one invited line and two independent copies of the same SKU remain eligible',
        $stateFor($secondItem) === 'sent' && $stateFor($firstItem) === 'not_sent'
        && count($service->pendingItems(81)) === 3);
    $totals = $service->summary('', '', null, null);
    $check('initial cohort uses one successful invitation, not completed order total',
        $totals === ['pending' => 3, 'customers' => 1, 'sent' => 1, 'total_reviews' => 0, 'received' => 0, 'rate' => 0]);
    echo 'Staging catalog before: ', json_encode($snapshot(), JSON_THROW_ON_ERROR), PHP_EOL;
} elseif ($mode === 'verify') {
    $invite = $db->review_invitations->findOne(['_id' => $secondKey]);
    $stored = $db->danh_gia_san_pham->findOne(['_id' => $secondKey]);
    $check('browser submitted one owned review on invited order line, with one linked photo',
        $stored && (int)$stored['ma_khach_hang'] === 81 && (string)$stored['ma_san_pham'] === $sku
        && (int)$stored['so_sao'] === 5 && count((array)$stored['hinh_anh']) === 1
        && $db->danh_gia_san_pham->countDocuments(['order_item_id' => (int)$secondItem]) === 1);
    $check('opening invitation recorded seen without creating a second invitation',
        ($invite['account_seen_at'] ?? null) instanceof UTCDateTime && $db->review_invitations->countDocuments([]) === 1);
    $check('reviewed line disappears; same SKU on separate order remains eligible',
        $stateFor($secondItem) === null && $stateFor($firstItem) === 'not_sent');
    $entry = $db->reward_xu_ledger->findOne(['_id' => 'review:' . $secondKey]);
    $check('one atomic ledger row for the successful review, no additional Xu on repeat settlement',
        $entry && (int)$entry['ma_kh'] === 81 && (int)$entry['amount_xu'] === 100
        && (new ProductReviewReward($pdo))->settle($secondKey, 81) === 0
        && $db->reward_xu_ledger->countDocuments(['source' => 'review']) === 1
        && ($stored['xu_reward_status'] ?? null) === 'granted');
    $check('published reply persisted on the correct review',
        trim((string)($stored['phan_hoi_shop']['noi_dung'] ?? '')) !== '');
    $totals = $service->summary($sku, 'reviewed', null, null);
    $check('reviewed state and exact response cohort reflect the one received review',
        $totals === ['pending' => 0, 'customers' => 1, 'sent' => 1, 'total_reviews' => 1, 'received' => 1, 'rate' => 100]);
    $future = new DateTimeImmutable('tomorrow', new DateTimeZone('Asia/Ho_Chi_Minh'));
    $check('SKU, status and date filters exclude out-of-scope data',
        $service->summary('990002', '', null, null)['sent'] === 0
        && $service->summary($sku, 'not_sent', null, null)['pending'] === 1
        && $service->summary($sku, '', $future, $future)['rate'] === null);
    echo 'Staging catalog after: ', json_encode($snapshot(), JSON_THROW_ON_ERROR), PHP_EOL;
} elseif ($mode === 'prepare-pagination') {
    for ($id = 990210; $id < 990222; $id++) {
        $db->chi_tiet_hoa_don->insertOne(['ma_hoa_don' => (int)$first, 'id' => $id, 'ma_san_pham' => (int)$sku]);
    }
    $check('12 extra eligible fixture lines in an existing staged order yield two account pages',
        count($service->pendingItems(81)) === 14);
} elseif ($mode === 'prepare-recovery') {
    $faultyDb = static fn(string $targetCollection, string $targetMethod) => new class($pdo, $targetCollection, $targetMethod) {
        public function __construct(private $db, private string $targetCollection, private string $targetMethod) {}
        public function __get(string $collection): object {
            $target = $this->db->{$collection};
            if ($collection !== $this->targetCollection) return $target;
            return new class($target, $this->targetMethod) {
                public function __construct(private $collection, private string $targetMethod) {}
                public function __call(string $method, array $args): mixed {
                    if ($method === $this->targetMethod) {
                        throw new RuntimeException('Simulated interruption during review reward settlement');
                    }
                    return $this->collection->{$method}(...$args);
                }
            };
        }
    };
    $key = $reviews->reviewPurchaseKey($first, $firstItem);
    $result = (new DanhGia($faultyDb('danh_gia_san_pham', 'updateOne')))->addReview($sku, 81, [
        'order_id' => $first, 'order_item_id' => $firstItem, 'so_sao' => 4,
        'tieu_de' => 'Fixture phục hồi thưởng', 'noi_dung' => 'Nội dung chỉ dùng cho staging cô lập.',
    ]);
    $check('review and exactly one reward survive interruption before reward status is saved',
        $result['ok'] && ($db->danh_gia_san_pham->findOne(['_id' => $key])['xu_reward_status'] ?? null) === 'pending'
        && $db->reward_xu_ledger->countDocuments(['source_key' => 'review:' . $key]) === 1);
    $check('a different customer cannot settle the persisted pending reward',
        (new ProductReviewReward($pdo))->settle($key, 82) === 0
        && ($db->danh_gia_san_pham->findOne(['_id' => $key])['xu_reward_status'] ?? null) === 'pending');
    $unpaid = $reviews->reviewPurchaseKey('990107', '990207');
    $result = (new DanhGia($faultyDb('reward_xu_ledger', 'insertOne')))->addReview('990002', 81, [
        'order_id' => '990107', 'order_item_id' => '990207', 'so_sao' => 5,
        'tieu_de' => 'Fixture gián đoạn sổ Xu', 'noi_dung' => 'Dữ liệu chỉ dùng trên staging.',
    ]);
    $check('a failed ledger write leaves a committed review and no award until reconciliation',
        $result['ok'] && ($db->danh_gia_san_pham->findOne(['_id' => $unpaid])['xu_reward_status'] ?? null) === 'pending'
        && $db->reward_xu_ledger->countDocuments(['source_key' => 'review:' . $unpaid]) === 0);
} elseif ($mode === 'verify-recovery') {
    $key = $reviews->reviewPurchaseKey($first, $firstItem);
    $unpaid = $reviews->reviewPurchaseKey('990107', '990207');
    $check('reconciliation heals status while preserving the original single ledger award',
        ($db->danh_gia_san_pham->findOne(['_id' => $key])['xu_reward_status'] ?? null) === 'granted'
        && $db->reward_xu_ledger->countDocuments(['source_key' => 'review:' . $key]) === 1
        && $db->reward_xu_ledger->countDocuments(['source' => 'review']) === 3);
    $check('reconciliation grants the missed award once and restores the original daily balance',
        ($db->danh_gia_san_pham->findOne(['_id' => $unpaid])['xu_reward_status'] ?? null) === 'granted'
        && $db->reward_xu_ledger->countDocuments(['source_key' => 'review:' . $unpaid]) === 1
        && (new RewardLedger($pdo, false))->sumXu(81) === 300);
    $totals = $service->summary($sku, '', null, null);
    $check('non-invited review counts as received, not as a cohort response',
        $totals === ['pending' => 0, 'customers' => 1, 'sent' => 1, 'total_reviews' => 2, 'received' => 1, 'rate' => 100]);
} else {
    exit(2);
}
exit($failures ? 1 : 0);
