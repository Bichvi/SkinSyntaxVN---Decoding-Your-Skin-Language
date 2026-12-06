<?php
$isLoggedIn = (bool)($isLoggedIn ?? false);
$showPublicDiscovery = isset($showPublicDiscovery) ? (bool)$showPublicDiscovery : !$isLoggedIn;
$publicFilters = is_array($publicFilters ?? null) ? $publicFilters : [];
$publicProducts = is_array($publicProducts ?? null) ? $publicProducts : [];
$totalFiltered = (int)($totalFiltered ?? count($publicProducts));
$publicPage = (int)($publicPagination['page'] ?? 1);
$publicLastPage = (int)($publicPagination['lastPage'] ?? 1);
$publicSections = is_array($publicSections ?? null) ? $publicSections : [];
$profileSections = is_array($profileSections ?? null) ? $profileSections : [];
$brandOptions = is_array($brandOptions ?? null) ? $brandOptions : [];
$categoryOptions = is_array($categoryOptions ?? null) ? $categoryOptions : [];
$profile = is_array($recommendationProfile ?? null) ? $recommendationProfile : [];
$llamaRecommendation = is_array($llamaRecommendation ?? null) ? $llamaRecommendation : [];
$temporaryConsultation = is_array($temporaryConsultation ?? null) ? $temporaryConsultation : null;
$isTemporaryConsultation = $temporaryConsultation !== null || (($profile['profile_source'] ?? '') === 'temporary_checkin');
$mongoUnavailableMessage = trim((string)($mongoUnavailableMessage ?? ''));
$profileUnavailableMessage = trim((string)($profileUnavailableMessage ?? ''));
$skinProfilePromptMessage = trim((string)($skinProfilePromptMessage ?? ''));
$surveyUrl = trim((string)($surveyUrl ?? (BASE_URL . '/index.php?r=khaosat')));

$sortOptions = [
    'default' => 'Mặc định',
    'price_asc' => 'Giá tăng dần',
    'price_desc' => 'Giá giảm dần',
    'best_seller' => 'Bán chạy',
    'top_rated' => 'Đánh giá cao',
    'discount' => 'Giảm giá nhiều',
    'newest' => 'Mới nhất',
    'most_viewed' => 'Nhiều lượt xem',
];
$pricePresets = [
    ['key' => 'lt200', 'label' => 'Dưới 200k', 'min' => '0', 'max' => '199999'],
    ['key' => '200_500', 'label' => '200k - 500k', 'min' => '200000', 'max' => '499999'],
    ['key' => '500_1000', 'label' => '500k - 1tr', 'min' => '500000', 'max' => '999999'],
    ['key' => 'gt1000', 'label' => 'Trên 1tr', 'min' => '1000000', 'max' => ''],
];
$sections = [
    'best_seller' => ['title' => 'Sản phẩm bán chạy nhất', 'badge' => 'Bán chạy'],
    'top_rated' => ['title' => 'Sản phẩm được đánh giá cao', 'badge' => 'Đánh giá cao'],
    'discount' => ['title' => 'Sản phẩm đang giảm giá', 'badge' => 'Đang giảm giá'],
    'most_viewed' => ['title' => 'Sản phẩm được nhiều người quan tâm', 'badge' => 'Đang quan tâm'],
    'new' => ['title' => 'Sản phẩm mới', 'badge' => 'Mới lên kệ'],
];
$currentSort = trim((string)($publicFilters['sort'] ?? 'default'));
$hasActiveFilter = (!empty($publicFilters['keyword'])) || (!empty($publicFilters['gia_tu'])) || (!empty($publicFilters['gia_den'])) || (!empty($publicFilters['danh_muc'])) || (!empty($publicFilters['thuong_hieu'])) || (!empty($publicFilters['loai_da'])) || (!empty($publicFilters['danh_gia'])) || (!empty($publicFilters['giam_gia'])) || (!empty($publicFilters['con_hang'])) || ($currentSort !== '' && $currentSort !== 'default');
$queryWith = static function (array $extra) use ($publicFilters): string {
    $query = array_filter([
        'keyword' => trim((string)($publicFilters['keyword'] ?? '')),
        'danh_muc' => trim((string)($publicFilters['danh_muc'] ?? '')),
        'thuong_hieu' => trim((string)($publicFilters['thuong_hieu'] ?? '')),
        'gia_tu' => trim((string)($publicFilters['gia_tu'] ?? '')),
        'gia_den' => trim((string)($publicFilters['gia_den'] ?? '')),
        'loai_da' => trim((string)($publicFilters['loai_da'] ?? '')),
        'danh_gia' => trim((string)($publicFilters['danh_gia'] ?? '')),
        'giam_gia' => trim((string)($publicFilters['giam_gia'] ?? '')),
        'con_hang' => trim((string)($publicFilters['con_hang'] ?? '')),
        'sort' => trim((string)($publicFilters['sort'] ?? 'default')),
    ], static fn($value) => $value !== '');
    return http_build_query(array_merge($query, $extra));
};
$skinOptions = ['dau' => 'Da dầu', 'kho' => 'Da khô', 'nhay_cam' => 'Da nhạy cảm', 'mun' => 'Da mụn'];
$facets = is_array($facets ?? null) ? $facets : null; // null = chưa có facet (lỗi/chưa tính) -> dùng danh sách đầy đủ
$fCat = trim((string)($publicFilters['danh_muc'] ?? ''));
$fBrand = trim((string)($publicFilters['thuong_hieu'] ?? ''));
$fSkin = trim((string)($publicFilters['loai_da'] ?? ''));
$fPriceMin = trim((string)($publicFilters['gia_tu'] ?? ''));
$fPriceMax = trim((string)($publicFilters['gia_den'] ?? ''));
$fRating = trim((string)($publicFilters['danh_gia'] ?? '')) === '4' ? '4' : '';
$fSale = trim((string)($publicFilters['giam_gia'] ?? '')) === '1' ? '1' : '';
$fStock = trim((string)($publicFilters['con_hang'] ?? '')) === '1' ? '1' : '';
$catCounts = [];
$brandCounts = [];
if ($facets !== null) {
    foreach ((array)($facets['categories'] ?? []) as $fc) {
        $catCounts[(string)$fc['name']] = ($catCounts[(string)$fc['name']] ?? 0) + (int)$fc['count'];
    }
    foreach ((array)($facets['brands'] ?? []) as $fb) {
        $brandCounts[(string)$fb['name']] = (int)$fb['count'];
    }
}
$toggleOptions = [
    ['name' => 'giam_gia', 'value' => '1', 'label' => 'Đang giảm giá', 'facet' => 'on_sale', 'on' => $fSale === '1'],
    ['name' => 'con_hang', 'value' => '1', 'label' => 'Còn hàng', 'facet' => 'in_stock', 'on' => $fStock === '1'],
    ['name' => 'danh_gia', 'value' => '4', 'label' => 'Từ 4★', 'facet' => 'rating4', 'on' => $fRating === '4'],
];
// Link bỏ/đặt một số bộ lọc (không JS vẫn dùng được): giữ mọi tham số khác, bỏ tham số rỗng
$filterUrl = static function (array $override) use ($publicFilters): string {
    $query = ['r' => 'goiy'];
    foreach (['keyword', 'danh_muc', 'thuong_hieu', 'gia_tu', 'gia_den', 'loai_da', 'danh_gia', 'giam_gia', 'con_hang', 'sort'] as $key) {
        $query[$key] = trim((string)($publicFilters[$key] ?? ''));
    }
    $query = array_merge($query, $override);
    $query = array_filter($query, static fn($value) => $value !== '' && $value !== null && $value !== 'default');
    return BASE_URL . '/index.php?' . http_build_query($query);
};
$activeChips = [];
if ($fCat !== '') $activeChips[] = ['label' => 'Danh mục: ' . $fCat, 'set' => ['danh_muc' => '']];
if ($fBrand !== '') $activeChips[] = ['label' => 'Hãng: ' . $fBrand, 'set' => ['thuong_hieu' => '']];
if (isset($skinOptions[$fSkin])) $activeChips[] = ['label' => $skinOptions[$fSkin], 'set' => ['loai_da' => '']];
if ($fPriceMin !== '' || $fPriceMax !== '') {
    $priceLabel = 'Giá: ' . number_format((int)$fPriceMin, 0, ',', '.') . ($fPriceMax !== '' ? ' - ' . number_format((int)$fPriceMax, 0, ',', '.') : '+') . 'đ';
    foreach ($pricePresets as $preset) {
        if ($fPriceMin === (string)$preset['min'] && $fPriceMax === (string)$preset['max']) $priceLabel = $preset['label'];
    }
    $activeChips[] = ['label' => $priceLabel, 'set' => ['gia_tu' => '', 'gia_den' => '']];
}
if ($fSale === '1') $activeChips[] = ['label' => 'Đang giảm giá', 'set' => ['giam_gia' => '']];
if ($fStock === '1') $activeChips[] = ['label' => 'Còn hàng', 'set' => ['con_hang' => '']];
if ($fRating === '4') $activeChips[] = ['label' => 'Từ 4★', 'set' => ['danh_gia' => '']];
$clearAllSet = ['danh_muc' => '', 'thuong_hieu' => '', 'loai_da' => '', 'gia_tu' => '', 'gia_den' => '', 'giam_gia' => '', 'con_hang' => '', 'danh_gia' => ''];
$renderCard = static function (array $product, string $badgeLabel = '', string $cardVariant = 'default', bool $isAboveFold = false, bool $isLcp = false): void {
    include __DIR__ . '/partials/goiy_product_card.php';
};

