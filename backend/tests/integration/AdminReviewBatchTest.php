<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_perf_fixture') {
    throw new RuntimeException('Dedicated local admin fixture required.');
}
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/models/QuanTri.php';
$source = file_get_contents('/var/www/baseline/app/models/QuanTri.php');
$source = preg_replace('/^require_once .*;\s*$/m', '', $source);
eval(str_replace(['<?php', 'class QuanTri {', '__DIR__'], ['', 'class ReviewBaseline {',
    var_export(dirname(__DIR__, 2) . '/app/models', true)], $source));
$client = new MongoDB\Client(getenv('MONGO_URI'));
$db = $client->selectDatabase('skinsyntax_admin_perf_reviews_' . bin2hex(random_bytes(6)));
final class ReviewCommands implements MongoDB\Driver\Monitoring\CommandSubscriber {
    public int $count = 0;
    public function commandStarted(MongoDB\Driver\Monitoring\CommandStartedEvent $event): void { $this->count++; }
    public function commandSucceeded(MongoDB\Driver\Monitoring\CommandSucceededEvent $event): void {}
    public function commandFailed(MongoDB\Driver\Monitoring\CommandFailedEvent $event): void {}
}
try {
    $db->khach_hang->insertMany([
        ['ma_kh' => 1, 'ho_ten' => 'Fixture buyer', 'email' => 'buyer@fixture.test', 'so_dien_thoai' => '0123456789'],
        ['ma_kh' => '1', 'ho_ten' => 'Wrong BSON type'],
    ]);
    $db->san_pham->insertMany([
        ['ma_san_pham' => '1', 'ten_san_pham' => 'Fixture product', 'thuong_hieu' => 'Fixture brand',
         'hinh_anh' => 'fixture.webp', 'unused_payload' => str_repeat('x', 100000)],
        ['id' => 'alias', 'ten_san_pham' => 'Alias product'],
    ]);
    $db->nhan_vien->insertOne(['ma_nv' => 2, 'ho_ten' => 'Fixture staff']);
    $db->hoa_don->insertOne(['ma_hoa_don' => '10', 'ma_kh' => 1, 'trang_thai' => 'completed']);
    for ($i = 0; $i < 120; $i++) {
        $row = ['ma_danh_gia' => $i, 'ma_kh' => 1, 'ma_san_pham' => ['1', 'alias', 'missing'][$i % 3],
            'so_sao' => $i % 5 + 1, 'ngay_danh_gia' => '2026-12-01 10:00:00',
            'noi_dung' => 'Fixture review ' . $i, 'phan_hoi' => $i % 2 ? 'Fixture reply' : '',
            'ma_nv_phan_hoi' => 2, 'ma_hoa_don' => '10'];
        $db->danh_gia->insertOne($row);
        if ($i % 4 === 0) {
            $row['ma_khach_hang'] = 1;
            $row['phan_hoi_shop'] = ['noi_dung' => 'Modern reply', 'ma_nhan_vien' => 2];
            // Exercise missing, null, string, numeric, and fractional migration IDs.
            if ($i !== 0) $row['legacy_ma_danh_gia'] = match ($i % 20) {0 => null, 4 => (string)$i, 8 => $i + 0.5, default => $i};
            $db->danh_gia_san_pham->insertOne($row);
        }
    }
    foreach ([[], ['so_sao' => 3], ['ma_kh' => '1'], ['review_sku' => 'alias'],
        ['trang_thai_phan_hoi' => 'replied'], ['trang_thai_phan_hoi' => 'pending'],
        ['trang_thai_don' => 'completed'], ['sdt_khach_hang' => '0123']] as $filters) {
        $before = (new ReviewBaseline($db))->listReviews('', $filters);
        $after = (new QuanTri($db))->listReviews('', $filters);
        $encode = static fn($x) => MongoDB\BSON\Document::fromPHP(['value' => $x])->toCanonicalExtendedJSON();
        if ($encode($before) !== $encode($after)) throw new RuntimeException('Review output changed: ' . json_encode($filters));
    }
    $counts = [];
    foreach (['before' => new ReviewBaseline($db), 'after' => new QuanTri($db)] as $name => $model) {
        $sample = new ReviewCommands();
        MongoDB\Driver\Monitoring\addSubscriber($sample);
        $model->listReviews();
        MongoDB\Driver\Monitoring\removeSubscriber($sample);
        $counts[$name] = $sample->count;
    }
    if ($counts['after'] >= $counts['before']) throw new RuntimeException('No query reduction.');
    echo 'PASS 8 review parity cases; Mongo commands ' . json_encode($counts) . "\n";
} finally {
    $client->dropDatabase($db->getDatabaseName());
}
