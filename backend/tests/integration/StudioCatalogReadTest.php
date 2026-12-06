<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_perf_fixture') throw new RuntimeException('Local fixture required.');
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/controllers/AdminAiIdolController.php';
$source = file_get_contents('/var/www/baseline/app/controllers/AdminAiIdolController.php');
$source = preg_replace('/^require_once .*;\s*$/m', '', $source);
eval(str_replace(['<?php', 'class AdminAiIdolController {', '__DIR__'], ['', 'class StudioBaseline {',
    var_export(dirname(__DIR__, 2) . '/app/controllers', true)], $source));
$client = new MongoDB\Client(getenv('MONGO_URI'));
$db = $client->selectDatabase('skinsyntax_admin_perf_studio_' . bin2hex(random_bytes(6)));
$cache = sys_get_temp_dir() . '/ss-studio-fixture-' . bin2hex(random_bytes(6));
ProductQueryCache::setDirectory($cache);
date_default_timezone_set('Asia/Ho_Chi_Minh');
try {
    $dates = [date('Y-m-d'), date('Y-m-d', strtotime('-6 days')), date('Y-m-d', strtotime('-29 days')),
        date('Y-m-d', strtotime('-30 days')), date('Y-m-d', strtotime('+1 day')), '2000-01-01',
        '2026-02-30', ' invalid ', '2026-12-04T23:00:00+07:00', new MongoDB\BSON\UTCDateTime(), null, ''];
    foreach ($dates as $i => $date) foreach (['completed', 'Hoàn thành', 'hoan_thanh', ' completed ', 'pending'] as $n => $status) {
        $id = $i * 10 + $n;
        $db->hoa_don->insertOne(['ma_hoa_don' => $id, 'trang_thai' => $status, 'ngay_hoan_thanh' => $date,
            'ngay_dat' => date('Y-m-d'), 'hinh_thuc_thanh_toan' => $n % 2 ? 'bank_transfer_qr' : 'cod',
            'status_thanh_toan' => $i % 2 ? 'paid' : '', 'payment_status' => $i % 3 ? 'paid' : 'unpaid']);
        $db->chi_tiet_hoa_don->insertOne(['ma_hoa_don' => $id, 'ma_san_pham' => (string)$id]);
    }
    for ($i=0;$i<1000;$i++) $db->hoa_don->insertOne(['ma_hoa_don'=>10000+$i,'trang_thai'=>'completed','ngay_dat'=>'2000-01-01']);
    $before = new StudioBaseline($db); $after = new AdminAiIdolController($db);
    $old = new ReflectionMethod(StudioBaseline::class, 'productIdsSoldInRecentDays');
    $new = new ReflectionMethod(AdminAiIdolController::class, 'productIdsSoldInRecentDays');
    foreach ([1,7,30,366] as $days) {
        if ($old->invoke($before,$days) !== $new->invoke($after,$days)) throw new RuntimeException('Recent product IDs changed: '.$days);
    }
    $db->san_pham->insertOne(['ma_san_pham'=>1,'ten_san_pham'=>'Fixture picker','gia_ban'=>1000]);
    $model = new SanPham($db);
    $first = $model->getProductPickerOptions(20);
    $db->san_pham->insertOne(['ma_san_pham'=>2,'ten_san_pham'=>'Fixture added','gia_ban'=>2000]);
    $encode = static fn($value) => MongoDB\BSON\Document::fromPHP(['value'=>$value])->toCanonicalExtendedJSON();
    if ($encode($first) !== $encode($model->getProductPickerOptions(20))) throw new RuntimeException('Picker cache not reused.');
    ProductQueryCache::flush();
    if (count($model->getProductPickerOptions(20)) !== 2) throw new RuntimeException('Picker invalidation failed.');
    echo "PASS 4 recent-sales date parity cases, picker cache reuse and catalog invalidation\n";
} finally {
    $client->dropDatabase($db->getDatabaseName());
    ProductQueryCache::flush(); @rmdir($cache); ProductQueryCache::setDirectory(null);
}