/*
 * The current PHP controller still returns the legacy product list shape. The
 * normalizer below also accepts the newer am_routine/pm_routine envelope so
 * this view can evolve without assuming fields that the catalog does not have.
 */
$asList = static function ($value): array {
    if (is_array($value)) {
        return array_values(array_filter(array_map(static fn($item): string => trim((string)$item), $value), static fn(string $item): bool => $item !== ''));
    }
    if (is_string($value) && trim($value) !== '') {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\n\r]+/u', $value) ?: [])));
    }
    return [];
};
$normalizeProduct = static function (array $item) use ($asList): array {
    $id = trim((string)($item['id'] ?? $item['product_id'] ?? $item['ma_san_pham'] ?? ''));
    $name = trim((string)($item['name'] ?? $item['ten_san_pham'] ?? $item['title'] ?? ''));
    $ingredients = $asList($item['key_ingredients'] ?? $item['matched_ingredients'] ?? $item['thanh_phan_chinh'] ?? $item['thanh_phan'] ?? []);
    $matchedConcerns = $asList($item['matched_concerns'] ?? $item['concerns'] ?? []);
    $image = product_image_source($item);
    $price = (int)($item['price'] ?? $item['gia_ban'] ?? 0);
    $originalPrice = (int)($item['original_price'] ?? $item['gia_thi_truong'] ?? $item['market_price'] ?? 0);
    $scoreRaw = $item['match_score'] ?? $item['match_percent'] ?? $item['score'] ?? null;
    $score = is_numeric($scoreRaw) ? max(0, min(100, (float)$scoreRaw)) : null;
    return array_merge($item, [
        'id' => $id,
        'name' => $name !== '' ? $name : 'Sản phẩm SkinSyntax',
        'brand' => trim((string)($item['brand'] ?? $item['thuong_hieu'] ?? '')),
        'price' => $price,
        'original_price' => $originalPrice,
        'image' => $image,
        'match_score' => $score,
        'key_ingredients' => $ingredients,
        'matched_concerns' => $matchedConcerns,
        'avoid_flags' => $asList($item['avoid_flags'] ?? []),
        'detail_url' => trim((string)($item['detail_url'] ?? '')),
        'stock_status' => trim((string)($item['stock_status'] ?? '')),
        'reason' => trim((string)($item['why_this_product'] ?? $item['reason'] ?? $item['llm_explanation'] ?? '')),
    ]);
};
// Phân loại dùng chung với backend (SkincareProductClassifier) để view không tự đoán
// lại bằng một bộ regex khác: trước đây "Dung Dịch Acnes" (danh mục Toner) hay
// "Dưỡng Chất Pond's" (danh mục Serum) bị xếp vào "other" và biến mất khỏi routine.
$classifyProduct = static function (array $product): string {
    $step = trim((string)($product['routine_step'] ?? ''));
    return $step !== '' ? $step : SkincareProductClassifier::routineStep($product);
};
$isMakeupProduct = static fn(array $product): bool => SkincareProductClassifier::isNonFacial($product);
$stepNames = [
    'remover' => 'Tẩy trang',
    'cleanser' => 'Làm sạch',
    'toner' => 'Toner / cân bằng',
    'treatment' => 'Serum',
    'moisturizer' => 'Dưỡng ẩm / phục hồi',
    'sunscreen' => 'Chống nắng',
    'spot_treatment' => 'Kem đặc trị',
];
$rawConflicts = $llamaRecommendation['conflict_warnings'] ?? $llamaRecommendation['conflicts'] ?? [];
$conflictWarnings = [];
if (is_array($rawConflicts)) {
    foreach ($rawConflicts as $warning) {
        if (!is_array($warning)) continue;
        $pair = is_array($warning['pair'] ?? null) ? array_values(array_filter(array_map('strval', $warning['pair']))) : [];
        if (count($pair) >= 2) {
            $conflictWarnings[] = [
                'pair' => array_slice($pair, 0, 2),
                'resolution' => trim((string)($warning['resolution'] ?? '')),
            ];
        }
    }
}
$conflictMatchesProduct = static function (array $product, array $warning): bool {
    $haystack = mb_strtolower(implode(' ', [$product['id'] ?? '', $product['name'] ?? '']), 'UTF-8');
    foreach (($warning['pair'] ?? []) as $label) {
        $needle = mb_strtolower(trim((string)$label), 'UTF-8');
        if ($needle !== '' && mb_strpos($haystack, $needle) !== false) return true;
    }
    return false;
};
$buildSafety = static function (array $product, array $warnings) use ($conflictMatchesProduct): array {
    $flags = is_array($product['avoid_flags'] ?? null) ? $product['avoid_flags'] : [];
    $productWarnings = is_array($product['warnings'] ?? null) ? $product['warnings'] : [];
    $hasIngredients = !empty($product['key_ingredients']);
    $matchedWarnings = array_values(array_filter($warnings, static fn(array $warning): bool => $conflictMatchesProduct($product, $warning)));
    if ($flags || $productWarnings || $matchedWarnings) {
        $parts = array_merge($flags, $productWarnings);
        foreach ($matchedWarnings as $warning) {
            if (!empty($warning['resolution'])) $parts[] = $warning['resolution'];
        }
        return ['level' => 'warning', 'text' => implode(' ', array_slice(array_filter(array_map('strval', $parts)), 0, 2)) ?: 'Có dữ liệu cần xem lại trước khi dùng.'];
    }
    if (!$hasIngredients) {
        return ['level' => 'unknown', 'text' => 'Chưa đủ dữ liệu thành phần trong response để kết luận an toàn.'];
    }
    return ['level' => 'safe', 'text' => 'Đã kiểm tra: chưa ghi nhận cờ tránh trong dữ liệu thành phần trả về.'];
};
$isProductForStep = static function (array $product, string $category) use ($classifyProduct): bool {
    return $category !== '' && $classifyProduct($product) === $category;
};
$normalizeStep = static function (array $rawStep, string $session) use ($normalizeProduct, $classifyProduct, $stepNames, $buildSafety, $isMakeupProduct, $isProductForStep): array {
    $rawProduct = is_array($rawStep['recommended_product'] ?? null)
        ? $rawStep['recommended_product']
        : (isset($rawStep['id']) || isset($rawStep['product_id']) || isset($rawStep['ma_san_pham']) ? $rawStep : null);
    $product = is_array($rawProduct) ? $normalizeProduct($rawProduct) : null;
    if (is_array($product) && $isMakeupProduct($product)) $product = null;
    $category = trim((string)($rawStep['category'] ?? ($product['category'] ?? '')));
    if (!in_array($category, array_keys($stepNames), true)) $category = is_array($product) ? $classifyProduct($product) : 'other';
    $alternatives = [];
    foreach (($rawStep['alternatives'] ?? []) as $alternative) {
        if (is_array($alternative)) {
            $normalizedAlternative = $normalizeProduct($alternative);
            if (!$isMakeupProduct($normalizedAlternative) && $isProductForStep($normalizedAlternative, $category)) {
                $alternatives[] = $normalizedAlternative;
            }
        }
    }
    $stepOrder = (int)($rawStep['step_order'] ?? 0);
    return [
        'step_name' => trim((string)($rawStep['step_name'] ?? $stepNames[$category] ?? 'Sản phẩm phù hợp')) ?: ($stepNames[$category] ?? 'Sản phẩm phù hợp'),
        'step_order' => $stepOrder > 0 ? $stepOrder : 1,
        'category' => $category,
        'session' => $session,
        'recommended_product' => $product,
        'alternatives' => $alternatives,
        'why_this_product' => trim((string)($rawStep['why_this_product'] ?? (is_array($product) ? ($product['reason'] ?? '') : ''))),
        'safety' => $buildSafety(is_array($product) ? $product : [], []),
    ];
};
$sourceProducts = [];
foreach (($llamaRecommendation['products'] ?? []) as $product) {
    if (is_array($product)) $sourceProducts[] = $normalizeProduct($product);
}
foreach ($profileSections as $sectionProducts) {
    if (!is_array($sectionProducts)) continue;
    foreach ($sectionProducts as $product) {
        if (is_array($product)) $sourceProducts[] = $normalizeProduct($product);
    }
}
$uniqueProducts = [];
foreach ($sourceProducts as $product) {
    $key = $product['id'] !== '' ? $product['id'] : md5($product['name'] . '|' . $product['price']);
    if (!isset($uniqueProducts[$key])) $uniqueProducts[$key] = $product;
}
$sourceProducts = array_values($uniqueProducts);
$sourceProducts = array_values(array_filter($sourceProducts, static fn(array $product): bool => !$isMakeupProduct($product)));
$canonicalProfile = is_array($llamaRecommendation['profile_summary'] ?? null) ? $llamaRecommendation['profile_summary'] : [];
$profileConcerns = $asList($canonicalProfile['concerns'] ?? $profile['concerns'] ?? []);
$rawAm = is_array($llamaRecommendation['am_routine'] ?? null) ? $llamaRecommendation['am_routine'] : [];
$rawPm = is_array($llamaRecommendation['pm_routine'] ?? null) ? $llamaRecommendation['pm_routine'] : [];
$routineOrder = [
    'am' => ['cleanser', 'moisturizer', 'sunscreen'],
    'pm' => ['remover', 'cleanser', 'toner', 'treatment', 'moisturizer', 'spot_treatment'],
];
$needsSpotTreatment = static function (array $concerns): bool {
    foreach ($concerns as $concern) {
        $normalized = mb_strtolower((string)$concern, 'UTF-8');
        if (preg_match('/mụn|mun|acne|viêm|viem/u', $normalized)) return true;
    }
    return false;
};
$makeFallbackRoutine = static function (array $products, string $session, array $concerns = []) use ($classifyProduct, $stepNames, $buildSafety, $routineOrder, $needsSpotTreatment): array {
    $order = $routineOrder[$session] ?? $routineOrder['am'];
    $groups = array_fill_keys($order, []);
    foreach ($products as $product) {
        $category = $classifyProduct($product);
        if (isset($groups[$category])) $groups[$category][] = $product;
    }
    if (!$needsSpotTreatment($concerns)) {
        unset($groups['spot_treatment']);
    }
    $steps = [];
    $stepOrder = 1;
    foreach ($order as $category) {
        if (empty($groups[$category])) continue;
        $chosen = array_shift($groups[$category]);
        $steps[] = [
            'step_name' => $stepNames[$category],
            'step_order' => $stepOrder++,
            'category' => $category,
            'session' => $session,
            'recommended_product' => $chosen,
            'alternatives' => array_values($groups[$category]),
            'why_this_product' => $chosen['reason'] ?? '',
            'safety' => $buildSafety($chosen, []),
        ];
    }
    return $steps;
};
$shapeRoutine = static function (array $steps, string $session, array $concerns) use ($routineOrder, $needsSpotTreatment, $stepNames): array {
    $order = $routineOrder[$session] ?? $routineOrder['am'];
    $positions = array_flip($order);
    $allowSpotTreatment = $needsSpotTreatment($concerns);
    $filtered = [];
    $seenCategories = [];
    foreach ($steps as $step) {
        if (!is_array($step)) continue;
        $category = trim((string)($step['category'] ?? ''));
        if (!isset($positions[$category])) continue;
        if ($category === 'spot_treatment' && !$allowSpotTreatment) continue;
        if (isset($seenCategories[$category])) continue;
        $seenCategories[$category] = true;
        $step['session'] = $session;
        $step['step_name'] = $stepNames[$category] ?? trim((string)($step['step_name'] ?? 'Sản phẩm phù hợp'));
        $filtered[] = $step;
    }
    usort($filtered, static function (array $left, array $right) use ($positions): int {
        return ($positions[$left['category']] ?? PHP_INT_MAX) <=> ($positions[$right['category']] ?? PHP_INT_MAX);
    });
    foreach ($filtered as $index => &$step) {
        $step['step_order'] = $index + 1;
    }
    unset($step);
    return $filtered;
};
$hasAmEnvelope = array_key_exists('am_routine', $llamaRecommendation) && is_array($llamaRecommendation['am_routine']);
$hasPmEnvelope = array_key_exists('pm_routine', $llamaRecommendation) && is_array($llamaRecommendation['pm_routine']);
$amRoutine = $hasAmEnvelope
    ? $shapeRoutine(array_values(array_filter(array_map(static fn($step) => is_array($step) ? $normalizeStep($step, 'am') : [], $rawAm), static fn(array $step): bool => is_array($step['recommended_product'] ?? null))), 'am', $profileConcerns)
    : $makeFallbackRoutine($sourceProducts, 'am', $profileConcerns);
