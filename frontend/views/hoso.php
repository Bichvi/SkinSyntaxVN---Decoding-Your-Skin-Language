<?php
$account = $account ?? [];
$orders = $orders ?? [];
$pendingReviewTab = $pendingReviewTab ?? false;
$cartItems = $cartItems ?? [];
$skinProfile = $skinProfile ?? [];
$loaiDaOptions = $loaiDaOptions ?? [];
$khachHang = $khachHang ?? [];
$latestQuickSkinUpdate = $latestQuickSkinUpdate ?? null;
$quickSkinHistory = $quickSkinHistory ?? [];
$skinProfiles = is_array($skinProfiles ?? null) ? $skinProfiles : [];
$selectedSkinProfileId = trim((string)($selectedSkinProfileId ?? ($skinProfile['profile_id'] ?? '')));
$customerVouchers = $customerVouchers ?? [];
$passwordResetSuccess = get_flash('password_reset_success');
$passwordResetError = get_flash('password_reset_error');
$skinBaseProfile = is_array($skinProfile['base_profile'] ?? null) ? $skinProfile['base_profile'] : [];
$skinCurrentState = is_array($skinProfile['current_state'] ?? null) ? $skinProfile['current_state'] : [];

$vanDeDaSaved = [];
if (!empty($skinProfile['van_de_da'])) {
  $vanDeDaSaved = array_map('trim', explode(',', (string)$skinProfile['van_de_da']));
}

$splitProfileValues = static function (?string $raw, array $excludePrefixes = []): array {
  $text = trim((string)($raw ?? ''));
  if ($text === '') {
    return [];
  }

  $parts = preg_split('/\s*[,|]\s*/u', $text) ?: [];
  $values = [];
  foreach ($parts as $part) {
    $value = trim((string)$part);
    if ($value === '') {
      continue;
    }

    $skip = false;
    foreach ($excludePrefixes as $prefix) {
      if (mb_stripos($value, $prefix) === 0) {
        $skip = true;
        break;
      }
    }

    if (!$skip) {
      $values[] = $value;
    }
  }

  return array_values(array_unique($values));
};

$parseConcernsForHoso = static function (?string $rawText) use ($splitProfileValues): array {
    $text = trim((string)($rawText ?? ''));
    if ($text === '') {
        return [];
    }

    $knownLabels = [
        'Da khô căng, bong tróc',
        'Mụn viêm (sưng đỏ, có mủ)',
        'Mụn ẩn, mụn đầu đen, sợi bã nhờn',
        'Thâm mụn, tàn nhang, sạm da',
        'Lão hóa, nếp nhăn, da chảy xệ',
        'Lỗ chân lông to'
    ];

    $foundConcerns = [];
    $remaining = $text;

    foreach ($knownLabels as $label) {
        if (mb_stripos($remaining, $label) !== false) {
            $foundConcerns[] = $label;
            $remaining = str_ireplace($label, '', $remaining);
        }
    }

    $canonicalIdMap = [
        'dry_flaky' => 'Da khô căng, bong tróc',
        'inflammatory_acne' => 'Mụn viêm (sưng đỏ, có mủ)',
        'comedonal_acne' => 'Mụn ẩn, mụn đầu đen, sợi bã nhờn',
        'large_pores' => 'Lỗ chân lông to',
        'hyperpigmentation' => 'Thâm mụn, tàn nhang, sạm da',
        'aging' => 'Lão hóa, nếp nhăn, da chảy xệ',
    ];

    $leftoverParts = preg_split('/\s*[,|]\s*/u', $remaining) ?: [];
    foreach ($leftoverParts as $part) {
        $p = trim($part);
        if ($p === '') continue;
        if (isset($canonicalIdMap[strtolower($p)])) {
            $foundConcerns[] = $canonicalIdMap[strtolower($p)];
        } else {
            if (mb_stripos($text, 'Da khô căng') !== false && (mb_stripos($p, 'da khô căng') !== false || mb_stripos($p, 'bong tróc') !== false)) {
                continue;
            }
            $foundConcerns[] = $p;
        }
    }

    return array_values(array_unique($foundConcerns));
};

$parsePrioritiesForHoso = static function (?string $rawText): array {
    $text = trim((string)($rawText ?? ''));
    $textures = [];
    $ingredients = [];

    if ($text === '') {
        return ['textures' => [], 'ingredients' => []];
    }

    $parts = explode('|', $text);
    foreach ($parts as $part) {
        $p = trim($part);
        if (mb_stripos($p, 'Kết cấu:') === 0) {
            $sub = trim(mb_substr($p, mb_strlen('Kết cấu:')));
            if ($sub !== '') {
                $textures = array_map('trim', explode(',', $sub));
            }
        } elseif (mb_stripos($p, 'Hoạt chất:') === 0) {
            $sub = trim(mb_substr($p, mb_strlen('Hoạt chất:')));
            if ($sub !== '') {
                $ingredients = array_map('trim', explode(',', $sub));
            }
        } else {
            if (mb_stripos($p, 'Kết cấu') === false && mb_stripos($p, 'Hoạt chất') === false) {
                $ingredients[] = $p;
            }
        }
    }

    return [
        'textures' => array_values(array_unique(array_filter($textures))),
        'ingredients' => array_values(array_unique(array_filter($ingredients))),
    ];
};

$splitSpecialStates = static function (?string $raw): array {
    $text = trim((string)($raw ?? ''));
    if ($text === '') return [];
    $parts = explode('|', $text);
    $clean = [];
    foreach ($parts as $part) {
        $p = trim($part);
        if ($p === '') continue;
        if (mb_stripos($p, 'loaida:') === 0
            || mb_stripos($p, 'khảo sát') !== false
            || mb_stripos($p, 'xuất xứ') !== false
            || mb_stripos($p, 'thương hiệu') !== false) {
            continue;
        }
        $clean[] = $p;
    }
    return array_values(array_unique($clean));
};

$renderTagList = static function (array $items, string $emptyText = 'Chưa có dữ liệu'): string {
  if (empty($items)) {
    return '<span class="text-muted">' . h($emptyText) . '</span>';
  }

  $html = [];
  foreach ($items as $item) {
    $html[] = '<span class="badge rounded-pill text-bg-light border me-2 mb-2 px-3 py-2">' . h((string)$item) . '</span>';
  }

  return implode('', $html);
};

$surveySkinIssues = $parseConcernsForHoso(!empty($skinProfile['van_de_da']) ? (string)$skinProfile['van_de_da'] : (string)($khachHang['van_de_da'] ?? ''));
$surveySpecialStates = $splitSpecialStates((string)($skinBaseProfile['tinh_trang_dac_biet'] ?? ($khachHang['tinh_trang_dac_biet'] ?? '')));

$prioritiesParsed = $parsePrioritiesForHoso((string)($skinBaseProfile['tieu_chi_uu_tien'] ?? ($khachHang['tieu_chi_uu_tien'] ?? '')));
$surveyTextures = $prioritiesParsed['textures'];
$surveyIngredients = $prioritiesParsed['ingredients'];

$surveyAvoidIngredients = $splitProfileValues((string)($skinBaseProfile['thanh_phan_tranh'] ?? ($khachHang['thanh_phan_tranh'] ?? '')));
$surveyPreferredCountries = $splitProfileValues((string)($skinBaseProfile['kinh_nghiem_skincare'] ?? ($khachHang['kinh_nghiem_skincare'] ?? '')));
$surveyPreferredBrands = $splitProfileValues((string)($skinBaseProfile['so_buoc_skincare'] ?? ($khachHang['so_buoc_skincare'] ?? '')));

$currentBudgetValue = (int)($skinCurrentState['ngan_sach'] ?? ($skinProfile['ngan_sach'] ?? 0));
$formattedBudget = $currentBudgetValue > 0
  ? number_format($currentBudgetValue, 0, ',', '.') . 'đ'
  : 'Chưa có dữ liệu';

$completedOrderSpend = max(0, (int)($completedOrderSpend ?? 0));
$completedOrderCount = max(0, (int)($completedOrderCount ?? 0));
$xuBalance = max(0, (int)($xuBalance ?? 0));
$vipSpendThreshold = $tierVoucherRules['vip']['spend'] ?? 2000000;
$vipOrderThreshold = $tierVoucherRules['vip']['orders'] ?? 3;
$diamondSpendThreshold = $tierVoucherRules['diamond']['spend'] ?? 10000000;
$diamondOrderThreshold = $tierVoucherRules['diamond']['orders'] ?? 10;
$displayTier = 'Thường';
$nextTierLabel = 'VIP';
$targetSpend = $vipSpendThreshold;
$targetOrders = $vipOrderThreshold;

if ($completedOrderSpend >= $diamondSpendThreshold && $completedOrderCount >= $diamondOrderThreshold) {
  $displayTier = 'Kim Cương';
  $nextTierLabel = '';
  $targetSpend = $diamondSpendThreshold;
  $targetOrders = $diamondOrderThreshold;
} elseif ($completedOrderSpend >= $vipSpendThreshold && $completedOrderCount >= $vipOrderThreshold) {
  $displayTier = 'VIP';
  $nextTierLabel = 'Kim Cương';
  $targetSpend = $diamondSpendThreshold;
  $targetOrders = $diamondOrderThreshold;
}

$spendRemaining = max(0, $targetSpend - $completedOrderSpend);
$ordersRemaining = max(0, $targetOrders - $completedOrderCount);
$loyaltyProgressPercent = min(
  ($completedOrderSpend / max(1, $targetSpend)) * 100,
  ($completedOrderCount / max(1, $targetOrders)) * 100
);
$loyaltyProgressLabel = number_format($completedOrderSpend, 0, ',', '.') . 'đ / ' . number_format($targetSpend, 0, ',', '.') . 'đ';
if ($nextTierLabel === '') {
  $loyaltyProgressHint = 'Bạn đã đạt hạng thành viên cao nhất hiện tại.';
} elseif ($ordersRemaining === 0) {
  $loyaltyProgressHint = 'Đã đủ số đơn. Còn ' . number_format($spendRemaining, 0, ',', '.') . 'đ chi tiêu hoàn thành để lên ' . $nextTierLabel . '.';
} elseif ($spendRemaining === 0) {
  $loyaltyProgressHint = 'Đã đủ chi tiêu. Còn ' . number_format($ordersRemaining, 0, ',', '.') . ' đơn hoàn thành để lên ' . $nextTierLabel . '.';
} else {
  $loyaltyProgressHint = 'Còn ' . number_format($spendRemaining, 0, ',', '.') . 'đ chi tiêu và ' . number_format($ordersRemaining, 0, ',', '.') . ' đơn hoàn thành để lên ' . $nextTierLabel . '.';
}
$loyaltyHint = 'Hạng được xét bằng chi tiêu và số đơn hoàn thành, không dùng điểm.';

$loyaltyProgressPercent = max(0, min(100, (float)$loyaltyProgressPercent));

$shippingAddresses = [];
foreach ((array)($khachHang['shipping_addresses'] ?? []) as $shippingAddress) {
  $shippingAddresses[] = is_array($shippingAddress) ? $shippingAddress : (array)$shippingAddress;
}
$legacyAddress = trim((string)($khachHang['dia_chi'] ?? ''));
if (empty($shippingAddresses) && $legacyAddress !== '') {
  $shippingAddresses[] = [
    'id' => 'legacy-default',
    'receiver_name' => (string)($khachHang['ho_ten'] ?? $account['ho_ten'] ?? ''),
    'phone' => (string)($khachHang['so_dien_thoai'] ?? ''),
    'street' => $legacyAddress,
    'ward' => '',
    'province' => '',
    'address_type' => 'home',
    'is_default' => true,
  ];
}

$ngayThamGia = $account['ngay_tao'] ?? null;
$membershipDurationHint = 'Mốc thời gian hệ thống bắt đầu ghi nhận tài khoản của bạn.';
if (!empty($ngayThamGia)) {
  $joinedTimestamp = strtotime((string)$ngayThamGia);
  if ($joinedTimestamp !== false) {
    $daysSinceJoined = max(0, (int)floor((time() - $joinedTimestamp) / 86400));
    if ($daysSinceJoined === 0) {
      $membershipDurationHint = 'Bạn vừa tham gia SkinSyntax hôm nay.';
    } elseif ($daysSinceJoined === 1) {
      $membershipDurationHint = 'Bạn đã đồng hành cùng SkinSyntax được 1 ngày.';
    } else {
      $membershipDurationHint = 'Bạn đã đồng hành cùng SkinSyntax được ' . number_format($daysSinceJoined, 0, ',', '.') . ' ngày.';
    }
  }
}

// $orders chỉ là trang đơn đang xem (10 đơn); tổng số đơn/đánh giá do controller đếm trên toàn bộ.
$orderTab = $orderTab ?? 'all';
$orderQuery = $orderQuery ?? '';
$orderCounts = $orderCounts ?? OrderTabs::counts($orders);
$orderPage = $orderPage ?? ['page' => 1, 'pages' => 1, 'matched' => count($orders)];
$orderCount = (int)($orderCounts['all'] ?? count($orders));
$reviewSentCount = (int)($reviewSentCount ?? 0);

$accountVerificationLabel = !empty($account['email']) ? 'Đã xác thực' : 'Chưa xác thực';
$accountVerificationHint = !empty($account['email'])
  ? 'Email đăng nhập đã được ghi nhận trong hệ thống.'
  : 'Tài khoản chưa có đủ thông tin xác thực email.';
$socialLinks = is_array($socialLinks ?? null) ? $socialLinks : ['google' => false, 'facebook' => false];
$accountSecurityToken = (string)($accountSecurityToken ?? '');
$phoneOtpConfigured = !empty($phoneOtpConfigured);
$verifiedPhone = trim((string)($khachHang['phone_e164'] ?? ''));
$phoneVerified = !empty($khachHang['phone_verified_at'])
  && preg_match('/^\+84[35789][0-9]{8}$/D', $verifiedPhone) === 1;
$currentPhone = $phoneVerified ? '0' . substr($verifiedPhone, 3) : trim((string)($khachHang['so_dien_thoai'] ?? ''));
$maskedPhone = $currentPhone !== ''
  ? (strlen($currentPhone) >= 7 ? substr($currentPhone, 0, 4) . '***' . substr($currentPhone, -3) : $currentPhone)
  : 'Chưa cập nhật';
