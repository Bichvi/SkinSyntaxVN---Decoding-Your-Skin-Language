<?php
$backendRoot = is_dir(__DIR__ . '/backend/app')
    ? realpath(__DIR__ . '/backend')
    : (is_dir(__DIR__ . '/../../backend/app')
        ? realpath(__DIR__ . '/../../backend')
        : (is_dir(__DIR__ . '/../app')
            ? realpath(__DIR__ . '/..')
            : (is_dir('/var/www/html/app') ? '/var/www/html' : realpath(__DIR__))));
require_once $backendRoot . '/app/services/StorefrontLoadingShell.php';
StorefrontLoadingShell::respondIfNeeded(__DIR__);
// frontend/public/index.php - Primary Public Web Entry Point
ini_set('memory_limit', '256M');
@set_time_limit(120);
@ini_set('max_execution_time', '120');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Request GET chỉ-đọc do live-filter.js gửi khi gõ/đổi bộ lọc: nhả khóa session ngay để các request
// song song cùng phiên không phải xếp hàng. $_SESSION vẫn đọc được (đăng nhập, vai trò, giỏ hàng...).
// Enter/nút Tìm gửi thêm X-Live-Commit nên giữ khóa và ghi session bình thường (lịch sử tìm kiếm).
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
    && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'live-filter'
    && !isset($_SERVER['HTTP_X_LIVE_COMMIT'])
    && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
// Trình duyệt tải trước (Speculation Rules, header Sec-Purpose: prefetch): chỉ đọc session rồi nhả khóa ngay,
// để request tải trước không chặn trang người dùng thực sự bấm; mọi thay đổi $_SESSION của nó bị bỏ qua.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
    && (stripos((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? ''), 'prefetch') !== false
        || ($_SERVER['HTTP_X_SS_REVALIDATE'] ?? '') === '1')
    && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

require_once $backendRoot . '/app/config/config.php';

$autoloadCandidates = [
    $backendRoot . '/vendor/autoload.php',
    dirname($backendRoot) . '/vendor/autoload.php',
];
foreach ($autoloadCandidates as $autoloadFile) {
    if (file_exists($autoloadFile)) {
        require_once $autoloadFile;
        break;
    }
}

$baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$baseUrl = str_replace('\\', '/', $baseUrl);
if (is_dir(__DIR__ . '/frontend/public/assets') && !is_dir(__DIR__ . '/assets')) {
    $baseUrl .= '/frontend/public';
}
if (!defined('BASE_URL')) {
    define('BASE_URL', $baseUrl === '' ? '.' : $baseUrl);
}

require_once $backendRoot . '/app/config/db.php';
if (is_file($backendRoot . '/app/services/CacheService.php')) {
    require_once $backendRoot . '/app/services/CacheService.php';
}

$helpersFile = defined('VIEW_DIR') && is_file(VIEW_DIR . '/helpers.php')
    ? VIEW_DIR . '/helpers.php'
    : (is_file(__DIR__ . '/frontend/views/helpers.php')
        ? __DIR__ . '/frontend/views/helpers.php'
        : (is_file(__DIR__ . '/../views/helpers.php') ? __DIR__ . '/../views/helpers.php' : $backendRoot . '/app/helpers.php'));

if (is_file($helpersFile)) {
    require_once $helpersFile;
}
if (function_exists('ss_emit_page_headers')) {
    ss_emit_page_headers();
}

require_once $backendRoot . '/app/services/ProductEventTracker.php';
require_once $backendRoot . '/app/services/RewardRules.php';
ProductEventTracker::ensureCookie();

if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
}
ob_start(static function ($buffer) {
    return function_exists('fixMojibake') ? fixMojibake($buffer) : $buffer;
});

// MongoDB uses lazy server selection, so a transient Atlas DNS failure can
// happen on the first query rather than while constructing the client. Keep
// that infrastructure error user-facing and actionable instead of exposing a
// PHP stack trace or logging the user out of a valid admin session.
function ss_render_db_unavailable(): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('Retry-After: 5');
    header('X-SS-No-Store-Page: 1');
    echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>SkinSyntaxVN - Tạm thời gián đoạn</title><style>body{font-family:Arial,sans-serif;background:#f7faf8;color:#183b2b;margin:0;display:grid;place-items:center;min-height:100vh}.box{max-width:560px;margin:24px;padding:32px;border:1px solid #c8dacf;border-radius:14px;background:#fff;box-shadow:0 8px 30px rgba(24,59,43,.08)}h1{font-size:22px;margin:0 0 12px}p{line-height:1.6;color:#52645b}.btn{display:inline-block;margin-top:8px;padding:10px 16px;border-radius:8px;background:#183b2b;color:#fff;text-decoration:none;font-weight:700}</style></head><body><main class="box"><h1>Dữ liệu đang tạm thời chưa kết nối được</h1><p>Hệ thống không lấy được dữ liệu từ máy chủ MongoDB trong lúc này. Vui lòng đợi vài giây rồi thử tải lại trang.</p><a class="btn" href="javascript:location.reload()">Thử lại</a></main></body></html>';
}

