<?php
// backend/app/controllers/TaiKhoanController.php

require_once __DIR__ . '/../models/TaiKhoan.php';
require_once __DIR__ . '/../models/NguoiDung.php';
require_once __DIR__ . '/../models/SanPham.php';
require_once __DIR__ . '/../models/QuanTri.php';
require_once __DIR__ . '/../models/HoaDon.php';
require_once __DIR__ . '/../models/DanhGia.php';
require_once __DIR__ . '/../services/ProductEventTracker.php';
require_once __DIR__ . '/../services/OrderTabs.php';
require_once __DIR__ . '/../services/TierVoucher.php';
require_once __DIR__ . '/../services/SkinConsultationSession.php';
require_once __DIR__ . '/../services/SurveyService.php';
require_once __DIR__ . '/../models/RewardLedger.php';
require_once __DIR__ . '/../services/ProductReviewCsrf.php';
require_once __DIR__ . '/../services/ProductReviewInvitations.php';
require_once __DIR__ . '/../services/AuthThrottle.php';
require_once __DIR__ . '/../services/PhoneVerificationService.php';
require_once __DIR__ . '/../models/CustomerAftercare.php';
require_once __DIR__ . '/../services/StaffAccount.php';

class TaiKhoanController {
    private  $pdo;
    private TaiKhoan $model;
    private SanPham $sanPhamModel;
    private QuanTri $reviewModel;
    private HoaDon $hoaDonModel;

    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->model = new TaiKhoan($pdo);
        $this->sanPhamModel = new SanPham($pdo);
        $this->reviewModel = new QuanTri($pdo);
        $this->hoaDonModel = new HoaDon($pdo);
    }

    private function requireLogin(): array {
        if (!is_logged_in()) {
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                $this->json(['ok' => false, 'message' => 'Vui lòng đăng nhập để thực hiện thao tác này.'], 401);
            }
            set_flash('error', 'Vui lòng đăng nhập để truy cập trang tài khoản.');
            redirect(BASE_URL . '/index.php?r=dangnhap');
        }

        return current_user() ?? [];
    }

    /** Request do live-filter.js gửi (gõ tìm kiếm): chỉ cần vùng kết quả, không cần layout. */
    private function isLiveFilterRequest(): bool {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'live-filter';
    }

    private function render(string $view, array $data = []): void {
        extract($data);
        $viewDir = defined('VIEW_DIR') ? VIEW_DIR : __DIR__ . '/../views';
        if ($this->isLiveFilterRequest()) {
            // live-filter.js chỉ lấy các vùng có id từ response; bỏ header/footer/menu để trả lời nhanh.
            header('Vary: X-Requested-With');
            header('Cache-Control: no-store');
            require $viewDir . '/' . $view . '.php';
            return;
        }
        $menuCats = $this->sanPhamModel->menuTree();
        require $viewDir . '/layouts/header.php';
        require $viewDir . '/' . $view . '.php';
        require $viewDir . '/layouts/footer.php';
    }

    private function renderAdmin(string $view, array $data = []): void {
        try {
            $data['notificationCenter'] = $data['notificationCenter'] ?? $this->reviewModel->getNotificationCenterData();
        } catch (Throwable $error) {
            $data['notificationCenter'] = [];
        }
        extract($data);
        $viewDir = defined('VIEW_DIR') ? VIEW_DIR : __DIR__ . '/../views';
        require $viewDir . '/admin/layouts/header.php';
        require $viewDir . '/admin/' . $view . '.php';
        require $viewDir . '/admin/layouts/footer.php';
    }

    private function json(array $payload, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function accountSecurityToken(): string {
        $token = $_SESSION['account_security_csrf'] ?? '';
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['account_security_csrf'] = $token;
        }
        return $token;
    }

    private function validAccountSecurityPost(): bool {
        $submitted = $_POST['security_token'] ?? '';
        $expected = $_SESSION['account_security_csrf'] ?? '';
        return is_string($submitted) && is_string($expected) && $expected !== '' && hash_equals($expected, $submitted);
    }

    private function hasRecommendationConsent(array $khachHang, array $account = []): bool {
        // Recommendation may use profile, behavior, cart, and order history only
        // when the user has consented. Missing consent falls back to guest mode.
        return !empty($khachHang['recommendation_consent'])
            || !empty($khachHang['privacy_consent'])
            || !empty($account['recommendation_consent'])
            || !empty($account['privacy_consent']);
    }

    private function fetchProfileRecommendationsFromAi(int $customerId): array {
        $base = defined('AI_PROFILE_RECOMMENDATION_ENDPOINT_BASE') ? trim((string)AI_PROFILE_RECOMMENDATION_ENDPOINT_BASE) : '';
        if ($base === '') {
            return ['ok' => false, 'message' => 'AI profile recommendation endpoint is not configured.'];
        }

        $url = rtrim($base, '/') . '/' . rawurlencode((string)$customerId) . '?limit=8';
        $timeout = defined('AI_PROFILE_RECOMMENDATION_TIMEOUT') ? (int)AI_PROFILE_RECOMMENDATION_TIMEOUT : 20;

        if (!function_exists('curl_init')) {
            return ['ok' => false, 'message' => 'cURL is not available.'];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false || $status < 200 || $status >= 300) {
            return ['ok' => false, 'message' => $error ?: 'AI profile recommendation request failed.'];
        }

        $decoded = json_decode((string)$body, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'message' => 'AI profile recommendation response is invalid.'];
        }

        return $decoded;
    }

    public function apiProfileRecommendations(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            $this->json(['ok' => false, 'message' => 'Method not allowed'], 405);
        }

        $user = $this->requireLogin();
        $email = trim((string)($user['email'] ?? ''));
        $account = $email !== '' ? ($this->model->getAccountOverviewByEmail($email) ?? []) : [];
        $khachHang = $email !== '' ? ($this->model->getKhachHangByEmail($email) ?? []) : [];
        $customerId = (int)($khachHang['ma_kh'] ?? 0);

        if ($customerId > 0 && $this->hasRecommendationConsent($khachHang, $account)) {
            $ai = $this->fetchProfileRecommendationsFromAi($customerId);
            $products = $ai['products'] ?? [];
            if (is_array($products) && !empty($products)) {
                foreach ($products as &$item) {
                    $item['image_url'] = resolve_image_url(product_image_source($item));
                }
                unset($item);

                $this->json([
                    'ok' => true,
                    'source' => (string)($ai['retrieval_mode'] ?? 'llamaindex_hybrid_rerank'),
                    'consent' => 'granted',
                    'summary' => (string)($ai['summary'] ?? ''),
                    'products' => array_values($products),
                ]);
            }
        }

        // Guest-safe fallback: no profile, no orders, no behavior are sent or used.
        $fallback = $this->sanPhamModel->getTopTrending(8, true);
        foreach ($fallback as &$item) {
            $item['id'] = (string)($item['id'] ?? $item['ma_san_pham'] ?? '');
            $item['image_url'] = resolve_image_url(product_image_source($item));
            $item['score'] = 0;
            $item['reasons'] = ['Guest recommendation: sản phẩm phổ biến trong MongoDB.'];
        }
        unset($item);

        $this->json([
            'ok' => true,
            'source' => 'mongo_guest_fallback',
            'consent' => 'missing',
            'summary' => 'Tự động',
            'products' => $fallback,
        ]);
    }

    private function isOrderEligibleForReview(?string $status): bool {
        $normalized = strtolower(trim((string)($status ?? '')));
        return in_array($normalized, ['hoan thanh', 'hoàn thành', 'da giao', 'đã giao'], true);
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

    private function buildSessionCartItems(): array {
        $cart = $_SESSION['gio_hang'] ?? [];
        if (empty($cart) || !is_array($cart)) {
            return [];
        }

        $items = [];
        foreach ($cart as $productId => $qty) {
            $productId = trim((string)$productId);
            if ($productId === '') {
                continue;
            }

            $product = $this->sanPhamModel->findById($productId);
            if (!$product || !is_array($product)) {
                continue;
            }

            $items[] = [
                'ma_san_pham' => (string)($product['ma_san_pham'] ?? $productId),
                'ten_san_pham' => (string)($product['ten_san_pham'] ?? ''),
                'gia_ban' => (int)($product['gia_ban'] ?? 0),
                'link_hinh_anh' => (string)($product['link_hinh_anh'] ?? $product['hinh_anh'] ?? ''),
                'so_luong' => max(1, (int)$qty),
            ];
        }

        return $items;
    }

    private function handleReorder(int $maKh, int $orderId, string $selectedProduct, string $ordersUrl): void {
        if ($maKh <= 0 || $orderId <= 0 || !$this->validAccountSecurityPost()) {
            set_flash('reorder_error', 'Không thể thêm sản phẩm. Hãy tải lại lịch sử đơn hàng rồi thử lại.');
            redirect($ordersUrl);
        }

        $targetOrder = null;
        foreach ($this->model->getOrderHistory($maKh) as $order) {
            if ((int)($order['ma_hoa_don'] ?? 0) === $orderId) {
                $targetOrder = $order;
                break;
            }
        }

        if (!$targetOrder) {
            set_flash('reorder_error', 'Không thể thêm sản phẩm từ đơn hàng này.');
            redirect($ordersUrl);
        }

        $added = 0;
        $skipped = 0;
        $_SESSION['gio_hang'] = is_array($_SESSION['gio_hang'] ?? null) ? $_SESSION['gio_hang'] : [];

        foreach (($targetOrder['items'] ?? []) as $item) {
            $productId = trim((string)($item['ma_san_pham'] ?? ''));
            if ($selectedProduct !== '' && $productId !== $selectedProduct) continue;
            $oldQty = $selectedProduct !== '' ? 1 : max(1, (int)($item['so_luong'] ?? 1));
            if ($productId === '') {
                $skipped++;
                continue;
            }

            $product = $this->sanPhamModel->findById($productId, true);
            if (!$product || !$this->sanPhamModel->isProductAvailable($product)) {
                $skipped++;
                continue;
            }

            $stock = $this->sanPhamModel->getProductStock((array)$product);
            $stock = $stock === null ? 300 : max(0, (int)$stock);
            $cartKey = (string)($product['ma_san_pham'] ?? $productId);
            $currentQty = max(0, (int)($_SESSION['gio_hang'][$cartKey] ?? 0));
            $canAdd = max(0, $stock - $currentQty);
            $qtyToAdd = min($oldQty, $canAdd);

            if ($qtyToAdd <= 0) {
                $skipped++;
                continue;
            }

            $_SESSION['gio_hang'][$cartKey] = $currentQty + $qtyToAdd;
            ProductEventTracker::record($this->pdo, 'add_to_cart', $cartKey);
            $added += $qtyToAdd;
            if ($qtyToAdd < $oldQty) {
                $skipped++;
            }
            if ($selectedProduct !== '') break;
        }

        if ($added <= 0) {
            set_flash('reorder_error', 'Không thêm được sản phẩm đã chọn. Sản phẩm có thể đã hết hàng hoặc giỏ đã đạt giới hạn tồn kho.');
            redirect($ordersUrl);
        }

        $message = 'Đã thêm ' . $added . ' sản phẩm vào giỏ hàng.';
        if ($skipped > 0) $message .= ' Một số món không còn đủ số lượng để thêm.';
        set_flash('reorder_success', $message);
        redirect($ordersUrl);
    }

    public function hoso(): void {
        $user = $this->requireLogin();
        if (in_array(current_role(), ['admin', 'nhanvien'], true)) {
            header('Cache-Control: private, no-store');
            header('X-SS-No-Store-Page: 1');
            $staffAccount = (new StaffAccount($this->pdo))->current($user);
            if (!$staffAccount) {
                http_response_code(403);
                echo 'Tài khoản không khả dụng. Vui lòng liên hệ quản lý.';
                return;
            }
            $_SESSION['staff_password_csrf'] ??= bin2hex(random_bytes(24));
            $this->render('staff_account', ['staffAccount' => $staffAccount, 'sitePreviewCacheable' => false]);
            return;
        }
        $pendingReviewTab = ($_GET['tab'] ?? '') === 'review-pending';
        $showCustomerAftercare = current_role() === 'khach_hang';
        $aftercareTab = $showCustomerAftercare && ($_GET['tab'] ?? '') === 'aftercare';
        if ($aftercareTab) {
            header('Cache-Control: private, no-store');
            header('X-SS-No-Store-Page: 1');
        }
        if (!$pendingReviewTab && !$aftercareTab) {
            $this->hoaDonModel->cancelExpiredQrOrders(24);
            $this->hoaDonModel->cancelExpiredVnpayOrders(15);
            try {
                require_once __DIR__ . '/../services/LiveOffer.php';
                LiveOffer::mascotStore($this->pdo)->cancelExpiredLiveTransfers(null, time());
            } catch (Throwable $e) {
                error_log('Mascot live expiry skipped: ' . get_class($e));
            }
        }
        $nguoiDungId = (int)($user['id'] ?? 0);
        $email = trim((string)($user['email'] ?? ''));

        $account = null;
        if ($nguoiDungId > 0) {
            $account = $this->model->getAccountOverview($nguoiDungId);
        }

        if (!$account && $email !== '') {
            $account = $this->model->getAccountOverviewByEmail($email);
        }

        if (!$account) {
            set_flash('error', 'Không tìm thấy thông tin tài khoản.');
            redirect(BASE_URL . '/index.php?r=home');
        }

        // Đồng bộ session để các request sau dùng đúng id/email mới nhất.
        // Tài khoản chỉ có _id Mongo (không có id số) giữ nguyên id session, tránh đổi sub của Syna.
        if ((int)($account['id'] ?? 0) > 0) {
            $_SESSION['user']['id'] = (int)$account['id'];
        }
        $_SESSION['user']['email'] = (string)($account['email'] ?? ($user['email'] ?? ''));
        $_SESSION['user']['ho_ten'] = (string)($account['ho_ten'] ?? ($user['ho_ten'] ?? ''));

        $khachHang = $this->model->getKhachHangByEmail((string)$account['email']);
        $socialLinks = (new NguoiDung($this->pdo))->socialProvidersForCustomer($account['_id'] ?? $account['id'] ?? null);
        $phoneOtpConfigured = (new PhoneVerificationService())->isConfigured();
        $reviewPending = null;
        $reviewHistory = $customerReviews = [];
        $invitePreference = true;
        $noticeCount = 0;
        $reviewInvitationsEnabled = ProductReviewInvitations::enabled();
        if ($pendingReviewTab) {
            $customerId = (int)($khachHang['ma_kh'] ?? 0);
            $invitations = new ProductReviewInvitations($this->pdo);
            $identity = ['email'=>new \MongoDB\BSON\Regex('^'.preg_quote(trim((string)$account['email']),'/').'$','i')];
            if (!$customerId || $this->pdo->khach_hang->countDocuments($identity) !== 1 || $this->pdo->nguoidung->countDocuments($identity) !== 1 ||
                $this->pdo->nhan_vien->findOne($identity,['projection'=>['_id'=>1]])) {
                if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') { http_response_code(403); return; }
                $customerId = 0;
            }
            $delivery = new ReviewInvitationDelivery($this->pdo);
            if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['review_action'])) {
                if (!$reviewInvitationsEnabled || !$customerId || !ProductReviewCsrf::valid($_POST['review_csrf'] ?? null)) {
                    http_response_code(403); return;
                }
                $action = $_POST['review_action'];
                if ($action === 'preference' && in_array($_POST['enabled'] ?? null,['1','0'],true)) {
                    $delivery->setPreference($customerId,$_POST['enabled'] === '1');
                } elseif (in_array($action,['dismiss','display'],true)) {
                    $key = (new DanhGia($this->pdo))->reviewPurchaseKey((string)($_POST['order_id'] ?? ''),(string)($_POST['order_item_id'] ?? ''));
                    $ok = $delivery->action($customerId,$key,(string)($_POST['product_id'] ?? ''),$action);
                    if (!$ok) { http_response_code(409); return; }
                    if ($action === 'display') { http_response_code(204); return; }
                } else { http_response_code(400); return; }
                redirect(BASE_URL . '/index.php?r=hoso&tab=review-pending#tab-review-pending');
            }
            if ($customerId > 0) {
                $invitePreference = $delivery->preference($customerId);
                if ($reviewInvitationsEnabled && $invitePreference) {
                    $latest = $this->pdo->review_invitation_events->findOne(['customer_id'=>$customerId],['sort'=>['published_at'=>-1]]);
                    if ($latest && $delivery->activeBatch((string)$latest['batch_id'])) {
                        $noticeCount = $this->pdo->review_invitations->countDocuments(['batch_id'=>$latest['batch_id'],'customer_id'=>$customerId,
                            'account_seen_at'=>null,'dismissed_at'=>null,'reviewed_at'=>null,
                            '$or'=>[['account_sent_at'=>$latest['published_at']],['reminded_at'=>$latest['published_at']]]]);
                    }
                }
                $reviewHistory = $this->pdo->review_invitations->find(['customer_id'=>$customerId],['sort'=>['created_at'=>-1]])->toArray();
                $customerReviews = $this->pdo->danh_gia_san_pham->find(['ma_khach_hang'=>$customerId,'review_source'=>'customer_order'],
                    ['sort'=>['ngay_danh_gia'=>-1],'projection'=>['tieu_de'=>1,'so_sao'=>1,'ma_san_pham'=>1]])->toArray();
            }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['open_review_invitation'])) {
                $this->openReviewInvitation($invitations, $customerId);
            }
            try {
                $reviewPending = OrderTabs::paginate($invitations->pendingItems($customerId), (int)($_GET['review_pending_page'] ?? 1), 12);
            } catch (Throwable $error) {
                error_log('Account pending reviews unavailable: ' . get_class($error));
            }
        }
        $orders = [];
        $cartItems = [];
        $orderTab = OrderTabs::normalizeTab($_GET['don'] ?? 'all');
        $orderQuery = mb_substr(trim((string)($_GET['q_don'] ?? '')), 0, 80);
        $orderCounts = OrderTabs::counts([]);
        $orderPage = ['page' => 1, 'pages' => 1, 'matched' => 0];
        $reviewSentCount = 0;
        $completedOrderCount = 0;
        $completedOrderSpend = 0;
        $xuBalance = 0;
        $tierVouchers = [];
        $tierEarnedAt = [];
        $tierVoucherNow = time();
        $claimTier = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? ($_POST['claim_tier_voucher'] ?? null) : null;

        if ($khachHang && !empty($khachHang['ma_kh'])) {
            $maKh = (int)$khachHang['ma_kh'];
            if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['reorder'])) {
                $params = ['r' => 'hoso', 'tab' => 'orders', 'don' => $orderTab];
                if ($orderQuery !== '') $params['q_don'] = $orderQuery;
                $page = max(1, (int)($_GET['trang_don'] ?? 1));
                if ($page > 1) $params['trang_don'] = $page;
                $this->handleReorder($maKh, (int)$_POST['reorder'], trim((string)($_POST['reorder_product'] ?? '')),
                    BASE_URL . '/index.php?' . http_build_query($params) . '#tab-orders');
            }
            $orders = $this->model->getOrderHistory($maKh);
            if (current_role() === 'khach_hang' && !$this->isLiveFilterRequest()) {
                $tierEarnedAt = TierVoucher::earnedAt($orders, $tierVoucherNow);
                $tierService = new TierVoucher($this->pdo);
                try {
                    if ($claimTier !== null) {
                        $saved = is_string($claimTier) && $this->validAccountSecurityPost()
                            && $tierService->claim($maKh, $claimTier, $tierEarnedAt, $tierVoucherNow);
                        set_flash($saved ? 'success' : 'error', $saved
                            ? 'Voucher đã có trong Ví Voucher.' : 'Chưa thể lưu voucher. Hãy kiểm tra điều kiện và hạn lưu.');
                    } else {
                        $tierVouchers = $tierService->wallet($maKh, $tierVoucherNow);
                    }
                } catch (Throwable $error) {
                    error_log('Membership voucher unavailable: ' . get_class($error));
                    if ($claimTier !== null) set_flash('error', 'Chưa lưu được voucher. Vui lòng thử lại.');
                }
                if ($claimTier !== null) redirect(BASE_URL . '/index.php?r=hoso#tab-vouchers');
            }
            foreach ($orders as $order) {
                if (OrderTabs::tabOf($order) !== 'hoan_thanh') continue;
                $completedOrderCount++;
                $completedOrderSpend += max(0, (int)($order['tong_tien'] ?? 0));
            }
            // Đếm theo tab trên toàn bộ đơn, rồi chỉ làm giàu dữ liệu (ảnh, quyền đánh giá) cho 10 đơn của trang đang xem.
            $orderCounts = OrderTabs::counts($orders);
            $matchedOrders = OrderTabs::filter($orders, $orderTab, $orderQuery);
            $paged = OrderTabs::paginate($matchedOrders, (int)($_GET['trang_don'] ?? 1), 10);
            $orders = $paged['items'];
            $orderPage = ['page' => $paged['page'], 'pages' => $paged['pages'], 'matched' => count($matchedOrders)];
            if (!$this->isLiveFilterRequest()) {  // tổng quan/giỏ hàng không nằm trong vùng live search cập nhật
                // Tổng quan cần số đánh giá của mọi đơn, không chỉ trang đang xem.
                $reviewSentCount = (int)$this->pdo->danh_gia_san_pham->countDocuments(['ma_khach_hang' => $maKh]);
                try {
                    $xuBalance = (new RewardLedger($this->pdo, false))->sumXu($maKh);
                } catch (Throwable $error) {
                    error_log('Account xu balance failed: ' . get_class($error));
                }
                $cartItems = $this->buildSessionCartItems();
                if (empty($cartItems)) {
                    $cartItems = $this->model->getCartItems($maKh);
                }
            }

            // Quyền đánh giá theo từng dòng đơn, tính một lượt cho cả trang (canUserReviewProductsBatch, cùng kết quả với
            // canUserReviewProduct gọi từng dòng). Map tổng hợp cũ chỉ được tra bằng mã rỗng nên luôn trả mặc định; đã bỏ.
            $reviewRequests = [];
            foreach ($orders as $orderIndex => $order) {
                foreach (($order['items'] ?? []) as $itemIndex => $item) {
                    $reviewRequests["$orderIndex:$itemIndex"] = [
                        'product_id' => trim((string)($item['ma_san_pham'] ?? '')),
                        'order_id' => (string)($order['ma_hoa_don'] ?? ''),
                        'order_item_id' => trim((string)($item['ma_chi_tiet_hoa_don'] ?? $item['id_chi_tiet_hoa_don'] ?? $item['idChiTietHoaDon'] ?? $item['order_item_id'] ?? $item['id'] ?? '')),
                    ];
                }
            }
            $reviewEligibility = (new DanhGia($this->pdo))->canUserReviewProductsBatch($maKh, $reviewRequests);
            foreach ($orders as $orderIndex => &$order) {
                $order['trang_thai_normalized'] = OrderTabs::orderStatus($order);
                $order['order_tab'] = OrderTabs::tabOf($order);
                $order['order_actions'] = OrderTabs::actions($order);
                $order['payment_state'] = OrderTabs::paymentState($order);
                if (!is_array($order['items'] ?? null)) continue;
                foreach ($order['items'] as $itemIndex => &$item) {
                    $productId = trim((string)($item['ma_san_pham'] ?? ''));
                    $eligibility = $reviewEligibility["$orderIndex:$itemIndex"] ?? ['has_purchased' => false, 'has_reviewed' => false];
                    $item['detail_url'] = 'index.php?r=chitiet&id=' . rawurlencode($productId) . '&tab=danh-gia';
                    $item['has_purchased'] = !empty($eligibility['has_purchased']);
                    $item['has_reviewed'] = !empty($eligibility['has_reviewed']);
                    $item['review_order_id'] = (string)($eligibility['order_id'] ?? '');
                    $item['review_order_item_id'] = (string)($eligibility['order_item_id'] ?? '');

                    $rawImage = trim((string)($item['link_hinh_anh'] ?? ''));
                    if ($rawImage === '' && $productId !== '') {
                        $product = $this->sanPhamModel->findById($productId);
                        if ($product && is_array($product)) {
                            $rawImage = (string)($product['link_hinh_anh'] ?? $product['hinh_anh'] ?? '');
                        }
                    }

                    $item['image_url'] = resolve_image_url($rawImage);
                }
                unset($item);
            }
            unset($order);
        }

        // Live search chỉ cập nhật vùng đơn hàng; hồ sơ da/giỏ hàng không hiển thị lại nên không cần tải.
        $liveOnlyOrders = $this->isLiveFilterRequest();
        $aftercareCount = null;
        $aftercarePage = null;
        $orderAftercare = [];
        $aftercareCustomer = (int)($khachHang['ma_kh'] ?? 0);
        if ($showCustomerAftercare && $aftercareCustomer > 0) {
            $customerAftercare = new CustomerAftercare($this->pdo);
            try {
                $orderIds = array_map(static fn($order) => (int)$order['ma_hoa_don'], $orders);
                $orderAftercare = $customerAftercare->latestForOrders($aftercareCustomer, $orderIds);
                if (!$liveOnlyOrders) $aftercareCount = $customerAftercare->activeCount($aftercareCustomer);
                if ($aftercareTab) $aftercarePage = $customerAftercare->page($aftercareCustomer, $_GET);
            } catch (Throwable $error) {
                error_log('Customer aftercare unavailable: ' . get_class($error));
            }
        }
        // Khu vực tài khoản chỉ quản lý hồ sơ chính của chính khách hàng.
        $skinProfiles = [];
        $skinProfile = $liveOnlyOrders ? null : $this->model->getSkinProfileByEmail((string)$account['email']);
        $selectedSkinProfileId = trim((string)($skinProfile['profile_id'] ?? ''));
        $latestQuickSkinUpdate = $liveOnlyOrders ? null : $this->model->getLatestQuickSkinProfileUpdate((string)$account['email'], $selectedSkinProfileId);
        $quickSkinHistory = $liveOnlyOrders ? [] : $this->model->getQuickSkinProfileHistory((string)$account['email'], $selectedSkinProfileId);
        $loaiDaOptions = $liveOnlyOrders ? [] : $this->model->getLoaiDaOptions();

        require_once __DIR__ . '/../models/CustomerVoucher.php';
        $customerVoucherModel = new CustomerVoucher($this->pdo);
        $customerIdStr = (string)($khachHang['ma_kh'] ?? $account['id'] ?? $user['id'] ?? '');
        $customerVouchers = $customerIdStr !== '' ? $customerVoucherModel->getCustomerVouchers($customerIdStr) : [];
        $customerVouchers = array_merge(array_values($tierVouchers), $customerVouchers);

        $this->render('hoso', [
            'account' => $account,
            'khachHang' => $khachHang,
            'orders' => $orders,
            'orderTab' => $orderTab,
            'orderQuery' => $orderQuery,
            'orderCounts' => $orderCounts,
            'orderPage' => $orderPage,
            'reviewSentCount' => $reviewSentCount,
            'pendingReviewTab' => $pendingReviewTab,
            'showCustomerAftercare' => $showCustomerAftercare,
            'aftercareTab' => $aftercareTab,
            'aftercareCount' => $aftercareCount,
            'aftercarePage' => $aftercarePage,
            'orderAftercare' => $orderAftercare,
            'reviewPending' => $reviewPending,
            'noticeCount' => $noticeCount,
            'invitePreference' => $invitePreference, 'reviewHistory' => $reviewHistory, 'customerReviews' => $customerReviews,
            'reviewInvitationCsrf' => $pendingReviewTab && !empty($customerId) && $reviewInvitationsEnabled ? ProductReviewCsrf::token() : '',
            'completedOrderCount' => $completedOrderCount,
            'completedOrderSpend' => $completedOrderSpend,
            'tierVouchers' => $tierVouchers,
            'tierEarnedAt' => $tierEarnedAt,
            'tierVoucherNow' => $tierVoucherNow,
            'tierVoucherRules' => TierVoucher::TIERS,
            'tierVoucherClaimWindow' => TierVoucher::CLAIM_WINDOW,
            'xuBalance' => $xuBalance,
            'cartItems' => $cartItems,
            'customerVouchers' => $customerVouchers,
            'skinProfile' => $skinProfile,
            'skinProfiles' => $skinProfiles,
            'selectedSkinProfileId' => $selectedSkinProfileId,
            'latestQuickSkinUpdate' => $latestQuickSkinUpdate,
            'quickSkinHistory' => $quickSkinHistory,
            'loaiDaOptions' => $loaiDaOptions,
            'cancelReasonOptions' => $this->cancellationReasonOptions(),
            'socialLinks' => $socialLinks,
            'phoneOtpConfigured' => $phoneOtpConfigured,
            'accountSecurityToken' => $this->accountSecurityToken(),
        ]);
    }

    private function openReviewInvitation(ProductReviewInvitations $invitations, int $customerId): void {
        $accountUrl = BASE_URL . '/index.php?r=hoso&tab=review-pending#tab-review-pending';
        if (!ProductReviewCsrf::valid($_POST['review_csrf'] ?? null)) {
            set_flash('error', 'Phiên đánh giá đã hết hạn. Vui lòng thử lại.');
            redirect($accountUrl);
        }
        $sku = is_string($_POST['product_id'] ?? null) ? trim($_POST['product_id']) : '';
        $orderId = is_string($_POST['order_id'] ?? null) ? trim($_POST['order_id']) : '';
        $itemId = is_string($_POST['order_item_id'] ?? null) ? trim($_POST['order_item_id']) : '';
        try {
            if ($invitations->markSeen($customerId, $orderId, $itemId, $sku)) {
                redirect(BASE_URL . '/index.php?' . http_build_query([
                    'r' => 'chitiet', 'id' => $sku, 'tab' => 'danh-gia', 'review_order' => $orderId, 'review_item' => $itemId,
                ]) . '#tab-danh-gia');
            }
        } catch (Throwable $error) {
            error_log('Review invitation open failed: ' . get_class($error));
        }
        set_flash('error', 'Không thể mở lời mời đánh giá. Vui lòng tải lại trang.');
        redirect($accountUrl);
    }

    public function khaosatNhanh(): void {
        $user = $this->requireLogin();
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '') {
            set_flash('error', 'Không xác định được email tài khoản.');
            redirect(BASE_URL . '/index.php?r=hoso');
        }

        $account = $this->model->getAccountOverviewByEmail($email) ?: $user;
        $khachHang = $this->model->getKhachHangByEmail($email) ?? [];
        $skinProfile = $this->model->getSelectedSkinProfileByEmail($email) ?? [];
        if (trim((string)($skinProfile['loai_da'] ?? '')) === '' && empty(array_filter(array_diff_key((array)($skinProfile['base_profile'] ?? []), ['gioi_tinh' => 1, 'nam_sinh' => 1, 'updated_at' => 1]), static fn($v) => $v !== null && $v !== '' && $v !== []))) {
            set_flash('error', 'Bạn cần tạo hồ sơ nền bằng Khảo sát đầy đủ trước khi cập nhật nhanh.');
            $profileId = trim((string)($skinProfile['profile_id'] ?? ''));
            $target = $profileId !== '' && empty($skinProfile['is_primary']) ? '&profile_id=' . rawurlencode($profileId) : '';
            redirect(BASE_URL . '/index.php?r=khaosat' . $target);
        }

        $quickRequestId = bin2hex(random_bytes(16));
        $quickDraft = is_array($_SESSION['quick_survey_draft'] ?? null) ? $_SESSION['quick_survey_draft'] : [];
        unset($_SESSION['quick_survey_draft']);

        $this->render('auth/khaosatnhanh', [
            'account' => $account,
            'khachHang' => $khachHang,
            'skinProfile' => $skinProfile,
            'quickRequestId' => $quickRequestId,
            'quickDraft' => $quickDraft,
        ]);
    }

    public function xulyKhaoSatNhanh(): void {
        $user = $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=khaosatnhanh');
        }

        $preserveDraft = static function (): void {
            $_SESSION['quick_survey_draft'] = [
                'q1' => $_POST['q1'] ?? '',
                'q2' => is_array($_POST['q2'] ?? null) ? $_POST['q2'] : [$_POST['q2'] ?? ''],
                'q3' => $_POST['q3'] ?? '',
                'q4' => $_POST['q4'] ?? '',
                'profile_id' => $_POST['profile_id'] ?? '',
                'quick_request_id' => $_POST['quick_request_id'] ?? '',
            ];
        };

        $email = trim((string)($user['email'] ?? ''));
        $hoTen = trim((string)($user['ho_ten'] ?? ''));
        $sensitivityOptions = ['Rất dễ', 'Khỏe mạnh, hiếm khi'];
        $issueOptions = [
            'Mụn viêm, sưng đỏ',
            'Mụn ẩn, mụn đầu đen',
            'Lỗ chân lông to',
            'Thâm mụn, sạm nám, tàn nhang',
            'Lão hóa, nếp nhăn',
            'Da khô căng, bong tróc',
        ];
        $goalOptions = [
            'Sạch mụn, giảm viêm',
            'Dưỡng sáng, mờ thâm nám',
            'Phục hồi màng bảo vệ da, cấp ẩm',
            'Chống lão hóa, trẻ hóa da',
        ];
        $budgetMap = [
            'duoi_200k' => 200000,
            '200_500k' => 500000,
            '500_1000k' => 1000000,
            'tren_1000k' => 1500000,
        ];

        $sensitivity = trim((string)($_POST['q1'] ?? ''));
        $issues = $_POST['q2'] ?? [];
        $goal = trim((string)($_POST['q3'] ?? ''));
        $budgetKey = trim((string)($_POST['q4'] ?? ''));

        if (!is_array($issues)) {
            $issues = [$issues];
        }
        $issues = array_values(array_intersect(
            $issueOptions,
            array_map(static fn($value) => trim((string)$value), $issues)
        ));

        if ($email === '' || !in_array($sensitivity, $sensitivityOptions, true) || empty($issues) || !in_array($goal, $goalOptions, true) || !array_key_exists($budgetKey, $budgetMap)) {
            $preserveDraft();
            set_flash('error', 'Vui lòng trả lời đủ 4 câu hỏi của khảo sát nhanh.');
            redirect(BASE_URL . '/index.php?r=khaosatnhanh');
        }

        $selectedProfile = $this->model->getSelectedSkinProfileByEmail($email) ?? [];
        if (trim((string)($selectedProfile['loai_da'] ?? '')) === '' && empty($selectedProfile['base_profile'])) {
            $preserveDraft();
            set_flash('error', 'Hãy hoàn thành Khảo sát đầy đủ cho hồ sơ này trước khi cập nhật nhanh.');
            $profileId = empty($selectedProfile['is_primary']) ? trim((string)($selectedProfile['profile_id'] ?? '')) : '';
            redirect(BASE_URL . '/index.php?r=khaosat' . ($profileId !== '' ? '&profile_id=' . rawurlencode($profileId) : ''));
        }

        $checkIn = [
            'muc_do_nhay_cam' => $sensitivity,
            'van_de_da' => $issues,
            'muc_tieu_cham_soc' => $goal,
            'ngan_sach' => $budgetMap[$budgetKey],
        ];
        $savePermanent = ($_POST['save_permanent'] ?? '') === '1';
        $confirmedPermanent = ($_POST['confirm_permanent'] ?? '') === '1';

        // Quick survey is a temporary check-in by default. Permanent profile data
        // is changed only after an explicit confirmation from the customer.
        if (!$savePermanent) {
            $consultation = SkinConsultationSession::start(
                $user,
                (string)($selectedProfile['profile_id'] ?? ''),
                $checkIn,
                'quick'
            );
            if (!$consultation) {
                $preserveDraft();
                set_flash('error', 'Không thể tạo phiên tư vấn tạm thời. Vui lòng thử lại.');
                redirect(BASE_URL . '/index.php?r=khaosatnhanh');
            }
            unset($_SESSION['quick_survey_draft']);
            $_SESSION['syna_survey_success'] = 1;
            set_flash('success', 'Đã lưu check-in cho phiên tư vấn này. Hồ sơ da lâu dài chưa bị thay đổi.');
            redirect(BASE_URL . '/index.php?r=goiy&consultation=quick');
        }

        if (!$confirmedPermanent) {
            $preserveDraft();
            set_flash('error', 'Bạn cần xác nhận rõ nếu muốn lưu thay đổi vào hồ sơ da lâu dài.');
            redirect(BASE_URL . '/index.php?r=khaosatnhanh');
        }

        $result = $this->model->saveQuickSkinProfileResultByEmail($hoTen, $email, $checkIn + [
            'request_id' => trim((string)($_POST['quick_request_id'] ?? '')),
        ], (string)($selectedProfile['profile_id'] ?? ''));
        if (empty($result['ok'])) {
            $preserveDraft();
            set_flash('error', 'Không thể lưu cập nhật tình trạng da. Vui lòng thử lại.');
            redirect(BASE_URL . '/index.php?r=khaosatnhanh');
        }

        unset($_SESSION['quick_survey_draft']);
        SkinConsultationSession::clear($user);
        $_SESSION['syna_survey_success'] = 1;
        set_flash('success', !empty($result['changed'])
            ? 'Đã cập nhật tình trạng da hiện tại và lưu lại phiên bản hồ sơ mới.'
            : 'Dữ liệu chưa thay đổi nên hệ thống không tạo lịch sử trùng.');
        redirect(BASE_URL . '/index.php?r=hoso');
    }

    /** Explicitly promote the current temporary check-in into the selected permanent profile. */
    public function saveConsultationToProfile(): void {
        $user = $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=goiy');
        }
        $consultation = SkinConsultationSession::get($user);
        $email = trim((string)($user['email'] ?? ''));
        $selectedProfile = $email !== '' ? ($this->model->getSelectedSkinProfileByEmail($email) ?? []) : [];
        $checkIn = is_array($consultation['skin_checkin'] ?? null) ? $consultation['skin_checkin'] : [];
        if (!$consultation || !$checkIn || !$selectedProfile) {
            set_flash('error', 'Phiên tư vấn tạm thời không còn hợp lệ.');
            redirect(BASE_URL . '/index.php?r=khaosatnhanh');
        }

        $result = $this->model->saveQuickSkinProfileResultByEmail(
            trim((string)($user['ho_ten'] ?? '')),
            $email,
            $checkIn + ['request_id' => 'consultation-' . (string)($consultation['session_id'] ?? bin2hex(random_bytes(8)))],
            (string)($selectedProfile['profile_id'] ?? '')
        );
        if (empty($result['ok'])) {
            set_flash('error', 'Không thể lưu check-in vào hồ sơ da lâu dài.');
            redirect(BASE_URL . '/index.php?r=goiy');
        }
        SkinConsultationSession::clear($user);
        $_SESSION['syna_survey_success'] = 1;
        set_flash('success', 'Đã xác nhận và cập nhật hồ sơ da lâu dài.');
        redirect(BASE_URL . '/index.php?r=goiy');
    }

    public function chonHoSoDa(): void {
        $user = $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=hoso');
        }
        $email = trim((string)($user['email'] ?? ''));
        $profileId = trim((string)($_POST['profile_id'] ?? ''));
        if (!$this->model->selectSkinProfileByEmail($email, $profileId)) {
            set_flash('error', 'Hồ sơ không tồn tại hoặc không thuộc tài khoản của bạn.');
        } else {
            set_flash('success', 'Đã chuyển hồ sơ đang sử dụng.');
        }
        redirect(BASE_URL . '/index.php?r=hoso');
    }

    public function taoHoSoDa(): void {
        $user = $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(BASE_URL . '/index.php?r=hoso');
        }
        $email = trim((string)($user['email'] ?? ''));
        $displayName = trim((string)($_POST['display_name'] ?? ''));
        if ($displayName === '' || mb_strlen($displayName, 'UTF-8') > 80) {
            set_flash('error', 'Tên hồ sơ phải có từ 1 đến 80 ký tự.');
            redirect(BASE_URL . '/index.php?r=hoso');
        }
        if (!$this->model->createSkinProfileByEmail((string)($user['ho_ten'] ?? ''), $email, $displayName)) {
            set_flash('error', 'Không thể tạo hồ sơ mới. Vui lòng thử lại.');
        } else {
            set_flash('success', 'Đã tạo hồ sơ mới. Hãy chọn hồ sơ này rồi làm Khảo sát đầy đủ để bắt đầu.');
        }
        redirect(BASE_URL . '/index.php?r=hoso');
    }

    public function uploadAvatar(): void {
        $user = $this->requireLogin();
        $token = (string)($_SESSION['account_avatar_csrf'] ?? '');
        $submittedToken = $_POST['csrf'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $token === '' ||
            !is_string($submittedToken) || !hash_equals($token, $submittedToken)) {
            $this->json(['ok' => false, 'message' => 'Hãy mở lại trang tài khoản rồi thử lại.'], 403);
        }

        $file = $_FILES['avatar'] ?? [];
        $tmp = $file['tmp_name'] ?? '';
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
            !is_string($tmp) || !is_uploaded_file($tmp) || filesize($tmp) > 524288) {
            $this->json(['ok' => false, 'message' => 'Chọn ảnh JPG, PNG hoặc WebP tối đa 512 KB.'], 422);
        }
        $dimensions = @getimagesize($tmp);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!is_array($dimensions) || ($dimensions['mime'] ?? '') !== $mime ||
            !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) ||
            $dimensions[0] > 2048 || $dimensions[1] > 2048) {
            $this->json(['ok' => false, 'message' => 'Ảnh phải là JPG, PNG hoặc WebP và không quá 2048 × 2048.'], 422);
        }

        $staff = in_array(current_role(), ['admin', 'nhanvien'], true);
        $filter = $staff ? ['ma_nv' => (int)($user['ma_nv'] ?? 0)]
            : ['email' => new \MongoDB\BSON\Regex('^' . preg_quote((string)($user['email'] ?? '')) . '$', 'i')];
        $accounts = $staff ? $this->pdo->nhan_vien : $this->pdo->nguoidung;
        $content = file_get_contents($tmp);
        if ($content === false) $this->json(['ok' => false, 'message' => 'Không đọc được ảnh.'], 422);
        $key = (string)($user['avatar_key'] ?? '');
        if (!preg_match('/^[a-f0-9]{40}$/D', $key)) $key = bin2hex(random_bytes(20));
        $version = bin2hex(random_bytes(6));
        try {
            if (!$accounts->findOne($filter, ['projection' => ['_id' => 1]])) {
                $this->json(['ok' => false, 'message' => 'Không tìm thấy tài khoản.'], 404);
            }
            $this->pdo->account_avatars->updateOne(['_id' => $key], ['$set' => [
                'mime' => $mime, 'image' => new \MongoDB\BSON\Binary($content),
                'updated_at' => new \MongoDB\BSON\UTCDateTime(),
            ]], ['upsert' => true]);
            $result = $accounts->updateOne($filter, ['$set' => ['avatar_key' => $key, 'avatar_version' => $version]]);
            if (!$result->getMatchedCount()) {
                $this->pdo->account_avatars->deleteOne(['_id' => $key]);
                $this->json(['ok' => false, 'message' => 'Không tìm thấy tài khoản.'], 404);
            }
            $_SESSION['user']['avatar_key'] = $key;
            $_SESSION['user']['avatar_version'] = $version;
            $this->json(['ok' => true, 'avatar_url' => account_avatar_url($_SESSION['user'])]);
        } catch (Throwable $error) {
            error_log('Avatar upload failed: ' . get_class($error));
            $this->json(['ok' => false, 'message' => 'Chưa lưu được ảnh đại diện.'], 503);
        }
    }

    public function avatarImage(): void {
        $key = (string)($_GET['key'] ?? '');
        $avatar = preg_match('/^[a-f0-9]{40}$/D', $key)
            ? $this->pdo->account_avatars->findOne(['_id' => $key]) : null;
        $mime = $avatar['mime'] ?? '';
        $image = $avatar['image'] ?? null;
        if (!$image instanceof \MongoDB\BSON\Binary || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            http_response_code(404);
            return;
        }
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Cache-Control: public, max-age=3600');
        echo $image->getData();
    }

    public function featureFeedback(): void {
        $user = $this->requireLogin();
        $token = (string)($_SESSION['feature_feedback_csrf'] ?? '');
        $providedToken = $_POST['csrf'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $token === '' ||
            !is_string($providedToken) || !hash_equals($token, $providedToken)) {
            $this->json(['ok' => false, 'message' => 'Hãy mở lại trang rồi thử lại.'], 403);
        }
        try {
            $role = current_role();
            $interactionId = $_POST['interaction_id'] ?? '';
            $comment = $_POST['comment'] ?? '';
            if (!is_string($interactionId) || !is_string($comment)) {
                throw new InvalidArgumentException('Dữ liệu khảo sát không hợp lệ.');
            }
            $accountId = SurveyService::accountId($user);
            $resolved = SurveyService::resolveInteraction($_SESSION, $interactionId, $role, $accountId);
            $template = $resolved['template'];
            $answers = SurveyService::validateAnswers($template, $_POST['answers'] ?? null);
            $comment = trim($comment);
            $secret = function_exists('ss_env') ? ss_env('SURVEY_PARTICIPANT_SECRET', '') : (getenv('SURVEY_PARTICIPANT_SECRET') ?: '');
            $participant = SurveyService::participantHash($role, $accountId, (string)$secret);
            $document = SurveyService::buildResponseDocument(
                $template,
                $role,
                $participant,
                $interactionId,
                $answers,
                $comment
            );
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $collection = $this->pdo->feature_feedback;
            $duplicate = false;
            try {
                $collection->insertOne($document);
            } catch (\MongoDB\Driver\Exception\BulkWriteException $error) {
                if ((int)$error->getCode() !== 11000 ||
                    !$collection->findOne(['_id' => $document['_id']], ['projection' => ['_id' => 1]])) {
                    throw $error;
                }
                $duplicate = true;
            }
            $this->json(['ok' => true, 'duplicate' => $duplicate]);
        } catch (InvalidArgumentException $error) {
            $this->json(['ok' => false, 'message' => $error->getMessage()], 422);
        } catch (Throwable $error) {
            error_log('Feature feedback save failed: ' . get_class($error));
            $message = str_contains($error->getMessage(), 'SURVEY_PARTICIPANT_SECRET')
                ? 'Khảo sát chưa được cấu hình khóa bảo vệ danh tính.'
                : 'Chưa lưu được đánh giá. Dữ liệu của bạn vẫn còn trên biểu mẫu để thử lại.';
            $this->json(['ok' => false, 'message' => $message], 503);
        }
    }

    public function featureFeedbackSummary(): void {
        if (current_role() !== 'admin') {
            $this->json(['ok' => false, 'message' => 'Bạn không có quyền xem dữ liệu khảo sát.'], 403);
        }
        try {
            header('Cache-Control: no-store');
            $format = strtolower(trim((string)($_GET['format'] ?? '')));
            $filterInput = $_GET;
            // Old bookmarked dashboard URLs open the current report. Explicit historical exports remain readable.
            if (!in_array($format, ['csv', 'json'], true) && in_array($filterInput['version'] ?? '', ['all', '1'], true)) {
                $filterInput['version'] = '4';
            }
            $filters = $this->surveyFilters($filterInput);
            $cursor = $this->pdo->feature_feedback->find($filters['query'], [
                'projection' => [
                    '_id' => 1, 'schema_version' => 1, 'template_id' => 1, 'template_version' => 1,
                    'question_version' => 1, 'participant' => 1, 'role' => 1, 'feature' => 1,
                    'answers' => 1, 'rating' => 1, 'comment' => 1, 'submitted_at' => 1,
                ],
                'sort' => ['submitted_at' => -1, '_id' => -1],
            ]);
            $documents = iterator_to_array($cursor, false);
            $summary = SurveyService::summarize($documents);
            $scope = is_string($_GET['scope'] ?? null) ? $_GET['scope'] : 'responses';
            $reportSummary = $filters['values']['version'] === '4'
                && (!in_array($format, ['csv', 'json'], true) || $scope === 'report')
                ? SurveyService::summarize(SurveyService::firstResponsesForReport($documents))
                : null;
            if ($format === 'json') {
                $this->json(['ok' => true, 'filters' => $filters['values'], 'summary' => $summary]);
            }
            if ($format === 'csv') {
                $this->exportSurveyCsv($documents, $scope === 'report' ? ($reportSummary ?? $summary) : $summary, $scope);
            }
            $this->renderAdmin('feature_feedback', [
                'summary' => $summary,
                'reportSummary' => $reportSummary,
                'surveyFilters' => $filters['values'],
                'surveyTemplates' => SurveyService::templates(),
            ]);
        } catch (Throwable $error) {
            error_log('Feature feedback summary failed: ' . get_class($error));
            $this->json(['ok' => false, 'message' => 'Chưa tải được số liệu.'], 503);
        }
    }

    private function surveyFilters(array $input): array {
        $query = [];
        $values = [
            'from' => trim((string)($input['from'] ?? '')),
            'to' => trim((string)($input['to'] ?? '')),
            'feature' => trim((string)($input['feature'] ?? '')),
            'role' => trim((string)($input['role'] ?? '')),
            'version' => is_string($input['version'] ?? null) ? trim($input['version']) : '4',
        ];
        if (!in_array($values['version'], ['1', '2', '3', '4', 'all'], true)) $values['version'] = '4';
        $allowedFeatures = array_values(array_unique(array_column(SurveyService::templates(), 'feature')));
        if (in_array($values['feature'], $allowedFeatures, true)) {
            $query['feature'] = $values['feature'];
        } else {
            $values['feature'] = '';
        }
        if (in_array($values['role'], ['khach_hang', 'nhanvien', 'admin'], true)) {
            $query['role'] = $values['role'];
        } else {
            $values['role'] = '';
        }
        if ($values['version'] !== 'all') {
            $version = (int)$values['version'];
            $query['$or'] = [['template_version' => $version], ['question_version' => $version]];
        }
        $dateRange = [];
        $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $values['from'])) {
            $dateRange['$gte'] = new \MongoDB\BSON\UTCDateTime((new DateTimeImmutable($values['from'] . ' 00:00:00', $timezone))->getTimestamp() * 1000);
        } else {
            $values['from'] = '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $values['to'])) {
            $dateRange['$lt'] = new \MongoDB\BSON\UTCDateTime((new DateTimeImmutable($values['to'] . ' 00:00:00', $timezone))->modify('+1 day')->getTimestamp() * 1000);
        } else {
            $values['to'] = '';
        }
        if ($dateRange !== []) {
            $query['submitted_at'] = $dateRange;
        }
        return ['query' => $query, 'values' => $values];
    }

    private function exportSurveyCsv(array $documents, array $summary, string $scope): void {
        $scope = in_array($scope, ['summary', 'report'], true) ? $scope : 'responses';
        $filename = 'skinsyntax-survey-' . $scope . '-' . date('Ymd-His') . '.csv';
        $output = null;
        try {
        $output = fopen('php://temp', 'w+b');
        if ($output === false) {
            throw new RuntimeException('Cannot open temporary CSV stream');
        }
        if ($scope !== 'responses') {
            fputcsv($output, ['template_id', 'version', 'feature', 'role', 'question_id', 'criterion', 'question_text', 'answer_count', 'average', 'satisfaction_rate', 'rating_1', 'rating_2', 'rating_3', 'rating_4', 'rating_5', 'median', 'positive_count', 'not_applicable_count']);
            foreach ($summary['criteria'] as $row) {
                fputcsv($output, array_map([$this, 'surveyCsvValue'], [
                    $row['template_id'], $row['version'], $row['feature'], $row['role'], $row['question_id'],
                    $row['criterion_label'], $row['question_text'], $row['count'], $row['average'], $row['satisfaction_rate'],
                    ...array_values($row['distribution']),
                    $row['median'], $row['positive_count'], $row['not_applicable_count'],
                ]));
            }
        } else {
            fputcsv($output, ['participant_code', 'feature', 'role', 'template_id', 'template_version', 'question_id', 'criterion', 'question_text', 'rating', 'submitted_at', 'legacy', 'answer_status']);
            foreach (SurveyService::exportRows($documents) as $row) {
                fputcsv($output, array_map([$this, 'surveyCsvValue'], array_values($row)));
            }
        }
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);
        if ($csv === false) {
            throw new RuntimeException('Cannot read temporary CSV stream');
        }
        } catch (Throwable $e) {
            if (is_resource($output)) {
                @fclose($output);
            }
            error_log('survey csv export failed: ' . $e->getMessage());
            set_flash('error', 'Không thể xuất dữ liệu khảo sát. Vui lòng thử lại.');
            $query = $_GET;
            unset($query['format'], $query['scope']);
            redirect(BASE_URL . '/index.php?' . http_build_query($query));
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "\xEF\xBB\xBF" . $csv;
        exit;
    }

    private function surveyCsvValue($value): string {
        $text = (string)($value ?? '');
        return preg_match('/^[=+\-@]/', $text) ? "'" . $text : $text;
    }

    public function capNhatThongTin(): void {
        $user = $this->requireLogin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'message' => 'Method not allowed'], 405);
        }

        $email = trim((string)($user['email'] ?? ''));
        if ($email === '') {
            $this->json(['ok' => false, 'message' => 'Không xác định được email tài khoản.'], 422);
        }

        if (trim((string)($_POST['mode'] ?? '')) === 'shipping_address') {
            $receiverName = trim((string)($_POST['receiver_name'] ?? ''));
            $phone = preg_replace('/\s+/u', '', trim((string)($_POST['phone'] ?? ''))) ?? '';
            $province = trim((string)($_POST['province'] ?? ''));
            $ward = trim((string)($_POST['ward'] ?? ''));
            $street = trim((string)($_POST['street'] ?? ''));
            $addressType = trim((string)($_POST['address_type'] ?? 'home'));
            $isDefault = (string)($_POST['is_default'] ?? '') === '1';

            if ($receiverName === '' || $phone === '' || $province === '' || $ward === '' || $street === '') {
                $this->json(['ok' => false, 'message' => 'Vui lòng nhập đầy đủ người nhận, số điện thoại và địa chỉ.'], 422);
            }
            if (!preg_match('/^(?:0\d{9}|\+84\d{9})$/D', $phone)) {
                $this->json(['ok' => false, 'message' => 'Số điện thoại phải gồm 10 số hoặc dùng đầu số +84.'], 422);
            }
            if (!in_array($addressType, ['home', 'company'], true)) $addressType = 'home';

            $address = $this->model->addShippingAddressByEmail($email, [
                'receiver_name' => $receiverName,
                'phone' => $phone,
                'province' => $province,
                'ward' => $ward,
                'street' => $street,
                'address_type' => $addressType,
                'is_default' => $isDefault,
            ]);
            if ($address === null) {
                $this->json(['ok' => false, 'message' => 'Chưa thể lưu địa chỉ. Bạn có thể lưu tối đa 10 địa chỉ.'], 422);
            }
            $this->json(['ok' => true, 'message' => 'Đã thêm địa chỉ giao hàng.', 'address' => $address]);
        }

        $hoTen = trim((string)($_POST['ho_ten'] ?? ''));
        $gioiTinh = trim((string)($_POST['gioi_tinh'] ?? ''));
        // Số điện thoại chỉ được thay đổi qua luồng OTP riêng.
        $currentCustomer = $this->model->getKhachHangByEmail($email) ?? [];
        $soDienThoai = trim((string)($currentCustomer['so_dien_thoai'] ?? ''));
        $diaChi = trim((string)($_POST['dia_chi'] ?? ''));
        $birthFields = [];
        if (array_key_exists('ngay_sinh', $_POST)) {
            if (!$this->validAccountSecurityPost()) {
                $this->json(['ok' => false, 'message' => 'Phiên bảo mật đã hết hạn. Vui lòng tải lại trang.'], 403);
            }
            try {
                $birthFields['ngay_sinh'] = AccountBirthday::parse($_POST['ngay_sinh']);
            } catch (InvalidArgumentException $error) {
                $this->json(['ok' => false, 'message' => $error->getMessage()], 422);
            }
        }

        if ($hoTen === '') {
            $this->json(['ok' => false, 'message' => 'Họ tên không được để trống.'], 422);
        }

        if (!$birthFields && array_key_exists('nam_sinh', $_POST)) {
            $raw = $_POST['nam_sinh'];
            $namSinhRaw = is_string($raw) ? trim($raw) : null;
            $birthFields['nam_sinh'] = null;
            if ($namSinhRaw !== '') {
                $year = (int)$namSinhRaw;
                if ($namSinhRaw === null || !ctype_digit($namSinhRaw) || $year < 1900 || $year > (int)AccountBirthday::today()) {
                    $this->json(['ok' => false, 'message' => 'Năm sinh không hợp lệ.'], 422);
                }
                $birthFields['nam_sinh'] = $year;
            }
        }

        $ok = $this->model->saveThongTinKhachHang($email, [
            'ho_ten' => $hoTen,
            'gioi_tinh' => $gioiTinh,
            'so_dien_thoai' => $soDienThoai,
            'dia_chi' => $diaChi,
        ] + $birthFields);

        if (!$ok) {
            $this->json(['ok' => false, 'message' => 'Không thể cập nhật thông tin tài khoản.'], 500);
        }

        $_SESSION['user']['ho_ten'] = $hoTen;

        $updated = $this->model->getKhachHangByEmail($email) ?? [];
        $this->json(['ok' => true, 'message' => 'Đã cập nhật thông tin tài khoản.', 'profile' => AccountBirthday::fields($updated)]);
    }

    public function guiOtpDienThoai(): void {
        $user = $this->requireLogin();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(['ok' => false, 'message' => 'Method not allowed'], 405);
        }
        if (!$this->validAccountSecurityPost()) {
            $this->json(['ok' => false, 'message' => 'Phiên bảo mật đã hết hạn. Vui lòng tải lại trang.'], 403);
        }

        $email = strtolower(trim((string)($user['email'] ?? '')));
        $phone = $_POST['phone'] ?? null;
        $e164 = is_string($phone) ? PhoneVerificationService::normalizeVietnamPhone($phone) : null;
        $channel = $_POST['channel'] ?? 'sms';
        if (!in_array($channel, ['auto', 'sms'], true)) {
            $this->json(['ok' => false, 'message' => 'Kênh nhận mã không hợp lệ.'], 422);
        }
        if ($email === '' || $e164 === null) {
            $this->json(['ok' => false, 'message' => 'Vui lòng nhập số di động Việt Nam hợp lệ.'], 422);
        }
        if ($this->model->phoneUsedByAnotherCustomer($email, $e164)) {
            $this->json(['ok' => false, 'message' => 'Số điện thoại này đã được dùng cho tài khoản khác.'], 409);
        }

        $state = $_SESSION['phone_change_otp'] ?? [];
        $now = time();
        if (is_array($state) && ($state['resend_at'] ?? 0) > $now && hash_equals((string)($state['phone'] ?? ''), $e164)) {
            $this->json([
                'ok' => false,
                'message' => 'Vui lòng chờ trước khi yêu cầu mã mới.',
                'retry_after' => max(1, (int)$state['resend_at'] - $now),
            ], 429);
        }

        $service = new PhoneVerificationService();
        if (!$service->isConfigured()) {
            $this->json(['ok' => false, 'message' => 'Dịch vụ gửi SMS hiện chưa sẵn sàng.'], 503);
        }
        $throttle = AuthThrottle::check('phone_change_otp', $email);
        if (!$throttle['allowed']) {
            $this->json(['ok' => false, 'message' => AuthThrottle::message($throttle['retry_after'])], 429);
        }

        $delivery = $service->send($e164);
        if (!$delivery['ok']) {
            $this->json(['ok' => false, 'message' => $delivery['message']], 502);
        }
        $now = time();
        $_SESSION['phone_change_otp'] = [
            'phone' => $e164,
            'account' => hash('sha256', $email),
            'expires_at' => $now + 600,
            'resend_at' => $now + 60,
            'failed_attempts' => 0,
        ];
        $this->json([
            'ok' => true,
            'message' => $delivery['message'],
            'masked_phone' => PhoneVerificationService::mask($e164),
            'channel' => 'sms',
            'retry_after' => 60,
        ]);
    }

    public function xacMinhOtpDienThoai(): void {
        $user = $this->requireLogin();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->json(['ok' => false, 'message' => 'Method not allowed'], 405);
        }
        if (!$this->validAccountSecurityPost()) {
            $this->json(['ok' => false, 'message' => 'Phiên bảo mật đã hết hạn. Vui lòng tải lại trang.'], 403);
        }

        $email = strtolower(trim((string)($user['email'] ?? '')));
        $state = $_SESSION['phone_change_otp'] ?? null;
        $validState = is_array($state)
            && ($state['channel'] ?? 'sms') === 'sms'
            && ($state['expires_at'] ?? 0) >= time()
            && hash_equals((string)($state['account'] ?? ''), hash('sha256', $email));
        if (!$validState) {
            unset($_SESSION['phone_change_otp']);
            $this->json(['ok' => false, 'message' => 'Mã OTP đã hết hạn. Vui lòng yêu cầu mã mới.'], 410);
        }
        if (AuthThrottle::otpLocked($state)) {
            $this->json(['ok' => false, 'message' => 'Bạn đã nhập sai quá nhiều lần. Vui lòng yêu cầu mã mới.'], 429);
        }

        $submittedCode = $_POST['otp'] ?? null;
        $code = is_string($submittedCode) ? (preg_replace('/\s+/', '', $submittedCode) ?? '') : '';
        $verification = (new PhoneVerificationService())->check((string)$state['phone'], $code);
        if (!$verification['ok']) {
            $failed = AuthThrottle::otpFailed($state);
            if (in_array($verification['status'], ['expired', 'max_attempts_reached', 'canceled'], true)) {
                $failed['state']['failed_attempts'] = AuthThrottle::OTP_MAX_FAILS;
            }
            $_SESSION['phone_change_otp'] = $failed['state'];
            $this->json(['ok' => false, 'message' => $failed['locked']
                ? 'Bạn đã nhập sai quá nhiều lần. Vui lòng yêu cầu mã mới.'
                : $verification['message']], $failed['locked'] ? 429 : 422);
        }

        $e164 = (string)$state['phone'];
        if (!$this->model->updateVerifiedPhoneByEmail($email, $e164)) {
            unset($_SESSION['phone_change_otp']);
            $this->json(['ok' => false, 'message' => 'Không thể lưu số điện thoại. Số này có thể đã thuộc tài khoản khác.'], 409);
        }
        unset($_SESSION['phone_change_otp']);
        $this->json([
            'ok' => true,
            'message' => 'Đã xác minh và cập nhật số điện thoại.',
            'phone' => PhoneVerificationService::localVietnamPhone($e164),
            'masked_phone' => PhoneVerificationService::mask($e164),
        ]);
    }

    public function doiMatKhau(): void {
        $user = $this->requireLogin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'message' => 'Method not allowed'], 405);
        }

        if (in_array(current_role(), ['admin', 'nhanvien'], true)) {
            $csrf = $_SESSION['staff_password_csrf'] ?? '';
            if (!is_string($_POST['csrf'] ?? null) || $csrf === '' || !hash_equals($csrf, $_POST['csrf'])) {
                $this->json(['ok' => false, 'message' => 'Hãy mở lại trang tài khoản rồi thử lại.'], 403);
            }
            $throttle = AuthThrottle::check('login', 'staff-password:' . (string)($user['ma_nv'] ?? ''));
            if (!$throttle['allowed']) $this->json(['ok' => false, 'message' => AuthThrottle::message($throttle['retry_after'])], 429);
            $next = (string)($_POST['mat_khau_moi'] ?? '');
            if ($next !== (string)($_POST['xac_nhan_mat_khau'] ?? '')) {
                $this->json(['ok' => false, 'message' => 'Xác nhận mật khẩu không khớp.'], 422);
            }
            $result = (new StaffAccount($this->pdo))->changePassword($user, (string)($_POST['mat_khau_hien_tai'] ?? ''), $next);
            if ($result['ok']) unset($_SESSION['user'], $_SESSION['auth_context'], $_SESSION['staff_password_csrf']);
            $this->json($result, $result['ok'] ? 200 : 422);
        }

        $matKhauHienTai = (string)($_POST['mat_khau_hien_tai'] ?? '');
        $matKhauMoi = (string)($_POST['mat_khau_moi'] ?? '');
        $xacNhan = (string)($_POST['xac_nhan_mat_khau'] ?? '');

        if ($matKhauMoi === '' || $xacNhan === '') {
            $this->json(['ok' => false, 'message' => 'Vui lòng nhập mật khẩu mới và xác nhận mật khẩu.'], 422);
        }

        if (strlen($matKhauMoi) < 6) {
            $this->json(['ok' => false, 'message' => 'Mật khẩu mới phải có ít nhất 6 ký tự.'], 422);
        }

        if ($matKhauMoi !== $xacNhan) {
            $this->json(['ok' => false, 'message' => 'Xác nhận mật khẩu không khớp.'], 422);
        }

        $email = trim((string)($user['email'] ?? ''));

        if ($email === '') {
            $result = ['ok' => false, 'message' => 'Không xác định được tài khoản để đổi mật khẩu.'];
        } else {
            $result = $this->model->capNhatMatKhauTheoEmail($email, $matKhauMoi);
        }

        $status = !empty($result['ok']) ? 200 : 422;
        $this->json($result, $status);
    }

    public function capNhatHoSoDa(): void {
        $user = $this->requireLogin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'message' => 'Method not allowed'], 405);
        }

        $loaiDa = trim((string)($_POST['loai_da'] ?? ''));
        $vanDeDa = $_POST['van_de_da'] ?? [];
        $nganSachRaw = trim((string)($_POST['ngan_sach'] ?? ''));

        if ($loaiDa === '') {
            $this->json(['ok' => false, 'message' => 'Vui lòng chọn loại da.'], 422);
        }

        if (!is_array($vanDeDa)) {
            $vanDeDa = [$vanDeDa];
        }

        $nganSach = null;
        if ($nganSachRaw !== '') {
            $digits = preg_replace('/[^\d]/', '', $nganSachRaw);
            $nganSach = ($digits !== '') ? (int)$digits : null;
        }

        $hoTen = trim((string)($user['ho_ten'] ?? ''));
        $email = trim((string)($user['email'] ?? ''));

        if ($email === '') {
            $this->json(['ok' => false, 'message' => 'Không xác định được email tài khoản.'], 422);
        }

        $ok = $this->model->saveSkinProfileByEmail($hoTen, $email, $loaiDa, $vanDeDa, $nganSach);
        if (!$ok) {
            $this->json(['ok' => false, 'message' => 'Không thể cập nhật hồ sơ làn da.'], 500);
        }

        $this->json(['ok' => true, 'message' => 'Đã cập nhật hồ sơ làn da thành công.']);
    }

    public function capNhatLoaiDa(): void {
        $user = $this->requireLogin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false, 'message' => 'Method not allowed'], 405);
        }

        $loaiDa = trim((string)($_POST['loai_da'] ?? ''));
        if ($loaiDa === '') {
            $this->json(['ok' => false, 'message' => 'Vui lòng chọn loại da.'], 422);
        }

        $hoTen = trim((string)($user['ho_ten'] ?? ''));
        $email = trim((string)($user['email'] ?? ''));

        if ($email === '') {
            $this->json(['ok' => false, 'message' => 'Không xác định được email tài khoản.'], 422);
        }

        $ok = $this->model->saveSkinTypeOnlyByEmail($hoTen, $email, $loaiDa);
        if (!$ok) {
            $this->json(['ok' => false, 'message' => 'Không thể cập nhật loại da.'], 500);
        }

        $this->json(['ok' => true, 'message' => 'Đã cập nhật loại da thành công.']);
    }
}