?>

<link rel="stylesheet" href="<?= h(BASE_URL . '/assets/css/account-hub.css?v=' . (filemtime(dirname(__DIR__) . '/public/assets/css/account-hub.css') ?: '1')) ?>">
<style>
  .loyalty-progress-card {
    margin-top: 14px;
    padding: 16px;
    border-radius: 12px;
    background: #FFFFFF;
    border: 1px solid var(--border);
  }

  .loyalty-metrics {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
    margin-top: 14px;
  }

  .loyalty-metric {
    padding: 10px 12px;
    border-radius: 10px;
    background: #F3F7F4;
  }

  .loyalty-metric span {
    display: block;
    color: #52675D;
    font-size: 0.76rem;
  }

  .loyalty-metric strong {
    display: block;
    margin-top: 2px;
    color: #183B2B;
    font-size: 0.98rem;
    font-variant-numeric: tabular-nums;
  }

  .address-book-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 18px;
  }

  .address-book-list {
    display: grid;
    gap: 12px;
  }

  .address-card {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 18px;
    padding: 18px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: #FFFFFF;
  }

  .address-card__person {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 7px;
    color: #183B2B;
  }

  .address-card__person span {
    color: #64748B;
    font-weight: 400;
  }

  .address-card__text {
    margin: 0;
    color: #475569;
    line-height: 1.55;
  }

  .address-card__meta {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    flex-wrap: wrap;
  }

  .address-badge {
    display: inline-flex;
    align-items: center;
    min-height: 26px;
    padding: 0 9px;
    border: 1px solid #BCD3C4;
    border-radius: 999px;
    color: #24633F;
    background: #F3F8F5;
    font-size: 0.74rem;
    font-weight: 600;
  }

  .address-empty {
    padding: 34px 22px;
    border: 1px dashed #B9C9BF;
    border-radius: 14px;
    text-align: center;
    color: #52675D;
    background: #F8FAF9;
  }

  .address-type-options {
    display: flex;
    gap: 10px;
  }

  .address-type-options input {
    position: absolute;
    opacity: 0;
    pointer-events: none;
  }

  .address-type-options label {
    min-width: 112px;
    padding: 9px 16px;
    border: 1px solid #D7DFDA;
    border-radius: 999px;
    text-align: center;
    cursor: pointer;
  }

  .address-type-options input:checked + label {
    border-color: #2E7651;
    color: #FFFFFF;
    background: #2E7651;
  }

  .address-type-options input:focus-visible + label {
    outline: 3px solid rgba(46, 118, 81, 0.24);
    outline-offset: 2px;
  }

  .address-modal-note {
    color: #B54708;
    font-size: 0.82rem;
  }

  .loyalty-progress-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 8px;
  }

  .loyalty-progress-title {
    font-size: 0.82rem;
    font-weight: 600;
    color: #0F172A;
    letter-spacing: 0.01em;
  }

  .loyalty-progress-target {
    font-size: 0.78rem;
    font-weight: 600;
    color: #183B2B;
    background: #EBF2EE;
    border-radius: 4px;
    padding: 4px 10px;
    border: 1px solid #C8DACF;
  }

  .loyalty-tier-row {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 4px;
  }

  .profile-overview-grid {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 16px;
    align-items: stretch;
  }

  .profile-overview-grid__wide {
    grid-column: span 1;
  }

  .profile-overview-grid__membership {
    grid-column: span 3;
  }

  .profile-overview-grid__compact {
    grid-column: span 1;
  }

  .profile-overview-grid .profile-stat {
    height: 100%;
    min-height: 100%;
    padding: 16px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    border-radius: 12px;
    border: 1px solid var(--border);
    background: #FFFFFF;
  }

  .profile-overview-grid > div {
    min-width: 0;
    display: flex;
  }

  .profile-overview-grid .profile-stat .value {
    word-break: break-word;
    font-variant-numeric: tabular-nums;
  }

  .profile-overview-grid__compact .profile-stat {
    display: grid;
    grid-template-rows: minmax(0, 1fr) auto minmax(0, 1fr);
    gap: 12px;
    width: 100%;
  }

  .profile-overview-grid__compact .label { align-self: start; }
  .profile-overview-grid__compact .profile-stat-note { align-self: end; }
  .profile-overview-grid__compact .profile-stat .value {
    margin: 0;
    text-align: center;
    font-size: 1.65rem;
    color: #183B2B;
  }

  .profile-account-notice {
    padding: 16px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: #F3F7F4;
    color: #183B2B;
  }

  .profile-stat-stack {
    display: grid;
    gap: 10px;
  }

  .profile-stat-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: fit-content;
    min-height: 28px;
    padding: 0 10px;
    border-radius: 4px;
    background: #EBF2EE;
    color: #183B2B;
    border: 1px solid #C8DACF;
    font-size: 0.78rem;
    font-weight: 600;
  }

  .profile-stat-note {
    color: #64748B;
    font-size: 0.82rem;
    line-height: 1.5;
  }

  #accountTabs .nav-link {
    display: flex;
    align-items: center;
    gap: 9px;
  }

  #accountTabs .nav-link > i {
    width: 18px;
    text-align: center;
    color: currentColor;
  }
  #tab-aftercare {
    scroll-margin-top: 12rem;
  }

  .loyalty-tier-name {
    font-size: 1.6rem;
    line-height: 1;
    font-weight: 700;
    color: #183B2B;
  }

  .loyalty-progress-bar {
    position: relative;
    overflow: hidden;
    height: 8px;
    border-radius: 4px;
    background: #E2E8F0;
    margin-top: 10px;
  }

  .loyalty-progress-fill {
    height: 100%;
    border-radius: inherit;
    background: #183B2B;
  }

  .loyalty-progress-scale {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    margin-top: 8px;
    color: #64748B;
    font-size: 0.75rem;
    font-weight: 500;
  }

  .loyalty-progress-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 12px;
    flex-wrap: wrap;
  }

  .loyalty-progress-points {
    font-size: 0.95rem;
    font-weight: 700;
    color: #0F172A;
    font-variant-numeric: tabular-nums;
  }

  .loyalty-progress-note {
    color: #64748B;
    font-size: 0.82rem;
    line-height: 1.5;
  }

  /* Lịch sử đơn hàng: tab con kiểu Shopee */
  .order-tabs {
    display: flex;
    gap: 4px;
    overflow-x: auto;
    border-bottom: 1px solid var(--border);
    margin-bottom: 14px;
    scrollbar-width: thin;
  }

  .order-tab {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    flex: 0 0 auto;
    padding: 10px 14px;
    color: #4b5563;
    font-weight: 600;
    text-decoration: none;
    border-bottom: 2px solid transparent;
    margin-bottom: -1px;
    white-space: nowrap;
  }

  .order-tab:hover {
    color: #1f7a53;
  }

  .order-tab.is-active {
    color: #1f7a53;
    border-bottom-color: #1f7a53;
  }

  .order-tab:focus-visible {
    outline: 2px solid #1f7a53;
    outline-offset: 2px;
    border-radius: 6px;
  }

  .order-tab-count {
    min-width: 22px;
    padding: 1px 7px;
    border-radius: 999px;
    background: #eef5f0;
    color: #236142;
    font-size: 0.78rem;
    font-variant-numeric: tabular-nums;
    text-align: center;
  }

  .order-tab.is-active .order-tab-count {
    background: #1f7a53;
    color: #fff;
  }

  .order-search {
    display: flex;
    gap: 8px;
    align-items: center;
    margin-bottom: 16px;
  }

  .order-search .form-control {
    max-width: 420px;
  }

  #orderResults[aria-busy="true"] {
    opacity: 0.55;
    transition: opacity 0.15s ease;
  }

  .order-empty {
    padding: 36px 16px;
    border: 1px dashed var(--border);
    border-radius: 12px;
    color: #6b7280;
    text-align: center;
  }

  .order-empty a {
    display: block;
    margin-top: 6px;
    color: #1f7a53;
    font-weight: 600;
  }

  .order-card-list {
    display: grid;
    gap: 14px;
  }

  .order-card {
    border: 1px solid var(--border);
    border-radius: 12px;
    background: #fff;
    overflow: hidden;
  }

  .order-card-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 16px;
    border-bottom: 1px solid #eef2f0;
  }

  .order-card-title {
    margin: 0;
    font-size: 1rem;
    font-weight: 700;
    color: #16324d;
  }

  .order-card-sub {
    margin-top: 2px;
    color: #6b7280;
    font-size: 0.86rem;
  }

  .order-status {
    flex: 0 0 auto;
    padding: 4px 12px;
    border-radius: 999px;
    font-size: 0.82rem;
    font-weight: 700;
    white-space: nowrap;
  }

  .order-status-success { background: #e8f5ee; color: #1f7a53; }
  .order-status-warning { background: #fff4db; color: #8a5a00; }
  .order-status-info { background: #e8f1fb; color: #1f5f99; }
  .order-status-primary { background: #e9ecfb; color: #3442a8; }
  .order-status-danger { background: #fdecec; color: #b42318; }
  .order-status-secondary { background: #f1f3f5; color: #4b5563; }

  .order-card-alert {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin: 12px 16px 0;
    padding: 10px 14px;
    border-radius: 10px;
    background: #fff8e6;
    color: #6b4a00;
  }

  .order-card .order-product-list {
    padding: 12px 16px;
  }

  .order-card-note {
    margin: 0 16px 12px;
    color: #6b7280;
    font-size: 0.88rem;
  }

  .order-card-foot {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 8px 16px;
    padding: 12px 16px;
    border-top: 1px solid #eef2f0;
    background: #fafcfb;
  }

  .order-card-points {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    align-items: center;
    font-size: 0.88rem;
  }

  .order-card-total {
    text-align: right;
    color: #4b5563;
  }

  .order-card-total strong {
    color: #b42318;
    font-size: 1.08rem;
    font-variant-numeric: tabular-nums;
  }

  .order-card-actions {
    grid-column: 1 / -1;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    justify-content: flex-end;
    align-items: flex-start;
  }

  .order-card-actions form {
    margin: 0;
  }

  .order-cancel > summary {
    list-style: none;
  }

  .order-cancel > summary::-webkit-details-marker {
    display: none;
  }

  .order-cancel-form {
    display: grid;
    gap: 8px;
    width: min(320px, 100%);
    margin-top: 8px;
  }

  .order-status-note.is-muted {
    background: #f3f4f6;
    color: #6b7280;
  }

  .order-pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 12px;
    margin-top: 16px;
  }

  .order-pagination-info {
    color: #6b7280;
    font-size: 0.9rem;
  }

  @media (max-width: 575.98px) {
    .order-search .form-control {
      max-width: none;
    }

    .order-card-head,
    .order-card-alert {
      flex-direction: column;
      align-items: flex-start;
    }

    .order-card-foot {
      grid-template-columns: 1fr;
    }

    .order-card-total {
      text-align: left;
    }

    .order-card-actions {
      justify-content: stretch;
    }

    .order-card-actions > * {
      flex: 1 1 auto;
    }
  }

  .order-product-list {
    display: grid;
    gap: 10px;
  }

  .order-product-card {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 14px;
    align-items: center;
    padding: 12px 14px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: #fff;
  }

  .order-product-card[data-detail-url] {
    cursor: pointer;
  }

  .order-product-main {
    display: grid;
    grid-template-columns: 56px minmax(0, 1fr);
    gap: 14px;
    align-items: center;
    min-width: 0;
  }

  .order-product-thumb {
    width: 56px;
    height: 56px;
    border-radius: 14px;
    object-fit: cover;
    background: #f4f7f5;
  }

  .order-product-name {
    font-weight: 700;
    color: #16324d;
  }

  .order-product-link {
    display: block;
    color: inherit;
    text-decoration: none;
  }

  .order-product-link:hover {
    color: inherit;
  }

  .order-product-link:hover .order-product-name {
    color: #1f7a53;
  }

  .order-product-meta {
    color: #6b7280;
    font-size: 0.92rem;
    margin-top: 2px;
  }

  .order-product-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    justify-content: flex-end;
    align-items: center;
  }

  .order-product-actions form {
    margin: 0;
  }

  .order-detail-toggle {
    white-space: nowrap;
  }

  .order-detail-panel {
    border-top: 1px solid #e5ecef;
  }

  .order-status-note {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 12px;
    border-radius: 999px;
    background: #f6faf7;
    color: #236142;
    font-size: 0.84rem;
    font-weight: 700;
  }

  .account-security-panel {
    border: 1px solid #DCE6E0;
    border-radius: 14px;
    background: #FFFFFF;
    overflow: hidden;
  }

  .account-security-panel + .account-security-panel {
    margin-top: 14px;
  }

  .account-security-panel__head {
    padding: 16px 18px 10px;
  }

  .account-security-panel__head h3 {
    margin: 0;
    color: #183B2B;
    font-size: 1rem;
    font-weight: 750;
  }

  .account-security-row {
    display: grid;
    grid-template-columns: 36px minmax(0, 1fr) auto;
    align-items: center;
    gap: 12px;
    min-height: 68px;
    padding: 12px 18px;
    border-top: 1px solid #EDF2EF;
  }

  .account-security-row__icon {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: #EFF5F1;
    color: #245C3D;
  }

  .account-security-row__icon.is-google { color: #B43C2F; background: #FFF4F1; }
  .account-security-row__icon.is-facebook { color: #1877F2; background: #EEF5FF; }

  .account-security-row__copy strong,
  .account-security-row__copy span {
    display: block;
  }

  .account-security-row__copy strong {
    color: #1D2F25;
    font-size: 0.91rem;
  }

  .account-security-row__copy span {
    margin-top: 2px;
    color: #5E7066;
    font-size: 0.79rem;
  }

  .account-security-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: #276544;
    font-size: 0.78rem;
    font-weight: 700;
    white-space: nowrap;
  }

  .account-security-action {
    min-width: 92px;
  }

  .account-password-recovery {
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid #EDF2EF;
  }

  .account-password-recovery__form {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
  }

  .account-password-recovery__label {
    color: #41564B;
    font-size: 0.9rem;
  }

  .account-password-recovery__submit {
    padding: 0;
    border: 0;
    background: transparent;
    color: #276544;
    font-size: 0.88rem;
    font-weight: 750;
    white-space: nowrap;
  }

  .account-password-recovery__submit:hover,
  .account-password-recovery__submit:focus-visible {
    color: #183B2B;
    text-decoration: underline;
  }

  .account-password-recovery__message {
    margin: 14px 0 0;
    padding: 11px 13px;
    border: 1px solid #75D8AA;
    border-radius: 12px;
    background: #ECFDF5;
    color: #0B6B45;
    font-size: 0.84rem;
    font-weight: 650;
    line-height: 1.45;
  }

  .account-password-recovery__message.is-error {
    border-color: #F2B8B5;
    background: #FFF3F2;
    color: #A52822;
  }

  .phone-otp-step[hidden] { display: none !important; }

  .phone-otp-code {
    font-variant-numeric: tabular-nums;
    letter-spacing: 0.22em;
    text-align: center;
    font-size: 1.25rem;
    font-weight: 750;
  }

  .phone-otp-note {
    color: #5E7066;
    font-size: 0.84rem;
    line-height: 1.55;
  }

  @media (max-width: 1199.98px) {
    .profile-overview-grid {
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px;
    }

    .profile-overview-grid__wide,
    .profile-overview-grid__membership,
    .profile-overview-grid__compact {
      grid-column: span 1;
    }
  }

  @media (max-width: 767.98px) {
    .profile-overview-grid {
      grid-template-columns: 1fr;
      gap: 12px;
    }

    .profile-overview-grid .profile-stat {
      min-height: 0;
    }

    .loyalty-progress-card {
      padding: 12px 14px;
    }

    .order-product-card {
      grid-template-columns: 1fr;
    }

    .order-product-actions {
      justify-content: flex-start;
    }

    .address-book-head,
    .address-card {
      grid-template-columns: 1fr;
    }

    .address-book-head {
      align-items: flex-start;
      flex-direction: column;
    }

    .address-book-head .btn {
      width: 100%;
    }

    .account-security-row {
      grid-template-columns: 36px minmax(0, 1fr);
    }

    .account-security-row .account-security-action,
    .account-security-row > .account-security-status {
      grid-column: 2;
      justify-self: start;
    }

    .account-password-recovery__form {
      align-items: flex-start;
      flex-direction: column;
    }
  }
</style>

<script>
window.switchHosoTab = function (targetId, evt) {
  if (evt) {
    if (typeof evt.preventDefault === 'function') evt.preventDefault();
    if (typeof evt.stopPropagation === 'function') evt.stopPropagation();
  }

  if (!targetId) return false;
  var cleanId = targetId.indexOf('#') === 0 ? targetId : '#' + targetId;
  var cleanPaneId = cleanId.replace('#', '');

  var buttons = document.querySelectorAll('#accountTabs .nav-link');
  buttons.forEach(function (btn) {
    var href = btn.getAttribute('href') || btn.getAttribute('onclick') || '';
    if (href.indexOf(cleanPaneId) !== -1 || btn.id === 'btn-' + cleanPaneId) {
      btn.classList.add('active');
      btn.setAttribute('aria-selected', 'true');
    } else if (href.indexOf('#tab-') !== -1) {
      btn.classList.remove('active');
      btn.setAttribute('aria-selected', 'false');
    }
  });

  var panes = document.querySelectorAll('.tab-content > .tab-pane');
  panes.forEach(function (pane) {
    if (pane.id === cleanPaneId) {
      pane.classList.add('show', 'active');
      pane.style.display = 'block';
    } else {
      pane.classList.remove('show', 'active');
      pane.style.display = 'none';
    }
  });

  return false;
};

window.openSupportChat = function (evt) {
  if (evt) {
    if (typeof evt.preventDefault === 'function') evt.preventDefault();
    if (typeof evt.stopPropagation === 'function') evt.stopPropagation();
  }
  var widgetPanel = document.querySelector('[data-support-chat-panel]');
  var triggerBtn = document.querySelector('.support-chat-widget__trigger');
  if (widgetPanel) {
    widgetPanel.hidden = false;
    var widget = widgetPanel.closest('[data-support-chat-widget]');
    if (widget) widget.classList.add('is-open');
    var textarea = widgetPanel.querySelector('textarea');
    if (textarea) textarea.focus();
    return false;
  }
  if (triggerBtn) {
    triggerBtn.click();
    return false;
  }
  window.location.href = '<?= BASE_URL ?>/index.php?r=lichsuchat';
  return false;
};
</script>

<?php
$accountShopUrl = BASE_URL . '/index.php?r=tatca';
$accountOrdersUrl = BASE_URL . '/index.php?r=hoso&tab=orders#tab-orders';
$accountAftercareUrl = BASE_URL . '/index.php?r=hoso&tab=aftercare#tab-aftercare';
$aftercareTab = $aftercareTab ?? false;
$renderAccountEmpty = static function (string $title, string $description, string $action = '', string $url = ''): void {
  ?>
  <div class="account-empty">
    <img src="<?= h(BASE_URL . '/assets/images/syna-chat-144.png') ?>" alt="" width="72" height="72" loading="lazy">
    <div>
      <h3><?= h($title) ?></h3>
      <p><?= h($description) ?></p>
      <?php if ($url !== ''): ?><a class="btn btn-sm btn-outline-brand" href="<?= h($url) ?>"><?= h($action) ?></a><?php endif; ?>
    </div>
  </div>
  <?php
};
$accountBirth = AccountBirthday::fields($khachHang);
$legacyBirthYear = $accountBirth['ngay_sinh'] === null ? $accountBirth['nam_sinh'] : null;
?>
<div class="container mt-4 profile-shell account-dashboard">
  <div class="account-dashboard__head">
    <div>
      <h1 class="account-dashboard__title">Tài khoản của tôi</h1>
      <p>Quản lý thông tin cá nhân, đơn hàng và quyền lợi thành viên.</p>
    </div>
    <a class="btn btn-outline-brand" href="<?= h($accountShopUrl) ?>">Tiếp tục mua sắm <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i></a>
  </div>

  <div class="profile-hub">
    <nav class="profile-hub__nav" aria-label="Tài khoản">
    <a class="profile-hub__greeting" href="#tab-overview" onclick="return switchHosoTab('#tab-overview', event)">
      <span class="profile-photo" aria-hidden="true">
        <i class="fa-solid fa-user"></i>
        <?php $hubAvatar = account_avatar_url(current_user() ?? []); ?>
        <img data-account-avatar <?= $hubAvatar !== '' ? 'src="' . h($hubAvatar) . '"' : 'hidden' ?> alt="">
      </span>
      <span><small>Xin chào</small><strong data-account-display-name data-account-greeting-name><?= h($khachHang['ho_ten'] ?? $account['ho_ten'] ?? 'Bạn') ?></strong><small class="account-tier"><?= h($displayTier) ?></small></span>
    </a>
    <ul class="nav nav-tabs" id="accountTabs" role="tablist" aria-label="Các mục tài khoản">
      <li class="nav-item" role="presentation">
        <a class="nav-link<?= ($pendingReviewTab || $aftercareTab) ? '' : ' active' ?>" id="btn-tab-overview" href="#tab-overview" role="tab" style="cursor: pointer; pointer-events: auto;" onclick="return switchHosoTab('#tab-overview', event)"><i class="fa-solid fa-house" aria-hidden="true"></i> Tổng quan</a>
      </li>
      <li class="nav-item" role="presentation">
        <a class="nav-link" id="btn-tab-settings" href="#tab-settings" role="tab" onclick="return switchHosoTab('#tab-settings', event)"><i class="fa-solid fa-user-gear" aria-hidden="true"></i> Thông tin tài khoản</a>
      </li>
      <li class="nav-item" role="presentation">
        <a class="nav-link" id="btn-tab-address" href="#tab-address" role="tab" onclick="return switchHosoTab('#tab-address', event)"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Địa chỉ giao hàng</a>
      </li>
      <li class="nav-item" role="presentation">
        <a class="nav-link" id="btn-tab-orders" href="#tab-orders" role="tab" style="cursor: pointer; pointer-events: auto;" onclick="return switchHosoTab('#tab-orders', event)"><i class="fa-solid fa-box" aria-hidden="true"></i> Lịch sử đơn hàng</a>
      </li>
      <?php if (!empty($showCustomerAftercare)): ?>
      <li class="nav-item" role="presentation">
        <a class="nav-link<?= $aftercareTab ? ' active' : '' ?>" id="btn-tab-aftercare" href="<?= h($accountAftercareUrl) ?>" role="tab" aria-selected="<?= $aftercareTab ? 'true' : 'false' ?>"<?= $aftercareTab ? ' aria-controls="tab-aftercare"' : '' ?>>
          <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Đổi trả &amp; hoàn tiền
          <?php if (($aftercareCount ?? 0)>0): ?><span class="badge text-bg-success ms-auto" aria-label="<?= (int)$aftercareCount ?> yêu cầu đang xử lý"><?= (int)$aftercareCount ?></span><?php endif; ?>
        </a>
      </li>
      <?php endif; ?>
      <li class="nav-item" role="presentation">
        <a class="nav-link<?= $pendingReviewTab ? ' active' : '' ?>" id="btn-tab-review-pending" href="<?= h(BASE_URL . '/index.php?r=hoso&tab=review-pending#tab-review-pending') ?>" role="tab" aria-controls="tab-review-pending" aria-selected="<?= $pendingReviewTab ? 'true' : 'false' ?>"><i class="fa-regular fa-star" aria-hidden="true"></i> Sản phẩm chờ đánh giá</a>
      </li>
      <li class="nav-item" role="presentation">
        <a class="nav-link" id="btn-tab-cart" href="#tab-cart" role="tab" style="cursor: pointer; pointer-events: auto;" onclick="return switchHosoTab('#tab-cart', event)"><i class="fa-solid fa-cart-shopping" aria-hidden="true"></i> Giỏ hàng của tôi</a>
      </li>
      <li class="nav-item" role="presentation">
        <a class="nav-link" id="btn-tab-skin" href="#tab-skin" role="tab" style="cursor: pointer; pointer-events: auto;" onclick="return switchHosoTab('#tab-skin', event)"><i class="fa-solid fa-droplet" aria-hidden="true"></i> Hồ sơ Làn da</a>
      </li>
      <li class="nav-item" role="presentation">
        <a class="nav-link" id="btn-tab-vouchers" href="#tab-vouchers" role="tab" style="cursor: pointer; pointer-events: auto;" onclick="return switchHosoTab('#tab-vouchers', event)">
          <i class="fas fa-ticket-alt text-success me-1"></i>Ví Voucher <span class="badge bg-success rounded-pill ms-1" style="font-size: 0.72rem;"><?= count($customerVouchers) ?></span>
        </a>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" type="button" data-support-chat-toggle style="cursor: pointer; pointer-events: auto;" onclick="return openSupportChat(event)"><i class="fa-solid fa-headset" aria-hidden="true"></i> Chat hỗ trợ</button>
      </li>
    </ul>
    <a class="profile-hub__shortcut" href="<?= h(BASE_URL . '/index.php?r=favorite_list') ?>"><i class="fa-regular fa-heart" aria-hidden="true"></i> Sản phẩm yêu thích</a>
    <a class="profile-hub__shortcut" href="<?= h(BASE_URL . '/index.php?r=phan_thuong') ?>"><i class="fa-solid fa-gift" aria-hidden="true"></i> Phần thưởng</a>
    </nav>

    <div class="tab-content profile-hub__content">
      <div class="tab-pane fade<?= ($pendingReviewTab || $aftercareTab) ? '' : ' show active' ?>" id="tab-overview" role="tabpanel"<?= ($pendingReviewTab || $aftercareTab) ? '' : ' style="display: block;"' ?>>
        <div class="profile-overview-grid">
          <div class="profile-overview-grid__membership">
            <div class="profile-stat">
              <div class="label">Hạng tài khoản</div>
              <div class="loyalty-tier-row">
                <div class="loyalty-tier-name"><?= h($displayTier) ?></div>
              </div>
              <div class="small text-muted mt-2"><?= h($loyaltyHint) ?></div>
              <div class="loyalty-metrics" aria-label="Kết quả tích lũy hạng thành viên">
                <div class="loyalty-metric"><span>Chi tiêu hoàn thành</span><strong><?= h(number_format($completedOrderSpend, 0, ',', '.') . 'đ') ?></strong></div>
                <div class="loyalty-metric"><span>Đơn hoàn thành</span><strong><?= h(number_format($completedOrderCount, 0, ',', '.')) ?> đơn</strong></div>
              </div>
              <div class="loyalty-progress-card">
                <div class="loyalty-progress-head">
                  <div class="loyalty-progress-title">Tiến độ hạng thành viên</div>
                  <?php if ($nextTierLabel !== ''): ?>
                    <div class="loyalty-progress-target">Mục tiêu: <?= h($nextTierLabel) ?></div>
                  <?php else: ?>
                    <div class="loyalty-progress-target">Đã đạt tối đa</div>
                  <?php endif; ?>
                </div>
                <div class="loyalty-progress-bar" role="progressbar"
                     aria-label="<?= h($nextTierLabel === '' ? 'Tiến độ hạng ' . $displayTier : 'Tiến độ lên ' . $nextTierLabel) ?>"
                     aria-valuemin="0" aria-valuemax="100"
                     aria-valuenow="<?= h(number_format($loyaltyProgressPercent, 2, '.', '')) ?>"
                     aria-valuetext="<?= h($loyaltyProgressHint) ?>">
                  <div class="loyalty-progress-fill" style="width: <?= h(number_format($loyaltyProgressPercent, 2, '.', '')) ?>%;"></div>
                </div>
                <div class="loyalty-progress-scale">
                  <span>0%</span>
                  <span>100% · <?= h($nextTierLabel !== '' ? $nextTierLabel : $displayTier) ?></span>
                </div>
                <div class="loyalty-progress-meta">
                  <div class="loyalty-progress-points"><?= h($loyaltyProgressLabel) ?></div>
                  <div class="loyalty-progress-note"><?= h($loyaltyProgressHint) ?></div>
                </div>
              </div>
              <?php if (!empty($tierVoucherRules)): ?>
                <div class="mt-3">
                  <a href="#tab-vouchers" class="btn btn-sm btn-outline-brand" onclick="return switchHosoTab('#tab-vouchers', event)">Xem voucher lên hạng</a>
                </div>
              <?php endif; ?>
            </div>
          </div>
          <div class="profile-overview-grid__wide">
            <div class="profile-stat">
              <div class="label">Ngày tham gia</div>
              <div class="profile-stat-stack">
                <div class="value"><?= h($ngayThamGia ? date('d/m/Y', strtotime((string)$ngayThamGia)) : 'N/A') ?></div>
                <div class="profile-stat-badge">Tài khoản <?= h($accountVerificationLabel) ?></div>
              </div>
              <div class="profile-stat-note mt-2"><?= h($membershipDurationHint) ?></div>
              <div class="profile-stat-note"><?= h($accountVerificationHint) ?></div>
            </div>
          </div>
          <div class="profile-overview-grid__compact">
            <div class="profile-stat">
              <div class="label">Xu của tôi</div>
              <div class="value"><?= number_format($xuBalance, 0, ',', '.') ?></div>
              <div class="profile-stat-note mt-2">Xu được ghi nhận theo chương trình thưởng đang áp dụng.</div>
            </div>
          </div>
          <div class="profile-overview-grid__compact">
            <div class="profile-stat">
              <div class="label">Đánh giá đã gửi</div>
              <div class="value"><?= number_format($reviewSentCount, 0, ',', '.') ?></div>
              <div class="profile-stat-note mt-2">Số lượt đánh giá sản phẩm bạn đã gửi thành công từ lịch sử mua hàng.</div>
            </div>
          </div>
        </div>

        <?php if (current_role() === 'khach_hang'): ?>
          <?php
          $feedbackFeature = 'customer_account';
          $feedbackPrompt = 'Góp ý về khu vực tài khoản';
          $feedbackStatement = 'Khu vực tài khoản giúp tôi dễ dàng tìm và quản lý thông tin cần thiết.';
          require __DIR__ . '/partials/feature_feedback.php';
          ?>
        <?php endif; ?>
      </div>

      <div class="tab-pane fade" id="tab-settings" role="tabpanel" aria-labelledby="btn-tab-settings">
        <header class="account-pane-heading">
          <h2>Thông tin tài khoản</h2>
          <p>Cập nhật hồ sơ và quản lý các phương thức đăng nhập của bạn.</p>
        </header>
        <div class="account-settings-grid">
            <div class="account-settings-stack">
              <?php $accountHubAvatar = true; require __DIR__ . '/partials/account_avatar.php'; ?>
              <section class="account-surface" aria-labelledby="profile-details-heading">
                <h3 id="profile-details-heading">Thông tin cá nhân</h3>
                <form id="accountInfoForm" class="account-fields">
                  <input type="hidden" name="security_token" value="<?= h($accountSecurityToken) ?>">
                  <div>
                    <label for="profileFullName" class="form-label">Họ tên</label>
                    <input class="form-control" type="text" id="profileFullName" name="ho_ten" autocomplete="name" value="<?= h($khachHang['ho_ten'] ?? ($account['ho_ten'] ?? '')) ?>" required>
                  </div>
                  <div>
                    <label for="profileEmail" class="form-label">Email</label>
                    <input class="form-control" type="email" id="profileEmail" autocomplete="email" value="<?= h($account['email'] ?? '') ?>" disabled>
                  </div>
                  <div>
                    <label for="profileGender" class="form-label">Giới tính</label>
                    <?php $selectedGender = (string)($khachHang['gioi_tinh'] ?? ''); ?>
                    <select class="form-select" id="profileGender" name="gioi_tinh">
                      <option value="">-- Chọn giới tính --</option>
                      <option value="Nữ" <?= ($selectedGender === 'Nữ' ? 'selected' : '') ?>>Nữ</option>
                      <option value="Nam" <?= ($selectedGender === 'Nam' ? 'selected' : '') ?>>Nam</option>
                      <option value="Khác" <?= ($selectedGender === 'Khác' ? 'selected' : '') ?>>Khác</option>
                    </select>
                  </div>
                  <div>
                    <label for="profileBirthday" class="form-label">Ngày sinh</label>
                    <input class="form-control" type="date" id="profileBirthday" min="1900-01-01" max="<?= h(AccountBirthday::today()) ?>" name="ngay_sinh" autocomplete="bday" aria-describedby="profileBirthdayHint" value="<?= h($accountBirth['ngay_sinh'] ?? '') ?>">
                    <small id="profileBirthdayHint" class="account-field-hint"><?= $legacyBirthYear !== null && $legacyBirthYear !== '' ? 'Năm sinh đã lưu: ' . h($legacyBirthYear) . '. Chọn ngày, tháng và năm để bổ sung.' : 'Không bắt buộc.' ?></small>
                  </div>
                  <div class="account-fields__full">
                    <label for="profileAddress" class="form-label">Địa chỉ</label>
                    <input class="form-control" type="text" id="profileAddress" name="dia_chi" autocomplete="street-address" value="<?= h($khachHang['dia_chi'] ?? '') ?>">
                  </div>
                  <div class="account-fields__full account-form-actions">
                    <button class="btn btn-brand" type="submit">Lưu thông tin</button>
                    <span id="accountInfoMsg" class="small" role="status"></span>
                  </div>
                </form>
              </section>
            </div>

            <div class="account-settings-stack">
              <section class="account-security-panel" aria-labelledby="accountContactSecurityTitle">
                <div class="account-security-panel__head">
                  <h3 id="accountContactSecurityTitle">Liên hệ &amp; liên kết đăng nhập</h3>
                </div>
                <div class="account-security-row">
                  <span class="account-security-row__icon" aria-hidden="true"><i class="fa-solid fa-phone"></i></span>
                  <span class="account-security-row__copy">
                    <strong>Số điện thoại</strong>
                    <span id="accountPhoneSummary"><?= h($maskedPhone) ?> · <?= $phoneVerified ? 'Đã xác minh' : 'Chưa xác minh' ?></span>
                  </span>
                  <button class="btn btn-sm btn-outline-brand account-security-action" type="button" data-bs-toggle="modal" data-bs-target="#phoneVerificationModal">
                    <?= $currentPhone !== '' ? 'Cập nhật' : 'Thêm số' ?>
                  </button>
                </div>
                <div class="account-security-row">
                  <span class="account-security-row__icon" aria-hidden="true"><i class="fa-regular fa-envelope"></i></span>
                  <span class="account-security-row__copy">
                    <strong>Email</strong>
                    <span><?= h((string)($account['email'] ?? '') ?: 'Chưa có email') ?></span>
                  </span>
                  <?php if (!empty($account['email'])): ?>
                    <span class="account-security-status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Đã ghi nhận</span>
                  <?php endif; ?>
                </div>
                <?php foreach ([
                  'google' => ['Google', 'fa-google'],
                  'facebook' => ['Facebook', 'fa-facebook-f'],
                ] as $provider => [$providerLabel, $providerIcon]): ?>
                  <?php
                    $isLinked = !empty($socialLinks[$provider]);
                    $isAvailable = $provider === 'google' ? !empty($googleEnabled) : !empty($facebookEnabled);
                    $linkUrl = BASE_URL . '/index.php?' . http_build_query([
                      'r' => 'auth_social', 'provider' => $provider, 'intent' => 'link',
                    ]);
                  ?>
                  <div class="account-security-row">
                    <span class="account-security-row__icon is-<?= h($provider) ?>" aria-hidden="true"><i class="fa-brands <?= h($providerIcon) ?>"></i></span>
                    <span class="account-security-row__copy">
                      <strong><?= h($providerLabel) ?></strong>
                      <span><?= $isLinked ? 'Có thể dùng để đăng nhập SkinSyntax' : ($isAvailable ? 'Chưa liên kết' : 'Chưa cấu hình trên hệ thống') ?></span>
                    </span>
                    <?php if ($isLinked): ?>
                      <span class="account-security-status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Đã liên kết</span>
                    <?php elseif ($isAvailable): ?>
                      <a class="btn btn-sm btn-outline-brand account-security-action" href="<?= h($linkUrl) ?>">Liên kết</a>
                    <?php else: ?>
                      <button class="btn btn-sm btn-light account-security-action" type="button" disabled>Chưa sẵn sàng</button>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </section>

              <section class="account-surface" aria-labelledby="account-password-heading">
                <h3 id="account-password-heading"><i class="fa-solid fa-lock me-2" aria-hidden="true"></i>Đổi mật khẩu</h3>
                <form id="changePasswordForm" class="account-fields account-password-fields">
                  <div class="account-fields__full">
                    <label for="profileCurrentPassword" class="form-label">Mật khẩu hiện tại</label>
                    <input class="form-control" type="password" id="profileCurrentPassword" name="mat_khau_hien_tai" autocomplete="current-password" placeholder="Có thể bỏ trống khi đã đăng nhập">
                  </div>
                  <div>
                    <label for="profileNewPassword" class="form-label">Mật khẩu mới</label>
                    <input class="form-control" type="password" id="profileNewPassword" name="mat_khau_moi" autocomplete="new-password" required>
                  </div>
                  <div>
                    <label for="profileConfirmPassword" class="form-label">Xác nhận mật khẩu mới</label>
                    <input class="form-control" type="password" id="profileConfirmPassword" name="xac_nhan_mat_khau" autocomplete="new-password" required>
                  </div>
                  <div class="account-fields__full account-form-actions">
                    <button class="btn btn-outline-brand" type="submit">Đổi mật khẩu</button>
                    <span id="changePasswordMsg" class="small" role="status"></span>
                  </div>
                </form>
                <div class="account-password-recovery">
                  <form class="account-password-recovery__form" method="post" action="<?= BASE_URL ?>/index.php?r=gui_lien_ket_dat_lai">
                    <input type="hidden" name="return_to" value="hoso_settings">
                    <span class="account-password-recovery__label">Quên mật khẩu?</span>
                    <button class="account-password-recovery__submit" type="submit">Gửi email khôi phục</button>
                  </form>
                  <?php if ($passwordResetSuccess): ?>
                    <p class="account-password-recovery__message" role="status" aria-live="polite"><?= h($passwordResetSuccess) ?></p>
                  <?php elseif ($passwordResetError): ?>
                    <p class="account-password-recovery__message is-error" role="alert"><?= h($passwordResetError) ?></p>
                  <?php endif; ?>
                </div>
              </section>
            </div>
        </div>
      </div>

      <div class="tab-pane fade" id="tab-address" role="tabpanel" aria-labelledby="btn-tab-address">
        <div class="address-book-head">
          <div>
            <h2 class="h5 mb-1">Sổ địa chỉ</h2>
            <p class="text-muted mb-0">Lưu địa chỉ để chọn nhanh khi đặt hàng.</p>
          </div>
          <button class="btn btn-brand" type="button" data-bs-toggle="modal" data-bs-target="#shippingAddressModal"><i class="fa-solid fa-plus me-1" aria-hidden="true"></i> Thêm địa chỉ mới</button>
        </div>
        <div class="address-book-list" id="shippingAddressList">
          <?php if (empty($shippingAddresses)): ?>
            <?php $renderAccountEmpty('Chưa có địa chỉ giao hàng', 'Thêm địa chỉ nhận hàng để thuận tiện hơn khi thanh toán.'); ?>
          <?php else: ?>
            <?php foreach ($shippingAddresses as $shippingAddress): ?>
              <?php
                $addressParts = array_values(array_filter([
                  trim((string)($shippingAddress['street'] ?? '')),
                  trim((string)($shippingAddress['ward'] ?? '')),
                  trim((string)($shippingAddress['province'] ?? '')),
                ], static fn(string $part): bool => $part !== ''));
                $addressTypeLabel = ($shippingAddress['address_type'] ?? 'home') === 'company' ? 'Công ty' : 'Nhà riêng';
              ?>
              <article class="address-card">
                <div>
                  <div class="address-card__person"><strong><?= h((string)($shippingAddress['receiver_name'] ?? 'Người nhận')) ?></strong><?php if (!empty($shippingAddress['phone'])): ?><span><?= h((string)$shippingAddress['phone']) ?></span><?php endif; ?></div>
                  <p class="address-card__text"><?= h(implode(', ', $addressParts)) ?></p>
                </div>
                <div class="address-card__meta">
                  <span class="address-badge"><?= h($addressTypeLabel) ?></span>
                  <?php if (!empty($shippingAddress['is_default'])): ?><span class="address-badge">Mặc định</span><?php endif; ?>
                </div>
              </article>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($pendingReviewTab): ?>
        <div class="tab-pane fade show active" id="tab-review-pending" role="tabpanel" aria-labelledby="btn-tab-review-pending">
          <?php require __DIR__ . '/review_pending.php'; ?>
        </div>
      <?php endif; ?>

      <?php if ($aftercareTab) require __DIR__ . '/orders/customer-aftercare-list.php'; ?>
      <div class="tab-pane fade" id="tab-orders" role="tabpanel" aria-labelledby="btn-tab-orders">
        <header class="account-pane-heading">
          <h2>Lịch sử đơn hàng</h2>
          <p>Theo dõi tình trạng và xem lại các đơn đã đặt.</p>
        </header>
        <?php if ($reorderError = get_flash('reorder_error')): ?>
          <div class="alert alert-danger" role="alert"><?= h($reorderError) ?></div>
        <?php elseif ($reorderSuccess = get_flash('reorder_success')): ?>
          <div class="alert alert-success" role="status"><?= h($reorderSuccess) ?></div>
        <?php endif; ?>
        <?php
          $orderTabUrl = static function (string $tab, int $page = 1) use ($orderQuery): string {
              $params = ['r' => 'hoso', 'tab' => 'orders', 'don' => $tab];
              if ($orderQuery !== '') $params['q_don'] = $orderQuery;
              if ($page > 1) $params['trang_don'] = $page;
              return BASE_URL . '/index.php?' . http_build_query($params) . '#tab-orders';
          };
          $orderTabTone = [
              'cho_thanh_toan' => 'warning', 'cho_xac_nhan' => 'info', 'cho_lay_hang' => 'info',
              'dang_giao' => 'primary', 'hoan_thanh' => 'success', 'da_huy' => 'danger',
          ];
          $orderEmptyText = [
              'cho_thanh_toan' => 'Không có đơn nào đang chờ thanh toán.',
              'cho_xac_nhan' => 'Không có đơn nào đang chờ shop xác nhận.',
              'cho_lay_hang' => 'Không có đơn nào đang chờ lấy hàng.',
              'dang_giao' => 'Không có đơn nào đang trên đường giao.',
              'hoan_thanh' => 'Chưa có đơn nào hoàn thành.',
              'da_huy' => 'Không có đơn nào đã hủy.',
          ];
          $placeholderImage = 'data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2256%22 height=%2256%22 viewBox=%220 0 56 56%22%3E%3Crect width=%2256%22 height=%2256%22 rx=%2214%22 fill=%22%23edf4ef%22/%3E%3Cpath d=%22M16 37l8-9 6 7 5-5 6 7H16z%22 fill=%22%2396aca0%22/%3E%3Ccircle cx=%2222%22 cy=%2221%22 r=%224%22 fill=%22%23bfd0c5%22/%3E%3C/svg%3E';
        ?>
        <nav class="order-tabs" id="orderTabsNav" aria-label="Lọc đơn hàng theo trạng thái">
          <?php foreach (OrderTabs::TABS as $tabKey => $tabLabel): ?>
            <?php $isActiveTab = $tabKey === $orderTab; ?>
            <a class="order-tab<?= $isActiveTab ? ' is-active' : '' ?>" href="<?= h($orderTabUrl($tabKey)) ?>"<?= $isActiveTab ? ' aria-current="page"' : '' ?>>
              <span><?= h($tabLabel) ?></span>
              <?php if ((int)($orderCounts[$tabKey] ?? 0) > 0): ?>
                <span class="order-tab-count"><?= number_format((int)$orderCounts[$tabKey], 0, ',', '.') ?></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </nav>

        <form class="order-search" method="get" action="<?= BASE_URL ?>/index.php" role="search"
              data-live-filter data-live-target="#orderResults" data-live-also="#orderTabsNav" data-live-reset="trang_don">
          <input type="hidden" name="r" value="hoso">
          <input type="hidden" name="tab" value="orders">
          <input type="hidden" name="don" value="<?= h($orderTab) ?>">
          <label class="visually-hidden" for="orderSearchInput">Tìm đơn hàng</label>
          <input class="form-control" id="orderSearchInput" type="search" name="q_don" maxlength="80" value="<?= h($orderQuery) ?>" placeholder="Tìm theo mã đơn hoặc tên sản phẩm" autocomplete="off">
          <button class="btn btn-outline-brand" type="submit">Tìm</button>
        </form>

        <div id="orderResults" aria-live="polite">
        <?php if ($orderCount === 0): ?>
          <?php $renderAccountEmpty('Bạn chưa có đơn hàng nào', 'Đơn hàng sẽ xuất hiện tại đây sau khi bạn đặt mua.', 'Mua sắm ngay', $accountShopUrl); ?>
        <?php elseif (empty($orders)): ?>
          <?php $renderAccountEmpty(
            'Không có đơn hàng phù hợp',
            $orderQuery !== '' ? 'Không tìm thấy đơn nào khớp "' . $orderQuery . '" ở mục này.' : ($orderEmptyText[$orderTab] ?? 'Không có đơn nào ở mục này.'),
            'Xem tất cả đơn',
            $orderTab !== 'all' || $orderQuery !== '' ? $accountOrdersUrl : ''
          ); ?>
        <?php else: ?>
          <div class="order-card-list">
            <?php foreach ($orders as $o): ?>
              <?php
                $orderId = (string)($o['ma_hoa_don'] ?? '');
                $latestAftercare = $orderAftercare[(int)$orderId] ?? null;
                $orderAftercareUrl = BASE_URL . '/index.php?r=order_aftercare&order_id=' . rawurlencode($orderId);
                $trackingUrl = $latestAftercare ? $orderAftercareUrl . '&request_id=' . rawurlencode($latestAftercare['_id']) . '#aftercare-focus' : $orderAftercareUrl;
              ?>
              <?php $tabKey = (string)($o['order_tab'] ?? OrderTabs::tabOf($o)); ?>
              <?php $actions = $o['order_actions'] ?? OrderTabs::actions($o); ?>
              <?php $isQr = OrderTabs::isQrPayment($o); ?>
              <?php $isVnpay = OrderTabs::isVnpayPayment($o); ?>
              <?php $paymentState = (string)($o['payment_state'] ?? OrderTabs::paymentState($o)); ?>
              <?php $paymentStateLabel = $paymentState === 'paid' ? 'Đã thanh toán' : ($paymentState === 'expired' ? 'Quá hạn thanh toán' : ($paymentState === 'failed' ? 'Thanh toán thất bại' : ($paymentState === 'cancelled' ? 'Đã hủy thanh toán' : ($paymentState === 'awaiting' ? ($isQr ? 'Chờ chuyển khoản' : ($isVnpay ? 'Chờ thanh toán VNPAY' : 'Chờ thanh toán')) : 'Chưa thanh toán')))); ?>
              <?php $paymentMethodLabel = OrderTabs::paymentMethodLabel($o); ?>
              <?php $statusLabel = OrderTabs::TABS[$tabKey] ?? (string)($o['trang_thai'] ?? 'Không rõ'); ?>
              <article class="order-card" aria-labelledby="order-title-<?= h($orderId) ?>">
                <header class="order-card-head">
                  <div>
                    <h3 class="order-card-title" id="order-title-<?= h($orderId) ?>">Đơn #<?= h($orderId) ?></h3>
                    <div class="order-card-sub">
                      <?= h(!empty($o['ngay_dat']) ? date('d/m/Y H:i', strtotime((string)$o['ngay_dat'])) : '') ?>
                       · <?= h($paymentMethodLabel) ?>
                       · <?= h($paymentStateLabel) ?>
                    </div>
                  </div>
                  <span class="order-status order-status-<?= h($orderTabTone[$tabKey] ?? 'secondary') ?>"><?= h($statusLabel) ?></span>
                </header>

                <?php if (!empty($actions['pay_qr']) || !empty($actions['pay_vnpay'])): ?>
                  <?php $retryPaymentUrl = !empty($actions['pay_vnpay'])
                    ? BASE_URL . '/index.php?r=vnpay_repay&order_id=' . urlencode($orderId)
                    : BASE_URL . '/index.php?r=camon&ma_hoa_don=' . urlencode($orderId); ?>
                  <div class="order-card-alert">
                    <div>
                      <strong><?= !empty($actions['pay_vnpay']) ? 'Đơn này đang chờ thanh toán VNPAY.' : 'Đơn này đang chờ chuyển khoản.' ?></strong>
                      <div class="small"><?= !empty($actions['pay_vnpay']) ? 'Mở lại cổng VNPAY để hoàn tất hoặc thử lại thanh toán.' : 'Mở lại màn hình QR để thanh toán đúng mã đơn #' . h($orderId) . '.' ?></div>
                    </div>
                    <a class="btn btn-sm btn-success" href="<?= h($retryPaymentUrl) ?>"><?= !empty($actions['pay_vnpay']) ? 'Thanh toán VNPAY' : 'Mở QR' ?></a>
                  </div>
                <?php endif; ?>

                <?php if (empty($o['items'])): ?>
                  <div class="small text-muted px-3 py-2">Đơn hàng này chưa có chi tiết sản phẩm hiển thị.</div>
                <?php else: ?>
                  <div class="order-product-list">
                    <?php foreach ($o['items'] as $item): ?>
                      <?php $canReviewFromOrder = !empty($item['has_purchased']) && !empty($item['review_order_item_id']); ?>
                      <?php $productId = trim((string)($item['ma_san_pham'] ?? '')); ?>
                      <?php $resolvedDetailUrl = $productId !== '' ? (BASE_URL . '/index.php?r=chitiet&id=' . rawurlencode($productId) . '&tab=danh-gia') : ''; ?>
                      <?php $productImage = trim((string)($item['image_url'] ?? '')); ?>
                      <?php if ($productImage === ''): ?>
                        <?php $productImage = resolve_image_url((string)($item['link_hinh_anh'] ?? '')); ?>
                      <?php endif; ?>
                      <div class="order-product-card"<?= $resolvedDetailUrl !== '' ? ' data-detail-url="' . h($resolvedDetailUrl) . '"' : '' ?>>
                        <a class="order-product-link order-product-main" href="<?= h($resolvedDetailUrl !== '' ? $resolvedDetailUrl : '#') ?>">
                          <img class="order-product-thumb" src="<?= h($productImage !== '' ? $productImage : $placeholderImage) ?>" referrerpolicy="no-referrer" crossorigin="anonymous" onerror="this.onerror=null;this.src='<?= h($placeholderImage) ?>';" alt="<?= h((string)($item['ten_san_pham'] ?? 'Sản phẩm')) ?>">
                          <div class="min-w-0">
                            <div class="order-product-name"><?= h((string)($item['ten_san_pham'] ?? ('SP #' . ($item['ma_san_pham'] ?? '')))) ?></div>
                            <div class="order-product-meta">
                              <?= h((string)($item['thuong_hieu'] ?? '')) ?>
                              <?php if (!empty($item['thuong_hieu']) && !empty($item['so_luong'])): ?>•<?php endif; ?>
                              SL: <?= number_format((int)($item['so_luong'] ?? 0), 0, ',', '.') ?>
                              <?php if ((int)($item['don_gia'] ?? 0) > 0): ?>• <?= vnd($item['don_gia'] ?? 0) ?><?php endif; ?>
                            </div>
                          </div>
                        </a>
                        <div class="order-product-actions">
                          <?php if ($productId !== ''): ?>
                            <form method="post" action="<?= h($orderTabUrl($orderTab, (int)$orderPage['page'])) ?>">
                              <input type="hidden" name="security_token" value="<?= h($accountSecurityToken) ?>">
                              <input type="hidden" name="reorder" value="<?= h($orderId) ?>">
                              <input type="hidden" name="reorder_product" value="<?= h($productId) ?>">
                              <button type="submit" class="btn btn-sm btn-outline-brand">Thêm vào giỏ</button>
                            </form>
                          <?php endif; ?>
                          <?php if (!empty($item['has_reviewed'])): ?>
                            <?php if ($resolvedDetailUrl !== ''): ?>
                              <form method="get" action="<?= BASE_URL ?>/index.php">
                                <input type="hidden" name="r" value="chitiet">
                                <input type="hidden" name="id" value="<?= h($productId) ?>">
                                <input type="hidden" name="tab" value="danh-gia">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Xem lại phần đánh giá</button>
                              </form>
                            <?php endif; ?>
                            <span class="order-status-note">Đã đánh giá dòng sản phẩm này</span>
                          <?php elseif ($canReviewFromOrder && $resolvedDetailUrl !== ''): ?>
                            <form method="get" action="<?= BASE_URL ?>/index.php">
                              <input type="hidden" name="r" value="chitiet">
                              <input type="hidden" name="id" value="<?= h($productId) ?>">
                              <input type="hidden" name="tab" value="danh-gia">
                              <input type="hidden" name="review_order" value="<?= h($item['review_order_id']) ?>">
                              <input type="hidden" name="review_item" value="<?= h($item['review_order_item_id']) ?>">
                              <button type="submit" class="btn btn-sm btn-outline-brand">Viết đánh giá</button>
                            </form>
                          <?php elseif (!in_array($tabKey, ['da_huy'], true)): ?>
                            <span class="order-status-note is-muted">Đánh giá được sau khi nhận hàng</span>
                          <?php endif; ?>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>

                <?php if ($tabKey === 'da_huy' && !empty($o['ly_do_huy'])): ?>
                  <div class="order-card-note">Lý do hủy: <?= h((string)$o['ly_do_huy']) ?></div>
                <?php endif; ?>

                <footer class="order-card-foot">
                  <div class="order-card-points">
                    <?php if ($tabKey === 'da_huy'): ?>
                      <span class="text-muted">Đơn đã hủy, không tích điểm</span>
                    <?php elseif (!empty($o['da_tich_diem'])): ?>
                      <span class="badge text-bg-success">+<?= number_format((int)($o['diem_cong'] ?? 0), 0, ',', '.') ?> điểm</span>
                    <?php else: ?>
                      <span class="text-muted">Tích điểm khi đơn hoàn thành</span>
                    <?php endif; ?>
                    <?php if ((int)($o['diem_su_dung'] ?? 0) > 0): ?>
                      <span class="text-muted">· Đã dùng <?= number_format((int)($o['diem_su_dung'] ?? 0), 0, ',', '.') ?> điểm</span>
                    <?php endif; ?>
                  </div>
                  <div class="order-card-total">Thành tiền: <strong><?= vnd($o['tong_tien'] ?? 0) ?></strong></div>
                  <?php if ($latestAftercare): ?><p class="mb-0 small"><span class="badge text-bg-light border">Hậu mãi · <?= h(CustomerAftercare::status($latestAftercare)) ?></span></p><?php endif; ?>
                  <?php if ((int)($o['commerce_refunded_amount'] ?? 0)>0): ?>
                    <p class="mb-0 small fw-semibold text-success">Đã ghi nhận hoàn <?= vnd($o['commerce_refunded_amount']) ?>. Xem chi tiết tại Lịch sử và hậu mãi.</p>
                  <?php endif; ?>
                  <div class="order-card-actions">
                    <a class="btn btn-sm btn-outline-success" href="<?= h($trackingUrl) ?>">Lịch sử và hậu mãi</a>
                    <?php if ($tabKey === 'hoan_thanh' && !$latestAftercare): ?>
                      <a class="btn btn-sm btn-outline-success" href="<?= h($orderAftercareUrl . '#aftercare-request-form') ?>">Gửi yêu cầu đổi trả</a>
                    <?php endif; ?>
                    <?php if ($tabKey === 'hoan_thanh'): ?>
                      <a class="btn btn-sm btn-outline-secondary" href="<?= h(BASE_URL . '/index.php?r=doi_tra_hoan_tien') ?>">Hỗ trợ đổi trả</a>
                    <?php endif; ?>
                    <?php if (!empty($actions['pay_qr'])): ?>
                      <a class="btn btn-sm btn-success" href="<?= BASE_URL ?>/index.php?r=camon&ma_hoa_don=<?= urlencode($orderId) ?>">Mở QR chuyển khoản</a>
                    <?php endif; ?>
                    <?php if (!empty($actions['pay_vnpay'])): ?>
                      <a class="btn btn-sm btn-warning" href="<?= BASE_URL ?>/index.php?r=vnpay_repay&order_id=<?= urlencode($orderId) ?>">Thanh toán VNPAY</a>
                    <?php endif; ?>
                    <?php if (!empty($o['items'])): ?>
                      <form method="post" action="<?= h($orderTabUrl($orderTab, (int)$orderPage['page'])) ?>">
                        <input type="hidden" name="security_token" value="<?= h($accountSecurityToken) ?>">
                        <input type="hidden" name="reorder" value="<?= h($orderId) ?>">
                        <button type="submit" class="btn btn-sm btn-success">Thêm tất cả vào giỏ</button>
                      </form>
                    <?php endif; ?>
                    <?php if (!empty($actions['cancel'])): ?>
                      <details class="order-cancel">
                        <summary class="btn btn-sm btn-outline-danger">Hủy đơn</summary>
                        <form method="post" action="<?= BASE_URL ?>/index.php?r=huydonhang" class="order-cancel-form" onsubmit="return confirm('Bạn chắc chắn muốn hủy đơn hàng này?');">
                          <input type="hidden" name="ma_hoa_don" value="<?= h($orderId) ?>">
                          <input type="hidden" name="commerce_csrf" value="<?= h(CommerceCsrf::token()) ?>">
                          <label class="visually-hidden" for="cancel-reason-<?= h($orderId) ?>">Lý do hủy đơn</label>
                          <select class="form-select form-select-sm" id="cancel-reason-<?= h($orderId) ?>" name="ly_do_huy" required>
                            <option value="">Chọn lý do hủy đơn</option>
                            <?php foreach (($cancelReasonOptions ?? []) as $value => $label): ?>
                              <option value="<?= h((string)$value) ?>"><?= h((string)$label) ?></option>
                            <?php endforeach; ?>
                          </select>
                          <textarea class="form-control form-control-sm" name="ly_do_huy_bo_sung" rows="2" placeholder="Ghi chú thêm cho lý do hủy (nếu có)"></textarea>
                          <button type="submit" class="btn btn-sm btn-danger">Xác nhận hủy</button>
                        </form>
                      </details>
                    <?php endif; ?>
                  </div>
                </footer>
              </article>
            <?php endforeach; ?>
          </div>

          <?php if ((int)$orderPage['pages'] > 1): ?>
            <nav class="order-pagination" aria-label="Phân trang đơn hàng">
              <?php $currentPage = (int)$orderPage['page']; $lastPage = (int)$orderPage['pages']; ?>
              <?php if ($currentPage > 1): ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?= h($orderTabUrl($orderTab, $currentPage - 1)) ?>">‹ Trước</a>
              <?php endif; ?>
              <span class="order-pagination-info">Trang <?= $currentPage ?>/<?= $lastPage ?> · <?= number_format((int)$orderPage['matched'], 0, ',', '.') ?> đơn</span>
              <?php if ($currentPage < $lastPage): ?>
                <a class="btn btn-sm btn-outline-secondary" href="<?= h($orderTabUrl($orderTab, $currentPage + 1)) ?>">Sau ›</a>
              <?php endif; ?>
            </nav>
          <?php endif; ?>
        <?php endif; ?>
        </div>
      </div>

      <div class="tab-pane fade" id="tab-cart" role="tabpanel" aria-labelledby="btn-tab-cart">
        <header class="account-pane-heading">
          <h2>Giỏ hàng của tôi</h2>
          <p>Xem lại những sản phẩm bạn đã chọn.</p>
        </header>
        <?php if (empty($cartItems)): ?>
          <?php $renderAccountEmpty('Giỏ hàng đang trống', 'Khám phá các sản phẩm cho quy trình chăm sóc da của bạn.', 'Khám phá sản phẩm', $accountShopUrl); ?>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle">
              <thead>
                <tr>
                  <th>Sản phẩm</th>
                  <th>Số lượng</th>
                  <th>Đơn giá</th>
                  <th>Tạm tính</th>
                </tr>
              </thead>
              <tbody>
                <?php $cartTotal = 0; ?>
                <?php foreach ($cartItems as $it): ?>
                  <?php
                    $gia = (int)($it['gia_ban'] ?? 0);
                    $qty = (int)($it['so_luong'] ?? 0);
                    $lineTotal = $gia * $qty;
                    $cartTotal += $lineTotal;
                  ?>
                  <tr>
                    <td><?= h($it['ten_san_pham'] ?? ('SP #' . ($it['ma_san_pham'] ?? ''))) ?></td>
                    <td><?= $qty ?></td>
                    <td><?= vnd($gia) ?></td>
                    <td><?= vnd($lineTotal) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
              <tfoot>
                <tr>
                  <th colspan="3" class="text-end">Tổng</th>
                  <th><?= vnd($cartTotal) ?></th>
                </tr>
              </tfoot>
            </table>
          </div>
          <a class="btn btn-brand" href="<?= BASE_URL ?>/index.php?r=giohang">Checkout</a>
        <?php endif; ?>
      </div>

      <div class="tab-pane fade" id="tab-skin" role="tabpanel">
        <div class="border rounded-3 p-3 mb-3 bg-white shadow-sm">
          <h2 class="h5 text-success mb-1">Hồ sơ Làn da của tôi</h2>
          <p class="small text-muted mb-0">Thông tin cá nhân hóa bên dưới chỉ thuộc tài khoản của bạn.</p>
        </div>
        <div class="alert alert-light border mb-3">
          Hồ sơ làn da được cập nhật từ thông tin bạn đã chia sẻ.
        </div>

        <div class="row g-3 mb-4">
          <div class="col-md-6 col-xl-3">
            <div class="profile-stat h-100">
              <div class="label">Loại da</div>
              <?php
                $rawSkinProfileType = trim((string)($skinProfile['loai_da'] ?? ''));
                $canonicalSkinTypeVal = 'unknown';

                if (class_exists('GoiYContentBased')) {
                    $tempEngine = new GoiYContentBased(null);
                    $canonicalSkinTypeVal = $tempEngine->canonicalSkinType($rawSkinProfileType);
                } else {
                    $possibleModelPaths = [
                        __DIR__ . '/../../backend/app/models/GoiYContentBased.php',
                        __DIR__ . '/../../../backend/app/models/GoiYContentBased.php',
                        dirname(__DIR__, 3) . '/backend/app/models/GoiYContentBased.php',
                        dirname(__DIR__, 2) . '/app/models/GoiYContentBased.php'
                    ];
                    foreach ($possibleModelPaths as $pmp) {
                        if (file_exists($pmp)) {
                            require_once $pmp;
                            break;
                        }
                    }
                    if (class_exists('GoiYContentBased')) {
                        $tempEngine = new GoiYContentBased(null);
                        $canonicalSkinTypeVal = $tempEngine->canonicalSkinType($rawSkinProfileType);
                    }
                }

                if ($canonicalSkinTypeVal === 'unknown' && $rawSkinProfileType !== '') {
                    $sNorm = mb_strtolower($rawSkinProfileType, 'UTF-8');
                    if (mb_strpos($sNorm, 'dầu') !== false || mb_strpos($sNorm, 'dau') !== false || mb_strpos($sNorm, 'oily') !== false) {
                        $canonicalSkinTypeVal = 'oily';
                    } elseif (mb_strpos($sNorm, 'khô') !== false || mb_strpos($sNorm, 'kho') !== false || mb_strpos($sNorm, 'dry') !== false) {
                        $canonicalSkinTypeVal = 'dry';
                    } elseif (mb_strpos($sNorm, 'hỗn hợp') !== false || mb_strpos($sNorm, 'hon hop') !== false || mb_strpos($sNorm, 'combination') !== false) {
                        $canonicalSkinTypeVal = 'combination';
                    } elseif (mb_strpos($sNorm, 'thường') !== false || mb_strpos($sNorm, 'thuong') !== false || mb_strpos($sNorm, 'normal') !== false) {
                        $canonicalSkinTypeVal = 'normal';
                    }
                }

                $displaySkinTypeHoso = '';
                if ($canonicalSkinTypeVal === 'oily') $displaySkinTypeHoso = 'Da dầu';
                elseif ($canonicalSkinTypeVal === 'dry') $displaySkinTypeHoso = 'Da khô';
                elseif ($canonicalSkinTypeVal === 'combination') $displaySkinTypeHoso = 'Da hỗn hợp';
                elseif ($canonicalSkinTypeVal === 'normal') $displaySkinTypeHoso = 'Da thường';
                else $displaySkinTypeHoso = 'Chưa xác định';
              ?>
              <div class="value">
                <?= h($displaySkinTypeHoso) ?>
                <button type="button" class="badge bg-light text-success border ms-1 fw-normal text-decoration-none btn p-1" data-bs-toggle="modal" data-bs-target="#quickUpdateSkinTypeModal" style="font-size: 0.72rem;">
                  <i class="fa-solid fa-pen-to-square me-1"></i>Cập nhật loại da
                </button>
              </div>
            </div>
          </div>
          <div class="col-md-6 col-xl-3">
            <div class="profile-stat h-100">
              <div class="label">Mức độ nhạy cảm</div>
              <div class="value"><?= h($skinCurrentState['muc_do_nhay_cam'] ?? ($skinProfile['muc_do_nhay_cam'] ?? 'Chưa có dữ liệu')) ?></div>
            </div>
          </div>
          <div class="col-md-6 col-xl-3">
            <div class="profile-stat h-100">
              <div class="label">Mục tiêu chăm sóc</div>
              <div class="value"><?= h($skinCurrentState['muc_tieu_cham_soc'] ?? ($skinProfile['muc_tieu_cham_soc'] ?? 'Chưa có dữ liệu')) ?></div>
            </div>
          </div>
          <div class="col-md-6 col-xl-3">
            <div class="profile-stat h-100">
              <div class="label">Ngân sách trung bình</div>
              <div class="value"><?= h($formattedBudget) ?></div>
            </div>
          </div>
        </div>

        <div class="profile-account-notice mb-4 d-flex align-items-center justify-content-between gap-3 flex-wrap">
          <div>
            <strong class="d-block mb-1">Chọn cách cập nhật phù hợp với bạn</strong>
            <span class="small">Khảo sát đầy đủ tạo lại hồ sơ nền; khảo sát nhanh chỉ cập nhật tình trạng da hiện tại trong khoảng 1 phút.</span>
            <?php if (!empty($latestQuickSkinUpdate['updated_at_display'])): ?>
              <span class="d-block small mt-1 text-muted">Lần cập nhật nhanh gần nhất: <?= h((string)$latestQuickSkinUpdate['updated_at_display']) ?></span>
            <?php endif; ?>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-brand" href="<?= BASE_URL ?>/index.php?r=khaosatnhanh"><i class="fa-solid fa-bolt me-1"></i> Cập nhật nhanh</a>
            <a class="btn btn-outline-brand" href="<?= BASE_URL ?>/index.php?r=khaosat">Khảo sát đầy đủ</a>
          </div>
        </div>

        <?php if (!empty($quickSkinHistory)): ?>
          <details class="border rounded-3 bg-white mb-4 p-3">
            <summary class="fw-bold text-success" style="cursor:pointer">Lịch sử cập nhật nhanh</summary>
            <div class="table-responsive mt-3">
              <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Thời gian</th><th>Mức kích ứng</th><th>Mục tiêu</th><th>Ngân sách</th></tr></thead>
                <tbody>
                <?php foreach ($quickSkinHistory as $historyItem): ?>
                  <tr>
                    <td><?= h((string)($historyItem['updated_at_display'] ?? '')) ?></td>
                    <td><?= h((string)($historyItem['sensitivity'] ?? '')) ?></td>
                    <td><?= h((string)($historyItem['goal'] ?? '')) ?></td>
                    <td><?= !empty($historyItem['budget']) ? h(number_format((int)$historyItem['budget'], 0, ',', '.') . 'đ') : '—' ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </details>
        <?php endif; ?>

        <div class="row g-3 mb-4">
          <div class="col-lg-6">
            <div class="border rounded-3 p-3 bg-white h-100">
              <h6 class="mb-3">Vấn đề da và tình trạng hiện tại</h6>
              <div class="mb-3">
                <div class="small text-muted mb-2">Vấn đề da đang gặp phải</div>
                <?= $renderTagList($surveySkinIssues, 'Chưa có dữ liệu vấn đề da') ?>
              </div>
              <div>
                <div class="small text-muted mb-2">Tình trạng đặc biệt</div>
                <?= $renderTagList($surveySpecialStates, 'Chưa ghi nhận tình trạng đặc biệt') ?>
              </div>
            </div>
          </div>

          <div class="col-lg-6">
            <div class="border rounded-3 p-3 bg-white h-100">
              <h6 class="mb-3">Ưu tiên khi chọn sản phẩm</h6>
              <div class="mb-3">
                <div class="small text-muted mb-2">Kết cấu yêu thích</div>
                <?= $renderTagList($surveyTextures, 'Không chọn / Mọi kết cấu') ?>
              </div>
              <div class="mb-3">
                <div class="small text-muted mb-2">Hoạt chất quan tâm</div>
                <?= $renderTagList($surveyIngredients, 'Không có / Không quan tâm') ?>
              </div>
              <div>
                <div class="small text-muted mb-2">Thành phần muốn tránh</div>
                <?= $renderTagList($surveyAvoidIngredients, 'Không có / Không quan tâm') ?>
              </div>
            </div>
          </div>

          <div class="col-lg-6">
            <div class="border rounded-3 p-3 bg-white h-100">
              <h6 class="mb-3">Xuất xứ & Thương hiệu ưu tiên</h6>
              <div class="mb-3">
                <div class="small text-muted mb-2">Xuất xứ ưu tiên</div>
                <?= $renderTagList($surveyPreferredCountries, 'Không có / Không quan tâm') ?>
              </div>
              <div>
                <div class="small text-muted mb-2">Thương hiệu ưu tiên</div>
                <?= $renderTagList($surveyPreferredBrands, 'Không có / Không quan tâm') ?>
              </div>
            </div>
          </div>

          <div class="col-lg-6">
            <div class="border rounded-3 p-3 bg-white h-100">
              <h6 class="mb-3">Thông tin khảo sát đã lưu</h6>
              <div class="row g-3">
                <div class="col-sm-6">
                  <div class="small text-muted">Giới tính</div>
                  <div class="fw-semibold"><?= h($khachHang['gioi_tinh'] ?? 'Chưa có dữ liệu') ?></div>
                </div>
                <div class="col-sm-6">
                  <div class="small text-muted">Năm sinh</div>
                  <div class="fw-semibold"><?= h($khachHang['nam_sinh'] ?? 'Chưa có dữ liệu') ?></div>
                </div>
              </div>
            </div>
          </div>
        </div>
</div>

      <!-- TAB VÍ VOUCHER -->
      <div class="tab-pane fade" id="tab-vouchers" role="tabpanel" style="display: none;">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="fw-bold mb-0 text-dark">
            <i class="fas fa-wallet text-success me-2"></i>Ví Voucher của tôi
          </h5>
          <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1.5 fw-semibold" style="font-size: 0.82rem;">
            <?= count($customerVouchers) ?> voucher
          </span>
        </div>

        <?php if (!empty($tierVoucherRules)): ?>
          <section class="profile-account-notice mb-3" aria-labelledby="tier-vouchers-title">
            <h6 class="fw-bold" id="tier-vouchers-title">Voucher lên hạng</h6>
            <p class="small mb-2">Mỗi hạng được lưu một lần trong 30 ngày từ ngày đạt hạng. Voucher dùng được trong 7 ngày sau khi lưu.</p>
            <?php foreach ($tierVoucherRules as $tierKey => $rule): ?>
              <?php
                $earnedAt = $tierEarnedAt[$tierKey] ?? null;
                $deadline = $earnedAt !== null ? $earnedAt + $tierVoucherClaimWindow : null;
                $qualifies = $completedOrderSpend >= $rule['spend'] && $completedOrderCount >= $rule['orders'];
              ?>
              <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-top py-2">
                <div>
                  <strong><?= h($rule['label']) ?> · Giảm <?= h(vnd($rule['discount'])) ?></strong>
                  <div class="small">Cho đơn từ <?= h(vnd($rule['minimum'])) ?></div>
                </div>
                <?php if (isset($tierVouchers[$tierKey])): ?>
                  <span class="small">Đã lưu vào ví</span>
                <?php elseif ($deadline !== null && $deadline > $tierVoucherNow): ?>
                  <form method="post" action="<?= h(BASE_URL . '/index.php?r=hoso#tab-vouchers') ?>" class="d-flex flex-wrap align-items-center gap-2 mb-0">
                    <span class="small">Lưu trước <?= h(date('d/m/Y H:i', $deadline)) ?></span>
                    <input type="hidden" name="security_token" value="<?= h($accountSecurityToken) ?>">
                    <button class="btn btn-brand btn-sm" name="claim_tier_voucher" value="<?= h($tierKey) ?>">Lưu voucher</button>
                  </form>
                <?php else: ?>
                  <span class="small"><?= $deadline !== null ? 'Đã hết hạn lưu' : ($qualifies ? 'Thiếu ngày hoàn tất đơn để xác định hạn lưu' : 'Chưa đạt hạng') ?></span>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </section>
        <?php endif; ?>
        <?php if (empty($customerVouchers)): ?>
          <?php $renderAccountEmpty('Ví voucher đang trống', 'Xem video tư vấn SYNA 3D trên trang sản phẩm để tham gia thử thách nhận voucher.', 'Khám phá sản phẩm có video', $accountShopUrl); ?>
        <?php else: ?>
          <div class="row g-3">
            <?php foreach ($customerVouchers as $cv): ?>
              <?php
                $cvStatus = strtoupper((string)($cv['status'] ?? 'AVAILABLE'));
                $isAvailable = ($cvStatus === 'AVAILABLE');
                $isUsed = ($cvStatus === 'USED');
                $isExpired = ($cvStatus === 'EXPIRED');

                $statusBadgeClass = $isAvailable ? 'bg-success text-white' : ($isUsed ? 'bg-secondary text-white' : 'bg-danger text-white');
                $statusText = $isAvailable ? 'Khả dụng' : ($isUsed ? 'Đã sử dụng' : 'Hết hạn');

                $discountDisplay = ($cv['discount_type'] ?? '') === 'percentage'
                  ? 'Giảm ' . (float)$cv['discount_value'] . '%'
                  : 'Giảm ' . number_format((float)$cv['discount_value'], 0, ',', '.') . 'đ';
              ?>
              <div class="col-md-6 col-lg-4">
                <div class="card h-100 border rounded-3 shadow-sm overflow-hidden" style="border-color: #E2E8F0 !important; background: #ffffff;">
                  <div class="card-header bg-light border-bottom d-flex justify-content-between align-items-center py-2 px-3">
                    <span class="badge <?= $statusBadgeClass ?> px-2 py-1 fw-bold text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.03em;">
                      <?= $statusText ?>
                    </span>
                    <small class="text-muted" style="font-size: 0.72rem;">
                      Nhận: <?= h($cv['claimed_at'] ?? $cv['created_at'] ?? '') ?>
                    </small>
                  </div>
                  <div class="card-body p-3 d-flex flex-column justify-content-between">
                    <div>
                      <h6 class="fw-bold text-dark mb-1" style="font-size: 0.95rem;">
                        <?= h($cv['campaign_name'] ?? 'Voucher thưởng Syna 3D') ?>
                      </h6>
                      <div class="fs-5 fw-bold text-success mb-2">
                        <?= $discountDisplay ?>
                        <?php if (!empty($cv['max_discount_amount'])): ?>
                          <span class="small text-muted fw-normal" style="font-size: 0.78rem;">
                            (Tối đa <?= number_format((float)$cv['max_discount_amount'], 0, ',', '.') ?>đ)
                          </span>
                        <?php endif; ?>
                      </div>

                      <div class="p-2 rounded bg-light border mb-2 d-flex justify-content-between align-items-center">
                        <span class="font-monospace fw-bold text-dark user-select-all text-break me-2" style="font-size: 0.95rem; letter-spacing: 0.05em;">
                          <?= h($cv['voucher_code'] ?? '') ?>
                        </span>
                        <button type="button" class="btn btn-sm btn-outline-success py-0.5 px-2" style="font-size: 0.72rem;" onclick="navigator.clipboard.writeText('<?= h($cv['voucher_code'] ?? '') ?>'); this.textContent = 'Đã chép!'; setTimeout(() => this.innerHTML = '<i class=\'fas fa-copy\'></i> Chép', 1500);">
                          <i class="fas fa-copy"></i> Chép
                        </button>
                      </div>

                      <ul class="list-unstyled small text-muted mb-0" style="font-size: 0.78rem; line-height: 1.6;">
                        <?php if (!empty($cv['min_order_amount'])): ?>
                          <li><i class="fas fa-shopping-bag me-1 text-secondary"></i> Đơn tối thiểu: <?= number_format((float)$cv['min_order_amount'], 0, ',', '.') ?>đ</li>
                        <?php endif; ?>
                        <?php if (!empty($cv['end_date'])): ?>
                          <li><i class="fas fa-clock me-1 text-secondary"></i> Hạn dùng: <?= h($cv['end_date']) ?></li>
                        <?php endif; ?>
                        <li><i class="fas <?= !empty($cv['is_tier_voucher']) ? 'fa-medal' : 'fa-tv' ?> me-1 text-secondary"></i> Nguồn gốc: <?= !empty($cv['is_tier_voucher']) ? 'Lên hạng thành viên' : 'Xem video Syna 3D' ?></li>
                        <?php if (!empty($cv['is_tier_voucher']) && $isAvailable): ?>
                          <li>Sao chép mã rồi nhập ở bước thanh toán.</li>
                        <?php endif; ?>
                      </ul>
                    </div>

                    <?php if ($isAvailable): ?>
                      <div class="mt-3 pt-2 border-top">
                        <a href="<?= BASE_URL ?>/index.php?r=tatca" class="btn btn-outline-success btn-sm w-100 fw-semibold" style="font-size: 0.8rem; border-radius: 6px;">
                          Dùng ngay tại cửa hàng
                        </a>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="phoneVerificationModal" tabindex="-1" aria-labelledby="phoneVerificationModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-1">
        <div>
          <h2 class="modal-title h5 mb-1" id="phoneVerificationModalLabel">Xác minh số điện thoại</h2>
          <p class="phone-otp-note mb-0">Mã xác minh có hiệu lực trong tối đa 10 phút.</p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body pt-3">
        <form id="phoneOtpSendForm" class="phone-otp-step" novalidate>
          <input type="hidden" name="security_token" value="<?= h($accountSecurityToken) ?>">
          <label class="form-label" for="phoneOtpNumber">Số điện thoại mới</label>
          <input class="form-control" id="phoneOtpNumber" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="Ví dụ: 0876927794" value="<?= h($currentPhone) ?>" required>
          <p class="phone-otp-note mt-2 mb-3">Dùng số di động Việt Nam bắt đầu bằng 03, 05, 07, 08 hoặc 09.</p>
          <button class="btn btn-brand w-100 mt-2" type="submit" <?= $phoneOtpConfigured ? '' : 'disabled' ?>>Gửi mã qua SMS</button>
          <?php if (!$phoneOtpConfigured): ?>
            <p class="small text-warning-emphasis mt-3 mb-0">Dịch vụ gửi SMS hiện chưa sẵn sàng.</p>
          <?php endif; ?>
        </form>

        <form id="phoneOtpVerifyForm" class="phone-otp-step" hidden novalidate>
          <input type="hidden" name="security_token" value="<?= h($accountSecurityToken) ?>">
          <p class="phone-otp-note mb-3">Nhập mã đã gửi đến <strong id="phoneOtpMaskedTarget"></strong>. Không chia sẻ mã này với bất kỳ ai.</p>
          <label class="form-label" for="phoneOtpCode">Mã OTP</label>
          <input class="form-control phone-otp-code" id="phoneOtpCode" name="otp" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10" pattern="[0-9]{4,10}" required>
          <button class="btn btn-brand w-100 mt-3" type="submit">Xác nhận và cập nhật</button>
          <div class="d-flex align-items-center justify-content-between gap-3 mt-3">
            <button class="btn btn-link p-0 text-decoration-none" id="phoneOtpEditNumber" type="button">Nhập lại số</button>
            <button class="btn btn-link p-0 text-decoration-none" id="phoneOtpResend" type="button" disabled>Gửi lại sau 60 giây</button>
          </div>
        </form>
        <p id="phoneOtpMessage" class="small mt-3 mb-0" role="status" aria-live="polite"></p>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="shippingAddressModal" tabindex="-1" aria-labelledby="shippingAddressModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-1">
        <h2 class="modal-title h5" id="shippingAddressModalLabel">Thêm địa chỉ mới</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <form id="shippingAddressForm" novalidate>
        <input type="hidden" name="mode" value="shipping_address">
        <div class="modal-body pt-3">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label" for="shippingPhone">Số điện thoại</label>
              <input class="form-control" id="shippingPhone" name="phone" type="tel" autocomplete="tel" placeholder="0901234567" required>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="shippingReceiverName">Họ và tên người nhận</label>
              <input class="form-control" id="shippingReceiverName" name="receiver_name" type="text" autocomplete="name" value="<?= h((string)($khachHang['ho_ten'] ?? $account['ho_ten'] ?? '')) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="shippingProvince">Tỉnh / Thành phố</label>
              <input class="form-control" id="shippingProvince" name="province" type="text" autocomplete="address-level1" placeholder="Ví dụ: TP. Hồ Chí Minh" required>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="shippingWard">Phường / Xã</label>
              <input class="form-control" id="shippingWard" name="ward" type="text" autocomplete="address-level3" placeholder="Ví dụ: Phường Bảy Hiền" required>
            </div>
            <div class="col-12">
              <label class="form-label" for="shippingStreet">Số nhà + Tên đường</label>
              <input class="form-control" id="shippingStreet" name="street" type="text" autocomplete="street-address" placeholder="Ví dụ: 45B Đồng Đen" required>
              <p class="address-modal-note mt-2 mb-0">Nhập đủ Tỉnh/TP và Phường/Xã trước khi lưu địa chỉ chi tiết.</p>
            </div>
            <div class="col-12">
              <span class="form-label d-block">Loại địa chỉ</span>
              <div class="address-type-options">
                <input id="addressTypeHome" type="radio" name="address_type" value="home" checked><label for="addressTypeHome">Nhà riêng</label>
                <input id="addressTypeCompany" type="radio" name="address_type" value="company"><label for="addressTypeCompany">Công ty</label>
              </div>
            </div>
            <div class="col-12">
              <div class="form-check form-switch">
                <input class="form-check-input" id="shippingDefault" name="is_default" type="checkbox" value="1" <?= empty($shippingAddresses) ? 'checked' : '' ?>>
                <label class="form-check-label" for="shippingDefault">Đặt làm địa chỉ mặc định</label>
              </div>
            </div>
          </div>
          <p id="shippingAddressMsg" class="small mt-3 mb-0" role="status" aria-live="polite"></p>
        </div>
        <div class="modal-footer border-0 pt-1">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
          <button type="submit" class="btn btn-brand">Lưu địa chỉ</button>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="modal fade" id="quickUpdateSkinTypeModal" tabindex="-1" aria-labelledby="quickUpdateSkinTypeModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header">
        <h5 class="modal-title fs-6 fw-bold" id="quickUpdateSkinTypeModalLabel"><i class="fa-solid fa-droplet me-2 text-success"></i>Cập nhật loại da</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <form id="quickUpdateSkinTypeForm">
        <div class="modal-body">
          <p class="text-muted small mb-3">Chỉ cập nhật Loại da của bạn. Các thông tin khảo sát khác (mục tiêu, thành phần tránh, v.v.) sẽ được giữ nguyên không thay đổi.</p>
          <div class="mb-3">
            <label for="modalSkinTypeSelect" class="form-label fw-semibold">Chọn loại da chính xác của bạn:</label>
            <select class="form-select" id="modalSkinTypeSelect" name="loai_da" required>
              <option value="">-- Chọn loại da --</option>
              <option value="Da dầu / Hỗn hợp thiên dầu" <?= $canonicalSkinTypeVal === 'oily' ? 'selected' : '' ?>>Da dầu / Hỗn hợp thiên dầu</option>
              <option value="Da khô / Hỗn hợp thiên khô" <?= $canonicalSkinTypeVal === 'dry' ? 'selected' : '' ?>>Da khô / Hỗn hợp thiên khô</option>
              <option value="Da hỗn hợp" <?= $canonicalSkinTypeVal === 'combination' ? 'selected' : '' ?>>Da hỗn hợp</option>
              <option value="Da thường / Không có vấn đề đặc biệt" <?= $canonicalSkinTypeVal === 'normal' ? 'selected' : '' ?>>Da thường / Không có vấn đề đặc biệt</option>
            </select>
          </div>
          <div id="quickUpdateSkinTypeMsg" class="small mt-2"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
          <button type="submit" class="btn btn-brand">Lưu thay đổi</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
(function () {
  const sendForm = document.getElementById('phoneOtpSendForm');
  const verifyForm = document.getElementById('phoneOtpVerifyForm');
  const message = document.getElementById('phoneOtpMessage');
  const target = document.getElementById('phoneOtpMaskedTarget');
  const editButton = document.getElementById('phoneOtpEditNumber');
  const resendButton = document.getElementById('phoneOtpResend');
  const modal = document.getElementById('phoneVerificationModal');
  if (!sendForm || !verifyForm || !message || !target || !editButton || !resendButton) return;

  let resendTimer = 0;
  let retryAfter = 0;
  let submitting = false;

  function showMessage(text, tone) {
    message.textContent = text || '';
    message.className = 'small mt-3 mb-0 ' + (tone === 'success' ? 'text-success' : tone === 'muted' ? 'text-muted' : 'text-danger');
  }

  function setBusy(form, busy, busyLabel) {
    const button = form.querySelector('button[type="submit"]');
    if (!button) return;
    if (!button.dataset.label) button.dataset.label = button.textContent.trim();
    button.disabled = busy;
    button.textContent = busy ? busyLabel : button.dataset.label;
  }

  function startCountdown(seconds) {
    window.clearInterval(resendTimer);
    retryAfter = Math.max(0, Number(seconds) || 0);
    const paint = function () {
      resendButton.disabled = retryAfter > 0;
      resendButton.textContent = retryAfter > 0 ? 'Gửi lại sau ' + retryAfter + ' giây' : 'Gửi lại mã';
      if (retryAfter <= 0) window.clearInterval(resendTimer);
      retryAfter -= 1;
    };
    paint();
    resendTimer = window.setInterval(paint, 1000);
  }

  async function submitForm(url, form) {
    const response = await fetch(url, {
      method: 'POST',
      body: new FormData(form),
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    });
    let data = {};
    try { data = await response.json(); } catch (error) {}
    if (!response.ok || !data.ok) {
      const failure = new Error(data.message || 'Không thể hoàn tất yêu cầu.');
      failure.retryAfter = data.retry_after || 0;
      throw failure;
    }
    return data;
  }

  sendForm.addEventListener('submit', async function (event) {
    event.preventDefault();
    if (submitting || sendForm.querySelector('button[type="submit"]').disabled) return;
    if (!sendForm.checkValidity()) {
      sendForm.reportValidity();
      return;
    }
    submitting = true;
    setBusy(sendForm, true, 'Đang gửi mã...');
    showMessage('Đang gửi mã xác minh...', 'muted');
    try {
      const data = await submitForm('<?= BASE_URL ?>/index.php?r=gui_otp_dien_thoai', sendForm);
      target.textContent = (data.masked_phone || 'số điện thoại của bạn') + ' qua SMS';
      verifyForm.reset();
      sendForm.hidden = true;
      verifyForm.hidden = false;
      showMessage(data.message || 'Mã OTP đã được gửi.', 'success');
      startCountdown(data.retry_after || 60);
      document.getElementById('phoneOtpCode')?.focus();
    } catch (error) {
      showMessage(error.message, 'error');
      if (error.retryAfter) startCountdown(error.retryAfter);
    } finally {
      submitting = false;
      setBusy(sendForm, false, '');
    }
  });

  verifyForm.addEventListener('submit', async function (event) {
    event.preventDefault();
    if (submitting) return;
    if (!verifyForm.checkValidity()) {
      verifyForm.reportValidity();
      return;
    }
    submitting = true;
    setBusy(verifyForm, true, 'Đang xác minh...');
    showMessage('Đang xác minh mã OTP...', 'muted');
    try {
      const data = await submitForm('<?= BASE_URL ?>/index.php?r=xac_minh_otp_dien_thoai', verifyForm);
      const summary = document.getElementById('accountPhoneSummary');
      if (summary) summary.textContent = (data.masked_phone || data.phone) + ' · Đã xác minh';
      const trigger = document.querySelector('[data-bs-target="#phoneVerificationModal"]');
      if (trigger) trigger.textContent = 'Cập nhật';
      showMessage(data.message || 'Đã cập nhật số điện thoại.', 'success');
      window.setTimeout(function () {
        if (window.bootstrap?.Modal) window.bootstrap.Modal.getOrCreateInstance(modal).hide();
      }, 650);
    } catch (error) {
      showMessage(error.message, 'error');
      document.getElementById('phoneOtpCode')?.select();
    } finally {
      submitting = false;
      setBusy(verifyForm, false, '');
    }
  });

  editButton.addEventListener('click', function () {
    if (submitting) return;
    verifyForm.hidden = true;
    sendForm.hidden = false;
    showMessage('', 'muted');
    sendForm.querySelector('input[name="phone"]')?.focus();
  });

  resendButton.addEventListener('click', function () {
    if (resendButton.disabled) return;
    sendForm.requestSubmit();
  });

  modal?.addEventListener('hidden.bs.modal', function () {
    window.clearInterval(resendTimer);
    verifyForm.reset();
    verifyForm.hidden = true;
    sendForm.hidden = false;
    showMessage('', 'muted');
  });
})();

(function () {
  const form = document.getElementById('shippingAddressForm');
  const msgEl = document.getElementById('shippingAddressMsg');
  if (!form || !msgEl) return;

  form.addEventListener('submit', async function (event) {
    event.preventDefault();
    if (!form.checkValidity()) {
      form.classList.add('was-validated');
      msgEl.textContent = 'Vui lòng điền đầy đủ các trường bắt buộc.';
      msgEl.className = 'small mt-3 mb-0 text-danger';
      return;
    }

    const submitButton = form.querySelector('button[type="submit"]');
    submitButton.disabled = true;
    msgEl.textContent = 'Đang lưu địa chỉ...';
    msgEl.className = 'small mt-3 mb-0 text-muted';

    try {
      const response = await fetch('<?= BASE_URL ?>/index.php?r=capnhatthongtin', {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });
      const data = await response.json();
      if (!response.ok || !data.ok) {
        msgEl.textContent = data.message || 'Chưa thể lưu địa chỉ.';
        msgEl.className = 'small mt-3 mb-0 text-danger';
        submitButton.disabled = false;
        return;
      }
      msgEl.textContent = data.message || 'Đã thêm địa chỉ giao hàng.';
      msgEl.className = 'small mt-3 mb-0 text-success';
      history.replaceState(null, '', '#tab-address');
      setTimeout(function () { window.location.reload(); }, 450);
    } catch (error) {
      msgEl.textContent = 'Kết nối thất bại. Vui lòng thử lại.';
      msgEl.className = 'small mt-3 mb-0 text-danger';
      submitButton.disabled = false;
    }
  });
})();

(function () {
  const form = document.getElementById('accountInfoForm');
  const msgEl = document.getElementById('accountInfoMsg');
  if (!form || !msgEl) return;
  const birthday = form.elements.ngay_sinh;
  const birthdayHint = document.getElementById('profileBirthdayHint');
  let savedBirthday = birthday.defaultValue;

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    msgEl.textContent = 'Đang lưu...';
    msgEl.className = 'small text-muted';

    try {
      const body = new FormData(form);
      // An untouched blank date must not erase a legacy year.
      if (!birthday.value && !savedBirthday) body.delete('ngay_sinh');
      const res = await fetch('<?= BASE_URL ?>/index.php?r=capnhatthongtin', {
        method: 'POST',
        body,
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });

      const data = await res.json();
      if (!res.ok || !data.ok) {
        msgEl.textContent = data.message || 'Không thể cập nhật thông tin.';
        msgEl.className = 'small text-danger';
        return;
      }

      msgEl.textContent = data.message || 'Đã cập nhật thông tin.';
      msgEl.className = 'small text-success';
      if (data.profile) {
        savedBirthday = data.profile.ngay_sinh || '';
        if (data.profile.ngay_sinh || data.profile.nam_sinh == null) birthdayHint.textContent = 'Không bắt buộc.';
      }
      const address = document.getElementById('profileSavedAddress');
      if (address) address.textContent = form.elements.dia_chi.value.trim() || 'Bạn chưa lưu địa chỉ giao hàng.';
      const newName = form.elements.ho_ten ? form.elements.ho_ten.value.trim() : '';
      if (newName) {
        document.querySelectorAll('[data-account-display-name]').forEach(function (el) { el.textContent = newName; });
      }
    } catch (err) {
      msgEl.textContent = 'Kết nối thất bại. Vui lòng thử lại.';
      msgEl.className = 'small text-danger';
    }
  });
})();

(function () {
  const form = document.getElementById('changePasswordForm');
  const msgEl = document.getElementById('changePasswordMsg');
  if (!form || !msgEl) return;

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    msgEl.textContent = 'Đang cập nhật...';
    msgEl.className = 'small text-muted';

    try {
      const res = await fetch('<?= BASE_URL ?>/index.php?r=doimatkhau', {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });

      const data = await res.json();
      if (!res.ok || !data.ok) {
        msgEl.textContent = data.message || 'Không thể đổi mật khẩu.';
        msgEl.className = 'small text-danger';
        return;
      }

      msgEl.textContent = data.message || 'Đổi mật khẩu thành công.';
      msgEl.className = 'small text-success';
      form.reset();
    } catch (err) {
      msgEl.textContent = 'Kết nối thất bại. Vui lòng thử lại.';
      msgEl.className = 'small text-danger';
    }
  });
})();

(function () {
  const form = document.getElementById('quickUpdateSkinTypeForm');
  const msgEl = document.getElementById('quickUpdateSkinTypeMsg');
  if (!form || !msgEl) return;

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    msgEl.textContent = 'Đang lưu...';
    msgEl.className = 'small text-muted';

    try {
      const targetUrl = 'index.php?r=capnhat_loaida';

      const res = await fetch(targetUrl, {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });

      let data = {};
      try {
        data = await res.json();
      } catch (jsonErr) {
        console.error('Non-JSON response:', jsonErr);
      }

      if (!res.ok || !data.ok) {
        msgEl.textContent = data.message || 'Không thể cập nhật loại da. Vui lòng kiểm tra lại trạng thái đăng nhập.';
        msgEl.className = 'small text-danger';
        return;
      }

      msgEl.textContent = data.message || 'Đã cập nhật loại da thành công!';
      msgEl.className = 'small text-success';
      setTimeout(function () {
        window.location.reload();
      }, 500);
    } catch (err) {
      console.error('Submit error:', err);
      msgEl.textContent = 'Kết nối thất bại. Vui lòng thử lại.';
      msgEl.className = 'small text-danger';
    }
  });
})();

