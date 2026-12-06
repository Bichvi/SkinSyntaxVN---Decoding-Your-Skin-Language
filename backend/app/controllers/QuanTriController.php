<?php

require_once __DIR__ . '/../models/QuanTri.php';
require_once __DIR__ . '/../models/AftercareWorkQueue.php';
require_once __DIR__ . '/../models/SanPham.php';
require_once __DIR__ . '/../models/ThongKe.php';
require_once __DIR__ . '/../models/Voucher.php';
require_once __DIR__ . '/../models/DanhGia.php';
require_once __DIR__ . '/../models/HoiDap.php';
require_once __DIR__ . '/../models/FlashSaleCampaign.php';
require_once __DIR__ . '/../services/LiveKitEgressService.php';
require_once __DIR__ . '/../services/ProductReviewCsrf.php';
require_once __DIR__ . '/../models/ContentRevision.php';
require_once __DIR__ . '/../services/ContentUpload.php';
require_once __DIR__ . '/../services/ProductReviewMedia.php';
require_once __DIR__ . '/../services/ProductReviewInvitations.php';
require_once __DIR__ . '/../models/ContentArticle.php';
require_once __DIR__ . '/../models/ContentCategory.php';
require_once __DIR__ . '/../services/ProductReviewCsrf.php';

class QuanTriController {
    /** Auth guards run before this helper. Cache only read snapshots; exports bypass it. */
    private function operationalSnapshot(string $scope, array $parameters, int $ttl, callable $load): array {
        if (!class_exists('CacheService') || !CacheService::getInstance()->isAvailable()) return $load();
        $user = current_user() ?? [];
        $key = 'admin:read:v2:' . hash('sha256', serialize([
            defined('MONGO_DB_NAME') ? MONGO_DB_NAME : '', $scope, $user['ma_nv'] ?? $user['id'] ?? '',
            current_role(), $parameters,
        ]));
        $cache = CacheService::getInstance();
        $hardTtl = $ttl + 120;
        $build = static fn(): array => [
            'items' => base64_encode(serialize($load())), '__fresh_until' => time() + $ttl,
        ];
        $entry = $cache->rememberCatalogPage($key, $hardTtl, $build);
        if (($entry['__fresh_until'] ?? 0) <= time()) {
            if (($_SERVER['HTTP_X_SS_REVALIDATE'] ?? '') === '1'
                || ($_GET['__ss_admin_fresh'] ?? '') === '1'
                || ($_GET['__ss_home_fresh'] ?? '') === '1') {
                // The browser already displays its saved view and explicitly
                // asks for updated HTML. Return the new calculation here.
                $fresh = $build();
                $cache->refreshIfCurrent($key, $entry, static fn(): array => [$fresh, $hardTtl]);
                $entry = $fresh;
            } else {
                require_once __DIR__ . '/../services/AfterResponse.php';
                AfterResponse::defer(static function () use ($cache, $key, $entry, $build, $hardTtl): void {
                    $cache->refreshIfCurrent($key, $entry, static fn(): array => [$build(), $hardTtl]);
                });
            }
        }
        $raw = $entry['items'] ?? null;
        $value = is_string($raw) ? @unserialize(base64_decode($raw, true) ?: '', ['allowed_classes' => [
            \MongoDB\BSON\ObjectId::class, \MongoDB\BSON\UTCDateTime::class,
            \MongoDB\Model\BSONDocument::class, \MongoDB\Model\BSONArray::class,
        ]]) : null;
        return is_array($value) ? $value : $load();
    }
    private  $pdo;
    private QuanTri $model;
    private SanPham $sanPhamModel;
    private ThongKe $thongKeModel;
    private Voucher $voucherModel;
    private FlashSaleCampaign $flashSaleModel;

    public function __construct($pdo) {
        global $db;
        $mongoDb = $db ?? (is_object($pdo) && method_exists($pdo, 'raw') ? $pdo->raw() : $pdo);
        $this->pdo = $pdo;
        $this->model = new QuanTri($mongoDb);
        $this->sanPhamModel = new SanPham($mongoDb);
        $this->thongKeModel = new ThongKe($mongoDb);
        $this->voucherModel = new Voucher($mongoDb);
        $this->flashSaleModel = new FlashSaleCampaign($mongoDb);
    }

    private function denyAccess(): void {
        http_response_code(403);
        $user = current_user() ?? [];
        $role = current_role();

        if (in_array($role, ['admin', 'nhanvien'], true)) {
            $this->renderAdmin('403', [
                'pageTitle' => 'Không có quyền truy cập',
                'user' => $user,
            ]);
            exit;
        }

        $viewDir = defined('VIEW_DIR') ? VIEW_DIR : __DIR__ . '/../views';
        require $viewDir . '/layouts/header.php';
        echo '<div class="container py-5"><div class="alert alert-danger">Bạn không có quyền truy cập chức năng này.</div></div>';
        require $viewDir . '/layouts/footer.php';
        exit;
    }

    private function recordingPlaybackUrl(string $liveId): string {
        $secret = function_exists('ss_env') ? ss_env('LIVE_RECORDING_PLAYBACK_SECRET', '') : (getenv('LIVE_RECORDING_PLAYBACK_SECRET') ?: '');
        if (trim((string)$secret) === '') $secret = function_exists('ss_env') ? ss_env('LIVEKIT_API_SECRET', '') : (getenv('LIVEKIT_API_SECRET') ?: '');
        $expires = time() + 3600;
        $signature = hash_hmac('sha256', $liveId . '|' . $expires, trim((string)$secret));
        return rtrim(BASE_URL, '/') . '/index.php?r=api_live_recording&id=' . rawurlencode($liveId)
            . '&exp=' . $expires . '&sig=' . rawurlencode($signature);
    }

