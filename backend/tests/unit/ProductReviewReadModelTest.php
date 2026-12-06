<?php
declare(strict_types=1);

// Pure PHP regression tests for the PDP review read model. No network or database writes.
// Run: php backend/tests/unit/ProductReviewReadModelTest.php
require_once __DIR__ . '/../../app/models/DanhGia.php';

$pass = 0;
$fail = 0;
$check = static function (string $name, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? $pass++ : $fail++;
};

final class ReviewReadModelFakeCollection
{
    public int $readCount = 0;
    public function __construct(private array $documents)
    {
    }

    public function find(array $filter = [], array $options = []): Traversable
    {
        $this->readCount++;
        $items = array_values(array_filter($this->documents, static fn(array $doc): bool => self::matches($doc, $filter)));
        return new ArrayIterator($items);
    }

    public function findOne(array $filter = [], array $options = []): ?array
    {
        $this->readCount++;
        foreach ($this->documents as $doc) {
            if (self::matches($doc, $filter)) {
                return $doc;
            }
        }
        return null;
    }

    private static function matches(array $doc, array $filter): bool
    {
        foreach ($filter as $field => $expected) {
            if ($field === '$and') {
                foreach ($expected as $clause) {
                    if (!self::matches($doc, $clause)) return false;
                }
                continue;
            }
            if ($field === '$or') {
                $matched = false;
                foreach ($expected as $clause) {
                    if (self::matches($doc, $clause)) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) return false;
                continue;
            }

            [$exists, $actual] = self::valueAt($doc, (string)$field);
            if (is_array($expected) && array_key_exists('$exists', $expected)) {
                if ($exists !== (bool)$expected['$exists']) return false;
                continue;
            }
            if (is_array($expected) && array_key_exists('$in', $expected)) {
                $matched = false;
                foreach ($expected['$in'] as $candidate) {
                    if (get_debug_type($actual) === get_debug_type($candidate) && $actual === $candidate) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) return false;
                continue;
            }
            if (!$exists || $actual !== $expected) return false;
        }
        return true;
    }

    private static function valueAt(array $doc, string $path): array
    {
        $value = $doc;
        foreach (explode('.', $path) as $part) {
            if ($value instanceof ArrayObject) {
                $value = $value->getArrayCopy();
            }
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return [false, null];
            }
            $value = $value[$part];
        }
        return [true, $value];
    }
}

final class ReviewReadModelFakeDb
{
    /** @var array<string,ReviewReadModelFakeCollection> */
    private array $collections = [];

    public function __construct(array $documentsByCollection)
    {
        foreach ($documentsByCollection as $name => $documents) {
            $this->collections[$name] = new ReviewReadModelFakeCollection($documents);
        }
    }

    public function __get(string $name): ReviewReadModelFakeCollection
    {
        return $this->collections[$name] ??= new ReviewReadModelFakeCollection([]);
    }
}

$db = new ReviewReadModelFakeDb([
    'danh_gia_san_pham' => [
        [
            'ma_danh_gia' => 6,
            'legacy_ma_danh_gia' => 6,
            'ma_san_pham' => '6375',
            'ma_khach_hang' => 9,
            'so_sao' => 5,
            'noi_dung' => 'Review mới',
            'hinh_anh' => new ArrayObject(['uploads/reviews/one.webp']),
            'trang_thai' => 'hien_thi',
            'da_mua_hang' => true,
            'ngay_danh_gia' => '2026-11-20 10:00:00',
        ],
        [
            'ma_danh_gia' => 9,
            'ma_san_pham' => '5827',
            'ma_khach_hang' => 1,
            'ma_hoa_don' => 100,
            'ma_chi_tiet_hoa_don' => 900,
            'so_sao' => 5,
            'noi_dung' => 'Đủ liên kết mua hàng',
            'hinh_anh' => [],
            'trang_thai' => 'active',
            'da_mua_hang' => false,
            'ngay_danh_gia' => '2026-11-21 10:00:00',
        ],
    ],
    'danh_gia' => [
        [
            'ma_danh_gia' => 6,
            'ma_san_pham' => 6375,
            'ma_kh' => 9,
            'so_sao' => 5,
            'noi_dung' => 'Bản legacy đã migrate',
            'ngay_danh_gia' => '2026-11-19 10:00:00',
        ],
        [
            'ma_danh_gia' => 0,
            'ma_san_pham' => 6375,
            'ma_kh' => 9,
            'so_sao' => 4,
            'noi_dung' => 'Legacy numeric chưa migrate',
            'ngay_danh_gia' => '2026-11-18 10:00:00',
        ],
        [
            'ma_danh_gia' => 8,
            'ma_san_pham' => 6375,
            'ma_kh' => 9,
            'so_sao' => 1,
            'noi_dung' => 'Đã ẩn',
            'trang_thai' => 'hidden',
            'ngay_danh_gia' => '2026-11-17 10:00:00',
        ],
    ],
    'khach_hang' => [
        ['ma_kh' => 1],
        ['ma_kh' => 9],
    ],
    'hoa_don' => [
        ['ma_hoa_don' => 100, 'ma_kh' => 1, 'trang_thai' => 'completed'],
    ],
    'chi_tiet_hoa_don' => [
        ['id' => 900, 'ma_hoa_don' => 100, 'ma_san_pham' => 5827],
    ],
]);

