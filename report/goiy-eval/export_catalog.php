<?php
// Xuất tập ứng viên routine (cùng tập mà GoiYContentBased chấm điểm) + dữ liệu đầy đủ để dán nhãn. CHỈ ĐỌC.
require __DIR__ . '/harness_bootstrap.php';
$model = new GoiYContentBased($db);

// Tập ứng viên giống hệt fetchRoutineCandidateProducts(limit, null, null)
$pool = ge_call_private($model, 'fetchRoutineCandidateProducts', [28, null, null]);
fwrite(STDERR, "pool raw: " . count($pool) . "\n");

$items = [];
$ids = [];
foreach ($pool as $p) {
    $sellable = ge_call_private($model, 'isProductSellable', [$p]);
    $nonFacial = ge_call_private($model, 'isNonFacialSkincareProduct', [$p]) || SkincareProductClassifier::isNonFacial($p);
    $step = SkincareProductClassifier::routineStep($p);
    $id = (string)$p['ma_san_pham'];
    $ids[] = $p['ma_san_pham'];
    $items[$id] = [
        'id' => $id,
        'name' => (string)($p['ten_san_pham'] ?? ''),
        'brand' => (string)($p['ten_thuong_hieu'] ?? ''),
        'category' => (string)($p['danh_muc_day_du'] ?? ''),
        'step' => $step,
        'price' => (int)($p['gia_ban'] ?? 0),
        'rating' => (float)($p['diem_danh_gia'] ?? 0),
        'n_rating' => (int)($p['so_luong_danh_gia'] ?? 0),
        'sold' => (int)($p['so_luong_da_ban'] ?? 0),
        'loai_da' => (string)($p['loai_da'] ?? ''),
        'sellable' => (bool)$sellable,
        'non_facial' => (bool)$nonFacial,
    ];
}

// Dữ liệu đầy đủ (không cắt 2000 ký tự) để dán nhãn độc lập với phần cắt ngắn của hệ thống
$cursor = $db->san_pham->find(['ma_san_pham' => ['$in' => $ids]], [
    'projection' => ['_id' => 0, 'ma_san_pham' => 1, 'thanh_phan_full' => 1, 'thanh_phan' => 1, 'thanh_phan_sach' => 1,
        'mo_ta' => 1, 'cong_dung_keys' => 1, 'loai_da_keys' => 1, 'van_de_da_keys' => 1],
    'typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
]);
foreach ($cursor as $d) {
    $id = (string)$d['ma_san_pham'];
    if (!isset($items[$id])) continue;
    $items[$id]['ingredients_full'] = (string)($d['thanh_phan_full'] ?? '');
    $items[$id]['ingredients_text'] = (string)($d['thanh_phan'] ?? '');
    $items[$id]['ingredients_clean'] = (string)($d['thanh_phan_sach'] ?? '');
    $items[$id]['mo_ta'] = (string)($d['mo_ta'] ?? '');
    $items[$id]['loai_da_keys'] = $d['loai_da_keys'] ?? [];
    $items[$id]['van_de_da_keys'] = $d['van_de_da_keys'] ?? [];
    $items[$id]['cong_dung_keys'] = $d['cong_dung_keys'] ?? [];
}
echo json_encode(['generated_at' => date('c'), 'n' => count($items), 'products' => array_values($items)], JSON_UNESCAPED_UNICODE);
