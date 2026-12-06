<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('MONGO_URI') !== 'mongodb://admin-perf-mongo:27017'
    || getenv('MONGO_DB_NAME') !== 'skinsyntax_admin_categories_fixture') {
    throw new RuntimeException('Dedicated local category fixture required.');
}
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/services/CacheService.php';
require_once __DIR__ . '/../../app/models/QuanTri.php';
ProductQueryCache::setDirectory('/tmp/ss-category-crud-' . bin2hex(random_bytes(6)));
(new ReflectionProperty(CacheService::class, 'instance'))->setValue(null, new CacheService('none', '', 'category-test:'));
$client = new MongoDB\Client(getenv('MONGO_URI'));
$db = $client->selectDatabase('skinsyntax_admin_category_cases_' . bin2hex(random_bytes(6)));
$model = new QuanTri($db);
$products = new SanPham($db);
$checks = 0;
function checkCategory(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    $checks++;
    echo 'PASS ' . $label . "\n";
}
function createCategory(string $name, ?int $parent = null): int {
    global $model, $db;
    checkCategory($model->saveCategory(['ten_danh_muc' => $name, 'parent_id' => $parent]), 'create ' . $name);
    return (int)$db->danh_muc->findOne(['ten_danh_muc' => $name])['ma_danh_muc'];
}
try {
    // This fails on the old implementation: missing parent silently becomes #1001.
    checkCategory($model->saveCategory(['ten_danh_muc' => 'Chăm sóc tóc']), 'create root without preset #1001');
    $root = (int)$db->danh_muc->findOne(['ten_danh_muc' => 'Chăm sóc tóc'])['ma_danh_muc'];
    checkCategory($model->getCategoryById($root)['parent_id'] === null, 'new root has no implicit parent');
    $otherRoot = createCategory('Chăm sóc cơ thể');
    $group = createCategory('Làm sạch tóc', $root);
    $leaf = createCategory('Dầu gội', $group);
    checkCategory($model->getCategoryById($root)['is_leaf'] === false
        && $model->getCategoryById($group)['is_leaf'] === false, 'adding children updates both parent flags');
    checkCategory($products->isLeafCategory($leaf) && !$products->isLeafCategory($group), 'only actual leaves accept products');
    $menu = $products->menuTree();
    checkCategory(($menu['Chăm sóc tóc']['groups'][0]['children'][0]['id'] ?? null) === $leaf,
        'new grandchild appears in storefront menu');
    checkCategory(!$model->saveCategory(['ten_danh_muc' => 'Too deep', 'parent_id' => $leaf]), 'reject fourth level before writes');
    checkCategory(!$model->saveCategory(['ten_danh_muc' => 'Cycle', 'parent_id' => $leaf], $root), 'reject descendant as parent');
    checkCategory(!$model->saveCategory(['ten_danh_muc' => 'Bad parent', 'parent_id' => 'not-an-id']), 'reject invalid parent ID');
    checkCategory(!$model->saveCategory(['ten_danh_muc' => 'Missing edit', 'parent_id' => null], 999999), 'reject editing missing category');
    $otherGroup = createCategory('Nhóm khác', $otherRoot);
    checkCategory(!$model->saveCategory(['ten_danh_muc' => 'Deep move', 'parent_id' => $otherGroup], $group), 'reject parent choice deeper than supported levels for descendants');
    checkCategory($model->deleteCategory($otherGroup), 'remove empty alternate group');

    $path = (string)$model->getCategoryById($leaf)['full_path'];
    foreach ([$leaf, (string)$leaf] as $i => $id) $db->san_pham->insertOne([
        'ma_san_pham' => 'category-fixture-' . $i, 'ma_danh_muc' => $id,
        'ten_san_pham' => 'Fixture shampoo', 'loai_san_pham' => 'Dầu gội',
        'danh_muc_day_du' => $path, 'trang_thai' => 'active', 'so_luong_ton_kho' => 10]);
    checkCategory(!$model->saveCategory(['ten_danh_muc' => 'Child of stocked leaf', 'parent_id' => $leaf]), 'protect numeric/string product references');
    checkCategory(!$model->deleteCategory($leaf, true) && $db->san_pham->countDocuments() === 2,
        'deletion never removes assigned products');
    checkCategory(!$model->deleteCategory($root), 'cannot delete a category with children');
    checkCategory($model->saveCategory(['ten_danh_muc' => 'Gội và xả', 'parent_id' => $otherRoot], $group), 'move branch under another dynamic root');
    $moved = $model->getCategoryById($leaf);
    checkCategory((int)$moved['level'] === 3 && str_contains((string)$moved['full_path'], 'Chăm sóc cơ thể -> Gội và xả -> Dầu gội'),
        'branch move refreshes descendant levels and paths');
    checkCategory($db->san_pham->countDocuments(['danh_muc_day_du' => $moved['full_path']]) === 2,
        'branch move refreshes product paths for both ID types');
    checkCategory($products->isLeafCategory($root), 'old parent becomes selectable after last child moves');
    checkCategory($model->saveCategory(['ten_danh_muc' => 'Dầu gội dịu nhẹ', 'parent_id' => $group], $leaf), 'rename leaf');
    checkCategory($db->san_pham->countDocuments(['loai_san_pham' => 'Dầu gội dịu nhẹ']) === 2,
        'rename refreshes product category labels');

    $emptyChild = createCategory('Danh mục tạm', $root);
    checkCategory($model->deleteCategory($emptyChild) && $products->isLeafCategory($root), 'last child deletion restores parent leaf state');
    checkCategory($products->adminInsert(['ma_san_pham' => 'category-root-product', 'ten_san_pham' => 'Root product',
        'ma_danh_muc' => (string)$root, 'gia_ban' => 100000, 'so_luong_ton_kho' => 5]), 'assign product to newly created root leaf');
    $menu = $products->menuTree();
    checkCategory(($menu['Chăm sóc tóc']['groups'][0]['id'] ?? null) === $root, 'root leaf with product appears alongside nested menu');
    $auto = $products->ensureCategoryByName('Trang điểm');
    checkCategory($auto !== null && $model->getCategoryById($auto)['parent_id'] === null
        && (int)$model->getCategoryById($auto)['level'] === 1, 'product form auto-create never hardcodes a skincare parent');
    checkCategory($products->ensureCategoryByName('Trang điểm') === $auto, 'reuse existing dynamic category');
    $all = $model->listCategories();
    checkCategory(count($model->filterCategories($all, 'Gội và xả')) > 0 && count($all) > count($model->filterCategories($all, 'Gội và xả')),
        'search can filter results without filtering the full parent choices');
    checkCategory(!$model->saveCategory(['ten_danh_muc' => 'Trang điểm']), 'duplicate name still rejected');
    $db->danh_muc->updateOne(['ma_danh_muc' => $auto], ['$set' => ['mo_ta' => 'Keep description', 'trang_thai' => 'inactive', 'status' => 'inactive']]);
    checkCategory($model->saveCategory(['ten_danh_muc' => 'Trang điểm mới', 'parent_id' => null], $auto), 'rename through minimal form');
    $renamed = $model->getCategoryById($auto);
    checkCategory($renamed['mo_ta'] === 'Keep description' && $renamed['trang_thai'] === 'inactive', 'minimal edits preserve existing description and visibility');
    echo 'PASS ' . $checks . " category integration checks\n";
} finally {
    $db->drop();
}
