<?php
// Chạy engine content-based của trang "Dành cho bạn" cho từng hồ sơ trong profiles.json. CHỈ ĐỌC DB.
// Tái hiện đúng HomeController::buildContentBasedRoutineProducts (tham số, bộ lọc isNonFacial) và
// phần dựng lời giải thích của formatGoiyRoutineProduct (RecommendationExplainer + why_this_product).
// Không gọi LLM (AI_GOIY_SYNC_AI không được bật), không sửa file ứng dụng.
// Dùng: php run_system.php profiles.json catalog_snapshot.json > results_system.json
require __DIR__ . '/harness_bootstrap.php';

const GOIY_ROUTINE_ALTERNATIVES = 3; // HomeController::GOIY_ROUTINE_ALTERNATIVES

$profilesFile = $argv[1] ?? __DIR__ . '/profiles.json';
$catalogFile  = $argv[2] ?? __DIR__ . '/catalog_snapshot.json';
$profiles = json_decode(file_get_contents($profilesFile), true)['profiles'];
$catalog  = json_decode(file_get_contents($catalogFile), true)['products'];

$model = new GoiYContentBased($db);
$explainer = new RecommendationExplainer($model);

// Khóa dòng sản phẩm (dùng để dựng baseline cùng quy tắc loại biến thể với hệ thống)
$lineKeys = [];
foreach ($catalog as $p) {
    $lineKeys[$p['id']] = ge_call_private($model, 'productLineKey', [[
        'ten_san_pham' => $p['name'], 'thuong_hieu' => $p['brand'] !== '' ? $p['brand'] : null,
    ]]);
}

$out = ['generated_at' => date('c'), 'alternatives_per_step' => GOIY_ROUTINE_ALTERNATIVES, 'line_keys' => $lineKeys, 'profiles' => []];
foreach ($profiles as $profile) {
    $t0 = microtime(true);
    $avoid = $profile['avoid_ingredients'] ?? '';
    $rows = $model->recommendFromPost([
        'skin_type' => $profile['skin_type'] ?? '',
        'concerns' => $profile['concerns'] ?? [],
        'goal' => $profile['goal'] ?? '',
        'avoid_ingredients' => is_array($avoid) ? implode(', ', $avoid) : (string)$avoid,
        'budget' => $profile['budget'] ?? null,
        'gioi_tinh' => $profile['gioi_tinh'] ?? '',
        'nam_sinh' => $profile['nam_sinh'] ?? '',
        'is_routine' => true,
        'routine_alternatives' => GOIY_ROUTINE_ALTERNATIVES,
        'query_text' => $profile['user_query'] ?? '',
    ], count(SkincareProductClassifier::ROUTINE_STEPS) * (1 + GOIY_ROUTINE_ALTERNATIVES));

    $items = [];
    $rank = 0;
    foreach ($rows as $row) {
        if (!is_array($row) || SkincareProductClassifier::isNonFacial($row)) continue;
        $rank++;
        $row['id'] = (string)($row['id'] ?? $row['ma_san_pham'] ?? '');
        $row['routine_step'] = (string)($row['routine_step'] ?? '') ?: SkincareProductClassifier::routineStep($row);
        $row['match_percent'] = $row['compatibility_score'] ?? null;
        $explain = $explainer->explain($profile, $row);
        $reasons = array_merge(
            is_array($row['reasons'] ?? null) ? $row['reasons'] : [],
            is_array($row['personalization_reasons'] ?? null) ? $row['personalization_reasons'] : []
        );
        $why = trim(implode(' ', array_slice(array_values(array_unique(array_filter(array_map('strval', $reasons)))), 0, 3)));
        $items[] = [
            'rank' => $rank,
            'id' => $row['id'],
            'role' => $row['routine_role'] ?? '',
            'step' => $row['routine_step'],
            'name' => $row['ten_san_pham'] ?? '',
            'brand' => $row['thuong_hieu'] ?? '',
            'price' => (int)($row['gia_ban'] ?? 0),
            'rating' => (float)($row['diem_danh_gia'] ?? 0),
            'score' => $row['score'] ?? null,
            'compatibility_score' => $row['compatibility_score'] ?? null,
            'data_status' => $row['data_status'] ?? null,
            'reasons' => $row['reasons'] ?? [],
            'personalization_reasons' => $row['personalization_reasons'] ?? [],
            'warnings' => $row['warnings'] ?? [],
            'matched_concerns' => $row['matched_concerns'] ?? [],
            'avoid_ingredient_hits' => $row['avoid_ingredient_hits'] ?? [],
            'key_ingredients' => $row['key_ingredients'] ?? [],
            'why_this_product' => $why,
            'fit_explanation' => $explain,
        ];
    }
    $out['profiles'][$profile['id']] = [
        'profile' => $profile,
        'scored_count' => $model->lastScoredCount(),
        'returned' => count($items),
        'seconds' => round(microtime(true) - $t0, 1),
        'items' => $items,
    ];
    fwrite(STDERR, $profile['id'] . ' ok ' . count($items) . ' items, scored=' . $model->lastScoredCount() . ', ' . round(microtime(true) - $t0, 1) . "s\n");
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