$model = new DanhGia($db);
$candidateMethod = new ReflectionMethod(DanhGia::class, 'productIdCandidates');
$candidateMethod->setAccessible(true);
$candidates = $candidateMethod->invoke($model, '6375');
$check('product ID candidates preserve string and numeric variants',
    $candidates === ['6375', 6375]
    && get_debug_type($candidates[0]) === 'string'
    && get_debug_type($candidates[1]) === 'int'
);
$check('noninteger and out-of-range IDs retain their string identity',
    $candidateMethod->invoke($model, '6375.5') === ['6375.5']
    && $candidateMethod->invoke($model, '99999999999999999999') === ['99999999999999999999']
);

$hasReviewPage = method_exists($model, 'getReviewPage');
$check('review read model exposes a real paginated result', $hasReviewPage);
$pageOne = $hasReviewPage ? $model->getReviewPage('6375', [], 1, 1) : [];
$pageTwo = $hasReviewPage ? $model->getReviewPage('6375', [], 2, 1) : [];
$readsBeforeStats = $db->danh_gia_san_pham->readCount + $db->danh_gia->readCount;
$model->getReviewStats('6375');
$check('page and star stats reuse review queries in the same request',
    $readsBeforeStats === $db->danh_gia_san_pham->readCount + $db->danh_gia->readCount);
$check('pagination counts new plus non-duplicate numeric legacy reviews',
    ($pageOne['total'] ?? -1) === 2
    && ($pageOne['total_pages'] ?? -1) === 2
    && count($pageOne['items'] ?? []) === 1
    && count($pageTwo['items'] ?? []) === 1
);
$check('legacy duplicate and hidden legacy review are excluded',
    array_sum(array_map(static fn(array $page): int => count($page['items'] ?? []), [$pageOne, $pageTwo])) === 2
);

$all6375 = $model->getReviewsByProduct('6375', [], 1, 30);
$check('review without order linkage is not marked as verified purchase',
    count($all6375) === 2
    && count(array_filter($all6375, static fn(array $review): bool => !empty($review['da_mua_hang']))) === 0
);
$verified5827 = $model->getReviewsByProduct('5827', [], 1, 30);
$check('review with matching customer, completed order and order item is verified',
    count($verified5827) === 1 && !empty($verified5827[0]['da_mua_hang'])
);

$imagePage = $hasReviewPage ? $model->getReviewPage('6375', ['has_image' => true], 1, 8) : [];
$starPage = $hasReviewPage ? $model->getReviewPage('6375', ['star' => 4], 1, 8) : [];
$check('image and star filters apply before pagination',
    ($imagePage['total'] ?? -1) === 1
    && ($imagePage['items'][0]['hinh_anh'] ?? []) === ['uploads/reviews/one.webp']
    && ($starPage['total'] ?? -1) === 1
    && (int)(($starPage['items'][0] ?? [])['so_sao'] ?? 0) === 4
);

$aggregateOnly = $model->getReviewStats('7', ['diem_danh_gia' => 4.8, 'so_luong_danh_gia' => 298]);
$check('aggregate-only SKU keeps original rating/count and has no fabricated distribution',
    ($aggregateOnly['average'] ?? null) === 4.8
    && ($aggregateOnly['total'] ?? null) === 298
    && ($aggregateOnly['distribution_total'] ?? -1) === 0
    && ($aggregateOnly['has_star_distribution'] ?? true) === false
    && array_sum($aggregateOnly['stars'] ?? []) === 0
);

$mixed = $model->getReviewStats('6375', ['diem_danh_gia' => 5.0, 'so_luong_danh_gia' => 1]);
$check('detail reviews do not change aggregate rating/count',
    ($mixed['average'] ?? null) === 5.0
    && ($mixed['total'] ?? null) === 1
);
$check('star distribution contains exact displayed detail reviews only',
    ($mixed['distribution_total'] ?? -1) === 2
    && ($mixed['stars'][5] ?? 0) === 1
    && ($mixed['stars'][4] ?? 0) === 1
    && array_sum($mixed['stars'] ?? []) === 2
);

