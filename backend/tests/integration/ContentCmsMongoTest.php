<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (getenv('MONGO_URI') !== 'mongodb://127.0.0.1:27106/?replicaSet=cmsStage' ||
    !preg_match('/^skinsyntax_cms_e2e_[a-z0-9]+$/D', getenv('MONGO_DB_NAME') ?: '')) {
    fwrite(STDERR, 'Isolated CMS MongoDB required.' . PHP_EOL);
    exit(2);
}

require_once __DIR__ . '/../../app/config/config.php';
require_once __DIR__ . '/../../app/config/db.php';
require_once __DIR__ . '/../../app/models/ContentArticle.php';
require_once __DIR__ . '/../../app/models/ContentCategory.php';
require_once __DIR__ . '/../../app/models/ContentRevision.php';

$mode = $argv[1] ?? '';
$hash = password_hash(getenv('CMS_E2E_PASSWORD') ?: 'cms-test-password', PASSWORD_BCRYPT);
$db = $pdo->raw();
$check = static function (bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo 'PASS ' . $label . PHP_EOL;
};

if ($mode === 'seed') {
    if (count(iterator_to_array($db->listCollectionNames())) !== 0) exit(3);
    foreach ([[101, 'writer@cms.test', 2, 'writer'], [102, 'editor@cms.test', 2, 'editor'], [103, 'admin@cms.test', 1, 'admin']] as [$id, $email, $roleId, $cmsRole]) {
        $db->nhan_vien->insertOne([
            'ma_nv' => $id, 'email' => $email, 'ho_ten' => ucfirst($cmsRole) . ' CMS',
            'ma_vai_tro' => $roleId, 'cms_role' => $cmsRole, 'trang_thai' => 'active',
            'mat_khau' => $hash,
        ]);
    }
    $db->san_pham->insertOne(['ma_san_pham' => 990001, 'ten_san_pham' => 'Sản phẩm CMS thật', 'gia_ban' => 129000, 'trang_thai' => 'active']);
    $db->content_categories->insertOne(['slug' => 'ingredients', 'name' => 'Thành phần', 'description' => 'Kiến thức thành phần', 'sort_order' => 1, 'is_active' => true, 'created_at' => new MongoDB\BSON\UTCDateTime()]);
    echo 'PASS seed' . PHP_EOL;
    exit;
}

if ($mode === 'assert') {
    $article = $db->content_articles->findOne(['slug' => 'niacinamide-da-dau']);
    $check((bool)$article, 'article exists');
    $check(($article['status'] ?? '') === 'published', 'article published');
    $check(str_contains((string)($article['body_html'] ?? ''), '<strong>'), 'sanitized markup retained');
    $check(!str_contains((string)($article['body_html'] ?? ''), 'javascript:'), 'unsafe URL removed');
    $check((string)($article['related_product_ids'][0] ?? '') === '990001', 'catalog product relation saved');
    $check($db->content_article_revisions->countDocuments(['article_id' => (string)$article['_id']]) >= 3, 'append-only revisions recorded');
    $check($db->content_categories->countDocuments(['slug' => 'ingredients']) === 1, 'category exists');
    $check($db->content_articles->countDocuments(['status' => ['$ne' => 'published']]) === 0, 'workflow finished published');
    echo json_encode(['articles' => $db->content_articles->countDocuments([]), 'revisions' => $db->content_article_revisions->countDocuments([]), 'categories' => $db->content_categories->countDocuments([])], JSON_THROW_ON_ERROR) . PHP_EOL;
    exit;
}

if ($mode === 'debug-save') {
    $result = (new ContentArticle($db))->save([
        'title' => 'Niacinamide Da Dầu',
        'slug' => '',
        'excerpt' => 'x',
        'body_html' => '<p>x</p>',
        'category_slug' => 'ingredients',
        'related_product_ids' => ['990001'],
        'author' => ['user_id' => 'staff-101'],
        'seo' => ['title' => 't', 'description' => 'd'],
    ]);
    var_export($result);
    echo PHP_EOL;
    exit($result['ok'] ?? false ? 0 : 1);
}

fwrite(STDERR, 'Usage: seed|assert' . PHP_EOL);
exit(2);