window.switchHosoTab = function (targetId, evt) {
  if (evt) {
    if (typeof evt.preventDefault === 'function') evt.preventDefault();
    if (typeof evt.stopPropagation === 'function') evt.stopPropagation();
  }

  if (!targetId) return false;
  var cleanId = targetId.indexOf('#') === 0 ? targetId : '#' + targetId;
  var cleanPaneId = cleanId.replace('#', '');
  if (!document.getElementById(cleanPaneId)?.classList.contains('tab-pane')) return false;

  var buttons = document.querySelectorAll('#accountTabs .nav-link');
  buttons.forEach(function (btn) {
    var btnId = btn.id || '';
    if (btnId === 'btn-' + cleanPaneId || (btn.getAttribute('onclick') || '').indexOf(cleanPaneId) !== -1) {
      btn.classList.add('active');
      btn.setAttribute('aria-selected', 'true');
    } else if (btn.getAttribute('role') === 'tab') {
      btn.classList.remove('active');
      btn.setAttribute('aria-selected', 'false');
    }
  });

  var panes = document.querySelectorAll('.profile-hub__content > .tab-pane');
  panes.forEach(function (pane) {
    if (pane.id === cleanPaneId) {
      pane.classList.add('show', 'active');
      pane.style.display = 'block';
    } else {
      pane.classList.remove('show', 'active');
      pane.style.display = 'none';
    }
  });

  if (evt) {
    history.replaceState(null, '', cleanId);
  }

  return false;
};

document.addEventListener('DOMContentLoaded', function () {
  var hash = window.location.hash;
  var urlParams = new URLSearchParams(window.location.search);
  var tabParam = urlParams.get('tab');

  if (hash && hash.indexOf('#tab-') === 0) {
    window.switchHosoTab(hash);
    if (hash === '#tab-aftercare') {
      requestAnimationFrame(function () {
        document.getElementById('tab-aftercare')?.scrollIntoView({block: 'start', behavior: 'instant'});
      });
    }
  } else if (tabParam) {
    window.switchHosoTab('#tab-' + tabParam);
  }
});
</script>