$controller = file_get_contents(__DIR__ . '/../../app/controllers/SanPhamController.php');
$view = file_get_contents(__DIR__ . '/../../../frontend/views/chitiet.php');
$reviewResultsView = file_get_contents(__DIR__ . '/../../../frontend/views/partials/product_review_results.php');
$check('controller accepts review_page and passes pagination to the PDP',
    strpos($controller, "\$_GET['review_page']") !== false
    && strpos($controller, "'reviewPagination'") !== false
);
$check('PDP review permission lookup does not create missing customers',
    str_contains($controller, 'resolveCustomerByEmail($email, createIfMissing: false)')
);
$check('PDP pagination preserves active review filters',
    strpos($reviewResultsView, 'review_page') !== false
    && strpos($reviewResultsView, 'reviewPagination') !== false
    && strpos($reviewResultsView, 'review_star') !== false
    && strpos($reviewResultsView, 'review_filter') !== false
);

if (!defined('BASE_URL')) define('BASE_URL', '.');
// Stub the unrelated pricing dependency so the real PDP template renders without MongoDB.
final class FlashSaleCampaign
{
    public function __construct($fixtureDb) {}

    public function resolveEffectivePrice(string $productId, ?int $now, array $product): array
    {
        return ['effective_price' => (int)($product['gia_ban'] ?? 0), 'is_flash_sale' => false];
    }
}
require_once __DIR__ . '/../../../frontend/views/helpers.php';
$render = static function (array $p, array $reviewStats, array $reviewPagination, array $query, array $reviewPermission = []): string {
    $reviews = $reviewPagination['items'];
    $_GET = $query;
    ob_start();
    try {
        require __DIR__ . '/../../../frontend/views/chitiet.php';
        return (string)ob_get_contents();
    } finally {
        ob_end_clean();
    }
};
$aggregateHtml = $render(
    ['ma_san_pham' => '7', 'diem_danh_gia' => 4.8, 'so_luong_danh_gia' => 298],
    $aggregateOnly,
    $model->getReviewPage('7', [], 1, 8),
    ['id' => '7', 'tab' => 'danh-gia']
);
$check('PDP renders SKU 7 aggregate without breakdown rows or review cards',
    str_contains($aggregateHtml, 'review-summary-card__score-value">4,8')
    && str_contains($aggregateHtml, '298 lượt đánh giá tổng hợp')
    && !str_contains($aggregateHtml, 'Đánh giá (298)')
    && str_contains($aggregateHtml, 'Chưa có nhận xét cho sản phẩm này.')
    && !str_contains($aggregateHtml, 'class="review-breakdown__row"')
    && !str_contains($aggregateHtml, 'class="review-item"')
);
$filteredHtml = $render(
    ['ma_san_pham' => '6375', 'diem_danh_gia' => 5, 'so_luong_danh_gia' => 1],
    $mixed,
    $pageOne,
    ['id' => '6375', 'tab' => 'danh-gia', 'review_star' => '5', 'review_filter' => 'images']
);
$check('rendered navigation keeps both active filters, shows image and omits unverified badge',
    str_contains($filteredHtml, 'review_star=5&amp;review_filter=images&amp;review_page=2#tab-danh-gia')
    && str_contains($filteredHtml, 'class="review-item__images"')
    && !str_contains($filteredHtml, '>Đã mua hàng</span>')
);

$authorityModel = new DanhGia(new ReviewReadModelFakeDb([
    'hoa_don' => [
        ['ma_kh' => 11, 'ma_hoa_don' => '100', 'trang_thai' => 'completed'],
        ['ma_kh' => 11, 'ma_hoa_don' => 101, 'trang_thai' => 'pending', 'trang_thai_normalized' => 'completed'],
        ['ma_kh' => 12, 'ma_hoa_don' => 102, 'trang_thai' => 'completed'],
    ],
    'chi_tiet_hoa_don' => [
        ['ma_hoa_don' => 100, 'id' => 900, 'ma_san_pham' => 6375],
        ['ma_hoa_don' => 100, 'id' => 901, 'ma_san_pham' => '6375'],
        ['ma_hoa_don' => 101, 'id' => 902, 'ma_san_pham' => 7],
        ['ma_hoa_don' => 102, 'id' => 903, 'ma_san_pham' => 6375],
    ],
    'danh_gia_san_pham' => [
        ['ma_khach_hang' => 11, 'ma_hoa_don' => 100, 'ma_chi_tiet_hoa_don' => 900, 'ma_san_pham' => '6375', 'trang_thai' => 'xoa'],
    ],
    'danh_gia' => [
        ['ma_kh' => 11, 'ma_san_pham' => 6375, 'ma_danh_gia' => 1, 'so_sao' => 4],
    ],
]));
$requests = [
    ['product_id' => '6375', 'order_id' => '100', 'order_item_id' => '900'],
    ['product_id' => '6375', 'order_id' => '100', 'order_item_id' => '901'],
    ['product_id' => '7', 'order_id' => '101', 'order_item_id' => '902'],
    ['product_id' => '6375', 'order_id' => '102', 'order_item_id' => '903'],
    ['product_id' => '7', 'order_id' => '100', 'order_item_id' => '901'],
];
$batch = $authorityModel->canUserReviewProductsBatch(11, $requests);
$single = array_map(static fn(array $r) => $authorityModel->canUserReviewProduct(11, $r['product_id'], $r['order_id'], $r['order_item_id']), $requests);
$check('batch and single permissions agree for exact order references', $single === $batch);
$check('moderated deletion still consumes the exact purchase', $batch[0]['has_purchased'] && $batch[0]['has_reviewed']);
$check('legacy review without evidence never consumes another line', $batch[1]['order_item_id'] === '901' && !$batch[1]['has_reviewed']);
$check('pending, other owner and inconsistent SKU do not produce selectable lines',
    !$batch[2]['has_purchased'] && !$batch[3]['has_purchased'] && !$batch[4]['has_purchased']
);
$check('review detail average is independent of catalog rank input', ($mixed['detail_average'] ?? null) === 4.5 && $mixed['average'] === 5.0);