function ss_is_html_navigation(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        return false;
    }
    $dest = (string)($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '');
    if ($dest !== '') {
        return $dest === 'document';
    }
    if (isset($_SERVER['HTTP_SEC_FETCH_MODE']) || isset($_SERVER['HTTP_SEC_FETCH_SITE'])) {
        return false;
    }
    return stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html') !== false
        && !isset($_SERVER['HTTP_X_REQUESTED_WITH']);
}

set_exception_handler(static function (Throwable $exception): void {
    if (!is_a($exception, 'MongoDB\\Driver\\Exception\\ConnectionException')) {
        throw $exception;
    }

    error_log('MongoDB connection unavailable: ' . $exception->getMessage());
    ss_render_db_unavailable();
    exit;
});

// Validate account status/version before routing, even when the session file persists.
require_once $backendRoot . '/app/services/AccountAccess.php';
AccountAccess::enforceWebRequest($pdo);
StorefrontLoadingShell::preparePublicCache();
StorefrontLoadingShell::releasePrefetchSession();

$r = $_GET['r'] ?? 'home';
if ($r === 'pwa_manifest' || $r === 'pwa_sw') {
    $pwaRoot = '';
    foreach ([__DIR__, dirname(__DIR__), dirname(__DIR__, 2)] as $candidate) {
        if (is_file($candidate . '/manifest.webmanifest') && is_file($candidate . '/sw.js')) {
            $pwaRoot = $candidate;
            break;
        }
    }
    if ($pwaRoot === '') {
        http_response_code(404);
        exit;
    }
    if ($r === 'pwa_manifest') {
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        readfile($pwaRoot . '/manifest.webmanifest');
    } else {
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: no-cache');
        readfile($pwaRoot . '/sw.js');
    }
    exit;
}

// Atlas circuit breaker: serve the 503 page right away for page navigations instead of waiting on a dead database.
if (ss_is_html_navigation() && class_exists('AtlasBreaker')) {
    if (AtlasBreaker::isOpen()) {
        ss_render_db_unavailable();
        exit;
    }
    register_shutdown_function(static function (): void {
        if (AtlasBreaker::trippedThisRequest() && !headers_sent()) {
            ss_render_db_unavailable();
        }
    });
}

