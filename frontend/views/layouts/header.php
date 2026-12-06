<?php
// backend/app/views/layouts/header.php
$menuCats = $menuCats ?? [];
$supportPhone = class_exists('SupportKnowledge') ? (SupportKnowledge::contact()['phone'] ?? '') : '';
$currentUser = current_user();
$currentRole = strtolower(trim((string)($currentUser['role'] ?? $currentUser['vai_tro'] ?? 'khach_hang')));
$accountDisplayName = trim((string)($currentUser['ho_ten'] ?? $currentUser['email'] ?? 'Bạn'));
$accountDisplayName = $accountDisplayName !== '' ? $accountDisplayName : 'Bạn';
$headerAvatar = account_avatar_url($currentUser ?? []);
$cartCount = 0;
foreach (($_SESSION['gio_hang'] ?? []) as $qty) {
  $cartCount += (int)$qty;
}
$siteLogoPath = dirname(__DIR__, 2) . '/public/assets/images/logo-header.webp';
$siteLogoVersion = is_file($siteLogoPath) ? (string)@filemtime($siteLogoPath) : '1';
$siteLogoUrl = BASE_URL . '/assets/images/logo-header.webp?v=' . rawurlencode($siteLogoVersion);
$styleAssetPath = strpos((string)BASE_URL, '/frontend/public') !== false
    ? dirname(__DIR__, 2) . '/public/assets/css/style.css'
    : dirname(__DIR__, 3) . '/assets/css/style.css';
// Docker/Nginx phục vụ /assets từ frontend/public: thử cả đường dẫn đó để version đổi theo file thật (tránh cache CSS cũ).
$styleAssetVersion = @filemtime($styleAssetPath)
    ?: (@filemtime(dirname(__DIR__, 2) . '/public/assets/css/style.css') ?: '20261109_ui');
$rewardDot = false;
if (is_logged_in() && $currentRole === 'khach_hang') {
  if (class_exists('RewardRules')) {
    $rewardDot = ($_SESSION['reward_checked_in_date'] ?? '') !== RewardRules::dateVn(time());
  }
}

// Chuẩn hóa danh sách Level-2 groups từ cây phân cấp canonical danh_muc
$menuGroups = [];
foreach ($menuCats as $rootKey => $rootItem) {
  if (is_array($rootItem) && !empty($rootItem['groups'])) {
    foreach ($rootItem['groups'] as $grp) {
      $menuGroups[] = $grp;
    }
  } elseif (is_array($rootItem)) {
    foreach ($rootItem as $k => $v) {
      if (!in_array($k, ['root_id', 'root_name', 'total_count', 'groups'], true)) {
        $menuGroups[] = [
          'id' => null,
          'name' => $k,
          'is_leaf' => true,
          'recursive_count' => (int)$v,
          'children' => []
        ];
      }
    }
  }
}

$quickCategories = [];
foreach ($menuGroups as $grp) {
  $quickCategories[] = $grp['name'];
}
$quickCategories = array_slice($quickCategories, 0, 6);
$storefrontRoute = is_string($_GET['r'] ?? null) ? $_GET['r'] : 'home';
$storefrontCollection = is_string($_GET['type'] ?? null) ? $_GET['type'] : '';
$productLinks = [
  ['Tất cả sản phẩm', 'tatca', []],
  ['Danh mục sản phẩm', 'danhmuc', []],
  ['Sản phẩm mới', 'product_collection', ['type' => 'new']],
  ['Sản phẩm bán chạy', 'product_collection', ['type' => 'best_seller']],
  ['Được đánh giá cao', 'product_collection', ['type' => 'top_rated']],
  ['Sản phẩm giảm giá', 'product_collection', ['type' => 'discount']],
];
$brandDirectoryLink = ['Tất cả thương hiệu', 'danhmuc', ['view' => 'brands']];
global $pdo, $backendRoot;
$canonicalEntry = isset($backendRoot) ? realpath($backendRoot . '/public/index.php') : false;
$isCanonicalStorefront = $canonicalEntry && $canonicalEntry === realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
$showHeaderNotifications = $isCanonicalStorefront && is_logged_in() && $currentRole === 'khach_hang';
$offerLinks = [
  ['Flash Sale', 'flash_sale', [], '', 'Xem chương trình và thời gian áp dụng'],
  ['Sản phẩm giảm giá', 'product_collection', ['type' => 'discount'], '', 'Duyệt sản phẩm đang có giá ưu đãi'],
  ['Voucher của tôi', 'hoso', [], 'tab-vouchers', 'Xem mã đã được cấp cho tài khoản'],
  $isCanonicalStorefront
    ? ['Xu & Phần thưởng', 'phan_thuong', [], '', 'Xem số dư Xu và cách tích lũy']
    : ['Xu của tôi', 'hoso', [], 'tab-overview', 'Xem số dư Xu trong tài khoản'],
];
$storefrontUrl = static fn(array $link): string => BASE_URL . '/index.php?' . http_build_query(['r' => $link[1]] + $link[2])
  . (empty($link[3]) ? '' : '#' . $link[3]);
$storefrontView = is_string($_GET['view'] ?? null) ? $_GET['view'] : '';
$storefrontCurrent = static fn(array $link): bool => $storefrontRoute === $link[1]
  && ($link[1] !== 'danhmuc' || ($link[2]['view'] ?? '') === $storefrontView)
  && (!isset($link[2]['type']) || $storefrontCollection === $link[2]['type'])
  && (!isset($link[2]['category']) || $link[2]['category'] === ($_GET['category'] ?? ''))
  && empty($link[3]);
$brandSectionActive = ($storefrontRoute === 'danhmuc' && $storefrontView === 'brands')
  || ($storefrontRoute === 'tatca' && !empty($_GET['thuong_hieu']));
$offerSectionActive = in_array($storefrontRoute, ['flash_sale', 'phan_thuong'], true)
  || ($storefrontRoute === 'product_collection' && $storefrontCollection === 'discount');
$productSectionActive = in_array($storefrontRoute, ['tatca', 'danhmuc', 'danhsach', 'timkiem', 'chitiet', 'product_collection'], true)
  && !$brandSectionActive && !$offerSectionActive;
$guideSectionActive = in_array($storefrontRoute, ['cam_nang', 'cam_nang_bai_viet'], true);
$topBrands = [];
$guideLinks = [];
if (is_object($pdo)) {
  try {
    if (class_exists('SanPham')) {
      $topBrands = (new SanPham($pdo))->navigationTopBrands(9);
    }
  } catch (Throwable $e) {
    error_log('Navigation brand lookup failed: ' . get_class($e));
  }
  // The CMS currently has public routes on the canonical entry point only.
  if ($isCanonicalStorefront && is_file($backendRoot . '/app/models/ContentArticle.php')) {
    try {
      require_once $backendRoot . '/app/models/ContentArticle.php';
      $articleMenuModel = new ContentArticle($pdo);
      if ($guideHasPublished ?? $articleMenuModel->hasPublished()) {
        $guideLinks[] = ['Bài viết mới nhất', 'cam_nang', []];
        foreach (($guideTopics ?? $articleMenuModel->publicTopics()) as $slug => $label) {
          $guideLinks[] = [$label, 'cam_nang', ['category' => $slug]];
        }
      }
    } catch (Throwable $e) {
      error_log('Navigation guide lookup failed: ' . get_class($e));
    }
  }
}
$navSections = [
  'Products' => ['Sản phẩm', $productSectionActive, 'Khám phá sản phẩm', $productLinks[0], [...$productLinks, ['Mua theo thương hiệu', 'danhmuc', ['view' => 'brands']]]],
  'Brands' => ['Thương hiệu', $brandSectionActive, 'Khám phá thương hiệu', $brandDirectoryLink, [$brandDirectoryLink]],
  'Offers' => ['Ưu đãi', $offerSectionActive, 'Ưu đãi & khuyến mãi', ['Xem tất cả ưu đãi', 'flash_sale', []], $offerLinks],
];
if ($guideLinks) {
  $navSections['Guide'] = ['Cẩm nang & Tin tức', $guideSectionActive, 'Cẩm nang & Tin tức', ['Xem tất cả bài viết', 'cam_nang', []], $guideLinks];
}
$googleEnabled = defined('GOOGLE_OAUTH_CLIENT_ID') && defined('GOOGLE_OAUTH_CLIENT_SECRET')
  && trim((string)GOOGLE_OAUTH_CLIENT_ID) !== ''
  && trim((string)GOOGLE_OAUTH_CLIENT_SECRET) !== '';
$facebookEnabled = defined('FACEBOOK_OAUTH_CLIENT_ID') && defined('FACEBOOK_OAUTH_CLIENT_SECRET')
  && trim((string)FACEBOOK_OAUTH_CLIENT_ID) !== ''
  && trim((string)FACEBOOK_OAUTH_CLIENT_SECRET) !== '';
$authModalMode = strtolower(trim((string)($_GET['auth'] ?? '')));
$pendingOAuthLogin = $authModalMode === 'login' && !is_logged_in() ? ($_SESSION['oauth_pending_link'] ?? null) : null;
if (!is_array($pendingOAuthLogin) || ($pendingOAuthLogin['expires'] ?? 0) <= time()
    || empty($pendingOAuthLogin['form_token'])) {
  $pendingOAuthLogin = null;
}
if ($pendingOAuthLogin !== null && !headers_sent()) {
  header('Cache-Control: no-store');
}
$signupOld = $_SESSION['signup_old'] ?? [];
// A background registration submit follows the same redirects as a normal form post.
$signupBackgroundRequest = ($_SERVER['HTTP_X_SKINSYNTAX_SIGNUP'] ?? '') === '1';
$signupSurveyRedirect = $signupBackgroundRequest && ($_GET['r'] ?? '') === 'khaosat';
$layoutPrefetch = stripos((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? ''), 'prefetch') !== false
  || strtolower(trim((string)($_SERVER['HTTP_PURPOSE'] ?? ''))) === 'prefetch'
  || ($_SERVER['HTTP_X_SS_REVALIDATE'] ?? '') === '1';
$flashSuccessMessage = $signupSurveyRedirect || $layoutPrefetch ? null : get_flash('success');
$flashErrorMessage = $layoutPrefetch ? null : get_flash('error');
$publicCacheRoute = (string)($_GET['r'] ?? 'home');
$publicCacheAllowed = ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
  && in_array($publicCacheRoute, ['home','tatca','danhmuc','danhsach','product_collection','chitiet'], true)
  && empty($_SESSION['user']) && empty($_SESSION['gio_hang'])
  && empty($_SESSION['syna_guest_profile']) && empty($_SESSION['guest_skin_type'])
  && empty($flashSuccessMessage) && empty($flashErrorMessage)
  && !isset($_GET['auth']) && !isset($_GET['q']) && !isset($_GET['keyword'])
  && ($publicCacheRoute !== 'chitiet' || !empty($p));