$_SESSION['user'] = ['role' => 'khach_hang', 'ho_ten' => 'Khách thử nghiệm'];
$renderReward = static fn(): string => $render(
    ['ma_san_pham' => '6375', 'ten_san_pham' => 'Sản phẩm thử nghiệm'],
    $mixed, $pageOne, ['id' => '6375', 'tab' => 'danh-gia'],
    ['has_purchased' => true, 'order_id' => '100', 'order_item_id' => '900'],
);
putenv('PRODUCT_REVIEW_XU_ENABLED=0');
$check('disabled rewards do not advertise Xu on the review form', !str_contains($renderReward(), 'data-review-reward'));
putenv('PRODUCT_REVIEW_XU_ENABLED=1');
$rewardHtml = $renderReward();
$check('eligible review form publishes the server reward rules', str_contains($rewardHtml, 'tối đa 200 Xu')
    && str_contains($rewardHtml, 'data-min-detail="100"'));
if ($fail === 0 && in_array('--render-reward-fixture', $argv, true)) {
    echo '<!--REVIEW_FIXTURE_START-->' . $rewardHtml . '<!--REVIEW_FIXTURE_END-->';
}

$evidenceDb = new ReviewReadModelFakeDb([
    'danh_gia_san_pham'=>array_map(static fn($i)=>['ma_san_pham'=>'batch','ma_danh_gia'=>$i,'ma_khach_hang'=>9,
        'ma_hoa_don'=>100,'ma_chi_tiet_hoa_don'=>$i,'trang_thai'=>'active','so_sao'=>5],range(1,8)),
    'hoa_don'=>[['ma_hoa_don'=>100,'ma_kh'=>9,'trang_thai'=>'completed']],
    'chi_tiet_hoa_don'=>array_map(static fn($i)=>['ma_hoa_don'=>100,'id'=>$i,'ma_san_pham'=>'batch'],range(1,8)),
]);
$evidenceModel=new DanhGia($evidenceDb);$batchPage=$evidenceModel->getReviewPage('batch',[],1,8);
$check('eight verified review badges require two evidence reads',count(array_filter($batchPage['items'],static fn($review)=>$review['da_mua_hang']))===8
    && $evidenceDb->hoa_don->readCount===1 && $evidenceDb->chi_tiet_hoa_don->readCount===1);
$reference=new ReflectionMethod(DanhGia::class,'isVerifiedPurchaseReview');
foreach($batchPage['items'] as $review){
    if($reference->invoke($evidenceModel,$review,'batch')!==$review['da_mua_hang']){ $fail++; echo 'FAIL batch badge differs from exact purchase verification'.PHP_EOL; break; }
}
$legacyBatchDb=new ReviewReadModelFakeDb([
    'danh_gia'=>array_map(static fn($i)=>['ma_san_pham'=>'legacy-batch','ma_danh_gia'=>$i,'so_sao'=>5],range(1,8)),
    'danh_gia_san_pham'=>array_map(static fn($i)=>['ma_san_pham'=>'other','legacy_ma_danh_gia'=>$i,'trang_thai'=>'hidden'],range(1,8)),
]);
$legacyBatch=(new DanhGia($legacyBatchDb))->getReviewPage('legacy-batch');
$check('eight migrated legacy reviews use one duplicate lookup and remain hidden', $legacyBatch['items']===[] && $legacyBatchDb->danh_gia_san_pham->readCount===2);
echo PHP_EOL . "PASS: {$pass}, FAIL: {$fail}" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
