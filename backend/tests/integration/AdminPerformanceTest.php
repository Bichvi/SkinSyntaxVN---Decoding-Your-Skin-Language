<?php
declare(strict_types=1);

// Only the dedicated, disposable local container is accepted. Never load .env.
if (PHP_SAPI !== 'cli' || getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_perf_fixture') {
    throw new RuntimeException('Dedicated admin performance fixture required.');
}
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/models/QuanTri.php';
require_once __DIR__ . '/../../app/models/ThongKe.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');
$db = (new MongoDB\Client(getenv('MONGO_URI')))->selectDatabase(getenv('MONGO_DB_NAME'));

if (($argv[1] ?? '') === 'seed') {
    if ($db->nhan_vien->countDocuments() !== 0) throw new RuntimeException('Fixture already seeded.');
    $password = password_hash('AdminPerfOnly#2026', PASSWORD_BCRYPT);
    foreach (['admin', 'staff', 'locked'] as $i => $role) {
        $db->nhan_vien->insertOne(['_id' => $role, 'ma_nv' => $i + 1,
            'email' => $role . '@admin-perf.test', 'ho_ten' => 'Fixture ' . $role,
            'mat_khau' => $password, 'role' => $role === 'admin' ? 'admin' : 'nhanvien',
            'ma_vai_tro' => $role === 'admin' ? 1 : 2,
            'trang_thai' => $role === 'locked' ? 'locked' : 'active', 'is_test_account' => true]);
    }
    $db->vai_tro->insertMany([['ma_vai_tro' => 1, 'ten_vai_tro' => 'admin'], ['ma_vai_tro' => 2, 'ten_vai_tro' => 'nhanvien']]);
    for ($i = 1; $i <= 12; $i++) {
        $db->khach_hang->insertOne(['ma_kh' => $i, 'ho_ten' => 'Fixture ' . $i, 'email' => 'buyer' . $i . '@admin-perf.test']);
        $db->nguoidung->insertOne(['id' => $i, 'ho_ten' => 'Fixture ' . $i,
            'mat_khau' => $password, 'email' => 'buyer' . $i . '@admin-perf.test', 'created_at' => new MongoDB\BSON\UTCDateTime()]);
        for ($n = 1; $n <= 6; $n++) {
            $db->lich_su_chat->insertOne(['ma_chat' => $i * 10 + $n, 'ma_kh' => $i, 'ma_nv' => $n === 6 && $i > 9 ? 1 : null,
                'noi_dung' => 'Fixture ' . $n, 'thoi_gian' => new MongoDB\BSON\UTCDateTime(1796300000000 + $i * 60000 + $n * 1000)]);
        }
    }
    // Missing sender, orphaned customer, and string IDs are compatibility cases.
    $db->lich_su_chat->insertOne(['ma_kh' => '1', 'noi_dung' => 'Legacy missing sender', 'thoi_gian' => new MongoDB\BSON\UTCDateTime(1796390000000)]);
    $db->lich_su_chat->insertOne(['ma_kh' => 999, 'ma_nv' => null, 'noi_dung' => 'Orphan', 'thoi_gian' => new MongoDB\BSON\UTCDateTime(1796380000000)]);
    for ($i = 1; $i <= 40; $i++) {
        $db->san_pham->insertOne(['ma_san_pham' => $i, 'ten_san_pham' => 'Fixture product ' . $i,
            'trang_thai' => $i % 5 === 0 ? 'hidden' : 'active', 'gia_ban' => 100000,
            'so_luong_ton_kho' => $i % 12, 'created_at' => new MongoDB\BSON\UTCDateTime()]);
    }
    foreach (['completed','pending','shipping','Hoàn thành','completed'] as $i => $status) {
        $db->hoa_don->insertOne(['ma_hoa_don' => $i + 1, 'ma_kh' => 1, 'trang_thai' => $status,
            'hinh_thuc_thanh_toan' => $i === 4 ? 'bank_transfer_qr' : 'cod',
            'status_thanh_toan' => $i === 4 ? '' : 'Đã thanh toán', 'payment_status' => 'paid',
            'ngay_dat' => '2026-12-01 08:00:00', 'thoi_gian_hoan_thanh' => '2026-12-03 09:00:00',
            'tong_tien' => 100000, 'transaction_id' => 'fixture', 'ghi_chu_thanh_toan' => 'fixture',
            'large_unused_attachment' => str_repeat('fixture', 20000)]);
        $db->chi_tiet_hoa_don->insertOne(['ma_hoa_don' => $i + 1, 'ma_san_pham' => 1, 'so_luong' => 1, 'don_gia' => 100000]);
        $db->thong_bao->insertOne(['ma_thong_bao' => $i + 1, 'ma_hoa_don' => $i + 1, 'created_at' => new MongoDB\BSON\UTCDateTime(), 'da_doc' => false]);
    }
    echo "PASS seeded dedicated local fixture\n";
    exit;
}

