<?php
require_once __DIR__ . '/../services/StaffIdentity.php';
require_once __DIR__ . '/../services/ProductReviewReward.php';

class DanhGia {
    // Reuse the unfiltered read within one model/request for page and star stats.
    private array $reviewReadCache = [];
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    private function getNextNumericId(string $collection, string $column): int {
        $lastDoc = $this->db->{$collection}->findOne([], ['sort' => [$column => -1]]);
        return $lastDoc ? (int)$lastDoc[$column] + 1 : 1;
    }

    private function productIdCandidates(string $productId): array {
        return $this->scalarIdCandidates($productId);
    }

    private function productFilter(string $productId): array {
        $ids = $this->productIdCandidates($productId);
        return ['$or' => [
            ['ma_san_pham' => ['$in' => $ids]],
            ['id' => ['$in' => $ids]],
        ]];
    }

    private function orderItemProductFilter(string $productId): array {
        $ids = $this->productIdCandidates($productId);
        return ['$or' => [
            ['ma_san_pham' => ['$in' => $ids]],
            ['id_san_pham' => ['$in' => $ids]],
            ['product_id' => ['$in' => $ids]],
        ]];
    }

    private function scalarIdCandidates($value): array {
        $value = trim((string)($value ?? ''));
        if ($value === '') return [];
        $ids = [$value];
        if (ctype_digit($value)) {
            $numericId = (int)$value;
            // Keep both BSON types, without truncating decimal or out-of-range IDs.
            if ((string)$numericId === (ltrim($value, '0') ?: '0')) {
                $ids[] = $numericId;
            }
        }
        return $ids;
    }

    private function orderItemIdFromDetail(array $detail): string {
        foreach (['ma_chi_tiet_hoa_don', 'id_chi_tiet_hoa_don', 'idChiTietHoaDon', 'order_item_id', 'id'] as $field) {
            if (isset($detail[$field]) && trim((string)$detail[$field]) !== '') {
                return trim((string)$detail[$field]);
            }
        }
        return '';
    }

    private function orderIdFromReview(array $review): string {
        foreach (['ma_hoa_don', 'idHoaDon', 'order_id'] as $field) {
            if (isset($review[$field]) && trim((string)$review[$field]) !== '') {
                return trim((string)$review[$field]);
            }
        }
        return '';
    }

    private function orderItemIdFromReview(array $review): string {
        foreach (['ma_chi_tiet_hoa_don', 'idChiTietHoaDon', 'order_item_id'] as $field) {
            if (isset($review[$field]) && trim((string)$review[$field]) !== '') {
                return trim((string)$review[$field]);
            }
        }
        return '';
    }

    public function reviewPurchaseKey(string $orderId, string $orderItemId): string {
        return $orderId !== '' && $orderItemId !== ''
            ? 'purchase:' . hash('sha256', json_encode([$orderId, $orderItemId], JSON_THROW_ON_ERROR))
            : '';
    }

    private function visibleFilter(string $productId): array {
        return [
            '$and' => [
                $this->productFilter($productId),
                $this->visibleStatusClause(),
            ],
        ];
    }

    private function visibleStatusClause(): array {
        return ['$or' => [
            ['trang_thai' => ['$exists' => false]],
            ['trang_thai' => 'hien_thi'],
            ['trang_thai' => 'active'],
        ]];
    }

    private function normalizeReviewImages($images): array {
        if ($images instanceof Traversable) {
            $images = iterator_to_array($images, false);
        }
        return is_array($images)
            ? array_values(array_filter($images, static fn($path): bool => is_string($path) && trim($path) !== ''))
            : [];
    }

