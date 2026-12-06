<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_categories_fixture') {
    throw new RuntimeException('Dedicated local category fixture required.');
}
require_once __DIR__ . '/../../vendor/autoload.php';
$db = (new MongoDB\Client(getenv('MONGO_URI')))->selectDatabase(getenv('MONGO_DB_NAME'));
if (($argv[1] ?? '') === 'seed') {
    if ($db->nhan_vien->countDocuments() === 0) {
        foreach (['admin', 'staff'] as $i => $role) $db->nhan_vien->insertOne([
            '_id' => 'category-' . $role, 'ma_nv' => $i + 1, 'ho_ten' => 'Category fixture',
            'email' => $role . '@category-fixture.test', 'mat_khau' => password_hash('CategoryFixture#2026', PASSWORD_BCRYPT),
            'role' => $role === 'admin' ? 'admin' : 'nhanvien', 'ma_vai_tro' => $i + 1,
            'trang_thai' => 'active', 'is_test_account' => true,
        ]);
        $db->vai_tro->insertMany([['ma_vai_tro' => 1, 'ten_vai_tro' => 'admin'], ['ma_vai_tro' => 2, 'ten_vai_tro' => 'nhanvien']]);
    }
    echo "PASS dedicated category browser accounts ready\n";
} elseif (($argv[1] ?? '') === 'seed-ai-notice') {
    $id = new MongoDB\BSON\ObjectId('000000000000000000000001');
    $db->ai_idol_campaigns->updateOne(['_id' => $id], ['$set' => [
        'name' => 'Fixture script awaiting approval', 'status' => 'AWAITING_APPROVAL',
        'scheduled_at' => new MongoDB\BSON\UTCDateTime((time() + 240) * 1000),
        'created_at' => new MongoDB\BSON\UTCDateTime(), 'product_ids' => ['fixture-product'], 'progress' => ['total' => 1],
    ]], ['upsert' => true]);
    echo "PASS local AI campaign fixture ready\n";
} elseif (($argv[1] ?? '') === 'verify') {
    $root = $db->danh_muc->findOne(['ten_danh_muc' => $argv[2]]);
    if (!$root || $root['parent_id'] !== null) throw new RuntimeException('Browser root was not persisted.');
    $product = $db->san_pham->findOne(['ten_san_pham' => $argv[3]]);
    if (!$product) throw new RuntimeException('Browser product was not persisted.');
    $leaf = $db->danh_muc->findOne(['ma_danh_muc' => (int)$product['ma_danh_muc']]);
    if (!$leaf || !str_contains($product['danh_muc_day_du'], $root['ten_danh_muc'])) throw new RuntimeException('Product path did not follow dynamic categories.');
    echo "PASS browser category and product persistence\n";
} else {
    throw new RuntimeException('Explicit fixture mode required.');
}