$pmRoutine = $hasPmEnvelope
    ? $shapeRoutine(array_values(array_filter(array_map(static fn($step) => is_array($step) ? $normalizeStep($step, 'pm') : [], $rawPm), static fn(array $step): bool => is_array($step['recommended_product'] ?? null))), 'pm', $profileConcerns)
    : $makeFallbackRoutine($sourceProducts, 'pm', $profileConcerns);
// Trả mảng mới thay vì foreach-by-ref trên [$amRoutine, $pmRoutine]: mảng tạm đó là bản sao,
// nên cảnh báo cặp hoạt chất xung đột trước đây không bao giờ được ghi lại vào routine.
$applyConflictSafety = static function (array $routine) use ($buildSafety, $conflictWarnings): array {
    foreach ($routine as $stepIndex => $step) {
        $product = is_array($step['recommended_product'] ?? null) ? $step['recommended_product'] : [];
        $routine[$stepIndex]['safety'] = $buildSafety($product, $conflictWarnings);
        $routine[$stepIndex]['step_order'] = (int)($step['step_order'] ?? 1);
    }
    return $routine;
};
$amRoutine = $applyConflictSafety($amRoutine);
$pmRoutine = $applyConflictSafety($pmRoutine);
// Với vấn đề da mà sản phẩm chưa nhắm trực tiếp, ghi rõ bước khác trong cùng buổi sẽ đảm nhận
// (fit_explanation.concerns[].handled_by) để hộp "Vì sao Syna chọn cho bạn" không gây hiểu nhầm là bị bỏ sót.
$annotateHandoff = static function (array $routine) use ($stepNames): array {
    if (!class_exists('RecommendationExplainer')) {
        return $routine;
    }
    $stepNameByCategory = [];
    foreach ($routine as $step) {
        $category = trim((string)($step['category'] ?? ''));
        if ($category !== '' && !isset($stepNameByCategory[$category])) {
            $stepNameByCategory[$category] = trim((string)($step['step_name'] ?? '')) ?: ($stepNames[$category] ?? '');
        }
    }
    $annotateProduct = static function ($product, string $ownCategory) use ($stepNameByCategory) {
        if (!is_array($product) || !is_array($product['fit_explanation']['concerns'] ?? null)) {
            return $product;
        }
        foreach ($product['fit_explanation']['concerns'] as $index => $concern) {
            if (!is_array($concern)) continue;
            $handledBy = '';
            if (($concern['matched'] ?? false) !== true) {
                foreach (RecommendationExplainer::stepsForConcern((string)($concern['id'] ?? '')) as $category) {
                    if ($category !== $ownCategory && ($stepNameByCategory[$category] ?? '') !== '') {
                        // "Dưỡng ẩm / phục hồi" -> "Dưỡng ẩm", giống nhãn của stepper.
                        $handledBy = trim(explode('/', $stepNameByCategory[$category])[0]);
                        break;
                    }
                }
            }
            $product['fit_explanation']['concerns'][$index]['handled_by'] = $handledBy;
        }
        return $product;
    };
    foreach ($routine as $stepIndex => $step) {
        $ownCategory = trim((string)($step['category'] ?? ''));
        if (is_array($step['recommended_product'] ?? null)) {
            $routine[$stepIndex]['recommended_product'] = $annotateProduct($step['recommended_product'], $ownCategory);
        }
        foreach (is_array($step['alternatives'] ?? null) ? $step['alternatives'] : [] as $altIndex => $alternative) {
            $routine[$stepIndex]['alternatives'][$altIndex] = $annotateProduct($alternative, $ownCategory);
        }
    }
    return $routine;
};
$amRoutine = $annotateHandoff($amRoutine);
$pmRoutine = $annotateHandoff($pmRoutine);
$allSelected = [];
$selectedById = [];
foreach ([$amRoutine, $pmRoutine] as $routine) {
    foreach ($routine as $step) {
        $product = is_array($step['recommended_product'] ?? null) ? $step['recommended_product'] : [];
        $id = trim((string)($product['id'] ?? ''));
        if ($id !== '' && !isset($selectedById[$id])) {
            $selectedById[$id] = true;
            $allSelected[] = $product;
        }
    }
}
$alternativeIds = [];
foreach ([$amRoutine, $pmRoutine] as $routine) {
    foreach ($routine as $step) {
        foreach ($step['alternatives'] ?? [] as $alternative) {
            $id = trim((string)($alternative['id'] ?? ''));
            if ($id !== '' && !isset($selectedById[$id])) $alternativeIds[$id] = true;
        }
    }
}
$alternativeCount = count($alternativeIds);
$candidateCount = max((int)($llamaRecommendation['candidate_count'] ?? 0), count($allSelected) + $alternativeCount);
$profileSkinType = trim((string)($canonicalProfile['skin_type'] ?? $profile['skin_type'] ?? ''));
$profileSkinLabel = $profileSkinType === '' ? '' : (preg_match('/^da(\s|$)/iu', $profileSkinType) ? $profileSkinType : 'Da ' . $profileSkinType);
$profileAvoid = $asList($canonicalProfile['avoided'] ?? $canonicalProfile['avoid_ingredients'] ?? $profile['avoid_ingredients'] ?? []);
$profileBudget = (int)($profile['budget'] ?? $canonicalProfile['budget'] ?? 0);
$profileName = trim((string)($profile['display_name'] ?? 'bạn')) ?: 'bạn';
$profileSummaryForUi = [
    'skin_type' => $profileSkinType,
    'concerns' => $profileConcerns,
    'avoid_ingredients' => $profileAvoid,
    'budget' => $profileBudget,
];
$headlineConcern = $profileConcerns ? implode(', ', array_slice($profileConcerns, 0, 2)) : '';
$profileHeadline = $headlineConcern !== ''
    ? 'Routine ưu tiên cho ' . $headlineConcern
    : ($profileSkinType !== '' ? 'Sản phẩm phù hợp với ' . $profileSkinType : 'Gợi ý được chọn từ hồ sơ của bạn');