    private function normalizeOrderStatus($status): string {
        $raw = trim((string)($status ?? ''));
        $normalized = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);
        $normalized = str_replace(['_', '-'], ' ', $normalized);
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?: $normalized;
        $map = [
            'chờ xử lý' => 'pending',
            'cho xu ly' => 'pending',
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
            'cancelled' => 'cancelled',
            'canceled' => 'cancelled',
        ];
        return $map[$normalized] ?? $normalized;
    }
    #
    private function normalizeReviewDate(array &$review, string $field = 'ngay_danh_gia'): void {
        if (!empty($review[$field]) && $review[$field] instanceof \MongoDB\BSON\UTCDateTime) {
            $review[$field] = $review[$field]->toDateTime()
                ->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))
                ->format('Y-m-d H:i:s');
        }
    }

    private function normalizeShopReply($reply, array $legacy = []): ?array {
        if (is_object($reply)) {
            $reply = (array)$reply;
        }
        if (is_array($reply) && trim((string)($reply['noi_dung'] ?? '')) !== '') {
            if (!empty($reply['ngay_phan_hoi']) && $reply['ngay_phan_hoi'] instanceof \MongoDB\BSON\UTCDateTime) {
                $reply['ngay_phan_hoi'] = $reply['ngay_phan_hoi']->toDateTime()
                    ->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))
                    ->format('Y-m-d H:i:s');
            }
            return $reply;
        }

        $content = trim((string)($legacy['phan_hoi'] ?? ''));
        if ($content === '') {
            return null;
        }
        return [
            'noi_dung' => $content,
            'ngay_phan_hoi' => $legacy['ngay_phan_hoi'] ?? null,
            'ma_nhan_vien' => $legacy['ma_nv_phan_hoi'] ?? null,
        ];
    }

    /**
     * Badge "Đã mua hàng" chỉ được bật khi review liên kết được tới đúng khách,
     * đơn hoàn thành và đúng dòng sản phẩm. Không tin cờ da_mua_hang lưu sẵn.
     */
    private function isVerifiedPurchaseReview(array $review, string $productId, ?array $evidence = null): bool {
        $customerId = $review['ma_khach_hang'] ?? $review['ma_kh'] ?? null;
        $orderId = $this->orderIdFromReview($review);
        $orderItemId = $this->orderItemIdFromReview($review);
        $customerIds = $this->scalarIdCandidates($customerId);
        $orderIds = $this->scalarIdCandidates($orderId);
        $orderItemIds = $this->scalarIdCandidates($orderItemId);
        if ($customerIds === [] || $orderIds === [] || $orderItemIds === []) {
            return false;
        }

        if ($evidence === null) {
        $order = $this->db->hoa_don->findOne([
            '$and' => [
                ['ma_hoa_don' => ['$in' => $orderIds]],
                ['$or' => [
                    ['ma_kh' => ['$in' => $customerIds]],
                    ['ma_khach_hang' => ['$in' => $customerIds]],
                ]],
            ],
        ], ['projection' => ['ma_hoa_don' => 1, 'trang_thai' => 1, 'trang_thai_normalized' => 1]]);
        } else {
            $order = null;
            foreach ($evidence['orders'] as $row) {
                $row = (array)$row;
                if ($this->docMatchesProduct($row,['ma_hoa_don'],$orderIds)
                    && $this->docMatchesProduct($row,['ma_kh','ma_khach_hang'],$customerIds)) { $order=$row; break; }
            }
        }
        if (!$order) {
            return false;
        }
        if (!$this->isCompletedOrder((array)$order)) {
            return false;
        }

        if ($evidence === null) {
        $orderItem = $this->db->chi_tiet_hoa_don->findOne([
            '$and' => [
                ['$or' => [
                    ['ma_chi_tiet_hoa_don' => ['$in' => $orderItemIds]],
                    ['id_chi_tiet_hoa_don' => ['$in' => $orderItemIds]],
                    ['idChiTietHoaDon' => ['$in' => $orderItemIds]],
                    ['order_item_id' => ['$in' => $orderItemIds]],
                    ['id' => ['$in' => $orderItemIds]],
                ]],
                ['ma_hoa_don' => ['$in' => $orderIds]],
                $this->orderItemProductFilter($productId),
            ],
        ], ['projection' => ['ma_san_pham' => 1, 'id_san_pham' => 1, 'product_id' => 1]]);
        } else {
            $orderItem = null;
            foreach ($evidence['items'] as $row) {
                $row = (array)$row;
                if ($this->docMatchesProduct($row,['ma_chi_tiet_hoa_don','id_chi_tiet_hoa_don','idChiTietHoaDon','order_item_id','id'],$orderItemIds)
                    && $this->docMatchesProduct($row,['ma_hoa_don'],$orderIds)
                    && $this->docMatchesProduct($row,['ma_san_pham','id_san_pham','product_id'],$this->productIdCandidates($productId))) { $orderItem=$row; break; }
            }
        }

        return $orderItem !== null && $this->matchesIdCandidates(
            $orderItem['ma_san_pham'] ?? $orderItem['id_san_pham'] ?? $orderItem['product_id'] ?? null,
            $this->productIdCandidates($productId)
        );
    }

    private function isCompletedOrder(array $order): bool {
        $status = trim((string)($order['trang_thai'] ?? ''));
        return $this->normalizeOrderStatus($status !== '' ? $status : ($order['trang_thai_normalized'] ?? '')) === 'completed';
    }

    public function resolveCustomerByEmail(string $email, string $defaultName = 'Khách hàng', bool $createIfMissing = true): ?array {
        $email = trim($email);
        if ($email === '') return null;

        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i');
        $customer = $this->db->khach_hang->findOne(['email' => $regex]);
        if ($customer) return (array)$customer;
        if (!$createIfMissing) return null;

        $id = $this->getNextNumericId('khach_hang', 'ma_kh');
        $payload = [
            'ma_kh' => $id,
            'ho_ten' => trim($defaultName) !== '' ? $defaultName : 'Khách hàng',
            'email' => $email,
            'created_at' => new \MongoDB\BSON\UTCDateTime(),
            'updated_at' => new \MongoDB\BSON\UTCDateTime(),
        ];
        $this->db->khach_hang->insertOne($payload);
        if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }
        return $payload;
    }

    private function collectReviewsByProduct(string $productId, array $filters = []): array {
        $productId = trim((string)$productId);
        if ($productId === '') return [];

        $star = (int)($filters['star'] ?? 0);
        $hasImage = !empty($filters['has_image']);
        $unfiltered = ($star < 1 || $star > 5) && !$hasImage;
        if ($unfiltered && array_key_exists($productId, $this->reviewReadCache)) {
            return $this->reviewReadCache[$productId];
        }

        $newFilter = $this->visibleFilter($productId);
        if ($star >= 1 && $star <= 5) {
            $newFilter['$and'][] = ['so_sao' => $star];
        }
        if ($hasImage) {
            $newFilter['$and'][] = ['hinh_anh.0' => ['$exists' => true]];
        }

        $items = [];
        foreach ($this->db->danh_gia_san_pham->find($newFilter, ['sort' => ['ngay_danh_gia' => -1, 'ma_danh_gia' => -1]]) as $doc) {
            $review = (array)$doc;
            $this->normalizeReviewDate($review);
            $review['ma_khach_hang'] = $review['ma_khach_hang'] ?? ($review['ma_kh'] ?? null);
            $review['ten_khach_hang'] = $review['ten_khach_hang'] ?? 'Khách hàng';
            $review['hinh_anh'] = $this->normalizeReviewImages($review['hinh_anh'] ?? null);
            if ($hasImage && $review['hinh_anh'] === []) continue;
            $review['phan_hoi_shop'] = $this->normalizeShopReply($review['phan_hoi_shop'] ?? null);
            $review['_source'] = 'danh_gia_san_pham';
            $items[] = $review;
        }

        $legacyFilter = [
            '$and' => [
                $this->productFilter($productId),
                $this->visibleStatusClause(),
            ],
        ];
        if ($star >= 1 && $star <= 5) {
            $legacyFilter['$and'][] = ['so_sao' => $star];
        }
        if ($hasImage) {
            $legacyFilter['$and'][] = ['hinh_anh.0' => ['$exists' => true]];
        }
        $legacyRows = iterator_to_array($this->db->danh_gia->find($legacyFilter, ['sort' => ['ngay_danh_gia' => -1, 'ma_danh_gia' => -1]]));
        $legacyIds = [];
        foreach ($legacyRows as $doc) { if ((int)($doc['ma_danh_gia'] ?? 0) > 0) $legacyIds[] = (int)$doc['ma_danh_gia']; }
        $migrated = [];
        if ($legacyIds) {
            foreach ($this->db->danh_gia_san_pham->find(['legacy_ma_danh_gia'=>['$in'=>$legacyIds]], ['projection'=>['legacy_ma_danh_gia'=>1]]) as $doc) {
                $migrated[(int)$doc['legacy_ma_danh_gia']] = true;
            }
        }
        foreach ($legacyRows as $doc) {
            $legacy = (array)$doc;
            $legacyId = (int)($legacy['ma_danh_gia'] ?? 0);
            if ($legacyId > 0 && isset($migrated[$legacyId])) {
                continue;
            }
            $this->normalizeReviewDate($legacy);
            $mapped = [
                'ma_danh_gia' => $legacy['ma_danh_gia'] ?? null,
                'ma_san_pham' => (string)($legacy['ma_san_pham'] ?? $productId),
                'ma_khach_hang' => $legacy['ma_khach_hang'] ?? $legacy['ma_kh'] ?? null,
                'ten_khach_hang' => $legacy['ten_khach_hang'] ?? 'Khách hàng',
                'ma_hoa_don' => $legacy['ma_hoa_don'] ?? $legacy['idHoaDon'] ?? $legacy['order_id'] ?? null,
                'ma_chi_tiet_hoa_don' => $legacy['ma_chi_tiet_hoa_don'] ?? $legacy['idChiTietHoaDon'] ?? $legacy['order_item_id'] ?? null,
                'so_sao' => $legacy['so_sao'] ?? 0,
                'tieu_de' => (string)($legacy['tieu_de'] ?? ''),
                'noi_dung' => (string)($legacy['noi_dung'] ?? ''),
                'hinh_anh' => $this->normalizeReviewImages($legacy['hinh_anh'] ?? null),
                'ngay_danh_gia' => $legacy['ngay_danh_gia'] ?? '',
                'da_mua_hang' => false,
                'phan_hoi_shop' => $this->normalizeShopReply(null, $legacy),
                'trang_thai' => $legacy['trang_thai'] ?? 'hien_thi',
                '_source' => 'danh_gia',
            ];
            if ($hasImage && $mapped['hinh_anh'] === []) continue;
            $items[] = $mapped;
        }

        usort($items, static function ($a, $b) {
            return (strtotime((string)($b['ngay_danh_gia'] ?? '')) <=> strtotime((string)($a['ngay_danh_gia'] ?? '')))
                ?: ((int)($b['ma_danh_gia'] ?? 0) <=> (int)($a['ma_danh_gia'] ?? 0))
                ?: strcmp($a['_source'], $b['_source']);
        });

        $staff = StaffIdentity::load($this->db, array_map(static fn($row) => $row['phan_hoi_shop']['ma_nhan_vien'] ?? 0, $items));
        foreach ($items as &$item) {
            $id = (int)($item['phan_hoi_shop']['ma_nhan_vien'] ?? 0);
            if (isset($staff[$id])) {
                $item['phan_hoi_shop']['ten_nhan_vien'] = $staff[$id]['name'];
                $item['phan_hoi_shop']['staff_avatar_url'] = $staff[$id]['avatar_url'];
            }
        }
        unset($item);
        if ($unfiltered) $this->reviewReadCache[$productId] = $items;
        return $items;
    }

    /** Request-local evidence only; never cache orders or customer data in Redis. */
    private function reviewEvidenceForPage(array $reviews, string $productId): array {
        $orders=[]; $customers=[]; $items=[];
        foreach ($reviews as $review) {
            $owner=$this->scalarIdCandidates($review['ma_khach_hang'] ?? $review['ma_kh'] ?? null);
            $order=$this->scalarIdCandidates($this->orderIdFromReview($review));
            $item=$this->scalarIdCandidates($this->orderItemIdFromReview($review));
            if (!$owner || !$order || !$item) continue;
            $customers=array_merge($customers,$owner);$orders=array_merge($orders,$order);$items=array_merge($items,$item);
        }
        if (!$orders) return ['orders'=>[],'items'=>[]];
        $itemFields=['ma_chi_tiet_hoa_don','id_chi_tiet_hoa_don','idChiTietHoaDon','order_item_id','id'];
        return [
            'orders'=>iterator_to_array($this->db->hoa_don->find(['$and'=>[
                ['ma_hoa_don'=>['$in'=>$orders]],
                ['$or'=>[['ma_kh'=>['$in'=>$customers]],['ma_khach_hang'=>['$in'=>$customers]]]],
            ]], ['projection'=>array_fill_keys(['ma_hoa_don','ma_kh','ma_khach_hang','trang_thai','trang_thai_normalized'],1)])),
            'items'=>iterator_to_array($this->db->chi_tiet_hoa_don->find(['$and'=>[
                ['$or'=>array_map(static fn($field)=>[$field=>['$in'=>$items]],$itemFields)],
                ['ma_hoa_don'=>['$in'=>$orders]], $this->orderItemProductFilter($productId),
            ]], ['projection'=>array_fill_keys(array_merge($itemFields,['ma_hoa_don','ma_san_pham','id_san_pham','product_id']),1)])),
        ];
    }

    public function getReviewPage(string $productId, array $filters = [], int $page = 1, int $limit = 5): array {
        $items = $this->collectReviewsByProduct($productId, $filters);
        $limit = max(1, min(30, $limit));
        $total = count($items);
        $totalPages = max(1, (int)ceil($total / $limit));
        $page = min(max(1, $page), $totalPages);
        $pageItems = array_slice($items, ($page - 1) * $limit, $limit);
        $evidence = $this->reviewEvidenceForPage($pageItems,$productId);
        foreach ($pageItems as &$review) {
            $review['da_mua_hang'] = $this->isVerifiedPurchaseReview($review, $productId, $evidence);
        }
        unset($review);
        return [
            'items' => $pageItems,
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }

    public function getReviewsByProduct(string $productId, array $filters = [], int $page = 1, int $limit = 5): array {
        return $this->getReviewPage($productId, $filters, $page, $limit)['items'];
    }

    public function getReviewStats(string $productId, array $product = []): array {
        $productId = trim((string)$productId);
        $aggregateAverage = (float)($product['diem_danh_gia'] ?? 0);
        $aggregateCount = max(0, (int)($product['so_luong_danh_gia'] ?? 0));
        $stars = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $detailedReviews = $productId !== '' ? $this->collectReviewsByProduct($productId) : [];
        $distributionTotal = 0;
        $starTotal = 0;
        $withImages = 0;

        foreach ($detailedReviews as $review) {
            $star = filter_var($review['so_sao'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
            if ($star !== false) {
                $stars[$star]++;
                $distributionTotal++;
                $starTotal += $star;
            }
            if (!empty($review['hinh_anh'])) {
                $withImages++;
            }
        }

        return [
            'average' => $aggregateAverage,
            'total' => $aggregateCount,
            'breakdown' => $stars,
            'stars' => $stars,
            'has_star_distribution' => $distributionTotal > 0,
            'distribution_total' => $distributionTotal,
            'detail_average' => $distributionTotal > 0 ? round($starTotal / $distributionTotal, 1) : null,
            'detailed_review_count' => count($detailedReviews),
            'user_review_count' => count($detailedReviews),
            'crawl_review_count' => $aggregateCount,
            'with_images' => $withImages,
        ];
    }

    private function completedPurchasesForProduct(int $customerId, string $productId): array {
        $purchases = [];
        if ($customerId <= 0 || trim($productId) === '') return $purchases;

        $orders = [];
        $orderIds = [];
        foreach ($this->db->hoa_don->find(
            ['ma_kh' => ['$in' => $this->scalarIdCandidates($customerId)]],
            ['sort' => ['ngay_dat' => 1, 'ma_hoa_don' => 1], 'projection' => ['ma_hoa_don' => 1, 'trang_thai' => 1, 'trang_thai_normalized' => 1, 'ngay_dat' => 1]]
        ) as $orderDoc) {
            $order = (array)$orderDoc;
            if ($this->isCompletedOrder($order)) {
                $orderId = trim((string)($order['ma_hoa_don'] ?? ''));
                if ($orderId !== '') {
                    $orders[$orderId] = $order;
                    array_push($orderIds, ...$this->scalarIdCandidates($orderId));
                }
            }
        }

        if (empty($orderIds)) return $purchases;

        $cursor = $this->db->chi_tiet_hoa_don->find([
            '$and' => [
                ['ma_hoa_don' => ['$in' => $orderIds]],
                $this->orderItemProductFilter($productId),
            ],
        ], ['sort' => ['ma_hoa_don' => 1, 'id' => 1]]);

        foreach ($cursor as $detailDoc) {
            $detail = (array)$detailDoc;
            $orderId = trim((string)($detail['ma_hoa_don'] ?? ''));
            $itemId = $this->orderItemIdFromDetail($detail);
            $purchaseProductId = trim((string)($detail['ma_san_pham'] ?? $productId));
            if ($itemId === '' || !isset($orders[$orderId]) || !$this->matchesIdCandidates(
                $detail['ma_san_pham'] ?? $detail['id_san_pham'] ?? $detail['product_id'] ?? null,
                $this->productIdCandidates($productId)
            )) continue;
            $purchases[] = [
                'order_id' => $orderId,
                'ma_hoa_don' => $orderId,
                'order_item_id' => $itemId,
                'ma_chi_tiet_hoa_don' => $itemId,
                'product_id' => $purchaseProductId,
                'key' => $this->reviewPurchaseKey($orderId, $itemId),
                'order_date' => $orders[$orderId]['ngay_dat'] ?? null,
            ];
        }

        return $purchases;
    }

    private function reviewedPurchaseKeys(int $customerId, string $productId): array {
        $consumed = [];

        $newFilter = [
            '$and' => [
                ['$or' => [['ma_khach_hang' => ['$in' => $this->scalarIdCandidates($customerId)]], ['ma_kh' => ['$in' => $this->scalarIdCandidates($customerId)]]]],
                $this->productFilter($productId),
            ],
        ];
        foreach ($this->db->danh_gia_san_pham->find($newFilter) as $doc) {
            $review = (array)$doc;
            $orderId = $this->orderIdFromReview($review);
            $itemId = $this->orderItemIdFromReview($review);
            if ($orderId !== '' && $itemId !== '') {
                $consumed[$this->reviewPurchaseKey($orderId, $itemId)] = true;
            }
        }

        foreach ($this->db->danh_gia->find([
            '$and' => [
                ['$or' => [['ma_kh' => $customerId], ['ma_khach_hang' => $customerId]]],
                $this->productFilter($productId),
            ],
        ]) as $doc) {
            $review = (array)$doc;
            $orderId = $this->orderIdFromReview($review);
            $itemId = $this->orderItemIdFromReview($review);
            if ($orderId !== '' && $itemId !== '') {
                $consumed[$this->reviewPurchaseKey($orderId, $itemId)] = true;
            }
        }

        return $consumed;
    }

    public function canUserReviewProduct(int $customerId, string $productId, $preferredOrderId = null, $preferredOrderItemId = null): array {
        $productId = trim((string)$productId);
        $result = [
            'has_purchased' => false,
            'has_reviewed' => false,
            'order_id' => '',
            'order_item_id' => '',
            'message' => 'Chỉ đơn Hoàn thành mới được đánh giá.',
        ];
        if ($customerId <= 0 || $productId === '') return $result;

        $purchases = $this->completedPurchasesForProduct($customerId, $productId);
        $result['has_purchased'] = !empty($purchases);
        if (empty($purchases)) {
            return $result;
        }

        $consumed = $this->reviewedPurchaseKeys($customerId, $productId);
        $preferredOrderId = trim((string)($preferredOrderId ?? ''));
        $preferredOrderItemId = trim((string)($preferredOrderItemId ?? ''));
        $hasPreferredPurchase = $preferredOrderId !== '' || $preferredOrderItemId !== '';
        $eligible = null;

        foreach ($purchases as $purchase) {
            $key = (string)($purchase['key'] ?? '');
            if ($key === '' || !empty($consumed[$key])) {
                continue;
            }
            $matchesPreferred = ($preferredOrderId === '' || $preferredOrderId === (string)($purchase['order_id'] ?? ''))
                && ($preferredOrderItemId === '' || $preferredOrderItemId === (string)($purchase['order_item_id'] ?? ''));
            if ($matchesPreferred) {
                $eligible = $purchase;
                break;
            }
            if (!$hasPreferredPurchase && $eligible === null) {
                $eligible = $purchase;
            }
        }

        if ($eligible === null) {
            $matched = array_filter($purchases, static fn($purchase) =>
                ($preferredOrderId === '' || $preferredOrderId === $purchase['order_id'])
                && ($preferredOrderItemId === '' || $preferredOrderItemId === $purchase['order_item_id']));
            $result['has_purchased'] = $matched !== [];
            $result['has_reviewed'] = $matched !== [];
            $result['message'] = $matched ? 'Bạn đã đánh giá lần mua này.' : 'Không tìm thấy dòng đơn hoàn tất của sản phẩm này.';
            return $result;
        }

        $result['has_reviewed'] = false;
        $result['order_id'] = (string)($eligible['order_id'] ?? '');
        $result['ma_hoa_don'] = $result['order_id'];
        $result['order_item_id'] = (string)($eligible['order_item_id'] ?? '');
        $result['ma_chi_tiet_hoa_don'] = $result['order_item_id'];
        $result['message'] = '';
        return $result;
    }

    /** Giá trị Mongo $in khớp một ứng viên mã (chuỗi khớp đúng chuỗi; số khớp số), như truy vấn trong canUserReviewProduct. */
    private function matchesIdCandidates($value, array $candidates): bool {
        foreach ($candidates as $candidate) {
            if (is_string($candidate) ? (is_string($value) && $value === $candidate)
                : ((is_int($value) || is_float($value)) && $value == $candidate)) {
                return true;
            }
        }
        return false;
    }

    private function docMatchesProduct(array $doc, array $fields, array $candidates): bool {
        foreach ($fields as $field) {
            if (array_key_exists($field, $doc) && $this->matchesIdCandidates($doc[$field], $candidates)) {
                return true;
            }
        }
        return false;
    }

    /**
     * canUserReviewProduct cho nhiều dòng đơn của cùng một khách bằng 4 truy vấn (thay vì 4 truy vấn mỗi dòng).
     * $requests: [['product_id' =>, 'order_id' =>, 'order_item_id' =>], ...]; trả kết quả theo đúng thứ tự,
     * cùng dạng và cùng giá trị với canUserReviewProduct($customerId, product_id, order_id, order_item_id).
     */
    public function canUserReviewProductsBatch(int $customerId, array $requests): array {
        $base = ['has_purchased' => false, 'has_reviewed' => false, 'order_id' => '', 'order_item_id' => '',
                 'message' => 'Chỉ đơn Hoàn thành mới được đánh giá.'];
        $candidatesByProduct = [];
        foreach ($requests as $request) {
            $productId = trim((string)($request['product_id'] ?? ''));
            if ($productId !== '') $candidatesByProduct[$productId] = $this->productIdCandidates($productId);
        }
        if ($customerId <= 0 || !$candidatesByProduct) {
            return array_map(fn() => $base, $requests);
        }
        $allCandidatesByType = [];
        foreach ($candidatesByProduct as $candidates) {
            foreach ($candidates as $candidate) {
                $allCandidatesByType[(is_int($candidate) ? 'int:' : 'string:') . $candidate] = $candidate;
            }
        }
        $allCandidates = array_values($allCandidatesByType);

        // 1) Đơn hoàn thành của khách (giống completedPurchasesForProduct).
        $orders = [];
        $orderIds = [];
        foreach ($this->db->hoa_don->find(
            ['ma_kh' => ['$in' => $this->scalarIdCandidates($customerId)]],
            ['sort' => ['ngay_dat' => 1, 'ma_hoa_don' => 1], 'projection' => ['ma_hoa_don' => 1, 'trang_thai' => 1, 'trang_thai_normalized' => 1, 'ngay_dat' => 1]]
        ) as $orderDoc) {
            $order = (array)$orderDoc;
            if ($this->isCompletedOrder($order)) {
                $orderId = trim((string)($order['ma_hoa_don'] ?? ''));
                if ($orderId !== '') {
                    $orders[$orderId] = $order;
                    array_push($orderIds, ...$this->scalarIdCandidates($orderId));
                }
            }
        }

        // 2) Dòng đơn của mọi sản phẩm cần xét, cùng thứ tự sắp xếp.
        $details = [];
        if ($orderIds) {
            foreach ($this->db->chi_tiet_hoa_don->find([
                '$and' => [
                    ['ma_hoa_don' => ['$in' => $orderIds]],
                    ['$or' => [['ma_san_pham' => ['$in' => $allCandidates]], ['id_san_pham' => ['$in' => $allCandidates]], ['product_id' => ['$in' => $allCandidates]]]],
                ],
            ], ['sort' => ['ma_hoa_don' => 1, 'id' => 1]]) as $detailDoc) {
                $details[] = (array)$detailDoc;
            }
        }

        // 3) Đánh giá của khách cho các sản phẩm này (bảng mới + bảng cũ), giống reviewedPurchaseKeys.
        $reviewsNew = [];
        $reviewsLegacy = [];
        if ($details) {
            $productClause = ['$or' => [['ma_san_pham' => ['$in' => $allCandidates]], ['id' => ['$in' => $allCandidates]]]];
            foreach ($this->db->danh_gia_san_pham->find(['$and' => [
                ['$or' => [['ma_khach_hang' => ['$in' => $this->scalarIdCandidates($customerId)]], ['ma_kh' => ['$in' => $this->scalarIdCandidates($customerId)]]]], $productClause,
            ]]) as $doc) {
                $reviewsNew[] = (array)$doc;
            }
            foreach ($this->db->danh_gia->find(['$and' => [
                ['$or' => [['ma_kh' => $customerId], ['ma_khach_hang' => $customerId]]], $productClause,
            ]]) as $doc) {
                $reviewsLegacy[] = (array)$doc;
            }
        }

        $perProduct = [];
        foreach ($candidatesByProduct as $productId => $candidates) {
            $productId = (string)$productId;
            $purchases = [];
            foreach ($details as $detail) {
                if (!$this->docMatchesProduct($detail, ['ma_san_pham', 'id_san_pham', 'product_id'], $candidates)) continue;
                $orderId = trim((string)($detail['ma_hoa_don'] ?? ''));
                $itemId = $this->orderItemIdFromDetail($detail);
                if ($itemId === '' || !isset($orders[$orderId]) || !$this->matchesIdCandidates(
                    $detail['ma_san_pham'] ?? $detail['id_san_pham'] ?? $detail['product_id'] ?? null, $candidates
                )) continue;
                $purchases[] = ['order_id' => $orderId, 'order_item_id' => $itemId,
                                'key' => $this->reviewPurchaseKey($orderId, $itemId)];
            }
            $consumed = [];
            foreach (array_merge($reviewsNew, $reviewsLegacy) as $review) {
                if (!$this->docMatchesProduct($review, ['ma_san_pham', 'id'], $candidates)) continue;
                $orderId = $this->orderIdFromReview($review);
                $itemId = $this->orderItemIdFromReview($review);
                if ($orderId !== '' && $itemId !== '') {
                    $consumed[$this->reviewPurchaseKey($orderId, $itemId)] = true;
                }
            }
            $perProduct[$productId] = [$purchases, $consumed];
        }

        $results = [];
        foreach ($requests as $index => $request) {
            $productId = trim((string)($request['product_id'] ?? ''));
            $result = $base;
            [$purchases, $consumed] = $perProduct[$productId] ?? [[], []];
            if ($productId === '' || !$purchases) {
                $results[$index] = $result;
                continue;
            }
            $result['has_purchased'] = true;
            $preferredOrderId = trim((string)($request['order_id'] ?? ''));
            $preferredOrderItemId = trim((string)($request['order_item_id'] ?? ''));
            $hasPreferredPurchase = $preferredOrderId !== '' || $preferredOrderItemId !== '';
            $eligible = null;
            foreach ($purchases as $purchase) {
                if ($purchase['key'] === '' || !empty($consumed[$purchase['key']])) continue;
                $matchesPreferred = ($preferredOrderId === '' || $preferredOrderId === $purchase['order_id'])
                    && ($preferredOrderItemId === '' || $preferredOrderItemId === $purchase['order_item_id']);
                if ($matchesPreferred) {
                    $eligible = $purchase;
                    break;
                }
                if (!$hasPreferredPurchase && $eligible === null) {
                    $eligible = $purchase;
                }
            }
            if ($eligible === null) {
                $matched = array_filter($purchases, static fn($purchase) =>
                    ($preferredOrderId === '' || $preferredOrderId === $purchase['order_id'])
                    && ($preferredOrderItemId === '' || $preferredOrderItemId === $purchase['order_item_id']));
                $result['has_purchased'] = $matched !== [];
                $result['has_reviewed'] = $matched !== [];
                $result['message'] = $matched ? 'Bạn đã đánh giá lần mua này.' : 'Không tìm thấy dòng đơn hoàn tất của sản phẩm này.';
            } else {
                $result['order_id'] = $eligible['order_id'];
                $result['ma_hoa_don'] = $result['order_id'];
                $result['order_item_id'] = $eligible['order_item_id'];
                $result['ma_chi_tiet_hoa_don'] = $result['order_item_id'];
                $result['message'] = '';
            }
            $results[$index] = $result;
        }
        return $results;
    }

    /** Load exact purchase lines for a batch of orders without querying once per customer or line. */
    public function reviewPurchaseRows(array $orders, string $productId = ''): array {
        $completed = [];
        $orderIds = [];
        foreach ($orders as $orderDoc) {
            $order = (array)$orderDoc;
            $orderId = trim((string)($order['ma_hoa_don'] ?? ''));
            $owner = $order['ma_kh'] ?? null;
            $customerId = (int)$owner;
            if ($orderId === '' || $customerId <= 0 || !$this->matchesIdCandidates($owner, $this->scalarIdCandidates($customerId))
                || !$this->isCompletedOrder($order)) continue;
            $completed[$orderId] = $order;
            array_push($orderIds, ...$this->scalarIdCandidates($orderId));
        }
        if (!$orderIds) return [];

        $detailFilter = ['ma_hoa_don' => ['$in' => $orderIds]];
        if ($productId !== '') $detailFilter += $this->orderItemProductFilter($productId);
        $rows = [];
        $detailProjection = array_fill_keys([
            'ma_hoa_don', 'ma_chi_tiet_hoa_don', 'id_chi_tiet_hoa_don', 'idChiTietHoaDon', 'order_item_id', 'id',
            'ma_san_pham', 'id_san_pham', 'product_id', 'phan_loai', 'dung_tich',
        ], 1);
        foreach ($this->db->chi_tiet_hoa_don->find($detailFilter, ['sort' => ['id' => 1], 'projection' => $detailProjection]) as $detailDoc) {
            $detail = (array)$detailDoc;
            $orderId = trim((string)($detail['ma_hoa_don'] ?? ''));
            $itemId = $this->orderItemIdFromDetail($detail);
            $itemSku = $detail['ma_san_pham'] ?? $detail['id_san_pham'] ?? $detail['product_id'] ?? null;
            $sku = trim((string)$itemSku);
            if ($itemId === '' || $sku === '' || !isset($completed[$orderId])) continue;
            if (!$this->matchesIdCandidates($itemSku, $this->productIdCandidates($productId !== '' ? $productId : $sku))) continue;
            $key = $this->reviewPurchaseKey($orderId, $itemId);
            $rows[$key] = [
                'customer_id' => (int)$completed[$orderId]['ma_kh'],
                'order_id' => $orderId,
                'order_item_id' => $itemId,
                'product_id' => $sku,
                'order_date' => $completed[$orderId]['ngay_dat'] ?? null,
                'completed_date' => $completed[$orderId]['ngay_hoan_thanh'] ?? $completed[$orderId]['thoi_gian_hoan_thanh'] ?? null,
                'variant' => $detail['phan_loai'] ?? $detail['dung_tich'] ?? '',
                'reviewed' => false,
            ];
        }
        if (!$rows) return [];

        $orderFilter = ['$or' => array_map(
            static fn(string $field) => [$field => ['$in' => $orderIds]],
            ['ma_hoa_don', 'idHoaDon', 'order_id']
        )];
        $projection = array_fill_keys([
            'ma_khach_hang', 'ma_kh', 'ma_san_pham', 'id', 'ma_hoa_don', 'idHoaDon', 'order_id',
            'ma_chi_tiet_hoa_don', 'idChiTietHoaDon', 'order_item_id',
        ], 1);
        foreach (['danh_gia_san_pham', 'danh_gia'] as $collection) {
            foreach ($this->db->{$collection}->find($orderFilter, ['projection' => $projection]) as $reviewDoc) {
                $review = (array)$reviewDoc;
                $key = $this->reviewPurchaseKey($this->orderIdFromReview($review), $this->orderItemIdFromReview($review));
                if (!isset($rows[$key])) continue;
                $row = $rows[$key];
                $customerIds = $collection === 'danh_gia' ? [$row['customer_id']] : $this->scalarIdCandidates($row['customer_id']);
                if ($this->docMatchesProduct($review, ['ma_khach_hang', 'ma_kh'], $customerIds)
                    && $this->docMatchesProduct($review, ['ma_san_pham', 'id'], $this->productIdCandidates($row['product_id']))) {
                    $rows[$key]['reviewed'] = true;
                }
            }
        }
        return $rows;
    }

    public function addReview(string $productId, int $customerId, array $data, ?callable $storeMedia = null): array {
        $this->reviewReadCache = [];
        $productId = trim((string)$productId);
        $content = is_string($data['noi_dung'] ?? null) ? trim($data['noi_dung']) : '';
        $title = is_string($data['tieu_de'] ?? null) ? trim($data['tieu_de']) : '';
        $stars = $data['so_sao'] ?? null;
        if ((!is_int($stars) && !is_string($stars)) || !preg_match('/^[1-5]$/D', (string)$stars)
            || $productId === '' || $customerId <= 0 || mb_strlen($title) > 120
            || $content === '' || mb_strlen($content) > 2000) {
            return ['ok' => false, 'message' => 'Chọn 1–5 sao và viết nhận xét tối đa 2.000 ký tự.'];
        }

        $preferredOrderId = trim((string)($data['ma_hoa_don'] ?? $data['order_id'] ?? ''));
        $preferredOrderItemId = trim((string)($data['ma_chi_tiet_hoa_don'] ?? $data['order_item_id'] ?? ''));
        if ($preferredOrderId === '' || $preferredOrderItemId === '') {
            return ['ok' => false, 'message' => 'Hãy chọn một sản phẩm trong đơn đã hoàn tất để đánh giá.'];
        }
        if (!$this->db->san_pham->findOne($this->productFilter($productId), ['projection' => ['_id' => 1]])) {
            return ['ok' => false, 'message' => 'Không tìm thấy sản phẩm cần đánh giá.'];
        }
        $eligibility = $this->canUserReviewProduct($customerId, $productId, $preferredOrderId, $preferredOrderItemId);
        if (empty($eligibility['has_purchased'])) {
            return ['ok' => false, 'message' => 'Không tìm thấy dòng sản phẩm trong đơn đã hoàn tất của bạn.'];
        }
        if (!empty($eligibility['has_reviewed'])) {
            $this->settleReviewReward($this->reviewPurchaseKey($preferredOrderId, $preferredOrderItemId), $customerId);
            return ['ok' => false, 'message' => 'Bạn đã đánh giá dòng sản phẩm này.'];
        }

        $customer = $this->db->khach_hang->findOne(['ma_kh' => $customerId]);
        if (!$customer) return ['ok' => false, 'message' => 'Không tìm thấy hồ sơ khách hàng.'];
        $orderId = trim((string)($eligibility['order_id'] ?? $eligibility['ma_hoa_don'] ?? ''));
        $orderItemId = trim((string)($eligibility['order_item_id'] ?? $eligibility['ma_chi_tiet_hoa_don'] ?? ''));
        $purchaseKey = $this->reviewPurchaseKey($orderId, $orderItemId);
        if ($purchaseKey === '') return ['ok' => false, 'message' => 'Không xác định được dòng đơn.'];
        $reviewId = $this->allocateReviewId();
        $attemptId = new \MongoDB\BSON\ObjectId();
        $reviewImages = $storeMedia ? $storeMedia() : [];
        $payload = [
            '_id' => $purchaseKey,
            'ma_danh_gia' => $reviewId,
            'write_attempt_id' => $attemptId,
            'review_source' => 'customer_order',
            'ma_san_pham' => (string)$productId,
            'ma_khach_hang' => $customerId,
            'ten_khach_hang' => !empty($data['an_danh']) ? 'Khách hàng ẩn danh' : ($customer['ho_ten'] ?? 'Khách hàng'),
            'ma_hoa_don' => (string)(int)$orderId === $orderId ? (int)$orderId : $orderId,
            'order_id' => (string)(int)$orderId === $orderId ? (int)$orderId : $orderId,
            'ma_chi_tiet_hoa_don' => (string)(int)$orderItemId === $orderItemId ? (int)$orderItemId : $orderItemId,
            'order_item_id' => (string)(int)$orderItemId === $orderItemId ? (int)$orderItemId : $orderItemId,
            'so_sao' => (int)$stars,
            'tieu_de' => $title,
            'noi_dung' => $content,
            'hinh_anh' => $reviewImages,
            'ngay_danh_gia' => new \MongoDB\BSON\UTCDateTime(),
            'da_mua_hang' => true,
            'phan_hoi_shop' => null,
            'trang_thai' => 'hien_thi',
            'xu_reward_status' => ProductReviewReward::enabled() ? 'pending' : 'disabled',
            'xu_reward_amount' => ProductReviewReward::amount($content, $reviewImages),
        ];

        try {
            require_once __DIR__ . '/../services/ProductReviewInvitations.php';
            if (ProductReviewInvitations::enabled()) {
                (new ReviewInvitationDelivery($this->db))->locked($customerId, function ($options) use ($payload, $purchaseKey, $customerId) {
                    $this->db->danh_gia_san_pham->insertOne($payload,$options);
                    $this->db->review_invitations->updateOne(['_id'=>$purchaseKey,'customer_id'=>$customerId,'product_id'=>$payload['ma_san_pham']],
                        ['$set'=>['reviewed_at'=>$payload['ngay_danh_gia']]],$options);
                });
            } else {
                $this->db->danh_gia_san_pham->insertOne($payload);
            }
        } catch (Throwable $e) {
            if ((int)$e->getCode() === 11000) {
                return ['ok' => false, 'message' => 'Dòng sản phẩm này đã có đánh giá.'];
            }
            // On an ambiguous acknowledgement, keep media only if the outcome
            // cannot safely be determined. A later read must reconcile that attempt.
            try {
                $stored = $this->db->danh_gia_san_pham->findOne(
                    ['_id' => $purchaseKey, 'write_attempt_id' => $attemptId], ['projection' => ['_id' => 1]]
                );
            } catch (Throwable $lookupError) {
                error_log('Review insert outcome unknown for attempt ' . $attemptId);
                return ['ok' => false, 'keep_media' => true, 'message' => 'Chưa xác nhận được kết quả. Hãy tải lại trang để kiểm tra.'];
            }
            if (!$stored) throw $e;
        }

        // Only the acknowledged winner emits the shop notification.
        $this->createReviewNotification($payload);
        $rewardXu = $this->settleReviewReward($purchaseKey, $customerId);
        $message = 'Đã gửi đánh giá sản phẩm.';
        if ($rewardXu > 0) $message .= ' Bạn nhận được +' . $rewardXu . ' xu.';
        return ['ok' => true, 'message' => $message, 'xu_awarded' => $rewardXu];
    }

    private function settleReviewReward(string $purchaseKey, int $customerId): int {
        try {
            return (new ProductReviewReward($this->db))->settle($purchaseKey, $customerId);
        } catch (Throwable $error) {
            error_log('review xu reward failed: ' . get_class($error));
            return 0;
        }
    }

    private function allocateReviewId(): int {
        $last = $this->db->danh_gia_san_pham->findOne([], [
            'sort' => ['ma_danh_gia' => -1], 'projection' => ['ma_danh_gia' => 1],
        ]);
        $floor = max(0, (int)($last['ma_danh_gia'] ?? 0));
        $sequence = $this->db->review_sequences->findOneAndUpdate(
            ['_id' => 'product_review'],
            [['$set' => ['value' => ['$add' => [['$max' => [['$ifNull' => ['$value', 0]], $floor]], 1]]]]],
            ['upsert' => true, 'returnDocument' => \MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
        );
        return (int)$sequence['value'];
    }

    private function createReviewNotification(array $review): void {
        try {
            $product = $this->db->san_pham->findOne($this->productFilter((string)($review['ma_san_pham'] ?? '')));
            $productName = $product['ten_san_pham'] ?? ('#' . ($review['ma_san_pham'] ?? ''));
            $customerName = (string)($review['ten_khach_hang'] ?? 'Khách hàng');
            $stars = (int)($review['so_sao'] ?? 0);
            $now = new \MongoDB\BSON\UTCDateTime();
            $this->db->thong_bao->insertOne([
                'ma_thong_bao' => $this->getNextNumericId('thong_bao', 'ma_thong_bao'),
                'loai' => 'review',
                'ma_san_pham' => (string)($review['ma_san_pham'] ?? ''),
                'ma_danh_gia' => (int)($review['ma_danh_gia'] ?? 0),
                'tieu_de' => 'Đánh giá sản phẩm mới',
                'noi_dung' => $customerName . ' vừa đánh giá ' . $stars . ' sao cho sản phẩm ' . $productName . '.',
                'da_doc' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (Throwable $e) {
            error_log('review notification error: ' . get_class($e));
        }
    }
}
