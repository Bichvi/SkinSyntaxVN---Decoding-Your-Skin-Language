<?php
if (PHP_SAPI !== 'cli' || getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_perf_fixture') throw new RuntimeException('Local fixture required.');
require_once __DIR__ . '/../../vendor/autoload.php';
$db = (new MongoDB\Client(getenv('MONGO_URI')))->selectDatabase(getenv('MONGO_DB_NAME'));
$db->san_pham->updateOne(['ma_san_pham' => 'demo-review-fixture'], ['$set' => [
    'ten_san_pham' => str_repeat('Fixture tên sản phẩm rất dài ', 20), 'thuong_hieu' => 'Fixture',
]], ['upsert' => true]);
$db->danh_gia->updateOne(['ma_danh_gia' => 900001], ['$set' => [
    'ma_kh' => 1, 'ma_san_pham' => 'demo-review-fixture', 'so_sao' => 5,
    'ngay_danh_gia' => '2026-12-04 10:00:00', 'phan_hoi' => 'Fixture đã trả lời', 'noi_dung' => 'Fixture review',
]], ['upsert' => true]);
echo "PASS local review fixture ready\n";