$profileSubheadline = $profileAvoid
    ? 'Đã ưu tiên tránh: ' . implode(', ', array_slice($profileAvoid, 0, 3))
    : 'Dựa trên hồ sơ da và nhu cầu của bạn.';
$excludedCount = null;
foreach ([$llamaRecommendation['excluded_count'] ?? null, $llamaRecommendation['profile_summary']['excluded_count'] ?? null] as $count) {
    if (is_numeric($count)) { $excludedCount = max(0, (int)$count); break; }
}
$comboFromApi = is_array($llamaRecommendation['combo'] ?? null) ? $llamaRecommendation['combo'] : [];
$comboTotal = is_numeric($comboFromApi['total_price'] ?? null) ? (int)$comboFromApi['total_price'] : 0;
$comboOriginal = 0;
if ($comboTotal <= 0) {
    $comboTotal = array_sum(array_map(static fn(array $product): int => (int)($product['price'] ?? 0), $allSelected));
}
foreach ($allSelected as $product) $comboOriginal += (int)($product['original_price'] ?? 0);
$comboDiscount = is_numeric($comboFromApi['discount_percent'] ?? null) ? (float)$comboFromApi['discount_percent'] : ($comboOriginal > $comboTotal && $comboTotal > 0 ? (1 - $comboTotal / $comboOriginal) * 100 : 0);
$comboProductIds = $asList($comboFromApi['product_ids'] ?? []);
if (!$comboProductIds) $comboProductIds = array_values(array_filter(array_map(static fn(array $product): string => trim((string)($product['id'] ?? '')), $allSelected)));
$mapProductIndex = [];
$ingredientProductCounts = [];
foreach ($allSelected as $product) {
    $id = trim((string)($product['id'] ?? ''));
    if ($id === '') continue;
    $mapProductIndex[$id] = $product;
    foreach ($product['key_ingredients'] ?? [] as $ingredient) {
        $key = mb_strtolower(trim((string)$ingredient), 'UTF-8');
        if ($key !== '') $ingredientProductCounts[$key] = ($ingredientProductCounts[$key] ?? 0) + 1;
    }
}
$sharedIngredients = array_keys(array_filter($ingredientProductCounts, static fn(int $count): bool => $count > 1));
$hasIngredientMap = $sharedIngredients || $conflictWarnings;
$toPayloadProduct = static function (array $product): array {
    return [
        'id' => (string)($product['id'] ?? ''),
        'name' => (string)($product['name'] ?? ''),
        'price' => (int)($product['price'] ?? 0),
        'original_price' => (int)($product['original_price'] ?? 0),
        'image' => (string)($product['image'] ?? ''),
        'match_score' => $product['match_score'] ?? null,
        'key_ingredients' => array_values($product['key_ingredients'] ?? []),
        'detail_url' => (string)($product['detail_url'] ?? ''),
    ];
};
$toPayloadStep = static function (array $step) use ($toPayloadProduct): array {
    return [
        'step_name' => (string)($step['step_name'] ?? ''),
        'step_order' => (int)($step['step_order'] ?? 0),
        'category' => (string)($step['category'] ?? ''),
        'recommended_product' => is_array($step['recommended_product'] ?? null) ? $toPayloadProduct($step['recommended_product']) : null,
        'alternatives' => array_values(array_map(static fn(array $product): array => $toPayloadProduct($product), array_filter($step['alternatives'] ?? [], 'is_array'))),
    ];
};
$routinePayload = [
    'am' => array_values(array_map($toPayloadStep, $amRoutine)),
    'pm' => array_values(array_map($toPayloadStep, $pmRoutine)),
    'conflict_warnings' => $conflictWarnings,
    'map_products' => array_values(array_map($toPayloadProduct, $mapProductIndex)),
    'combo' => ['total_price' => $comboTotal, 'original_price' => $comboOriginal, 'discount_percent' => round(max(0, min(100, $comboDiscount)), 1), 'product_ids' => $comboProductIds],
    'combo_from_api' => is_numeric($comboFromApi['total_price'] ?? null) && (int)$comboFromApi['total_price'] > 0,
    'cart_url' => BASE_URL . '/index.php?r=them_gio_hang_ajax',
];
$routineJson = json_encode($routinePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}';
$recommendationOk = !empty($llamaRecommendation['ok']);
$hasRoutine = $recommendationOk && !empty($allSelected);
?>
<link rel="stylesheet" href="<?= h(BASE_URL . '/assets/css/goiy-recommendation.css?v=8') ?>">