    private function verifiedRecordingForAdmin(array $live): array {
        if (($live['recording_status'] ?? '') !== 'replay_ready') return ['available' => false, 'url' => ''];
        $root = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\');
        $relative = trim((string)($live['recording_file_path'] ?? ''));
        if (($live['recording_storage'] ?? '') === 'local' && preg_match('~^uploads/live_recordings/([A-Za-z0-9_-]+\.(?:webm|mp4|ogv))$~i', $relative, $m)) {
            $path = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'live_recordings' . DIRECTORY_SEPARATOR . $m[1];
            $mime = function_exists('mime_content_type') ? strtolower((string)@mime_content_type($path)) : '';
            if (is_file($path) && (int)@filesize($path) > 0 && in_array($mime, ['video/mp4', 'video/webm', 'video/ogg'], true)) {
                return ['available' => true, 'url' => $this->recordingPlaybackUrl((string)$live['id'])];
            }
            return ['available' => false, 'url' => ''];
        }
        if ($relative === '') {
            $legacyPath = parse_url(trim((string)($live['url_ban_ghi'] ?? '')), PHP_URL_PATH);
            $relative = is_string($legacyPath) ? ltrim($legacyPath, '/') : '';
        }
        $id = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($live['id'] ?? ''));
        if ($id === '' || !preg_match('~^live-recordings/live_' . preg_quote(trim($id, '_'), '~') . '_[A-Za-z0-9_-]+\.mp4$~', $relative)) return ['available' => false, 'url' => ''];
        $check = LiveKitEgressService::forRecording($live)->verifyObject($relative);
        return !empty($check['ok'])
            ? ['available' => true, 'url' => $this->recordingPlaybackUrl((string)$live['id'])]
            : ['available' => false, 'url' => ''];
    }

    private function requireRole(array $roles): array {
        if (!is_logged_in()) {
            set_flash('error', 'Vui lòng đăng nhập để truy cập khu vực quản trị.');
            redirect(BASE_URL . '/index.php?r=dangnhap');
        }

        $user = current_user() ?? [];
        $staffId = (int)($user['ma_nv'] ?? 0);
        if ($staffId > 0 && method_exists($this->model, 'isStaffAccountActive') && !$this->model->{'isStaffAccountActive'}($staffId)) {
            unset($_SESSION['user'], $_SESSION['admin_notifications_seen']);
            set_flash('error', 'Tài khoản nhân viên đã bị tạm khóa hoặc ngừng hoạt động.');
            redirect(BASE_URL . '/index.php?r=dangnhap');
        }

        $role = current_role();
        if (!in_array($role, $roles, true)) {
            $this->denyAccess();
        }

        return $user;
    }

    private function renderAdmin(string $view, array $data = []): void {
        $data['notificationCenter'] = $data['notificationCenter'] ?? $this->buildNotificationCenter();
        extract($data);
        $viewDir = defined('VIEW_DIR') ? VIEW_DIR : __DIR__ . '/../views';
        require $viewDir . '/admin/layouts/header.php';
        require $viewDir . '/admin/' . $view . '.php';
        require $viewDir . '/admin/layouts/footer.php';
    }

    private function buildNotificationCenter(): array {
        $center = $this->model->getNotificationCenterData();
        $seen = $_SESSION['admin_notifications_seen'] ?? [];
        $currentOrderMarker = (string)($center['latest_order_marker'] ?? '');
        $currentChatMarker = (string)($center['latest_chat_marker'] ?? '');
        $hasNewOrders = $currentOrderMarker !== '' && $currentOrderMarker !== (string)($seen['latest_order_marker'] ?? '');
        $hasNewChats = $currentChatMarker !== '' && $currentChatMarker !== (string)($seen['latest_chat_marker'] ?? '');

        $center['has_new_orders'] = $hasNewOrders;
        $center['has_new_chats'] = $hasNewChats;
        $center['unseen_count'] = (int)($center['unread_order_notifications_count'] ?? 0)
            + ($hasNewChats ? (int)($center['pending_chats_count'] ?? 0) : 0);

        return $center;
    }

    private function renderSite(string $view, array $data = []): void {
        extract($data);
        $menuCats = $this->sanPhamModel->menuTree();
        $viewDir = defined('VIEW_DIR') ? VIEW_DIR : __DIR__ . '/../views';
        require $viewDir . '/layouts/header.php';
        require $viewDir . '/' . $view . '.php';
        require $viewDir . '/layouts/footer.php';
    }

    private function isAjaxRequest(): bool {
        $requestedWith = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        return $requestedWith === 'xmlhttprequest' || str_contains($accept, 'application/json');
    }

    private function respondJson(array $payload, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function buildStaffChatPayload(int $conversationId): array {
        return [
            'activeConversationId' => $conversationId,
            'pendingConversations' => $this->model->listChatConversations(true),
            'allConversations' => $this->model->listChatConversations(false),
            'messages' => $conversationId > 0 ? $this->model->getChatMessages($conversationId) : [],
        ];
    }

    private function countWords(string $text): int {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return 0;
        }

        $parts = preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
        return is_array($parts) ? count($parts) : 0;
    }

    private function redirectBack(string $fallback): void {
        $target = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        if ($target === '') {
            $target = BASE_URL . '/index.php?r=' . $fallback;
        }
        redirect($target);
    }

    private function cancellationReasonOptions(): array {
        return [
            'Khach_doi_y' => 'Khách đổi ý',
            'Dat_sai_san_pham' => 'Đặt sai sản phẩm',
            'Tre_giao_hang' => 'Giao hàng chậm hơn dự kiến',
            'Khong_lien_he_duoc' => 'Không liên hệ được để xác nhận đơn',
            'Het_hang' => 'Hết hàng',
            'Khac' => 'Lý do khác',
        ];
    }

    private function isCancelledStatus(string $status): bool {
        return method_exists($this->model, 'normalizeOrderStatus')
            && $this->model->normalizeOrderStatus($status) === 'cancelled';
    }
    private function deliveryDetailsFromPost(): array {
        $details=[];
        foreach (['delivery_state'=>'state','delivery_note'=>'note','shipping_carrier'=>'carrier','ma_van_don'=>'tracking'] as $field=>$key) {
            if (isset($_POST[$field]) && is_string($_POST[$field]) && trim($_POST[$field])!=='') $details[$key]=trim($_POST[$field]);
        }
        if (($_POST['returned_confirmed'] ?? '')==='1') $details['returned_confirmed']=true;
        if (is_string($_POST['returned_resell'] ?? null)) $details['returned_resell']=$_POST['returned_resell'];
        return $details;
    }
    private function extractCancellationReasonFromPost(): array {
        $options = $this->cancellationReasonOptions();
        $reasonKey = trim((string)($_POST['ly_do_huy'] ?? ''));
        $extraNote = trim((string)($_POST['ly_do_huy_bo_sung'] ?? ''));

        if ($reasonKey === '' || !isset($options[$reasonKey])) {
            return ['ok' => false, 'message' => 'Vui lòng chọn lý do hủy đơn hàng.'];
        }

        if ($reasonKey === 'Khac' && $extraNote === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập lý do cụ thể khi chọn "Lý do khác".'];
        }

        $reasonText = $options[$reasonKey];
        if ($reasonKey === 'Khac') {
            $reasonText .= ': ' . $extraNote;
        } elseif ($extraNote !== '') {
            $reasonText .= ' - Ghi chú: ' . $extraNote;
        }

        return ['ok' => true, 'reason' => $reasonText];
    }

    private function handleProductUpload(string $inputName = 'hinh_anh'): ?string {
        if (empty($_FILES[$inputName]) || !is_array($_FILES[$inputName])) {
            return null;
        }

        $file = $_FILES[$inputName];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return null;
        }

        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (!in_array($ext, $allowed, true)) {
            return null;
        }

        $uploadDir = dirname(__DIR__, 2) . '/public/uploads/products';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $fileName = uniqid('sp_', true) . '.' . $ext;
        $target = $uploadDir . '/' . $fileName;

        if (!move_uploaded_file((string)($file['tmp_name'] ?? ''), $target)) {
            return null;
        }

        return $fileName;
    }

    public function adminDashboard(): void {
        $user = $this->requireRole(['admin']);

        $summary = $this->model->getDashboardSummary();
        $dashboardFilters = $this->parseDashboardDateFilters();
        $dashboardOperations = $this->model->getDashboardOperations(24);
        $dashboardOperations['support_pending'] = (int)($summary['chat_cho_tra_loi'] ?? 0)
            + (int)($summary['hoi_dap_cho_tra_loi'] ?? 0);
        $this->renderAdmin('dashboard', [
            'aftercareWorkQueue' => $this->loadAftercareWorkQueue($user),
            'tongSP' => (int)($summary['tong_san_pham'] ?? 0),
            'tongUser' => (int)($summary['tong_khach_hang'] ?? 0),
            'doanhThu' => (float)($summary['tong_doanh_thu'] ?? 0),
            'donChoXuLy' => (int)($summary['don_cho_xu_ly'] ?? 0),
            'spMoi' => $this->thongKeModel->getSanPhamMoi(5),
            'userMoi' => $this->thongKeModel->getNguoiDungMoi(5),
            'lowStockProducts' => $this->model->getLowStockProducts(5, 6),
            'summary' => $summary,
            'salesTrend' => $this->model->getDailySalesTrend($dashboardFilters['start_date'], $dashboardFilters['end_date']),
            'productStatusSummary' => $this->model->getProductStatusSummary(),
            'dashboardOperations' => $dashboardOperations,
            'topProducts' => $this->model->getTopProductsByRevenue(5, $dashboardFilters['start_date'], $dashboardFilters['end_date']),
            'dashboardStartDate' => $dashboardFilters['start_date'],
            'dashboardEndDate' => $dashboardFilters['end_date'],
            'dashboardError' => $dashboardFilters['error'],
        ]);
    }

    private function loadAftercareWorkQueue(array $user): ?array {
        // requireRole() has already checked that this staff account is active.
        if ((int)($user['ma_nv'] ?? 0) <= 0) return null;
        try {
            return AftercareWorkQueue::overview($this->pdo);
        } catch (Throwable $e) {
            error_log('Aftercare dashboard: ' . get_class($e));
            return [];
        }
    }

    private function parseDashboardDateFilters(): array {
        $today = date('Y-m-d');
        $defaultStart = date('Y-m-d', strtotime('-6 days'));
        $start = trim((string)($_GET['start_date'] ?? ''));
        $end = trim((string)($_GET['end_date'] ?? ''));
        $error = '';

        $isDate = static function (string $value): bool {
            if ($value === '') {
                return true;
            }
            $date = DateTime::createFromFormat('!Y-m-d', $value);
            return $date instanceof DateTime && $date->format('Y-m-d') === $value;
        };

        if (!$isDate($start) || !$isDate($end)) {
            $error = 'Ngày lọc không hợp lệ. Đang hiển thị lại 7 ngày gần nhất.';
            $start = $defaultStart;
            $end = $today;
        } else {
            if ($start === '' && $end === '') {
                $start = $defaultStart;
                $end = $today;
            } elseif ($start === '') {
                $start = date('Y-m-d', strtotime($end . ' -6 days'));
            } elseif ($end === '') {
                $end = $today;
            }

            if (strtotime($end) < strtotime($start)) {
                $error = 'Khoảng thời gian không hợp lệ. Đang hiển thị lại 7 ngày gần nhất.';
                $start = $defaultStart;
                $end = $today;
            } elseif ((int)((strtotime($end) - strtotime($start)) / 86400) + 1 > 366) {
                $error = 'Dashboard chỉ cho phép xem tối đa 366 ngày mỗi lần.';
                $start = $defaultStart;
                $end = $today;
            }
        }

        return [
            'start_date' => $start,
            'end_date' => $end,
            'error' => $error,
        ];
    }

    public function adminProducts(): void {
        $this->requireRole(['admin']);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $q = trim((string)($_GET['q'] ?? ''));
        $status = strtolower(trim((string)($_GET['status'] ?? '')));
        $stockStatus = strtolower(trim((string)($_GET['stock_status'] ?? '')));
        $perPage = 20;
        $res = $this->sanPhamModel->paginate($page, $perPage, $q, '', '', $status, false, $stockStatus);

        $this->renderAdmin('danhsachSP', [
            'items' => $res['items'] ?? [],
            'total' => $res['total'] ?? 0,
            'page' => $page,
            'perPage' => $perPage,
            'q' => $q,
            'status' => $status,
            'stockStatus' => $stockStatus,
        ]);
    }

    public function adminProductCreate(): void {
        $this->requireRole(['admin']);
        $controller = new AdminController($this->pdo);
        $controller->create();
    }

    public function adminProductEdit(): void {
        $this->requireRole(['admin']);
        $controller = new AdminController($this->pdo);
        $controller->edit();
    }

    public function adminProductDelete(): void {
        $this->requireRole(['admin']);
        $controller = new AdminController($this->pdo);
        $controller->delete();
    }

    public function adminProductVisibility(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_sp');
        }

        $id = trim((string)($_POST['id'] ?? ''));
        $status = strtolower(trim((string)($_POST['status'] ?? 'active')));
        $ok = $this->sanPhamModel->updateProductVisibility($id, $status);
        $errorMessage = method_exists($this->sanPhamModel, 'getLastErrorMessage')
            ? ((string)($this->sanPhamModel->getLastErrorMessage() ?? '') ?: 'Không thể cập nhật trạng thái sản phẩm.')
            : 'Không thể cập nhật trạng thái sản phẩm.';
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã cập nhật trạng thái hiển thị sản phẩm.' : $errorMessage);

        $query = http_build_query([
            'r' => 'admin_sp',
            'q' => trim((string)($_POST['q'] ?? '')),
            'status' => trim((string)($_POST['status_filter'] ?? '')),
            'stock_status' => trim((string)($_POST['stock_status_filter'] ?? '')),
            'page' => max(1, (int)($_POST['page'] ?? 1)),
        ]);
        redirect(BASE_URL . '/index.php?' . $query);
    }

    public function adminProductStock(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_sp');
        }

        $id = trim((string)($_POST['id'] ?? ''));
        $stock = max(0, (int)($_POST['so_luong_ton_kho'] ?? 0));
        $ok = $id !== '' && $this->sanPhamModel->updateInventory($id, $stock);
        $errorMessage = method_exists($this->sanPhamModel, 'getLastErrorMessage')
            ? ((string)($this->sanPhamModel->getLastErrorMessage() ?? '') ?: 'Không thể cập nhật tồn kho sản phẩm.')
            : 'Không thể cập nhật tồn kho sản phẩm.';
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã cập nhật tồn kho sản phẩm.' : $errorMessage);

        $query = http_build_query([
            'r' => 'admin_sp',
            'q' => trim((string)($_POST['q'] ?? '')),
            'status' => trim((string)($_POST['status_filter'] ?? '')),
            'stock_status' => trim((string)($_POST['stock_status_filter'] ?? '')),
            'page' => max(1, (int)($_POST['page'] ?? 1)),
        ]);
        redirect(BASE_URL . '/index.php?' . $query);
    }

    public function adminCategories(): void {
        $this->requireRole(['admin']);
        $q = trim((string)($_GET['q'] ?? ''));
        $editId = max(0, (int)($_GET['edit'] ?? 0));
        $categories = $this->model->listCategories();
        $this->renderAdmin('categories', [
            'items' => $this->model->filterCategories($categories, $q),
            'allCategories' => $categories,
            'editing' => $editId > 0 ? $this->model->getCategoryById($editId) : null,
            'q' => $q,
        ]);
    }

    public function adminVouchers(): void {
        $this->requireRole(['admin']);
        $q = trim((string)($_GET['q'] ?? ''));
        $editId = max(0, (int)($_GET['edit'] ?? 0));
        $this->renderAdmin('vouchers', [
            'items' => $this->voucherModel->listVouchers($q),
            'editing' => $editId > 0 ? $this->voucherModel->getVoucherById($editId) : null,
            'q' => $q,
        ]);
    }

    public function adminVoucherSave(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_vouchers');
        }

        $id = max(0, (int)($_POST['ma_voucher'] ?? 0));
        $ok = $this->voucherModel->saveVoucher($_POST, $id > 0 ? $id : null);
        $message = $ok
            ? 'Đã lưu voucher.'
            : ((string)($this->voucherModel->getLastErrorMessage() ?? 'Không thể lưu voucher.'));
        set_flash($ok ? 'success' : 'error', $message);
        redirect(BASE_URL . '/index.php?r=admin_vouchers');
    }

    public function adminVoucherDelete(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_vouchers');
        }

        $id = max(0, (int)($_POST['ma_voucher'] ?? 0));
        $ok = $this->voucherModel->deleteVoucher($id);
        $message = $ok
            ? 'Đã xóa voucher.'
            : ((string)($this->voucherModel->getLastErrorMessage() ?? 'Không thể xóa voucher.'));
        set_flash($ok ? 'success' : 'error', $message);
        redirect(BASE_URL . '/index.php?r=admin_vouchers');
    }

    public function adminCategorySave(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_categories');
        }

        $id = max(0, (int)($_POST['ma_danh_muc'] ?? 0));
        $ok = $this->model->saveCategory($_POST, $id > 0 ? $id : null);
        $errorMessage = method_exists($this->model, 'getLastErrorMessage')
            ? ((string)($this->model->getLastErrorMessage() ?? '') ?: 'Không thể lưu danh mục.')
            : 'Không thể lưu danh mục.';
        if ($ok && class_exists('CacheService')) {
            CacheService::getInstance()->deleteByPattern('menu:*');
            CacheService::getInstance()->deleteByPattern('home:*');
            CacheService::getInstance()->deleteByPattern('catalog:*');
        }
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã lưu danh mục.' : $errorMessage);
        redirect(BASE_URL . '/index.php?r=admin_categories' . (!$ok && $id > 0 ? '&edit=' . $id : ''));
    }

    public function adminCategoryDelete(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_categories');
        }

        $id = max(0, (int)($_POST['ma_danh_muc'] ?? 0));
        $deleteProducts = (int)($_POST['delete_products'] ?? 0) === 1;
        $ok = $id > 0 ? $this->model->deleteCategory($id, $deleteProducts) : false;
        if ($ok && class_exists('CacheService')) {
            CacheService::getInstance()->deleteByPattern('menu:*');
            CacheService::getInstance()->deleteByPattern('home:*');
            CacheService::getInstance()->deleteByPattern('catalog:*');
        }
        $errorMessage = method_exists($this->model, 'getLastErrorMessage')
            ? (($this->model->{'getLastErrorMessage'}() ?: 'Không thể xóa danh mục.'))
            : 'Không thể xóa danh mục.';
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã xóa danh mục.' : $errorMessage);
        redirect(BASE_URL . '/index.php?r=admin_categories');
    }

    public function adminUsers(): void {
        $this->requireRole(['admin']);
        $q = trim((string)($_GET['q'] ?? ''));
        $loaiKh = trim((string)($_GET['loai_kh'] ?? ''));
        $customerEditId = max(0, (int)($_GET['customer_edit'] ?? 0));
        $staffEditId = max(0, (int)($_GET['staff_edit'] ?? 0));

        $this->renderAdmin('users', [
            'customers' => $this->model->listCustomers($q, $loaiKh),
            'staffMembers' => $this->model->listStaff($q),
            'roles' => $this->model->listRoles(),
            'customerEditing' => $customerEditId > 0 ? $this->model->getCustomerById($customerEditId) : null,
            'staffEditing' => $staffEditId > 0 ? $this->model->getStaffById($staffEditId) : null,
            'q' => $q,
            'loaiKh' => $loaiKh,
        ]);
    }

    public function adminCustomerSave(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_users');
        }

        $id = max(0, (int)($_POST['ma_kh'] ?? 0));
        $ok = $this->model->saveCustomer($_POST, $id > 0 ? $id : null);
        $errorMessage = method_exists($this->model, 'getLastErrorMessage')
            ? ((string)($this->model->getLastErrorMessage() ?? '') ?: 'Không thể lưu khách hàng.')
            : 'Không thể lưu khách hàng.';
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã lưu khách hàng.' : $errorMessage);
        redirect(BASE_URL . '/index.php?r=admin_users');
    }

    public function adminCustomerDelete(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_users');
        }

        $id = max(0, (int)($_POST['ma_kh'] ?? 0));
        $ok = $id > 0 ? $this->model->deleteCustomer($id) : false;
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã xóa khách hàng.' : 'Không thể xóa khách hàng.');
        redirect(BASE_URL . '/index.php?r=admin_users');
    }

    public function adminStaffSave(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_users');
        }

        $id = max(0, (int)($_POST['ma_nv'] ?? 0));
        $ok = $this->model->saveStaff($_POST, $id > 0 ? $id : null);
        $errorMessage = method_exists($this->model, 'getLastErrorMessage')
            ? (($this->model->{'getLastErrorMessage'}() ?: 'Không thể lưu nhân viên.'))
            : 'Không thể lưu nhân viên.';
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã lưu thông tin nhân viên.' : $errorMessage);
        redirect(BASE_URL . '/index.php?r=admin_users');
    }

    public function adminStaffDelete(): void {
        $user = $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_users');
        }

        $id = max(0, (int)($_POST['ma_nv'] ?? 0));
        $currentStaffId = (int)($user['ma_nv'] ?? 0);
        if ($currentStaffId > 0 && $currentStaffId === $id) {
            set_flash('error', 'Không thể tự khóa chính tài khoản admin đang đăng nhập.');
            redirect(BASE_URL . '/index.php?r=admin_users');
        }
        $ok = $id > 0 ? $this->model->deleteStaff($id) : false;
        $errorMessage = method_exists($this->model, 'getLastErrorMessage')
            ? (($this->model->{'getLastErrorMessage'}() ?: 'Không thể cập nhật nhân viên.'))
            : 'Không thể cập nhật nhân viên.';
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã cập nhật trạng thái hoạt động của nhân viên.' : $errorMessage);
        redirect(BASE_URL . '/index.php?r=admin_users');
    }

    public function adminStaffHardDelete(): void {
        $user = $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_users');
        }

        $id = max(0, (int)($_POST['ma_nv'] ?? 0));
        $currentStaffId = (int)($user['ma_nv'] ?? 0);

        if ($currentStaffId > 0 && $currentStaffId === $id) {
            set_flash('error', 'Không thể tự xóa chính tài khoản admin đang đăng nhập.');
            redirect(BASE_URL . '/index.php?r=admin_users');
        }

        $ok = $id > 0 && method_exists($this->model, 'hardDeleteStaff')
            ? $this->model->{'hardDeleteStaff'}($id)
            : false;
        $errorMessage = method_exists($this->model, 'getLastErrorMessage')
            ? (($this->model->{'getLastErrorMessage'}() ?: 'Không thể xóa nhân viên.'))
            : 'Không thể xóa nhân viên.';
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã xóa nhân viên khỏi hệ thống.' : $errorMessage);
        redirect(BASE_URL . '/index.php?r=admin_users');
    }

    private function handleOrderPrintRequest(string $route): void {
        $invoiceId = isset($_GET['print_invoice']) ? max(0, (int)$_GET['print_invoice']) : 0;
        $deliveryId = isset($_GET['print_delivery']) ? max(0, (int)$_GET['print_delivery']) : 0;
        if ($invoiceId <= 0 && $deliveryId <= 0) {
            return;
        }

        $orderId = $invoiceId > 0 ? $invoiceId : $deliveryId;
        $documentType = $invoiceId > 0 ? 'invoice' : 'delivery';
        $order = $this->model->getOrderById($orderId);
        if (!$order) {
            set_flash('error', 'Không tìm thấy đơn hàng cần in.');
            redirect(BASE_URL . '/index.php?r=' . $route);
        }

        $status = (string)($order['trang_thai_normalized'] ?? '');
        if ($status === '' && method_exists($this->model, 'normalizeOrderStatus')) {
            $status = $this->model->normalizeOrderStatus($order['trang_thai'] ?? '');
        }

        if (!in_array($status, ['confirmed', 'shipping', 'completed'], true)) {
            set_flash('error', 'Không thể xuất hóa đơn cho đơn hàng chưa xác nhận hoặc đã bị hủy.');
            redirect(BASE_URL . '/index.php?r=' . $route . '&detail=' . $orderId);
        }

        $viewDir = defined('VIEW_DIR') ? VIEW_DIR : __DIR__ . '/../views';
        ob_start();
        try {
            require $viewDir . '/admin/order_print.php';
        } catch (Throwable $e) {
            ob_end_clean();
            error_log('order print failed for order ' . $orderId . ': ' . $e->getMessage());
            set_flash('error', 'Không thể tải dữ liệu bản in của đơn hàng. Vui lòng quay lại chi tiết đơn hàng và thử lại.');
            redirect(BASE_URL . '/index.php?r=' . $route . '&detail=' . $orderId);
        }
        ob_end_flush();
        exit;
    }

    public function adminOrderPrint(): void {
        $this->requireRole(['admin']);

        // Keep the legacy route usable for links that pass an order id/type
        // instead of the older print_invoice/print_delivery query keys.
        if (!isset($_GET['print_invoice']) && !isset($_GET['print_delivery'])) {
            $orderId = max(0, (int)($_GET['ma_hoa_don'] ?? $_GET['id'] ?? 0));
            $documentType = strtolower(trim((string)($_GET['type'] ?? 'invoice')));
            if ($orderId > 0) {
                $_GET[$documentType === 'delivery' ? 'print_delivery' : 'print_invoice'] = $orderId;
            }
        }

        $this->handleOrderPrintRequest('admin_orders');
        redirect(BASE_URL . '/index.php?r=admin_orders');
    }

    private const ORDER_LIST_PAGE_SIZE = 50;

    public function adminOrders(): void {
        $this->requireRole(['admin']);
        $this->handleOrderPrintRequest('admin_orders');
        $q = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $detailId = max(0, (int)($_GET['detail'] ?? 0));

        if (isset($_GET['export']) && in_array((string)$_GET['export'], ['excel', 'csv'], true)) {
            $this->exportAdminOrders($q, $status);
            return;
        }

        $orderView = $this->model->getOrderPage((int)($_GET['page'] ?? 1), self::ORDER_LIST_PAGE_SIZE, $q, $status);
        $this->renderAdmin('orders', $orderView + [
            'orderDetail' => $detailId > 0 ? $this->model->getOrderById($detailId) : null,
            'statusOptions' => $this->model->getOrderStatusOptions(),
            'q' => $q,
            'status' => $status,
            'pageTitle' => 'Quản lý đơn hàng',
            'allowManage' => true,
            'cancelReasonOptions' => $this->cancellationReasonOptions(),
        ]);
    }

    private function exportAdminOrders(string $q = '', string $status = ''): void {
        $orders = $this->model->listOrders($q, $status);
        $rows = [
            ['Mã đơn', 'Khách hàng', 'Email', 'Số điện thoại', 'Ngày đặt', 'Hình thức thanh toán', 'Trạng thái thanh toán', 'Trạng thái đơn hàng', 'Tổng tiền (VND)', 'Địa chỉ giao hàng']
        ];
        foreach ($orders as $order) {
            $rows[] = [
                '#' . ($order['ma_hoa_don'] ?? ''),
                $order['ho_ten'] ?? 'Khách hàng',
                $order['email'] ?? '',
                $order['so_dien_thoai'] ?? '',
                $order['ngay_dat_hien_thi'] ?? ($order['ngay_dat'] ?? ''),
                strtolower(trim((string)($order['hinh_thuc_thanh_toan'] ?? 'cod'))) === 'bank_transfer_qr' ? 'QR chuyển khoản' : 'COD',
                $order['status_thanh_toan'] ?? 'Chưa thanh toán',
                $order['trang_thai_hien_thi'] ?? ($order['trang_thai'] ?? 'Chờ xử lý'),
                (int)($order['tong_tien'] ?? 0),
                $order['dia_chi_giao_hang'] ?? '',
            ];
        }
        $filenameBase = 'danh_sach_don_hang_' . date('Ymd_His');
        if (class_exists('ZipArchive')) {
            $this->sendXlsxReport($filenameBase . '.xlsx', [
                'Danh_sach_don_hang' => $rows
            ]);
            return;
        }
        $this->sendCsvReport($filenameBase . '.csv', $rows);
    }

    public function adminOrderStatus(): void {
        $user = $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_orders');
        }
        require_once __DIR__ . '/../services/CommerceCsrf.php';
        require_once __DIR__ . '/../services/CommerceAftercare.php';
        if (!CommerceCsrf::valid($_POST['commerce_csrf'] ?? null)) {
            http_response_code(403);echo 'Phiên xác nhận không hợp lệ. Vui lòng tải lại trang.';return;
        }

        $id = max(0, (int)($_POST['ma_hoa_don'] ?? 0));
        $status = trim((string)($_POST['trang_thai'] ?? ''));
        $cancelReason = '';
        if ($this->isCancelledStatus($status)) {
            $payload = $this->extractCancellationReasonFromPost();
            if (empty($payload['ok'])) {
                set_flash('error', (string)($payload['message'] ?? 'Vui lòng chọn lý do hủy đơn hàng.'));
                redirect(BASE_URL . '/index.php?r=admin_orders&detail=' . $id);
            }
            $cancelReason = (string)($payload['reason'] ?? '');
        }

        $ok = $this->model->updateOrderStatus($id, $status, $cancelReason, true,
            CommerceAftercare::actor($user,'admin'), $this->deliveryDetailsFromPost());
        $errorMessage = method_exists($this->model, 'getLastErrorMessage')
            ? ((string)($this->model->getLastErrorMessage() ?? '') ?: 'Không thể cập nhật trạng thái đơn hàng.')
            : 'Không thể cập nhật trạng thái đơn hàng.';
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã cập nhật trạng thái đơn hàng.' : $errorMessage);
        redirect(BASE_URL . '/index.php?r=admin_orders');
    }

    public function adminReports(): void {
        $this->requireRole(['admin']);
        $filters = $this->parseReportDateFilters();
        if (!empty($filters['error'])) {
            set_flash('error', (string)$filters['error']);
        }

        if (isset($_GET['export']) && (string)$_GET['export'] === 'excel') {
            if (!empty($filters['error'])) {
                redirect(BASE_URL . '/index.php?r=admin_reports');
            }
            $this->exportAdminReports($filters['start_date'], $filters['end_date']);
            return;
        }

        $reportData = $this->operationalSnapshot('reports', $filters, 30, fn() => [
            'summary' => $this->model->getDashboardSummary(),
            'revenueByMonth' => empty($filters['error']) ? $this->model->getRevenueByMonth(120, $filters['start_date'], $filters['end_date']) : [],
            'topProducts' => empty($filters['error']) ? $this->model->getTopProductsByRevenue(8, $filters['start_date'], $filters['end_date']) : [],
            'reportStartDate' => $filters['start_date'],
            'reportEndDate' => $filters['end_date'],
            'reportError' => $filters['error'],
        ]);
        $this->renderAdmin('reports', $reportData);
    }

    private function parseReportDateFilters(): array {
        $start = trim((string)($_GET['start_date'] ?? ''));
        $end = trim((string)($_GET['end_date'] ?? ''));
        $error = '';

        $isDate = static function (string $value): bool {
            if ($value === '') {
                return true;
            }
            $dt = DateTime::createFromFormat('Y-m-d', $value);
            return $dt instanceof DateTime && $dt->format('Y-m-d') === $value;
        };

        if (!$isDate($start) || !$isDate($end)) {
            $error = 'Ngày lọc báo cáo không hợp lệ.';
        } elseif ($start !== '' && $end !== '' && strtotime($end) < strtotime($start)) {
            $error = 'Khoảng thời gian chọn không hợp lệ.';
        }

        return [
            'start_date' => $start,
            'end_date' => $end,
            'error' => $error,
        ];
    }

    private function exportAdminReports(string $startDate = '', string $endDate = ''): void {
        $revenueByMonth = $this->model->getRevenueByMonth(120, $startDate, $endDate);
        $topProducts = $this->model->getTopProductsByRevenue(30, $startDate, $endDate);

        $totalRevenue = 0;
        $totalOrders = 0;
        $bestMonth = null;
        foreach ($revenueByMonth as $row) {
            $totalRevenue += (int)($row['doanh_thu'] ?? 0);
            $totalOrders += (int)($row['so_don'] ?? 0);
            if ($bestMonth === null || (int)($row['doanh_thu'] ?? 0) > (int)($bestMonth['doanh_thu'] ?? 0)) {
                $bestMonth = $row;
            }
        }

        $averageRevenue = !empty($revenueByMonth) ? (int)round($totalRevenue / count($revenueByMonth)) : 0;
        $topProduct = $topProducts[0] ?? [];
        $overviewRows = [
            ['Chỉ tiêu', 'Giá trị'],
            ['Từ ngày', $startDate !== '' ? $startDate : 'Toàn bộ dữ liệu'],
            ['Đến ngày', $endDate !== '' ? $endDate : 'Toàn bộ dữ liệu'],
            ['Doanh thu trong kỳ', $totalRevenue],
            ['Số đơn hợp lệ trong kỳ', $totalOrders],
            ['Trung bình doanh thu/tháng', $averageRevenue],
            ['Tháng doanh thu cao nhất', $bestMonth['thang'] ?? 'Chưa có dữ liệu'],
            ['Doanh thu tháng cao nhất', (int)($bestMonth['doanh_thu'] ?? 0)],
            ['Sản phẩm dẫn đầu', $topProduct['ten_san_pham'] ?? 'Chưa có dữ liệu'],
        ];
        $monthlyRows = [['Tháng', 'Số đơn', 'Doanh thu']];
        foreach ($revenueByMonth as $row) {
            $monthlyRows[] = [
                $row['thang'] ?? '',
                (int)($row['so_don'] ?? 0),
                (int)($row['doanh_thu'] ?? 0),
            ];
        }
        $productRows = [['Mã sản phẩm', 'Tên sản phẩm', 'Số lượng bán', 'Doanh thu']];
        foreach ($topProducts as $row) {
            $productRows[] = [
                $row['ma_san_pham'] ?? '',
                $row['ten_san_pham'] ?? '',
                (int)($row['so_don_vi'] ?? 0),
                (int)($row['doanh_thu'] ?? 0),
            ];
        }

        $filenameBase = 'bao_cao_doanh_thu_' . date('Ymd_His');
        if (class_exists('ZipArchive')) {
            $this->sendXlsxReport($filenameBase . '.xlsx', [
                'Tong_quan' => $overviewRows,
                'Doanh_thu_theo_thang' => $monthlyRows,
                'Top_san_pham' => $productRows,
            ]);
            return;
        }

        $this->sendCsvReport($filenameBase . '.csv', [
            ['Tong_quan'],
            ...$overviewRows,
            [],
            ['Doanh_thu_theo_thang'],
            ...$monthlyRows,
            [],
            ['Top_san_pham'],
            ...$productRows,
        ]);
    }

    private function sendCsvReport(string $filename, array $rows): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        foreach ($rows as $row) {
            fputcsv($out, array_map('strval', $row));
        }
        fclose($out);
        exit;
    }

    private function sendXlsxReport(string $filename, array $sheets): void {
        $tmp = @tempnam(sys_get_temp_dir(), 'skinsyntax_report_');
        $zip = new ZipArchive();
        if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            if (is_string($tmp)) {
                @unlink($tmp);
            }
            set_flash('error', 'Không thể tạo tệp báo cáo. Vui lòng thử lại.');
            $query = $_GET;
            unset($query['export']);
            redirect(BASE_URL . '/index.php?' . http_build_query($query));
        }
        $zip->addFromString('[Content_Types].xml', $this->xlsxContentTypes(count($sheets)));
        $zip->addFromString('_rels/.rels', $this->xlsxRootRels());
        $zip->addFromString('xl/workbook.xml', $this->xlsxWorkbookXml(array_keys($sheets)));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->xlsxWorkbookRels(count($sheets)));
        $zip->addFromString('xl/styles.xml', $this->xlsxStylesXml());
        $index = 1;
        foreach ($sheets as $rows) {
            $zip->addFromString('xl/worksheets/sheet' . $index . '.xml', $this->xlsxSheetXml($rows));
            $index++;
        }
        if (!$zip->close() || !is_file($tmp) || filesize($tmp) === 0) {
            @unlink($tmp);
            set_flash('error', 'Không thể tạo tệp báo cáo. Vui lòng thử lại.');
            $query = $_GET;
            unset($query['export']);
            redirect(BASE_URL . '/index.php?' . http_build_query($query));
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        @unlink($tmp);
        exit;
    }

    private function xlsxContentTypes(int $sheetCount): string {
        $sheetOverrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $sheetOverrides .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $sheetOverrides . '</Types>';
    }

    private function xlsxRootRels(): string {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function xlsxWorkbookXml(array $sheetNames): string {
        $sheets = '';
        foreach (array_values($sheetNames) as $i => $name) {
            $sheets .= '<sheet name="' . htmlspecialchars($name, ENT_QUOTES | ENT_XML1, 'UTF-8') . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            . $sheets . '</sheets></workbook>';
    }

    private function xlsxWorkbookRels(int $sheetCount): string {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $rels .= '<Relationship Id="rId' . ($sheetCount + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        return '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>';
    }

    private function xlsxStylesXml(): string {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0"/></cellXfs>'
            . '</styleSheet>';
    }

    private function xlsxSheetXml(array $rows): string {
        $xmlRows = '';
        foreach (array_values($rows) as $rIndex => $row) {
            $rowNum = $rIndex + 1;
            $cells = '';
            foreach (array_values($row) as $cIndex => $value) {
                $cellRef = $this->xlsxColumnName($cIndex + 1) . $rowNum;
                $style = $rowNum === 1 ? ' s="1"' : '';
                if (is_int($value) || is_float($value)) {
                    $cells .= '<c r="' . $cellRef . '"' . $style . '><v>' . $value . '</v></c>';
                } else {
                    $text = htmlspecialchars((string)$value, ENT_QUOTES | ENT_XML1, 'UTF-8');
                    $cells .= '<c r="' . $cellRef . '" t="inlineStr"' . $style . '><is><t>' . $text . '</t></is></c>';
                }
            }
            $xmlRows .= '<row r="' . $rowNum . '">' . $cells . '</row>';
        }
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . $xmlRows . '</sheetData></worksheet>';
    }

    private function xlsxColumnName(int $index): string {
        $name = '';
        while ($index > 0) {
            $index--;
            $name = chr(65 + ($index % 26)) . $name;
            $index = intdiv($index, 26);
        }
        return $name;
    }

    public function staffDashboard(): void {
        $user = $this->requireRole(['admin', 'nhanvien']);
        $dashboardFilters = $this->parseDashboardDateFilters();
        $data = $this->operationalSnapshot('staff-dashboard', $dashboardFilters, 15, function () use ($user, $dashboardFilters): array {
        $summary = $this->model->getDashboardSummary();
        global $db;
        $hoiDapModel = new HoiDap($db ?? $this->pdo);
        $questions = [];
        try {
            $questions = $hoiDapModel->listAdminQuestions('pending', '', 6);
        } catch (Throwable $e) {}
        $reviews = [];
        try {
            $reviews = $this->model->listReviews('', ['trang_thai_phan_hoi' => 'pending', 'limit' => 60]);
        } catch (Throwable $e) {
            error_log('staffDashboard reviews read failed: ' . $e->getMessage());
        }

        return [
            'aftercareWorkQueue' => $this->loadAftercareWorkQueue($user),
            'summary' => $summary,
            'user' => $user,
            'pendingOrders' => $this->model->pendingOrderPreview(),
            'conversations' => $this->model->listChatConversations(true, 20),
            'reviews' => $reviews,
            'questions' => $questions,
            'staffTrend' => $this->model->getStaffWorkloadTrend($dashboardFilters['start_date'], $dashboardFilters['end_date']),
            'staffDashboardStartDate' => $dashboardFilters['start_date'],
            'staffDashboardEndDate' => $dashboardFilters['end_date'],
            'staffDashboardError' => $dashboardFilters['error'],
        ];
        });
        $this->renderAdmin('staff_dashboard', $data);
    }

    public function staffOrders(): void {
        $this->requireRole(['admin', 'nhanvien']);
        $this->handleOrderPrintRequest('staff_orders');
        $q = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $detailId = max(0, (int)($_GET['detail'] ?? 0));
        $orderDetailData = null;
        try {
            $orderView = $this->model->getOrderPage((int)($_GET['page'] ?? 1), self::ORDER_LIST_PAGE_SIZE, $q, $status);
            $orderDetailData = $detailId > 0 ? $this->model->getOrderById($detailId) : null;
        } catch (Throwable $e) {
            error_log('staffOrders read failed: ' . $e->getMessage());
            $orderView = ['orders' => [], 'orderTotal' => 0, 'orderPage' => 1, 'orderPages' => 1, 'pendingCount' => 0];
            $orderDetailData = null;
            set_flash('error', 'Không thể tải dữ liệu đơn hàng lúc này. Vui lòng tải lại trang sau ít phút.');
        }
        $this->renderAdmin('orders', $orderView + [
            'orderDetail' => $orderDetailData,
            'statusOptions' => $this->model->getOrderStatusOptions(),
            'q' => $q,
            'status' => $status,
            'pageTitle' => 'Xử lý đơn hàng',
            'allowManage' => true,
            'cancelReasonOptions' => $this->cancellationReasonOptions(),
        ]);
    }

    public function staffOrderStatus(): void {
        $user = $this->requireRole(['admin', 'nhanvien']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=staff_orders');
        }
        require_once __DIR__ . '/../services/CommerceCsrf.php';
        require_once __DIR__ . '/../services/CommerceAftercare.php';
        if (!CommerceCsrf::valid($_POST['commerce_csrf'] ?? null)) {
            http_response_code(403);echo 'Phiên xác nhận không hợp lệ. Vui lòng tải lại trang.';return;
        }

        $id = max(0, (int)($_POST['ma_hoa_don'] ?? 0));
        $status = trim((string)($_POST['trang_thai'] ?? ''));
        $cancelReason = '';
        if ($this->isCancelledStatus($status)) {
            $payload = $this->extractCancellationReasonFromPost();
            if (empty($payload['ok'])) {
                set_flash('error', (string)($payload['message'] ?? 'Vui lòng chọn lý do hủy đơn hàng.'));
                redirect(BASE_URL . '/index.php?r=staff_orders&detail=' . $id);
            }
            $cancelReason = (string)($payload['reason'] ?? '');
        }

        $ok = $this->model->updateOrderStatus($id, $status, $cancelReason, false,
            CommerceAftercare::actor($user,current_role()), $this->deliveryDetailsFromPost());
        $errorMessage = method_exists($this->model, 'getLastErrorMessage')
            ? ((string)($this->model->getLastErrorMessage() ?? '') ?: 'Không thể cập nhật trạng thái đơn hàng.')
            : 'Không thể cập nhật trạng thái đơn hàng.';
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã cập nhật trạng thái đơn hàng.' : $errorMessage);
        redirect(BASE_URL . '/index.php?r=staff_orders');
    }

    public function staffProducts(): void {
        $this->requireRole(['admin', 'nhanvien']);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $q = trim((string)($_GET['q'] ?? ''));
        $status = strtolower(trim((string)($_GET['status'] ?? '')));
        $perPage = 20;
        $res = $this->sanPhamModel->paginate($page, $perPage, $q, '', '', $status, false);
        $this->renderAdmin('staff_products', [
            'items' => $res['items'] ?? [],
            'total' => $res['total'] ?? 0,
            'page' => $page,
            'perPage' => $perPage,
            'q' => $q,
            'status' => $status,
        ]);
    }

    public function staffProductCreate(): void {
        $this->requireRole(['admin', 'nhanvien']);

        $brandOptions = $this->sanPhamModel->listBrandOptions();
        $categoryOptions = $this->sanPhamModel->listCategoryOptions();
        $nextProductCode = $this->sanPhamModel->getNextProductCode();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->renderAdmin('themSP', [
                'product' => ['ma_san_pham' => $nextProductCode, 'trang_thai' => 'active'],
                'error' => null,
                'brandOptions' => $brandOptions,
                'categoryOptions' => $categoryOptions,
                'nextProductCode' => $nextProductCode,
                'formAction' => 'staff_product_create',
                'backRoute' => 'staff_products',
            ]);
            return;
        }

        $data = [
            'ma_san_pham' => trim((string)($_POST['ma_san_pham'] ?? '')),
            'ten_san_pham' => trim((string)($_POST['ten_san_pham'] ?? '')),
            'ma_thuong_hieu' => trim((string)($_POST['ma_thuong_hieu'] ?? '')),
            'ma_danh_muc' => trim((string)($_POST['ma_danh_muc'] ?? '')),
            'ten_thuong_hieu_input' => trim((string)($_POST['ten_thuong_hieu_input'] ?? '')),
            'ten_danh_muc_input' => trim((string)($_POST['ten_danh_muc_input'] ?? '')),
            'gia_ban' => trim((string)($_POST['gia_ban'] ?? '')),
            'gia_thi_truong' => trim((string)($_POST['gia_thi_truong'] ?? '')),
            'dung_tich' => trim((string)($_POST['dung_tich'] ?? '')),
            'loai_da' => trim((string)($_POST['loai_da'] ?? '')),
            'mo_ta' => trim((string)($_POST['mo_ta'] ?? '')),
            'thanh_phan_chinh' => trim((string)($_POST['thanh_phan_chinh'] ?? '')),
            'thanh_phan_day_du' => trim((string)($_POST['thanh_phan_day_du'] ?? '')),
            'hdsd' => trim((string)($_POST['hdsd'] ?? '')),
            'link_hinh_anh' => trim((string)($_POST['link_hinh_anh'] ?? '')),
            'trang_thai' => trim((string)($_POST['trang_thai'] ?? 'active')),
        ];

        if ($data['ma_san_pham'] === '') {
            $data['ma_san_pham'] = $nextProductCode;
        }

        if ($data['ma_thuong_hieu'] === '' && $data['ten_thuong_hieu_input'] !== '') {
            $brandId = $this->sanPhamModel->ensureBrandByName($data['ten_thuong_hieu_input']);
            if ($brandId !== null) {
                $data['ma_thuong_hieu'] = (string)$brandId;
                $brandOptions = $this->sanPhamModel->listBrandOptions();
            }
        }

        if ($data['ma_danh_muc'] === '' && $data['ten_danh_muc_input'] !== '') {
            $categoryId = $this->sanPhamModel->ensureCategoryByName($data['ten_danh_muc_input']);
            if ($categoryId !== null) {
                $data['ma_danh_muc'] = (string)$categoryId;
                $categoryOptions = $this->sanPhamModel->listCategoryOptions();
            }
        }

        if ($data['ma_san_pham'] === '' || $data['ten_san_pham'] === '') {
            $this->renderAdmin('themSP', [
                'product' => $data,
                'error' => 'Mã sản phẩm và tên sản phẩm là bắt buộc.',
                'brandOptions' => $brandOptions,
                'categoryOptions' => $categoryOptions,
                'nextProductCode' => $nextProductCode,
                'formAction' => 'staff_product_create',
                'backRoute' => 'staff_products',
            ]);
            return;
        }

        $giaBan = trim((string)($data['gia_ban'] ?? ''));
        if ($giaBan === '' || !is_numeric($giaBan) || (float)$giaBan <= 0) {
            $this->renderAdmin('themSP', [
                'product' => $data,
                'error' => 'Giá bán phải lớn hơn 0.',
                'brandOptions' => $brandOptions,
                'categoryOptions' => $categoryOptions,
                'nextProductCode' => $nextProductCode,
                'formAction' => 'staff_product_create',
                'backRoute' => 'staff_products',
            ]);
            return;
        }

        $giaThiTruong = trim((string)($data['gia_thi_truong'] ?? ''));
        if ($giaThiTruong !== '' && (!is_numeric($giaThiTruong) || (float)$giaThiTruong <= 0)) {
            $this->renderAdmin('themSP', [
                'product' => $data,
                'error' => 'Giá thị trường phải lớn hơn 0 nếu được nhập.',
                'brandOptions' => $brandOptions,
                'categoryOptions' => $categoryOptions,
                'nextProductCode' => $nextProductCode,
                'formAction' => 'staff_product_create',
                'backRoute' => 'staff_products',
            ]);
            return;
        }

        if ($this->sanPhamModel->hasProductCode($data['ma_san_pham'])) {
            $data['ma_san_pham'] = $this->sanPhamModel->getNextProductCode();
            $nextProductCode = $data['ma_san_pham'];
        }

        if ($this->sanPhamModel->hasProductName($data['ten_san_pham'])) {
            $this->renderAdmin('themSP', [
                'product' => $data,
                'error' => 'Tên sản phẩm đã tồn tại. Vui lòng nhập tên khác.',
                'brandOptions' => $brandOptions,
                'categoryOptions' => $categoryOptions,
                'nextProductCode' => $nextProductCode,
                'formAction' => 'staff_product_create',
                'backRoute' => 'staff_products',
            ]);
            return;
        }

        $uploadedFileName = $this->handleProductUpload('hinh_anh');
        if ($uploadedFileName !== null) {
            $data['link_hinh_anh'] = $uploadedFileName;
        }

        $ok = $this->sanPhamModel->adminInsert($data);
        if ($ok) {
            set_flash('success', 'Đã thêm sản phẩm thành công.');
            redirect(BASE_URL . '/index.php?r=staff_products');
        }

        $errorMessage = method_exists($this->sanPhamModel, 'getLastErrorMessage')
            ? ((string)($this->sanPhamModel->getLastErrorMessage() ?? '') ?: 'Không thể thêm sản phẩm. Vui lòng thử lại.')
            : 'Không thể thêm sản phẩm. Vui lòng thử lại.';

        $this->renderAdmin('themSP', [
            'product' => $data,
            'error' => $errorMessage,
            'brandOptions' => $brandOptions,
            'categoryOptions' => $categoryOptions,
            'nextProductCode' => $nextProductCode,
            'formAction' => 'staff_product_create',
            'backRoute' => 'staff_products',
        ]);
    }

    public function staffProductVisibility(): void {
        $this->requireRole(['admin', 'nhanvien']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=staff_products');
        }

        $id = trim((string)($_POST['id'] ?? ''));
        $status = strtolower(trim((string)($_POST['status'] ?? 'active')));
        $ok = $this->sanPhamModel->updateProductVisibility($id, $status);
        $errorMessage = method_exists($this->sanPhamModel, 'getLastErrorMessage')
            ? ((string)($this->sanPhamModel->getLastErrorMessage() ?? '') ?: 'Không thể cập nhật trạng thái sản phẩm.')
            : 'Không thể cập nhật trạng thái sản phẩm.';
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã cập nhật trạng thái hiển thị sản phẩm.' : $errorMessage);

        $query = http_build_query([
            'r' => 'staff_products',
            'q' => trim((string)($_POST['q'] ?? '')),
            'status' => trim((string)($_POST['status_filter'] ?? '')),
            'page' => max(1, (int)($_POST['page'] ?? 1)),
        ]);
        redirect(BASE_URL . '/index.php?' . $query);
    }

    public function staffProductEdit(): void {
        $this->requireRole(['admin', 'nhanvien']);
        $id = trim((string)($_GET['id'] ?? $_POST['id'] ?? ''));
        if ($id === '') {
            redirect(BASE_URL . '/index.php?r=staff_products');
        }

        $product = $this->sanPhamModel->findById($id);
        if (!$product) {
            set_flash('error', 'Không tìm thấy sản phẩm.');
            redirect(BASE_URL . '/index.php?r=staff_products');
        }

        $brandOptions = $this->sanPhamModel->listBrandOptions();
        $categoryOptions = $this->sanPhamModel->listCategoryOptions();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->renderAdmin('staff_product_edit', [
                'product' => $product,
                'error' => null,
                'brandOptions' => $brandOptions,
                'categoryOptions' => $categoryOptions,
            ]);
            return;
        }

        $data = [
            'ten_san_pham' => trim((string)($_POST['ten_san_pham'] ?? '')),
            'ma_thuong_hieu' => trim((string)($_POST['ma_thuong_hieu'] ?? '')),
            'ma_danh_muc' => trim((string)($_POST['ma_danh_muc'] ?? '')),
            'gia_ban' => trim((string)($_POST['gia_ban'] ?? '')),
            'dung_tich' => trim((string)($_POST['dung_tich'] ?? '')),
            'loai_da' => trim((string)($_POST['loai_da'] ?? '')),
            'mo_ta' => trim((string)($_POST['mo_ta'] ?? '')),
            'thanh_phan_chinh' => trim((string)($_POST['thanh_phan_chinh'] ?? '')),
            'thanh_phan_day_du' => trim((string)($_POST['thanh_phan_day_du'] ?? '')),
            'hdsd' => trim((string)($_POST['hdsd'] ?? '')),
            'link_hinh_anh' => trim((string)($_POST['link_hinh_anh'] ?? '')),
            'trang_thai' => trim((string)($_POST['trang_thai'] ?? 'active')),
        ];

        $uploadedFileName = $this->handleProductUpload('hinh_anh');
        if ($uploadedFileName !== null) {
            $data['link_hinh_anh'] = $uploadedFileName;
        } elseif ($data['link_hinh_anh'] === '') {
            $data['link_hinh_anh'] = (string)($product['link_hinh_anh'] ?? '');
        }

        $ok = $this->sanPhamModel->adminUpdate($id, $data);
        if ($ok) {
            set_flash('success', 'Đã cập nhật thông tin sản phẩm.');
            redirect(BASE_URL . '/index.php?r=staff_products');
        }

        $errorMessage = method_exists($this->sanPhamModel, 'getLastErrorMessage')
            ? ((string)($this->sanPhamModel->getLastErrorMessage() ?? '') ?: 'Không thể cập nhật sản phẩm.')
            : 'Không thể cập nhật sản phẩm.';

        $this->renderAdmin('staff_product_edit', [
            'product' => array_merge($product, $data),
            'error' => $errorMessage,
            'brandOptions' => $brandOptions,
            'categoryOptions' => $categoryOptions,
        ]);
    }

    public function staffProductDelete(): void {
        $this->requireRole(['admin', 'nhanvien']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=staff_products');
        }

        $id = trim((string)($_POST['id'] ?? ''));
        $ok = $id !== '' && $this->sanPhamModel->adminDelete($id);
        $errorMessage = method_exists($this->sanPhamModel, 'getLastErrorMessage')
            ? ((string)($this->sanPhamModel->getLastErrorMessage() ?? '') ?: 'Không thể xóa sản phẩm.')
            : 'Không thể xóa sản phẩm.';
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã xóa sản phẩm.' : $errorMessage);
        redirect(BASE_URL . '/index.php?r=staff_products');
    }

    private function reviewCollectionName(string $rowRef): string {
        return trim($rowRef) === 'danh_gia' ? 'danh_gia' : 'danh_gia_san_pham';
    }

    private function updateReviewModerationStatus(int $reviewId, string $rowRef, string $status, string $docRef): bool {
        $target = QuanTri::reviewDocumentFilter($docRef, $reviewId);
        if ($target === null || !ProductReviewCsrf::valid($_POST['review_csrf'] ?? null)) {
            return false;
        }
        $target['trang_thai'] = ['$ne' => 'xoa'];

        global $db;
        $mongoDb = $db ?? (is_object($this->pdo) && method_exists($this->pdo, 'raw') ? $this->pdo->raw() : $this->pdo);
        if (!is_object($mongoDb)) {
            return false;
        }

        try {
            $result = $mongoDb->{$this->reviewCollectionName($rowRef)}->updateOne(
                $target,
                ['$set' => [
                    'trang_thai' => $status,
                    'updated_at' => new \MongoDB\BSON\UTCDateTime(),
                ]]
            );
            return method_exists($result, 'getMatchedCount') && $result->getMatchedCount() > 0;
        } catch (Throwable $e) {
            error_log('review moderation update error: ' . $e->getMessage());
            return false;
        }
    }

    public function adminReviews(): void {
        $this->requireRole(['admin', 'nhanvien']);
        $this->staffReviews();
    }

    public function adminReviewApprove(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_reviews');
        }

        $reviewId = max(0, (int)($_POST['ma_danh_gia'] ?? 0));
        $rowRef = trim((string)($_POST['row_ref'] ?? ''));
        $ok = $this->updateReviewModerationStatus($reviewId, $rowRef, 'hien_thi', (string)($_POST['review_ref'] ?? ''));
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã duyệt đánh giá.' : 'Không thể duyệt đánh giá.');
        redirect(BASE_URL . '/index.php?' . http_build_query(['r' => 'admin_reviews', 'detail' => $reviewId,
            'review_ref' => (string)($_POST['review_ref'] ?? '')]));
    }

    public function adminReviewHide(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_reviews');
        }

        $reviewId = max(0, (int)($_POST['ma_danh_gia'] ?? 0));
        $rowRef = trim((string)($_POST['row_ref'] ?? ''));
        $ok = $this->updateReviewModerationStatus($reviewId, $rowRef, 'an', (string)($_POST['review_ref'] ?? ''));
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã ẩn đánh giá.' : 'Không thể ẩn đánh giá.');
        redirect(BASE_URL . '/index.php?' . http_build_query(['r' => 'admin_reviews', 'detail' => $reviewId,
            'review_ref' => (string)($_POST['review_ref'] ?? '')]));
    }

    public function adminReviewDelete(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_reviews');
        }

        $reviewId = max(0, (int)($_POST['ma_danh_gia'] ?? 0));
        $rowRef = trim((string)($_POST['row_ref'] ?? ''));
        // Keep the purchase claim when removing a review from public view.
        $ok = $this->updateReviewModerationStatus($reviewId, $rowRef, 'xoa', (string)($_POST['review_ref'] ?? ''));
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã xóa đánh giá.' : 'Không thể xóa đánh giá.');
        redirect(BASE_URL . '/index.php?r=admin_reviews');
    }

    public function adminReviewReply(): void {
        $this->requireRole(['admin', 'nhanvien']);
        $this->staffReviewReply();
    }

    public function staffReviews(): void {
        $this->requireRole(['admin', 'nhanvien']);
        $q = trim((string)($_GET['q'] ?? ''));
        $filters = [
            'so_sao' => max(0, min(5, (int)($_GET['so_sao'] ?? 0))),
            'review_sku' => trim((string)($_GET['review_sku'] ?? '')),
            'review_status' => trim((string)($_GET['review_status'] ?? '')),
            'trang_thai_phan_hoi' => trim((string)($_GET['trang_thai_phan_hoi'] ?? '')),
            'trang_thai_don' => trim((string)($_GET['trang_thai_don'] ?? '')),
            'khoang_ngay' => trim((string)($_GET['khoang_ngay'] ?? '')),
            'ma_kh' => trim((string)($_GET['ma_kh'] ?? '')),
            'ma_van_don' => trim((string)($_GET['ma_van_don'] ?? '')),
            'sdt_khach_hang' => trim((string)($_GET['sdt_khach_hang'] ?? '')),
            'limit' => max(10, min(200, (int)($_GET['limit'] ?? 60))),
        ];

        $reviews = $this->model->listReviews($q, $filters);
        $selectedReviewId = max(0, (int)($_GET['detail'] ?? 0));
        $selectedRef = trim((string)($_GET['review_ref'] ?? ''));
        $selectedReview = null;
        foreach ($reviews as $review) {
            if ($selectedRef !== '' ? ($review['review_ref'] ?? '') === $selectedRef
                : (int)($review['ma_danh_gia'] ?? 0) === $selectedReviewId) {
                $selectedReview = $review;
                break;
            }
        }
        if ($selectedReview === null && !empty($reviews)) {
            $selectedReview = $reviews[0];
            $selectedReviewId = (int)($selectedReview['ma_danh_gia'] ?? 0);
        }
        $selectedRef = (string)($selectedReview['review_ref'] ?? '');
        $invitationReport = ($_GET['invite_metrics'] ?? '') === '1' ? $this->reviewInvitationReport() : null;

        $this->renderAdmin('reviews', [
            'reviews' => $reviews,
            'selectedReview' => $selectedReview,
            'selectedReviewId' => $selectedReviewId,
            'selectedReviewRef' => $selectedRef,
            'reviewSummary' => $this->model->reviewModerationSummary(),
            'reviewCsrf' => ProductReviewCsrf::token(),
            'invitationReport' => $invitationReport,
            'filters' => $filters,
            'filterOptions' => $this->model->getReviewFilterOptions(),
            'q' => $q,
        ]);
    }

    private function reviewInvitationReport(): array {
        $filters = [];
        foreach (['invite_from', 'invite_to', 'invite_sku', 'invite_state'] as $field) {
            $filters[$field] = is_string($_GET[$field] ?? null) ? mb_substr(trim($_GET[$field]), 0, 80) : '';
        }
        $report = ['filters' => $filters, 'summary' => null, 'error' => ''];
        $zone = new DateTimeZone('Asia/Ho_Chi_Minh');
        $dates = [];
        foreach (['invite_from', 'invite_to'] as $field) {
            $value = $filters[$field];
            $dates[$field] = $value === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
            if ($value !== '' && (!$dates[$field] || $dates[$field]->format('Y-m-d') !== $value)) {
                $report['error'] = 'Ngày lọc không hợp lệ.';
                return $report;
            }
        }
        if ($dates['invite_from'] && $dates['invite_to'] && $dates['invite_from'] > $dates['invite_to']) {
            $report['error'] = 'Ngày bắt đầu phải trước hoặc bằng ngày kết thúc.';
            return $report;
        }
        $state = isset(ProductReviewInvitations::STATES[$filters['invite_state']]) ? $filters['invite_state'] : '';
        try {
            $report['summary'] = (new ProductReviewInvitations($this->pdo))->summary(
                $filters['invite_sku'], $state, $dates['invite_from'], $dates['invite_to']
            );
        } catch (Throwable $error) {
            error_log('Review invitation metrics unavailable: ' . get_class($error));
            $report['error'] = 'Chưa tải được số liệu lời mời. Vui lòng thử lại.';
        }
        return $report;
    }

    public function staffReviewReply(): void {
        $user = $this->requireRole(['admin', 'nhanvien']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=staff_reviews');
        }

        $reviewId = max(0, (int)($_POST['ma_danh_gia'] ?? 0));
        $rowRef = trim((string)($_POST['row_ref'] ?? ''));
        $reply = trim((string)($_POST['phan_hoi'] ?? ''));
        $wordCount = $this->countWords($reply);

        if ($reply === '' || $wordCount > 1000) {
            set_flash('error', $reply === '' ? 'Vui lòng nhập nội dung phản hồi.' : 'Nội dung phản hồi không được vượt quá 1000 từ.');
            $returnQuery = trim((string)($_POST['return_query'] ?? ''));
            if ($returnQuery !== '') {
                redirect(BASE_URL . '/index.php?r=staff_reviews&' . $returnQuery);
            }
            redirect(BASE_URL . '/index.php?r=staff_reviews' . ($reviewId > 0 ? ('&detail=' . $reviewId) : ''));
        }

        $staffId = (int)($user['ma_nv'] ?? 0);
        $ok = ProductReviewCsrf::valid($_POST['review_csrf'] ?? null)
            && $this->model->replyReview($reviewId, $staffId, $reply, $rowRef, (string)($_POST['review_ref'] ?? ''));
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã phản hồi đánh giá.' : 'Không thể phản hồi đánh giá.');

        $returnQuery = trim((string)($_POST['return_query'] ?? ''));
        if ($returnQuery !== '') {
            parse_str($returnQuery, $parsed);
            $allowed = ['q', 'so_sao', 'review_sku', 'review_status', 'trang_thai_phan_hoi', 'trang_thai_don', 'khoang_ngay', 'ma_kh', 'ma_van_don', 'sdt_khach_hang', 'limit', 'detail', 'review_ref'];
            $safe = ['r' => 'staff_reviews'];
            foreach ($allowed as $key) {
                if (array_key_exists($key, $parsed) && !is_array($parsed[$key])) {
                    $safe[$key] = (string)$parsed[$key];
                }
            }
            $query = http_build_query($safe);
            redirect(BASE_URL . '/index.php?' . $query);
        }

        redirect(BASE_URL . '/index.php?r=staff_reviews' . ($reviewId > 0 ? ('&detail=' . $reviewId) : ''));
    }

    public function staffChats(): void {
        $this->requireRole(['admin', 'nhanvien']);
        $conversationId = max(0, (int)($_GET['ma_kh'] ?? 0));
        $this->renderAdmin('chats', $this->buildStaffChatPayload($conversationId));
    }

    public function staffChatState(): void {
        $this->requireRole(['admin', 'nhanvien']);
        $conversationId = max(0, (int)($_GET['ma_kh'] ?? 0));
        $this->respondJson([
            'ok' => true,
            'data' => $this->buildStaffChatPayload($conversationId),
        ]);
    }

    public function staffChatSend(): void {
        $user = $this->requireRole(['admin', 'nhanvien']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=staff_chats');
        }

        $maKh = max(0, (int)($_POST['ma_kh'] ?? 0));
        $content = trim((string)($_POST['noi_dung'] ?? ''));
        $staffId = (int)($user['ma_nv'] ?? 0);
        $ok = $this->model->sendStaffChat($maKh, $staffId, $content);

        if ($this->isAjaxRequest()) {
            $this->respondJson([
                'ok' => $ok,
                'message' => $ok ? 'Đã gửi phản hồi cho khách hàng.' : 'Không thể gửi phản hồi.',
                'data' => $this->buildStaffChatPayload($maKh),
            ], $ok ? 200 : 422);
        }

        set_flash($ok ? 'success' : 'error', $ok ? 'Đã gửi phản hồi cho khách hàng.' : 'Không thể gửi phản hồi.');
        redirect(BASE_URL . '/index.php?r=staff_chats&ma_kh=' . $maKh);
    }

    public function adminQuestions(): void {
        $this->requireRole(['admin', 'nhanvien']);
        $status = trim((string)($_GET['status'] ?? ''));
        $q = trim((string)($_GET['q'] ?? ''));
        global $db;
        $model = new HoiDap($db ?? $this->pdo);
        $questions = [];
        $error = '';
        try {
            $questions = $model->listAdminQuestions($status, $q, 150);
        } catch (Throwable $e) {
            error_log('admin questions MongoDB error: ' . $e->getMessage());
            $error = 'Hiện chưa thể tải danh sách hỏi đáp. Vui lòng thử lại sau.';
        }
        $this->renderAdmin('questions', [
            'questions' => $questions,
            'status' => $status,
            'q' => $q,
            'error' => $error,
        ]);
    }

    public function adminQuestionReply(): void {
        $user = $this->requireRole(['admin', 'nhanvien']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_questions');
        }
        $questionId = max(0, (int)($_POST['ma_hoi_dap'] ?? 0));
        $answer = trim((string)($_POST['tra_loi'] ?? ''));
        if ($answer === '') {
            set_flash('error', 'Vui lòng nhập nội dung trả lời.');
            redirect(BASE_URL . '/index.php?r=admin_questions');
        }
        global $db;
        try {
            $ok = (new HoiDap($db ?? $this->pdo))->answerQuestion(
                $questionId,
                (int)($user['ma_nv'] ?? 0),
                $answer,
                (string)($user['ho_ten'] ?? 'SkinSyntax')
            );
        } catch (Throwable $e) {
            error_log('admin question reply error: ' . $e->getMessage());
            $ok = false;
        }
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã trả lời câu hỏi.' : 'Không thể trả lời câu hỏi.');
        redirect(BASE_URL . '/index.php?r=admin_questions');
    }

    public function adminQuestionHide(): void {
        $this->requireRole(['admin', 'nhanvien']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_questions');
        }
        $questionId = max(0, (int)($_POST['ma_hoi_dap'] ?? 0));
        global $db;
        try {
            $ok = (new HoiDap($db ?? $this->pdo))->hideQuestion($questionId);
        } catch (Throwable $e) {
            error_log('admin question hide error: ' . $e->getMessage());
            $ok = false;
        }
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã ẩn câu hỏi.' : 'Không thể ẩn câu hỏi.');
        redirect(BASE_URL . '/index.php?r=admin_questions');
    }

    public function markNotificationsSeen(): void {
        $this->requireRole(['admin', 'nhanvien']);
        $center = $this->model->getNotificationCenterData();
        if (method_exists($this->model, 'markOrderNotificationsRead')) {
            $this->model->markOrderNotificationsRead();
        }
        $_SESSION['admin_notifications_seen'] = [
            'latest_order_marker' => (string)($center['latest_order_marker'] ?? ''),
            'latest_chat_marker' => (string)($center['latest_chat_marker'] ?? ''),
            'seen_at' => date('c'),
        ];

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true]);
        exit;
    }

    public function customerChat(): void {
        $user = $this->requireRole(['khach_hang']);
        $email = (string)($user['email'] ?? '');
        $messages = [];
        
        if ($email !== '') {
            $customer = $this->model->getCustomerByEmail($email, (string)($user['ho_ten'] ?? ''));
            $customerId = (int)($customer['ma_kh'] ?? 0);
            if ($customerId > 0) {
                $messages = $this->model->getChatMessages($customerId);
            }
        }
        
        $this->renderSite('lichsuchat', [
            'messages' => $messages,
            'pageTitle' => 'Chat với nhân viên hỗ trợ',
        ]);
    }

    public function customerChatSend(): void {
        $user = $this->requireRole(['khach_hang']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=lichsuchat');
        }

        $draft = trim((string)($_POST['noi_dung'] ?? ''));
        $result = $this->model->sendCustomerChat((string)($user['email'] ?? ''), $draft);
        if (empty($result['ok'])) {
            $_SESSION['support_chat_draft'] = mb_substr($draft, 0, 2000);
        }
        set_flash(!empty($result['ok']) ? 'success' : 'error', (string)($result['message'] ?? 'Không thể gửi tin nhắn.'));
        redirect(BASE_URL . '/index.php?r=lichsuchat');
    }

    public function markChatRead(): void {
        $user = $this->requireRole(['khach_hang']);
        $customer = $this->model->getCustomerByEmail((string)($user['email'] ?? ''), (string)($user['ho_ten'] ?? ''));
        $maKh = (int)($customer['ma_kh'] ?? 0);
        if ($maKh > 0) {
            $this->model->updateLastChatRead($maKh);
        }
        // Return JSON response
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit;
    }

    public function customerReviewSave(): void {
        $user = $this->requireRole(['khach_hang']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirectBack('home');
        }

        $field = static fn(string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
        $productId = $field('ma_san_pham');
        $orderId = $field('ma_hoa_don') ?: $field('order_id');
        $itemId = $field('ma_chi_tiet_hoa_don') ?: $field('order_item_id');
        $wantsJson = ($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json';
        $respond = static function (bool $ok, string $message, array $query, int $status = 422) use ($wantsJson): void {
            $query['review_result'] = bin2hex(random_bytes(8));
            $url = BASE_URL . '/index.php?' . http_build_query($query) . '#tab-danh-gia';
            header('Cache-Control: private, no-store');
            if ($wantsJson) {
                http_response_code($ok ? 200 : $status);
                header('Content-Type: application/json; charset=utf-8');
                if ($ok) set_flash('review_success', $message);
                echo json_encode(['ok' => $ok, 'message' => $message, 'url' => $url], JSON_UNESCAPED_UNICODE);
                return;
            }
            set_flash($ok ? 'review_success' : 'review_error', $message);
            header('Location: ' . $url, true, 303);
        };
        // PHP clears both multipart arrays when the request exceeds post_max_size.
        // Query parameters only restore the destination, never authorize a review.
        if ($_POST === [] && $_FILES === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $query = ['r' => 'chitiet', 'tab' => 'danh-gia'];
            foreach (['id', 'review_order', 'review_item'] as $key) {
                if (is_string($_GET[$key] ?? null)) $query[$key] = $_GET[$key];
            }
            $respond(false, 'Không đọc được ảnh gửi lên. Hãy thử lại với ít ảnh hơn hoặc ảnh nhỏ hơn.', $query, 413);
            return;
        }
        $media = new ProductReviewMedia(ss_env('REVIEW_UPLOAD_DIR', dirname(__DIR__, 2) . '/public/uploads/reviews'));
        $result = ['ok' => false, 'message' => 'Hiện chưa thể gửi đánh giá. Vui lòng thử lại sau.'];
        try {
            if (!ProductReviewCsrf::valid($_POST['review_csrf'] ?? null)) {
                $result['message'] = 'Phiên gửi đánh giá đã hết hạn. Hãy mở lại trang đánh giá. Nếu có ảnh, hãy kiểm tra dung lượng ảnh.';
            } else {
                $reviewModel = new DanhGia($this->pdo);
                $customer = $reviewModel->resolveCustomerByEmail((string)($user['email'] ?? ''), createIfMissing: false);
                $result = $reviewModel->addReview($productId, (int)($customer['ma_kh'] ?? 0), [
                    'so_sao' => $field('so_sao'),
                    'tieu_de' => $field('tieu_de'),
                    'an_danh' => $field('an_danh') === '1',
                    'noi_dung' => $field('noi_dung'),
                    'ma_hoa_don' => $orderId,
                    'ma_chi_tiet_hoa_don' => $itemId,
                ], static fn(): array => $media->store($_FILES['hinh_anh'] ?? []));
            }
        } catch (DomainException $e) {
            $result['message'] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('customer review error: ' . get_class($e));
        } finally {
            if (empty($result['ok']) && empty($result['keep_media'])) $media->discard();
        }
        $query = ['r' => 'chitiet', 'id' => $productId, 'tab' => 'danh-gia'];
        if (empty($result['ok']) && $orderId !== '' && $itemId !== '') {
            $query += ['review_order' => $orderId, 'review_item' => $itemId];
        }
        $respond(!empty($result['ok']), (string)($result['message'] ?? 'Không thể gửi đánh giá.'), $query);
    }

    public function customerQuestionSave(): void {
        $user = $this->requireRole(['khach_hang']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirectBack('home');
        }

        $productId = trim((string)($_POST['ma_san_pham'] ?? ''));
        try {
            $questionModel = new HoiDap($this->pdo);
            $customer = $questionModel->resolveCustomerByEmail((string)($user['email'] ?? ''), (string)($user['ho_ten'] ?? 'Khách hàng'));
            $result = $questionModel->addQuestion($productId, (int)($customer['ma_kh'] ?? 0), [
                'cau_hoi' => trim((string)($_POST['cau_hoi'] ?? '')),
            ]);
        } catch (Throwable $e) {
            error_log('customer question MongoDB error: ' . $e->getMessage());
            $result = ['ok' => false, 'message' => 'Hiện chưa thể gửi câu hỏi. Vui lòng thử lại sau.'];
        }

        set_flash(!empty($result['ok']) ? 'success' : 'error', (string)($result['message'] ?? 'Không thể gửi câu hỏi.'));
        redirect(BASE_URL . '/index.php?r=chitiet&id=' . urlencode($productId) . '&tab=hoi-dap');
    }

    public function customerOrderCancel(): void {
        $user = $this->requireRole(['khach_hang']);
        $ordersTab = '&tab=orders#tab-orders';  // quay về đúng tab Lịch sử đơn hàng
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=hoso' . $ordersTab);
        }
        require_once __DIR__ . '/../services/CommerceCsrf.php';
        require_once __DIR__ . '/../services/CommerceAftercare.php';
        if (!CommerceCsrf::valid($_POST['commerce_csrf'] ?? null)) {
            http_response_code(403);echo 'Phiên xác nhận không hợp lệ. Vui lòng tải lại trang.';return;
        }

        $orderId = max(0, (int)($_POST['ma_hoa_don'] ?? 0));
        $detail = $this->model->getOrderById($orderId);
        $email = strtolower(trim((string)($user['email'] ?? '')));
        $ownerEmail = strtolower(trim((string)($detail['email'] ?? '')));
        $currentStatus = method_exists($this->model, 'normalizeOrderStatus')
            ? $this->model->normalizeOrderStatus($detail['trang_thai'] ?? '')
            : strtolower(trim((string)($detail['trang_thai'] ?? '')));

        if (!$detail || $email === '' || $ownerEmail !== $email) {
            set_flash('error', 'Không thể hủy đơn hàng này.');
            redirect(BASE_URL . '/index.php?r=hoso' . $ordersTab);
        }

        if (in_array($currentStatus, ['shipping', 'completed', 'cancelled'], true)) {
            set_flash('error', 'Đơn hàng đã ở trạng thái không thể hủy.');
            redirect(BASE_URL . '/index.php?r=hoso' . $ordersTab);
        }

        $payload = $this->extractCancellationReasonFromPost();
        if (empty($payload['ok'])) {
            set_flash('error', (string)($payload['message'] ?? 'Vui lòng chọn lý do hủy đơn hàng.'));
            redirect(BASE_URL . '/index.php?r=hoso' . $ordersTab);
        }

        $ok = $this->model->updateOrderStatus($orderId, 'cancelled', (string)($payload['reason'] ?? ''), false,
            CommerceAftercare::actor($user,'khach_hang'));
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã hủy đơn hàng.' : 'Không thể hủy đơn hàng.');
        redirect(BASE_URL . '/index.php?r=hoso' . ($ok ? '&don=da_huy' : '') . $ordersTab);
    }

    public function adminLives(): void {
        $user = $this->requireRole(['admin', 'nhanvien']);
        if (!user_can_access_route('admin_lives')) {
            $this->denyAccess();
        }

        require_once __DIR__ . '/../models/PhienLive.php';
        $phienLiveModel = new PhienLive($this->pdo);
        $lives = $phienLiveModel->getAllLives();
        $allProducts = $this->sanPhamModel->getProductPickerOptions(2000);

        // Gom sản phẩm ghim -> 1 query thay vì N+1
        $pinnedIds = [];
        foreach ($lives as $l) {
            if (!empty($l['ma_san_pham_ghim'])) {
                $pinnedIds[] = (string)$l['ma_san_pham_ghim'];
            }
        }
        $productsById = $this->sanPhamModel->findManyByIds($pinnedIds);

        foreach ($lives as &$live) {
            $st = (string)($live['status'] ?? 'scheduled');
            if (!empty($live['ma_san_pham_ghim'])) {
                $p = $productsById[(string)$live['ma_san_pham_ghim']] ?? null;
                if ($p) {
                    $live['pinned_product'] = $p;
                }
            }
            $live['luot_xem'] = (int)($live['luot_xem'] ?? 0);
            $live['tong_doanh_thu'] = (float)($live['tong_doanh_thu'] ?? 0);
            $live['tong_don_hang'] = (int)($live['tong_don_hang'] ?? 0);
            $live['tong_san_pham_ban'] = (int)($live['tong_san_pham_ban'] ?? 0);
            $recordingCheck = $this->verifiedRecordingForAdmin($live);
            $live['recording_available'] = $recordingCheck['available'];
            $live['recording_url'] = $recordingCheck['url'];
            if (isset($live['created_at']) && $live['created_at'] instanceof \MongoDB\BSON\UTCDateTime) {
                $live['created_at'] = $live['created_at']->toDateTime()->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d H:i:s');
            } elseif (isset($live['created_at'])) {
                $live['created_at'] = trim((string)$live['created_at']);
            }
        }
        unset($live);

        $this->renderAdmin('lives', [
            'pageTitle' => 'Quản lý phiên phát trực tiếp & ưu đãi',
            'user' => $user,
            'lives' => $lives,
            'allProducts' => $allProducts,
            'staffMembers' => method_exists($this->model, 'listStaff') ? $this->model->listStaff('') : []
        ]);
    }

    private function uploadLiveThumbnail(): ?string {
        $file = $_FILES['thumbnail_file'] ?? null;
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
        $uploadError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError !== UPLOAD_ERR_OK) {
            $message = match ($uploadError) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ảnh bìa vượt quá giới hạn tải lên của máy chủ. Hãy chọn ảnh nhỏ hơn 5 MB.',
                UPLOAD_ERR_PARTIAL => 'Ảnh bìa tải lên chưa hoàn tất. Hãy thử lại.',
                UPLOAD_ERR_NO_TMP_DIR => 'Máy chủ chưa cấu hình thư mục nhận ảnh tải lên.',
                UPLOAD_ERR_CANT_WRITE => 'Máy chủ không lưu được ảnh bìa. Hãy kiểm tra quyền ghi thư mục uploads.',
                UPLOAD_ERR_EXTENSION => 'Máy chủ đã chặn ảnh bìa tải lên.',
                default => 'Không nhận được ảnh bìa. Hãy chọn lại tệp ảnh.',
            };
            throw new RuntimeException($message);
        }
        if ((int)($file['size'] ?? 0) < 1 || (int)($file['size'] ?? 0) > 5 * 1024 * 1024 ||
            !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
            throw new RuntimeException('Ảnh bìa không hợp lệ hoặc vượt quá 5 MB. Hãy chọn JPG, PNG hoặc WebP.');
        }
        $mime = strtolower((string)@mime_content_type((string)$file['tmp_name']));
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extensions[$mime])) throw new RuntimeException('Ảnh bìa chỉ hỗ trợ JPG, PNG hoặc WebP.');
        $dir = dirname(__DIR__, 2) . '/public/uploads/live_thumbnails';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException('Không tạo được thư mục ảnh bìa.');
        $name = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        if (!move_uploaded_file((string)$file['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Không lưu được ảnh bìa.');
        return 'uploads/live_thumbnails/' . $name;
    }

    private function requireLiveAdminPost(): void {
        $this->requireRole(['admin']);
        $token = (string)($_SESSION['live_csrf'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $token === '' ||
            !hash_equals($token, (string)($_POST['csrf'] ?? ''))) $this->denyAccess();
    }

    public function adminLiveCreate(): void {
        $this->requireLiveAdminPost();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            require_once __DIR__ . '/../models/PhienLive.php';
            $phienLiveModel = new PhienLive($this->pdo);
            $payload = $_POST;
            $failureMessage = 'Không thể lưu phiên live. Hãy kiểm tra tiêu đề và kết nối dữ liệu rồi thử lại.';
            try {
                if (trim((string)($payload['tieu_de'] ?? '')) === '') {
                    throw new RuntimeException('Vui lòng nhập tiêu đề cho phiên live.');
                }
                $publisher = trim((string)($payload['publisher_staff_id'] ?? ''));
                if ($publisher !== '' && (!ctype_digit($publisher) || !$this->model->isStaffAccountActive((int)$publisher))) {
                    throw new RuntimeException('Hãy chọn tài khoản người phụ trách phát đang hoạt động.');
                }
                $uploadedThumbnail = $this->uploadLiveThumbnail();
                if ($uploadedThumbnail !== null) $payload['thumbnail'] = $uploadedThumbnail;
                $newId = $phienLiveModel->taoPhienLive($payload);
                if (!$newId && $uploadedThumbnail !== null && !empty($payload['thumbnail'])) {
                    $failureMessage = 'Ảnh bìa đã tải lên nhưng phiên chưa được lưu. Hãy kiểm tra kết nối dữ liệu rồi thử lại.';
                }
            } catch (Throwable $e) {
                $newId = false;
                $failureMessage = $e->getMessage();
            }
            if ($newId) {
                set_flash('success', 'Đã tạo phiên LiveStream mới thành công!');
                if (($_POST['action'] ?? '') === 'create_and_studio') {
                    redirect(BASE_URL . '/index.php?r=live_studio&id=' . urlencode((string)$newId));
                    return;
                }
            } else {
                set_flash('error', $failureMessage);
            }
        }

        redirect(BASE_URL . '/index.php?r=admin_lives');
    }

    public function adminLiveEdit(): void {
        $this->requireLiveAdminPost();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = trim((string)($_POST['live_id'] ?? $_POST['id'] ?? ''));
            if ($id !== '') {
                require_once __DIR__ . '/../models/PhienLive.php';
                $phienLiveModel = new PhienLive($this->pdo);
                $fields = array_intersect_key($_POST, array_flip(['tieu_de', 'streamer', 'khung_gio_bat_dau',
                    'khung_gio_ket_thuc', 'ma_san_pham_ghim', 'gia_uu_dai_live', 'so_luong_kho_deal', 'server_livekit_url',
                    'url_ban_ghi', 'tom_tat_phien_live']));
                try {
                    $thumbnail = $this->uploadLiveThumbnail();
                    if ($thumbnail !== null) $fields['thumbnail'] = $thumbnail;
                    $ok = $phienLiveModel->capNhatPhienLive($id, $fields);
                    set_flash($ok ? 'success' : 'error', $ok ? "Đã cập nhật phiên live #{$id}." : "Không thể cập nhật phiên live #{$id}.");
                } catch (RuntimeException $error) {
                    set_flash('error', $error->getMessage());
                }
            }
        }

        $redirectUrl = $_SERVER['HTTP_REFERER'] ?? (BASE_URL . '/index.php?r=admin_lives');
        redirect($redirectUrl);
    }

    public function adminLiveStatus(): void {
        $this->requireLiveAdminPost();

        $id = trim((string)($_POST['id'] ?? ''));
        $status = trim((string)($_POST['status'] ?? 'danglive'));
        $next = trim((string)($_POST['next'] ?? ''));
        if ($status === 'live') $status = 'danglive';

        if ($id !== '') {
            require_once __DIR__ . '/../models/PhienLive.php';
            $phienLiveModel = new PhienLive($this->pdo);

            $currentDoc = $phienLiveModel->findById($id);
            $currentStatus = (string)($currentDoc['status'] ?? $currentDoc['trang_thai'] ?? '');

            if (in_array($currentStatus, ['ended', 'replay_ready', 'recording_failed'], true) && $status !== 'ketthuc') {
                set_flash('error', '🚫 Phiên LiveStream này đã KẾT THÚC vĩnh viễn và lưu bản ghi. Không thể khởi động lại!');
                $redirectUrl = $_SERVER['HTTP_REFERER'] ?? (BASE_URL . '/index.php?r=admin_lives');
                redirect($redirectUrl);
                return;
            }

            $ok = $phienLiveModel->doiTrangThai($id, $status);

            $msg = 'Đã cập nhật trạng thái phiên Live!';
            if ($status === 'danglive') $msg = '✅ Phiên đã sẵn sàng. Hãy mở phòng phát, sau đó mở camera và mic để bắt đầu.';
            elseif ($status === 'tamdung') $msg = '⏸ Đã tạm dừng phát sóng phiên LiveStream!';
            elseif ($status === 'ketthuc') $msg = '⏹ Đã kết thúc vĩnh viễn phiên LiveStream & lưu bản ghi!';

            set_flash($ok ? 'success' : 'error', $ok ? $msg : 'Không thể cập nhật trạng thái.');
        }

        $redirectUrl = ($next === 'live' && !empty($ok) && $id !== '')
            ? (BASE_URL . '/index.php?r=live&id=' . urlencode($id) . '&studio=1')
            : ($_SERVER['HTTP_REFERER'] ?? (BASE_URL . '/index.php?r=admin_lives'));
        redirect($redirectUrl);
    }

    public function adminLiveDelete(): void {
        $this->requireLiveAdminPost();

        $id = trim((string)($_POST['id'] ?? ''));
        if ($id !== '') {
            require_once __DIR__ . '/../models/PhienLive.php';
            $phienLiveModel = new PhienLive($this->pdo);
            $ok = $phienLiveModel->xoaPhienLive($id);
            set_flash($ok ? 'success' : 'error', $ok ? 'Đã xóa phiên LiveStream!' : 'Không thể xóa phiên LiveStream.');
        }

        redirect(BASE_URL . '/index.php?r=admin_lives');
    }

    public function adminLiveUpdateRecording(): void {
        $this->requireLiveAdminPost();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = trim((string)($_POST['live_id'] ?? ''));
            $urlBanGhi = trim((string)($_POST['url_ban_ghi'] ?? ''));
            $tomTat = trim((string)($_POST['tom_tat_phien_live'] ?? ''));

            if ($id !== '') {
                require_once __DIR__ . '/../models/PhienLive.php';
                $phienLiveModel = new PhienLive($this->pdo);
                $ok = $phienLiveModel->capNhatPhienLive($id, [
                    'url_ban_ghi' => $urlBanGhi,
                    'tom_tat_phien_live' => $tomTat
                ]);
                set_flash($ok ? 'success' : 'error', $ok ? '🎬 Đã cập nhật link video bản ghi & kịch bản AI thành công!' : 'Không thể cập nhật bản ghi.');
            }
        }

        $redirectUrl = $_SERVER['HTTP_REFERER'] ?? (BASE_URL . '/index.php?r=admin_lives');
        redirect($redirectUrl);
    }

    // --- Backward compatibility aliases ---
    public function dashboard(): void { $this->adminDashboard(); }
    public function danhSachSanPham(): void { $this->adminProducts(); }
    public function themSanPham(): void { $this->adminProductCreate(); }
    public function suaSanPham(): void { $this->adminProductEdit(); }
    public function xoaSanPham(): void { $this->adminProductDelete(); }
    public function danhSachDonHang(): void { $this->adminOrders(); }
    public function capNhatTrangThaiDonHang(): void { $this->adminOrderStatus(); }
    public function inDonHang(): void { $this->adminOrderPrint(); }
    public function danhSachVoucher(): void { $this->adminVouchers(); }
    public function themVoucher(): void { $this->adminVoucherSave(); }
    public function suaVoucher(): void { $this->adminVouchers(); }
    public function xoaVoucher(): void { $this->adminVoucherDelete(); }
    public function danhSachDanhMuc(): void { $this->adminCategories(); }
    public function themDanhMuc(): void { $this->adminCategorySave(); }
    public function suaDanhMuc(): void { $this->adminCategories(); }
    public function xoaDanhMuc(): void { $this->adminCategoryDelete(); }
    public function danhSachNguoiDung(): void { $this->adminUsers(); }
    public function themNguoiDung(): void { $this->adminCustomerSave(); }
    public function suaNguoiDung(): void { $this->adminUsers(); }
    public function xoaNguoiDung(): void { $this->adminCustomerDelete(); }
    public function danhSachDanhGia(): void { $this->adminReviews(); }
    public function duyetDanhGia(): void { $this->adminReviewApprove(); }
    public function anDanhGia(): void { $this->adminReviewHide(); }
    public function xoaDanhGia(): void { $this->adminReviewDelete(); }
    public function traLoiDanhGia(): void { $this->adminReviewReply(); }
    public function baoCaoDoanhThu(): void { $this->adminReports(); }
    public function staffDanhSachDonHang(): void { $this->staffOrders(); }
    public function staffCapNhatTrangThaiDonHang(): void { $this->staffOrderStatus(); }
    public function staffDanhSachSanPham(): void { $this->staffProducts(); }
    public function staffThemSanPham(): void { $this->staffProductCreate(); }
    public function staffSuaSanPham(): void { $this->staffProductEdit(); }
    public function staffXoaSanPham(): void { $this->staffProductDelete(); }
    public function staffDanhSachDanhGia(): void { $this->staffReviews(); }
    public function staffTraLoiDanhGia(): void { $this->staffReviewReply(); }

    // =========================================================================
    // FLASH SALE CAMPAIGN MANAGEMENT (PHASE 2B)
    // =========================================================================

    public function adminFlashSales(): void {
        $this->requireRole(['admin']);
        $now = time();
        $campaigns = $this->flashSaleModel->listCampaigns([], ['sort' => ['start_at' => -1, 'ma_campaign' => -1]], $now);

        $this->renderAdmin('flash_sales', [
            'pageTitle' => 'Quản lý Flash Sale',
            'campaigns' => $campaigns,
            'now' => $now,
        ]);
    }

    public function adminFlashSaleCreate(): void {
        $this->requireRole(['admin']);
        $now = time();

        $defaultStart = date('Y-m-d\TH:i', $now + 3600);
        $defaultEnd = date('Y-m-d\TH:i', $now + 14400);

        $this->renderAdmin('flash_sale_form', [
            'pageTitle' => 'Tạo chiến dịch Flash Sale mới',
            'editing' => null,
            'defaultStart' => $defaultStart,
            'defaultEnd' => $defaultEnd,
            'items' => [],
        ]);
    }

    public function adminFlashSaleEdit(): void {
        $this->requireRole(['admin']);
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            set_flash('error', 'Mã chiến dịch không hợp lệ.');
            redirect(BASE_URL . '/index.php?r=admin_flash_sales');
        }

        $now = time();
        $campaign = $this->flashSaleModel->getCampaignById($id, $now);
        if (!$campaign) {
            set_flash('error', 'Không tìm thấy chiến dịch Flash Sale.');
            redirect(BASE_URL . '/index.php?r=admin_flash_sales');
        }

        // Enrich items with catalog info
        $enrichedItems = [];
        foreach ($campaign['items'] as $it) {
            $pid = (string)$it['ma_san_pham'];
            $doc = $this->flashSaleModel->findProductInCatalog($pid);
            $regPrice = (int)($doc['gia_ban'] ?? $it['regular_price'] ?? 0);
            if ($regPrice <= 0 && !empty($doc['gia_thi_truong'])) {
                $regPrice = (int)$doc['gia_thi_truong'];
            }
            $img = (string)($doc['link_hinh_anh'] ?? $doc['hinh_anh'] ?? '');
            if (function_exists('resolve_image_url')) {
                $img = resolve_image_url($img);
            }

            $flashPrice = (int)$it['flash_price'];
            $pct = $regPrice > 0 ? (int)round((($regPrice - $flashPrice) / $regPrice) * 100) : 0;

            $enrichedItems[] = [
                'ma_san_pham' => $pid,
                'ten_san_pham' => (string)($doc['ten_san_pham'] ?? ('Sản phẩm #' . $pid)),
                'danh_muc' => (string)($doc['danh_muc_day_du'] ?? $doc['loai_san_pham'] ?? 'Mỹ phẩm'),
                'thuong_hieu' => (string)($doc['thuong_hieu'] ?? 'SkinSyntax'),
                'hinh_anh' => $img,
                'regular_price' => $regPrice,
                'flash_price' => $flashPrice,
                'phan_tram_giam' => $pct,
            ];
        }

        $this->renderAdmin('flash_sale_form', [
            'pageTitle' => 'Chỉnh sửa chiến dịch: ' . $campaign['ten_campaign'],
            'editing' => $campaign,
            'items' => $enrichedItems,
            'now' => $now,
        ]);
    }

    public function adminFlashSaleSave(): void {
        $this->requireRole(['admin']);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=admin_flash_sales');
        }

        $campaignId = isset($_POST['ma_campaign']) && is_numeric($_POST['ma_campaign']) && (int)$_POST['ma_campaign'] > 0
            ? (int)$_POST['ma_campaign']
            : null;

        $name = trim((string)($_POST['ten_campaign'] ?? ''));
        $description = trim((string)($_POST['mo_ta'] ?? ''));
        $startAt = trim((string)($_POST['start_at'] ?? ''));
        $endAt = trim((string)($_POST['end_at'] ?? ''));
        $isActive = isset($_POST['is_active']);

        $rawItems = is_array($_POST['items'] ?? null) ? $_POST['items'] : [];
        $items = [];
        foreach ($rawItems as $it) {
            if (!is_array($it)) continue;
            $pid = trim((string)($it['ma_san_pham'] ?? $it['product_id'] ?? ''));
            if ($pid === '') continue;

            $rawPrice = (string)($it['flash_price'] ?? $it['gia_flash'] ?? '0');
            $cleanPrice = (int)preg_replace('/[^\d]/', '', $rawPrice);

            $items[] = [
                'ma_san_pham' => $pid,
                'flash_price' => $cleanPrice,
            ];
        }

        $payload = [
            'ten_campaign' => $name,
            'mo_ta' => $description,
            'start_at' => $startAt,
            'end_at' => $endAt,
            'is_active' => $isActive,
            'items' => $items,
        ];

        $savedId = $this->flashSaleModel->saveCampaign($payload, $campaignId);
        if ($savedId) {
            set_flash('success', $campaignId ? 'Cập nhật chiến dịch Flash Sale thành công.' : 'Tạo mới chiến dịch Flash Sale thành công.');
            redirect(BASE_URL . '/index.php?r=admin_flash_sales');
        } else {
            $err = $this->flashSaleModel->getLastErrorMessage() ?: 'Lỗi lưu chiến dịch Flash Sale.';
            set_flash('error', $err);
            if ($campaignId) {
                redirect(BASE_URL . '/index.php?r=admin_flash_sale_edit&id=' . $campaignId);
            } else {
                redirect(BASE_URL . '/index.php?r=admin_flash_sale_create');
            }
        }
    }

    public function adminFlashSaleToggle(): void {
        $this->requireRole(['admin']);
        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0) {
            set_flash('error', 'Mã chiến dịch không hợp lệ.');
            redirect(BASE_URL . '/index.php?r=admin_flash_sales');
        }

        $newState = $this->flashSaleModel->toggleCampaign($id);
        if ($newState === null) {
            $toggleErr = (string)($this->flashSaleModel->getLastErrorMessage() ?? '');
            set_flash('error', $toggleErr !== '' ? $toggleErr : 'Không tìm thấy chiến dịch để thay đổi trạng thái.');
        } else {
            $msg = $newState ? 'Đã bật kích hoạt chiến dịch Flash Sale.' : 'Đã tắt chiến dịch Flash Sale thành công.';
            set_flash('success', $msg);
        }
        redirect(BASE_URL . '/index.php?r=admin_flash_sales');
    }

    public function adminFlashSaleDelete(): void {
        $this->requireRole(['admin']);
        $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0) {
            set_flash('error', 'Mã chiến dịch không hợp lệ.');
            redirect(BASE_URL . '/index.php?r=admin_flash_sales');
        }

        $now = time();
        $check = $this->flashSaleModel->canDeleteCampaign($id, $now);
        if (!$check['can_delete']) {
            set_flash('error', $check['reason']);
            redirect(BASE_URL . '/index.php?r=admin_flash_sales');
        }

        $ok = $this->flashSaleModel->deleteCampaign($id);
        if ($ok) {
            set_flash('success', 'Đã xóa chiến dịch Flash Sale #' . $id . ' thành công.');
        } else {
            set_flash('error', 'Không thể xóa chiến dịch: ' . ($this->flashSaleModel->getLastErrorMessage() ?: 'Lỗi hệ thống.'));
        }
        redirect(BASE_URL . '/index.php?r=admin_flash_sales');
    }

    public function adminFlashSaleDetail(): void {
        $this->requireRole(['admin']);
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            set_flash('error', 'Mã chiến dịch không hợp lệ.');
            redirect(BASE_URL . '/index.php?r=admin_flash_sales');
        }

        $now = time();
        $campaign = $this->flashSaleModel->getCampaignById($id, $now);
        if (!$campaign) {
            set_flash('error', 'Không tìm thấy chiến dịch Flash Sale.');
            redirect(BASE_URL . '/index.php?r=admin_flash_sales');
        }

        // Enrich items with catalog info
        $enrichedItems = [];
        foreach ($campaign['items'] as $it) {
            $pid = (string)$it['ma_san_pham'];
            $doc = $this->flashSaleModel->findProductInCatalog($pid);
            $regPrice = (int)($doc['gia_ban'] ?? $it['regular_price'] ?? 0);
            if ($regPrice <= 0 && !empty($doc['gia_thi_truong'])) {
                $regPrice = (int)$doc['gia_thi_truong'];
            }
            $img = (string)($doc['link_hinh_anh'] ?? $doc['hinh_anh'] ?? '');
            if (function_exists('resolve_image_url')) {
                $img = resolve_image_url($img);
            }

            $flashPrice = (int)$it['flash_price'];
            $pct = $regPrice > 0 ? (int)round((($regPrice - $flashPrice) / $regPrice) * 100) : 0;

            $enrichedItems[] = [
                'ma_san_pham' => $pid,
                'ten_san_pham' => (string)($doc['ten_san_pham'] ?? ('Sản phẩm #' . $pid)),
                'danh_muc' => (string)($doc['danh_muc_day_du'] ?? $doc['loai_san_pham'] ?? 'Mỹ phẩm'),
                'thuong_hieu' => (string)($doc['thuong_hieu'] ?? 'SkinSyntax'),
                'hinh_anh' => $img,
                'regular_price' => $regPrice,
                'flash_price' => $flashPrice,
                'phan_tram_giam' => $pct,
                'savings_amount' => max(0, $regPrice - $flashPrice),
            ];
        }

        $this->renderAdmin('flash_sale_detail', [
            'pageTitle' => 'Chi tiết chiến dịch: ' . $campaign['ten_campaign'],
            'campaign' => $campaign,
            'items' => $enrichedItems,
            'now' => $now,
        ]);
    }

    public function apiAdminFlashSaleSearchProducts(): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');

        if (!is_logged_in() || current_role() !== 'admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Không có quyền truy cập chức năng này.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $q = trim((string)($_GET['q'] ?? ''));
        $limit = max(1, min(50, (int)($_GET['limit'] ?? 25)));

        $items = $this->flashSaleModel->searchProductsForSelector($q, $limit);

        echo json_encode([
            'ok' => true,
            'items' => $items,
            'total' => count($items)
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function adminContentArticles(): void {
        $this->requireRole(['admin','nhanvien']);
        $model = new ContentArticle($this->pdo);
        $article=isset($_GET['id'])?$model->find((string)$_GET['id']):null;
        $this->renderAdmin('content_articles', ['pageTitle'=>'Cẩm nang Skincare', 'result'=>$model->list($_GET, max(1,(int)($_GET['page']??1))), 'article'=>$article, 'categories'=>(new ContentCategory($this->pdo))->all(), 'revisions'=>$article?(new ContentRevision($this->pdo))->list((string)$article['_id']):[], 'csrf'=>ProductReviewCsrf::token()]);
    }

    private function cmsRole(): string {
        $user=current_user()??[];$declared=strtolower(trim((string)($user['cms_role']??$user['content_role']??'')));
        if(current_role()==='admin'||$declared==='admin')return'admin';
        if(in_array($declared,['editor','writer'],true))return$declared;
        return current_role()==='nhanvien'?'writer':'';
    }

    public function adminContentArticleSave(): void {
        $user=$this->requireRole(['admin','nhanvien']);
        if (!ProductReviewCsrf::valid($_POST['cms_csrf']??null)) $this->denyAccess();
        $id=trim((string)($_POST['id']??''));$related=array_values(array_filter(array_map('trim',preg_split('/[,\s]+/',(string)($_POST['related_product_ids']??''))?:[])));$data=['title'=>trim((string)($_POST['title']??'')),'slug'=>trim((string)($_POST['slug']??'')),'excerpt'=>trim((string)($_POST['excerpt']??'')),'body_html'=>(string)($_POST['body_html']??''),'category_slug'=>trim((string)($_POST['category_slug']??'')),'related_product_ids'=>$related,'status'=>'draft','author'=>['user_id'=>(string)($user['id']??$user['email']??'')],'seo'=>['title'=>trim((string)($_POST['seo_title']??'')),'description'=>trim((string)($_POST['seo_description']??''))]];
        $model=new ContentArticle($this->pdo);$old=$id!==''?$model->find($id):null;if($id!==''&&!ContentCmsDomain::canEdit((string)($old['author']['user_id']??''),(string)($user['id']??$user['email']??''),$this->cmsRole(),(string)($old['status']??'')))$this->denyAccess();
        $uploadRoot=function_exists('ss_env')?ss_env('CONTENT_UPLOAD_DIR',dirname(__DIR__,2).'/public/uploads/content'):dirname(__DIR__,2).'/public/uploads/content';$uploaded=null;if(!empty($_FILES['cover_media']['name'])){$uploaded=ContentUpload::store($_FILES['cover_media'],$uploadRoot);if(empty($uploaded['ok'])){$this->denyAccess();} $data['cover_media']=['storage_key'=>$uploaded['name'],'mime'=>$uploaded['mime'],'bytes'=>$uploaded['bytes'],'width'=>$uploaded['width'],'height'=>$uploaded['height']];}
        $result=$model->save($data,$id?:null);if($result['ok']){(new ContentRevision($this->pdo))->append((string)$result['id'],(string)($user['id']??$user['email']??''),'save',(array)($result['document']??$data),(string)($old['status']??''),'draft');}elseif($uploaded&&isset($uploaded['name'])){ContentUpload::remove($uploadRoot,$uploaded['name']);}
        set_flash($result['ok']?'success':'error',$result['ok']?'Đã lưu bản nháp.':'Không thể lưu bài viết.');
        redirect(BASE_URL.'/index.php?r=admin_content_articles');
    }

    public function adminContentArticleTransition(): void {
        $this->requireRole(['admin','nhanvien']);
        if (!ProductReviewCsrf::valid($_POST['cms_csrf']??null)) $this->denyAccess();
        $role=$this->cmsRole();$to=trim((string)($_POST['status']??''));$id=(string)($_POST['id']??'');$model=new ContentArticle($this->pdo);$old=$model->find($id);if($role==='writer'&&$old&&!ContentCmsDomain::canEdit((string)($old['author']['user_id']??''),(string)(current_user()['id']??current_user()['email']??''),$role,(string)($old['status']??'')))$this->denyAccess();$ok=$old&&$model->transition($id,$to,$role);if($ok)(new ContentRevision($this->pdo))->append($id,(string)(current_user()['id']??current_user()['email']??''),'transition',(array)$old,(string)($old['status']??''),$to);
        set_flash($ok?'success':'error',$ok?'Đã cập nhật trạng thái.':'Không đủ quyền hoặc trạng thái không hợp lệ.');
        redirect(BASE_URL.'/index.php?r=admin_content_articles');
    }

    public function adminContentArticlePublish(): void { $_POST['status']='published'; $this->adminContentArticleTransition(); }
    public function adminContentArticleArchive(): void { $_POST['status']='archived'; $this->adminContentArticleTransition(); }
    public function adminContentArticleRestoreDraft(): void { $_POST['status']='draft'; $this->adminContentArticleTransition(); }

    public function adminContentCategorySave(): void {$this->requireRole(['admin']);if(!ProductReviewCsrf::valid($_POST['cms_csrf']??null))$this->denyAccess();$ok=(new ContentCategory($this->pdo))->save($_POST);set_flash($ok?'success':'error',$ok?'Đã lưu chuyên mục.':'Dữ liệu chuyên mục không hợp lệ.');redirect(BASE_URL.'/index.php?r=admin_content_articles');}

    public function adminContentArticlePreview(): void {$user=$this->requireRole(['admin','nhanvien']);$id=(string)($_GET['id']??'');$article=(new ContentArticle($this->pdo))->find($id);$role=$this->cmsRole();if(!$article||($role==='writer'&&!ContentCmsDomain::canEdit((string)($article['author']['user_id']??''),(string)($user['id']??$user['email']??''),$role,(string)($article['status']??'')))){$this->denyAccess();} $article['body_html']=ContentCmsDomain::sanitizeHtml((string)($article['body_html']??''));$this->renderSite('skincare_article',['article'=>$article,'pageTitle'=>'Preview: '.($article['title']??''),'seoDescription'=>$article['excerpt']??'']);}

    public function adminContentArticleUpload(): void {$this->requireRole(['admin','nhanvien']);if(!ProductReviewCsrf::valid($_POST['cms_csrf']??null))$this->denyAccess();$root=function_exists('ss_env')?ss_env('CONTENT_UPLOAD_DIR',dirname(__DIR__,2).'/public/uploads/content'):dirname(__DIR__,2).'/public/uploads/content';$result=ContentUpload::store($_FILES['cover_media']??[],$root);$this->respondJson($result,$result['ok']?200:422);}
}
