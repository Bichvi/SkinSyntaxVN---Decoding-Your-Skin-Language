<?php
declare(strict_types=1);

// This comparison needs the previous release mounted read-only in the local fixture container.
if (PHP_SAPI !== 'cli' || getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_perf_fixture') {
    throw new RuntimeException('Dedicated local admin fixture required.');
}
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/models/QuanTri.php';
require_once __DIR__ . '/../../app/models/ThongKe.php';
foreach (['QuanTri', 'ThongKe'] as $class) {
    $source = file_get_contents('/var/www/baseline/app/models/' . $class . '.php');
    $source = preg_replace('/^require_once .*;\s*$/m', '', $source);
    $source = str_replace(['<?php', 'class ' . $class . ' {', '__DIR__'],
        ['', 'class Baseline' . $class . ' {', var_export(dirname(__DIR__, 2) . '/app/models', true)], $source);
    eval($source);
}
date_default_timezone_set('Asia/Ho_Chi_Minh');
$client = new MongoDB\Client(getenv('MONGO_URI'));
$db = $client->selectDatabase('skinsyntax_admin_perf_throughput_' . bin2hex(random_bytes(6)));
function canonical($value): string {
    return MongoDB\BSON\Document::fromPHP(['value' => $value])->toCanonicalExtendedJSON();
}
function same($before, $after, string $label): void {
    if (canonical($before) !== canonical($after)) throw new RuntimeException('Changed contract: ' . $label);
    echo 'PASS ' . $label . "\n";
}
final class ThroughputCommands implements MongoDB\Driver\Monitoring\CommandSubscriber {
    public array $orders = [];
    public int $bytes = 0;
    public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event): void {
        $c = $event->getCommand();
        if (($c->find ?? '') === 'hoa_don') $this->orders[] = ['skip' => $c->skip ?? 0, 'limit' => $c->limit ?? null];
    }
    public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event): void {
        $this->bytes += strlen((string)MongoDB\BSON\Document::fromPHP($event->getReply()));
    }
    public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event): void {}
}
try {
    $db->khach_hang->insertMany([
        ['ma_kh' => 1, 'ho_ten' => 'Buyer fixture', 'email' => 'buyer@admin-perf.test', 'so_dien_thoai' => 'fixture'],
        ['ma_kh' => '1', 'ho_ten' => 'Legacy fixture', 'email' => 'legacy@admin-perf.test'],
        ['ho_ten' => 'Missing key', 'email' => 'missing@admin-perf.test'],
    ]);
    $states = ['pending', 'cho_xu_ly', ' Chờ thanh toán ', 'Hoàn thành', 'completed', 'shipping', 'cancelled', '', null];
    for ($i = 1; $i <= 123; $i++) {
        $order = ['ma_hoa_don' => $i, 'ma_kh' => [1, '1', null, 999][$i % 4],
            'trang_thai' => $states[$i % count($states)], 'tong_tien' => $i * 1000,
            'ngay_dat' => sprintf('2026-12-%02d 08:%02d:00', $i % 4 + 1, $i % 60),
            'created_at' => new MongoDB\BSON\UTCDateTime(1796390000000 + $i),
            'thoi_gian_hoan_thanh' => '2026-12-03 09:00:00',
            'hinh_thuc_thanh_toan' => $i % 3 ? 'cod' : 'bank_transfer_qr',
            'status_thanh_toan' => $i % 2 ? '' : 'Đã thanh toán', 'payment_status' => 'paid',
            'transaction_id' => $i % 2 ? 'fixture' : '', 'ghi_chu_thanh_toan' => 'fixture',
            'dia_chi_giao_hang' => 'Fixture address', 'unused_payload' => str_repeat('x', 10000)];
        if ($i % 11 === 0) unset($order['trang_thai'], $order['ma_kh']);
        $db->hoa_don->insertOne($order);
        for ($n = 0; $n < $i % 3; $n++) $db->chi_tiet_hoa_don->insertOne([
            'ma_hoa_don' => $i, 'ma_san_pham' => 1, 'so_luong' => 1, 'don_gia' => 1000]);
    }
    $stockStates = [[], ['trang_thai' => 'hidden'], ['status' => 'OFF'],
        ['so_luong_ton_kho' => null, 'ton_kho' => 4], ['so_luong_ton_kho' => '', 'stock' => -3],
        ['so_luong_ton_kho' => '5'], ['so_luong_ton_kho' => 'invalid'],
        ['so_luong_ton_kho' => 5.9], ['so_luong' => 3], ['stock' => 9],
        ['trang_thai_kho' => 'het_hang', 'so_luong_ton_kho' => 8],
        ['trang_thai' => null, 'status' => 'hidden'], ['trang_thai' => '0', 'ton_kho' => 0]];
    foreach ($stockStates as $i => $state) {
        for ($n = 0; $n <= $i; $n++) $db->san_pham->insertOne($state + [
            'ma_san_pham' => $i * 20 + $n, 'ten_san_pham' => 'Fixture product',
            'hinh_anh' => 'fixture.webp', 'ngay_tao' => '2026-12-01', 'unused_payload' => str_repeat('y', 20000)]);
    }
    $dates = ['2026-12-01', '2026-12-04 23:59:59', '2026-12-05 00:00:00',
        '2026-11-28 23:59:59', '2026-11-29 08:00:00', '2024-02-29', '2026-02-30',
        '2026-12-04T23:00:00+07:00', ' 2026-12-04 ', '2026-12-04 23:59:59.999',
        '0', '', null, 0, 'invalid', '1969-12-31 23:00:00',
        new MongoDB\BSON\UTCDateTime(strtotime('2026-12-04 00:00:00') * 1000),
        new MongoDB\BSON\UTCDateTime(strtotime('2026-12-05 00:00:00') * 1000 - 1)];
    foreach ($dates as $i => $date) {
        $db->hoa_don->insertOne(['ma_hoa_don' => 1000 + $i, 'trang_thai' => 'completed',
            'ngay_hoan_thanh' => $date, 'ngay_dat' => '2026-12-03 08:00:00',
            'tong_tien' => ['1200.9', '1e3', -20.5, null][$i % 4]]);
        $db->chi_tiet_hoa_don->insertOne(['ma_hoa_don' => 1000 + $i, 'ma_san_pham' => 1, 'so_luong' => 1, 'don_gia' => 1000]);
    }
    foreach ([['trang_thai' => ' CHỜ__XỬ---LÝ ', 'hinh_thuc_thanh_toan' => 'vnpay', 'status_thanh_toan' => 'paid'],
        ['trang_thai' => 'pending', 'hinh_thuc_thanh_toan' => null, 'payment_method' => 'transfer',
            'status_thanh_toan' => '', 'payment_status' => 'paid', 'transaction_id' => '', 'ghi_chu_thanh_toan' => 'evidence'],
        ['trang_thai' => 'shipping', 'hinh_thuc_thanh_toan' => 'qr', 'status_thanh_toan' => 'processing',
            'transaction_id' => null, 'ghi_chu_thanh_toan' => 'evidence']] as $i => $state) {
        for ($n = 0; $n < 4; $n++) $db->hoa_don->insertOne($state + ['ma_hoa_don' => 2000 + $i * 10 + $n,
            'tong_tien' => $n * 1000, 'ngay_dat' => '2000-01-01 00:00:00']);
    }
    $before = new BaselineQuanTri($db);
    $after = new QuanTri($db);
    foreach (['getDashboardSummary', 'getDashboardOperations', 'getDailySalesTrend',
        'getRevenueByMonth', 'getProductStatusSummary', 'getLowStockProducts', 'getTopProductsByRevenue'] as $method) {
        same($before->$method(), $after->$method(), $method);
    }
    same((new BaselineThongKe($db))->getSanPhamMoi(), (new ThongKe($db))->getSanPhamMoi(), 'recent products projection');
    foreach ([['2026-12-01', '2026-12-04'], ['2026-02-28', '2026-03-03'],
        ['2024-02-28', '2024-03-01'], ['2026-11-28', '2026-12-01'],
        ['9999-12-31', '9999-12-31']] as [$start, $end]) {
        same($before->getDailySalesTrend($start, $end), $after->getDailySalesTrend($start, $end), 'date prefilter trend ' . $start);
        same($before->getTopProductsByRevenue(8, $start, $end), $after->getTopProductsByRevenue(8, $start, $end), 'date prefilter products ' . $start);
        same($before->getStaffWorkloadTrend($start, $end), $after->getStaffWorkloadTrend($start, $end), 'staff workload date prefilter ' . $start);
    }
    foreach ([1, 24, 168] as $hours) same($before->getDashboardOperations($hours),
        $after->getDashboardOperations($hours), 'weighted operations and overdue ' . $hours);
    $sizes = [];
    foreach (['before' => new BaselineQuanTri($db), 'after' => new QuanTri($db)] as $name => $model) {
        $sample = new ThroughputCommands();
        MongoDB\Driver\Monitoring\addSubscriber($sample);
        $model->getDashboardSummary();
        MongoDB\Driver\Monitoring\removeSubscriber($sample);
        $sizes[$name] = $sample->bytes;
    }
    if ($sizes['after'] >= $sizes['before']) throw new RuntimeException('Grouped analytics did not reduce transfer.');
    echo 'PASS grouped summary transfer ' . json_encode($sizes) . "\n";
    $all = $before->listOrders();
    same($all, $after->listOrders(), 'export still includes every order and field');
    same(array_slice($before->listOrders('', 'pending'), 0, 5), $after->pendingOrderPreview(),
        'pending work preview preserves first five orders including legacy aliases');
    $pendingMonitor = new ThroughputCommands();
    MongoDB\Driver\Monitoring\addSubscriber($pendingMonitor);
    $after->pendingOrderPreview();
    MongoDB\Driver\Monitoring\removeSubscriber($pendingMonitor);
    same([['skip' => 0, 'limit' => 5]], $pendingMonitor->orders, 'MongoDB limits pending work hydration to five rows');
    foreach ([['', ''], ['', 'pending'], ['Buyer', ''], ['Legacy', 'completed'], ['no match', '']] as [$q, $status]) {
        $filtered = $before->listOrders($q, $status);
        foreach ([-1, 1, 2, 3, 999] as $requested) {
            $pages = max(1, (int)ceil(count($filtered) / 50));
            $page = min($pages, max(1, $requested));
            $pending = count(array_filter($filtered, fn($o) => in_array($o['trang_thai_normalized'] ?? '', ['pending', 'cho_xu_ly'], true)));
            same(['orders' => array_slice($filtered, ($page - 1) * 50, 50), 'orderTotal' => count($filtered),
                'orderPage' => $page, 'orderPages' => $pages, 'pendingCount' => $pending],
                $after->getOrderPage($requested, 50, $q, $status), 'page ' . $requested . ' filter ' . $q . '/' . $status);
        }
    }
    $monitor = new ThroughputCommands();
    MongoDB\Driver\Monitoring\addSubscriber($monitor);
    $after->getOrderPage(2);
    MongoDB\Driver\Monitoring\removeSubscriber($monitor);
    same([['skip' => 50, 'limit' => 50]], $monitor->orders, 'MongoDB limits order hydration to 50 rows');
    echo 'PAGE_REPLY_BYTES ' . $monitor->bytes . "\n";
    $empty = $client->selectDatabase('skinsyntax_admin_perf_empty');
    same(['orders' => [], 'orderTotal' => 0, 'orderPage' => 1, 'orderPages' => 1, 'pendingCount' => 0],
        (new QuanTri($empty))->getOrderPage(2), 'empty orders');
    $stockCases = $client->selectDatabase($db->getDatabaseName() . '_stock');
    for ($i = 1; $i <= 80; $i++) $stockCases->san_pham->insertOne([
        'ma_san_pham' => $i, 'ten_san_pham' => 'Stock fixture',
        'link_hinh_anh' => str_repeat('fixture', 3000), 'trang_thai_kho' => 'het_hang',
    ] + ($i === 1 ? ['so_luong_ton_kho' => 2] : []));
    $stockBytes = [];
    $stockResults = [];
    foreach (['before' => new BaselineQuanTri($stockCases), 'after' => new QuanTri($stockCases)] as $name => $model) {
        $sample = new ThroughputCommands();
        MongoDB\Driver\Monitoring\addSubscriber($sample);
        $stockResults[$name] = $model->getLowStockProducts();
        MongoDB\Driver\Monitoring\removeSubscriber($sample);
        $stockBytes[$name] = $sample->bytes;
    }
    same($stockResults['before'], $stockResults['after'], 'low-stock fallback with missing stock and large image fields');
    if ($stockBytes['after'] >= $stockBytes['before'] / 5) throw new RuntimeException('Inventory pass still transfers unused images.');
    echo 'PASS low-stock transfer ' . json_encode($stockBytes) . "\n";
} finally {
    if (isset($stockCases)) $stockCases->drop();
    $db->drop();
}
