<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quản trị SkinSyntaxVN</title>
    <meta name="ss-admin-context" content="<?= htmlspecialchars(class_exists('AdminPreviewContext') ? AdminPreviewContext::context() : '', ENT_QUOTES, 'UTF-8') ?>">
    <meta name="ss-admin-cacheable" content="<?= (http_response_code() ?: 200) === 200 ? '1' : '0' ?>">
    <link rel="icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/images/favicon.svg">
    <link rel="alternate icon" href="<?= BASE_URL ?>/favicon.ico">
    <link rel="preload" href="<?= BASE_URL ?>/assets/fonts/quicksand-latin-v1.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?= BASE_URL ?>/assets/fonts/quicksand-vi-v1.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/storefront-fonts.css?v=<?= (int)@filemtime(dirname(__DIR__, 3) . '/public/assets/css/storefront-fonts.css') ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/fontawesome.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin.css?v=<?= (int)@filemtime(dirname(__DIR__, 3) . '/public/assets/css/admin.css') ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/admin-preview.css?v=3">
    <?php if (in_array($_GET['r'] ?? 'admin_dashboard', ['admin', 'admin_dashboard', 'staff_dashboard', 'admin_reports'], true)): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" crossorigin="anonymous" defer></script>
    <?php endif; ?>
    <script>
        (function() {
            var theme = localStorage.getItem('skinsyntax_admin_theme') || 'light';
            if (theme === 'dark') {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
            var collapsed = localStorage.getItem('skinsyntax_admin_collapsed') === 'true';
            if (collapsed) {
                document.documentElement.classList.add('sidebar-is-collapsed');
            }
        })();
    </script>
</head>
<body class="admin-body">
<?php
$adminName = $_SESSION['admin_name'] ?? $_SESSION['ho_ten'] ?? 'Admin';
$currentRoute = $_GET['r'] ?? 'admin_dashboard';
$currentRole = current_role();
$notificationCenter = $notificationCenter ?? [];
$pendingOrdersCount = (int)($notificationCenter['pending_orders_count'] ?? 0);
$pendingChatsCount = (int)($notificationCenter['pending_chats_count'] ?? 0);
$unseenCount = (int)($notificationCenter['unseen_count'] ?? 0);
$notificationOrders = $notificationCenter['orders'] ?? [];
$notificationReviews = $notificationCenter['reviews'] ?? [];
$notificationQuestions = $notificationCenter['questions'] ?? [];
$notificationChats = $notificationCenter['chats'] ?? [];
$orderNotificationRoute = user_can_access_route('admin_orders') ? 'admin_orders' : 'staff_orders';
$canSeeAiIdolAlerts = user_can_access_route('admin_ai_idol');
$isAdmin = $currentRole === 'admin';
$canSeeAftercare = in_array($currentRole, ['admin', 'nhanvien'], true)
    && (int)((current_user() ?? [])['ma_nv'] ?? 0) > 0;

$formatAdminNoticeDate = static function ($value): string {
    if ($value instanceof \MongoDB\BSON\UTCDateTime) {
        return $value->toDateTime()->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('d/m H:i');
    }
    $text = trim((string)($value ?? ''));
    if ($text === '' || $text === '0') {
        return '';
    }
    $timestamp = strtotime($text);
    return ($timestamp !== false && $timestamp > 0) ? date('d/m H:i', $timestamp) : '';
};

// Grouped Menu Navigation Architecture
$menuGroups = [
    [
        'title' => 'Tổng quan',
        'items' => [
            [
                'route' => 'admin_dashboard',
                'icon' => 'bi bi-grid-1x2-fill',
                'label' => 'Tổng quan',
                'meta' => 'Tổng quan hệ thống',
                'active' => $currentRoute === 'admin_dashboard',
            ]
        ]
    ],
    [
        'title' => 'Kinh doanh',
        'items' => [
            [
                'route' => $isAdmin ? 'admin_sp' : 'staff_products',
                'icon' => 'bi bi-box-seam-fill',
                'label' => 'Sản phẩm',
                'meta' => 'Danh sách & Tồn kho',
                'active' => strpos($currentRoute, 'admin_sp') === 0 || strpos($currentRoute, 'staff_product') === 0 || strpos($currentRoute, 'staff_sp') === 0,
            ],
            [
                'route' => 'admin_tag_review',
                'icon' => 'bi bi-tags-fill',
                'label' => 'Duyệt nhãn',
                'meta' => 'Gợi ý AI chờ xác nhận',
                'active' => strpos($currentRoute, 'admin_tag_review') === 0,
            ],
            [
                'route' => 'admin_search_ops',
                'icon' => 'bi bi-activity',
                'label' => 'Tìm kiếm',
                'meta' => 'Đồng bộ & giám sát',
                'active' => strpos($currentRoute, 'admin_search_ops') === 0,
            ],
            [
                'route' => 'admin_conflict_rules',
                'icon' => 'bi bi-exclamation-triangle-fill',
                'label' => 'Xung đột thành phần',
                'meta' => 'Luật cảnh báo giỏ hàng',
                'active' => strpos($currentRoute, 'admin_conflict_rules') === 0,
            ],
            [
                'route' => 'admin_inventory_batches',
                'icon' => 'bi bi-calendar2-range-fill',
                'label' => 'Kho & Lô hàng',
                'meta' => 'Hạn dùng & tồn theo lô',
                'active' => strpos($currentRoute, 'admin_inventory_') === 0,
            ],
            [
                'route' => 'admin_categories',
                'icon' => 'bi bi-layers-fill',
                'label' => 'Danh mục',
                'meta' => 'Cấu trúc ngành hàng',
                'active' => strpos($currentRoute, 'admin_categories') === 0,
            ],
            [
                'route' => 'admin_vouchers',
                'icon' => 'bi bi-ticket-perforated-fill',
                'label' => 'Voucher',
                'meta' => 'Mã giảm giá & ưu đãi',
                'active' => strpos($currentRoute, 'admin_voucher') === 0 || strpos($currentRoute, 'admin_vouchers') === 0,
            ],
            [
                'route' => 'admin_flash_sales',
                'icon' => 'bi bi-lightning-charge-fill',
                'label' => 'Flash Sale',
                'meta' => 'Chiến dịch & Giá sốc',
                'active' => strpos($currentRoute, 'admin_flash_sale') === 0,
            ],
            [
                'route' => $isAdmin ? 'admin_orders' : 'staff_orders',
                'icon' => 'bi bi-receipt-cutoff',
                'label' => 'Đơn hàng',
                'meta' => 'Giám sát & xử lý đơn',
                'active' => strpos($currentRoute, 'admin_order') === 0 || strpos($currentRoute, 'staff_order') === 0,
            ],
            [
                'route' => 'admin_aftercare',
                'icon' => 'bi bi-arrow-left-right',
                'label' => 'Đổi trả & hoàn tiền',
                'meta' => 'Yêu cầu đổi trả & phiếu hoàn tiền',
                'active' => in_array($currentRoute, ['admin_aftercare', 'order_aftercare'], true),
                'visible' => $canSeeAftercare,
            ],
            [
                'route' => 'admin_lives',
                'icon' => 'bi bi-camera-reels-fill',
                'label' => 'Livestream',
                'meta' => 'Quản lý Live & Ghim SP',
                'active' => strpos($currentRoute, 'admin_live') === 0,
            ]
        ]
    ],
    [
        'title' => 'Nội dung AI',
        'items' => [
            [
                'route' => 'admin_ai_idol',
                'icon' => 'bi bi-stars',
                'label' => 'Syna Studio',
                'meta' => 'Syna · Kịch bản · Video',
                'active' => strpos($currentRoute, 'admin_ai_idol') === 0,
            ],
            [
                'route' => 'admin_ai_product_videos',
                'icon' => 'bi bi-film',
                'label' => 'Video trang sản phẩm',
                'meta' => 'Xuất bản · Voucher xem video',
                'active' => $currentRoute === 'admin_ai_product_videos',
            ]
        ]
    ],
    [
        'title' => 'Khách hàng',
        'items' => [
            [
                'route' => 'admin_users',
                'icon' => 'bi bi-people-fill',
                'label' => 'Khách hàng & nhân viên',
                'meta' => 'Tài khoản & Phân quyền',
                'active' => strpos($currentRoute, 'admin_users') === 0,
            ],
            [
                'route' => 'staff_reviews',
                'icon' => 'bi bi-star-half',
                'label' => 'Đánh giá sản phẩm',
                'meta' => 'Chăm sóc phản hồi',
                'active' => strpos($currentRoute, 'staff_reviews') === 0 || strpos($currentRoute, 'staff_review_') === 0,
            ],
            [
                'route' => 'admin_questions',
                'icon' => 'bi bi-question-circle-fill',
                'label' => 'Hỏi đáp sản phẩm',
                'meta' => 'Giải đáp thắc mắc',
                'active' => strpos($currentRoute, 'admin_question') === 0,
            ],
            [
                'route' => 'staff_chats',
                'icon' => 'bi bi-chat-dots-fill',
                'label' => 'Chat hỗ trợ',
                'meta' => 'Tư vấn trực tiếp',
                'active' => strpos($currentRoute, 'staff_chats') === 0 || strpos($currentRoute, 'staff_chat_') === 0,
            ]
        ]
    ],
    [
        'title' => 'Hệ thống',
        'items' => [
            [
                'route' => 'staff_dashboard',
                'icon' => 'bi bi-headset',
                'label' => 'Công việc',
                'meta' => 'Hỗ trợ công việc',
                'active' => $currentRoute === 'staff_dashboard',
            ],
            [
                'route' => 'admin_reports',
                'icon' => 'bi bi-pie-chart-fill',
                'label' => 'Báo cáo',
                'meta' => 'Doanh thu & hiệu suất',
                'active' => strpos($currentRoute, 'admin_reports') === 0,
            ],
            [
                'route' => 'admin_feature_feedback',
                'icon' => 'bi bi-ui-checks-grid',
                'label' => 'Khảo sát & đánh giá',
                'meta' => 'Likert & góp ý người dùng',
                'active' => $currentRoute === 'admin_feature_feedback',
            ],
            [
                'route' => 'admin_content_articles',
                'icon' => 'bi bi-journal-text',
                'label' => 'Cẩm nang Skincare',
                'meta' => 'Bài viết & xuất bản',
                'active' => strpos($currentRoute, 'admin_content_') === 0,
            ]
        ]
    ]
];

// Determine Current Page Label for Breadcrumb
$pageTitleDisplay = 'Tổng quan hệ thống';
foreach ($menuGroups as $group) {
    foreach ($group['items'] as $item) {
        if ($item['active']) {
            $pageTitleDisplay = $item['label'];
            break 2;
        }
    }
}
?>

<div class="admin-sidebar-backdrop" id="sidebarBackdrop"></div>

<aside class="admin-sidebar" id="adminSidebar">
    <div class="admin-sidebar-header">
        <a href="index.php?r=admin_dashboard" class="admin-brand-logo" aria-label="Quản trị SkinSyntaxVN" title="Quản trị SkinSyntaxVN">
            <div class="admin-brand-icon">
                <i class="bi bi-stars fs-5"></i>
            </div>
            <div class="admin-brand-text">
                <span class="admin-brand-title">SkinSyntaxVN</span>
                <span class="admin-brand-subtitle">Quản trị</span>
            </div>
        </a>
    </div>

    <nav class="admin-sidebar-nav">
        <?php foreach ($menuGroups as $group): ?>
            <?php
            $accessibleItems = array_filter($group['items'], static function ($item) {
                return ($item['visible'] ?? true) && user_can_access_route($item['route']);
            });
            if (empty($accessibleItems)) continue;
            ?>
            <div class="sidebar-section-label"><?= h($group['title']) ?></div>
            <?php foreach ($accessibleItems as $item): ?>
                <a href="index.php?r=<?= h($item['route']) ?>" class="sidebar-menu-link <?= $item['active'] ? 'menu-active' : '' ?>" data-admin-sidebar-link="1" title="<?= h($item['label']) ?>"<?= $item['active'] ? ' aria-current="' . ($currentRoute === $item['route'] ? 'page' : 'location') . '"' : '' ?>>
                    <i class="<?= h($item['icon']) ?>" aria-hidden="true"></i>
                    <span class="menu-link-text">
                        <span><?= h($item['label']) ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="p-3 border-top mt-auto">
        <a href="index.php?r=dangxuat" class="sidebar-menu-link text-danger m-0" style="border-radius: 12px;">
            <i class="bi bi-box-arrow-right fs-5"></i>
            <span class="menu-link-text">
                <span class="fw-bold">Đăng xuất</span>
            </span>
        </a>
    </div>
</aside>

<div class="admin-main">
    <header class="admin-top-header">
        <div class="d-flex align-items-center gap-3">
            <button type="button" class="admin-toggle-sidebar-btn" id="sidebarToggleBtn" aria-controls="adminSidebar" aria-expanded="true" aria-label="Thu gọn thanh bên" title="Thu gọn thanh bên">
                <i class="bi bi-list fs-5"></i>
            </button>
            <!-- Header Quick Search Bar -->
            <form class="d-none d-lg-flex align-items-center ms-3" method="get" action="index.php" style="width: 240px;">
                <input type="hidden" name="r" value="admin_orders">
                <div class="input-group input-group-sm overflow-hidden" style="border: 1px solid var(--admin-border); border-radius: 6px; background: var(--admin-surface);">
                    <span class="input-group-text bg-transparent border-0 pe-1 text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control border-0 bg-transparent ps-1 small" name="q" placeholder="Tìm đơn hàng" aria-label="Tìm đơn hàng" style="font-size: 0.82rem;">
                </div>
            </form>
        </div>

        <div class="d-flex align-items-center gap-2.5 gap-2">
            <!-- AsmrProg Style Theme Toggler Pill -->
            <div class="theme-toggler" id="themeToggleBtn" title="Chuyển chế độ Sáng/Tối">
                <span class="theme-option active" id="themeSunOpt"><i class="bi bi-sun-fill"></i></span>
                <span class="theme-option" id="themeMoonOpt"><i class="bi bi-moon-stars-fill"></i></span>
            </div>

            <!-- Website Link -->
            <a href="<?= BASE_URL ?>/index.php?r=home" target="_blank" class="btn btn-sm btn-outline-secondary px-3 py-1.5 fw-semibold" style="border-radius: 6px; font-size: 0.8rem;" title="Mở trang chủ khách hàng">
                <i class="bi bi-box-arrow-up-right me-1.5"></i>
                <span class="d-none d-md-inline">Xem Website</span>
            </a>

            <!-- Notification Bell Dropdown -->
            <div class="dropdown position-relative">
                <button type="button" class="admin-bell-btn" id="adminNotificationButton" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Thông báo">
                    <i class="bi bi-bell-fill fs-6"></i>
                    <?php if ($unseenCount > 0): ?>
                        <span class="admin-bell-badge" id="adminNotificationBadge"><?= h((string)($unseenCount > 99 ? '99+' : $unseenCount)) ?></span>
                    <?php endif; ?>
                </button>
                <div class="dropdown-menu dropdown-menu-end admin-notification-menu shadow-sm" aria-labelledby="adminNotificationButton" style="border-radius: 8px; border: 1px solid var(--admin-border);">
                    <div class="admin-notification-header d-flex align-items-center justify-content-between">
                        <div>
                            <div class="fw-bold text-dark">Thông báo hệ thống</div>
                            <div class="small text-muted"><?= h((string)$pendingOrdersCount) ?> đơn chờ, <?= h((string)$pendingChatsCount) ?> chat hỗ trợ.</div>
                        </div>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold text-success" id="markAllReadBtn" style="font-size: 0.75rem;">
                            Đã đọc
                        </button>
                    </div>

                    <div class="admin-notification-body">
                        <?php if ($canSeeAiIdolAlerts): ?>
                            <div id="aiIdolNotificationGroup" hidden></div>
                        <?php endif; ?>
                        <div class="admin-notification-section">
                            <div class="small fw-semibold text-uppercase text-muted">Đơn hàng mới</div>
                        </div>
                        <?php if (empty($notificationOrders)): ?>
                            <div class="admin-notification-empty">Chưa có đơn hàng mới cần xử lý.</div>
                        <?php else: ?>
                            <?php foreach ($notificationOrders as $order): ?>
                                <a class="admin-notification-item" href="index.php?r=<?= h($orderNotificationRoute) ?>&detail=<?= (int)($order['ma_hoa_don'] ?? 0) ?>">
                                    <div class="d-flex justify-content-between gap-3">
                                        <div>
                                            <div class="fw-semibold"><?= h((string)($order['tieu_de_thong_bao'] ?? 'Đơn hàng')) ?> #<?= h((string)($order['ma_hoa_don'] ?? '')) ?></div>
                                            <div class="small text-muted"><?= h((string)($order['ho_ten'] ?? $order['email'] ?? 'Khách hàng')) ?></div>
                                        </div>
                                        <div class="small text-muted text-end"><?= h($formatAdminNoticeDate($order['thoi_gian'] ?? null)) ?></div>
                                    </div>
                                    <?php if (!empty($order['noi_dung_thong_bao'])): ?><div class="small text-muted mt-1"><?= h((string)$order['noi_dung_thong_bao']) ?></div><?php endif; ?>
                                    <div class="small mt-1 text-success fw-semibold"><?= vnd($order['tong_tien'] ?? 0) ?></div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <div class="admin-notification-section">
                            <div class="small fw-semibold text-uppercase text-muted">Đánh giá mới</div>
                        </div>
                        <?php if (empty($notificationReviews)): ?>
                            <div class="admin-notification-empty">Chưa có đánh giá mới cần phản hồi.</div>
                        <?php else: ?>
                            <?php foreach ($notificationReviews as $notice): ?>
                                <a class="admin-notification-item" href="index.php?r=staff_reviews&detail=<?= (int)($notice['ma_danh_gia'] ?? 0) ?>">
                                    <div class="d-flex justify-content-between gap-3">
                                        <div>
                                            <div class="fw-semibold"><?= h((string)($notice['tieu_de'] ?? 'Đánh giá mới')) ?></div>
                                            <div class="small text-muted"><?= h((string)($notice['noi_dung'] ?? '')) ?></div>
                                        </div>
                                        <div class="small text-muted text-end"><?= h($formatAdminNoticeDate($notice['thoi_gian'] ?? null)) ?></div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <div class="admin-notification-section">
                            <div class="small fw-semibold text-uppercase text-muted">Hỏi đáp mới</div>
                        </div>
                        <?php if (empty($notificationQuestions)): ?>
                            <div class="admin-notification-empty">Chưa có câu hỏi sản phẩm mới.</div>
                        <?php else: ?>
                            <?php foreach ($notificationQuestions as $notice): ?>
                                <a class="admin-notification-item" href="<?= h((string)($notice['link'] ?? 'index.php?r=admin_questions')) ?>">
                                    <div class="d-flex justify-content-between gap-3">
                                        <div>
                                            <div class="fw-semibold"><?= h((string)($notice['tieu_de'] ?? 'Hỏi đáp mới')) ?></div>
                                            <div class="small text-muted"><?= h((string)($notice['noi_dung'] ?? '')) ?></div>
                                        </div>
                                        <div class="small text-muted text-end"><?= h($formatAdminNoticeDate($notice['thoi_gian'] ?? null)) ?></div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <div class="admin-notification-section">
                            <div class="small fw-semibold text-uppercase text-muted">Chat cần hỗ trợ</div>
                        </div>
                        <?php if (empty($notificationChats)): ?>
                            <div class="admin-notification-empty">Chưa có cuộc chat mới cần phản hồi.</div>
                        <?php else: ?>
                            <?php foreach ($notificationChats as $chat): ?>
                                <a class="admin-notification-item" href="index.php?r=staff_chats&ma_kh=<?= (int)($chat['ma_kh'] ?? 0) ?>">
                                    <div class="d-flex justify-content-between gap-3">
                                        <div class="fw-semibold"><?= h((string)($chat['ho_ten'] ?? 'Khách hàng')) ?></div>
                                        <div class="small text-muted text-end"><?= h(!empty($chat['cap_nhat_cuoi']) ? date('d/m H:i', strtotime((string)$chat['cap_nhat_cuoi'])) : '') ?></div>
                                    </div>
                                    <div class="small text-muted mt-1"><?= h((string)($chat['tin_nhan_moi'] ?? '')) ?></div>
                                    <div class="small mt-1 text-danger fw-semibold"><?= h((string)($chat['tin_chua_phan_hoi'] ?? 0)) ?> tin chưa phản hồi</div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Admin Profile Dropdown -->
            <div class="dropdown">
                <button type="button" class="btn p-1 d-flex align-items-center gap-2 border-0 bg-transparent" id="adminProfileDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="d-inline-flex align-items-center justify-content-center text-white fw-bold shadow-sm" style="width: 34px; height: 34px; border-radius: 6px; background: #183B2B; font-size: 0.9rem;">
                        <?= htmlspecialchars(mb_substr((string)$adminName, 0, 1), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <div class="d-none d-md-flex flex-column text-start">
                        <span class="fw-semibold small lh-1" style="color: var(--admin-text); font-size: 0.82rem;"><?= htmlspecialchars((string)$adminName, ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="badge mt-1" style="font-size: 0.65rem; background: #EBF2EE; color: #183B2B; border: 1px solid #C8DACF; border-radius: 4px; width: fit-content;"><?= $isAdmin ? 'Administrator' : 'Staff Support' ?></span>
                    </div>
                    <i class="bi bi-chevron-down small text-muted d-none d-md-inline ms-1" style="font-size: 0.75rem;"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border p-2" aria-labelledby="adminProfileDropdown" style="min-width: 200px; border-radius: 8px; border-color: var(--admin-border) !important;">
                    <li class="px-3 py-2 border-bottom mb-1">
                        <div class="fw-semibold text-dark small" style="font-size: 0.84rem;"><?= htmlspecialchars((string)$adminName, ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="small text-muted" style="font-size: 0.76rem;"><?= $isAdmin ? 'Quản trị viên hệ thống' : 'Nhân viên chăm sóc' ?></div>
                    </li>
                    <li><a class="dropdown-item rounded py-1.5 small fw-medium" href="<?= BASE_URL ?>/index.php?r=hoso" style="border-radius: 4px; font-size: 0.82rem;"><i class="bi bi-person me-2 text-muted"></i> Hồ sơ cá nhân</a></li>
                    <li><a class="dropdown-item rounded py-1.5 small fw-medium" href="<?= BASE_URL ?>/index.php?r=home" target="_blank" style="border-radius: 4px; font-size: 0.82rem;"><i class="bi bi-globe me-2 text-muted"></i> Trang chủ thương mại</a></li>
                    <li><hr class="dropdown-divider my-1"></li>
                    <li><a class="dropdown-item rounded py-1.5 small fw-semibold text-danger" href="index.php?r=dangxuat" style="border-radius: 4px; font-size: 0.82rem;"><i class="bi bi-box-arrow-right me-2"></i> Đăng xuất</a></li>
                </ul>
            </div>
        </div>
    </header>

    <div class="px-4 pt-3">
        <?php if ($m = get_flash('success')): ?>
            <div class="alert alert-success border-0 shadow-sm rounded-4" style="background: #DCFCE7; color: #15803D;"><?= h($m) ?></div>
        <?php endif; ?>
        <?php if ($m = get_flash('error')): ?>
            <div class="alert alert-danger border-0 shadow-sm rounded-4" style="background: #FEE2E2; color: #B91C1C;"><?= h($m) ?></div>
        <?php endif; ?>
    </div>

    <script>
    (function () {
        var pageScrollKey = 'adminPageScrollPosition';
        var sidebarScrollKey = 'adminSidebarScrollPosition';
        var sidebarNav = document.querySelector('.admin-sidebar-nav');
        var sidebarLinks = document.querySelectorAll('[data-admin-sidebar-link]');

        if (typeof history !== 'undefined' && 'scrollRestoration' in history) {
            history.scrollRestoration = 'manual';
        }

        try {
            var storedPageScroll = window.sessionStorage.getItem(pageScrollKey);
            if (storedPageScroll !== null) {
                var y = parseInt(storedPageScroll, 10);
                window.requestAnimationFrame(function () {
                    window.requestAnimationFrame(function () {
                        window.scrollTo(0, Number.isNaN(y) ? 0 : y);
                    });
                });
                window.sessionStorage.removeItem(pageScrollKey);
            }

            if (sidebarNav) {
                var storedSidebarScroll = window.sessionStorage.getItem(sidebarScrollKey);
                if (storedSidebarScroll !== null) {
                    sidebarNav.scrollTop = parseInt(storedSidebarScroll, 10) || 0;
                }
            }
        } catch (error) {
            // Ignore storage errors and keep default navigation behavior.
        }

        sidebarLinks.forEach(function (link) {
            link.addEventListener('click', function () {
                try {
                    window.sessionStorage.setItem(pageScrollKey, String(window.scrollY || window.pageYOffset || 0));
                    if (sidebarNav) {
                        window.sessionStorage.setItem(sidebarScrollKey, String(sidebarNav.scrollTop || 0));
                    }
                } catch (error) {
                    // Ignore storage errors and continue navigation.
                }
            });
        });

        var bellButton = document.getElementById('adminNotificationButton');
        if (bellButton) {
            var markedSeen = false;
            var markSeen = function () {
                if (markedSeen) {
                    return;
                }
                markedSeen = true;

                var badge = document.getElementById('adminNotificationBadge');
                if (badge) {
                    badge.remove();
                }

                fetch('index.php?r=admin_notifications_seen', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                }).catch(function () {
                    markedSeen = false;
                });
            };

            bellButton.addEventListener('click', markSeen, { once: true });
        }
    }());
    </script>
    <?php if ($canSeeAiIdolAlerts): ?>
        <?php $adminAssets = dirname(__DIR__, 3) . '/public/assets'; ?>
        <script src="<?= BASE_URL ?>/assets/js/ai-idol-approval.js?v=<?= (int)@filemtime($adminAssets . '/js/ai-idol-approval.js') ?>" defer></script>
        <script src="<?= BASE_URL ?>/assets/js/admin-ai-idol-alerts.js?v=<?= (int)@filemtime($adminAssets . '/js/admin-ai-idol-alerts.js') ?>" defer></script>
    <?php endif; ?>