<style>
  .consultation-state-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin: 0 0 18px;
    padding: 14px 16px;
    border: 1px solid #c9e4d2;
    border-radius: 16px;
    color: #174b32;
    background: #effaf2;
  }
  .consultation-state-banner div { display: grid; gap: 3px; }
  .consultation-state-banner span { color: #557263; font-size: .85rem; }
  .consultation-state-banner button {
    border: 0; border-radius: 999px; padding: 9px 14px; color: #fff;
    background: #155b3b; font-weight: 750; white-space: nowrap;
  }
  @media (max-width: 640px) {
    .consultation-state-banner { align-items: stretch; flex-direction: column; }
    .consultation-state-banner button { width: 100%; }
  }

  /* SkinSyntax Goiy (Catalog / Public Discovery) Styles */
  .goiy-page {
    background: #FAFAFA;
    border-radius: 16px;
    padding: 24px;
    border: 1px solid #E2EADF;
  }
  .goiy-hero {
    background: #183B2B;
    border-radius: 16px;
    color: #FFFFFF;
    padding: 36px 40px;
    border: 1px solid rgba(255, 255, 255, 0.08);
    box-shadow: 0 10px 30px rgba(24, 59, 43, 0.15);
  }
  .goiy-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border-radius: 6px;
    background: rgba(255, 255, 255, 0.15);
    color: #F1F5F9;
    padding: 5px 12px;
    font-size: 0.75rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
  }
  .goiy-hero h1,
  .goiy-hero-title {
    font-size: clamp(1.75rem, 3.2vw, 2.4rem);
    font-weight: 800;
    color: #FFFFFF;
    margin: 12px 0 10px;
    letter-spacing: -0.02em;
    line-height: 1.25;
  }
  .goiy-hero p,
  .goiy-hero-desc {
    color: #E2E8F0;
    font-size: 0.96rem;
    margin: 0;
    line-height: 1.65;
    max-width: 680px;
  }
  .goiy-hero-actions .btn {
    font-weight: 700;
    font-size: 0.88rem;
    padding: 9px 22px;
    transition: all 0.25s ease;
  }
  .goiy-hero-actions .btn-light {
    background: #FFFFFF;
    color: #183B2B;
    border: none;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.12);
  }
  .goiy-hero-actions .btn-light:hover {
    background: #F1F5F9;
    color: #0F172A;
    transform: translateY(-2px);
  }
  .goiy-hero-actions .btn-outline-light {
    border: 1.5px solid rgba(255, 255, 255, 0.85);
    color: #FFFFFF;
  }
  .goiy-hero-actions .btn-outline-light:hover {
    background: rgba(255, 255, 255, 0.15);
    color: #FFFFFF;
    border-color: #FFFFFF;
    transform: translateY(-2px);
  }
  .goiy-hero-card {
    background: rgba(255, 255, 255, 0.08);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    border: 1px solid rgba(255, 255, 255, 0.16);
    border-radius: 12px;
    padding: 24px;
  }
  .goiy-hero-card h3 {
    font-size: 1.2rem;
    line-height: 1.4;
    margin: 10px 0 0;
    color: #FFFFFF;
    font-weight: 700;
  }
  .goiy-filter {
    background: #FFFFFF;
    border: 1px solid #E2EADF;
    border-radius: 14px;
    padding: 22px 24px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02);
  }
  .goiy-filter-grid {
    display: grid;
    grid-template-columns: minmax(180px, 1.2fr) repeat(6, minmax(120px, 1fr)) auto auto;
    gap: 12px;
    align-items: end;
  }
  .goiy-filter label {
    color: #0F172A;
    font-weight: 700;
    font-size: 0.82rem;
    margin-bottom: 6px;
    display: block;
  }
  .goiy-filter .form-control,
  .goiy-filter .form-select {
    height: 42px;
    border-radius: 8px;
    border: 1px solid #D1D5DB;
    background: #FAFAFA;
    font-weight: 500;
    color: #0F172A;
    font-size: 0.88rem;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
  }
  .goiy-filter .form-control:focus,
  .goiy-filter .form-select:focus {
    border-color: #183B2B;
    box-shadow: 0 0 0 3px rgba(24, 59, 43, 0.12);
    background: #FFFFFF;
  }
  .goiy-filter .btn {
    height: 42px;
    border-radius: 8px;
    font-weight: 700;
    white-space: nowrap;
    font-size: 0.88rem;
    padding: 0 20px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }
  .goiy-filter .btn-brand {
    background: #183B2B;
    border-color: #183B2B;
    color: #FFFFFF;
  }
  .goiy-filter .btn-brand:hover {
    background: #122B20;
    border-color: #122B20;
    color: #FFFFFF;
  }
  .goiy-filter .btn-outline-secondary {
    border: 1px solid #D1D5DB;
    color: #475569;
    background: #FFFFFF;
  }
  .goiy-filter .btn-outline-secondary:hover {
    background: #F1F5F9;
    color: #0F172A;
    border-color: #94A3B8;
  }
  .price-pills {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-top: 14px;
  }
  .price-pill {
    font-size: 0.8rem;
    font-weight: 600;
    padding: 6px 14px;
    border-radius: 6px;
    border: 1px solid #E2EADF;
    background: #FAFAFA;
    color: #183B2B;
    text-decoration: none;
    transition: all 0.2s ease;
  }
  .price-pill:hover,
  .price-pill.active {
    background: #183B2B;
    color: #FFFFFF;
    border-color: #183B2B;
  }
  .price-pill.is-empty { opacity: .45; }
  .price-pill--toggle { cursor: pointer; margin: 0; display: inline-flex; align-items: center; }
  .price-pill--toggle:focus-within { outline: 2px solid #183B2B; outline-offset: 2px; }
  .goiy-pill-sep { width: 1px; height: 22px; background: #E2EADF; margin: 0 4px; }
  .goiy-chips { display: flex; flex-wrap: wrap; gap: 8px; }
  .goiy-chips:not(:empty) { margin-top: 12px; }
  .goiy-chip {
    font-size: 0.78rem; font-weight: 600; padding: 4px 10px; border-radius: 6px;
    background: #EBF2EE; color: #183B2B; border: 1px solid #C8DACF; text-decoration: none;
  }
  .goiy-chip:hover { background: #DCEAE2; color: #183B2B; }
  .goiy-chip--clear { background: #FFFFFF; color: #475569; border-color: #D1D5DB; }
  .goiy-survey-alert {
    background: #F8FAF8;
    border: 1px solid #C8DACF;
    border-radius: 12px;
    color: #0F172A;
    padding: 16px 22px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
  }
  .goiy-section {
    background: #FFFFFF;
    border: 1px solid #E2EADF;
    border-radius: 14px;
    padding: 22px 24px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02);
  }
  .goiy-section__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 20px;
  }
  .goiy-section__title {
    font-size: 1.35rem;
    font-weight: 800;
    color: #0F172A;
    margin: 0;
    letter-spacing: -0.01em;
  }
  .goiy-section__tools {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    justify-content: flex-end;
  }
  .goiy-section__more {
    border: 1px solid #E2EADF;
    border-radius: 8px;
    padding: 7px 16px;
    color: #0F172A;
    text-decoration: none;
    font-weight: 700;
    background: #F8FAF8;
    font-size: 0.82rem;
    transition: all 0.2s ease;
  }
  .goiy-section__more:hover {
    background: #183B2B;
    color: #FFFFFF;
    border-color: #183B2B;
  }
  .goiy-product-grid {
    display: grid !important;
    grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
    gap: 20px !important;
    align-items: stretch !important;
  }
  .goiy-product-grid .goiy-product-card {
    width: 100% !important;
    max-width: 100% !important;
    border: 1px solid #E2EADF !important;
    border-radius: 14px !important;
    background: #FFFFFF !important;
    overflow: hidden !important;
    display: flex !important;
    flex-direction: column !important;
    transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease !important;
  }
  .goiy-product-grid .goiy-product-card:hover {
    transform: translateY(-3px) !important;
    box-shadow: 0 12px 28px rgba(24, 59, 43, 0.08) !important;
    border-color: #84A98C !important;
  }
  .goiy-product-grid .flash-product__image {
    position: relative !important;
    display: block !important;
    width: 100% !important;
    aspect-ratio: 1 / 1 !important;
    background: #F8FAF8 !important;
    border-radius: 14px 14px 0 0 !important;
    overflow: hidden !important;
    padding: 10px !important;
  }
  .goiy-product-grid .flash-product__image img {
    width: 100% !important;
    height: 100% !important;
    object-fit: contain !important;
    display: block !important;
    transition: transform 0.3s ease !important;
  }
  .goiy-product-grid .goiy-product-card:hover .flash-product__image img {
    transform: scale(1.04) !important;
  }
  .goiy-empty {
    border: 1px dashed #C8DACF;
    border-radius: 10px;
    background: #FAFAFA;
    color: #64748B;
    padding: 32px 20px;
    text-align: center;
    font-weight: 600;
    font-size: 0.95rem;
  }
  @media (max-width: 1399px) {
    .goiy-filter-grid {
      grid-template-columns: repeat(4, minmax(0, 1fr));
    }
  }
  @media (max-width: 992px) {
    .goiy-product-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
      gap: 16px !important;
    }
    .goiy-hero {
      padding: 28px 24px;
    }
  }
  @media (max-width: 767px) {
    .goiy-page {
      padding: 14px;
      border-radius: 12px;
    }
    .goiy-hero {
      padding: 24px 18px;
      border-radius: 12px;
    }
    .goiy-filter-grid {
      grid-template-columns: 1fr;
      gap: 10px;
    }
    .goiy-product-grid {
      grid-template-columns: 1fr !important;
      gap: 14px !important;
    }
    .goiy-survey-alert,
    .goiy-section__head {
      align-items: stretch;
      flex-direction: column;
      gap: 12px;
    }
    .goiy-section__tools {
      justify-content: flex-start;
    }
  }
</style>

<div class="container my-4">
  <?php if ($showPublicDiscovery): ?>
    <div class="goiy-page">
      <section class="goiy-hero mb-4">
        <div class="row align-items-center g-4">
          <div class="col-lg-8">
            <span class="goiy-eyebrow"><i class="fa-solid fa-compass me-1"></i> Khám phá sản phẩm</span>
            <h1 class="goiy-hero-title">Khám phá sản phẩm phù hợp</h1>
            <p class="goiy-hero-desc">Muốn biết sản phẩm nào thực sự phù hợp với làn da của bạn? Đăng nhập hoặc thực hiện khảo sát da nhanh để nhận gợi ý cá nhân hóa.</p>
            <div class="goiy-hero-actions d-flex flex-wrap gap-2 mt-3">
              <?php if (!$isLoggedIn): ?>
                <a href="<?= h(BASE_URL . '/index.php?r=dangnhap') ?>" class="btn btn-light rounded-pill px-4 py-2 fw-bold text-dark d-inline-flex align-items-center" data-bs-toggle="modal" data-bs-target="#authModal" data-auth-tab="login" style="font-size: 0.88rem;">
                  <i class="fa-solid fa-arrow-right-to-bracket me-2"></i> Đăng nhập để nhận gợi ý
                </a>
              <?php endif; ?>
              <a class="btn btn-outline-light rounded-pill px-4 py-2 fw-bold d-inline-flex align-items-center" href="<?= h($surveyUrl) ?>" style="font-size: 0.88rem;">
                <i class="fa-solid fa-clipboard-question me-2"></i> Khảo sát da nhanh
              </a>
            </div>
          </div>
          <div class="col-lg-4">
            <div class="goiy-hero-card h-100 d-flex flex-column justify-content-center">
              <span class="goiy-eyebrow"><i class="fa-solid fa-fire me-1"></i> Xu hướng làm đẹp</span>
              <h3 class="mt-2 text-white fw-bold">Top sản phẩm bán chạy, đánh giá cao &amp; đang giảm giá</h3>
            </div>
          </div>
        </div>
      </section>

      <?php if ($skinProfilePromptMessage !== ''): ?>
        <div class="goiy-survey-alert mb-4">
          <div class="d-flex align-items-center gap-2">
            <i class="fa-solid fa-sparkles text-success fs-5"></i>
            <strong><?= h($skinProfilePromptMessage) ?></strong>
          </div>
          <a class="btn btn-brand" href="<?= h($surveyUrl) ?>">Khảo sát ngay</a>
        </div>
      <?php endif; ?>

      <form class="goiy-filter mb-4" id="goiyFilterForm" method="get" action="<?= h(BASE_URL . '/index.php') ?>"
            data-live-filter data-live-target="#goiyResults" data-live-also="#goiyCatField,#goiyBrandField,#goiySkinField,#goiyPricePills,#goiyChips">
        <input type="hidden" name="r" value="goiy">
        <div class="goiy-filter-grid">
          <div>
            <label class="form-label" for="goiy-keyword"><i class="fa-solid fa-magnifying-glass me-1"></i> Từ khóa</label>
            <input class="form-control" id="goiy-keyword" type="search" name="keyword" autocomplete="off" value="<?= h((string)($publicFilters['keyword'] ?? '')) ?>" placeholder="Serum B5, kem chống nắng...">
          </div>
          <div id="goiyCatField">
            <label class="form-label" for="goiy-category">Danh mục</label>
            <select class="form-select" id="goiy-category" name="danh_muc">
              <option value="">Tất cả danh mục</option>
              <?php $catSelFound = false; ?>
              <?php foreach ($categoryOptions as $cat): ?>
                <?php
                  $catName = (string)($cat['ten_danh_muc'] ?? $cat['danh_muc_day_du'] ?? '');
                  if ($catName === '') continue;
                  $catSel = $fCat === $catName;
                  $catSelFound = $catSelFound || $catSel;
                  $catCnt = (int)($catCounts[$catName] ?? 0);
                ?>
                <option value="<?= h($catName) ?>" <?= $catSel ? 'selected' : '' ?> <?= ($facets !== null && $catCnt === 0 && !$catSel) ? 'disabled' : '' ?>><?= h($catName . ($facets !== null ? ' (' . $catCnt . ')' : '')) ?></option>
              <?php endforeach; ?>
              <?php if ($fCat !== '' && !$catSelFound): ?>
                <option value="<?= h($fCat) ?>" selected><?= h($fCat) ?></option>
              <?php endif; ?>
            </select>
          </div>
          <div id="goiyBrandField">
            <label class="form-label" for="goiy-brand">Thương hiệu</label>
            <select class="form-select" id="goiy-brand" name="thuong_hieu">
              <option value="">Tất cả thương hiệu</option>
              <?php $brandSelFound = false; ?>
              <?php foreach ($brandOptions as $brand): ?>
                <?php
                  $brandName = (string)($brand['ten_thuong_hieu'] ?? $brand['thuong_hieu'] ?? '');
                  if ($brandName === '') continue;
                  $brandSel = $fBrand === $brandName;
                  $brandSelFound = $brandSelFound || $brandSel;
                  $brandCnt = (int)($brandCounts[$brandName] ?? 0);
                  // Có facet: chỉ hiện hãng còn sản phẩm (và hãng đang chọn)
                  if ($facets !== null && $brandCnt === 0 && !$brandSel) continue;
                ?>
                <option value="<?= h($brandName) ?>" <?= $brandSel ? 'selected' : '' ?>><?= h($brandName . ($facets !== null ? ' (' . $brandCnt . ')' : '')) ?></option>
              <?php endforeach; ?>
              <?php if ($fBrand !== '' && !$brandSelFound): ?>
                <option value="<?= h($fBrand) ?>" selected><?= h($fBrand) ?></option>
              <?php endif; ?>
            </select>
          </div>
          <div id="goiySkinField">
            <label class="form-label" for="goiy-skin">Loại da</label>
            <select class="form-select" id="goiy-skin" name="loai_da">
              <option value="">Tất cả loại da</option>
              <?php foreach ($skinOptions as $skinKey => $skinLabel): ?>
                <?php $skinCnt = (int)($facets['skin'][$skinKey] ?? 0); ?>
                <option value="<?= h($skinKey) ?>" <?= $fSkin === $skinKey ? 'selected' : '' ?> <?= ($facets !== null && $skinCnt === 0 && $fSkin !== $skinKey) ? 'disabled' : '' ?>><?= h($skinLabel . ($facets !== null ? ' (' . $skinCnt . ')' : '')) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="form-label" for="goiy-price-min">Giá từ (VNĐ)</label>
            <input class="form-control" id="goiy-price-min" type="number" min="0" step="10000" name="gia_tu" value="<?= h((string)($publicFilters['gia_tu'] ?? '')) ?>" placeholder="0">
          </div>
          <div>
            <label class="form-label" for="goiy-price-max">Giá đến (VNĐ)</label>
            <input class="form-control" id="goiy-price-max" type="number" min="0" step="10000" name="gia_den" value="<?= h((string)($publicFilters['gia_den'] ?? '')) ?>" placeholder="1.000.000">
          </div>
          <div>
            <label class="form-label" for="goiy-sort">Sắp xếp</label>
            <select class="form-select" id="goiy-sort" name="sort">
              <?php foreach ($sortOptions as $value => $label): ?>
                <option value="<?= h($value) ?>" <?= ($currentSort === $value ? 'selected' : '') ?>><?= h($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button class="btn btn-brand" type="submit"><i class="fa-solid fa-filter me-1"></i> Lọc</button>
          <a class="btn btn-outline-secondary" href="<?= h(BASE_URL . '/index.php?r=goiy') ?>">Xóa</a>
        </div>

        <div class="price-pills" id="goiyPricePills">
          <span class="small text-muted me-1 align-self-center fw-bold">Chọn nhanh mức giá:</span>
          <?php foreach ($pricePresets as $preset): ?>
            <?php
              $isActive = $fPriceMin === (string)$preset['min'] && $fPriceMax === (string)$preset['max'];
              $presetCnt = $facets !== null ? (int)($facets['price'][$preset['key']] ?? 0) : null;
              // Pill đang bật: bấm lại để bỏ lọc giá
              $presetSet = $isActive ? ['gia_tu' => '', 'gia_den' => ''] : ['gia_tu' => $preset['min'], 'gia_den' => $preset['max']];
            ?>
            <a class="price-pill <?= $isActive ? 'active' : '' ?> <?= ($presetCnt === 0 && !$isActive) ? 'is-empty' : '' ?>" href="<?= h($filterUrl($presetSet)) ?>" data-live-set="<?= h(json_encode($presetSet)) ?>" aria-pressed="<?= $isActive ? 'true' : 'false' ?>"><?= h($preset['label'] . ($presetCnt !== null ? ' (' . $presetCnt . ')' : '')) ?></a>
          <?php endforeach; ?>
          <span class="goiy-pill-sep" aria-hidden="true"></span>
          <?php foreach ($toggleOptions as $tg): ?>
            <?php $tgOn = $tg['on']; $tgCnt = $facets !== null ? (int)($facets[$tg['facet']] ?? 0) : null; ?>
            <label class="price-pill price-pill--toggle <?= $tgOn ? 'active' : '' ?> <?= ($tgCnt === 0 && !$tgOn) ? 'is-empty' : '' ?>" for="goiy-tg-<?= h($tg['name']) ?>">
              <input class="visually-hidden" type="checkbox" id="goiy-tg-<?= h($tg['name']) ?>" name="<?= h($tg['name']) ?>" value="<?= h($tg['value']) ?>" <?= $tgOn ? 'checked' : '' ?>>
              <?= h($tg['label'] . ($tgCnt !== null ? ' (' . $tgCnt . ')' : '')) ?>
            </label>
          <?php endforeach; ?>
        </div>

        <div class="goiy-chips" id="goiyChips">
          <?php if (!empty($activeChips)): ?>
            <?php foreach ($activeChips as $chip): ?>
              <a class="goiy-chip" href="<?= h($filterUrl($chip['set'])) ?>" data-live-set="<?= h(json_encode($chip['set'], JSON_UNESCAPED_UNICODE)) ?>" title="Bỏ lọc này"><?= h($chip['label']) ?> <i class="fa-solid fa-xmark" aria-hidden="true"></i><span class="visually-hidden">Bỏ lọc</span></a>
            <?php endforeach; ?>
            <a class="goiy-chip goiy-chip--clear" href="<?= h($filterUrl($clearAllSet)) ?>" data-live-set="<?= h(json_encode($clearAllSet)) ?>">Xóa tất cả</a>
          <?php endif; ?>
        </div>
      </form>

      <style>#goiyResults[aria-busy="true"], #goiyPricePills[aria-busy="true"] { opacity: .55; transition: opacity .15s; }</style>
      <div id="goiyResults" aria-live="polite">
      <?php if ($mongoUnavailableMessage !== ''): ?>
        <div class="goiy-empty mb-4"><?= h($mongoUnavailableMessage) ?></div>
      <?php endif; ?>

      <?php if ($hasActiveFilter): ?>
        <section class="goiy-section mb-4">
          <div class="goiy-section__head">
            <h2 class="goiy-section__title">
              <i class="fa-solid fa-list-check me-2 text-success"></i>Sản phẩm khớp bộ lọc (<?= number_format($totalFiltered) ?>)
            </h2>
            <div class="goiy-section__tools">
              <a class="goiy-section__more" href="<?= h(BASE_URL . '/index.php?r=goiy') ?>">Xóa bộ lọc</a>
            </div>
          </div>
          <?php if (empty($publicProducts)): ?>
            <div class="goiy-empty">Không tìm thấy sản phẩm nào phù hợp với bộ lọc hiện tại. Hãy thử chọn mức giá hoặc từ khóa khác.</div>
          <?php else: ?>
            <div class="goiy-product-grid">
              <?php foreach ($publicProducts as $pIdx => $product): ?>
                <?php $renderCard($product, 'LỌC KHỚP', 'default', $pIdx < 4, $pIdx === 0); ?>
              <?php endforeach; ?>
            </div>
            <?php if ($publicLastPage > 1): ?>
              <nav class="d-flex align-items-center gap-3 my-4" aria-label="Phân trang kết quả lọc">
                <?php if ($publicPage > 1): ?>
                  <a href="<?= h(BASE_URL . '/index.php?r=goiy&' . $queryWith(['page' => $publicPage - 1])) ?>#goiyResults" rel="prev">Trang trước</a>
                <?php endif; ?>
                <span>Trang <?= $publicPage ?> / <?= $publicLastPage ?></span>
                <?php if ($publicPage < $publicLastPage): ?>
                  <a href="<?= h(BASE_URL . '/index.php?r=goiy&' . $queryWith(['page' => $publicPage + 1])) ?>#goiyResults" rel="next">Trang sau</a>
                <?php endif; ?>
              </nav>
            <?php endif; ?>
          <?php endif; ?>
        </section>
      <?php else: ?>
        <?php $secIdx = 0; foreach ($sections as $key => $meta): ?>
          <?php $items = is_array($publicSections[$key] ?? null) ? $publicSections[$key] : []; ?>
          <section class="goiy-section mb-4">
            <div class="goiy-section__head">
              <h2 class="goiy-section__title"><?= h($meta['title']) ?></h2>
              <div class="goiy-section__tools">
                <a class="goiy-section__more" href="<?= h(BASE_URL . '/index.php?r=product_collection&type=' . rawurlencode($key) . '&' . $queryWith([])) ?>">Xem tất cả</a>
              </div>
            </div>
            <?php if (empty($items)): ?>
              <div class="goiy-empty">Chưa có sản phẩm phù hợp trong nhóm này.</div>
            <?php else: ?>
              <div class="goiy-product-grid">
                <?php foreach ($items as $itemIdx => $product): ?>
                  <?php $renderCard($product, $meta['badge'], 'default', $secIdx === 0 && $itemIdx < 4, $secIdx === 0 && $itemIdx === 0); ?>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>
        <?php $secIdx++; endforeach; ?>
      <?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <div class="recommendation-workspace" data-recommendation-root data-base-url="<?= h(BASE_URL) ?>" data-rotate-interval="180000" data-consultation-enabled="<?= ($isLoggedIn && $hasSurvey) ? '1' : '0' ?>" data-preference-url="<?= h(BASE_URL . '/index.php?r=consultation_preference') ?>">
      <header class="recommendation-hero">
        <div>
          <span class="recommendation-eyebrow"><i class="fa-solid fa-sparkles" aria-hidden="true"></i> Gợi ý cá nhân hóa</span>
          <h1><?= h($profileHeadline) ?></h1>
          <p class="recommendation-hero__description"><?= h($profileSubheadline) ?></p>
          <form class="recommendation-consult" id="aiConsultForm">
            <label for="aiConsultInput">Bạn muốn Syna giải thích thêm nhu cầu nào?</label>
            <input type="text" id="aiConsultInput" placeholder="Ví dụ: serum mờ thâm cho da dầu mụn" autocomplete="off">
            <button type="submit" id="aiConsultBtn"><i class="fa-solid fa-message" aria-hidden="true"></i> Hỏi Syna</button>
          </form>
        </div>
        <div class="recommendation-hero__facts" aria-label="Tóm tắt gợi ý">
          <div class="recommendation-fact"><strong><?= h($profileSkinType !== '' ? $profileSkinType : 'Chưa xác định') ?></strong><span>Loại da trong hồ sơ</span></div>
          <div class="recommendation-fact"><strong><?= h((string)count($allSelected)) ?> sản phẩm · <?= h((string)$alternativeCount) ?> lựa chọn khác</strong><span>Chọn từ <?= h(number_format($candidateCount, 0, ',', '.')) ?> sản phẩm phù hợp hồ sơ</span></div>
          <?php if ($profileBudget > 0): ?><div class="recommendation-fact"><strong><?= h(vnd($profileBudget)) ?></strong><span>Ngân sách tối đa mỗi sản phẩm</span></div><?php endif; ?>
        </div>
      </header>
      <?php if ($isTemporaryConsultation): ?>
        <section class="consultation-state-banner" role="status">
          <div><strong>Đây là phiên tư vấn tạm thời</strong><span>Check-in hôm nay chỉ dùng để tạo routine; hồ sơ da lâu dài chưa bị thay đổi.</span></div>
          <form method="post" action="<?= h(BASE_URL . '/index.php?r=luu_checkin_vao_hoso') ?>" onsubmit="return window.confirm('Lưu check-in này vào hồ sơ da lâu dài?');">
            <button type="submit">Lưu vào hồ sơ lâu dài</button>
          </form>
        </section>
      <?php endif; ?>

      <div class="recommendation-content">
        <main class="recommendation-main">
          <?php if (!$recommendationOk): ?>
            <div class="recommendation-message recommendation-message--error" role="alert"><strong>Chưa thể tải routine cá nhân hóa.</strong><br><?= h($profileUnavailableMessage !== '' ? $profileUnavailableMessage : ($llamaRecommendation['message'] ?? 'Bạn có thể thử lại sau hoặc cập nhật khảo sát da.')) ?></div>
          <?php elseif (!$hasRoutine): ?>
            <div class="recommendation-empty"><strong>Chưa đủ sản phẩm phù hợp để tạo routine.</strong><br>Bạn có thể cập nhật khảo sát da để nhận gợi ý phù hợp hơn.</div>
          <?php else: ?>
            <div class="recommendation-tabs" role="tablist" aria-label="Cách xem gợi ý">
              <button type="button" role="tab" data-view-tab="routine" aria-selected="true"><i class="fa-solid fa-route" aria-hidden="true"></i> Routine theo bước</button>
              <?php if ($hasIngredientMap): ?><button type="button" role="tab" data-view-tab="ingredients" aria-selected="false"><i class="fa-solid fa-diagram-project" aria-hidden="true"></i> Mối liên hệ hoạt chất</button><?php endif; ?>
            </div>
            <section class="recommendation-view" data-recommendation-view="routine">
              <div class="recommendation-day-switcher"><h2 data-session-heading>Routine buổi sáng</h2><div class="recommendation-rotation" data-rotation-control hidden><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> <span data-rotation-status>Gợi ý luân phiên sau 3:00</span> <button type="button" data-rotation-toggle>Tạm dừng</button></div><div class="recommendation-day-tabs" role="tablist" aria-label="Chọn buổi"><button type="button" role="tab" data-session-tab="am" aria-selected="true">Buổi sáng</button><button type="button" role="tab" data-session-tab="pm" aria-selected="false">Buổi tối</button></div></div>
              <div class="recommendation-routine-layout">
                <nav class="routine-stepper" aria-label="Thứ tự thoa sản phẩm">
                  <?php for ($layerIndex = 0; $layerIndex < count($stepNames); $layerIndex++): ?>
                    <button type="button" class="routine-stepper__item" data-layer-index="<?= h((string)$layerIndex) ?>" hidden>
                      <span class="routine-stepper__num"><?= h((string)($layerIndex + 1)) ?></span>
                      <span data-layer-label></span>
                    </button>
                  <?php endfor; ?>
                </nav>
                <div>
                  <div class="recommendation-timeline" data-session-panel="am">
                    <?php $session = 'am'; foreach ($amRoutine as $index => $step): $stepKey = 'am-' . (int)($step['step_order'] ?? ($index + 1)); include __DIR__ . '/partials/recommendation_step_card.php'; endforeach; unset($session); ?>
                    <?php if (!$amRoutine): ?><div class="recommendation-timeline__empty">Chưa có gợi ý cho buổi sáng.</div><?php endif; ?>
                  </div>
                  <div class="recommendation-timeline" data-session-panel="pm" hidden>
                    <?php $session = 'pm'; foreach ($pmRoutine as $index => $step): $stepKey = 'pm-' . (int)($step['step_order'] ?? ($index + 1)); include __DIR__ . '/partials/recommendation_step_card.php'; endforeach; unset($session); ?>
                    <?php if (!$pmRoutine): ?><div class="recommendation-timeline__empty">Chưa có gợi ý cho buổi tối.</div><?php endif; ?>
                  </div>
                  <div class="recommendation-filter-empty" data-filter-empty hidden>Không có bước nào khớp vấn đề da đang chọn.</div>
                </div>
              </div>
            </section>
            <?php if ($hasIngredientMap): ?>
              <section class="recommendation-view" data-recommendation-view="ingredients" hidden>
                <div class="recommendation-map-card__heading"><span class="recommendation-overline">THÀNH PHẦN ĐÁNG CHÚ Ý</span><h2>Những mối liên hệ cần biết</h2><p class="recommendation-map-card__hint">Các mối liên hệ và lưu ý giữa các thành phần.</p></div>
                <div class="ingredient-map" data-ingredient-map><svg class="ingredient-map__svg" data-ingredient-lines aria-hidden="true"></svg><div class="ingredient-map__nodes" data-ingredient-nodes></div><div class="ingredient-map__mobile-list" data-ingredient-mobile-list></div></div>
                <div class="ingredient-map__legend"><span><i></i> Hoạt chất chung</span><span><i class="is-conflict"></i> Cặp cần lưu ý</span></div>
              </section>
            <?php endif; ?>
            <?php if (!empty($llamaRecommendation['safety_notes'])): ?><div class="recommendation-safety-notes"><strong><i class="fa-solid fa-shield-check" aria-hidden="true"></i> Lưu ý an toàn</strong><br><?= nl2br(h((string)$llamaRecommendation['safety_notes'])) ?></div><?php endif; ?>
          <?php endif; ?>
        </main>
        <aside class="recommendation-aside">
          <section class="skin-identity-card">
            <div class="skin-identity-card__top"><div><span class="recommendation-overline">HỒ SƠ DA</span><h2><?= h($profileSkinType !== '' ? $profileSkinLabel : 'Hồ sơ da') ?></h2><p class="skin-identity-card__name"><?= h($profileName) ?></p></div><span class="skin-identity-card__badge" aria-hidden="true"><i class="fa-solid fa-droplet"></i></span></div>
            <div class="skin-identity-card__badges"><?php if ($profileSkinType !== ''): ?><span class="profile-chip"><?= h($profileSkinLabel) ?></span><?php endif; ?><?php if (!empty($profile['sensitivity'] ?? '')): ?><span class="profile-chip">Nhạy cảm <?= h((string)$profile['sensitivity']) ?></span><?php endif; ?></div>
            <?php if ($profileConcerns): ?><span class="skin-identity-card__section-label">Vấn đề da — chạm để lọc</span><div class="skin-identity-card__concerns"><?php foreach ($profileConcerns as $concern): ?><button type="button" class="profile-chip" data-concern-filter="<?= h($concern) ?>"><?= h($concern) ?></button><?php endforeach; ?></div><?php endif; ?>
            <?php if ($profileAvoid): ?><div class="skin-identity-card__avoid"><strong><i class="fa-solid fa-filter-circle-xmark" aria-hidden="true"></i> Thành phần đang loại trừ</strong><?= h(implode(', ', $profileAvoid)) ?><?php if ($excludedCount !== null): ?> · <?= h(number_format($excludedCount)) ?> sản phẩm đã loại bỏ<?php endif; ?></div><?php endif; ?>
            <div class="skin-identity-card__meta"><?php if ($profileBudget > 0): ?><div>Ngân sách mỗi sản phẩm <strong><?= h(vnd($profileBudget)) ?></strong></div><?php endif; ?></div>
            <a class="skin-identity-card__survey" href="<?= h($surveyUrl) ?>">Cập nhật khảo sát da <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i></a>
          </section>
        </aside>
      </div>
      <div class="recommendation-toast" data-rotation-toast role="status" aria-live="polite" hidden><span data-rotation-toast-text></span><button type="button" data-rotation-undo>Hoàn tác</button></div>
      <?php if ($hasRoutine && $comboTotal > 0): ?><div class="recommendation-combo-feedback" data-combo-feedback aria-live="polite"></div><div class="recommendation-combo-bar"><div><div class="recommendation-combo-bar__title">Thêm toàn bộ chu trình vào giỏ</div><div class="recommendation-combo-bar__meta" data-combo-meta><?= h($comboFromApi ? 'Theo giá combo hiện tại' : count($allSelected) . ' sản phẩm đang chọn · đổi lựa chọn ở từng bước để cập nhật') ?></div></div><div class="recommendation-combo-bar__price"><strong data-combo-total><?= h(vnd($comboTotal)) ?></strong><?php if ($comboOriginal > $comboTotal): ?><del data-combo-original><?= h(vnd($comboOriginal)) ?></del><?php endif; ?><?php if ($comboDiscount > 0): ?><span class="recommendation-combo-bar__discount" data-combo-discount>-<?= h((string)round($comboDiscount)) ?>%</span><?php endif; ?></div><button type="button" data-add-combo><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Thêm vào giỏ</button></div><?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($hasRoutine && current_role() === 'khach_hang'): ?>
  <div class="container">
    <?php
    $feedbackFeature = 'recommendation';
    $feedbackPrompt = 'Bạn thấy gợi ý routine vừa rồi thế nào?';
    require __DIR__ . '/partials/feature_feedback.php';
    ?>
  </div>
<?php endif; ?>
<script type="application/json" id="recommendation-page-data"><?= $routineJson ?></script>
<script src="<?= h(BASE_URL . '/assets/js/goiy-recommendation.js?v=10') ?>" defer></script>