require_once $backendRoot . '/app/services/ChatAgentToken.php';
require_once $backendRoot . '/app/controllers/ChatAgentInternalController.php';
$chatAgentRequireListener = ss_env('CHAT_AGENT_REQUIRE_LISTENER', '') === '1';
if (($_SERVER['CHAT_AGENT_INTERNAL_LISTENER'] ?? null) === '1') {
    $listenerRoute = is_string($r) ? $r : '';
    if (!ChatAgentInternalController::listenerAllows($listenerRoute, $_SERVER, $chatAgentRequireListener)) {
        http_response_code(404);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo json_encode(['error' => 'Not found'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (in_array($r, [
    'admin_ai_idol', 'admin_ai_idol_campaigns', 'admin_ai_idol_campaign', 'admin_ai_idol_stream_campaign',
    'admin_ai_idol_create_campaign', 'admin_ai_idol_upload_asset', 'admin_ai_idol_retry_campaign',
    'admin_ai_idol_approve_script', 'admin_ai_idol_agent_runs', 'admin_ai_idol_agent_create',
    'admin_ai_idol_agent_run', 'admin_ai_idol_agent_confirm', 'admin_ai_idol_agent_retry',
    'admin_ai_idol_agent_cancel', 'admin_ai_idol_health', 'admin_ai_idol_cancel_campaign',
    'admin_ai_idol_reschedule_campaign', 'admin_ai_idol_products', 'admin_ai_idol_video_visibility',
    'admin_ai_idol_product_videos', 'admin_ai_idol_search_products',
    'admin_ai_idol_publish_video', 'admin_ai_idol_toggle_publish',
    'admin_ai_idol_reward_campaign', 'admin_ai_idol_save_reward_campaign', 'admin_ai_idol_toggle_reward_campaign',
    'admin_ai_idol_live_deals', 'admin_ai_idol_save_live_deal',
    'admin_ai_idol_reruns', 'admin_ai_idol_rerun_start', 'admin_ai_idol_rerun_stop',
    'admin_ai_idol_products_query', 'admin_ai_idol_approve_platform', 'admin_ai_product_videos',
    'admin_ai_idol_job_retry_repair', 'admin_ai_idol_job_rewrite', 'admin_ai_idol_job_cancel'
], true)) {
    if (require $backendRoot . '/app/routes/ai_idol.php') {
        return;
    }
}

// Password login does not need the storefront, reporting or live controllers.
// Keep canonical session validation above and the existing cart merge on exit.
if (($_GET['r'] ?? '') === 'xulydangnhap' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_once $backendRoot . '/app/controllers/AuthController.php';
    require_once $backendRoot . '/app/services/AccountCartBridge.php';
    AccountCartBridge::attachLoginMerge($pdo);
    (new AuthController($pdo))->xulydangnhap();
    exit;
}

require_once $backendRoot . '/app/controllers/HomeController.php';
require_once $backendRoot . '/app/controllers/FavoriteController.php';
require_once $backendRoot . '/app/controllers/SanPhamController.php';
require_once $backendRoot . '/app/controllers/AuthController.php';
require_once $backendRoot . '/app/controllers/TaiKhoanController.php';
require_once $backendRoot . '/app/controllers/AdminController.php';
require_once $backendRoot . '/app/controllers/QuanTriController.php';
require_once $backendRoot . '/app/controllers/AdminInventoryController.php';
require_once $backendRoot . '/app/controllers/AdminTagController.php';
require_once $backendRoot . '/app/controllers/AdminSearchOpsController.php';
require_once $backendRoot . '/app/controllers/AdminConflictRuleController.php';
require_once $backendRoot . '/app/controllers/LiveController.php';
if (is_file($backendRoot . '/app/services/VnpayService.php')) {
    require_once $backendRoot . '/app/services/VnpayService.php';
}

if ($r === 'xulydangnhap' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_once $backendRoot . '/app/services/AccountCartBridge.php';
    AccountCartBridge::attachLoginMerge($pdo);
} elseif ($r === 'dangxuat') {
    require_once $backendRoot . '/app/services/AccountCartBridge.php';
    AccountCartBridge::forgetSessionCart();
} elseif (in_array($r, [
    'giohang', 'them_gio_hang_ajax', 'themgiohang', 'them_gio_hang', 'capnhat_sl_giohang', 'xoa_gio_hang',
    'chuandaithanhtoan', 'thanhtoan', 'dathang', 'xulydathang', 'hoso', 'api_live_add_to_cart',
    'api_live_order_confirm', 'api_mascot_live_hold',
], true)) {
    require_once $backendRoot . '/app/services/AccountCartBridge.php';
    AccountCartBridge::begin($pdo);
}

switch ($r) {
    case 'mobile_api':
        require_once $backendRoot . '/app/controllers/MobileApiController.php';
        (new MobileApiController($pdo))->dispatch();
        break;

    case 'home':
        (new HomeController($pdo))->index();
        break;
    case 'cam_nang':
        (new HomeController($pdo))->skincareGuide();
        break;
    case 'cam_nang_bai_viet':
        (new HomeController($pdo))->skincareArticle();
        break;

    case 'favorite_toggle':
        (new FavoriteController($pdo))->toggle();
        break;

    case 'favorite_list':
    case 'yeu_thich':
        (new FavoriteController($pdo))->index();
        break;

    case 'home_concern':
        (new HomeController($pdo))->concern();
        break;

    case 'home_routine':
        (new HomeController($pdo))->routine();
        break;

    case 'home_quick_profile':
        (new HomeController($pdo))->quickProfile();
        break;

    case 'flash_sale':
        (new HomeController($pdo))->flashSale();
        break;

    case 'tatca':
        (new SanPhamController($pdo))->tatca();
        break;

    case 'search_event':
        // Smart Search Bước 08: beacon sự kiện khối gợi ý -> search_events (204, không body).
        require_once $backendRoot . '/app/services/SearchEventTracker.php';
        $searchEventStatus = SearchEventTracker::handle(
            $pdo,
            (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            (string)file_get_contents('php://input', false, null, 0, SearchEventTracker::MAX_BODY + 1)
        );
        if (!headers_sent()) {
            header('Cache-Control: no-store');
        }
        http_response_code($searchEventStatus);
        exit;

    case 'danhsach':
        (new SanPhamController($pdo))->danhsach();
        break;

    case 'danhmuc':
        (new HomeController($pdo))->danhmuc();
        break;

    case 'product_collection':
        (new HomeController($pdo))->productCollection();
        break;

    case 'chitiet':
        (new SanPhamController($pdo))->chitiet();
        break;

    case 'product_view_activate':
        (new SanPhamController($pdo))->productViewActivate();
        break;

    case 'routine_recommendations':
        (new SanPhamController($pdo))->routineRecommendations();
        break;

    case 'similar_products':
        // U08: khối "Sản phẩm tương tự" (HTML partial, tải lười từ trang chi tiết).
        (new SanPhamController($pdo))->similarProducts();
        break;

    case 'search_more':
        // Khối "Gợi ý thêm" ở trang tìm kiếm (HTML partial tải lười).
        (new SanPhamController($pdo))->searchMore();
        break;

    case 'cart_analyze':
        // U09: khối "Lưu ý hoạt chất + Hoàn thiện routine" của giỏ hàng (HTML partial, tải bằng fetch).
        (new SanPhamController($pdo))->cartInsights();
        break;

    case 'chat_label_scan':
        // Chụp bảng thành phần: widget chat gửi ảnh/chữ thành phần, trả JSON phân tích (Flask /api/label/analyze).
        require_once $backendRoot . '/app/controllers/LabelScanController.php';
        (new LabelScanController($pdo))->scan();
        break;

    case 'product_video_stream':
        (new SanPhamController($pdo))->streamProductVideo();
        break;

    case 'video_watch_start':
        require_once $backendRoot . '/app/controllers/VideoWatchController.php';
        (new VideoWatchController($pdo))->start();
        break;

    case 'video_watch_heartbeat':
        require_once $backendRoot . '/app/controllers/VideoWatchController.php';
        (new VideoWatchController($pdo))->heartbeat();
        break;

    case 'video_watch_status':
        require_once $backendRoot . '/app/controllers/VideoWatchController.php';
        (new VideoWatchController($pdo))->status();
        break;

    case 'video_watch_complete':
        require_once $backendRoot . '/app/controllers/VideoWatchController.php';
        (new VideoWatchController($pdo))->complete();
        break;

    case 'video_watch_claim_reward':
        require_once $backendRoot . '/app/controllers/VideoWatchController.php';
        (new VideoWatchController($pdo))->claimReward();
        break;

    case 'customer_vouchers':
        require_once $backendRoot . '/app/controllers/VideoWatchController.php';
        (new VideoWatchController($pdo))->customerVouchers();
        break;

    case 'phan_thuong':
        require_once $backendRoot . '/app/controllers/RewardController.php';
        (new RewardController($pdo))->page();
        break;

    case 'reward_summary':
        require_once $backendRoot . '/app/controllers/RewardController.php';
        (new RewardController($pdo))->summary();
        break;

    case 'reward_history':
        require_once $backendRoot . '/app/controllers/RewardController.php';
        (new RewardController($pdo))->history();
        break;

    case 'reward_checkin':
        require_once $backendRoot . '/app/controllers/RewardController.php';
        (new RewardController($pdo))->checkin();
        break;

    case 'reward_milestone_claim':
        require_once $backendRoot . '/app/controllers/RewardController.php';
        (new RewardController($pdo))->milestoneClaim();
        break;

    case 'customer_notifications':
        require_once $backendRoot . '/app/controllers/CustomerNotificationController.php';
        (new CustomerNotificationController($pdo))->list();
        break;

    case 'customer_notifications_read':
        require_once $backendRoot . '/app/controllers/CustomerNotificationController.php';
        (new CustomerNotificationController($pdo))->markRead();
        break;

    case 'them_gio_hang_ajax':
    case 'themgiohang':
    case 'them_gio_hang':
        (new SanPhamController($pdo))->addToCartAjax();
        break;

    case 'giohang':
        (new HomeController($pdo))->giohang();
        break;

    case 'chuandaithanhtoan':
        (new HomeController($pdo))->chuandaithanhtoan();
        break;

    case 'thanhtoan':
        (new HomeController($pdo))->thanhtoan();
        break;

    case 'dathang':
    case 'xulydathang':
        (new HomeController($pdo))->xulydathang();
        break;


    case 'capnhat_sl_giohang':
        (new HomeController($pdo))->capnhatSlGiohang();
        break;

    case 'xoa_gio_hang':
        (new HomeController($pdo))->xoaGioHang();
        break;

    case 'camon':
        (new HomeController($pdo))->camon();
        break;

    case 'payment_autocheck':
        (new HomeController($pdo))->paymentAutoCheck();
        break;

    case 'vnpay_return':
        (new HomeController($pdo))->vnpayReturn();
        break;

    case 'vnpay_ipn':
        (new HomeController($pdo))->vnpayIpn();
        break;

    case 'vnpay_repay':
        (new HomeController($pdo))->vnpayRepay();
        break;



    case 'timkiem':
        (new SanPhamController($pdo))->tatca();
        break;

    case 'live_search':
        (new SanPhamController($pdo))->liveSearch();
        break;

    case 'api_smart_search':
        (new SanPhamController($pdo))->apiSmartSearch();
        break;

    case 'api_search_catalog_products':
        (new LiveController($pdo))->apiSearchCatalogProducts();
        break;


    case 'goiy':
        (new HomeController($pdo))->goiy();
        break;

    case 'consultation_preference':
        (new HomeController($pdo))->saveConsultationPreference();
        break;

    case 'beauty_swipe':
        (new HomeController($pdo))->beautySwipe();
        break;

    case 'beauty_swipe_action':
        (new HomeController($pdo))->beautySwipeAction();
        break;

    case 'goiy_api':
        (new HomeController($pdo))->goiyApi();
        break;

    case 'ai_chat_api':
    case 'ai_chat_assistant':
        (new HomeController($pdo))->aiChatApi();
        break;

    case 'ai_chat_get_conversations':
        (new HomeController($pdo))->getConversations();
        break;

    case 'ai_chat_get_messages':
        (new HomeController($pdo))->getConversationMessages();
        break;

    case 'ai_chat_create_conversation':
        (new HomeController($pdo))->createConversation();
        break;

    case 'ai_chat_delete_conversation':
        (new HomeController($pdo))->deleteConversation();
        break;

    case 'ai_chat_stream':
        (new HomeController($pdo))->aiChatStream();
        break;

    case 'ai_clear_history':
        (new HomeController($pdo))->aiClearHistory();
        break;

    case 'ai_eval_score':
        (new HomeController($pdo))->aiEvalScore();
        break;

    case 'ai_live_metrics':
        (new HomeController($pdo))->aiLiveMetrics();
        break;

    case 'test_system':
        (new HomeController($pdo))->testSystem();
        break;

    case 'test_score_component':
        (new HomeController($pdo))->testScoreComponent();
        break;

    case 'test_match_component':
        (new HomeController($pdo))->testMatchComponent();
        break;

    case 'khaosat':
        (new AuthController($pdo))->khaosat();
        break;

    case 'khaosatnhanh':
        (new TaiKhoanController($pdo))->khaosatNhanh();
        break;

    case 'xulykhaosatnhanh':
        (new TaiKhoanController($pdo))->xulyKhaoSatNhanh();
        break;

    case 'luu_checkin_vao_hoso':
        (new TaiKhoanController($pdo))->saveConsultationToProfile();
        break;

    case 'chon_hoso_da':
        (new TaiKhoanController($pdo))->chonHoSoDa();
        break;

    case 'tao_hoso_da':
        (new TaiKhoanController($pdo))->taoHoSoDa();
        break;

    case 'luukhaosat':
    case 'xulykhaosat':
        (new AuthController($pdo))->xulykhaosat();
        break;

    case 'he_thong_cua_hang':
        (new HomeController($pdo))->storeNetwork();
        break;

    case 'gui_captcha_dang_ky':
        (new AuthController($pdo))->guiCaptchaDangKy();
        break;

    case 'gui_otp_dang_ky':
        (new AuthController($pdo))->guiOtpDangKy();
        break;

    case 'xulydangky':
        (new AuthController($pdo))->xulydangky();
        break;

    case 'quen_mat_khau':
        (new AuthController($pdo))->quenMatKhau();
        break;

    case 'gui_lien_ket_dat_lai':
        (new AuthController($pdo))->guiLienKetDatLai();
        break;

    case 'dat_lai_mat_khau':
        (new AuthController($pdo))->datLaiMatKhau();
        break;

    case 'auth_social':
        (new AuthController($pdo))->authSocial();
        break;

    case 'auth_social_callback':
        (new AuthController($pdo))->authSocialCallback();
        break;

    case 'dangky':
        (new AuthController($pdo))->dangky();
        break;

    case 'doimatkhau':
        (new TaiKhoanController($pdo))->doiMatKhau();
        break;

    case 'gui_otp_dien_thoai':
        (new TaiKhoanController($pdo))->guiOtpDienThoai();
        break;

    case 'xac_minh_otp_dien_thoai':
        (new TaiKhoanController($pdo))->xacMinhOtpDienThoai();
        break;

    case 'dangnhap':
        (new AuthController($pdo))->dangnhap();
        break;

    case 'xulydangnhap':
        (new AuthController($pdo))->xulydangnhap();
        break;

    case 'dangxuat':
        (new AuthController($pdo))->dangxuat();
        break;

    case 'hoso':
        (new TaiKhoanController($pdo))->hoso();
        break;
    case 'account_avatar':
        (new TaiKhoanController($pdo))->uploadAvatar();
        break;
    case 'account_avatar_image':
        (new TaiKhoanController($pdo))->avatarImage();
        break;
    case 'feature_feedback':
        (new TaiKhoanController($pdo))->featureFeedback();
        break;
    case 'admin_feature_feedback':
        (new TaiKhoanController($pdo))->featureFeedbackSummary();
        break;
    case 'admin_content_articles':
        (new QuanTriController($pdo))->adminContentArticles();
        break;
    case 'admin_content_article_save':
        (new QuanTriController($pdo))->adminContentArticleSave();
        break;
    case 'admin_content_article_transition':
        (new QuanTriController($pdo))->adminContentArticleTransition();
        break;
    case 'admin_content_article_publish':
        (new QuanTriController($pdo))->adminContentArticlePublish();
        break;
    case 'admin_content_article_archive':
        (new QuanTriController($pdo))->adminContentArticleArchive();
        break;
    case 'admin_content_article_restore_draft':
        (new QuanTriController($pdo))->adminContentArticleRestoreDraft();
        break;
    case 'admin_content_category_save':
        (new QuanTriController($pdo))->adminContentCategorySave();
        break;
    case 'admin_content_article_preview':
        (new QuanTriController($pdo))->adminContentArticlePreview();
        break;
    case 'admin_content_article_upload':
        (new QuanTriController($pdo))->adminContentArticleUpload();
        break;

    case 'capnhatthongtin':
    case 'capnhathoso':
        (new TaiKhoanController($pdo))->capNhatThongTin();
        break;

    case 'capnhat_loaida':
        (new TaiKhoanController($pdo))->capNhatLoaiDa();
        break;

    case 'huydon':
    case 'huydonhang':
        // Khách tự hủy đơn (form ở Hồ sơ → Lịch sử đơn hàng). TaiKhoanController không có huydon().
        (new QuanTriController($pdo))->customerOrderCancel();
        break;

    case 'guidanhgia':
    case 'danhgia_sanpham':
        (new QuanTriController($pdo))->customerReviewSave();
        break;

    case 'guicauhoi':
    case 'hoidap_sanpham':
        (new QuanTriController($pdo))->customerQuestionSave();
        break;

    case 'lichsuchat':
        (new QuanTriController($pdo))->customerChat();
        break;

    case 'chat_send':
        (new QuanTriController($pdo))->customerChatSend();
        break;

    case 'apdung_voucher':
        (new HomeController($pdo))->apDungVoucher();
        break;

    case 'bo_voucher':
        (new HomeController($pdo))->boVoucher();
        break;

    case 'apdung_diem':
        (new HomeController($pdo))->apDungDiem();
        break;

    case 'bo_diem':
        (new HomeController($pdo))->boDiem();
        break;

    case 'live':
        (new LiveController($pdo))->index();
        break;

    case 'live_studio':
        (new LiveController($pdo))->studio();
        break;

    case 'ai_idol_live_video':
        (new LiveController($pdo))->streamAiIdolLiveVideo();
        break;

    case 'api_live_token':
        (new LiveController($pdo))->apiLivekitToken();
        break;

    case 'api_live_stream_state':
        (new LiveController($pdo))->apiLiveStreamState();
        break;

    case 'api_live_products':
        (new LiveController($pdo))->apiLiveProducts();
        break;

    case 'api_live_egress_webhook':
        (new LiveController($pdo))->apiLiveEgressWebhook();
        break;

    case 'api_live_browser_recording':
        (new LiveController($pdo))->apiLiveBrowserRecording();
        break;
    case 'api_live_recording_status':
        (new LiveController($pdo))->apiLiveRecordingStatus();
        break;

    case 'api_live_recording':
        (new LiveController($pdo))->apiLiveRecording();
        break;

    case 'admin_live_pin_product':
        (new LiveController($pdo))->adminLivePinProduct();
        break;

    case 'api_upload_live_recording':
        (new LiveController($pdo))->apiUploadLiveRecording();
        break;


    case 'admin_live_add_deal':
        (new LiveController($pdo))->adminLiveAddDeal();
        break;

    case 'admin_live_delete_deal':
        (new LiveController($pdo))->adminLiveDeleteDeal();
        break;

    case 'api_mascot_live_state':
        (new LiveController($pdo))->apiMascotLiveState();
        break;

    case 'api_mascot_live_hold':
        (new LiveController($pdo))->apiMascotLiveHold();
        break;

    case 'api_live_add_to_cart':
        (new LiveController($pdo))->apiLiveAddToCart();
        break;

    case 'api_live_order_otp':
        (new LiveController($pdo))->apiLiveOrderOtp();
        break;

    case 'api_live_order_confirm':
        (new LiveController($pdo))->apiLiveOrderConfirm();
        break;

    case 'api_live_chat':
        (new LiveController($pdo))->apiLiveChat();
        break;

    case 'api_live_syna':
        (new LiveController($pdo))->apiLiveSyna();
        break;

    case 'api_live_manage':
        (new LiveController($pdo))->apiLiveManage();
        break;

    case 'api_live_chat_history':
        (new LiveController($pdo))->apiLiveChatHistory();
        break;

    case 'api_live_ping':
        (new LiveController($pdo))->apiLivePing();
        break;

    case 'api_live_active_viewers':
        (new LiveController($pdo))->apiLiveActiveViewers();
        break;

    case 'api_live_reaction':
        (new LiveController($pdo))->apiLiveReaction();
        break;

    case 'api_live_claim_voucher':
        (new LiveController($pdo))->apiLiveClaimVoucher();
        break;

    case 'api_live_quick_voucher':
        (new LiveController($pdo))->apiLiveQuickVoucher();
        break;

    case 'api_live_drop_voucher':
        (new LiveController($pdo))->apiLiveDropVoucher();
        break;

    case 'api_live_end_voucher':
        (new LiveController($pdo))->apiLiveEndVoucher();
        break;

    case 'api_live_syna_reminder':
        (new LiveController($pdo))->apiLiveSynaReminder();
        break;

    case 'admin':
    case 'admin_dashboard':
        (new QuanTriController($pdo))->adminDashboard();
        break;

    case 'admin_login':
        (new AuthController($pdo))->dangnhap();
        break;

    case 'admin_logout':
        (new AuthController($pdo))->logout();
        break;

    case 'admin_sp':
        (new QuanTriController($pdo))->adminProducts();
        break;

    case 'admin_sp_them':
    case 'admin_sp_create': // alias (U13): nút "Thêm sản phẩm mới" và action của themSP.php gọi tên này
        (new QuanTriController($pdo))->adminProductCreate();
        break;

    case 'admin_sp_sua':
    case 'admin_sp_edit': // alias: link "Sửa" và action của form (suaSP.php, danhsachSP.php) gọi tên này
        (new QuanTriController($pdo))->adminProductEdit();
        break;

    case 'admin_sp_tags':
        (new AdminTagController($pdo))->saveProductTags();
        break;

    case 'admin_tag_review':
        (new AdminTagController($pdo))->reviewIndex();
        break;

    case 'admin_tag_review_act':
        (new AdminTagController($pdo))->reviewAction();
        break;

    case 'admin_search_ops':
        (new AdminSearchOpsController($pdo))->index();
        break;

    case 'admin_conflict_rules':
        (new AdminConflictRuleController($pdo))->index();
        break;

    case 'admin_conflict_rules_api':
        (new AdminConflictRuleController($pdo))->api();
        break;

    case 'admin_sp_xoa':
    case 'admin_sp_delete': // alias: form Xóa của danhsachSP.php gọi tên này
        (new QuanTriController($pdo))->adminProductDelete();
        break;

    case 'admin_sp_visibility':
        (new QuanTriController($pdo))->adminProductVisibility();
        break;

    case 'admin_sp_stock':
        (new QuanTriController($pdo))->adminProductStock();
        break;

    case 'admin_inventory_batches':
        (new AdminInventoryController($pdo))->index();
        break;

    case 'admin_inventory_auto_seed':
        (new AdminInventoryController($pdo))->autoSeed();
        break;

    case 'admin_inventory_diverse_seed':
        (new AdminInventoryController($pdo))->seedDiverse();
        break;

    case 'admin_inventory_fixed_expiry_seed':
        (new AdminInventoryController($pdo))->seedFixedExpiry();
        break;

    case 'admin_inventory_batch_save':
        (new AdminInventoryController($pdo))->saveBatch();
        break;

    case 'admin_inventory_movement':
        (new AdminInventoryController($pdo))->addMovement();
        break;

    case 'admin_orders':
        (new QuanTriController($pdo))->adminOrders();
        break;

    case 'admin_order_update_status':
    case 'admin_order_status':
        (new QuanTriController($pdo))->adminOrderStatus();
        break;

    case 'admin_order_print':
        (new QuanTriController($pdo))->adminOrderPrint();
        break;

    case 'admin_flash_sales':
        (new QuanTriController($pdo))->adminFlashSales();
        break;

    case 'admin_flash_sale_create':
        (new QuanTriController($pdo))->adminFlashSaleCreate();
        break;

    case 'admin_flash_sale_edit':
        (new QuanTriController($pdo))->adminFlashSaleEdit();
        break;

    case 'admin_flash_sale_save':
        (new QuanTriController($pdo))->adminFlashSaleSave();
        break;

    case 'admin_flash_sale_toggle':
        (new QuanTriController($pdo))->adminFlashSaleToggle();
        break;

    case 'admin_flash_sale_delete':
        (new QuanTriController($pdo))->adminFlashSaleDelete();
        break;

    case 'admin_flash_sale_detail':
        (new QuanTriController($pdo))->adminFlashSaleDetail();
        break;

    case 'api_admin_flash_sale_search_products':
        (new QuanTriController($pdo))->apiAdminFlashSaleSearchProducts();
        break;

    case 'admin_vouchers':
        (new QuanTriController($pdo))->adminVouchers();
        break;

    case 'admin_lives':
        (new QuanTriController($pdo))->adminLives();
        break;

    case 'admin_live_create':
        (new QuanTriController($pdo))->adminLiveCreate();
        break;

    case 'admin_live_edit':
        (new QuanTriController($pdo))->adminLiveEdit();
        break;

    case 'admin_live_status':
        (new QuanTriController($pdo))->adminLiveStatus();
        break;

    case 'admin_live_delete':
        (new QuanTriController($pdo))->adminLiveDelete();
        break;

    case 'admin_live_update_recording':
        (new QuanTriController($pdo))->adminLiveUpdateRecording();
        break;

    case 'admin_voucher_them':
    case 'admin_voucher_save':
        (new QuanTriController($pdo))->adminVoucherSave();
        break;

    case 'admin_voucher_sua':
        (new QuanTriController($pdo))->adminVouchers();
        break;

    case 'admin_voucher_xoa':
    case 'admin_voucher_delete':
        (new QuanTriController($pdo))->adminVoucherDelete();
        break;

    case 'admin_categories':
        (new QuanTriController($pdo))->adminCategories();
        break;

    case 'admin_category_them':
    case 'admin_category_save':
        (new QuanTriController($pdo))->adminCategorySave();
        break;

    case 'admin_category_sua':
        (new QuanTriController($pdo))->adminCategories();
        break;

    case 'admin_category_xoa':
    case 'admin_category_delete':
        (new QuanTriController($pdo))->adminCategoryDelete();
        break;

    case 'admin_users':
        (new QuanTriController($pdo))->adminUsers();
        break;

    case 'admin_user_them':
    case 'admin_customer_save':
        (new QuanTriController($pdo))->adminCustomerSave();
        break;

    case 'admin_user_sua':
        (new QuanTriController($pdo))->adminUsers();
        break;

    case 'admin_user_xoa':
    case 'admin_customer_delete':
        (new QuanTriController($pdo))->adminCustomerDelete();
        break;

    case 'admin_staff_save':
        (new QuanTriController($pdo))->adminStaffSave();
        break;

    case 'admin_staff_delete':
        (new QuanTriController($pdo))->adminStaffDelete();
        break;

    case 'admin_staff_hard_delete':
        (new QuanTriController($pdo))->adminStaffHardDelete();
        break;

    case 'admin_reviews':
        (new QuanTriController($pdo))->adminReviews();
        break;

    case 'admin_review_duyet':
        (new QuanTriController($pdo))->adminReviewApprove();
        break;

    case 'admin_review_an':
        (new QuanTriController($pdo))->adminReviewHide();
        break;

    case 'admin_review_xoa':
        (new QuanTriController($pdo))->adminReviewDelete();
        break;

    case 'admin_review_reply':
        (new QuanTriController($pdo))->adminReviewReply();
        break;

    case 'admin_reports':
        (new QuanTriController($pdo))->adminReports();
        break;

    case 'admin_questions':
        (new QuanTriController($pdo))->adminQuestions();
        break;

    case 'admin_question_reply':
        (new QuanTriController($pdo))->adminQuestionReply();
        break;

    case 'admin_question_hide':
        (new QuanTriController($pdo))->adminQuestionHide();
        break;

    case 'admin_notifications_seen':
        (new QuanTriController($pdo))->markNotificationsSeen();
        break;

    case 'admin_sepay_webhook':
        (new HomeController($pdo))->paymentWebhook();
        break;

    case 'admin_sepay_manual_sync':
        (new HomeController($pdo))->adminSepayManualSync();
        break;

    case 'staff_dashboard':
        (new QuanTriController($pdo))->staffDashboard();
        break;

    case 'staff_orders':
        (new QuanTriController($pdo))->staffOrders();
        break;

    case 'staff_order_update_status':
    case 'staff_order_status':
        (new QuanTriController($pdo))->staffOrderStatus();
        break;

    case 'staff_products':
        (new QuanTriController($pdo))->staffProducts();
        break;

    case 'staff_sp_them':
    case 'staff_product_create':
        (new QuanTriController($pdo))->staffProductCreate();
        break;

    case 'staff_sp_sua':
    case 'staff_product_edit':
        (new QuanTriController($pdo))->staffProductEdit();
        break;

    case 'staff_sp_xoa':
    case 'staff_product_delete':
        (new QuanTriController($pdo))->staffProductDelete();
        break;

    case 'staff_product_visibility':
        (new QuanTriController($pdo))->staffProductVisibility();
        break;

    case 'staff_reviews':
        (new QuanTriController($pdo))->staffReviews();
        break;

    case 'staff_review_reply':
        (new QuanTriController($pdo))->staffReviewReply();
        break;

    case 'staff_chats':
        (new QuanTriController($pdo))->staffChats();
        break;

    case 'staff_chat_state':
        (new QuanTriController($pdo))->staffChatState();
        break;

    case 'staff_chat_send':
        (new QuanTriController($pdo))->staffChatSend();
        break;

    default:
        // Route trợ giúp/hỗ trợ và chat mua hàng chỉ nhận các route chưa có `case` riêng ở trên.
        if (require $backendRoot . '/app/routes/chat_agent.php') {
            break;
        }
        if (require $backendRoot . '/app/routes/store_assistance.php') {
            break;
        }
        http_response_code(404);
        $view404 = defined('VIEW_DIR') ? VIEW_DIR . '/404.php' : __DIR__ . '/../views/404.php';
        if (file_exists($view404)) {
            require $view404;
        } else {
            echo '404 - Trang khong ton tai';
        }
        break;
}