final class AdminPerformanceCommands implements MongoDB\Driver\Monitoring\CommandSubscriber {
    public int $commands = 0;
    public int $replyBytes = 0;
    public array $names = [];
    public function __construct(private int $simulatedRttMs = 0) {}
    public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event): void {
        if ($this->simulatedRttMs > 0) usleep($this->simulatedRttMs * 1000);
        $this->commands++;
        $this->names[$event->getCommandName()] = ($this->names[$event->getCommandName()] ?? 0) + 1;
    }
    public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event): void {
        $this->replyBytes += strlen((string)MongoDB\BSON\Document::fromPHP($event->getReply()));
    }
    public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event): void {}
}
$simulatedRttMs = (int)(getenv('ADMIN_PERF_RTT_MS') ?: 0);
if (!in_array($simulatedRttMs, [0, 10, 25], true)) throw new RuntimeException('Unsupported fixture latency.');
$monitor = new AdminPerformanceCommands($simulatedRttMs);
MongoDB\Driver\Monitoring\addSubscriber($monitor);
$start = microtime(true);
$model = new QuanTri($db);
$stats = new ThongKe($db);
$result = [
    'summary' => $model->getDashboardSummary(),
    'operations' => $model->getDashboardOperations(),
    'sales' => $model->getDailySalesTrend('2026-12-01', '2026-12-04'),
    'products' => $model->getProductStatusSummary(),
    'top' => $model->getTopProductsByRevenue(5, '2026-12-01', '2026-12-04'),
    'recentProducts' => $stats->getSanPhamMoi(5),
    'recentUsers' => $stats->getNguoiDungMoi(5),
    'notifications' => $model->getNotificationCenterData(),
];
$dashboardMetrics = ['commands' => $monitor->commands, 'replyBytes' => $monitor->replyBytes,
    'elapsedMs' => round((microtime(true) - $start) * 1000, 2)];
$result['pendingChats'] = $model->listChatConversations(true, 5);
$result['allChats'] = $model->listChatConversations(false);
MongoDB\Driver\Monitoring\removeSubscriber($monitor);
$metrics = ['commands' => $monitor->commands, 'replyBytes' => $monitor->replyBytes,
    'dashboard' => $dashboardMetrics, 'simulatedRttMs' => $simulatedRttMs,
    'commandNames' => $monitor->names, 'elapsedMs' => round((microtime(true) - $start) * 1000, 2)];