if ($publicCacheAllowed && !headers_sent()) {
  header('X-SS-Public-Page: 1');
  header('Cache-Control: private, no-store');
  $publicRevision = is_callable(['StorefrontLoadingShell','documentRevision']) ? StorefrontLoadingShell::documentRevision() : null;
  if ($publicRevision !== null) header('X-SS-Catalog-Revision: ' . $publicRevision);
}
// Private storefront HTML may only live briefly in the requesting tab's RAM.
// Administrative pages and actions never use this customer layout/allowlist.
$tabCacheAllowed = ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
  && in_array($publicCacheRoute, ['home','tatca','danhmuc','danhsach','product_collection','chitiet'], true)
  && !isset($_GET['auth']) && !isset($_GET['q']) && !isset($_GET['keyword'])
  && !isset($_GET['tab']) && !isset($_GET['review_order']) && !isset($_GET['review_fragment'])
  && empty($flashSuccessMessage) && empty($flashErrorMessage)
  && ($publicCacheRoute !== 'chitiet' || !empty($p));
if ($tabCacheAllowed && !headers_sent() && is_callable(['StorefrontLoadingShell','sessionCacheScope'])) {
  header('Cache-Control: private, no-store');
  header('X-SS-Tab-Page: ' . StorefrontLoadingShell::sessionCacheScope());
  $tabRevision = StorefrontLoadingShell::documentRevision();
  if ($tabRevision !== null) header('X-SS-Catalog-Revision: ' . $tabRevision);
}
$signupDayOptions = range(1, 31);
$signupMonthOptions = range(1, 12);
$signupCurrentYear = (int)date('Y');
$signupYearOptions = range($signupCurrentYear, max(1950, $signupCurrentYear - 70));
$showAuthModalFlash = !is_logged_in() && in_array($authModalMode, ['login', 'register', 'forgot'], true);
$socialLinks = [
  ['label' => 'Facebook', 'icon' => 'fa-facebook-f', 'url' => 'https://www.facebook.com/conmeosuagaugauuu/'],
  ['label' => 'YouTube', 'icon' => 'fa-youtube', 'url' => 'https://www.youtube.com/@conmeosuagaugauuu'],
  ['label' => 'Instagram', 'icon' => 'fa-instagram', 'url' => 'https://www.instagram.com/bdefhijkp/'],
];
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0f3d2e">
  <meta name="ss-auth-tag" content="<?= h(function_exists('ss_auth_tag') ? ss_auth_tag() : 'guest') ?>">
  <meta name="ss-site-context" content="<?= h(class_exists('SitePreviewContext') ? SitePreviewContext::context() : '') ?>">
  <meta name="ss-site-cacheable" content="<?= ($sitePreviewCacheable ?? true) && (http_response_code() ?: 200) === 200 && !isset($_GET['auth']) && !isset($_GET['review_order']) ? '1' : '0' ?>">
  <?php if (!empty($p['ma_san_pham'])): ?><meta name="ss-product-id" content="<?= h((string)$p['ma_san_pham']) ?>"><?php endif; ?>
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <link rel="manifest" href="<?= h(BASE_URL . '/index.php?r=pwa_manifest') ?>">
  <title><?= h((string)($pageTitle ?? 'SkinSyntax | DECODING YOUR SKIN LANGUAGE')) ?></title>
  <?php $loadingAssets = is_callable(['StorefrontLoadingShell', 'assetBase']) ? StorefrontLoadingShell::assetBase() : BASE_URL . '/assets'; ?>
  <link rel="stylesheet" href="<?= h($loadingAssets . '/css/loading-ui.css?v=7') ?>">
  <link rel="stylesheet" href="<?= h($loadingAssets . '/css/admin-preview.css?v=3') ?>">
  <script src="<?= h($loadingAssets . '/js/loading-ui.js?v=9') ?>" data-ss-assets="<?= h($loadingAssets) ?>" defer></script>
  <?php if (!empty($seoDescription)): ?><meta name="description" content="<?= h((string)$seoDescription) ?>"><?php endif; ?>
  <?php if (!empty($seoOgTitle)): ?><meta property="og:type" content="article"><meta property="og:title" content="<?= h((string)$seoOgTitle) ?>"><meta property="og:description" content="<?= h((string)($seoOgDescription ?? '')) ?>"><meta property="og:url" content="<?= h((string)($seoOgUrl ?? '')) ?>"><?php if (!empty($seoOgImage)): ?><meta property="og:image" content="<?= h((string)$seoOgImage) ?>"><?php endif; ?><?php endif; ?>
  <?php if (!empty($seoJsonLd) && is_array($seoJsonLd)): ?><script type="application/ld+json"><?= json_encode($seoJsonLd, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP) ?></script><?php endif; ?>
  <script>
    window.SkinSyntaxImageFallback = function (image) {
      if (!image) return;
      var raw = image.getAttribute('data-image-fallbacks') || '[]';
      var fallbacks = [];
      try { fallbacks = JSON.parse(raw); } catch (error) { fallbacks = []; }
      while (fallbacks.length > 0) {
        var next = fallbacks.shift();
        image.setAttribute('data-image-fallbacks', JSON.stringify(fallbacks));
        if (next && next !== image.currentSrc && next !== image.src) {
          image.onerror = function () { window.SkinSyntaxImageFallback(image); };
          image.src = next;
          return;
        }
      }
      image.onerror = null;
      var placeholder = image.getAttribute('data-image-placeholder');
      if (placeholder) image.src = placeholder;
    };
  </script>
  <link rel="preload" as="image" href="<?= h($siteLogoUrl) ?>" fetchpriority="high">
  <link rel="icon" type="image/webp" sizes="156x156" href="<?= h($siteLogoUrl) ?>">
  <link rel="alternate icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/images/favicon.svg">
  <link rel="alternate icon" href="<?= BASE_URL ?>/favicon.ico">

  <link rel="preload" as="font" type="font/woff2" href="<?= BASE_URL ?>/assets/fonts/quicksand-latin-v1.woff2" crossorigin>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/storefront-fonts.css?v=1">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/bootstrap.min.css">
  <style>.header-cart-badge[hidden] { display: none !important; }</style>
  <script>
    window.updateSkinSyntaxCartCount = function (count) {
      if (count == null || count === '' || !Number.isFinite(Number(count))) return;
      const quantity = Math.max(0, Math.trunc(Number(count)));
      const badge = document.getElementById('headerCartCount');
      if (badge) {
        badge.textContent = String(quantity);
        badge.hidden = quantity === 0;
        badge.style.removeProperty('display');
      }
      const mobileBadge = document.getElementById('mobileCartCount');
      if (mobileBadge) mobileBadge.textContent = String(quantity);
      document.dispatchEvent(new CustomEvent('cart:changed', {detail: {count: quantity}}));
    };
  </script>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/bootstrap-icons.min.css" media="print" onload="this.media='all'">
  <noscript><link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/bootstrap-icons.min.css"></noscript>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/fontawesome.min.css">
  <link rel="stylesheet" href="<?= h(BASE_URL . '/assets/css/storefront-icons.css?v=' . filemtime(dirname(__DIR__, 2) . '/public/assets/css/storefront-icons.css')) ?>">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=<?= h((string)$styleAssetVersion) ?>">
  <link rel="stylesheet" href="<?= h(BASE_URL . '/assets/css/storefront-purchase.css?v=' . (@filemtime(dirname(__DIR__, 2) . '/public/assets/css/storefront-purchase.css') ?: '1')) ?>">
  <script src="<?= h(BASE_URL . '/assets/js/storefront-navigation.js?v=' . (@filemtime(dirname(__DIR__, 2) . '/public/assets/js/storefront-navigation.js') ?: '1')) ?>" defer></script>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/account-menu.css?v=<?= h((string)(@filemtime(dirname(__DIR__, 2) . '/public/assets/css/account-menu.css') ?: '1')) ?>">
  <?php if ($showHeaderNotifications): ?>
    <link rel="stylesheet" href="<?= h(BASE_URL . '/assets/css/header-notifications.css?v=' . filemtime(dirname(__DIR__, 2) . '/public/assets/css/header-notifications.css')) ?>">
    <script src="<?= h(BASE_URL . '/assets/js/header-notifications.js?v=' . filemtime(dirname(__DIR__, 2) . '/public/assets/js/header-notifications.js')) ?>" defer></script>
  <?php endif; ?>
  <?php if (!is_logged_in()): ?>
    <link rel="stylesheet" href="<?= h(BASE_URL . '/assets/css/signup-form.css?v=' . (filemtime(dirname(__DIR__, 2) . '/public/assets/css/signup-form.css') ?: '1')) ?>">
    <link rel="stylesheet" href="<?= h(BASE_URL . '/assets/css/last-used-login.css?v=' . (filemtime(dirname(__DIR__, 2) . '/public/assets/css/last-used-login.css') ?: '1')) ?>">
    <script src="<?= h(BASE_URL . '/assets/js/signup-form.js?v=' . (filemtime(dirname(__DIR__, 2) . '/public/assets/js/signup-form.js') ?: '1')) ?>" defer></script>
  <?php endif; ?>
</head>
<body class="site-body">
<?php
$loadingAssetDirectory = dirname(__DIR__, 2) . '/public/assets/loading';
echo strtr((string)file_get_contents($loadingAssetDirectory . '/syna.html'), [
  '__SS_ASSETS__' => h($loadingAssets), '__SS_MODE__' => 'ss-loading--global',
  '__SS_HIDDEN__' => 'hidden', '__SS_STATE__' => 'loading',
  '__SS_TITLE__' => 'SYNA đang chuẩn bị trải nghiệm cho bạn...',
  '__SS_SUBTITLE__' => 'Đang tải nội dung, vui lòng chờ một chút',
  '__SS_RETRY__' => h(BASE_URL . '/index.php'),
]);
?>
<template data-ss-skeleton-template><?php readfile($loadingAssetDirectory . '/skeleton.html'); ?></template>

