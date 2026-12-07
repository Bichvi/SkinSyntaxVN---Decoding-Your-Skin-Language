<?php
// backend/app/models/HoaDon.php

class HoaDon {
    private $db;
    private string $lastStockError = '';
    private array $committedStockEvents = [];
    private const POINT_VALUE_VND = 1000;
    private const VIP_THRESHOLD = 500;
    private const DIAMOND_THRESHOLD = 1500;

    public function __construct($db) {
        $this->db = $db;
        // MongoDB không cần CREATE hay ALTER TABLE để thêm cột mới
    }

    // Hàm tự động tăng ID (Giả lập Auto-increment của SQL)
    private function getNextNumericId(string $collection, string $column): int {
        $lastDoc = $this->db->{$collection}->findOne([], ['sort' => [$column => -1]]);
        return $lastDoc ? (int)$lastDoc[$column] + 1 : 1;
    }

    private function normalizeOrderStatus($status): string {
        $raw = trim((string)($status ?? ''));
        $normalized = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);
        $normalized = str_replace(['_', '-'], ' ', $normalized);
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?: $normalized;
        $map = [
            'chờ xử lý' => 'pending',
            'cho xu ly' => 'pending',
            'chờ thanh toán' => 'pending',
            'cho thanh toan' => 'pending',
            'moi' => 'pending',
            'pending' => 'pending',
            'đã xác nhận' => 'confirmed',
            'da xac nhan' => 'confirmed',
            'confirmed' => 'confirmed',
            'đang giao' => 'shipping',
            'dang giao' => 'shipping',
            'shipping' => 'shipping',
            'hoàn thành' => 'completed',
            'hoan thanh' => 'completed',
            'completed' => 'completed',
            'đã hủy' => 'cancelled',
            'da huy' => 'cancelled',
            'huy' => 'cancelled',
            'cancelled' => 'cancelled',
            'canceled' => 'cancelled',
        ];
        return $map[$normalized] ?? $normalized;
    }

    private function normalizePaymentStatus($status): string {
        $raw = trim((string)($status ?? ''));
        $normalized = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);
        $normalized = str_replace(['_', '-'], ' ', $normalized);
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?: $normalized;
        return in_array($normalized, ['da thanh toan', 'đã thanh toán', 'paid', 'thanh cong', 'completed'], true)
            ? 'paid'
            : 'unpaid';
    }

    private function recordAdminOrderNotification(int $orderId, string $type, array $order = []): void {
        if ($orderId <= 0) return;
        $labels = [
            'new_cod' => 'Đơn hàng mới COD',
            'new_qr' => 'Đơn hàng mới QR/chuyển khoản',
            'confirmed' => 'Đơn hàng đã xác nhận',
            'shipping' => 'Đơn hàng đang giao',
            'completed' => 'Đơn hàng hoàn thành',
            'cancelled' => 'Đơn hàng đã hủy',
        ];
        $now = new \MongoDB\BSON\UTCDateTime();
        $title = $labels[$type] ?? 'Cập nhật đơn hàng';
        try {
            $this->db->thong_bao->insertOne([
                'ma_thong_bao' => $this->getNextNumericId('thong_bao', 'ma_thong_bao'),
                'loai' => $type,
                'tieu_de' => $title,
                'noi_dung' => $title . ' #' . $orderId,
                'ma_hoa_don' => $orderId,
                'tong_tien' => (int)($order['tong_tien'] ?? 0),
                'trang_thai' => (string)($order['trang_thai'] ?? ''),
                'hinh_thuc_thanh_toan' => (string)($order['hinh_thuc_thanh_toan'] ?? ''),
                'da_doc' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (Throwable $e) {
            error_log('order notification error: ' . $e->getMessage());
        }
    }

    private function getOrCreateKhachHangId(string $email, string $defaultName): int {
        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i');
        $kh = $this->db->khach_hang->findOne(['email' => $regex]);

        if ($kh) {
            return (int)$kh['ma_kh'];
        }

        $maKhMoi = $this->getNextNumericId('khach_hang', 'ma_kh');

        $this->db->khach_hang->insertOne([
            'ma_kh' => $maKhMoi,
            'ho_ten' => $defaultName !== '' ? $defaultName : 'Khach hang',
            'email' => $email,
            'diemtl' => 0,
            'loaikh' => 'Thuong',
            'created_at' => new \MongoDB\BSON\UTCDateTime(),
            'updated_at' => new \MongoDB\BSON\UTCDateTime()
        ]);
        if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }

        return $maKhMoi;
    }

    private function fetchProductPrice(string $productId, int $liveOfferQuantity = 0): int {
        return (int)$this->fetchProductPricing($productId, $liveOfferQuantity)['effective_price'];
    }

    /** Giống fetchProductPrice nhưng trả cả mảng giá; $mascotOwner/$mascotQty chỉ dùng cho dòng giá live mascot. */
    private function fetchProductPricing(string $productId, int $liveOfferQuantity = 0, string $mascotOwner = '', int $mascotQty = 0): array {
        $product = $this->findProductForStock($productId);

        if (!$product) {
            throw new RuntimeException('Sản phẩm không tồn tại: #' . $productId);
        }

        require_once __DIR__ . '/FlashSaleCampaign.php';
        $campaignModel = new FlashSaleCampaign($this->db);
        $pricing = $campaignModel->resolveEffectivePrice($productId, null, $product);
        if ($mascotOwner !== '') {
            require_once __DIR__ . '/../services/LiveOffer.php';
            $mascot = LiveOffer::mascotPricing($this->db, $productId, $mascotQty, $pricing, $mascotOwner);
            if (!empty($mascot['is_mascot_live'])) return $mascot;
        }
        if ($liveOfferQuantity > 0) {
            require_once __DIR__ . '/../services/LiveOffer.php';
            $pricing = LiveOffer::cartPricing($this->db, $productId, $liveOfferQuantity, $pricing);
        }
        return $pricing;
    }

    /**
     * Chuyển các suất giữ giá live mascot thành đơn (nguyên tử từng suất). Một suất không còn hợp lệ
     * thì ném RuntimeException; người gọi chịu trách nhiệm releaseForOrder cho các suất đã commit.
     * @param array<int,array{hold_id:string,qty:int}> $lines
     */
    private function commitMascotLines(array $lines, string $owner, int $orderId, string $paymentMethod, ?int $now = null, $store = null): void {
        if (!$lines) return;
        $now = $now ?? time();
        $payBy = $paymentMethod === 'bank_transfer_qr' ? $now + 900 : null;
        require_once __DIR__ . '/../services/LiveOffer.php';
        $store = $store ?: LiveOffer::mascotStore($this->db);
        foreach ($lines as $line) {
            if (!$store->commitHold((string)$line['hold_id'], $owner, (int)$line['qty'], $orderId, $payBy, $now)) {
                throw new RuntimeException('Giá sản phẩm trong phiên live vừa thay đổi. Vui lòng kiểm tra lại giỏ hàng.');
            }
        }
    }

    private function findProductForStock(string $productId): ?array {
        $productId = trim($productId);
        if ($productId === '') return null;
        $product = $this->db->san_pham->findOne($this->productLookupFilter($productId));
        return $product ? (array)$product : null;
    }

    private function productStockField(array $product): ?string {
        foreach (['so_luong_ton_kho', 'so_luong_ton', 'ton_kho', 'stock', 'quantity'] as $field) {
            if (array_key_exists($field, $product) && $product[$field] !== null && $product[$field] !== '') return $field;
        }
        return 'so_luong_ton_kho';
    }

    private function reserveStockForItems(array $items): bool {
        $this->lastStockError = '';
        foreach ($items as $item) {
            $productId = (string)($item['ma_san_pham'] ?? '');
            $quantity = max(1, (int)($item['so_luong'] ?? 0));
            $product = $this->findProductForStock($productId);
            if (!$product) {
                $this->lastStockError = 'Không tìm thấy sản phẩm #' . $productId . ' trong kho.';
                return false;
            }
            $field = $this->productStockField($product);
            $stock = (isset($product[$field]) && $product[$field] !== null && $product[$field] !== '') ? (int)$product[$field] : 0;
            if ($stock < $quantity) {
                $this->lastStockError = 'Sản phẩm ' . (string)($product['ten_san_pham'] ?? ('#' . $productId)) . ' chỉ còn ' . $stock . ' sản phẩm trong kho.';
                return false;
            }
        }

        foreach ($items as $item) {
            $productId = (string)($item['ma_san_pham'] ?? '');
            $quantity = max(1, (int)($item['so_luong'] ?? 0));
            $product = $this->findProductForStock($productId);
            $field = $product ? $this->productStockField($product) : 'so_luong_ton_kho';
            $filter = $this->productLookupFilter($productId);
            $before = (isset($product[$field]) && $product[$field] !== null && $product[$field] !== '') ? (int)$product[$field] : 0;
            $after = max(0, $before - $quantity);
            $set = [
                $field => $after,
                'so_luong_ton_kho' => $after,
                'trang_thai_kho' => $after > 0 ? 'con_hang' : 'het_hang',
                'da_khoi_tao_kho' => true,
                'updated_at' => new \MongoDB\BSON\UTCDateTime()
            ];
            $this->db->san_pham->updateOne($filter, ['$set' => $set]);
            $this->emitStockEdge((string)($product['ma_san_pham'] ?? $productId), $before, $after);
            $this->notifyLowStock((string)($product['ma_san_pham'] ?? $productId), (string)($product['ten_san_pham'] ?? ''), $after);
        }
        return true;
    }

    private function restoreStockForItems(array $items): void {
        foreach ($items as $item) {
            $productId = (string)($item['ma_san_pham'] ?? '');
            $quantity = max(1, (int)($item['so_luong'] ?? 0));
            $product = $this->findProductForStock($productId);
            $field = $product ? $this->productStockField($product) : 'so_luong_ton_kho';
            $before = (isset($product[$field]) && $product[$field] !== null && $product[$field] !== '') ? (int)$product[$field] : 0;
            $after = max(0, $before + $quantity);
            $set = [
                $field => $after,
                'so_luong_ton_kho' => $after,
                'trang_thai_kho' => $after > 0 ? 'con_hang' : 'het_hang',
                'da_khoi_tao_kho' => true,
                'updated_at' => new \MongoDB\BSON\UTCDateTime()
            ];
            $this->db->san_pham->updateOne($this->productLookupFilter($productId), ['$set' => $set]);
            $this->emitStockEdge((string)($product['ma_san_pham'] ?? $productId), $before, $after);
        }
    }

    /**
     * U11: chỉ khi sản phẩm chuyển giữa còn hàng <-> hết hàng mới phát sự kiện catalog (mỗi đơn đều trừ kho,
     * nếu phát hết sẽ ngập luồng; số tồn chính xác vẫn được job đồng bộ hằng giờ/đêm bù). Không bao giờ ném lỗi.
     */
    private function emitStockEdge(string $productId, int $before, int $after): void {
        if (($before > 0) === ($after > 0)) {
            return;
        }
        if ($this->db instanceof CommerceSessionDatabase) {
            $this->committedStockEvents[]=[$productId,$before,$after];
            return;
        }
        try {
            require_once __DIR__ . '/../services/CatalogEvents.php';
            CatalogEvents::publish(CatalogEvents::TYPE_STOCK, $productId, ['reason' => $after > 0 ? 'restock_order_cancel' : 'sold_out', 'source' => 'order']);
        } catch (Throwable $e) {
            error_log('HoaDon::emitStockEdge: ' . get_class($e));
        }
    }

    private function productLookupFilter(string $productId): array {
        $productId = trim($productId);
        $or = [
            ['ma_san_pham' => $productId],
            ['id' => $productId],
        ];
        if ($productId !== '' && is_numeric($productId)) {
            $or[] = ['ma_san_pham' => (int)$productId];
            $or[] = ['id' => (int)$productId];
        }
        if ($productId !== '' && preg_match('/^[a-f0-9]{24}$/i', $productId)) {
            try {
                $or[] = ['_id' => new \MongoDB\BSON\ObjectId($productId)];
            } catch (Throwable $e) {}
        }
        return ['$or' => $or];
    }


    private function notifyLowStock(string $productId, string $productName, int $stock): void {
        if ($stock > 5) return;
        $productName = $productName !== '' ? $productName : ('#' . $productId);
        $title = $stock <= 0 ? 'Sản phẩm hết hàng' : 'Sản phẩm sắp hết hàng';
        $content = $stock <= 0
            ? 'Sản phẩm ' . $productName . ' đã hết hàng.'
            : 'Sản phẩm ' . $productName . ' sắp hết hàng, còn ' . $stock . ' sản phẩm.';
        try {
            $this->db->thong_bao->insertOne([
                'ma_thong_bao' => $this->getNextNumericId('thong_bao', 'ma_thong_bao'),
                'loai' => $stock <= 0 ? 'inventory_out' : 'inventory_low',
                'ma_san_pham' => $productId,
                'tieu_de' => $title,
                'noi_dung' => $content,
                'da_doc' => false,
                'created_at' => new \MongoDB\BSON\UTCDateTime(),
                'updated_at' => new \MongoDB\BSON\UTCDateTime(),
            ]);
        } catch (Throwable $e) {
            error_log('inventory notification error: ' . $e->getMessage());
        }
    }

    public function restoreStockForOrder(int $orderId): void {
        $order = $this->db->hoa_don->findOne(['ma_hoa_don' => $orderId]);
        if (!$order || empty($order['da_tru_ton_kho']) || !empty($order['da_hoan_ton_kho']) || !empty($order['da_hoan_kho'])) return;
        $items = iterator_to_array($this->db->chi_tiet_hoa_don->find(['ma_hoa_don' => $orderId]));
        $this->restoreStockForItems($items);
        $this->db->hoa_don->updateOne(['ma_hoa_don' => $orderId], ['$set' => ['da_hoan_ton_kho' => true, 'da_hoan_kho' => true, 'updated_at' => new \MongoDB\BSON\UTCDateTime()]]);
    }

    private function normalizeCustomerTier(int $points): string {
        if ($points >= self::DIAMOND_THRESHOLD) {
            return 'Kim Cuong';
        }
        if ($points >= self::VIP_THRESHOLD) {
            return 'VIP';
        }
        return 'Thuong';
    }

    private function calculateOrderPoints(array $order): int {
        $baseAmount = 0;

        if (isset($order['tam_tinh'])) {
            $baseAmount = max(0, (int)($order['tam_tinh'] ?? 0) - (int)($order['so_tien_giam'] ?? 0));
        }
        if ($baseAmount <= 0) {
            $baseAmount = max(0, (int)($order['tong_tien'] ?? 0) - (int)($order['phi_van_chuyen'] ?? 0));
        }
        if ($baseAmount > 0) {
            $baseAmount = max(0, $baseAmount - (int)($order['tien_giam_diem'] ?? 0));
        }
        if ($baseAmount <= 0) {
            $baseAmount = max(0, (int)($order['tong_tien'] ?? 0));
        }

        return max(0, (int)floor($baseAmount / 10000));
    }

    private function getCustomerAvailablePoints(int $maKh): int {
        if ($maKh <= 0) return 0;
        $kh = $this->db->khach_hang->findOne(['ma_kh' => $maKh]);
        return $kh ? max(0, (int)($kh['diemtl'] ?? 0)) : 0;
    }

    private function videoBonusPoints(int $maKh, array $options = []): int {
        try {
            $rulesFile = __DIR__ . '/../services/RewardRules.php';
            $ledgerFile = __DIR__ . '/RewardLedger.php';
            if (!is_file($rulesFile) || !is_file($ledgerFile)) {
                error_log('loyalty video xu files missing ma_kh=' . $maKh);
                return 0;
            }
            require_once $rulesFile;
            require_once $ledgerFile;
            return RewardRules::pointsFromXu((new RewardLedger($this->db, false))->sumXu($maKh, null, $options));
        } catch (\Throwable $e) {
            error_log('loyalty video xu error ma_kh=' . $maKh . ' ' . get_class($e));
            return 0;
        }
    }

    public function syncLoyaltyForCustomer(int $maKh, array $options = []): void {
        $this->syncCustomerLoyaltyByMaKh($maKh, $options);
    }

    private function syncCustomerLoyaltyByMaKh(int $maKh, array $options = []): void {
        if ($maKh <= 0) return;

        $orders = $this->db->hoa_don->find(['ma_kh' => $maKh], $options);
        $totalPoints = 0;

        foreach ($orders as $order) {
            $daTich = !empty($order['da_tich_diem']) && $order['da_tich_diem'] !== 'false' && $order['da_tich_diem'] !== false;
            $daHoan = !empty($order['da_hoan_diem']) && $order['da_hoan_diem'] !== 'false' && $order['da_hoan_diem'] !== false;
            
            $diemCong = (int)($order['diem_cong'] ?? 0);
            $diemSuDung = (int)($order['diem_su_dung'] ?? 0);

            if ($daTich) {
                $totalPoints += max(0, $diemCong - (int)($order['commerce_revoked_order_points'] ?? 0));
            }
            if (!$daHoan) {
                $totalPoints -= max(0, $diemSuDung - (int)($order['commerce_returned_points'] ?? 0));
            }
        }

        $reviewBonusPoints = $this->db->danh_gia->countDocuments(['ma_kh' => $maKh, 'commerce_reward_revoked' => ['$ne' => true]], $options);
        $totalPoints = max(0, $totalPoints + $reviewBonusPoints + $this->videoBonusPoints($maKh, $options));

        $tier = $this->normalizeCustomerTier($totalPoints);
        
        $this->db->khach_hang->updateOne(
            ['ma_kh' => $maKh],
            ['$set' => [
                'diemtl' => $totalPoints,
                'loaikh' => $tier,
                'updated_at' => new \MongoDB\BSON\UTCDateTime()
            ]], $options
        );
        if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }
    }

    public function syncLoyaltyForOrder(int $orderId, array $options = []): void {
        if ($orderId <= 0) return;

        $order = $this->getOrderById($orderId, null, $options);
        if (!$order) return;

        $maKh = (int)($order['ma_kh'] ?? 0);
        if ($maKh <= 0) return;

        $currentStatus = $this->normalizeOrderStatus($order['trang_thai'] ?? '');
        $alreadyAwarded = !empty($order['da_tich_diem']) && $order['da_tich_diem'] !== 'false';
        $usedPoints = max(0, (int)($order['diem_su_dung'] ?? 0));
        $alreadyRefunded = !empty($order['da_hoan_diem']) && $order['da_hoan_diem'] !== 'false';
        $didChange = false;

        $updateFields = [];

        if ($currentStatus === 'cancelled' && $usedPoints > 0 && !$alreadyRefunded) {
            $updateFields['da_hoan_diem'] = true;
            $didChange = true;
        }

        if ($currentStatus !== 'cancelled' && $usedPoints > 0 && $alreadyRefunded) {
            $updateFields['da_hoan_diem'] = false;
            $didChange = true;
        }

        if ($currentStatus === 'completed' && !$alreadyAwarded) {
            $points = $this->calculateOrderPoints($order);
            $updateFields['diem_cong'] = $points;
            $updateFields['da_tich_diem'] = true;
            $didChange = true;
        }

        if ($currentStatus !== 'completed' && $alreadyAwarded) {
            $updateFields['diem_cong'] = 0;
            $updateFields['da_tich_diem'] = false;
            $didChange = true;
        }

        if ($didChange) {
            $updateFields['updated_at'] = new \MongoDB\BSON\UTCDateTime();
            $this->db->hoa_don->updateOne(
                ['ma_hoa_don' => $orderId],
                ['$set' => $updateFields], $options
            );
            $this->syncCustomerLoyaltyByMaKh($maKh, $options);
        }
    }

    public function getOrderById(int $orderId, ?string $email = null, array $options = []): ?array {
        if ($orderId <= 0) return null;

        $order = $this->db->hoa_don->findOne(['ma_hoa_don' => $orderId], $options);
        if (!$order) return null;
        $order = (array) $order;

        $kh = $this->db->khach_hang->findOne(['ma_kh' => $order['ma_kh']], $options);
        if ($kh) {
            $order['ho_ten'] = $kh['ho_ten'];
            $order['email'] = $kh['email'];
        }

        if ($email !== null && trim($email) !== '') {
            if (strtolower(trim($email)) !== strtolower(trim($order['email'] ?? ''))) {
                return null;
            }
        }

        return $order;
    }

    public function markPaidByTransfer(int $orderId, int $amount, ?string $transactionReference = null, ?string $transferContent = null): array {
        require_once __DIR__.'/../services/CommerceSessionDatabase.php';
        if (!$this->db instanceof CommerceSessionDatabase) {
            $database=method_exists($this->db,'raw')?$this->db->raw():$this->db;
            if ($database instanceof \MongoDB\Database && $orderId>0) {
                require_once __DIR__.'/../services/CommerceAftercare.php';
                try {
                    return (new CommerceAftercare($database))->locked($orderId,function($order,$opts) use($database,$orderId,$amount,$transactionReference,$transferContent) {
                        $database->commerce_payment_guard->updateOne(['_id'=>'references'],['$inc'=>['revision'=>1]],$opts+['upsert'=>true]);
                        return (new self(new CommerceSessionDatabase($database,$opts['session'])))->markPaidByTransfer($orderId,$amount,$transactionReference,$transferContent);
                    });
                } catch (DomainException $e) {return ['ok'=>false,'message'=>'Không tìm thấy đơn hàng hợp lệ.'];}
            }
        }
        if ($orderId <= 0) {
            return ['ok' => false, 'message' => 'Ma don hang khong hop le.'];
        }

        $order = $this->getOrderById($orderId);
        if (!$order) {
            return ['ok' => false, 'message' => 'Khong tim thay don hang.'];
        }

        $paymentMethod = strtolower(trim((string)($order['hinh_thuc_thanh_toan'] ?? 'cod')));
        if ($paymentMethod !== 'bank_transfer_qr') {
            return ['ok' => false, 'message' => 'Don hang khong su dung chuyen khoan QR.'];
        }

        $paymentStatus = $this->normalizePaymentStatus($order['status_thanh_toan'] ?? '');
        if (in_array((string)($order['payment_status'] ?? ''), ['paid','partially_refunded','refunded'], true)) $paymentStatus='paid';
        if ($paymentStatus === 'paid') {
            return [
                'ok' => true,
                'message' => 'Don hang da duoc thanh toan truoc do.',
                'already_paid' => true,
                'order_id' => $orderId,
            ];
        }

        $orderStatus = $this->normalizeOrderStatus($order['trang_thai'] ?? '');

        $expectedAmount = (int)($order['tong_tien'] ?? 0);
        if ($amount !== $expectedAmount || $expectedAmount <= 0) {
            return [
                'ok' => false,
                'message' => $amount < $expectedAmount
                    ? 'Số tiền chuyển khoản còn thiếu; đơn hàng vẫn chờ đối soát.'
                    : 'Số tiền chuyển khoản lớn hơn số tiền đơn hàng; cần quản trị viên đối soát.',
                'expected_amount' => $expectedAmount,
                'received_amount' => $amount,
            ];
        }

        $transactionReference = trim((string)($transactionReference ?? ''));
        if ($transactionReference !== '') {
            $usedTransaction = $this->db->hoa_don->findOne([
                'ma_hoa_don' => ['$ne' => $orderId],
                '$or' => [
                    ['transaction_id' => $transactionReference],
                    ['ghi_chu_thanh_toan' => $transactionReference],
                ],
            ]);
            if ($usedTransaction) {
                return ['ok' => false, 'message' => 'Giao dịch này đã được dùng để đối soát một đơn hàng khác.'];
            }
        }

        if ($orderStatus==='cancelled') return $this->recordLateCancelledPayment($order,$transactionReference);

        try {
            $updateHoaDon = [
                'status_thanh_toan' => 'Đã thanh toán',
                'payment_status' => 'paid',
                'payment_time' => date('Y-m-d H:i:s'),
                'updated_at' => new \MongoDB\BSON\UTCDateTime()
            ];

            if ($orderStatus === 'pending') {
                $updateHoaDon['trang_thai'] = 'Đã xác nhận';
                $updateHoaDon['trang_thai_normalized'] = 'confirmed';
            }

            if ($transactionReference !== '') {
                $updateHoaDon['transaction_id'] = $transactionReference;
                $updateHoaDon['ghi_chu_thanh_toan'] = $transactionReference;
            } elseif ($transferContent !== null && $transferContent !== '') {
                $updateHoaDon['ghi_chu_thanh_toan'] = $transferContent;
            }

            $this->db->hoa_don->updateOne(['ma_hoa_don' => $orderId], ['$set' => $updateHoaDon]);
            $this->db->chi_tiet_hoa_don->updateMany(['ma_hoa_don' => $orderId], ['$set' => ['status_thanh_toan' => 'Đã thanh toán']]);
            if (($updateHoaDon['trang_thai_normalized'] ?? '') === 'confirmed') {
                $updatedOrder = (array)($this->db->hoa_don->findOne(['ma_hoa_don' => $orderId]) ?? $order);
                $this->recordAdminOrderNotification($orderId, 'confirmed', $updatedOrder);
            }

            return [
                'ok' => true,
                'message' => 'Da cap nhat don hang thanh cong.',
                'order_id' => $orderId,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function updateVnpayPaymentStatus(int $orderId, string $status, ?string $transactionId = null, ?string $payDate = null, ?string $responseMessage = null): array {
        require_once __DIR__.'/../services/CommerceSessionDatabase.php';
        if (!$this->db instanceof CommerceSessionDatabase) {
            $database=method_exists($this->db,'raw')?$this->db->raw():$this->db;
            if ($database instanceof \MongoDB\Database && $orderId>0) {
                require_once __DIR__.'/../services/CommerceAftercare.php';
                try {
                    return (new CommerceAftercare($database))->locked($orderId,function($order,$opts) use($database,$orderId,$status,$transactionId,$payDate,$responseMessage) {
                        $database->commerce_payment_guard->updateOne(['_id'=>'references'],['$inc'=>['revision'=>1]],$opts+['upsert'=>true]);
                        return (new self(new CommerceSessionDatabase($database,$opts['session'])))->updateVnpayPaymentStatus($orderId,$status,$transactionId,$payDate,$responseMessage);
                    });
                } catch (DomainException $e) {return ['ok'=>false,'message'=>'Không tìm thấy đơn hàng hợp lệ.'];}
            }
        }
        if ($orderId <= 0) {
            return ['ok' => false, 'message' => 'Mã đơn hàng không hợp lệ.'];
        }

        $status = strtolower(trim($status));
        if (!in_array($status, ['paid', 'failed', 'cancelled'], true)) {
            return ['ok' => false, 'message' => 'Trạng thái thanh toán VNPAY không hợp lệ.'];
        }

        $order = $this->getOrderById($orderId);
        if (!$order) {
            return ['ok' => false, 'message' => 'Không tìm thấy đơn hàng.'];
        }

        $paymentMethod = strtolower(trim((string)($order['hinh_thuc_thanh_toan'] ?? '')));
        if ($paymentMethod === '') {
            $paymentMethod = strtolower(trim((string)($order['payment_method'] ?? '')));
        }
        if ($paymentMethod !== 'vnpay') {
            return ['ok' => false, 'message' => 'Đơn hàng không sử dụng phương thức VNPAY.'];
        }

        $currentPaymentStatus = $this->normalizePaymentStatus($order['payment_status'] ?? ($order['status_thanh_toan'] ?? ''));

        $updateData = [
            'updated_at' => new \MongoDB\BSON\UTCDateTime(),
        ];

        if ($transactionId !== null && $transactionId !== '') {
            $updateData['transaction_id'] = (string)$transactionId;
            $updateData['ghi_chu_thanh_toan'] = 'VNPAY Ref: ' . $transactionId;
        }

        if ($payDate !== null && $payDate !== '') {
            $updateData['payment_time'] = (string)$payDate;
        }

        if ($responseMessage !== null && $responseMessage !== '') {
            $updateData['vnpay_response_message'] = (string)$responseMessage;
        }

        if ($status === 'paid') {
            if (in_array((string)($order['payment_status'] ?? ''), ['partially_refunded','refunded'], true)) {
                return ['ok'=>true,'already_paid'=>true,'order_id'=>$orderId,'message'=>'Giữ nguyên khoản thanh toán đã được đối soát.'];
            }
            if ($currentPaymentStatus === 'paid') {
                return [
                    'ok' => true,
                    'message' => 'Đơn hàng đã được thanh toán thành công trước đó.',
                    'already_paid' => true,
                    'order_id' => $orderId,
                ];
            }
            if ($transactionId && $this->db->hoa_don->findOne(['ma_hoa_don'=>['$ne'=>$orderId],'transaction_id'=>(string)$transactionId])) {
                return ['ok'=>false,'message'=>'Giao dịch này đã được dùng để đối soát một đơn hàng khác.'];
            }
            if ($this->normalizeOrderStatus($order['trang_thai'] ?? '')==='cancelled') return $this->recordLateCancelledPayment($order,(string)$transactionId);

            $updateData['status_thanh_toan'] = 'Đã thanh toán';
            $updateData['payment_status'] = 'paid';

            $orderStatus = $this->normalizeOrderStatus($order['trang_thai'] ?? '');
            if ($orderStatus === 'pending') {
                $updateData['trang_thai'] = 'Đã xác nhận';
                $updateData['trang_thai_normalized'] = 'confirmed';
            }

            $this->db->hoa_don->updateOne(['ma_hoa_don' => $orderId], ['$set' => $updateData]);
            $this->db->chi_tiet_hoa_don->updateMany(['ma_hoa_don' => $orderId], ['$set' => ['status_thanh_toan' => 'Đã thanh toán']]);

            $updatedOrder = (array)($this->db->hoa_don->findOne(['ma_hoa_don' => $orderId]) ?? $order);
            if (($updateData['trang_thai_normalized'] ?? '') === 'confirmed') {
                $this->recordAdminOrderNotification($orderId, 'confirmed', $updatedOrder);
            }

            return [
                'ok' => true,
                'message' => 'Thanh toán VNPAY thành công.',
                'order_id' => $orderId,
            ];
        } else {
            if (in_array(strtolower((string)($order['payment_status'] ?? '')),['paid','partially_refunded','refunded'],true)) {
                return ['ok'=>true,'already_paid'=>true,'order_id'=>$orderId,'message'=>'Giữ nguyên khoản thanh toán đã được đối soát.'];
            }
            $updateData['payment_status'] = $status === 'cancelled' ? 'cancelled' : 'failed';
            $updateData['status_thanh_toan'] = $status === 'cancelled' ? 'Thanh toán đã hủy' : 'Thanh toán thất bại';

            $this->db->hoa_don->updateOne(['ma_hoa_don' => $orderId], ['$set' => $updateData]);

            return [
                'ok' => false,
                'message' => $responseMessage ?: 'Thanh toán VNPAY không thành công.',
                'order_id' => $orderId,
            ];
        }
    }

    /** An authenticated payment arriving after cancellation must not revive stock/order fulfilment. */
    private function recordLateCancelledPayment(array $order,string $reference): array {
        $id=(int)$order['ma_hoa_don'];$now=new \MongoDB\BSON\UTCDateTime();
        $event=['action'=>'late_payment','actor_id'=>'payment_callback','actor_role'=>'system','actor_name'=>'Hệ thống đối soát',
            'at'=>$now,'note'=>'Thanh toán đến sau khi đơn đã hủy; giữ nguyên hủy và chờ nhân viên hoàn tiền.'];
        $this->db->hoa_don->updateOne(['ma_hoa_don'=>$id],['$set'=>['payment_status'=>'paid','status_thanh_toan'=>'Đã thanh toán',
            'transaction_id'=>$reference,'payment_time'=>date('Y-m-d H:i:s'),'refund_status'=>'pending','updated_at'=>$now],
            '$push'=>['order_history'=>$event]]);
        $this->db->order_aftercare->updateOne(['_id'=>'cancel:'.$id],['$setOnInsert'=>['order_id'=>$id,'customer_id'=>(int)$order['ma_kh'],
            'kind'=>'cancellation','status'=>'refund_pending','reason'=>'Thanh toán đến sau khi hủy đơn','description'=>$event['note'],
            'items'=>[],'refund_amount'=>(int)$order['tong_tien'],'created_at'=>$now,'updated_at'=>$now,'history'=>[$event]]],['upsert'=>true]);
        return ['ok'=>true,'order_id'=>$id,'refund_pending'=>true,'message'=>'Đã ghi nhận thanh toán đến sau khi hủy đơn. Đơn vẫn đã hủy và chờ nhân viên hoàn tiền.'];
    }

    public function taoDonHang(array $payload): int {
        require_once __DIR__ . '/../services/CommerceSessionDatabase.php';
        if ($this->db instanceof CommerceSessionDatabase) return $this->createOrderInTransaction($payload);
        $database=method_exists($this->db,'raw')?$this->db->raw():$this->db;
        if (!$database instanceof \MongoDB\Database) return $this->createOrderInTransaction($payload);
        $email=strtolower(trim((string)($payload['email'] ?? '')));
        $key=(string)($payload['checkout_key'] ?? bin2hex(random_bytes(16)));
        if ($email==='' || !preg_match('/^[a-f0-9]{32,64}$/D',$key)) throw new InvalidArgumentException('Phiên đặt hàng không hợp lệ.');
        $checkoutId=hash('sha256',$email.':'.$key);
        $session=$database->getManager()->startSession();
        try {
            $result=0;$events=[];$created=false;
            \MongoDB\with_transaction($session,function() use ($database,$session,$payload,$checkoutId,&$result,&$events,&$created) {
                $events=[];$created=false;
                $opts=['session'=>$session];
                // Serialize numeric legacy ID allocation and points/stock reservations across checkouts.
                $database->commerce_checkout_guard->updateOne(['_id'=>'orders'],['$inc'=>['revision'=>1]],$opts+['upsert'=>true]);
                $existing=$database->commerce_checkout_keys->findOne(['_id'=>$checkoutId],$opts);
                if ($existing) {$result=(int)$existing['order_id'];return;}
                $model=new self(new CommerceSessionDatabase($database,$session));
                $id=$model->createOrderInTransaction($payload);
                $events=$model->committedStockEvents;$created=true;
                $database->commerce_checkout_keys->insertOne(['_id'=>$checkoutId,'order_id'=>$id,'created_at'=>new \MongoDB\BSON\UTCDateTime()],$opts);
                $result=$id;
            },['writeConcern'=>new \MongoDB\Driver\WriteConcern('majority')]);
            foreach ($events as $event) $this->emitStockEdge(...$event);
            if ($created) {
                require_once __DIR__.'/../services/InteractionLogger.php';
                foreach ($database->chi_tiet_hoa_don->find(['ma_hoa_don'=>$result]) as $line) {
                    try {InteractionLogger::logPurchase((string)$line['ma_san_pham'],(int)$database->hoa_don->findOne(['ma_hoa_don'=>$result])['ma_kh'],$result,(int)$line['so_luong']);}
                    catch (Throwable $e) {error_log('Committed purchase interaction: '.get_class($e));}
                }
            }
            return $result;
        } finally {$session->endSession();}
    }

    private function createOrderInTransaction(array $payload): int {
        $email = trim((string)($payload['email'] ?? ''));
        $hoTenMacDinh = trim((string)($payload['ho_ten_mac_dinh'] ?? ''));
        $tenNguoiNhan = trim((string)($payload['ten_nguoi_nhan'] ?? ''));
        $sdtNguoiNhan = trim((string)($payload['sdt_nguoi_nhan'] ?? ''));
        $diaChiGiaoHang = trim((string)($payload['dia_chi_giao_hang'] ?? ''));
        $hinhThucThanhToan = trim((string)($payload['hinh_thuc_thanh_toan'] ?? 'cod'));
        $phiVanChuyen = max(0, (int)($payload['phi_van_chuyen'] ?? 30000));
        $tamTinhInput = max(0, (int)($payload['tam_tinh'] ?? 0));
        $soTienGiam = max(0, (int)($payload['so_tien_giam'] ?? 0));
        $maVoucher = isset($payload['ma_voucher']) && $payload['ma_voucher'] !== null ? (int)$payload['ma_voucher'] : null;
        $maGiamGia = trim((string)($payload['ma_giam_gia'] ?? ''));
        require_once __DIR__ . '/../services/TierVoucher.php';
        $tierVoucher = TierVoucher::isCode($maGiamGia) ? new TierVoucher($this->db) : null;
        $tierReservation = $tierVoucher ? bin2hex(random_bytes(16)) : null;
        $diemSuDung = max(0, (int)($payload['diem_su_dung'] ?? 0));
        $tienGiamDiemInput = max(0, (int)($payload['tien_giam_diem'] ?? 0));
        $checkoutItems = $payload['checkout_items'] ?? [];

        if ($email === '' || !is_array($checkoutItems) || empty($checkoutItems)) {
            throw new InvalidArgumentException('Du lieu dat hang khong hop le.');
        }

        $maKh = $this->getOrCreateKhachHangId($email, $hoTenMacDinh);
        $lineItems = [];
        $subtotal = 0;
        $applyLiveOffers = !empty($payload['apply_live_offers']);
        // Chỉ luồng giỏ web đặt cờ này; đơn của ChatAgent đi đúng đường cũ.
        $mascotOwner = !empty($payload['apply_mascot_live']) ? trim((string)($payload['mascot_owner'] ?? $maKh)) : '';
        $mascotLines = [];

        foreach ($checkoutItems as $maSanPham => $soLuongRaw) {
            $maSanPham = trim((string)$maSanPham);
            if ($maSanPham === '') continue;

            $soLuong = max(1, (int)$soLuongRaw);
            if ($mascotOwner !== '') {
                $linePricing = $this->fetchProductPricing($maSanPham, $applyLiveOffers ? $soLuong : 0, $mascotOwner, $soLuong);
                $donGia = (int)$linePricing['effective_price'];
                if (!empty($linePricing['is_mascot_live'])) {
                    $mascotLines[] = ['hold_id' => (string)$linePricing['mascot_hold_id'], 'qty' => $soLuong];
                }
            } else {
                $donGia = $this->fetchProductPrice($maSanPham, $applyLiveOffers ? $soLuong : 0);
            }
            $lineTotal = $donGia * $soLuong;
            $subtotal += $lineTotal;

            $lineItems[] = [
                'ma_san_pham' => $maSanPham,
                'so_luong' => $soLuong,
                'don_gia' => $donGia,
            ];
        }

        if (empty($lineItems)) {
            throw new RuntimeException('Khong co san pham hop le de tao hoa don.');
        }
        if ($tamTinhInput>0 && $subtotal !== $tamTinhInput) {
            throw new RuntimeException('Giá sản phẩm trong phiên live vừa thay đổi. Vui lòng kiểm tra lại giỏ hàng.');
        }

        $tamTinh = $subtotal;
        if ($maVoucher !== null && $maVoucher>0) {
            require_once __DIR__.'/Voucher.php';
            $validated=(new Voucher($this->db))->validateForCheckout($maGiamGia,$subtotal);
            if (empty($validated['ok']) || (int)($validated['voucher']['ma_voucher'] ?? 0)!==$maVoucher
                || (int)($validated['discount'] ?? 0)!==$soTienGiam) throw new RuntimeException('Voucher đã thay đổi hoặc không còn khả dụng. Vui lòng kiểm tra lại.');
        }
        $soTienGiam = min($tamTinh, $soTienGiam);
        $availablePoints = $this->getCustomerAvailablePoints($maKh);
        $maxDiscountableAmount = max(0, $tamTinh - $soTienGiam);
        $maxPointsByAmount = (int)floor($maxDiscountableAmount / self::POINT_VALUE_VND);
        $diemSuDung = min($diemSuDung, $availablePoints, $maxPointsByAmount);
        $tienGiamDiem = min($maxDiscountableAmount, $diemSuDung * self::POINT_VALUE_VND);
        $tongTien = max(0, $tamTinh - $soTienGiam - $tienGiamDiem) + $phiVanChuyen;
        
        $maHoaDonMoi = $this->getNextNumericId('hoa_don', 'ma_hoa_don');
        $statusThanhToan = $hinhThucThanhToan === 'bank_transfer_qr'
            ? 'Chờ chuyển khoản'
            : ($hinhThucThanhToan === 'vnpay' ? 'Chờ thanh toán VNPAY' : 'Chưa thanh toán');
        $orderStatus = 'Chờ xử lý';
        $stockReserved = $this->reserveStockForItems($lineItems);
        if (!$stockReserved) {
            throw new RuntimeException($this->lastStockError !== '' ? $this->lastStockError : 'Một số sản phẩm đã hết hàng hoặc không đủ số lượng tồn kho.');
        }

        $dataHoaDon = [
            'ma_hoa_don' => $maHoaDonMoi,
            'ma_kh' => $maKh,
            'ten_nguoi_nhan' => $tenNguoiNhan,
            'sdt_nguoi_nhan' => $sdtNguoiNhan,
            'dia_chi_giao_hang' => $diaChiGiaoHang,
            'phi_van_chuyen' => $phiVanChuyen,
            'tam_tinh' => $tamTinh,
            'so_tien_giam' => $soTienGiam,
            'ma_giam_gia' => ($maGiamGia !== '' ? $maGiamGia : null),
            'ma_voucher' => $maVoucher,
            'tong_tien' => $tongTien,
            'hinh_thuc_thanh_toan' => $hinhThucThanhToan,
            'payment_method' => strtoupper($hinhThucThanhToan),
            'payment_status' => 'pending',
            'transaction_id' => null,
            'payment_time' => null,
            'status_thanh_toan' => $statusThanhToan,
            'diem_cong' => 0,
            'da_tich_diem' => false,
            'diem_su_dung' => $diemSuDung,
            'tien_giam_diem' => $tienGiamDiem,
            'da_hoan_diem' => false,
            'trang_thai' => $orderStatus,
            'trang_thai_normalized' => 'pending',
            'payment_expires_at' => $hinhThucThanhToan === 'vnpay' ? new \MongoDB\BSON\UTCDateTime((time() + 900) * 1000) : ($hinhThucThanhToan === 'bank_transfer_qr' ? new \MongoDB\BSON\UTCDateTime((time() + 86400) * 1000) : null),
            'da_tru_ton_kho' => true,
            'da_hoan_ton_kho' => false,
            'da_hoan_kho' => false,
            'ngay_dat' => new \MongoDB\BSON\UTCDateTime(),
            'analytics_sid' => (isset($payload['analytics_sid']) && is_string($payload['analytics_sid']) && preg_match('/^[a-f0-9]{64}$/', $payload['analytics_sid'])) ? $payload['analytics_sid'] : null,
        ];

        $tierReserved = false;
        $orderInsertStarted = false;
        $mascotCommitStarted = false;
        try {
            if ($mascotLines) {
                $mascotCommitStarted = true;
                $this->commitMascotLines($mascotLines, $mascotOwner, $maHoaDonMoi, $hinhThucThanhToan);
            }
            if ($tierVoucher) {
                $tierReserved = $tierVoucher->reserve($maGiamGia, $maKh, $tamTinh, $soTienGiam, $tierReservation);
                if (!$tierReserved) throw new RuntimeException('Voucher lên hạng đã hết hạn, đã dùng hoặc không thuộc tài khoản này.');
                $dataHoaDon['tier_voucher_reservation'] = $tierReservation;
            }
            // 1. Lưu hóa đơn
            $orderInsertStarted = true;
            $this->db->hoa_don->insertOne($dataHoaDon);

            // 2. Lưu chi tiết hóa đơn
            require_once dirname(__DIR__) . '/services/InteractionLogger.php';
            foreach ($lineItems as $item) {
                $idCt = $this->getNextNumericId('chi_tiet_hoa_don', 'id');
                $this->db->chi_tiet_hoa_don->insertOne([
                    'id' => $idCt,
                    'ma_hoa_don' => $maHoaDonMoi,
                    'ma_san_pham' => $item['ma_san_pham'],
                    'so_luong' => $item['so_luong'],
                    'don_gia' => $item['don_gia'],
                    'status_thanh_toan' => $statusThanhToan,
                    'hinh_thuc_thanh_toan' => $hinhThucThanhToan,
                ]);

                // Phase B: Unified Interaction Logging
                if (!$this->db instanceof CommerceSessionDatabase) InteractionLogger::logPurchase($item['ma_san_pham'], $maKh, $maHoaDonMoi, (int)($item['so_luong'] ?? 1));
            }

            // 3. Cập nhật Voucher
            if ($maVoucher !== null && $maVoucher > 0) {
                if (!(new Voucher($this->db))->consumeVoucher($maVoucher)) throw new RuntimeException('Voucher đã hết lượt sử dụng. Vui lòng kiểm tra lại.');
            }

            // 4. Đồng bộ điểm Loyalty
            $this->syncCustomerLoyaltyByMaKh($maKh);
            $this->recordAdminOrderNotification(
                $maHoaDonMoi,
                $hinhThucThanhToan === 'bank_transfer_qr' ? 'new_qr' : ($hinhThucThanhToan === 'vnpay' ? 'new_vnpay' : 'new_cod'),
                $dataHoaDon
            );

            return $maHoaDonMoi;

        } catch (Throwable $e) {
            if ($tierReserved) {
                try {
                    if (!$orderInsertStarted || !$this->db->hoa_don->findOne(['tier_voucher_reservation' => $tierReservation])) {
                        $tierVoucher->release($tierReservation);
                    }
                } catch (Throwable $lookupError) {
                    error_log('Tier voucher reservation outcome unknown: ' . get_class($lookupError));
                }
            }
            $this->restoreStockForItems($lineItems);
            if ($mascotCommitStarted) {
                try {
                    // Đơn lỗi phía server: trả hold về trạng thái trước commit để khách vẫn giữ suất đến expires_at.
                    LiveOffer::mascotStore($this->db)->unbindOrder($maHoaDonMoi);
                } catch (Throwable $releaseError) {
                    error_log('Mascot slot unbind after failed order: ' . get_class($releaseError));
                }
            }
            throw $e;
        }
    }

    public function cancelExpiredQrOrders(int $ttlHours = 24): int {
        $deadline = new \MongoDB\BSON\UTCDateTime((time() - max(1, $ttlHours) * 3600) * 1000);
        $cursor = $this->db->hoa_don->find([
            'hinh_thuc_thanh_toan' => 'bank_transfer_qr',
            'status_thanh_toan' => ['$in' => ['Chờ chuyển khoản', 'Cho chuyen khoan', 'Chưa thanh toán', 'Chua thanh toan', 'pending']],
            'trang_thai' => ['$in' => ['Chờ xử lý', 'Chờ thanh toán', 'Cho thanh toan', 'Cho xu ly']],
            'ngay_dat' => ['$lt' => $deadline],
        ]);

        $count = 0;
        foreach ($cursor as $order) {
            $orderId = (int)($order['ma_hoa_don'] ?? 0);
            if ($orderId <= 0) continue;
            require_once __DIR__ . '/../services/CommerceAftercare.php';
            $ok=(new CommerceAftercare($this->db))->transition($orderId,'cancelled',
                'Quá hạn thanh toán QR', ['role'=>'system','id'=>'payment_expiry','name'=>'Hệ thống']);
            if ($ok) {
                $this->recordAdminOrderNotification($orderId,'cancelled',(array)$order);
                $count++;
            }
        }
        return $count;
    }

    public function cancelExpiredVnpayOrders(int $ttlMinutes = 15): int {
        $deadline = new \MongoDB\BSON\UTCDateTime((time() - max(5, $ttlMinutes) * 60) * 1000);
        $cursor = $this->db->hoa_don->find([
            'hinh_thuc_thanh_toan' => 'vnpay',
            'status_thanh_toan' => ['$in' => ['Chờ thanh toán VNPAY', 'Chưa thanh toán', 'pending', 'Thanh toán thất bại', 'Thanh toán đã hủy']],
            'payment_status' => ['$in' => ['pending', 'failed', 'cancelled']],
            'trang_thai' => ['$in' => ['Chờ xử lý', 'Chờ thanh toán', 'Cho thanh toan', 'Cho xu ly']],
            'ngay_dat' => ['$lt' => $deadline],
        ]);

        $count = 0;
        foreach ($cursor as $order) {
            $orderId = (int)($order['ma_hoa_don'] ?? 0);
            if ($orderId <= 0) continue;
            require_once __DIR__ . '/../services/CommerceAftercare.php';
            $ok=(new CommerceAftercare($this->db))->transition($orderId,'cancelled',
                'Quá hạn thanh toán VNPAY', ['role'=>'system','id'=>'payment_expiry','name'=>'Hệ thống']);
            if ($ok) {
                $this->recordAdminOrderNotification($orderId,'cancelled',(array)$order);
                $count++;
            }
        }
        return $count;
    }

}