// Normalize BSON through Extended JSON for an exact before/after contract comparison.
$json = json_decode(MongoDB\BSON\Document::fromPHP($result)->toCanonicalExtendedJSON(), true);
$mode = $argv[1] ?? '';
$suffix = $simulatedRttMs ? '-rtt-' . $simulatedRttMs : '';
$snapshotPath = '/var/www/output/admin-performance/before' . $suffix . '.json';
if ($mode === 'baseline') {
    file_put_contents($snapshotPath, json_encode(['result' => $json, 'metrics' => $metrics], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
} elseif ($mode === 'verify') {
    $before = json_decode(file_get_contents($snapshotPath), true);
    if ($before['result'] !== $json) throw new RuntimeException('Dashboard/chat contract changed.');
    if ($metrics['commands'] >= $before['metrics']['commands']) throw new RuntimeException('Query count did not improve.');
    if ($metrics['replyBytes'] >= $before['metrics']['replyBytes']) throw new RuntimeException('Payload did not improve.');
    echo "PASS identical analytics, notifications and conversation results\n";
    echo 'BEFORE ' . json_encode($before['metrics']) . "\n";
    file_put_contents('/var/www/output/admin-performance/after' . $suffix . '.json', json_encode(['result' => $json, 'metrics' => $metrics], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    $mutation = new QuanTri($db);
    $mutation->listChatConversations(false);
    $pending = count($mutation->listChatConversations(true));
    $message = 'Admin performance invalidation fixture';
    try {
        if (!$mutation->sendStaffChat(1, 1, $message)
            || count($mutation->listChatConversations(true)) !== $pending - 1) {
            throw new RuntimeException('Staff reply did not invalidate pending snapshot.');
        }
        usleep(2000);
        if (!($mutation->sendCustomerChat('buyer1@admin-perf.test', $message)['ok'] ?? false)
            || count($mutation->listChatConversations(true)) !== $pending) {
            throw new RuntimeException('Customer message did not invalidate pending snapshot.');
        }
        echo "PASS chat writes invalidate cached conversation snapshots\n";
    } finally {
        $db->lich_su_chat->deleteMany(['noi_dung' => $message]);
    }
    $emptyDb = (new MongoDB\Client(getenv('MONGO_URI')))->selectDatabase('skinsyntax_admin_perf_empty');
    $empty = new QuanTri($emptyDb);
    if ($empty->listChatConversations(true, 0) !== [] || $empty->listChatConversations(false) !== []
        || $empty->getNotificationCenterData()['pending_chats_count'] !== 0) {
        throw new RuntimeException('Empty chat state changed.');
    }
    echo "PASS empty conversations and notification count\n";

    // A unique database on the guarded disposable server exercises real MongoDB
    // filters and union ordering, independently of the main before/after fixture.
    $cases = (new MongoDB\Client(getenv('MONGO_URI')))->selectDatabase('skinsyntax_admin_perf_cases_' . bin2hex(random_bytes(6)));
    try {
        $cases->san_pham->insertMany([['_id' => 1], ['_id' => 2]]);
        $cases->danh_muc->insertOne(['_id' => 1]);
        $cases->khach_hang->insertMany([['_id' => 1], ['_id' => 2, 'is_test_account' => false],
            ['_id' => 3, 'is_test_account' => true], ['_id' => 4, 'is_test_account' => 'true']]);
        $cases->nhan_vien->insertMany([['_id' => 1], ['_id' => 2, 'is_test_account' => true],
            ['_id' => 3, 'deleted_at' => '2026-12-01'], ['_id' => 4, 'deleted_at' => null],
            ['_id' => 5, 'deleted_at' => ''], ['_id' => 6, 'is_test_account' => false, 'trang_thai' => 'locked']]);
        $cases->hoa_don->insertOne(['ma_hoa_don' => 1, 'trang_thai' => 'completed', 'tong_tien' => 25]);
        $cases->danh_gia_san_pham->insertMany([
            ['trang_thai' => 'xoa'], ['phan_hoi_shop' => null], ['phan_hoi_shop' => ['noi_dung' => '']],
            [], ['phan_hoi_shop' => ['noi_dung' => 'Replied']], ['trang_thai' => 'active'],
        ]);
        $cases->hoi_dap_san_pham->insertMany([[], ['tra_loi' => null],
            ['tra_loi' => ['noi_dung' => '']], ['tra_loi' => ['noi_dung' => 'Replied']]]);
        for ($i = 1; $i <= 12; $i++) {
            $cases->thong_bao->insertOne(['_id' => 'o' . $i, 'ma_thong_bao' => $i, 'ma_hoa_don' => $i,
                'created_at' => new MongoDB\BSON\UTCDateTime(1796390000000 + $i), 'da_doc' => $i % 2 === 0]);
        }
        for ($i = 1; $i <= 7; $i++) {
            $cases->thong_bao->insertOne(['_id' => 'r' . $i, 'ma_thong_bao' => 100 + $i, 'loai' => 'review',
                'created_at' => new MongoDB\BSON\UTCDateTime(1796390000000 + $i)]);
            $cases->thong_bao->insertOne(['_id' => 'q' . $i, 'ma_thong_bao' => 200 + $i,
                'loai' => $i % 2 ? 'question' : 'hoi_dap_moi', 'da_doc' => null,
                'created_at' => new MongoDB\BSON\UTCDateTime(1796390000000 + $i)]);
        }
        $cases->thong_bao->insertOne(['loai' => 'unrelated', 'da_doc' => false]);
        $caseModel = new QuanTri($cases);
        $caseSummary = $caseModel->getDashboardSummary();
        foreach (['tong_san_pham' => 2, 'tong_danh_muc' => 1, 'tong_khach_hang' => 3,
            'tong_nhan_vien' => 3, 'tong_don_hang' => 1,
            'danh_gia_cho_phan_hoi' => 4, 'hoi_dap_cho_tra_loi' => 3] as $key => $expected) {
            if ($caseSummary[$key] !== $expected) throw new RuntimeException('Count filter changed: ' . $key);
        }
        $notices = $caseModel->getNotificationCenterData();
        if (array_column($notices['orders'], 'ma_hoa_don') !== [12, 11, 10, 9, 8]
            || array_column($notices['reviews'], '_id') !== ['r7', 'r6', 'r5', 'r4', 'r3']
            || array_column($notices['questions'], '_id') !== ['q7', 'q6', 'q5', 'q4', 'q3']
            || $notices['unread_order_notifications_count'] !== 13
            || count($caseModel->getNotificationCenterData(10)['orders']) !== 10) {
            throw new RuntimeException('Notice ordering, limit, type or unread filtering changed.');
        }
        $caseModel->markOrderNotificationsRead();
        if ($caseModel->getNotificationCenterData()['unread_order_notifications_count'] !== 0) {
            throw new RuntimeException('Marking notices read returned a stale count.');
        }
        echo "PASS real count filters, notice limits/order, null/read flags and mark-read refresh\n";
    } finally {
        $cases->drop();
    }
}
echo strtoupper($mode) . ' ' . json_encode($metrics) . "\n";