<!-- TIER 1: UTILITY BAR -->
  <nav class="utility-strip" aria-label="Điều hướng nhanh" data-storefront-nav>
    <div class="header-container utility-strip__inner">
      <div class="utility-links">
        <?php if ($supportPhone !== ''): ?>
          <span class="utility-contact">
            <i class="fas fa-headset me-1 text-success" aria-hidden="true"></i>
            <span class="utility-contact__label">Hỗ trợ:</span>
            <a href="tel:<?= h(preg_replace('/[^+0-9]/', '', $supportPhone)) ?>" aria-label="Hotline <?= h($supportPhone) ?>"><strong><?= h($supportPhone) ?></strong></a>
          </span>
          <span class="utility-sep" aria-hidden="true">·</span>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/index.php?r=tatca">Tra cứu</a>
        <span class="utility-sep" aria-hidden="true">·</span>
        <?php foreach ($navSections as $key => [$label, $active, $heading, $destination, $links]): ?>
          <div class="storefront-nav-section utility-nav-section" data-nav-section>
            <button type="button" class="utility-nav-trigger<?= $active ? ' is-current' : '' ?>" id="header<?= $key ?>Dropdown"
                    aria-expanded="false" aria-controls="header<?= $key ?>Menu" data-nav-trigger>
              <?= h($label) ?> <i class="fas fa-chevron-down" aria-hidden="true"></i>
            </button>
            <div class="storefront-mega" id="header<?= $key ?>Menu" aria-labelledby="header<?= $key ?>Dropdown" data-nav-panel hidden>
              <div class="storefront-mega__intro">
                <strong><?= h($heading) ?></strong>
                <a class="storefront-mega__cta" href="<?= h($storefrontUrl($destination)) ?>">
                  <?= h($destination[0]) ?> <i class="fas fa-arrow-right" aria-hidden="true"></i>
                </a>
                <?php if ($key === 'Brands'): ?>
                  <form class="storefront-mega__search" action="<?= BASE_URL ?>/index.php" method="get">
                    <input type="hidden" name="r" value="danhmuc">
                    <input type="hidden" name="view" value="brands">
                    <label for="megaBrandQuery">Tìm thương hiệu</label>
                    <div>
                      <input id="megaBrandQuery" name="q" type="search" placeholder="Tên thương hiệu" maxlength="100" required>
                      <button type="submit" aria-label="Tìm thương hiệu"><i class="fas fa-search" aria-hidden="true"></i></button>
                    </div>
                  </form>
                <?php endif; ?>
              </div>
              <div class="storefront-mega__main">
                <?php if ($key === 'Brands'): ?>
                  <?php if ($topBrands): ?>
                    <h2 class="storefront-mega__heading">Thương hiệu nổi bật</h2>
                    <ul class="storefront-mega__grid storefront-mega__grid--links">
                      <?php foreach ($topBrands as $brand): ?>
                        <li><a class="storefront-mega__card" href="<?= h($storefrontUrl([$brand['name'], 'tatca', ['thuong_hieu' => [$brand['name']]]])) ?>">
                          <strong><?= h($brand['name']) ?></strong>
                          <small><?= number_format((int)$brand['count'], 0, ',', '.') ?> sản phẩm</small>
                        </a></li>
                      <?php endforeach; ?>
                    </ul>
                  <?php endif; ?>
                <?php else: ?>
                  <ul class="storefront-mega__grid storefront-mega__grid--links">
                    <?php foreach ($key === 'Products' ? array_slice($links, 1) : $links as $link): ?>
                      <li><a class="storefront-mega__card" href="<?= h($storefrontUrl($link)) ?>"<?= $storefrontCurrent($link) ? ' aria-current="page"' : '' ?>>
                        <strong><?= h($link[0]) ?></strong>
                        <?php if (!empty($link[4])): ?><small><?= h($link[4]) ?></small><?php endif; ?>
                      </a></li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </div>
            </div>
          </div>
          <span class="utility-sep" aria-hidden="true">·</span>
        <?php endforeach; ?>
        <a href="<?= BASE_URL ?>/index.php?r=he_thong_cua_hang">Hệ thống cửa hàng</a>
        <span class="utility-sep">·</span>
        <details class="utility-dropdown" data-nav-section>
          <summary class="utility-dropdown__summary" aria-controls="headerWarrantyMenu" data-nav-trigger>Bảo hành <i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
          <div class="utility-dropdown__menu" id="headerWarrantyMenu" data-nav-panel>
            <a href="<?= BASE_URL ?>/index.php?r=bao_hanh" role="menuitem"><strong>Chính sách bảo hành</strong><small>Điều kiện và thời hạn hỗ trợ</small></a>
            <a href="<?= BASE_URL ?>/index.php?r=doi_tra_hoan_tien" role="menuitem"><strong>Đổi trả &amp; hoàn tiền</strong><small>Cách gửi yêu cầu và thời gian xử lý</small></a>
            <a href="<?= BASE_URL ?>/index.php?r=chinh_sach_van_chuyen" role="menuitem"><strong>Vận chuyển &amp; nhận hàng</strong><small>Phí, thời gian và theo dõi đơn</small></a>
            <a href="<?= BASE_URL ?>/index.php?r=dieu_kien_giao_dich" role="menuitem"><strong>Điều kiện giao dịch</strong><small>Quy định khi mua sắm trên SkinSyntax</small></a>
          </div>
        </details>
        <span class="utility-sep">·</span>
        <details class="utility-dropdown" data-nav-section>
          <summary class="utility-dropdown__summary" aria-controls="headerSupportMenu" data-nav-trigger>Hỗ trợ <i class="fas fa-chevron-down" aria-hidden="true"></i></summary>
          <div class="utility-dropdown__menu" id="headerSupportMenu" data-nav-panel>
            <a href="<?= BASE_URL ?>/index.php?r=ho_tro_khach_hang" role="menuitem"><strong>Trung tâm trợ giúp</strong><small>Tìm nhanh câu trả lời theo chủ đề</small></a>
            <a href="<?= BASE_URL ?>/index.php?r=huong_dan_nhan_otp" role="menuitem"><strong>Tài khoản &amp; OTP</strong><small>Đăng ký, đăng nhập và xác thực</small></a>
            <a href="<?= BASE_URL ?>/index.php?r=chinh_sach_bao_mat" role="menuitem"><strong>Bảo mật &amp; dữ liệu</strong><small>Thông tin về quyền riêng tư</small></a>
            <a href="<?= BASE_URL ?>/index.php?r=khieu_nai" role="menuitem"><strong>Góp ý &amp; khiếu nại</strong><small>Gửi yêu cầu để được tiếp nhận</small></a>
            <a href="<?= BASE_URL ?>/index.php?r=lien_he" role="menuitem"><strong>Liên hệ SkinSyntax</strong><small>Hotline và các kênh hỗ trợ</small></a>
          </div>
        </details>
      </div>
      <div class="utility-links utility-links--social">
        <?php foreach ($socialLinks as $social): ?>
          <a class="utility-social-link" href="<?= h($social['url']) ?>" aria-label="<?= h($social['label']) ?>" target="_blank" rel="noopener noreferrer">
            <i class="fa-brands <?= h($social['icon']) ?>"></i>
          </a>
        <?php endforeach; ?>
        <span class="utility-sep mx-1">|</span>
        <?php if (is_logged_in()): ?>
          <span class="utility-greeting text-white-50">Xin chào, <strong class="text-white"><?= h($currentUser['ho_ten'] ?? 'Quản trị viên') ?></strong></span>
          <?php if ($currentRole === 'khach_hang'): ?><a class="text-white-50 ms-2" href="<?= BASE_URL ?>/index.php?r=phan_thuong" title="Phần thưởng"><i class="fas fa-gift me-1"></i>Phần thưởng<?php if ($rewardDot): ?><span class="ms-1 d-inline-block rounded-circle align-middle" style="width:8px;height:8px;background:#C9A24A" aria-hidden="true"></span><span class="visually-hidden"> Điểm danh</span><?php endif; ?></a><?php endif; ?>
          <a class="text-white-50 ms-2" href="<?= BASE_URL ?>/index.php?r=dangxuat" title="Đăng xuất"><i class="fas fa-arrow-right-from-bracket me-1"></i>Đăng xuất</a>
        <?php else: ?>
          <a class="text-white-50" href="#" data-bs-toggle="modal" data-bs-target="#authModal" data-auth-tab="login" data-auth-hover><i class="fas fa-arrow-right-to-bracket me-1"></i>Đăng nhập</a>
          <span class="utility-sep mx-1">/</span>
          <a class="text-white-50" href="#" data-bs-toggle="modal" data-bs-target="#authModal" data-auth-tab="register" data-auth-hover>Đăng ký</a>
        <?php endif; ?>
      </div>
    </div>
  </nav>

  <!-- TIER 2: MAIN ACTION HEADER (STICKY) -->
  <header class="site-header">
  <div class="header-main">
    <div class="header-container header-main__inner">
      <!-- Logo -->
      <a class="brand-lockup" href="<?= BASE_URL ?>/index.php">
        <img class="brand-lockup__logo" src="<?= h($siteLogoUrl) ?>" alt="" width="52" height="52" decoding="async" fetchpriority="high" aria-hidden="true">
        <span class="brand-lockup__copy">
          <strong>SkinSyntax</strong>
        </span>
      </a>

      <!-- Search Discovery -->
      <div class="header-search-wrap">
        <form class="searchbar live-search-form header-search" method="get" action="<?= BASE_URL ?>/index.php" id="liveSearchForm" autocomplete="off" data-live-search-url="<?= BASE_URL ?>/index.php?r=live_search" data-smart-search-url="<?= BASE_URL ?>/index.php?r=api_smart_search">
          <input type="hidden" name="r" value="tatca">
          <i class="fas fa-magnifying-glass header-search__icon"></i>
          <label for="search-input" class="visually-hidden">Tìm kiếm sản phẩm</label>
          <input class="form-control" name="q" id="search-input" placeholder="Tìm sản phẩm, thương hiệu, vấn đề da..." value="<?= h($_GET['q'] ?? '') ?>" autocomplete="off" aria-label="Tìm kiếm sản phẩm" aria-autocomplete="list" aria-expanded="false" aria-controls="smartSearchDropdown">
          <button class="btn header-search__submit" type="submit" aria-label="Tìm kiếm">
            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
            <span>Tìm kiếm</span>
          </button>
          <div class="smart-search-dropdown" id="smartSearchDropdown" role="listbox" aria-label="Gợi ý sản phẩm" hidden></div>
        </form>
      </div>

      <!-- Actions: LIVE, Routine, Account, Cart -->
      <div class="header-actions-group">
        <!-- LIVE Commercial Hero Action -->
        <a href="<?= BASE_URL ?>/index.php?r=live" class="header-action-btn--live d-none d-lg-inline-flex" title="Tư vấn trực tiếp cùng chuyên gia">
          <span class="live-pulse-dot"></span>
          <i class="fa-solid fa-video" style="font-size: 1.05rem;"></i>
          <div>
            <strong class="d-block" style="font-size: 0.86rem; line-height: 1.2; color: #9F1239;">LIVE Tư vấn</strong>
            <small style="font-size: 0.7rem; color: #E11D48; display: block; font-weight: 500;">Tư vấn trực tiếp</small>
          </div>
        </a>

        <!-- ROUTINE Personalization Signature Feature -->
        <a href="<?= BASE_URL ?>/index.php?r=goiy" class="header-action-btn--routine d-none d-lg-inline-flex" title="Khảo sát da & Gợi ý routine cá nhân hóa">
          <i class="fas fa-wand-magic-sparkles" style="font-size: 1.15rem; color: #15803D;"></i>
          <div>
            <strong class="d-block" style="font-size: 0.86rem; line-height: 1.2; color: #14532D;">Gợi ý routine</strong>
            <small style="font-size: 0.7rem; color: #15803D; display: block; font-weight: 500;">Nhận gợi ý ngay</small>
          </div>
        </a>

        <?php if ($showHeaderNotifications): ?>
          <div class="dropdown header-notice-desktop d-none d-lg-block">
            <button class="header-action-btn--neutral header-notice-toggle" type="button" id="headerNoticeToggle"
                    data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-controls="headerNoticeMenu"
                    aria-label="Thông báo" title="Thông báo">
              <i class="far fa-bell" aria-hidden="true"></i>
              <span class="header-notice-dot" data-notice-dot aria-hidden="true" hidden></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end header-notice-menu" id="headerNoticeMenu" aria-labelledby="headerNoticeToggle">
              <p class="header-notice-title">Thông báo</p>
              <?php require __DIR__ . '/../partials/header_notifications.php'; ?>
            </div>
          </div>
        <?php endif; ?>

        <!-- Account dropdown -->
        <div class="dropdown header-account-dropdown" data-live-region="header-account"<?= is_logged_in() ? '' : ' data-guest-account-hover' ?>>
          <button
            class="header-action-btn--neutral header-account-toggle"
            type="button"
            id="headerAccountDropdown"
            data-bs-toggle="dropdown"
            aria-expanded="false"
            aria-label="<?= is_logged_in() ? 'Mở menu tài khoản' : 'Mở menu đăng nhập và đăng ký' ?>"
          >
            <span class="profile-photo profile-photo--header" aria-hidden="true">
              <i class="fas fa-user"></i>
              <img data-account-avatar <?= $headerAvatar !== '' ? 'src="' . h($headerAvatar) . '"' : 'hidden' ?> alt="">
            </span>
            <span class="header-account-toggle__copy">
              <?php if (is_logged_in()): ?>
                <small>Chào, <span data-account-display-name><?= h($accountDisplayName) ?></span></small>
                <strong><?= h($currentRole === 'admin' ? 'Quản trị' : ($currentRole === 'nhanvien' ? 'Nhân viên' : 'Tài khoản')) ?></strong>
              <?php else: ?>
                <strong>Đăng nhập</strong>
                <small>Tài khoản</small>
              <?php endif; ?>
            </span>
            <i class="fas fa-chevron-down header-account-toggle__chevron" aria-hidden="true"></i>
          </button>

          <div class="dropdown-menu dropdown-menu-end header-account-menu" aria-labelledby="headerAccountDropdown">
            <?php if (is_logged_in()): ?>
              <a class="header-account-menu__identity" href="<?= h(BASE_URL . '/index.php?r=' . ($currentRole === 'admin' ? 'admin_dashboard' : ($currentRole === 'nhanvien' ? 'staff_dashboard' : 'hoso#tab-overview'))) ?>">
                <span class="profile-photo" aria-hidden="true"><i class="fas fa-user"></i><img data-account-avatar <?= $headerAvatar !== '' ? 'src="' . h($headerAvatar) . '"' : 'hidden' ?> alt=""></span>
                <span>
                  <small>Xin chào</small>
                  <strong data-account-display-name><?= h($accountDisplayName) ?></strong>
                </span>
              </a>

              <?php if ($currentRole === 'khach_hang'): ?>
                <?php if ($showHeaderNotifications): ?>
                  <details class="header-notice-mobile d-lg-none">
                    <summary class="header-account-menu__item"><i class="far fa-bell" aria-hidden="true"></i><span>Thông báo</span><span class="header-notice-dot" data-notice-dot aria-hidden="true" hidden></span><i class="fas fa-chevron-down header-notice-chevron" aria-hidden="true"></i></summary>
                    <?php require __DIR__ . '/../partials/header_notifications.php'; ?>
                  </details>
                <?php endif; ?>
                <a class="header-account-menu__item" href="<?= BASE_URL ?>/index.php?r=hoso#tab-settings">
                  <i class="far fa-id-card" aria-hidden="true"></i><span>Tài khoản của bạn</span>
                </a>
                <a class="header-account-menu__item" href="<?= BASE_URL ?>/index.php?r=hoso&amp;tab=orders#tab-orders">
                  <i class="fas fa-list-check" aria-hidden="true"></i><span>Quản lý đơn hàng</span>
                </a>
                <a class="header-account-menu__item" href="<?= BASE_URL ?>/index.php?r=favorite_list">
                  <i class="far fa-heart" aria-hidden="true"></i><span>Sản phẩm yêu thích</span>
                </a>
                <a class="header-account-menu__item" href="<?= BASE_URL ?>/index.php?r=hoso#tab-address">
                  <i class="fas fa-location-dot" aria-hidden="true"></i><span>Địa chỉ giao hàng</span>
                </a>
                <a class="header-account-menu__item" href="<?= BASE_URL ?>/index.php?r=phan_thuong">
                  <i class="fas fa-gift" aria-hidden="true"></i><span>Phần thưởng</span>
                  <?php if ($rewardDot): ?><span class="header-account-menu__badge">Điểm danh</span><?php endif; ?>
                </a>
              <?php else: ?>
                <a class="header-account-menu__item" href="<?= BASE_URL ?>/index.php?r=<?= h($currentRole === 'admin' ? 'admin_dashboard' : 'staff_dashboard') ?>">
                  <i class="fas fa-gauge-high" aria-hidden="true"></i><span>Trang quản lý</span>
                </a>
              <?php endif; ?>

              <div class="header-account-menu__divider" role="separator"></div>
              <a class="header-account-menu__item header-account-menu__item--logout" href="<?= BASE_URL ?>/index.php?r=dangxuat">
                <i class="fas fa-arrow-right-from-bracket" aria-hidden="true"></i><span>Thoát</span>
              </a>
            <?php else: ?>
              <div class="header-account-menu__guest-title">Đăng nhập với</div>
              <div class="header-account-menu__socials">
                <a
                  class="header-account-social header-account-social--google last-used-login-option<?= $googleEnabled ? '' : ' is-disabled' ?>"
                  data-login-method="google"
                  href="<?= $googleEnabled ? h(BASE_URL . '/index.php?r=auth_social&provider=google') : '#' ?>"
                  <?= $googleEnabled ? '' : 'aria-disabled="true" tabindex="-1"' ?>
                >
                  <i class="fa-brands fa-google" aria-hidden="true"></i><span>Đăng nhập bằng Google</span>
                  <span class="last-used-login-badge" data-last-used-badge hidden>Dùng gần đây</span>
                </a>
                <a
                  class="header-account-social header-account-social--facebook last-used-login-option<?= $facebookEnabled ? '' : ' is-disabled' ?>"
                  data-login-method="facebook"
                  href="<?= $facebookEnabled ? h(BASE_URL . '/index.php?r=auth_social&provider=facebook') : '#' ?>"
                  <?= $facebookEnabled ? '' : 'aria-disabled="true" tabindex="-1"' ?>
                >
                  <i class="fa-brands fa-facebook-f" aria-hidden="true"></i><span>Facebook</span>
                  <span class="last-used-login-badge" data-last-used-badge hidden>Dùng gần đây</span>
                </a>
              </div>

              <div class="header-account-menu__divider" role="separator"></div>
              <p class="header-account-menu__guest-copy">Hoặc đăng nhập với tài khoản SkinSyntax</p>
              <button class="header-account-menu__primary last-used-login-option" type="button" data-bs-toggle="modal" data-bs-target="#authModal" data-auth-tab="login" data-login-method="email">
                Đăng nhập
                <span class="last-used-login-badge" data-last-used-badge hidden>Dùng gần đây</span>
              </button>
              <p class="header-account-menu__register-copy">
                Bạn chưa có tài khoản?
                <button type="button" data-bs-toggle="modal" data-bs-target="#authModal" data-auth-tab="register">Đăng ký ngay</button>
              </p>
            <?php endif; ?>
          </div>
        </div>

        <!-- Cart -->
        <a href="<?= BASE_URL ?>/index.php?r=giohang" class="header-action-btn--neutral" id="headerCartLink" data-live-region="header-cart" title="Xem giỏ hàng">
          <i class="fas fa-bag-shopping" style="font-size: 1.15rem; color: #183B2B;"></i>
          <strong style="font-size: 0.86rem; color: #183B2B;">Giỏ hàng</strong>
          <em class="header-cart-badge" id="headerCartCount" role="status" aria-label="Số lượng trong giỏ hàng" <?= $cartCount > 0 ? '' : 'hidden' ?>><?= $cartCount ?></em>
        </a>

        <!-- Mobile Menu Toggle -->
        <button class="mobile-menu-toggle d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileNavOffcanvas" aria-controls="mobileNavOffcanvas" aria-label="Mở menu hệ thống" style="width: 44px; height: 44px; display: inline-grid; place-items: center; border-radius: 10px; background: #F8FAF8; border: 1px solid #E2E8F0; color: #183B2B;">
          <i class="fas fa-bars"></i>
        </button>
      </div>

      <!-- Mobile Quick Actions Strip (LIVE & Routine) -->
      <div class="mobile-quick-actions d-flex d-lg-none gap-2 w-100 order-4 mt-1">
        <a href="<?= BASE_URL ?>/index.php?r=live" class="btn btn-sm flex-fill d-inline-flex align-items-center justify-content-center gap-1.5 py-2 rounded-3 fw-bold text-decoration-none" style="background: #FFF1F2; border: 1px solid #FECDD3; color: #BE123C; font-size: 0.82rem;">
          <span class="live-pulse-dot" style="width: 7px; height: 7px;"></span>
          <i class="fa-solid fa-video me-1"></i> LIVE Tư vấn
        </a>
        <a href="<?= BASE_URL ?>/index.php?r=goiy" class="btn btn-sm flex-fill d-inline-flex align-items-center justify-content-center gap-1.5 py-2 rounded-3 fw-bold text-decoration-none" style="background: #F0FDF4; border: 1px solid #BBF7D0; color: #166534; font-size: 0.82rem;">
          <i class="fas fa-wand-magic-sparkles me-1 text-success"></i> Gợi ý routine
        </a>
      </div>
    </div>
  </div>
  </header>

  <nav class="header-nav-shell" aria-label="Danh mục và tiện ích mua sắm" data-storefront-nav>
    <div class="header-container header-nav__inner">
      <div class="storefront-nav-section" data-nav-section>
        <button type="button" class="header-catalog__toggle" id="headerCatalogDropdown"
                aria-expanded="false" aria-controls="headerCatalogMenu" data-nav-trigger>
          <i class="fas fa-bars" aria-hidden="true"></i> Danh mục sản phẩm
        </button>
        <div class="storefront-mega storefront-mega--catalog" id="headerCatalogMenu"
             aria-labelledby="headerCatalogDropdown" data-nav-panel hidden>
          <div class="storefront-mega__intro">
            <strong>Khám phá skincare theo nhu cầu da</strong>
            <a class="storefront-mega__cta" href="<?= h($storefrontUrl($productLinks[0])) ?>">
              Tất cả sản phẩm <i class="fas fa-arrow-right" aria-hidden="true"></i>
            </a>
            <a class="storefront-mega__routine" href="<?= BASE_URL ?>/index.php?r=goiy">
              <i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> Mở gợi ý routine
            </a>
          </div>
          <div class="storefront-mega__main">
            <?php if ($menuGroups): ?>
              <div class="storefront-mega__grid storefront-mega__grid--categories">
                <?php foreach ($menuGroups as $group): ?>
                  <?php
                    $groupName = $group['name'] ?? '';
                    if ($groupName === '') continue;
                    $groupParams = ['cap1' => $groupName];
                    if (!empty($group['id'])) $groupParams['ma_danh_muc'] = (int)$group['id'];
                    $groupLink = [$groupName, 'tatca', $groupParams];
                  ?>
                  <section class="storefront-mega__card">
                    <a class="storefront-mega__card-title" href="<?= h($storefrontUrl($groupLink)) ?>">
                      <span><?= h($groupName) ?></span>
                      <small><?= number_format((int)($group['recursive_count'] ?? $group['direct_count'] ?? 0), 0, ',', '.') ?></small>
                    </a>
                    <?php if (!empty($group['children'])): ?>
                      <ul>
                        <?php foreach ($group['children'] as $child): ?>
                          <li><a href="<?= h($storefrontUrl([$child['name'], 'tatca', ['cap1' => $groupName, 'cap2' => $child['name'], 'ma_danh_muc' => (int)$child['id']]])) ?>">
                            <span><?= h($child['name']) ?></span>
                            <?php if (isset($child['count'])): ?><small><?= number_format((int)$child['count'], 0, ',', '.') ?></small><?php endif; ?>
                          </a></li>
                        <?php endforeach; ?>
                      </ul>
                    <?php else: ?>
                      <a class="storefront-mega__explore" href="<?= h($storefrontUrl($groupLink)) ?>">Khám phá ngay <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                  </section>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="header-trust-bar">
        <a class="header-trust-item" href="<?= BASE_URL ?>/index.php?r=chinh_sach_van_chuyen">
          <i class="fas fa-truck-fast" aria-hidden="true"></i> <strong>Giao hàng toàn quốc</strong><small>Xem chính sách</small>
        </a>
        <a class="header-trust-item" href="<?= BASE_URL ?>/index.php?r=ho_tro_khach_hang" data-header-syna>
          <i class="fas fa-comments" aria-hidden="true"></i> <strong>Chat với SYNA</strong><small>Hỏi về skincare</small>
        </a>
        <a class="header-trust-item" href="<?= BASE_URL ?>/index.php?r=goiy">
          <i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> <strong>Gợi ý routine</strong><small>Theo nhu cầu da</small>
        </a>
      </div>
    </div>
  </nav>

