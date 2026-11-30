<?php

require_once __DIR__ . '/../../app/services/AssociationRuleRecommender.php';

function associationAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class AssociationProductCollectionFake
{
    private int $findCalls = 0;

    public function find(array $filter, array $options = []): ArrayIterator
    {
        $this->findCalls++;
        if ($this->findCalls === 1) {
            // Hydration of stale rule ID 6378 finds no catalog product.
            return new ArrayIterator([]);
        }

        return new ArrayIterator([[
            'ma_san_pham' => 422224300,
            'ten_san_pham' => '[Mini] Nước Thần Lancôme Clarifique Dưỡng Sáng Da 10ml',
            'gia_ban' => 55000,
            'gia_thi_truong' => 300000,
            'link_hinh_anh' => 'https://example.test/lancome.jpg',
            'trang_thai' => 'active',
            'ma_thuong_hieu' => 10,
            'ma_danh_muc' => 20,
        ]]);
    }

    public function findOne(array $filter): array
    {
        return [
            'ma_san_pham' => 5689,
            'ten_san_pham' => 'Sản phẩm nguồn',
            'gia_ban' => 100000,
            'trang_thai' => 'active',
            'ma_thuong_hieu' => 10,
            'ma_danh_muc' => 21,
        ];
    }
}

final class AssociationDbFake
{
    public AssociationProductCollectionFake $san_pham;

    public function __construct()
    {
        $this->san_pham = new AssociationProductCollectionFake();
    }
}

$cachePath = tempnam(sys_get_temp_dir(), 'association-rule-test-');
if ($cachePath === false) {
    throw new RuntimeException('Không tạo được file cache tạm cho test.');
}

try {
    file_put_contents($cachePath, json_encode([
        'rules' => [['antecedent' => '5689', 'consequent' => '6378']],
        'product_rules' => [
            '5689' => [[
                'ma_san_pham' => '6378',
                'confidence' => 1.0,
                'recommendation_source' => 'ASSOCIATION_RULE',
            ]],
        ],
    ], JSON_UNESCAPED_UNICODE));

    $recommender = new AssociationRuleRecommender(new AssociationDbFake(), $cachePath);
    $products = $recommender->getFrequentlyBoughtTogether('5689', 1);

    associationAssert(count($products) === 1, 'Luật stale phải được thay bằng một sản phẩm fallback hợp lệ.');
    associationAssert((string)$products[0]['ma_san_pham'] === '422224300', 'Không được trả lại ID stale 6378.');
    associationAssert(trim((string)$products[0]['ten_san_pham']) !== '', 'Sản phẩm gợi ý phải có tên.');
    associationAssert((int)$products[0]['gia_ban'] > 0, 'Sản phẩm gợi ý phải có giá bán hợp lệ.');

    echo "PASS AssociationRuleRecommender rejects stale product rules\n";
} finally {
    @unlink($cachePath);
}