<?php if ($showHeaderNotifications): ?>
  <div class="offcanvas offcanvas-end header-notice-inbox" id="headerNoticeInbox" tabindex="-1" aria-labelledby="headerNoticeInboxTitle">
    <div class="offcanvas-header">
      <h2 class="offcanvas-title" id="headerNoticeInboxTitle">Thông báo</h2>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Đóng danh sách thông báo"></button>
    </div>
    <div class="offcanvas-body">
      <?php $fullNotificationList = true; ?>
      <?php require __DIR__ . '/../partials/header_notifications.php'; ?>
    </div>
  </div>
<?php endif; ?>

<!-- Mobile Navigation Offcanvas Drawer -->
<div class="offcanvas offcanvas-end mobile-nav-offcanvas" tabindex="-1" id="mobileNavOffcanvas" aria-labelledby="mobileNavOffcanvasLabel">
  <div class="offcanvas-header border-bottom">
    <a class="brand-lockup me-auto text-decoration-none" href="<?= BASE_URL ?>/index.php">
      <img class="brand-lockup__logo" src="<?= h($siteLogoUrl) ?>" alt="" width="44" height="44" decoding="async" aria-hidden="true">
      <span class="brand-lockup__copy">
        <strong id="mobileNavOffcanvasLabel">Menu SkinSyntax</strong>
        </span>
    </a>
    <button type="button" class="btn-close text-reset ms-2" data-bs-dismiss="offcanvas" aria-label="Đóng"></button>
  </div>
  <div class="offcanvas-body p-0 pb-5">
    <!-- User Quick Access Card -->
    <div class="mobile-nav-user-card p-3 border-bottom bg-light">
      <?php if (is_logged_in()): ?>
        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
          <span class="fw-bold text-dark"><i class="fas fa-user-circle me-1 text-success"></i> Xin chào, <?= h($currentUser['ho_ten'] ?? 'User') ?></span>
          <a href="<?= BASE_URL ?>/index.php?r=dangxuat" class="btn btn-sm btn-outline-danger py-1 px-2 text-decoration-none">Đăng xuất</a>
        </div>
        <?php if ($currentRole === 'khach_hang'): ?>
          <div class="mobile-account-links">
            <a href="<?= BASE_URL ?>/index.php?r=hoso#tab-overview"><i class="far fa-id-card" aria-hidden="true"></i> Tài khoản của bạn</a>
            <a href="<?= BASE_URL ?>/index.php?r=hoso&amp;tab=orders#tab-orders"><i class="fas fa-list-check" aria-hidden="true"></i> Quản lý đơn hàng</a>
            <a href="<?= BASE_URL ?>/index.php?r=favorite_list"><i class="far fa-heart" aria-hidden="true"></i> Sản phẩm yêu thích</a>
            <a href="<?= BASE_URL ?>/index.php?r=hoso#tab-overview"><i class="fas fa-location-dot" aria-hidden="true"></i> Địa chỉ giao hàng</a>
            <a href="<?= BASE_URL ?>/index.php?r=phan_thuong"><i class="fas fa-gift" aria-hidden="true"></i> Phần thưởng<?php if ($rewardDot): ?><span class="badge rounded-pill ms-auto" style="background:#C9A24A;color:#1f1a0a">Điểm danh</span><?php endif; ?></a>
          </div>
        <?php else: ?>
          <a href="<?= BASE_URL ?>/index.php?r=<?= h($currentRole === 'admin' ? 'admin_dashboard' : 'staff_dashboard') ?>" class="btn btn-sm btn-brand w-100 py-1.5 text-decoration-none">Vào trang quản lý</a>
        <?php endif; ?>
      <?php else: ?>
        <div class="d-grid gap-2 grid-2-cols" style="grid-template-columns: 1fr 1fr;">
          <a href="#" class="btn btn-brand btn-sm py-2 text-decoration-none" data-bs-toggle="modal" data-bs-target="#authModal" data-auth-tab="login" data-bs-dismiss="offcanvas">Đăng nhập</a>
          <a href="#" class="btn btn-outline-success btn-sm py-2 text-decoration-none" data-bs-toggle="modal" data-bs-target="#authModal" data-auth-tab="register" data-bs-dismiss="offcanvas">Đăng ký</a>
        </div>
      <?php endif; ?>
    </div>

    <nav class="p-3 border-bottom" aria-label="Điều hướng cửa hàng">
      <ul class="list-unstyled mb-0 d-grid gap-2.5">
        <?php foreach ($navSections as $key => [$label, $active, $heading, $destination, $links]): ?>
          <li>
            <details name="storefront-mobile-section"<?= $active ? ' open' : '' ?>>
              <summary class="storefront-nav-link<?= $active ? ' is-current' : '' ?>"><?= h($label) ?></summary>
              <ul class="list-unstyled ps-3 mb-1">
                <?php foreach ($links as $link): ?>
                  <li><a class="storefront-nav-link" href="<?= h($storefrontUrl($link)) ?>"<?= $storefrontCurrent($link) ? ' aria-current="page"' : '' ?>><?= h($link[0]) ?></a></li>
                <?php endforeach; ?>
              </ul>
            </details>
          </li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <!-- Routine AI Highlight Card -->
    <div class="p-3 border-bottom" style="background: linear-gradient(135deg, #EBF2EE 0%, #F4FAF6 100%);">
      <a href="<?= BASE_URL ?>/index.php?r=goiy" class="d-flex align-items-center justify-content-between text-decoration-none text-dark">
        <div class="d-flex align-items-center gap-2">
          <span class="rounded-circle bg-success text-white d-grid place-items-center" style="width: 36px; height: 36px; display: grid;"><i class="fas fa-wand-magic-sparkles"></i></span>
          <div>
            <strong class="d-block text-success" style="font-size: 0.95rem;">Routine cá nhân & Khảo sát da</strong>
            <small class="text-muted">Nhận phác đồ skincare cá nhân</small>
          </div>
        </div>
        <i class="fas fa-chevron-right text-muted"></i>
      </a>
    </div>

    <!-- Category Collapsible Navigation -->
    <div class="p-3 border-bottom">
      <h6 class="text-uppercase text-muted fw-bold small mb-2" style="letter-spacing: 0.05em;">Danh mục sản phẩm</h6>
      <div class="accordion accordion-flush" id="mobileCatAccordion">
        <?php $catIndex = 0; foreach ($menuGroups as $grp): $catIndex++; $accordionId = "mobileCat-" . $catIndex; ?>
          <?php
            $grpName = $grp['name'] ?? '';
            $grpCount = (int)($grp['recursive_count'] ?? $grp['direct_count'] ?? 0);
            $children = $grp['children'] ?? [];
            $hasChildren = !empty($children);
          ?>
          <div class="accordion-item border-0">
            <h2 class="accordion-header" id="heading-<?= $accordionId ?>">
              <?php if ($hasChildren): ?>
                <button class="accordion-button collapsed py-2 px-0 fw-semibold text-dark bg-transparent shadow-none d-flex justify-content-between align-items-center" type="button" data-bs-toggle="collapse" data-bs-target="#collapse-<?= $accordionId ?>" aria-expanded="false" aria-controls="collapse-<?= $accordionId ?>" style="font-size: 0.95rem;">
                  <span><?= h($grpName) ?> <span class="badge rounded-pill bg-light text-dark ms-1" style="font-size: 0.72rem;"><?= number_format($grpCount, 0, ',', '.') ?></span></span>
                </button>
              <?php else: ?>
                <a href="<?= BASE_URL ?>/index.php?r=tatca&cap1=<?= urlencode($grpName) ?>&ma_danh_muc=<?= (int)($grp['id'] ?? 0) ?>" class="d-flex align-items-center justify-content-between py-2 text-decoration-none fw-semibold text-dark" style="font-size: 0.95rem;">
                  <span><?= h($grpName) ?></span>
                  <span class="badge rounded-pill bg-light text-dark" style="font-size: 0.72rem;"><?= number_format($grpCount, 0, ',', '.') ?></span>
                </a>
              <?php endif; ?>
            </h2>
            <?php if ($hasChildren): ?>
              <div id="collapse-<?= $accordionId ?>" class="accordion-collapse collapse" aria-labelledby="heading-<?= $accordionId ?>" data-bs-parent="#mobileCatAccordion">
                <div class="accordion-body py-1 px-2 border-start ms-2 mb-2">
                  <a href="<?= BASE_URL ?>/index.php?r=tatca&cap1=<?= urlencode($grpName) ?>&ma_danh_muc=<?= (int)($grp['id'] ?? 0) ?>" class="d-block py-1 text-success fw-bold small text-decoration-none">
                    Xem tất cả <?= h($grpName) ?> (<?= number_format($grpCount, 0, ',', '.') ?>)
                  </a>
                  <?php foreach ($children as $ch): ?>
                    <a href="<?= BASE_URL ?>/index.php?r=tatca&cap1=<?= urlencode($grpName) ?>&cap2=<?= urlencode($ch['name']) ?>&ma_danh_muc=<?= (int)$ch['id'] ?>" class="d-flex align-items-center justify-content-between py-1 text-muted small text-decoration-none">
                      <span><?= h($ch['name']) ?></span>
                      <span class="text-secondary">(<?= (int)$ch['count'] ?>)</span>
                    </a>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Shopping and support links -->
    <nav class="p-3 border-bottom" aria-label="Mua hàng và hỗ trợ">
      <ul class="list-unstyled mb-0 d-grid gap-2.5">
        <li><a href="<?= BASE_URL ?>/index.php?r=giohang" class="text-decoration-none text-dark fw-semibold d-flex align-items-center gap-2"><i class="fas fa-bag-shopping text-success"></i> Giỏ hàng (<span id="mobileCartCount"><?= $cartCount ?></span>)</a></li>
        <li><a href="<?= BASE_URL ?>/index.php?r=he_thong_cua_hang" class="text-decoration-none text-muted small d-flex align-items-center gap-2"><i class="fas fa-store"></i> Hệ thống cửa hàng</a></li>
        <li><a href="<?= BASE_URL ?>/index.php?r=bao_hanh" class="text-decoration-none text-muted small d-flex align-items-center gap-2"><i class="fas fa-shield-check"></i> Chính sách bảo hành</a></li>
        <li><a href="<?= BASE_URL ?>/index.php?r=ho_tro_khach_hang" class="text-decoration-none text-muted small d-flex align-items-center gap-2"><i class="fas fa-headset"></i> Hỗ trợ khách hàng</a></li>
      </ul>
    </nav>

    <!-- Footer / Social in Offcanvas -->
    <div class="p-3 bg-light">
      <?php if ($supportPhone !== ''): ?><div class="text-muted small mb-2"><i class="fas fa-phone me-1 text-success"></i> Hotline: <strong><?= h($supportPhone) ?></strong></div><?php endif; ?>
      <div class="d-flex gap-3 align-items-center">
        <?php foreach ($socialLinks as $social): ?>
          <a class="text-muted fs-5" href="<?= h($social['url']) ?>" aria-label="<?= h($social['label']) ?>" target="_blank" rel="noopener noreferrer">
            <i class="fa-brands <?= h($social['icon']) ?>"></i>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<?php if (!is_logged_in()): ?>
  <div class="modal fade" id="authModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content auth-modal-shell border-0 overflow-hidden <?= $authModalMode === 'register' ? 'is-register' : '' ?>" style="max-width: 920px; border-radius: 28px; box-shadow: 0 24px 70px rgba(15, 23, 42, 0.22);">
        <button type="button" class="auth-modal-close" data-bs-dismiss="modal" aria-label="Close" style="z-index: 10; position: absolute; top: 16px; right: 16px; width: 38px; height: 38px; border-radius: 50%; background: rgba(0,0,0,0.06); border: 0; display: grid; place-items: center; color: #1A2F1A;">
          <i class="fas fa-xmark"></i>
        </button>
        <div class="modal-body p-0">
          <div class="auth-row-container row g-0 align-items-stretch">
            
            <!-- Panel Visual Xanh (AsmrProg Toggle Overlay) -->
            <div class="col-12 col-md-5 d-none d-md-flex flex-column p-4 text-white auth-visual-panel">
              
              <!-- Toggle Content: Đang ở màn Đăng nhập -> Gợi ý Tạo Tài Khoản -->
              <div class="toggle-panel-content toggle-panel--login">
                <div class="auth-visual-panel__header">
                  <a class="brand-lockup auth-brand-lockup" href="<?= BASE_URL ?>/index.php">
                    <span class="brand-lockup__mark auth-brand-lockup__mark">S</span>
                    <span class="brand-lockup__copy">
                      <strong>SkinSyntax<span>VN</span></strong>
                      <small>DECODING YOUR SKIN LANGUAGE</small>
                    </span>
                  </a>
                </div>

                <div class="auth-visual-panel__main">
                  <div class="auth-visual-panel__eyebrow"><i class="fas fa-wand-magic-sparkles"></i> Trải nghiệm skincare chuẩn y khoa</div>
                  <h3>Chào Mừng Đến Với SkinSyntax</h3>
                  <p>Tạo tài khoản SkinSyntax để lưu đơn hàng, nhận phân tích routine da chuẩn y khoa và ưu đãi dành riêng cho bạn.</p>
                  <button class="btn btn-light w-100 fw-bold auth-panel-switch" data-auth-switch="register">
                    Tạo Tài Khoản Mới <i class="fas fa-arrow-right"></i>
                  </button>
                </div>

                <div class="auth-visual-panel__footer">
                  <div class="auth-benefits">
                    <div class="auth-benefit"><span class="auth-benefit__icon"><i class="fas fa-leaf"></i></span><span>100% Thuần Chay</span></div>
                    <div class="auth-benefit"><span class="auth-benefit__icon"><i class="fas fa-robot"></i></span><span>Tư vấn skincare cùng AI</span></div>
                    <div class="auth-benefit"><span class="auth-benefit__icon"><i class="fas fa-sliders"></i></span><span>Cá nhân hóa theo làn da</span></div>
                  </div>
                </div>
              </div>

              <!-- Toggle Content: Đang ở màn Đăng ký -> Gợi ý Đăng Nhập -->
              <div class="toggle-panel-content toggle-panel--register">
                <div class="auth-visual-panel__header">
                  <a class="brand-lockup auth-brand-lockup" href="<?= BASE_URL ?>/index.php">
                    <span class="brand-lockup__mark auth-brand-lockup__mark">S</span>
                    <span class="brand-lockup__copy">
                      <strong>SkinSyntax<span>VN</span></strong>
                      <small>DECODING YOUR SKIN LANGUAGE</small>
                    </span>
                  </a>
                </div>

                <div class="auth-visual-panel__main">
                  <div class="auth-visual-panel__eyebrow"><i class="fas fa-wand-magic-sparkles"></i> Thành viên mới SkinSyntax</div>
                  <h3>Bạn Đã Có Tài Khoản?</h3>
                  <p>Đăng nhập ngay để theo dõi lịch sử đơn hàng, cập nhật Hồ Sơ Da và mở các gợi ý mỹ phẩm cá nhân hóa theo làn da.</p>
                  <button class="btn btn-light w-100 fw-bold auth-panel-switch" data-auth-switch="login">
                    Đăng Nhập Ngay <i class="fas fa-arrow-right"></i>
                  </button>
                </div>

                <div class="auth-visual-panel__footer">
                  <div class="auth-benefits">
                    <div class="auth-benefit"><span class="auth-benefit__icon"><i class="fas fa-leaf"></i></span><span>100% Thuần Chay</span></div>
                    <div class="auth-benefit"><span class="auth-benefit__icon"><i class="fas fa-robot"></i></span><span>Tư vấn skincare cùng AI</span></div>
                    <div class="auth-benefit"><span class="auth-benefit__icon"><i class="fas fa-sliders"></i></span><span>Cá nhân hóa theo làn da</span></div>
                  </div>
                </div>
              </div>

            </div>

            <!-- Panel Controls Trắng (Forms Input) -->
            <div class="col-12 col-md-7 bg-white p-4 p-md-5 auth-forms-panel">
              <div class="auth-modal-body p-0">
                
                <!-- LOGIN FORM -->
                <div class="auth-modal-panel <?= $authModalMode === 'forgot' || $authModalMode === 'register' ? 'd-none' : '' ?>" data-auth-panel="login">
                  <h3 class="fw-bold mb-1" style="font-size: 1.8rem; color: #1A2F1A;">Đăng Nhập</h3>
                  <p style="color: #5C705E; font-size: 0.88rem; margin-bottom: 20px;">Đăng nhập với mạng xã hội hoặc tài khoản email của bạn.</p>
                  
                  <?php if ($showAuthModalFlash && $authModalMode === 'login' && ($flashErrorMessage || $flashSuccessMessage)): ?>
                    <div class="alert alert-<?= $flashErrorMessage ? 'danger' : 'success' ?> auth-modal-alert mb-3" role="alert">
                      <?= h($flashErrorMessage ?: $flashSuccessMessage) ?>
                    </div>
                  <?php endif; ?>

                  <?php if (isset($pendingOAuthLogin['customer_id'])): ?>
                    <?php $hasSocialCode = ($pendingOAuthLogin['email_challenge']['expires'] ?? 0) > time(); ?>
                    <div class="border rounded-3 p-3 mb-3">
                      <p class="fw-bold mb-1">Xác nhận liên kết <?= h(ucfirst($pendingOAuthLogin['provider'])) ?></p>
                      <p class="small mb-2">SkinSyntax đã có tài khoản cho <strong class="text-break"><?= h($pendingOAuthLogin['email']) ?></strong>. Xác nhận bằng mã gửi vào hộp thư để dùng nút đăng nhập này.</p>
                      <?php if ($hasSocialCode): ?>
                        <form method="post" action="<?= BASE_URL ?>/index.php?r=auth_social" class="mb-2">
                          <input type="hidden" name="oauth_link_token" value="<?= h($pendingOAuthLogin['form_token']) ?>">
                          <input type="hidden" name="oauth_link_action" value="verify_code">
                          <label for="socialLinkCode" class="form-label small">Mã xác nhận 6 số</label>
                          <input class="form-control mb-2" type="text" id="socialLinkCode" name="oauth_link_code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
                          <button class="btn btn-success w-100" type="submit">Xác nhận và đăng nhập</button>
                        </form>
                      <?php endif; ?>
                      <form method="post" action="<?= BASE_URL ?>/index.php?r=auth_social">
                        <input type="hidden" name="oauth_link_token" value="<?= h($pendingOAuthLogin['form_token']) ?>">
                        <input type="hidden" name="oauth_link_action" value="send_code">
                        <button class="btn btn-outline-success w-100" type="submit"><?= $hasSocialCode ? 'Gửi lại mã' : 'Gửi mã xác nhận qua email' ?></button>
                      </form>
                    </div>
                  <?php endif; ?>

                  <div class="row g-2 mb-3 auth-social-row">
                    <div class="col-12 col-sm-6 last-used-login-option" data-login-method="google">
                      <a class="btn btn-outline-secondary w-100 d-flex align-items-center justify-content-center gap-2 py-2.5 <?= $googleEnabled ? '' : 'disabled' ?>" href="<?= $googleEnabled ? (BASE_URL . '/index.php?r=auth_social&provider=google') : '#' ?>" style="border-radius: 999px; font-weight: 700; border-color: #E2EADF; color: #1A2F1A; background: #FFF;">
                        <i class="fa-brands fa-google text-danger"></i>
                        <span>Google</span>
                      </a>
                      <span class="last-used-login-badge" data-last-used-badge hidden>Dùng gần đây</span>
                    </div>
                    <div class="col-12 col-sm-6 last-used-login-option" data-login-method="facebook">
                      <a class="btn btn-primary w-100 d-flex align-items-center justify-content-center gap-2 py-2.5 <?= $facebookEnabled ? '' : 'disabled' ?>" href="<?= $facebookEnabled ? (BASE_URL . '/index.php?r=auth_social&provider=facebook') : '#' ?>" style="border-radius: 999px; font-weight: 700; background: #3b5998; border: none; color: #fff;">
                        <i class="fa-brands fa-facebook-f"></i>
                        <span>Facebook</span>
                      </a>
                      <span class="last-used-login-badge" data-last-used-badge hidden>Dùng gần đây</span>
                    </div>
                  </div>

                  <div class="position-relative text-center my-4">
                    <hr style="border-color: #E2EADF;">
                    <span class="position-absolute top-50 start-50 translate-middle bg-white px-2 text-uppercase fw-bold text-muted" style="font-size: 0.72rem; letter-spacing: 0.05em;">HOẶC ĐĂNG NHẬP VỚI SKINSYNTAX</span>
                  </div>

                  <form method="post" action="<?= BASE_URL ?>/index.php?r=xulydangnhap" data-auth-login>
                    <?php if ($pendingOAuthLogin !== null): ?>
                      <input type="hidden" name="oauth_link_token" value="<?= h($pendingOAuthLogin['form_token']) ?>">
                    <?php endif; ?>
                    <div class="mb-3">
                      <label for="authLoginEmail" class="form-label text-uppercase fw-bold small mb-1" style="color: #1A2F1A; font-size: 0.76rem; letter-spacing: 0.05em;">NHẬP EMAIL</label>
                      <div class="position-relative">
                        <input class="form-control" type="email" id="authLoginEmail" name="email" value="<?= h((string)($pendingOAuthLogin['email'] ?? '')) ?>" placeholder="Nhập email" autocomplete="email" style="border-radius: 999px; padding: 12px 18px 12px 44px; background: #F8FAF8; border-color: #E2EADF;" required>
                        <i class="fa-regular fa-envelope position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                      </div>
                    </div>

                    <div class="mb-3">
                      <label for="authLoginPassword" class="form-label text-uppercase fw-bold small mb-1" style="color: #1A2F1A; font-size: 0.76rem; letter-spacing: 0.05em;">NHẬP PASSWORD</label>
                      <div class="position-relative">
                        <input class="form-control" type="password" id="authLoginPassword" name="mat_khau" placeholder="Nhập password" autocomplete="current-password" style="border-radius: 999px; padding: 12px 44px; background: #F8FAF8; border-color: #E2EADF;" required>
                        <i class="fa-solid fa-lock position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                        <button class="btn btn-link position-absolute top-50 end-0 translate-middle-y me-2 text-muted p-0 border-0" type="button" data-password-toggle data-target="authLoginPassword" aria-label="Hiện hoặc ẩn mật khẩu">
                          <i class="fa-regular fa-eye"></i>
                        </button>
                      </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-4">
                      <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="remember_login" value="1" id="rememberLoginModal">
                        <label class="form-check-label small" for="rememberLoginModal" style="color: #5C705E;">Nhớ mật khẩu</label>
                      </div>
                      <a href="#" class="small fw-bold" data-auth-switch="forgot" style="color: #215427; text-decoration: none;">Quên mật khẩu</a>
                    </div>

                    <div class="last-used-login-option" data-login-method="email">
                      <button class="btn w-100 py-3 fw-bold" type="submit" style="background: #215427; color: #fff; border-radius: 999px; font-size: 1rem; border: none;">Đăng nhập</button>
                      <span class="last-used-login-badge" data-last-used-badge hidden>Dùng gần đây</span>
                    </div>
                  </form>
                </div>

                <!-- REGISTER FORM -->
                <div class="auth-modal-panel <?= $authModalMode === 'register' ? '' : 'd-none' ?>" data-auth-panel="register">
                  <?php require __DIR__ . '/../partials/signup-form.php'; ?>
                </div>

                <!-- FORGOT PASSWORD FORM -->
                <div class="auth-modal-panel <?= $authModalMode === 'forgot' ? '' : 'd-none' ?>" data-auth-panel="forgot">
                  <h3 class="fw-bold mb-1" style="font-size: 1.8rem; color: #1A2F1A;">Quên Mật Khẩu</h3>
                  <p style="color: #5C705E; font-size: 0.88rem; margin-bottom: 20px;">Nhập email đã đăng ký. Hệ thống sẽ gửi liên kết đặt lại mật khẩu về hộp thư của bạn.</p>
                  
                  <?php if ($showAuthModalFlash && $authModalMode === 'forgot' && ($flashErrorMessage || $flashSuccessMessage)): ?>
                    <div class="alert alert-<?= $flashErrorMessage ? 'danger' : 'success' ?> auth-modal-alert mb-3" role="alert">
                      <?= h($flashErrorMessage ?: $flashSuccessMessage) ?>
                    </div>
                  <?php endif; ?>
                  
                  <form method="post" action="<?= BASE_URL ?>/index.php?r=gui_lien_ket_dat_lai">
                    <div class="mb-3">
                      <label for="authForgotEmail" class="form-label text-uppercase fw-bold small mb-1" style="color: #1A2F1A; font-size: 0.76rem; letter-spacing: 0.05em;">NHẬP EMAIL</label>
                      <input class="form-control" type="email" id="authForgotEmail" name="email" placeholder="Nhập email của bạn" autocomplete="email" style="border-radius: 999px; padding: 12px 18px; background: #F8FAF8; border-color: #E2EADF;" required>
                    </div>
                    <button class="btn w-100 py-3 fw-bold" type="submit" style="background: #215427; color: #fff; border-radius: 999px; font-size: 1rem; border: none;">Gửi liên kết đặt lại</button>
                  </form>
                  <div class="text-center mt-3 small">
                    <a href="#" class="fw-bold" data-auth-switch="login" style="color: #215427; text-decoration: none;">Quay lại đăng nhập</a>
                  </div>
                </div>

              </div>
            </div>

          </div>
        </div>
      </div>
    </div>
  </div>

  <style>
    /* AsmrProg Modern-Login Silky Smooth Sliding Animation */
    .auth-row-container {
      position: relative;
      overflow: hidden;
      min-height: 560px;
      background: #fff;
    }

    .auth-visual-panel {
      position: relative;
      isolation: isolate;
      overflow: hidden;
      background: linear-gradient(145deg, #1d542c 0%, #215f31 55%, #174727 100%) !important;
    }

    .auth-visual-panel::before,
    .auth-visual-panel::after {
      content: '';
      position: absolute;
      z-index: -1;
      border-radius: 50%;
      pointer-events: none;
    }

    .auth-visual-panel::before {
      width: 230px;
      height: 230px;
      top: -108px;
      right: -88px;
      background: rgba(213, 241, 220, .11);
    }

    .auth-visual-panel::after {
      width: 180px;
      height: 180px;
      bottom: 18px;
      left: -88px;
      border: 1px solid rgba(255, 255, 255, .12);
    }

    @media (min-width: 768px) {
      .auth-row-container {
        display: flex;
      }
      
      .auth-visual-panel {
        position: absolute;
        top: 0;
        left: 0;
        width: 41.666667%;
        height: 100%;
        z-index: 10;
        padding: 1.75rem !important;
        transition: transform 0.6s cubic-bezier(0.65, 0, 0.35, 1);
        box-shadow: 0 0 35px rgba(0, 0, 0, 0.15);
      }

      .auth-forms-panel {
        width: 58.333333%;
        margin-left: 41.666667%;
        min-width: 0;
        transition: margin-left 0.6s cubic-bezier(0.65, 0, 0.35, 1), transform 0.6s cubic-bezier(0.65, 0, 0.35, 1);
        z-index: 1;
      }

      /* Slide Green Panel to Right, Forms to Left in Register Mode */
      .auth-modal-shell.is-register .auth-visual-panel {
        transform: translateX(140%);
      }

      .auth-modal-shell.is-register .auth-forms-panel {
        margin-left: 0;
      }
    }

    /* Smooth Fade & Slide for Green Panel Text Contents */
    .toggle-panel-content {
      display: flex;
      flex: 1;
      min-height: 100%;
      flex-direction: column;
      justify-content: space-between;
      gap: 1.25rem;
      transition: opacity 0.45s ease-in-out, transform 0.5s cubic-bezier(0.65, 0, 0.35, 1);
    }

    .toggle-panel--login {
      opacity: 1;
      transform: translateX(0);
      position: absolute;
      inset: 0;
      padding: 1.75rem;
    }

    .toggle-panel--register {
      opacity: 0;
      transform: translateX(30px);
      position: absolute;
      inset: 0;
      padding: 1.75rem;
      pointer-events: none;
    }

    .auth-modal-shell.is-register .toggle-panel--login {
      opacity: 0;
      transform: translateX(-30px);
      pointer-events: none;
    }

    .auth-modal-shell.is-register .toggle-panel--register {
      opacity: 1;
      transform: translateX(0);
      pointer-events: auto;
    }

    /* Soft entrance animation for Form Panels */
    .auth-modal-panel {
      animation: authFormSlideIn 0.45s cubic-bezier(0.16, 1, 0.3, 1) forwards;
    }

    @keyframes authFormSlideIn {
      from {
        opacity: 0;
        transform: translateY(10px) scale(0.98);
      }
      to {
        opacity: 1;
        transform: translateY(0) scale(1);
      }
    }

    .auth-visual-panel__header {
      flex: 0 0 auto;
    }

    .auth-brand-lockup {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      color: #fff;
      text-decoration: none;
    }

    .auth-brand-lockup__mark {
      display: grid;
      place-items: center;
      width: 42px;
      height: 42px;
      flex: 0 0 42px;
      border-radius: 50%;
      background: #fff;
      color: #215427;
      font-size: 20px;
      font-weight: 800;
    }

    .auth-brand-lockup .brand-lockup__copy strong {
      display: block;
      color: #fff;
      font-size: 20px;
      line-height: 1;
    }

    .auth-brand-lockup .brand-lockup__copy strong span {
      font-size: 14px;
      opacity: .85;
    }

    .auth-brand-lockup .brand-lockup__copy small {
      display: block;
      margin-top: 3px;
      color: #d2e5d5;
      font-size: 9px;
      letter-spacing: .08em;
    }

    .auth-visual-panel__main {
      display: flex;
      flex: 1 1 auto;
      flex-direction: column;
      justify-content: center;
      padding: 1rem 0;
    }

    .auth-visual-panel__eyebrow {
      display: inline-flex;
      align-items: center;
      align-self: flex-start;
      gap: 7px;
      max-width: 100%;
      margin-bottom: 1rem;
      padding: 7px 12px;
      border: 1px solid rgba(255, 255, 255, .12);
      border-radius: 999px;
      background: rgba(255, 255, 255, .14);
      color: #eef8f0;
      font-size: .74rem;
      font-weight: 700;
      line-height: 1.25;
    }

    .auth-visual-panel__main h3 {
      max-width: 18rem;
      margin: 0 0 .8rem;
      color: #fff;
      font-size: clamp(1.55rem, 2vw, 2rem);
      font-weight: 800;
      line-height: 1.18;
    }

    .auth-visual-panel__main p {
      max-width: 19rem;
      margin: 0;
      color: #eaf2ec;
      font-size: .86rem;
      line-height: 1.65;
    }

    .auth-panel-switch {
      min-height: 50px;
      margin-top: 1.4rem;
      border: 0;
      border-radius: 999px;
      background: #fff;
      color: #215427;
      font-size: .92rem;
    }

    .auth-panel-switch i {
      margin-left: .55rem;
      transition: transform .2s ease;
    }

    .auth-panel-switch:hover i,
    .auth-panel-switch:focus-visible i {
      transform: translateX(3px);
    }

    .auth-visual-panel__footer {
      flex: 0 0 auto;
      padding-top: 1rem;
      border-top: 1px solid rgba(255, 255, 255, .18);
    }

    .auth-benefits {
      display: grid;
      gap: .62rem;
    }

    .auth-benefit {
      display: flex;
      align-items: center;
      gap: .62rem;
      min-width: 0;
      color: #e2f0e5;
      font-size: .74rem;
      line-height: 1.35;
    }

    .auth-benefit__icon {
      display: grid;
      place-items: center;
      width: 26px;
      height: 26px;
      flex: 0 0 26px;
      border: 1px solid rgba(255, 255, 255, .18);
      border-radius: 50%;
      background: rgba(255, 255, 255, .1);
      color: #fff;
      font-size: .68rem;
    }
  </style>

  <style>
    .auth-modal-shell {
      width: 100%;
      max-width: 920px;
      margin: 0 auto;
      border-radius: 28px;
      box-shadow: 0 24px 70px rgba(15, 23, 42, 0.18);
    }

    #authModal .modal-dialog {
      width: calc(100% - 24px);
      max-width: 920px;
      margin: .75rem auto;
    }

    #authModal .modal-content {
      max-height: calc(100vh - 24px);
    }

    #authModal .modal-body {
      min-height: 0;
      overflow-x: hidden;
      overflow-y: auto;
    }

    .auth-modal-close {
      position: absolute;
      top: 16px;
      right: 16px;
      width: 42px;
      height: 42px;
      border: 0;
      border-radius: 999px;
      background: rgba(15, 23, 42, 0.16);
      color: #fff;
      z-index: 2;
    }

    .auth-modal-body {
      width: 100%;
      padding: 0;
      background: #fff;
    }

    .auth-modal-panel {
      width: 100%;
    }

    .auth-forms-panel {
      background: #fff;
    }

    .auth-forms-panel .form-control,
    .auth-forms-panel .form-select {
      min-height: 46px;
      transition: border-color .2s ease, box-shadow .2s ease, background-color .2s ease;
    }

    .auth-forms-panel .form-control:focus,
    .auth-forms-panel .form-select:focus {
      background: #fff;
    }


    [data-auth-panel="login"] {
      max-width: 510px;
      margin-inline: auto;
    }

    .auth-social-row {
      margin-top: .25rem;
    }


    .auth-modal-title {
      font-size: 1.95rem;
      font-weight: 800;
      margin-bottom: 6px;
      color: #0f172a;
    }

    .auth-modal-subtitle {
      color: #64748b;
      margin-bottom: 18px;
      line-height: 1.6;
    }

    .auth-modal-socials {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 12px;
    }

    .auth-social-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      min-height: 52px;
      border-radius: 14px;
      font-weight: 700;
      border: 1px solid #d7deea;
      background: #fff;
      color: #0f172a;
    }

    .auth-social-btn--facebook {
      background: #32539f;
      border-color: #32539f;
      color: #fff;
    }

    .auth-social-btn--disabled {
      opacity: .68;
    }

    .auth-config-hint {
      margin-top: 10px;
      font-size: 0.86rem;
      color: #64748b;
    }

    .auth-modal-divider {
      position: relative;
      margin: 20px 0;
      text-align: center;
      color: #64748b;
    }

    .auth-modal-divider::before {
      content: '';
      position: absolute;
      top: 50%; left: 0; right: 0;
      border-top: 1px solid #e2e8f0;
    }

    .auth-modal-divider span {
      position: relative;
      background: #fff;
      padding: 0 12px;
    }

    .auth-modal-input {
      border-radius: 999px;
      min-height: 54px;
      padding-left: 18px;
      background: #f8fafc;
      border-color: #e4e7ec;
    }

    .auth-modal-input:focus {
      border-color: var(--brand);
      box-shadow: 0 0 0 .2rem rgba(15,107,62,.12);
    }

    .auth-modal-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 10px;
      margin-bottom: 18px;
    }

    .auth-modal-check {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      color: #334155;
      font-size: 0.95rem;
    }

    .auth-modal-link {
      color: #0f6b3e;
      font-weight: 700;
    }

    .auth-modal-submit {
      width: 100%;
      min-height: 54px;
      font-size: 1.05rem;
      font-weight: 800;
    }

    .auth-modal-alert {
      margin-bottom: 14px;
      border-radius: 16px;
    }


    @media (min-width: 768px) and (max-width: 991.98px) {
      .auth-forms-panel {
        padding: 1.5rem !important;
      }

      .auth-visual-panel__main h3 {
        font-size: 1.55rem;
      }

      .auth-visual-panel__main p {
        font-size: .8rem;
      }
    }

    @media (max-width: 767.98px) {
      #authModal .modal-content {
        max-height: calc(100dvh - 24px - env(safe-area-inset-top) - env(safe-area-inset-bottom));
      }

      .auth-row-container {
        min-height: 0;
        overflow: visible;
      }

      #authModal .modal-content {
        border-radius: 20px;
      }

      .auth-forms-panel {
        padding: 3.5rem 1.25rem 1.25rem !important;
      }

      .auth-modal-body {
        padding: 0 !important;
      }

    }

    @media (max-width: 575.98px) {
      .auth-modal-socials {
        grid-template-columns: 1fr;
      }

      .auth-modal-title {
        font-size: 1.6rem;
      }

      .auth-modal-row {
        flex-direction: column;
        align-items: flex-start;
      }

    }
  </style>

  <script>
    var initializeAuth = function () {
      var authModalElement = document.getElementById('authModal');
      if (!authModalElement) {
        return;
      }

      var authModal = typeof bootstrap !== 'undefined' ? new bootstrap.Modal(authModalElement) : null;
      var panels = authModalElement.querySelectorAll('[data-auth-panel]');
      var switchers = authModalElement.querySelectorAll('[data-auth-switch]');
      var triggers = document.querySelectorAll('[data-auth-tab]');
      var initialMode = <?= json_encode($authModalMode) ?>;
      var passwordToggles = authModalElement.querySelectorAll('[data-password-toggle]');

      var authModalShell = authModalElement.querySelector('.auth-modal-shell');
      var setPanel = function (mode) {
        panels.forEach(function (panel) {
          panel.classList.toggle('d-none', panel.getAttribute('data-auth-panel') !== mode);
        });
        if (authModalShell) {
          authModalShell.classList.toggle('is-register', mode === 'register');
        }
      };

      switchers.forEach(function (link) {
        link.addEventListener('click', function (event) {
          event.preventDefault();
          setPanel(link.getAttribute('data-auth-switch'));
        });
      });

      triggers.forEach(function (trigger) {
        trigger.addEventListener('click', function () {
          setPanel(trigger.getAttribute('data-auth-tab') || 'login');
        });
      });

      passwordToggles.forEach(function (toggle) {
        toggle.addEventListener('click', function () {
          var targetId = toggle.getAttribute('data-target');
          var targetInput = targetId ? document.getElementById(targetId) : null;
          var icon = toggle.querySelector('i');

          if (!targetInput) {
            return;
          }

          var nextType = targetInput.getAttribute('type') === 'password' ? 'text' : 'password';
          targetInput.setAttribute('type', nextType);

          if (icon) {
            icon.classList.toggle('fa-eye', nextType === 'password');
            icon.classList.toggle('fa-eye-slash', nextType !== 'password');
          }
        });
      });


      if (initialMode === 'login' || initialMode === 'forgot' || initialMode === 'register') {
        setPanel(initialMode);
        if (authModal) {
          authModal.show();
        }
      }
    };

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initializeAuth);
    } else {
      initializeAuth();
    }
  </script>
<?php endif; ?>

<div class="container mt-3 flash-stack">
  <?php if (!$showAuthModalFlash && $flashSuccessMessage): ?>
    <div class="alert alert-success alert-elevated alert-dismissible fade show" role="status" aria-live="polite">
      <?= h($flashSuccessMessage) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng thông báo"></button>
    </div>
  <?php endif; ?>
  <?php if (!$showAuthModalFlash && $flashErrorMessage): ?>
    <div class="alert alert-danger alert-elevated"><?= h($flashErrorMessage) ?></div>
  <?php endif; ?>
</div>

<main class="page-shell">
