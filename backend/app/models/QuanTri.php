<?php
require_once __DIR__ . '/HoaDon.php';
require_once __DIR__ . '/DanhGia.php';
require_once __DIR__ . '/SanPham.php';
require_once __DIR__ . '/../services/ProductReviewInvitations.php';
require_once __DIR__ . '/../services/CommerceCsrf.php';
require_once __DIR__ . '/../services/AccountAccess.php';
require_once __DIR__ . '/../services/StaffIdentity.php';

class QuanTri {
    private $db;
    private ?string $lastErrorMessage = null;
    /** @var array<int,array>|null Bộ nhớ đệm theo request cho toàn bộ hoa_don (chỉ đọc, không dùng Redis). */
    private ?array $allOrdersMemo = null;
    private array $filteredOrdersMemo = [];
    private ?array $orderGroupsMemo = null;
    /** Chat snapshots are local to this model/read request, never shared between users. */
    private array $chatRowsMemo = [];

    /**
     * Nạp toàn bộ hoa_don một lần mỗi request và trả về dạng mảng. Chỉ dùng cho đường đọc/báo cáo;
     * người gọi nhận bản sao theo giá trị nên không làm thay đổi bộ nhớ đệm.
     */
    private function allOrders(array $match = []): array {
        $key = serialize($match);
        if ($match && isset($this->filteredOrdersMemo[$key])) return $this->filteredOrdersMemo[$key];
        if ($match || $this->allOrdersMemo === null) {
            $fields = ['ma_hoa_don', 'trang_thai', 'tong_tien', 'hinh_thuc_thanh_toan',
                'payment_method', 'status_thanh_toan', 'payment_status', 'transaction_id',
                'ghi_chu_thanh_toan', 'ngay_hoan_thanh', 'thoi_gian_hoan_thanh', 'ngay_dat', 'created_at'];
            $projection = ['_id' => 0];
            foreach ($fields as $index => $field) $projection['v' . $index] = '$' . $field;
            $orders = [];
            // Short wire keys avoid retransmitting long Vietnamese field names per order.
            // Values/types and missing fields are restored before existing business rules run.
            $pipeline = $match ? [['$match' => $match]] : [];
            $pipeline[] = ['$project' => $projection];
            foreach ($this->db->hoa_don->aggregate($pipeline) as $doc) {
                $row = (array)$doc;
                $order = [];
                foreach ($fields as $index => $field) {
                    if (array_key_exists('v' . $index, $row)) $order[$field] = $row['v' . $index];
                }
                $orders[] = $order;
            }
            if ($match) return $this->filteredOrdersMemo[$key] = $orders;
            $this->allOrdersMemo = $orders;
        }
        return $this->allOrdersMemo;
    }

    /** Conservative prefilter: ambiguous legacy date values still reach the PHP parser. */
    private function ordersInRange(string $startDate, string $endDate, array $additionalMatch = []): array {
        $zone = new DateTimeZone('Asia/Ho_Chi_Minh');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $zone);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $zone);
        if (!$start || !$end || $start->format('Y-m-d') !== $startDate || $end->format('Y-m-d') !== $endDate || $start > $end) {
            return $this->allOrders($additionalMatch);
        }
        $next = $end->modify('+1 day');
        if (strlen($next->format('Y-m-d')) !== 10) return $this->allOrders($additionalMatch);
        $utc = new DateTimeZone('UTC');
        $bounds = static fn(DateTimeImmutable $d): array => ['$dateFromString' => [
            'dateString' => $d->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
        ]];
        $date = ['$ifNull' => ['$ngay_hoan_thanh', ['$ifNull' => ['$thoi_gian_hoan_thanh',
            ['$ifNull' => ['$ngay_dat', '$created_at']]]]]];
        // Days 29-31 and nonstandard formats pass through, including PHP's date-overflow behavior.
        $regular = '^[1-9][0-9]{3}-(?:0[1-9]|1[0-2])-(?:0[1-9]|1[0-9]|2[0-8])(?: (?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9])?$';
        $match = ['$expr' => ['$let' => ['vars' => ['d' => $date], 'in' => ['$switch' => [
            'branches' => [
                ['case' => ['$eq' => [['$type' => '$$d'], 'date']], 'then' => ['$and' => [
                    ['$gte' => ['$$d', $bounds($start)]], ['$lt' => ['$$d', $bounds($next)]],
                ]]],
                ['case' => ['$eq' => [['$type' => '$$d'], 'string']], 'then' => ['$cond' => [
                    ['$regexMatch' => ['input' => '$$d', 'regex' => $regular]],
                    ['$and' => [['$gte' => ['$$d', $startDate]], ['$lt' => ['$$d', $next->format('Y-m-d')]]]], true,
                ]]],
            ], 'default' => true,
        ]]]]];
        return $this->allOrders($additionalMatch ? ['$and' => [$match, $additionalMatch]] : $match);
    }

    /** Internal analytics rows for admin consumers; preserves legacy BSON/date values. */
    public function getOrderAnalyticsRows(string $startDate, string $endDate): array {
        return $this->ordersInRange($startDate, $endDate);
    }

    /** Group raw states; PHP retains all status/payment and integer-casting rules. */
    private function orderAnalyticsGroups(): array {
        if ($this->orderGroupsMemo === null) {
            $state = [];
            foreach (['trang_thai', 'hinh_thuc_thanh_toan', 'payment_method', 'status_thanh_toan',
                'payment_status', 'transaction_id', 'ghi_chu_thanh_toan'] as $field) $state[$field] = '$' . $field;
            $this->orderGroupsMemo = [];
            foreach ($this->db->hoa_don->aggregate([['$group' => ['_id' => $state,
                'n' => ['$sum' => 1], 'amounts' => ['$push' => ['$ifNull' => ['$tong_tien', 0]]],
            ]]]) as $group) $this->orderGroupsMemo[] = (array)$group;
        }
        return $this->orderGroupsMemo;
    }

    /** Use observed raw states, retaining the PHP status/payment/date rules. */
    private function revenueOrdersInRange(string $startDate, string $endDate): array {
        if ($startDate === '' && $endDate === '' && $this->allOrdersMemo !== null) return $this->allOrdersMemo;
        $states = [];
        foreach ($this->orderAnalyticsGroups() as $group) {
            $state = ((array)$group['_id'])['trang_thai'] ?? null;
            if ($this->normalizeOrderStatus($state) === 'completed') $states[] = $state;
        }
        if (!$states) return [];
        return $this->ordersInRange($startDate, $endDate, [
            'trang_thai' => ['$in' => array_values(array_unique($states, SORT_REGULAR))],
        ]);
    }

    private function operationOrders(): iterable {
        $pending = [];
        foreach ($this->orderAnalyticsGroups() as $group) {
            $order = (array)$group['_id'];
            if ($this->normalizeOrderStatus($order['trang_thai'] ?? '') === 'pending') {
                $pending[] = $order['trang_thai'];
            } else {
                $order['__weight'] = (int)$group['n'];
                yield $order;
            }
        }
        if (!$pending) return;
        // Only pending orders need individual dates for the overdue calculation.
        $fields = ['trang_thai', 'hinh_thuc_thanh_toan', 'payment_method', 'status_thanh_toan',
            'payment_status', 'transaction_id', 'ghi_chu_thanh_toan', 'ngay_dat', 'created_at'];
        foreach ($this->db->hoa_don->find(['trang_thai' => ['$in' => array_values(array_unique($pending))]],
            ['projection' => array_fill_keys($fields, 1)]) as $doc) {
            $order = (array)$doc;
            // Mongo array membership is broader than PHP's scalar status normalization.
            if ($this->normalizeOrderStatus($order['trang_thai'] ?? '') !== 'pending') continue;
            $order['__weight'] = 1;
            yield $order;
        }
    }
    private const VIP_THRESHOLD = 500;
    private const DIAMOND_THRESHOLD = 1500;

    public function __construct($db = null) {
        if ($db === null) {
            global $db;
            $this->db = $db;
        } else if (is_object($db) && method_exists($db, 'raw')) {
            $this->db = $db->raw();
        } else {
            $this->db = $db;
        }
        if (!is_object($this->db)) {
            global $db;
            $this->db = $db ?? $GLOBALS['db'] ?? null;
        }
    }

    public function getLastErrorMessage(): ?string {
        return $this->lastErrorMessage;
    }

    private function getNextNumericId(string $collection, string $column): int {
        $lastDoc = $this->db->{$collection}->findOne([], ['sort' => [$column => -1]]);
        return $lastDoc ? (int)$lastDoc[$column] + 1 : 1;
    }

    private function normalizeCustomerTier(int $points): string {
        if ($points >= self::DIAMOND_THRESHOLD) return 'Kim Cuong';
        if ($points >= self::VIP_THRESHOLD) return 'VIP';
        return 'Thuong';
    }

    private function grantReviewRewardPoint(int $customerId): void {
        if ($customerId <= 0) return;

        $kh = $this->db->khach_hang->findOne(['ma_kh' => $customerId]);
        if (!$kh) return;

        $updatedPoints = max(0, (int)($kh['diemtl'] ?? 0)) + 1;
        $tier = $this->normalizeCustomerTier($updatedPoints);

        $this->db->khach_hang->updateOne(
            ['ma_kh' => $customerId],
            ['$set' => [
                'diemtl' => $updatedPoints,
                'loaikh' => $tier,
                'updated_at' => new \MongoDB\BSON\UTCDateTime()
            ]]
        );
        if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }
    }

    public function normalizeOrderStatus($status): string {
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

    private function orderStatusLabel(string $canonical): string {
        return [
            'pending' => 'Chờ xử lý',
            'confirmed' => 'Đã xác nhận',
            'shipping' => 'Đang giao',
            'completed' => 'Hoàn thành',
            'cancelled' => 'Đã hủy',
        ][$canonical] ?? 'Chờ xử lý';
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

    private function isRevenueOrder(array $order): bool {
        if ($this->normalizeOrderStatus($order['trang_thai'] ?? '') !== 'completed') {
            return false;
        }

        $method = strtolower(trim((string)($order['hinh_thuc_thanh_toan'] ?? 'cod')));
        if ($method === 'bank_transfer_qr' || str_contains($method, 'qr') || str_contains($method, 'transfer')) {
            $paymentStatus = trim((string)($order['status_thanh_toan'] ?? ''));
            if ($paymentStatus === '') {
                $paymentStatus = trim((string)($order['payment_status'] ?? ''));
            }
            return $this->normalizePaymentStatus($paymentStatus) === 'paid';
        }

        return true;
    }

    private function formatMongoDateForStorage($value): string {
        if ($value instanceof \MongoDB\BSON\UTCDateTime) {
            return $value->toDateTime()->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d H:i:s');
        }

        $text = trim((string)($value ?? ''));
        if ($text === '' || $text === '0') {
            return '';
        }

        $timestamp = strtotime($text);
        if ($timestamp === false || $timestamp <= 0) {
            return '';
        }

        return date('Y-m-d H:i:s', $timestamp);
    }

    public function formatDateTimeSafe($value, string $empty = 'Chưa có ngày'): string {
        $dateText = $this->formatMongoDateForStorage($value);
        if ($dateText === '') {
            return $empty;
        }
        $timestamp = strtotime($dateText);
        return ($timestamp !== false && $timestamp > 0) ? date('d/m/Y H:i', $timestamp) : $empty;
    }

    private function normalizeProductId($id): string {
        return trim((string)($id ?? ''));
    }

    private function productIdCandidates($id): array {
        $productId = $this->normalizeProductId($id);
        $ids = [$productId];
        if ($productId !== '' && is_numeric($productId)) {
            $ids[] = (int)$productId;
        }
        return array_values(array_unique($ids, SORT_REGULAR));
    }

    public function buildProductIdQuery($id): array {
        return ['ma_san_pham' => ['$in' => $this->productIdCandidates($id)]];
    }

    public function getProductBriefById($productId): array {
        return (new SanPham($this->db))->getProductBriefById($productId);
    }

    public function createNotification(array $data): void {
        try {
            $now = new \MongoDB\BSON\UTCDateTime();
            $payload = array_merge([
                'ma_thong_bao' => $this->getNextNumericId('thong_bao', 'ma_thong_bao'),
                'loai' => 'general',
                'tieu_de' => 'Thông báo',
                'noi_dung' => '',
                'da_doc' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ], $data);
            if (empty($payload['created_at'])) $payload['created_at'] = $now;
            if (empty($payload['updated_at'])) $payload['updated_at'] = $now;
            $this->db->thong_bao->insertOne($payload);
        } catch (Throwable $e) {
            error_log('createNotification error: ' . $e->getMessage());
        }
    }

    private function recordAdminOrderNotification(int $orderId, string $type, array $order = []): void {
        if ($orderId <= 0) return;

        $typeLabels = [
            'new_cod' => 'Đơn hàng mới COD',
            'new_qr' => 'Đơn hàng mới QR/chuyển khoản',
            'confirmed' => 'Đơn hàng đã xác nhận',
            'shipping' => 'Đơn hàng đang giao',
            'completed' => 'Đơn hàng hoàn thành',
            'cancelled' => 'Đơn hàng đã hủy',
        ];

        $now = new \MongoDB\BSON\UTCDateTime();
        $title = $typeLabels[$type] ?? 'Cập nhật đơn hàng';
        $payload = [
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
        ];

        try {
            $this->db->thong_bao->insertOne($payload);
        } catch (Throwable $e) {
            error_log('admin notification error: ' . $e->getMessage());
        }
    }

    public function getLowStockProducts(int $threshold = 5, int $limit = 6): array {
        $threshold = max(0, $threshold);
        $limit = max(1, min(20, $limit));
        $sanPhamModel = new SanPham($this->db);

        $stockFields = ['so_luong_ton_kho', 'so_luong_ton', 'ton_kho', 'stock', 'quantity'];
        $orFilters = [];
        foreach ($stockFields as $field) {
            $orFilters[] = [$field => ['$lte' => $threshold]];
            $orFilters[] = [$field => ['$lte' => (string)$threshold]];
        }
        $orFilters[] = ['trang_thai_kho' => 'het_hang'];

        $filter = ['$or' => $orFilters];
        $projection = array_intersect_key(SanPham::CARD_PROJECTION, array_flip([
            'ma_san_pham', 'id', 'ten_san_pham', 'thuong_hieu', 'gia_ban',
            'link_hinh_anh', 'hinh_anh', 'loai_san_pham', 'danh_muc_day_du',
            'so_luong_ton_kho', 'so_luong_ton', 'ton_kho', 'stock', 'quantity',
        ]));
        $inventoryProjection = array_intersect_key($projection, array_flip([
            'ma_san_pham', 'id', 'so_luong_ton_kho', 'so_luong_ton', 'ton_kho', 'stock', 'quantity',
        ]));
        $options = [
            'sort' => ['updated_at' => -1, 'ngay_tao' => -1, 'ma_san_pham' => -1],
            'limit' => 50,
            'projection' => $inventoryProjection,
        ];

        $items = [];
        $existIds = [];
        $cursor = $this->db->san_pham->find($filter, $options);
        foreach ($cursor as $doc) {
            $p = (array)$doc;
            $stock = $sanPhamModel->getProductStock($p);
            if ($stock !== null && $stock <= $threshold) {
                $pId = (string)($p['ma_san_pham'] ?? $p['id'] ?? '');
                $items[] = [$p, $stock];
                $existIds[] = $pId;
            }
            if (count($items) >= $limit) {
                break;
            }
        }

        if (count($items) < $limit) {
            $allCursor = $this->db->san_pham->find([], [
                'sort' => ['so_luong_ton_kho' => 1, 'ton_kho' => 1, 'ma_san_pham' => -1],
                'limit' => 60,
                'projection' => $inventoryProjection,
            ]);
            foreach ($allCursor as $doc) {
                $p = (array)$doc;
                $stock = $sanPhamModel->getProductStock($p);
                if ($stock !== null && $stock <= $threshold) {
                    $pId = (string)($p['ma_san_pham'] ?? $p['id'] ?? '');
                    if (in_array($pId, $existIds, true)) continue;
                    $items[] = [$p, $stock];
                    $existIds[] = $pId;
                }
                if (count($items) >= $limit) break;
            }
        }

        if (!$items) return [];
        $details = [];
        foreach ($this->db->san_pham->find(['_id' => ['$in' => array_map(static fn($item) => $item[0]['_id'], $items)]],
            ['projection' => $projection]) as $doc) $details[$this->mongoLookupKey($doc['_id'])] = (array)$doc;
        $result = [];
        foreach ($items as [$inventory, $stock]) {
            $p = $details[$this->mongoLookupKey($inventory['_id'])] ?? $inventory;
            $pId = (string)($p['ma_san_pham'] ?? $p['id'] ?? '');
            $result[] = [
                'id' => $pId, 'ma_san_pham' => $pId, 'ten_san_pham' => (string)($p['ten_san_pham'] ?? ''),
                'thuong_hieu' => (string)($p['thuong_hieu'] ?? ''), 'gia_ban' => (int)($p['gia_ban'] ?? 0),
                'link_hinh_anh' => (string)($p['link_hinh_anh'] ?? $p['hinh_anh'] ?? ''),
                'loai_san_pham' => (string)($p['loai_san_pham'] ?? ''),
                'danh_muc_day_du' => (string)($p['danh_muc_day_du'] ?? ''),
                'so_luong_ton_kho' => $stock, 'trang_thai_kho' => $stock > 0 ? 'con_hang' : 'het_hang', 'ton_kho' => $stock,
            ];
        }
        return $result;
    }

    private function resolveKhachHangByEmail(string $email, string $defaultName = 'Khach hang'): ?array {
        $email = trim($email);
        if ($email === '') return null;

        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i');
        $kh = $this->db->khach_hang->findOne(['email' => $regex]);

        if ($kh) return (array)$kh;

        $maKhMoi = $this->getNextNumericId('khach_hang', 'ma_kh');
        $payload = [
            'ma_kh' => $maKhMoi,
            'ho_ten' => $defaultName,
            'email' => $email,
            'diemtl' => 0,
            'loaikh' => 'Thuong',
            'created_at' => new \MongoDB\BSON\UTCDateTime(),
            'updated_at' => new \MongoDB\BSON\UTCDateTime()
        ];
        
        $this->db->khach_hang->insertOne($payload);
        if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }
        return $payload;
    }

    public function getCustomerByEmail(string $email, string $defaultName = 'Khach hang'): ?array {
        return $this->resolveKhachHangByEmail($email, $defaultName);
    }

    private function syncNguoiDungByCustomer(int $id, array $data): void {
        $customer = $this->getCustomerById($id);
        if (!$customer) return;

        $newEmail = trim((string)($customer['email'] ?? ''));
        $oldEmail = trim((string)($data['__old_email'] ?? ''));
        $name = trim((string)($customer['ho_ten'] ?? ''));

        if ($newEmail === '' && $oldEmail === '') return;
        $targetEmail = $newEmail !== '' ? $newEmail : $oldEmail;
        if ($targetEmail === '') return;

        $regexOld = new \MongoDB\BSON\Regex('^' . preg_quote($oldEmail) . '$', 'i');
        $regexNew = new \MongoDB\BSON\Regex('^' . preg_quote($newEmail) . '$', 'i');

        $authDoc = null;
        if ($oldEmail !== '') $authDoc = $this->db->nguoidung->findOne(['email' => $regexOld]);
        if (!$authDoc && $newEmail !== '') $authDoc = $this->db->nguoidung->findOne(['email' => $regexNew]);

        $matKhau = trim((string)($data['mat_khau'] ?? ''));
        $hash = null;
        if ($matKhau !== '') {
            $hash = password_hash($matKhau, PASSWORD_BCRYPT);
        }

        if ($authDoc) {
            $updateData = ['email' => $targetEmail];
            if ($name !== '') $updateData['ho_ten'] = $name;
            if ($hash !== null) {
                $updateData['mat_khau'] = $hash;
            }

            $this->db->nguoidung->updateOne(
                ['_id' => $authDoc['_id']],
                ['$set' => $updateData]
            );
        } else {
            // Nếu chưa có tài khoản đăng nhập nguoidung cho email này,
            // và admin có nhập mật khẩu mới, chúng ta sẽ tạo tài khoản nguoidung cho họ
            if ($hash !== null) {
                $newUserId = $this->getNextNumericId('nguoidung', 'id');
                $this->db->nguoidung->insertOne([
                    'id' => $newUserId,
                    'ho_ten' => $name,
                    'email' => $targetEmail,
                    'mat_khau' => $hash,
                    'terms_agree' => true,
                    'privacy_consent' => true,
                    'recommendation_consent' => true,
                    'created_at' => new \MongoDB\BSON\UTCDateTime()
                ]);
            }
        }
    }

    /** Seven independent counts in one database round trip; filters stay collection-specific. */
    private function dashboardCounts(): array {
        $sources = [
            'tong_san_pham' => ['san_pham', []],
            'tong_danh_muc' => ['danh_muc', []],
            'tong_khach_hang' => ['khach_hang', ['is_test_account' => ['$ne' => true]]],
            'tong_nhan_vien' => ['nhan_vien', [
                'is_test_account' => ['$ne' => true],
                '$or' => [['deleted_at' => null], ['deleted_at' => ['$exists' => false]]],
            ]],
            'tong_don_hang' => ['hoa_don', []],
            'danh_gia_cho_phan_hoi' => ['danh_gia_san_pham', [
                'trang_thai' => ['$ne' => 'xoa'],
                '$or' => [['phan_hoi_shop' => null], ['phan_hoi_shop.noi_dung' => ''],
                    ['phan_hoi_shop.noi_dung' => ['$exists' => false]]],
            ]],
            'hoi_dap_cho_tra_loi' => ['hoi_dap_san_pham', [
                '$or' => [['tra_loi' => null], ['tra_loi.noi_dung' => ''],
                    ['tra_loi.noi_dung' => ['$exists' => false]]],
            ]],
        ];
        $pipeline = [];
        foreach ($sources as $key => [$collection, $filter]) {
            $stages = $filter ? [['$match' => $filter]] : [];
            $stages[] = ['$count' => 'n'];
            $stages[] = ['$project' => ['_id' => 0, 'key' => ['$literal' => $key], 'n' => 1]];
            if (!$pipeline) $pipeline = $stages;
            else $pipeline[] = ['$unionWith' => ['coll' => $collection, 'pipeline' => $stages]];
        }
        $counts = array_fill_keys(array_keys($sources), 0);
        foreach ($this->db->san_pham->aggregate($pipeline)->toArray() as $row) {
            $key = (string)$row['key'];
            if (array_key_exists($key, $counts)) $counts[$key] = (int)$row['n'];
        }
        return $counts;
    }

    public function getDashboardSummary(): array {
        $counts = $this->dashboardCounts();
        $summary = [
            'tong_san_pham' => $counts['tong_san_pham'],
            'tong_danh_muc' => $counts['tong_danh_muc'],
            'tong_khach_hang' => $counts['tong_khach_hang'],
            'tong_nhan_vien' => $counts['tong_nhan_vien'],
            'tong_don_hang' => $counts['tong_don_hang'],
            'don_cho_xu_ly' => 0,
            'tong_doanh_thu' => 0,
            'chat_cho_tra_loi' => 0,
            'danh_gia_cho_phan_hoi' => $counts['danh_gia_cho_phan_hoi'],
            'hoi_dap_cho_tra_loi' => $counts['hoi_dap_cho_tra_loi'],
        ];
        foreach ($this->orderAnalyticsGroups() as $group) {
            $order = (array)$group['_id'];
            if ($this->normalizeOrderStatus($order['trang_thai'] ?? '') === 'pending') {
                $summary['don_cho_xu_ly'] += (int)$group['n'];
            }
            if ($this->isRevenueOrder($order)) {
                foreach ($group['amounts'] as $amount) $summary['tong_doanh_thu'] += (int)$amount;
            }
        }

        $summary['chat_cho_tra_loi'] = count($this->chatConversationRows(true));

        return $summary;
    }

    /**
     * Các số vận hành cần xử lý ngay trên dashboard.
     * Trạng thái thanh toán và trạng thái xử lý đơn được đếm độc lập để tránh
     * coi một đơn QR chưa nhận tiền là đơn đã sẵn sàng xác nhận.
     */
    public function getDashboardOperations(int $overdueHours = 24): array {
        $overdueHours = max(1, min(168, $overdueHours));
        $cutoff = time() - ($overdueHours * 3600);
        $result = [
            'waiting_payment' => 0,
            'pending_confirmation' => 0,
            'shipping' => 0,
            'overdue_confirmation' => 0,
            'payment_reconciliation' => 0,
            'overdue_hours' => $overdueHours,
        ];

        foreach ($this->operationOrders() as $orderDoc) {
            $order = (array)$orderDoc;
            $number = (int)$order['__weight'];
            $status = $this->normalizeOrderStatus($order['trang_thai'] ?? '');
            if ($status === 'cancelled') {
                continue;
            }

            $method = strtolower(trim((string)($order['hinh_thuc_thanh_toan'] ?? $order['payment_method'] ?? 'cod')));
            $isOnline = $method === 'bank_transfer_qr' || str_contains($method, 'qr') || str_contains($method, 'transfer') || str_contains($method, 'vnpay');
            $paymentRaw = trim((string)($order['status_thanh_toan'] ?? $order['payment_status'] ?? ''));
            $isPaid = $this->normalizePaymentStatus($paymentRaw) === 'paid';

            if ($isOnline && !$isPaid) {
                $result['waiting_payment'] += $number;
                $paymentKey = function_exists('mb_strtolower') ? mb_strtolower($paymentRaw, 'UTF-8') : strtolower($paymentRaw);
                $hasEvidence = trim((string)($order['transaction_id'] ?? $order['ghi_chu_thanh_toan'] ?? '')) !== '';
                if ($hasEvidence || str_contains($paymentKey, 'xác minh') || str_contains($paymentKey, 'xac minh') || str_contains($paymentKey, 'processing')) {
                    $result['payment_reconciliation'] += $number;
                }
            }

            if ($status === 'shipping') {
                $result['shipping'] += $number;
            }

            $readyForConfirmation = $status === 'pending' && (!$isOnline || $isPaid);
            if (!$readyForConfirmation) {
                continue;
            }
            $result['pending_confirmation'] += $number;

            $dateText = $this->formatMongoDateForStorage($order['ngay_dat'] ?? $order['created_at'] ?? null);
            $timestamp = $dateText !== '' ? strtotime($dateText) : false;
            if ($timestamp !== false && $timestamp <= $cutoff) {
                $result['overdue_confirmation'] += $number;
            }
        }

        return $result;
    }

    /** Keep each notice query indexable and bounded, but send them in one command. */
    private function notificationDocuments(int $orderLimit): array {
        $sources = [
            'orders' => [['ma_hoa_don' => ['$exists' => true]], $orderLimit],
            'reviews' => [['loai' => 'review'], 5],
            'questions' => [['loai' => ['$in' => ['hoi_dap_moi', 'question']]], 5],
        ];
        $pipeline = [];
        foreach ($sources as $kind => [$filter, $limit]) {
            $stages = [
                ['$match' => $filter],
                ['$sort' => ['created_at' => -1, 'ma_thong_bao' => -1]],
                ['$limit' => $limit],
                ['$project' => ['_id' => 0, 'kind' => ['$literal' => $kind], 'document' => '$$ROOT']],
            ];
            if (!$pipeline) $pipeline = $stages;
            else $pipeline[] = ['$unionWith' => ['coll' => 'thong_bao', 'pipeline' => $stages]];
        }
        $pipeline[] = ['$unionWith' => ['coll' => 'thong_bao', 'pipeline' => [
            ['$match' => ['$and' => [
                ['$or' => [['ma_hoa_don' => ['$exists' => true]], ['loai' => 'review'],
                    ['loai' => ['$in' => ['hoi_dap_moi', 'question']]]]],
                ['$or' => [['da_doc' => false], ['da_doc' => ['$exists' => false]]]],
            ]]],
            ['$count' => 'n'],
            ['$project' => ['_id' => 0, 'kind' => ['$literal' => 'unread'], 'n' => 1]],
        ]]];
        // $unionWith does not guarantee output ordering; preserve each menu's original order.
        $pipeline[] = ['$sort' => ['document.created_at' => -1, 'document.ma_thong_bao' => -1]];
        $documents = ['orders' => [], 'reviews' => [], 'questions' => [], 'unread_count' => 0];
        foreach ($this->db->thong_bao->aggregate($pipeline) as $row) {
            $kind = (string)$row['kind'];
            if ($kind === 'unread') $documents['unread_count'] = (int)$row['n'];
            elseif (isset($sources[$kind])) $documents[$kind][] = $row['document'];
        }
        return $documents;
    }

    public function getNotificationCenterData(int $orderLimit = 5, int $chatLimit = 5): array {
        $orderLimit = max(1, min(10, $orderLimit));
        $chatLimit = max(1, min(10, $chatLimit));

        // Đếm đơn chờ xử lý bằng một aggregate theo trạng thái thay vì quét toàn bộ hoa_don.
        $pendingOrdersCount = 0;
        foreach ($this->db->hoa_don->aggregate([
            ['$group' => ['_id' => '$trang_thai', 'n' => ['$sum' => 1]]],
        ]) as $statusGroup) {
            $statusGroup = (array)$statusGroup;
            if ($this->normalizeOrderStatus($statusGroup['_id'] ?? '') === 'pending') {
                $pendingOrdersCount += (int)($statusGroup['n'] ?? 0);
            }
        }

        $pendingChatsCount = count($this->chatConversationRows(true));

        $orders = [];
        $notifications = $this->notificationDocuments($orderLimit);
        $notificationDocs = $notifications['orders'];

        // Gom thông báo, nạp đơn hàng và khách hàng bằng truy vấn $in thay vì findOne từng dòng.
        $notices = [];
        $orderIds = [];
        foreach ($notificationDocs as $doc) {
            $notice = (array)$doc;
            $orderId = (int)($notice['ma_hoa_don'] ?? 0);
            $notices[] = [$notice, $orderId];
            if ($orderId > 0) {
                $orderIds[$orderId] = $orderId;
            }
        }
        $orderDocsByKey = [];
        if ($orderIds) {
            foreach ($this->db->hoa_don->find(['ma_hoa_don' => ['$in' => array_values($orderIds)]]) as $orderDoc) {
                $key = $this->mongoLookupKey(((array)$orderDoc)['ma_hoa_don'] ?? null);
                if (!isset($orderDocsByKey[$key])) {
                    $orderDocsByKey[$key] = $orderDoc;
                }
            }
        }
        $notifyCustomerIds = [];
        foreach ($orderDocsByKey as $orderDoc) {
            $maKh = ((array)$orderDoc)['ma_kh'] ?? null;
            if (!empty($maKh)) {
                $notifyCustomerIds[] = $maKh;
            }
        }
        $notifyCustomers = $this->fetchCustomersByMaKh($notifyCustomerIds);

        foreach ($notices as [$notice, $orderId]) {
            $order = $orderId > 0 ? (array)($orderDocsByKey[$this->mongoLookupKey($orderId)] ?? []) : [];
            if (!empty($order['ma_kh'])) {
                $kh = $notifyCustomers[$this->mongoLookupKey($order['ma_kh'])] ?? null;
                if ($kh) {
                    $order['ho_ten'] = $kh['ho_ten'];
                    $order['email'] = $kh['email'];
                }
            }
            $order['ma_hoa_don'] = $orderId;
            $order['tieu_de_thong_bao'] = (string)($notice['tieu_de'] ?? 'Thông báo đơn hàng');
            $order['noi_dung_thong_bao'] = (string)($notice['noi_dung'] ?? '');
            $order['tong_tien'] = $order['tong_tien'] ?? ($notice['tong_tien'] ?? 0);
            $order['thoi_gian'] = $this->formatMongoDateForStorage($notice['created_at'] ?? null);
            $orders[] = $order;
        }

        $reviewNotices = [];
        foreach ($notifications['reviews'] as $doc) {
            $notice = (array)$doc;
            $notice['thoi_gian'] = $this->formatMongoDateForStorage($notice['created_at'] ?? null);
            $reviewNotices[] = $notice;
        }

        $questionNotices = [];
        foreach ($notifications['questions'] as $doc) {
            $notice = (array)$doc;
            $notice['thoi_gian'] = $this->formatMongoDateForStorage($notice['created_at'] ?? $notice['ngay_tao'] ?? null);
            $questionNotices[] = $notice;
        }

        $conversations = $this->listChatConversations(true, $chatLimit);
        $latestOrder = $orders[0] ?? [];
        $latestChat = $conversations[0] ?? [];

        return [
            'pending_orders_count' => $pendingOrdersCount,
            'pending_chats_count' => $pendingChatsCount,
            'unread_order_notifications_count' => $notifications['unread_count'],
            'orders' => $orders,
            'reviews' => $reviewNotices,
            'questions' => $questionNotices,
            'chats' => $conversations,
            'latest_order_marker' => ($latestOrder['ma_hoa_don'] ?? '') . '|' . ($latestOrder['thoi_gian'] ?? ''),
            'latest_chat_marker' => ($latestChat['ma_kh'] ?? '') . '|' . ($latestChat['cap_nhat_cuoi'] ?? ''),
        ];
    }

    public function markOrderNotificationsRead(): void {
        try {
            $this->db->thong_bao->updateMany(
                ['$or' => [
                    ['ma_hoa_don' => ['$exists' => true]],
                    ['loai' => 'review'],
                    ['loai' => ['$in' => ['hoi_dap_moi', 'question']]],
                ]],
                ['$set' => ['da_doc' => true, 'updated_at' => new \MongoDB\BSON\UTCDateTime()]]
            );
        } catch (Throwable $e) {
            error_log('markOrderNotificationsRead error: ' . $e->getMessage());
        }
    }

    private function getRevenueOrderDate(array $order): string {
        return $this->formatMongoDateForStorage($order['ngay_hoan_thanh'] ?? $order['thoi_gian_hoan_thanh'] ?? $order['ngay_dat'] ?? $order['created_at'] ?? null);
    }

    private function isOrderInReportRange(array $order, string $startDate = '', string $endDate = ''): bool {
        $dateText = $this->getRevenueOrderDate($order);
        if ($dateText === '') {
            return false;
        }

        $timestamp = strtotime($dateText);
        if ($timestamp === false || $timestamp <= 0) {
            return false;
        }

        if ($startDate !== '' && $timestamp < strtotime($startDate . ' 00:00:00')) {
            return false;
        }
        if ($endDate !== '' && $timestamp > strtotime($endDate . ' 23:59:59')) {
            return false;
        }

        return true;
    }

    /**
     * Trả về doanh thu theo từng ngày trong khoảng chọn, bao gồm cả ngày không có đơn.
     * Dùng cùng isRevenueOrder() để dashboard, báo cáo và KPI không lệch nhau.
     */
    public function getDailySalesTrend(string $startDate = '', string $endDate = ''): array {
        $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
        $today = new DateTimeImmutable('today', $timezone);

        $start = $startDate !== ''
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $timezone)
            : $today->modify('-6 days');
        $end = $endDate !== ''
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $timezone)
            : $today;

        if (!$start instanceof DateTimeImmutable || !$end instanceof DateTimeImmutable || $start > $end) {
            return [];
        }

        $rows = [];
        for ($cursor = $start; $cursor <= $end; $cursor = $cursor->modify('+1 day')) {
            $key = $cursor->format('Y-m-d');
            $rows[$key] = [
                'ngay' => $key,
                'nhan' => $cursor->format('d/m'),
                'nhan_day_du' => $cursor->format('d/m/Y'),
                'so_don' => 0,
                'doanh_thu' => 0,
                'gia_tri_trung_binh' => 0,
            ];
        }

        foreach ($this->ordersInRange($start->format('Y-m-d'), $end->format('Y-m-d')) as $orderDoc) {
            $order = (array)$orderDoc;
            if (!$this->isRevenueOrder($order)) {
                continue;
            }

            $dateText = $this->getRevenueOrderDate($order);
            $orderDate = $dateText !== '' ? new DateTimeImmutable($dateText, $timezone) : null;
            if (!$orderDate) {
                continue;
            }

            $key = $orderDate->format('Y-m-d');
            if (!isset($rows[$key])) {
                continue;
            }

            $rows[$key]['so_don']++;
            $rows[$key]['doanh_thu'] += (int)($order['tong_tien'] ?? 0);
        }

        foreach ($rows as &$row) {
            $row['gia_tri_trung_binh'] = $row['so_don'] > 0
                ? (int)round($row['doanh_thu'] / $row['so_don'])
                : 0;
        }
        unset($row);

        return array_values($rows);
    }

    /**
     * Trả về hoạt động thực tế theo ngày cho dashboard nhân viên.
     * Các chỉ số chỉ đếm sự kiện đã được lưu: đơn hoàn tất, phản hồi chat,
     * trả lời hỏi đáp và phản hồi đánh giá. Không dùng dữ liệu minh họa.
     */
    public function getStaffWorkloadTrend(string $startDate = '', string $endDate = ''): array {
        $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
        $today = new DateTimeImmutable('today', $timezone);

        $start = $startDate !== ''
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $timezone)
            : $today->modify('-6 days');
        $end = $endDate !== ''
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $endDate, $timezone)
            : $today;

        if (!$start instanceof DateTimeImmutable || !$end instanceof DateTimeImmutable || $start > $end) {
            return [];
        }

        $rows = [];
        for ($cursor = $start; $cursor <= $end; $cursor = $cursor->modify('+1 day')) {
            $key = $cursor->format('Y-m-d');
            $rows[$key] = [
                'ngay' => $key,
                'nhan' => $cursor->format('d/m'),
                'nhan_day_du' => $cursor->format('d/m/Y'),
                'so_don_hoan_tat' => 0,
                'so_phan_hoi_chat' => 0,
                'so_tra_loi_hoi_dap' => 0,
                'so_phan_hoi_danh_gia' => 0,
                'tong_hoat_dong' => 0,
            ];
        }

        $increment = static function (array &$rows, $value, string $field) use ($timezone): void {
            $dateText = $value instanceof \MongoDB\BSON\UTCDateTime
                ? $value->toDateTime()->setTimezone($timezone)->format('Y-m-d H:i:s')
                : trim((string)($value ?? ''));
            if ($dateText === '') {
                return;
            }

            $timestamp = strtotime($dateText);
            if ($timestamp === false || $timestamp <= 0) {
                return;
            }

            $key = (new DateTimeImmutable('@' . $timestamp))->setTimezone($timezone)->format('Y-m-d');
            if (!isset($rows[$key])) {
                return;
            }

            $rows[$key][$field]++;
            $rows[$key]['tong_hoat_dong']++;
        };

        foreach ($this->ordersInRange($start->format('Y-m-d'), $end->format('Y-m-d')) as $orderDoc) {
            $order = (array)$orderDoc;
            if ($this->normalizeOrderStatus($order['trang_thai'] ?? '') !== 'completed') {
                continue;
            }
            $increment($rows, $order['ngay_hoan_thanh'] ?? $order['thoi_gian_hoan_thanh'] ?? $order['ngay_dat'] ?? $order['created_at'] ?? null, 'so_don_hoan_tat');
        }

        foreach ($this->db->lich_su_chat->find([], ['projection' => ['ma_nv' => 1, 'thoi_gian' => 1]]) as $chatDoc) {
            $chat = (array)$chatDoc;
            if (empty($chat['ma_nv'])) {
                continue;
            }
            $increment($rows, $chat['thoi_gian'] ?? null, 'so_phan_hoi_chat');
        }

        foreach ($this->db->hoi_dap_san_pham->find([], ['projection' => ['tra_loi' => 1]]) as $questionDoc) {
            $question = (array)$questionDoc;
            $answer = $question['tra_loi'] ?? null;
            if (is_object($answer)) {
                $answer = (array)$answer;
            }
            if (!is_array($answer) || trim((string)($answer['noi_dung'] ?? '')) === '') {
                continue;
            }
            $increment($rows, $answer['ngay_tra_loi'] ?? null, 'so_tra_loi_hoi_dap');
        }

        $linkedLegacyReviewIds = [];
        foreach ($this->db->danh_gia_san_pham->find([], ['projection' => ['phan_hoi_shop' => 1, 'legacy_ma_danh_gia' => 1]]) as $reviewDoc) {
            $review = (array)$reviewDoc;
            if (isset($review['legacy_ma_danh_gia']) && $review['legacy_ma_danh_gia'] !== '') {
                $linkedLegacyReviewIds[(string)$review['legacy_ma_danh_gia']] = true;
            }
            $reply = $review['phan_hoi_shop'] ?? null;
            if (is_object($reply)) {
                $reply = (array)$reply;
            }
            if (!is_array($reply) || trim((string)($reply['noi_dung'] ?? '')) === '') {
                continue;
            }
            $increment($rows, $reply['ngay_phan_hoi'] ?? null, 'so_phan_hoi_danh_gia');
        }

        foreach ($this->db->danh_gia->find([], ['projection' => ['ma_danh_gia' => 1, 'phan_hoi' => 1, 'ngay_phan_hoi' => 1]]) as $legacyDoc) {
            $review = (array)$legacyDoc;
            if (isset($review['ma_danh_gia']) && isset($linkedLegacyReviewIds[(string)$review['ma_danh_gia']])) {
                continue;
            }
            if (trim((string)($review['phan_hoi'] ?? '')) === '') {
                continue;
            }
            $increment($rows, $review['ngay_phan_hoi'] ?? null, 'so_phan_hoi_danh_gia');
        }

        return array_values($rows);
    }

    /**
     * Phân loại sản phẩm theo trạng thái hiển thị và tồn kho hiện tại.
     * Mỗi sản phẩm chỉ thuộc một nhóm để biểu đồ luôn phản ánh đúng tổng kho.
     */
    public function getProductStatusSummary(): array {
        $counts = [
            'dang_ban' => 0,
            'sap_het_hang' => 0,
            'het_hang' => 0,
            'dang_an' => 0,
        ];
        $stockFields = ['so_luong_ton_kho', 'so_luong_ton', 'so_luong_kho', 'so_luong', 'ton_kho', 'stock', 'quantity'];
        $hiddenStatuses = ['inactive', 'hidden', 'tam_an', 'taman', 'disabled', 'off', '0'];

        $state = [];
        foreach (array_merge(['trang_thai', 'status', 'trang_thai_kho'], $stockFields) as $field) {
            $state[$field] = '$' . $field;
        }
        // Collapse identical raw states on MongoDB; PHP keeps its existing legacy
        // status/stock conversion rules, including null, strings and field priority.
        foreach ($this->db->san_pham->aggregate([
            ['$group' => ['_id' => $state, 'n' => ['$sum' => 1]]],
        ]) as $group) {
            $product = (array)$group['_id'];
            $number = (int)$group['n'];
            $visibility = strtolower(trim((string)($product['trang_thai'] ?? $product['status'] ?? 'active')));
            if (in_array($visibility, $hiddenStatuses, true)) {
                $counts['dang_an'] += $number;
                continue;
            }

            $stock = null;
            foreach ($stockFields as $field) {
                if (array_key_exists($field, $product) && $product[$field] !== null && $product[$field] !== '') {
                    $stock = max(0, (int)$product[$field]);
                    break;
                }
            }

            if (strtolower(trim((string)($product['trang_thai_kho'] ?? ''))) === 'het_hang' || ($stock !== null && $stock <= 0)) {
                $counts['het_hang'] += $number;
            } elseif ($stock !== null && $stock <= 5) {
                $counts['sap_het_hang'] += $number;
            } else {
                $counts['dang_ban'] += $number;
            }
        }

        $counts['tong'] = array_sum($counts);
        return $counts;
    }

    public function getRevenueByMonth(int $limit = 6, string $startDate = '', string $endDate = ''): array {
        $limit = max(1, min(120, $limit));
        $months = [];

        foreach ($this->revenueOrdersInRange($startDate, $endDate) as $doc) {
            $order = (array)$doc;
            if (!$this->isRevenueOrder($order) || !$this->isOrderInReportRange($order, $startDate, $endDate)) {
                continue;
            }

            $dateText = $this->getRevenueOrderDate($order);
            if ($dateText === '') {
                continue;
            }

            $monthKey = date('Y-m', strtotime($dateText));
            if (!isset($months[$monthKey])) {
                $months[$monthKey] = [
                    'thang' => date('m/Y', strtotime($dateText)),
                    'so_don' => 0,
                    'doanh_thu' => 0,
                ];
            }
            $months[$monthKey]['so_don']++;
            $months[$monthKey]['doanh_thu'] += (int)($order['tong_tien'] ?? 0);
        }

        krsort($months);
        return array_slice(array_values($months), 0, $limit);
    }

    public function getTopProductsByRevenue(int $limit = 8, string $startDate = '', string $endDate = ''): array {
        $limit = max(1, min(30, $limit));
        $completedOrderIds = [];
        foreach ($this->revenueOrdersInRange($startDate, $endDate) as $doc) {
            $order = (array)$doc;
            if ($this->isRevenueOrder($order) && $this->isOrderInReportRange($order, $startDate, $endDate)) {
                $completedOrderIds[] = $order['ma_hoa_don'];
            }
        }

        if (empty($completedOrderIds)) {
            return [];
        }

        $items = [];
        $lineRows = [];
        $cursor = $this->db->chi_tiet_hoa_don->aggregate([
            ['$match' => ['ma_hoa_don' => ['$in' => $completedOrderIds]]],
            ['$project' => ['_id' => 0, 'p' => '$ma_san_pham', 'q' => '$so_luong', 'a' => '$don_gia']],
        ]);
        foreach ($cursor as $doc) {
            $wire = (array)$doc;
            $row = ['ma_san_pham' => $wire['p'] ?? '', 'so_luong' => $wire['q'] ?? null, 'don_gia' => $wire['a'] ?? null];
            $productId = (string)($row['ma_san_pham'] ?? '');
            if ($productId === '') {
                continue;
            }
            $lineRows[] = [$productId, $row];
        }

        foreach ($lineRows as [$productId, $row]) {
            if (!isset($items[$productId])) {
                $items[$productId] = [
                    'ma_san_pham' => $productId,
                    'ten_san_pham' => $productId,
                    'so_don_vi' => 0,
                    'doanh_thu' => 0,
                ];
            }
            $qty = max(0, (int)($row['so_luong'] ?? 0));
            $items[$productId]['so_don_vi'] += $qty;
            $items[$productId]['doanh_thu'] += $qty * (int)($row['don_gia'] ?? 0);
        }

        usort($items, static fn($a, $b) => (int)$b['doanh_thu'] <=> (int)$a['doanh_thu']);
        $items = array_slice(array_values($items), 0, $limit);
        // Names do not participate in revenue, ties or pagination. Fetch only
        // the selected rows; exports retain their requested (up to 30) names.
        $productNames = $this->lookupProductNamesByIds(array_column($items, 'ma_san_pham'));
        foreach ($items as &$item) $item['ten_san_pham'] = $productNames[$item['ma_san_pham']] ?? $item['ma_san_pham'];
        unset($item);
        return $items;
    }

    /**
     * Trả về map [id dạng chuỗi => ten_san_pham] bằng truy vấn $in theo lô, tương đương findOne với
     * $or {ma_san_pham|id} x {chuỗi|số nguyên} cho từng id. Id không tìm thấy (hoặc không có tên) sẽ vắng mặt
     * trong map để người gọi giữ nguyên cách dự phòng cũ (hiển thị chính id).
     */
    private function lookupProductNamesByIds(array $productIds): array {
        $requested = [];
        $byInt = [];
        foreach ($productIds as $id) {
            $id = (string)$id;
            $requested[$id] = true;
            if (is_numeric($id)) {
                $byInt[(int)$id][$id] = true;
            }
        }
        if (!$requested) {
            return [];
        }

        $resolve = static function ($value) use ($requested, $byInt): array {
            if (is_string($value)) {
                return isset($requested[$value]) ? [$value] : [];
            }
            if ($value instanceof \MongoDB\BSON\Int64) {
                $value = (int)(string)$value;
            }
            if (is_float($value)) {
                if ($value != floor($value)) {
                    return [];
                }
                $value = (int)$value;
            }
            if (is_int($value) && isset($byInt[$value])) {
                return array_map('strval', array_keys($byInt[$value]));
            }
            return [];
        };

        $names = [];
        $found = [];
        foreach (array_chunk(array_keys($requested), 400) as $chunk) {
            $values = [];
            foreach ($chunk as $id) {
                $id = (string)$id;
                $values[] = $id;
                if (is_numeric($id)) {
                    $values[] = (int)$id;
                }
            }
            $cursor = $this->db->san_pham->find(
                ['$or' => [['ma_san_pham' => ['$in' => $values]], ['id' => ['$in' => $values]]]],
                ['projection' => ['ma_san_pham' => 1, 'id' => 1, 'ten_san_pham' => 1]]
            );
            foreach ($cursor as $doc) {
                $product = (array)$doc;
                $matched = array_merge($resolve($product['ma_san_pham'] ?? null), $resolve($product['id'] ?? null));
                foreach ($matched as $key) {
                    $key = (string)$key;
                    if (isset($found[$key])) {
                        continue;
                    }
                    $found[$key] = true;
                    if (isset($product['ten_san_pham'])) {
                        $names[$key] = $product['ten_san_pham'];
                    }
                }
            }
        }
        return $names;
    }

    public function listCategories(string $keyword = ''): array {
        $keyword = trim($keyword);
        $cursor = $this->db->danh_muc->find([]);
        $byId = [];
        $children = [];
        $roots = [];

        foreach ($cursor as $doc) {
            $cat = (array)$doc;
            if (!isset($cat['ma_danh_muc']) || !is_numeric($cat['ma_danh_muc'])) {
                continue;
            }
            $id = (int)$cat['ma_danh_muc'];
            $cat['ma_danh_muc'] = $id;
            $cat['ten_danh_muc'] = trim((string)($cat['ten_danh_muc'] ?? $cat['danh_muc_day_du'] ?? ''));
            $cat['parent_id'] = (isset($cat['parent_id']) && $cat['parent_id'] !== null && $cat['parent_id'] !== '' && is_numeric($cat['parent_id']))
                ? (int)$cat['parent_id']
                : null;
            $cat['level'] = isset($cat['level']) && is_numeric($cat['level']) ? (int)$cat['level'] : 1;
            $cat['thu_tu_hien_thi'] = isset($cat['thu_tu_hien_thi']) && is_numeric($cat['thu_tu_hien_thi']) ? (int)$cat['thu_tu_hien_thi'] : 999;
            $byId[$id] = $cat;
        }

        foreach ($byId as $id => $cat) {
            $pid = $cat['parent_id'];
            if ($pid !== null && isset($byId[$pid]) && $pid !== $id) {
                $children[$pid][] = $id;
            } else {
                $roots[] = $id;
            }
        }

        $sortFn = function (int $a, int $b) use ($byId): int {
            $orderA = $byId[$a]['thu_tu_hien_thi'] ?? 999;
            $orderB = $byId[$b]['thu_tu_hien_thi'] ?? 999;
            if ($orderA !== $orderB) {
                return $orderA <=> $orderB;
            }
            return $a <=> $b;
        };

        usort($roots, $sortFn);
        foreach ($children as $pid => &$cList) {
            usort($cList, $sortFn);
        }
        unset($cList);

        // Single aggregation for direct product counts
        $directCounts = [];
        $countCursor = $this->db->san_pham->aggregate([
            ['$group' => ['_id' => '$ma_danh_muc', 'so_luong' => ['$sum' => 1]]]
        ]);
        foreach ($countCursor as $row) {
            if ($row['_id'] !== null && $row['_id'] !== '' && is_numeric($row['_id'])) {
                $cid = (int)$row['_id'];
                $directCounts[$cid] = ($directCounts[$cid] ?? 0) + (int)$row['so_luong'];
            }
        }

        $recursiveCounts = [];
        $calcRecursive = function (int $nodeId, array $visited = []) use (&$calcRecursive, $children, $directCounts, &$recursiveCounts): int {
            if (isset($recursiveCounts[$nodeId])) {
                return $recursiveCounts[$nodeId];
            }
            if (isset($visited[$nodeId])) {
                return 0;
            }
            $visited[$nodeId] = true;
            $sum = $directCounts[$nodeId] ?? 0;
            foreach ($children[$nodeId] ?? [] as $childId) {
                $sum += $calcRecursive($childId, $visited);
            }
            $recursiveCounts[$nodeId] = $sum;
            return $sum;
        };

        foreach (array_keys($byId) as $id) {
            $calcRecursive($id);
        }

        $orderedIds = [];
        $traverse = function (int $nodeId, array $visited = []) use (&$traverse, $children, &$orderedIds): void {
            if (isset($visited[$nodeId])) return;
            $visited[$nodeId] = true;
            $orderedIds[] = $nodeId;
            foreach ($children[$nodeId] ?? [] as $childId) {
                $traverse($childId, $visited);
            }
        };
        foreach ($roots as $rootId) {
            $traverse($rootId);
        }
        foreach (array_keys($byId) as $id) {
            if (!in_array($id, $orderedIds, true)) {
                $orderedIds[] = $id;
            }
        }

        $items = [];
        foreach ($orderedIds as $id) {
            $cat = $byId[$id];
            $pid = $cat['parent_id'];
            $childList = $children[$id] ?? [];
            $isLeaf = empty($childList) && (!array_key_exists('is_leaf', $cat) || $cat['is_leaf'] !== false);

            $cat['parent_name'] = ($pid !== null && isset($byId[$pid])) ? $byId[$pid]['ten_danh_muc'] : '';
            $cat['children_count'] = count($childList);
            $cat['is_leaf'] = $isLeaf;
            $cat['direct_product_count'] = $directCounts[$id] ?? 0;
            $cat['recursive_product_count'] = $recursiveCounts[$id] ?? 0;
            $cat['so_san_pham'] = $isLeaf ? $cat['direct_product_count'] : $cat['recursive_product_count'];

            $items[] = $cat;
        }

        return $this->filterCategories($items, $keyword);
    }

    public function filterCategories(array $items, string $keyword = ''): array {
        $keyword = trim($keyword);
        if ($keyword === '') return $items;
        return array_values(array_filter($items, static function (array $cat) use ($keyword): bool {
            $id = (int)$cat['ma_danh_muc'];
            $haystack = implode(' ', ['#' . $id, (string)$id, $cat['ten_danh_muc'], $cat['parent_name'],
                (string)($cat['full_path'] ?? $cat['danh_muc_day_du'] ?? ''), (string)($cat['mo_ta'] ?? '')]);
            return mb_stripos($haystack, $keyword, 0, 'UTF-8') !== false;
        }));
    }

    public function getCategoryById(int $id): ?array {
        $doc = $this->db->danh_muc->findOne(['ma_danh_muc' => $id]);
        return $doc ? (array) $doc : null;
    }

    private function slugifyCategoryName(string $str): string {
        $str = mb_strtolower(trim($str), 'UTF-8');
        $map = [
            'a' => 'à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ',
            'e' => 'è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ',
            'i' => 'ì|í|ị|ỉ|ĩ',
            'o' => 'ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ',
            'u' => 'ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ',
            'y' => 'ỳ|ý|ỵ|ỷ|ỹ',
            'd' => 'đ',
        ];
        foreach ($map as $ascii => $regex) {
            $str = preg_replace('/(' . $regex . ')/u', $ascii, $str);
        }
        $str = preg_replace('/[^a-z0-9]+/', '-', $str);
        return trim((string)$str, '-');
    }

    public function saveCategory(array $data, ?int $id = null): bool {
        $this->lastErrorMessage = null;
        $name = trim((string)($data['ten_danh_muc'] ?? ''));

        if ($name === '') {
            $this->lastErrorMessage = 'Vui lòng nhập tên danh mục.';
            return false;
        }

        $regex = new \MongoDB\BSON\Regex('^' . preg_quote($name) . '$', 'i');
        $filter = ['ten_danh_muc' => $regex];
        if ($id !== null) {
            $filter['ma_danh_muc'] = ['$ne' => $id];
        }

        if ($this->db->danh_muc->countDocuments($filter) > 0) {
            $this->lastErrorMessage = 'Tên danh mục đã tồn tại. Vui lòng nhập tên khác.';
            return false;
        }

        $byId = [];
        foreach ($this->listCategories() as $category) $byId[(int)$category['ma_danh_muc']] = $category;
        $existing = $id !== null ? ($byId[$id] ?? null) : null;
        if ($id !== null && !$existing) {
            $this->lastErrorMessage = 'Danh mục cần cập nhật không còn tồn tại.';
            return false;
        }
        $rawParentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : ($existing['parent_id'] ?? null);
        $parentId = null;
        if ($rawParentId !== null && $rawParentId !== '') {
            if (!is_scalar($rawParentId) || !is_numeric($rawParentId) || (int)$rawParentId <= 0
                || (float)(int)$rawParentId !== (float)$rawParentId) {
                $this->lastErrorMessage = 'Danh mục cha không hợp lệ. Chọn một danh mục trong danh sách.';
                return false;
            }
            $parentId = (int)$rawParentId;
        }

        if ($id !== null && $id > 0 && $parentId === $id) {
            $this->lastErrorMessage = 'Danh mục không thể chọn chính nó làm danh mục cha.';
            return false;
        }

        $ancestors = [];
        $visited = [];
        $cursor = $parentId;
        while ($cursor !== null) {
            if ($cursor === $id || isset($visited[$cursor]) || !isset($byId[$cursor])) {
                $this->lastErrorMessage = 'Danh mục cha không hợp lệ hoặc tạo vòng lặp phân cấp.';
                return false;
            }
            $visited[$cursor] = true;
            array_unshift($ancestors, $byId[$cursor]['ten_danh_muc']);
            $cursor = $byId[$cursor]['parent_id'];
        }
        $level = count($ancestors) + 1;
        $fullPath = implode(' -> ', array_merge(['Sức Khỏe - Làm Đẹp'], $ancestors, [$name]));
        if ($parentId !== null) {
            // Prevent attaching a child under a leaf category that already holds products directly
            $parentDirectProducts = (int)$byId[$parentId]['direct_product_count'];
            if ($parentDirectProducts > 0) {
                $this->lastErrorMessage = 'Danh mục cha #' . $parentId . ' đang chứa trực tiếp ' . $parentDirectProducts . ' sản phẩm (danh mục lá), không thể thêm danh mục con bên dưới.';
                return false;
            }
        }

        $descendants = $this->categoryDescendantUpdates($byId, $id, $level, $fullPath);
        if ($descendants === null) return false;
        $isLeaf = $existing ? (int)$existing['children_count'] === 0 : true;
        $desc = trim((string)($data['mo_ta'] ?? $existing['mo_ta'] ?? ''));
        $status = trim((string)($data['status'] ?? $data['trang_thai'] ?? $existing['trang_thai'] ?? $existing['status'] ?? 'active'));

        $payload = [
            'ten_danh_muc' => $name,
            'mo_ta' => $desc,
            'status' => $status,
            'trang_thai' => $status,
            'parent_id' => $parentId,
            'level' => $level,
            'is_leaf' => $isLeaf,
            'slug' => $this->slugifyCategoryName($name),
            'full_path' => $fullPath,
            'danh_muc_day_du' => $fullPath,
            'thu_tu_hien_thi' => isset($data['thu_tu_hien_thi']) && is_numeric($data['thu_tu_hien_thi'])
                ? (int)$data['thu_tu_hien_thi']
                : (int)($existing['thu_tu_hien_thi'] ?? 99),
            'updated_at' => new \MongoDB\BSON\UTCDateTime(),
        ];

        try {
            if ($id !== null && $id > 0) {
                $this->db->danh_muc->updateOne(['ma_danh_muc' => $id], ['$set' => $payload]);
            } else {
                $payload['ma_danh_muc'] = $this->getNextNumericId('danh_muc', 'ma_danh_muc');
                $payload['created_at'] = new \MongoDB\BSON\UTCDateTime();
                $this->db->danh_muc->insertOne($payload);
            }
            $targetId = $id ?? (int)$payload['ma_danh_muc'];
            foreach ($descendants as $childId => $childPayload) {
                $this->db->danh_muc->updateOne(['ma_danh_muc' => $childId], ['$set' => $childPayload]);
            }
            foreach ([$targetId => $payload] + $descendants as $categoryId => $change) {
                $before = $byId[$categoryId] ?? null;
                $changedName = $categoryId === $targetId ? $name : (string)($before['ten_danh_muc'] ?? '');
                if (!$before || ($before['full_path'] ?? '') !== $change['full_path'] || $before['ten_danh_muc'] !== $changedName) {
                    $this->db->san_pham->updateMany(['ma_danh_muc' => ['$in' => [$categoryId, (string)$categoryId]]],
                        ['$set' => ['danh_muc_day_du' => $change['full_path'], 'loai_san_pham' => $changedName,
                            'updated_at' => $payload['updated_at']]]);
                }
            }
            foreach (array_unique([$parentId, $existing['parent_id'] ?? null]) as $refreshId) {
                $this->refreshCategoryLeafState($refreshId === null ? null : (int)$refreshId);
            }
            SanPham::clearLookupCache();
            SanPham::clearSimpleRecommenderCache();
            if (class_exists('CacheService')) CacheService::getInstance()->deleteByPattern('product:detail:*');
            return true;
        } catch (Throwable $e) {
            $this->lastErrorMessage = 'Không thể lưu danh mục lúc này.';
            return false;
        }
    }

    /** Validate the entire move before the first write; existing category IDs stay unchanged. */
    private function categoryDescendantUpdates(array $byId, ?int $id, int $level, string $path): ?array {
        $updates = [];
        $queue = [[$id, $level, $path]];
        $visited = [];
        for ($index = 0; $index < count($queue); $index++) {
            [$currentId, $currentLevel, $currentPath] = $queue[$index];
            if ($currentLevel > 3) {
                $this->lastErrorMessage = 'Cây danh mục hỗ trợ tối đa 3 cấp. Hãy chọn danh mục cha ở cấp cao hơn.';
                return null;
            }
            if ($currentId === null) continue;
            if (isset($visited[$currentId])) {
                $this->lastErrorMessage = 'Cây danh mục đang có vòng lặp. Không thể di chuyển nhóm này.';
                return null;
            }
            $visited[$currentId] = true;
            if ($currentId !== $id) $updates[$currentId] = ['level' => $currentLevel,
                'full_path' => $currentPath, 'danh_muc_day_du' => $currentPath,
                'updated_at' => new \MongoDB\BSON\UTCDateTime()];
            foreach ($byId as $childId => $child) {
                if ($child['parent_id'] === $currentId) $queue[] = [$childId, $currentLevel + 1,
                    $currentPath . ' -> ' . $child['ten_danh_muc']];
            }
        }
        return $updates;
    }

    private function refreshCategoryLeafState(?int $id): void {
        if ($id === null) return;
        $hasChildren = $this->db->danh_muc->countDocuments(['parent_id' => ['$in' => [$id, (string)$id]]]) > 0;
        $this->db->danh_muc->updateOne(['ma_danh_muc' => $id], ['$set' => ['is_leaf' => !$hasChildren,
            'updated_at' => new \MongoDB\BSON\UTCDateTime()]]);
    }

    public function deleteCategory(int $id, bool $deleteProducts = false): bool {
        $this->lastErrorMessage = null;

        // Rule 2: Do NOT allow deleting a parent category if it still has child categories
        $childCount = $this->db->danh_muc->countDocuments(['parent_id' => ['$in' => [$id, (string)$id]]]);
        if ($childCount > 0) {
            $this->lastErrorMessage = 'Không thể xóa danh mục cha khi vẫn còn ' . number_format($childCount, 0, ',', '.') . ' danh mục con trực thuộc.';
            return false;
        }

        // Rule 3: Do NOT allow deleting a leaf category if it still has products (no migration target)
        $referencedCount = $this->db->san_pham->countDocuments(['ma_danh_muc' => ['$in' => [$id, (string)$id]]]);
        if ($referencedCount > 0) {
            $this->lastErrorMessage = 'Không thể xóa danh mục lá đang có ' . number_format($referencedCount, 0, ',', '.') . ' sản phẩm. Vui lòng chuyển sản phẩm sang danh mục lá khác trước khi xóa.';
            return false;
        }

        try {
            $before = $this->getCategoryById($id);
            $this->db->danh_muc->deleteOne(['ma_danh_muc' => $id]);
            $this->refreshCategoryLeafState(isset($before['parent_id']) && is_numeric($before['parent_id']) ? (int)$before['parent_id'] : null);
            SanPham::clearLookupCache();
            SanPham::clearSimpleRecommenderCache();
            return true;
        } catch (Throwable $e) {
            $this->lastErrorMessage = 'Không thể xóa danh mục lúc này.';
            return false;
        }
    }

    public function listCustomers(string $keyword = '', string $loaiKh = ''): array {
        $filter = [];
        $keyword = trim($keyword);
        if ($keyword !== '') {
            $regex = new \MongoDB\BSON\Regex(preg_quote($keyword), 'i');
            $filter['$or'] = [
                ['ho_ten' => $regex],
                ['email' => $regex],
                ['so_dien_thoai' => $regex]
            ];
        }

        $loaiKh = trim($loaiKh);
        if ($loaiKh !== '') {
            $filter['loaikh'] = new \MongoDB\BSON\Regex('^' . preg_quote($loaiKh) . '$', 'i');
        }

        $options = ['sort' => ['ma_kh' => -1]];
        $cursor = $this->db->khach_hang->find($filter, $options);
        $items = [];

        $customers = [];
        $customerIds = [];
        foreach ($cursor as $doc) {
            $customers[] = (array) $doc;
        }
        foreach ($customers as $kh) {
            $customerIds[$this->mongoLookupKey($kh['ma_kh'] ?? null)] ??= $kh['ma_kh'] ?? null;
        }

        // Một truy vấn $in theo lô thay cho find theo từng khách; gom đếm/tổng ở PHP, khóa theo kiểu giá trị lưu trữ.
        $orderCounts = [];
        $orderTotals = [];
        foreach (array_chunk(array_values($customerIds), 1000) as $chunk) {
            $orderCursor = $this->db->hoa_don->find(
                ['ma_kh' => ['$in' => $chunk]],
                ['projection' => ['ma_kh' => 1, 'tong_tien' => 1]]
            );
            foreach ($orderCursor as $order) {
                $order = (array) $order;
                $key = $this->mongoLookupKey($order['ma_kh'] ?? null);
                $orderCounts[$key] = ($orderCounts[$key] ?? 0) + 1;
                $orderTotals[$key] = ($orderTotals[$key] ?? 0) + (int)($order['tong_tien'] ?? 0);
            }
        }

        foreach ($customers as $kh) {
            $key = $this->mongoLookupKey($kh['ma_kh'] ?? null);
            $kh['tong_don'] = $orderCounts[$key] ?? 0;
            $kh['tong_chi_tieu'] = $orderTotals[$key] ?? 0;
            $items[] = $kh;
        }
        return $items;
    }

    public function getCustomerById(int $id): ?array {
        $doc = $this->db->khach_hang->findOne(['ma_kh' => $id]);
        return $doc ? (array) $doc : null;
    }

    public function saveCustomer(array $data, ?int $id = null): bool {
        $name = trim((string)($data['ho_ten'] ?? ''));
        $emailInput = trim((string)($data['email'] ?? ''));
        $email = function_exists('mb_strtolower') ? mb_strtolower($emailInput, 'UTF-8') : strtolower($emailInput);
        $password = (string)($data['mat_khau'] ?? '');
        if ($name === '') {
            $this->lastErrorMessage = 'Vui lòng nhập họ tên khách hàng.';
            return false;
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->lastErrorMessage = 'Email khách hàng không hợp lệ.';
            return false;
        }
        if ($password !== '' && strlen($password) < 8) {
            $this->lastErrorMessage = 'Mật khẩu phải có ít nhất 8 ký tự.';
            return false;
        }

        $oldEmail = '';
        if ($id !== null && $id > 0) {
            $existing = $this->getCustomerById($id);
            if (!$existing) {
                $this->lastErrorMessage = 'Không tìm thấy khách hàng cần cập nhật.';
                return false;
            }
            $oldEmail = trim((string)($existing['email'] ?? ''));
        }

        if ($email !== '') {
            $emailRegex = new \MongoDB\BSON\Regex('^' . preg_quote($email, '/') . '$', 'i');
            $sameEmailAsCurrent = $oldEmail !== '' && strcasecmp($oldEmail, $email) === 0;
            if (!$sameEmailAsCurrent) {
                $duplicateCustomer = $this->db->khach_hang->findOne(['email' => $emailRegex]);
                if ($duplicateCustomer) {
                    $duplicateId = (int)($duplicateCustomer['ma_kh'] ?? 0);
                    $this->lastErrorMessage = 'Email này đã thuộc khách hàng #' . $duplicateId . '. Hãy mở hồ sơ đó để cập nhật.';
                    return false;
                }
                if ($this->db->nguoidung->findOne(['email' => $emailRegex])) {
                    $this->lastErrorMessage = 'Email này đã có tài khoản đăng nhập.';
                    return false;
                }
            }
            if ($this->db->nhan_vien->findOne(['email' => $emailRegex])) {
                $this->lastErrorMessage = 'Email này đang được dùng cho tài khoản nhân viên.';
                return false;
            }
        }

        $payload = [
            'ho_ten' => $name,
            'email' => $email !== '' ? $email : null,
            'so_dien_thoai' => trim((string)($data['so_dien_thoai'] ?? '')) ?: null,
            'gioi_tinh' => trim((string)($data['gioi_tinh'] ?? '')) ?: null,
            'nam_sinh' => trim((string)($data['nam_sinh'] ?? '')) !== '' ? (int)$data['nam_sinh'] : null,
            'dia_chi' => trim((string)($data['dia_chi'] ?? '')) ?: null,
            'updated_at' => new \MongoDB\BSON\UTCDateTime()
        ];

        try {
            if ($id !== null && $id > 0) {
                $this->db->khach_hang->updateOne(['ma_kh' => $id], ['$set' => $payload]);
                if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }
                $data['__old_email'] = $oldEmail;
                $this->syncNguoiDungByCustomer($id, $data);
                return true;
            }

            // Tạo mới khách hàng
            // Nếu có nhập email, bắt buộc phải nhập mật khẩu
            if ($email !== '') {
                if (trim($password) === '') {
                    $this->lastErrorMessage = 'Mật khẩu là bắt buộc khi điền email khách hàng.';
                    return false;
                }
            }

            $payload['ma_kh'] = $this->getNextNumericId('khach_hang', 'ma_kh');
            $payload['created_at'] = new \MongoDB\BSON\UTCDateTime();
            $this->db->khach_hang->insertOne($payload);
            if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }

            // Tạo tài khoản đăng nhập nguoidung tương ứng nếu có email
            if ($email !== '') {
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $newUserId = $this->getNextNumericId('nguoidung', 'id');
                
                $this->db->nguoidung->insertOne([
                    'id' => $newUserId,
                    'ho_ten' => $name,
                    'email' => $email,
                    'mat_khau' => $hash,
                    'terms_agree' => true,
                    'privacy_consent' => true,
                    'recommendation_consent' => true,
                    'created_at' => new \MongoDB\BSON\UTCDateTime()
                ]);
            }
            return true;
        } catch (Throwable $e) {
            $this->lastErrorMessage = $e->getMessage();
            return false;
        }
    }

    public function deleteCustomer(int $id): bool {
        $customer = $this->getCustomerById($id);
        if (!$customer) return false;
        $email = trim((string)($customer['email'] ?? ''));

        try {
            $regex = $email !== '' ? new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i') : null;

            // Chỉ xóa đúng hồ sơ được chọn. Các hồ sơ trùng email cũ có thể đang giữ đơn hàng khác.
            $this->db->khach_hang->deleteOne(['ma_kh' => $id]);
            if (class_exists('TaiKhoan', false)) TaiKhoan::forgetRequestCache();

            // Chỉ xóa tài khoản đăng nhập khi không còn khách hàng hoặc nhân viên dùng email này.
            if ($regex) {
                $staff = $this->db->nhan_vien->findOne(['email' => $regex]);
                $remainingCustomer = $this->db->khach_hang->findOne(['email' => $regex]);
                if (!$staff && !$remainingCustomer) {
                    $this->db->nguoidung->deleteMany(['email' => $regex]);
                }
            }

            // Đơn hàng và lịch sử cũng phải bám theo mã khách hàng, không xóa lan theo email.
            $orderDocs = iterator_to_array($this->db->hoa_don->find(['ma_kh' => $id]));
            $orderIds = array_column($orderDocs, 'ma_hoa_don');
            if (!empty($orderIds)) {
                $this->db->chi_tiet_hoa_don->deleteMany(['ma_hoa_don' => ['$in' => $orderIds]]);
            }
            $this->db->hoa_don->deleteMany(['ma_kh' => $id]);

            $this->db->lich_su_chat->deleteMany(['ma_kh' => $id]);
            $this->chatRowsMemo = [];
            $this->db->lich_su_tim_kiem->deleteMany(['ma_kh' => $id]);

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function listRoles(): array {
        $options = ['sort' => ['ten_vai_tro' => 1]];
        $cursor = $this->db->vai_tro->find([], $options);
        $items = [];
        foreach ($cursor as $doc) {
            $items[] = (array) $doc;
        }
        return $items;
    }

    public function listStaff(string $keyword = ''): array {
        $filter = [
            'trang_thai' => ['$ne' => 'deleted']
        ];

        $keyword = trim($keyword);
        if ($keyword !== '') {
            $regex = new \MongoDB\BSON\Regex(preg_quote($keyword), 'i');
            $filter['$and'] = [
                ['$or' => [
                    ['ho_ten' => $regex],
                    ['email' => $regex],
                    ['so_dien_thoai' => $regex]
                ]]
            ];
        }

        $options = ['sort' => ['ma_nv' => -1]];
        $cursor = $this->db->nhan_vien->find($filter, $options);
        $items = [];

        foreach ($cursor as $doc) {
            $nv = (array) $doc;
            if (isset($nv['ma_vai_tro'])) {
                $role = $this->db->vai_tro->findOne(['ma_vai_tro' => $nv['ma_vai_tro']]);
                $nv['ten_vai_tro'] = $role ? $role['ten_vai_tro'] : '';
            }
            $items[] = $nv;
        }
        return $items;
    }

    public function getStaffById(int $id): ?array {
        $doc = $this->db->nhan_vien->findOne(['ma_nv' => $id]);
        if (!$doc) return null;
        
        $nv = (array) $doc;
        if (isset($nv['ma_vai_tro'])) {
            $role = $this->db->vai_tro->findOne(['ma_vai_tro' => $nv['ma_vai_tro']]);
            $nv['ten_vai_tro'] = $role ? $role['ten_vai_tro'] : '';
        }
        return $nv;
    }

    public function isStaffAccountActive(int $id): bool {
        $nv = $this->getStaffById($id);
        if (!$nv) return false;

        return AccountAccess::allowed($nv);
    }

    public function saveStaff(array $data, ?int $id = null): bool {
        $this->lastErrorMessage = null;
        $name = trim((string)($data['ho_ten'] ?? ''));
        $email = trim((string)($data['email'] ?? ''));
        $password = (string)($data['mat_khau'] ?? '');
        $roleId = (int)($data['ma_vai_tro'] ?? 0);

        if ($name === '' || $email === '' || $roleId <= 0) {
            $this->lastErrorMessage = 'Vui lòng nhập đầy đủ họ tên, email và vai trò.';
            return false;
        }

        $payload = [
            'ho_ten' => $name,
            'email' => $email,
            'so_dien_thoai' => trim((string)($data['so_dien_thoai'] ?? '')) ?: null,
            'ma_vai_tro' => $roleId,
            'trang_thai' => trim((string)($data['trang_thai'] ?? 'active')) ?: 'active',
            'updated_at' => new \MongoDB\BSON\UTCDateTime()
        ];

        if ($password !== '') {
            $payload['mat_khau'] = password_hash($password, PASSWORD_BCRYPT);
        }

        try {
            $emailRegex = new \MongoDB\BSON\Regex('^' . preg_quote($email) . '$', 'i');
            $duplicateFilter = ['email' => $emailRegex];
            if ($id !== null && $id > 0) {
                $duplicateFilter['ma_nv'] = ['$ne' => $id];
            }
            if ($this->db->nhan_vien->findOne($duplicateFilter)) {
                $this->lastErrorMessage = 'Email nhân viên đã tồn tại. Vui lòng dùng email khác.';
                return false;
            }

            if ($id !== null && $id > 0) {
                $current = $this->getStaffById($id);
                if (!$current || AccountAccess::version($current) < 0) return false;
                // Acceptance identities require a separate operator check of the run.
                if (isset($current['acceptance_run'])) return false;
                $filter = ['_id' => $current['_id'], 'auth_version' => array_key_exists('auth_version', $current)
                    ? $current['auth_version'] : ['$exists' => false]];
                $status = strtolower(trim((string)($current['trang_thai'] ?? 'active')));
                if (!empty($current['deleted_at']) || $status === 'deleted') return false;
                if (trim((string)($data['trang_thai'] ?? '')) === '') unset($payload['trang_thai']);
                if ($password !== '' || $roleId !== (int)($current['ma_vai_tro'] ?? 0)
                    || strcasecmp($email, (string)$current['email']) !== 0
                    || strtolower($payload['trang_thai'] ?? $status) !== $status) {
                    if (AccountAccess::version($current) === PHP_INT_MAX) return false;
                    $payload['auth_changed_at'] = $payload['updated_at'];
                    $payload['auth_version'] = AccountAccess::version($current) + 1;
                }
                $result = $this->db->nhan_vien->updateOne($filter, ['$set' => $payload]);
                if ($result->getMatchedCount() !== 1) throw new RuntimeException('Concurrent staff update.');
                return true;
            }

            if ($password === '') {
                $this->lastErrorMessage = 'Vui lòng nhập mật khẩu khi tạo nhân viên mới.';
                return false;
            }

            // The reserved E2E domain is also supported by the authenticated admin form.
            if (str_ends_with(strtolower($email), '@skinsyntax.test')) {
                $payload['is_test_account'] = true;
            }
            $payload['ma_nv'] = $this->getNextNumericId('nhan_vien', 'ma_nv');
            $payload['created_at'] = new \MongoDB\BSON\UTCDateTime();
            $this->db->nhan_vien->insertOne($payload);
            return true;
        } catch (Throwable $e) {
            $this->lastErrorMessage = 'Không thể lưu nhân viên lúc này.';
            return false;
        }
    }

    public function deleteStaff(int $id): bool {
        $this->lastErrorMessage = null;
        $nv = $this->getStaffById($id);
        if (!$nv) {
            $this->lastErrorMessage = 'Không tìm thấy nhân viên.';
            return false;
        }

        $currentStatus = strtolower(trim((string)($nv['trang_thai'] ?? 'active')));
        $newStatus = ($currentStatus === 'active') ? 'inactive' : 'active';

        try {
            // Preserve the existing reversible toggle, without reviving a deleted
            // account or revalidating a session issued before the lock.
            (new AccountAccess($this->db))->changeStatus('nhan_vien', $nv['_id'], $newStatus, null, AccountAccess::version($nv));
            return true;
        } catch (Throwable $e) {
            $this->lastErrorMessage = 'Không thể cập nhật trạng thái nhân viên.';
            return false;
        }
    }

    public function hardDeleteStaff(int $id): bool {
        $this->lastErrorMessage = null;
        if ($id <= 0) {
            $this->lastErrorMessage = 'Mã nhân viên không hợp lệ.';
            return false;
        }

        try {
            $this->db->lich_su_chat->updateMany(['ma_nv' => $id], ['$set' => ['ma_nv' => null]]);
            $this->chatRowsMemo = [];
            $this->db->danh_gia->updateMany(['ma_nv_phan_hoi' => $id], ['$set' => ['ma_nv_phan_hoi' => null]]);
            $this->db->nhan_vien->deleteOne(['ma_nv' => $id]);
            return true;
        } catch (Throwable $e) {
            $this->lastErrorMessage = 'Không thể xóa nhân viên lúc này.';
            return false;
        }
    }

    public function listOrders(string $keyword = '', string $status = ''): array {
        return $this->listOrdersWithOptions($keyword, $status, []);
    }

    /** The work dashboard renders five pending orders, not the full order history. */
    public function pendingOrderPreview(int $limit = 5): array {
        return $this->listOrdersWithOptions('', 'pending', ['limit' => max(1, min(20, $limit))]);
    }

    /** The unfiltered list transfers only the requested page; export remains unbounded. */
    public function getOrderPage(int $page, int $pageSize = 50, string $keyword = '', string $status = ''): array {
        $pageSize = max(1, min(200, $pageSize));
        $keyword = trim($keyword);
        $status = trim($status);
        $all = null;
        $total = 0;
        $pending = 0;
        if ($keyword !== '' || $status !== '') {
            // Keep the existing cross-customer keyword search and legacy normalization.
            $all = $this->listOrders($keyword, $status);
            $total = count($all);
            foreach ($all as $order) {
                if (in_array($order['trang_thai_normalized'] ?? '', ['pending', 'cho_xu_ly'], true)) $pending++;
            }
        } else {
            foreach ($this->db->hoa_don->aggregate([
                ['$group' => ['_id' => '$trang_thai', 'n' => ['$sum' => 1]]],
            ]) as $group) {
                $number = (int)$group['n'];
                $total += $number;
                if ($this->normalizeOrderStatus($group['_id'] ?? '') === 'pending') $pending += $number;
            }
        }
        $pages = max(1, (int)ceil($total / $pageSize));
        $page = min($pages, max(1, $page));
        $offset = ($page - 1) * $pageSize;
        $orders = $all === null
            ? $this->listOrdersWithOptions('', '', ['skip' => $offset, 'limit' => $pageSize])
            : array_slice($all, $offset, $pageSize);
        return ['orders' => $orders, 'orderTotal' => $total, 'orderPage' => $page,
            'orderPages' => $pages, 'pendingCount' => $pending];
    }

    private function listOrdersWithOptions(string $keyword, string $status, array $pageOptions): array {
        $filter = [];
        $keyword = trim($keyword);
        $status = trim($status);
        $statusCanonical = $status !== '' ? $this->normalizeOrderStatus($status) : '';

        if ($statusCanonical !== '') {
            // Preserve PHP's legacy status normalization while transferring only
            // matching orders. Group raw values first; do not guess a list of aliases.
            $matching = [];
            foreach ($this->db->hoa_don->aggregate([
                ['$group' => ['_id' => '$trang_thai']],
            ]) as $group) {
                $raw = $group['_id'] ?? null;
                if ($this->normalizeOrderStatus($raw) === $statusCanonical) $matching[] = $raw;
            }
            if (!$matching) return [];
            $filter['trang_thai'] = ['$in' => $matching];
        }

        $options = ['sort' => ['ngay_dat' => -1, 'created_at' => -1, 'ma_hoa_don' => -1]] + $pageOptions;
        $cursor = $this->db->hoa_don->find($filter, $options);
        $items = [];

        // Giai đoạn 1: lọc theo trạng thái, giữ nguyên thứ tự đơn hàng.
        $candidates = [];
        foreach ($cursor as $doc) {
            $order = (array) $doc;
            $order['trang_thai_normalized'] = $this->normalizeOrderStatus($order['trang_thai'] ?? '');
            $order['trang_thai_hien_thi'] = $this->orderStatusLabel($order['trang_thai_normalized']);
            $order['ngay_dat_hien_thi'] = $this->formatMongoDateForStorage($order['ngay_dat'] ?? $order['created_at'] ?? null);
            if ($statusCanonical !== '' && $order['trang_thai_normalized'] !== $statusCanonical) {
                continue;
            }
            $candidates[] = $order;
        }

        // Giai đoạn 2: nạp toàn bộ khách hàng bằng truy vấn $in (thiếu ma_kh khớp như findOne(null)).
        $customerIds = [];
        foreach ($candidates as $order) {
            $customerIds[] = $order['ma_kh'] ?? null;
        }
        $customers = $this->fetchCustomersByMaKh($customerIds);

        $kept = [];
        foreach ($candidates as $order) {
            $kh = $customers[$this->mongoLookupKey($order['ma_kh'] ?? null)] ?? null;
            if ($kh) {
                $order['ho_ten'] = $kh['ho_ten'];
                $order['email'] = $kh['email'];
                $order['so_dien_thoai'] = $kh['so_dien_thoai'] ?? null;
            }

            if ($keyword !== '') {
                $haystack = implode(' ', [
                    $order['ma_hoa_don'] ?? '',
                    $order['ho_ten'] ?? '',
                    $order['email'] ?? '',
                    $order['so_dien_thoai'] ?? '',
                    $order['trang_thai'] ?? '',
                    $order['trang_thai_hien_thi'] ?? '',
                    $order['hinh_thuc_thanh_toan'] ?? '',
                    $order['status_thanh_toan'] ?? '',
                    $order['dia_chi_giao_hang'] ?? '',
                ]);
                if (stripos($haystack, $keyword) === false) {
                    continue;
                }
            }
            $kept[] = $order;
        }

        // Giai đoạn 3: đếm dòng hàng bằng một aggregate cho toàn bộ đơn còn lại.
        $lineCounts = $this->countOrderLines(array_map(static fn($o) => $o['ma_hoa_don'] ?? null, $kept));
        foreach ($kept as $order) {
            $order['so_dong_hang'] = $lineCounts[$this->mongoLookupKey($order['ma_hoa_don'] ?? null)] ?? 0;
            $items[] = $order;
        }
        return $items;
    }

    // Khóa tra cứu theo kiểu BSON: số so sánh theo giá trị (Mongo coi int/double bằng nhau), kiểu khác tách riêng.
    private function mongoLookupKey($value): string {
        if ($value === null) {
            return 'null';
        }
        if (is_int($value) || is_float($value)) {
            return 'n:' . (string)(float)$value;
        }
        if (is_string($value) || is_bool($value)) {
            return gettype($value) . ':' . (string)$value;
        }
        return 'x:' . md5(serialize($value));
    }

    // Trả về map [khóa kiểu => khách hàng đầu tiên] cho danh sách ma_kh, mỗi ~1000 giá trị một truy vấn.
    private function fetchCustomersByMaKh(array $maKhValues): array {
        $unique = [];
        foreach ($maKhValues as $value) {
            $unique[$this->mongoLookupKey($value)] ??= $value;
        }
        $map = [];
        foreach (array_chunk(array_values($unique), 1000) as $chunk) {
            foreach ($this->db->khach_hang->find(['ma_kh' => ['$in' => $chunk]]) as $kh) {
                $key = $this->mongoLookupKey(((array)$kh)['ma_kh'] ?? null);
                if (!isset($map[$key])) {
                    $map[$key] = $kh;
                }
            }
        }
        return $map;
    }

    // Trả về map [khóa kiểu => số dòng chi tiết] cho danh sách ma_hoa_don bằng aggregate $group.
    private function countOrderLines(array $orderIds): array {
        $unique = [];
        foreach ($orderIds as $value) {
            $unique[$this->mongoLookupKey($value)] ??= $value;
        }
        $counts = [];
        foreach (array_chunk(array_values($unique), 1000) as $chunk) {
            $rows = $this->db->chi_tiet_hoa_don->aggregate([
                ['$match' => ['ma_hoa_don' => ['$in' => $chunk]]],
                ['$group' => ['_id' => '$ma_hoa_don', 'n' => ['$sum' => 1]]],
            ]);
            foreach ($rows as $row) {
                $row = (array)$row;
                $key = $this->mongoLookupKey($row['_id'] ?? null);
                $counts[$key] = ($counts[$key] ?? 0) + (int)$row['n'];
            }
        }
        return $counts;
    }

    public function getOrderById(int $id): ?array {
        $doc = $this->db->hoa_don->findOne(['ma_hoa_don' => $id]);
        if (!$doc) return null;

        $order = (array) $doc;
        $order['trang_thai_normalized'] = $this->normalizeOrderStatus($order['trang_thai'] ?? '');
        $order['trang_thai_hien_thi'] = $this->orderStatusLabel($order['trang_thai_normalized']);
        $order['ngay_dat_hien_thi'] = $this->formatMongoDateForStorage($order['ngay_dat'] ?? $order['created_at'] ?? null);
        $order['ngay_hoan_thanh_hien_thi'] = $this->formatMongoDateForStorage($order['ngay_hoan_thanh'] ?? $order['thoi_gian_hoan_thanh'] ?? null);
        $kh = $this->db->khach_hang->findOne(['ma_kh' => $order['ma_kh']]);
        if ($kh) {
            $order['ho_ten'] = $kh['ho_ten'];
            $order['email'] = $kh['email'];
            $order['so_dien_thoai'] = $kh['so_dien_thoai'] ?? null;
        }
        $order['items'] = $this->getOrderItems($id);
        return $order;
    }

    public function getOrderItems(int $orderId): array {
        $options = ['sort' => ['id' => 1]];
        $cursor = $this->db->chi_tiet_hoa_don->find(['ma_hoa_don' => $orderId], $options);
        $items = [];

        foreach ($cursor as $doc) {
            $ct = (array) $doc;
            $productId = (string)($ct['ma_san_pham'] ?? $ct['id_san_pham'] ?? $ct['product_id'] ?? '');
            $brief = $productId !== '' ? $this->getProductBriefById($productId) : [];
            $qty = max(1, (int)($ct['so_luong'] ?? $ct['quantity'] ?? 1));
            $unitPrice = (int)($ct['don_gia'] ?? $ct['gia_ban'] ?? $brief['gia_ban'] ?? 0);
            $ct['ma_san_pham'] = $productId !== '' ? $productId : (string)($brief['ma_san_pham'] ?? '');
            $ct['ten_san_pham'] = (string)($ct['ten_san_pham'] ?? $ct['ten_sp'] ?? $brief['ten_san_pham'] ?? $ct['ma_san_pham']);
            $ct['thuong_hieu'] = (string)($ct['thuong_hieu'] ?? $brief['thuong_hieu'] ?? '');
            $ct['link_hinh_anh'] = (string)($ct['link_hinh_anh'] ?? $ct['hinh_anh'] ?? $brief['link_hinh_anh'] ?? '');
            $ct['don_gia'] = $unitPrice;
            $ct['so_luong'] = $qty;
            $ct['thanh_tien'] = (int)($ct['thanh_tien'] ?? ($unitPrice * $qty));
            $ct['product_missing'] = empty($brief);
            $items[] = $ct;
        }
        return $items;
    }

    public function updateOrderStatus(int $orderId, string $status, string $cancelReason = '', bool $allowCancelledOverride = false, array $actor = [], array $delivery = []): bool {
        $this->lastErrorMessage = null;
        $canonicalStatus = $this->normalizeOrderStatus($status);
        try {
            require_once __DIR__ . '/../services/CommerceAftercare.php';
            if (!$actor) $actor = CommerceAftercare::actor(
                function_exists('current_user') ? (current_user() ?? []) : ['ma_nv'=>'internal'],
                function_exists('current_role') ? current_role() : 'admin');
            $before = $this->db->hoa_don->findOne(['ma_hoa_don'=>$orderId]);
            // The legacy override argument remains accepted; cancelled orders are terminal.
            (new CommerceAftercare($this->db))->transition($orderId,$canonicalStatus,$cancelReason,$actor,$delivery);
            if ($before && CommercePolicy::status((string)$before['trang_thai']) !== $canonicalStatus) {
                $updatedOrder = (array)$this->db->hoa_don->findOne(['ma_hoa_don'=>$orderId]);
                $this->recordAdminOrderNotification($orderId,$canonicalStatus,$updatedOrder);
            }
            if ($canonicalStatus === 'completed' && ProductReviewInvitations::enabled()) {
                try {
                    (new ProductReviewInvitations($this->db))->inviteCompletedOrder($orderId);
                } catch (Throwable $error) {
                    error_log('Review invitation creation failed: ' . get_class($error));
                }
            }
            return true;
        } catch (Throwable $e) {
            $this->lastErrorMessage = $e instanceof DomainException ? $e->getMessage() : 'Không thể cập nhật trạng thái đơn hàng.';
            error_log('updateOrderStatus error: ' . get_class($e));
            return false;
        }
    }

    public function getOrderStatusOptions(): array {
        return [
            'pending' => 'Chờ xử lý',
            'confirmed' => 'Đã xác nhận',
            'shipping' => 'Đang giao',
            'completed' => 'Hoàn thành',
            'cancelled' => 'Đã hủy',
        ];
    }

    public function listReviews(string $keyword = '', array $filters = []): array {
        $keyword = trim($keyword);
        $star = max(0, min(5, (int)($filters['so_sao'] ?? 0)));
        $replyStatus = strtolower(trim((string)($filters['trang_thai_phan_hoi'] ?? '')));
        $replyStatus = ['chua_phan_hoi' => 'pending', 'da_phan_hoi' => 'replied'][$replyStatus] ?? $replyStatus;
        $maKhDigits = preg_replace('/\D+/', '', trim((string)($filters['ma_kh'] ?? '')));
        $limit = max(10, min(200, (int)($filters['limit'] ?? 60)));

        $visibility = $this->reviewVisibilityFilter((string)($filters['review_status'] ?? ''));
        $productId = trim((string)($filters['review_sku'] ?? ''));
        $filter = $visibility;
        if ($productId !== '') {
            $filter['ma_san_pham'] = ['$in' => ctype_digit($productId) ? [$productId, (int)$productId] : [$productId]];
        }
        $legacyFilter = $filter;
        if ($star > 0) $filter['so_sao'] = $star;
        if ($maKhDigits !== '') $filter['ma_khach_hang'] = (int)$maKhDigits;

        $items = [];
        $rawReviews = [];
        $migrated = [];
        foreach ($this->db->danh_gia_san_pham->find([], ['projection' => ['legacy_ma_danh_gia' => 1]]) as $doc) {
            $legacyId = $doc['legacy_ma_danh_gia'] ?? null;
            // Match the old numeric Mongo lookup, including an explicit zero, but
            // never treat a missing/null/string ID as a migrated numeric review.
            if (is_int($legacyId) || is_float($legacyId)) {
                $migrated[$this->mongoLookupKey($legacyId)] = true;
            }
        }
        foreach ($this->db->danh_gia_san_pham->find($filter, ['sort' => ['ngay_danh_gia' => 1, 'ma_danh_gia' => 1], 'limit' => 300]) as $doc) {
            $dg = (array)$doc;
            $dg['_source'] = 'danh_gia_san_pham';
            $rawReviews[] = $dg;
        }

        foreach ($this->db->danh_gia->find($legacyFilter, ['sort' => ['ngay_danh_gia' => 1, 'ma_danh_gia' => 1], 'limit' => 300]) as $doc) {
            $legacy = (array)$doc;
            if ($star > 0 && (int)($legacy['so_sao'] ?? 0) !== $star) continue;
            if ($maKhDigits !== '' && (int)($legacy['ma_kh'] ?? 0) !== (int)$maKhDigits) continue;
            if (isset($migrated[$this->mongoLookupKey((int)($legacy['ma_danh_gia'] ?? 0))])) continue;
            $legacy['_source'] = 'danh_gia';
            $rawReviews[] = $legacy;
        }
        $customers = $this->fetchCustomersByMaKh(array_map(static fn($r) => (int)($r['ma_khach_hang'] ?? $r['ma_kh'] ?? 0), $rawReviews));
        $products = (new SanPham($this->db))->findManyByIds(array_column($rawReviews, 'ma_san_pham'), SanPham::CARD_PROJECTION);
        $staffIds = $orderFilters = [];
        foreach ($rawReviews as $review) {
            $reply = (array)($review['phan_hoi_shop'] ?? []);
            $staffId = $review['_source'] === 'danh_gia_san_pham' ? ($reply['ma_nhan_vien'] ?? null) : ($review['ma_nv_phan_hoi'] ?? null);
            if (!empty($staffId)) $staffIds[] = (int)$staffId;
            $orderId = (string)($review['ma_hoa_don'] ?? $review['order_id'] ?? '');
            $customerId = (int)($review['ma_khach_hang'] ?? $review['ma_kh'] ?? 0);
            if ($orderId !== '' && $customerId > 0) {
                $orderFilters[] = ['ma_hoa_don' => ['$in' => ctype_digit($orderId) ? [$orderId, (int)$orderId] : [$orderId]], 'ma_kh' => $customerId];
            }
        }
        $staff = $orders = [];
        if ($staffIds) foreach ($this->db->nhan_vien->find(['ma_nv' => ['$in' => array_values(array_unique($staffIds))]],
            ['projection' => ['ma_nv' => 1, 'ho_ten' => 1]]) as $doc) {
            $staff[$this->mongoLookupKey($doc['ma_nv'])] ??= $doc;
        }
        if ($orderFilters) foreach ($this->db->hoa_don->find(['$or' => $orderFilters],
            ['projection' => ['ma_hoa_don' => 1, 'ma_kh' => 1, 'trang_thai' => 1]]) as $doc) $orders[] = $doc;
        foreach ($rawReviews as $review) $items[] = $this->hydrateReviewForStaff($review, $customers, $products, $staff, $orders);

        $items = array_values(array_filter($items, function ($review) use ($keyword, $replyStatus, $filters) {
            $hasReply = trim((string)($review['phan_hoi'] ?? '')) !== '';
            if ($replyStatus === 'pending' && $hasReply) return false;
            if ($replyStatus === 'replied' && !$hasReply) return false;

            $orderStatus = trim((string)($filters['trang_thai_don'] ?? ''));
            if ($orderStatus !== '' && $this->normalizeOrderStatus($review['trang_thai_don_hang'] ?? '') !== $this->normalizeOrderStatus($orderStatus)) return false;

            $dateRange = trim((string)($filters['khoang_ngay'] ?? ''));
            if ($dateRange !== '') {
                $days = ['1d' => 1, '3d' => 3, '7d' => 7, '30d' => 30][$dateRange] ?? 0;
                $ts = strtotime((string)($review['ngay_danh_gia'] ?? ''));
                if ($days > 0 && ($ts === false || $ts < strtotime('-' . $days . ' days'))) return false;
            }

            $maVanDon = preg_replace('/\D+/', '', trim((string)($filters['ma_van_don'] ?? '')));
            if ($maVanDon !== '' && (string)($review['ma_van_don'] ?? '') !== $maVanDon) return false;

            $phone = trim((string)($filters['sdt_khach_hang'] ?? ''));
            if ($phone !== '' && stripos((string)($review['sdt_khach_hang'] ?? ''), $phone) === false) return false;

            if ($keyword === '') return true;
            $haystack = implode(' ', [
                $review['ma_danh_gia'] ?? '',
                $review['ma_san_pham'] ?? '',
                $review['ten_san_pham'] ?? '',
                $review['thuong_hieu'] ?? '',
                $review['ten_khach_hang'] ?? '',
                $review['tieu_de'] ?? '',
                $review['noi_dung'] ?? '',
                $review['so_sao'] ?? '',
                $review['trang_thai_phan_hoi'] ?? '',
            ]);
            return stripos($haystack, $keyword) !== false;
        }));

        usort($items, function ($a, $b) {
            $aPending = trim((string)($a['phan_hoi'] ?? '')) === '' ? 0 : 1;
            $bPending = trim((string)($b['phan_hoi'] ?? '')) === '' ? 0 : 1;
            if ($aPending !== $bPending) return $aPending <=> $bPending;
            $aBad = (int)($a['so_sao'] ?? 0) <= 2 ? 0 : 1;
            $bBad = (int)($b['so_sao'] ?? 0) <= 2 ? 0 : 1;
            if ($aBad !== $bBad) return $aBad <=> $bBad;
            return strtotime((string)($a['ngay_danh_gia'] ?? '')) <=> strtotime((string)($b['ngay_danh_gia'] ?? ''));
        });

        return array_slice($items, 0, $limit);
    }

    private function reviewVisibilityFilter(string $status): array {
        return match ($status) {
            'hien_thi' => ['$or' => [['trang_thai' => ['$exists' => false]], ['trang_thai' => ['$in' => ['hien_thi', 'active']]]]],
            'cho_duyet' => ['trang_thai' => ['$in' => ['cho_duyet', 'pending']]],
            'an' => ['trang_thai' => ['$in' => ['an', 'hidden']]],
            default => ['trang_thai' => ['$ne' => 'xoa']],
        };
    }

    public function reviewModerationSummary(): array {
        $rows = ['total' => 0, 'pending' => 0, 'replied' => 0];
        $migrated = [];
        foreach (['danh_gia_san_pham', 'danh_gia'] as $source) {
            $modern = $source === 'danh_gia_san_pham';
            foreach ($this->db->{$source}->find([], ['projection' => [
                '_id' => 0, 'ma_danh_gia' => 1, 'legacy_ma_danh_gia' => 1, 'trang_thai' => 1,
                'phan_hoi_shop.noi_dung' => 1, 'phan_hoi' => 1,
            ]]) as $doc) {
                $id = (int)($doc[$modern ? 'legacy_ma_danh_gia' : 'ma_danh_gia'] ?? 0);
                if ($modern && $id > 0) $migrated[$id] = true;
                if (($doc['trang_thai'] ?? '') === 'xoa' || (!$modern && isset($migrated[$id]))) continue;
                $rows['total']++;
                if (in_array($doc['trang_thai'] ?? '', ['cho_duyet', 'pending'], true)) $rows['pending']++;
                $reply = $modern ? ((array)($doc['phan_hoi_shop'] ?? []))['noi_dung'] ?? '' : $doc['phan_hoi'] ?? '';
                if (trim((string)$reply) !== '') $rows['replied']++;
            }
        }
        return $rows;
    }

    public static function reviewDocumentFilter(string $ref, int $legacyId): ?array {
        if (preg_match('/^oid:([0-9a-f]{24})$/D', $ref, $matched)) {
            return ['_id' => new \MongoDB\BSON\ObjectId($matched[1])];
        }
        if (preg_match('/^purchase:[0-9a-f]{64}$/D', $ref)) return ['_id' => $ref];
        return $ref === '' && $legacyId > 0 ? ['ma_danh_gia' => $legacyId] : null;
    }

    private function hydrateReviewForStaff(array $dg, ?array $customers = null, ?array $products = null, ?array $staff = null, ?array $orders = null): array {
        $rawRef = $dg['_id'] ?? null;
        $dg['review_ref'] = $rawRef instanceof \MongoDB\BSON\ObjectId
            ? 'oid:' . $rawRef
            : (is_string($rawRef) && str_starts_with($rawRef, 'purchase:') ? $rawRef : '');
        $isNew = ($dg['_source'] ?? '') === 'danh_gia_san_pham';
        $customerId = (int)($dg['ma_khach_hang'] ?? $dg['ma_kh'] ?? 0);
        $dg['ma_kh'] = $customerId;
        $kh = $customerId > 0 ? ($customers !== null ? ($customers[$this->mongoLookupKey($customerId)] ?? null) : $this->db->khach_hang->findOne(['ma_kh' => $customerId])) : null;
        $dg['ten_khach_hang'] = $dg['ten_khach_hang'] ?? ($kh['ho_ten'] ?? 'Khách hàng');
        $dg['email'] = $kh['email'] ?? '';
        $dg['sdt_khach_hang'] = $kh['so_dien_thoai'] ?? '';
        $dg['ma_san_pham'] = (string)($dg['ma_san_pham'] ?? '');

        $sp = $products !== null ? ($products[$dg['ma_san_pham']] ?? []) : $this->getProductBriefById($dg['ma_san_pham']);
        $dg['ten_san_pham'] = $sp['ten_san_pham'] ?? '';
        $dg['thuong_hieu'] = $sp['thuong_hieu'] ?? '';
        $dg['link_hinh_anh'] = $sp['link_hinh_anh'] ?? '';
        $dg['product_missing'] = empty($sp);

        $reply = $isNew ? ($dg['phan_hoi_shop'] ?? null) : null;
        if (is_object($reply)) $reply = (array)$reply;
        if ($isNew) {
            $dg['phan_hoi'] = is_array($reply) ? (string)($reply['noi_dung'] ?? '') : '';
            $dg['ma_nv_phan_hoi'] = is_array($reply) ? ($reply['ma_nhan_vien'] ?? null) : null;
            $dg['ngay_phan_hoi'] = is_array($reply) ? ($reply['ngay_phan_hoi'] ?? null) : null;
        } else {
            $dg['phan_hoi_shop'] = trim((string)($dg['phan_hoi'] ?? '')) !== '' ? ['noi_dung' => $dg['phan_hoi']] : null;
        }
        $dg['trang_thai_phan_hoi'] = trim((string)($dg['phan_hoi'] ?? '')) !== '' ? 'Đã phản hồi' : 'Chưa phản hồi';

        if (!empty($dg['ngay_danh_gia']) && $dg['ngay_danh_gia'] instanceof \MongoDB\BSON\UTCDateTime) {
            $dg['ngay_danh_gia'] = $dg['ngay_danh_gia']->toDateTime()->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d H:i:s');
        }
        if (!empty($dg['ngay_phan_hoi']) && $dg['ngay_phan_hoi'] instanceof \MongoDB\BSON\UTCDateTime) {
            $dg['ngay_phan_hoi'] = $dg['ngay_phan_hoi']->toDateTime()->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d H:i:s');
        }

        if (!empty($dg['ma_nv_phan_hoi'])) {
            $nv = $staff !== null ? ($staff[$this->mongoLookupKey((int)$dg['ma_nv_phan_hoi'])] ?? null)
                : $this->db->nhan_vien->findOne(['ma_nv' => (int)$dg['ma_nv_phan_hoi']]);
            $dg['ten_nhan_vien_phan_hoi'] = $nv ? ($nv['ho_ten'] ?? '') : '';
        }

        $linkedOrder = (string)($dg['ma_hoa_don'] ?? $dg['order_id'] ?? '');
        if ($linkedOrder !== '' && $customerId > 0) {
            $ids = ctype_digit($linkedOrder) ? [$linkedOrder, (int)$linkedOrder] : [$linkedOrder];
            $hd = null;
            if ($orders === null) {
                $hd = $this->db->hoa_don->findOne(['ma_hoa_don' => ['$in' => $ids], 'ma_kh' => $customerId]);
            } else {
                $keys = array_map(fn($id) => $this->mongoLookupKey($id), $ids);
                foreach ($orders as $order) {
                    if ($this->mongoLookupKey($order['ma_kh'] ?? null) === $this->mongoLookupKey($customerId)
                        && in_array($this->mongoLookupKey($order['ma_hoa_don'] ?? null), $keys, true)) {
                        $hd = $order;
                        break;
                    }
                }
            }
            if ($hd) {
                $dg['ma_van_don'] = $hd['ma_hoa_don'];
                $dg['trang_thai_don_hang'] = $hd['trang_thai'];
            }
        }
        return $dg;
    }

    public function getReviewFilterOptions(): array {
        $orderStatusOptions = [
            'pending' => 'Chờ xử lý',
            'confirmed' => 'Đã xác nhận',
            'shipping' => 'Đang giao',
            'completed' => 'Hoàn thành',
            'cancelled' => 'Đã hủy',
        ];

        return [
            'so_sao' => [1, 2, 3, 4, 5],
            'trang_thai_phan_hoi' => [
                'pending' => 'Chưa phản hồi',
                'replied' => 'Đã phản hồi',
            ],
            'trang_thai_don' => $orderStatusOptions,
            'khoang_ngay' => [
                '1d' => '1 ngày gần nhất',
                '3d' => '3 ngày gần nhất',
                '7d' => '1 tuần gần nhất',
                '30d' => '1 tháng gần nhất',
            ],
        ];
    }

    public function getProductReviews(string $productId): array {
        $options = ['sort' => ['ngay_danh_gia' => -1, 'ma_danh_gia' => -1]];
        $cursor = $this->db->danh_gia->find(['ma_san_pham' => $productId], $options);
        $items = [];
        
        foreach ($cursor as $doc) {
            $dg = (array) $doc;
            $kh = $this->db->khach_hang->findOne(['ma_kh' => $dg['ma_kh']]);
            $dg['ten_khach_hang'] = $kh ? $kh['ho_ten'] : '';
            $dg['da_mua_hang'] = $dg['da_mua_hang'] ?? true;
            if (!empty($dg['ngay_danh_gia']) && $dg['ngay_danh_gia'] instanceof \MongoDB\BSON\UTCDateTime) {
                $dg['ngay_danh_gia'] = $dg['ngay_danh_gia']->toDateTime()->format('Y-m-d H:i:s');
            }
            $items[] = $dg;
        }
        return $items;
    }

    public function getCustomerReviewEligibility(int $customerId, array $productIds = []): array {
        if ($customerId <= 0 || empty($productIds)) return [];

        $reviewModel = new DanhGia($this->db);
        $perPurchaseResult = [];
        foreach (array_unique(array_filter(array_map('strval', $productIds))) as $pid) {
            $perPurchaseResult[$pid] = $reviewModel->canUserReviewProduct($customerId, $pid);
        }
        return $perPurchaseResult;

        $result = [];
        foreach ($productIds as $pid) {
            $result[$pid] = ['has_purchased' => false, 'has_reviewed' => false];
        }

        // Tìm các HD đã mua
        $orders = $this->db->hoa_don->find([
            'ma_kh' => $customerId,
            'trang_thai' => ['$nin' => [new \MongoDB\BSON\Regex('^(da huy|đã hủy|huy)$', 'i')]]
        ]);
        
        $orderIds = [];
        foreach ($orders as $o) {
            $orderIds[] = $o['ma_hoa_don'];
        }

        if (!empty($orderIds)) {
            $cts = $this->db->chi_tiet_hoa_don->find(['ma_hoa_don' => ['$in' => $orderIds], 'ma_san_pham' => ['$in' => $productIds]]);
            foreach ($cts as $ct) {
                $result[$ct['ma_san_pham']]['has_purchased'] = true;
            }
        }

        // Tìm các review đã viết
        $reviews = $this->db->danh_gia->find([
            'ma_kh' => $customerId,
            'ma_san_pham' => ['$in' => $productIds]
        ]);
        foreach ($reviews as $rv) {
            $result[$rv['ma_san_pham']]['has_reviewed'] = true;
        }

        return $result;
    }

    private function refreshProductRating(string $productId): void {
        $pipeline = [
            ['$match' => ['ma_san_pham' => $productId]],
            ['$group' => [
                '_id' => null,
                'avg_score' => ['$avg' => '$so_sao'],
                'review_count' => ['$sum' => 1]
            ]]
        ];
        
        $stats = $this->db->danh_gia->aggregate($pipeline)->toArray();
        if (!empty($stats)) {
            $this->db->san_pham->updateOne(
                ['ma_san_pham' => $productId],
                ['$set' => [
                    'diem_danh_gia' => round($stats[0]['avg_score'], 1),
                    'so_luong_danh_gia' => $stats[0]['review_count']
                ]]
            );
            SanPham::clearSimpleRecommenderCache();
        }
    }

    public function createReview(string $customerEmail, string $productId, int $stars, string $content): array {
        try {
            $reviewModel = new DanhGia($this->db);
            $kh = $reviewModel->resolveCustomerByEmail($customerEmail, 'Khách hàng');
            if (!$kh || empty($kh['ma_kh'])) {
                return ['ok' => false, 'message' => 'Không xác định được khách hàng để gửi đánh giá.'];
            }
            return $reviewModel->addReview($productId, (int)$kh['ma_kh'], [
                'so_sao' => $stars,
                'noi_dung' => $content,
            ]);
        } catch (Throwable $e) {
            error_log('createReview delegation error: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Không thể gửi đánh giá lúc này.'];
        }
    }

    public function replyReview(int $reviewId, int $staffId, string $reply, string $rowRef = '', string $docRef = ''): bool {
        $target = self::reviewDocumentFilter($docRef, $reviewId);
        if ($target === null || trim($reply) === '') return false;
        $target['trang_thai'] = ['$ne' => 'xoa'];

        $staffName = '';
        if ($staffId > 0) {
            $staff = $this->db->nhan_vien->findOne(['ma_nv' => $staffId]);
            $staffName = $staff ? $staff['ho_ten'] : '';
        }

        try {
            $source = trim((string)$rowRef);
            $review = $source === 'danh_gia' ? null : $this->db->danh_gia_san_pham->findOne($target);
            if ($review) {
                $this->db->danh_gia_san_pham->updateOne(
                    $target,
                    ['$set' => [
                        'phan_hoi_shop' => [
                            'noi_dung' => trim($reply),
                            'ngay_phan_hoi' => new \MongoDB\BSON\UTCDateTime(),
                            'ma_nhan_vien' => $staffId > 0 ? $staffId : null,
                            'ten_nhan_vien' => $staffName !== '' ? $staffName : 'SkinSyntax',
                        ],
                        'updated_at' => new \MongoDB\BSON\UTCDateTime(),
                    ]]
                );
                return true;
            }

            if ($source !== '' && $source !== 'danh_gia') return false;
            $review = $this->db->danh_gia->findOne($target);
            if (!$review) return false;
            $existingReply = trim((string)($review['phan_hoi'] ?? ''));
            $header = '[' . date('d/m/Y H:i') . ' - ' . ($staffName !== '' ? $staffName : 'Nhân viên') . ']';
            $newEntry = $header . "\n" . trim($reply);
            $finalReply = $existingReply === '' ? $newEntry : ($existingReply . "\n\n--------------------\n" . $newEntry);
            $this->db->danh_gia->updateOne(
                $target,
                ['$set' => [
                    'phan_hoi' => $finalReply,
                    'ma_nv_phan_hoi' => $staffId > 0 ? $staffId : null,
                    'ngay_phan_hoi' => new \MongoDB\BSON\UTCDateTime()
                ]]
            );
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    private function chatConversationRows(bool $pendingOnly): array {
        $key = $pendingOnly ? 'pending' : 'all';
        if (array_key_exists($key, $this->chatRowsMemo)) {
            return $this->chatRowsMemo[$key];
        }
        $pipeline = [
            ['$sort' => ['thoi_gian' => -1]],
            ['$group' => [
                '_id' => '$ma_kh',
                'latest_msg' => ['$first' => [
                    'ma_kh' => '$ma_kh', 'ma_nv' => '$ma_nv',
                    'thoi_gian' => '$thoi_gian', 'noi_dung' => '$noi_dung',
                ]],
                'unanswered_count' => ['$sum' => ['$cond' => [
                    ['$eq' => [['$ifNull' => ['$ma_nv', null]], null]], 1, 0,
                ]]],
            ]]
        ];

        if ($pendingOnly) {
            $pipeline[] = ['$match' => ['latest_msg.ma_nv' => null]];
        }

        $pipeline[] = ['$sort' => ['latest_msg.thoi_gian' => -1]];

        return $this->chatRowsMemo[$key] = $this->db->lich_su_chat->aggregate($pipeline)->toArray();
    }

    public function listChatConversations(bool $pendingOnly = false, ?int $limit = null): array {
        $rows = $this->chatConversationRows($pendingOnly);
        if ($limit !== null) {
            $rows = array_slice($rows, 0, max(1, min(50, $limit)));
        }
        $customerIds = array_map(static fn($doc) => ((array)$doc['latest_msg'])['ma_kh'], $rows);
        $customers = $this->fetchCustomersByMaKh($customerIds);
        $results = [];

        foreach ($rows as $doc) {
            $latestMsg = (array)$doc['latest_msg'];
            $kh = $customers[$this->mongoLookupKey($latestMsg['ma_kh'])] ?? null;
            $unansweredCount = (int)($doc['unanswered_count'] ?? 0);

            $dateObj = $latestMsg['thoi_gian'] ?? null;
            $timeStr = $dateObj instanceof \MongoDB\BSON\UTCDateTime ? $dateObj->toDateTime()->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d H:i:s') : '';

            $results[] = [
                'ma_kh' => $latestMsg['ma_kh'],
                'ho_ten' => $kh ? $kh['ho_ten'] : '',
                'email' => $kh ? $kh['email'] : '',
                'cap_nhat_cuoi' => $timeStr,
                'tin_nhan_moi' => $latestMsg['noi_dung'],
                'tin_chua_phan_hoi' => $unansweredCount,
                'dang_cho_phan_hoi' => ($latestMsg['ma_nv'] ?? null) === null ? 1 : 0
            ];
        }

        return $results;
    }

    public function getChatMessages(int $maKh): array {
        $options = ['sort' => ['thoi_gian' => 1]];
        $cursor = iterator_to_array($this->db->lich_su_chat->find(['ma_kh' => $maKh], $options));
        $staff = StaffIdentity::load($this->db, array_map(static fn($row) => $row['ma_nv'] ?? 0, $cursor));
        $kh = $cursor ? $this->db->khach_hang->findOne(['ma_kh' => $maKh]) : null;
        $items = [];

        foreach ($cursor as $doc) {
            $chat = (array) $doc;
            
            if (!empty($chat['ma_nv'])) {
                $nv = $staff[(int)$chat['ma_nv']] ?? [];
                $chat['ten_nhan_vien'] = $nv['name'] ?? '';
                $chat['staff_avatar_url'] = $nv['avatar_url'] ?? '';
            } else {
                $chat['ten_khach_hang'] = $kh ? $kh['ho_ten'] : '';
            }

            $dateObj = $chat['thoi_gian'] ?? null;
            $chat['thoi_gian'] = $dateObj instanceof \MongoDB\BSON\UTCDateTime ? $dateObj->toDateTime()->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d H:i:s') : '';
            
            $items[] = $chat;
        }
        return $items;
    }

    public function sendCustomerChat(string $customerEmail, string $content): array {
        $kh = $this->resolveKhachHangByEmail($customerEmail, 'Khach hang');
        if (!$kh || empty($kh['ma_kh'])) {
            return ['ok' => false, 'message' => 'Không xác định được khách hàng để gửi tin nhắn.'];
        }

        if (trim($content) === '') {
            return ['ok' => false, 'message' => 'Tin nhắn không được để trống.'];
        }

        try {
            $this->db->lich_su_chat->insertOne([
                'ma_chat' => $this->getNextNumericId('lich_su_chat', 'ma_chat'),
                'ma_kh' => (int)$kh['ma_kh'],
                'ma_nv' => null,
                'noi_dung' => trim($content),
                'thoi_gian' => new \MongoDB\BSON\UTCDateTime()
            ]);
            $this->chatRowsMemo = [];
            return ['ok' => true, 'message' => 'Đã gửi tin nhắn hỗ trợ.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Không thể gửi tin nhắn lúc này.'];
        }
    }

    public function sendStaffChat(int $maKh, int $staffId, string $content): bool {
        if ($maKh <= 0 || $staffId <= 0 || trim($content) === '') return false;

        try {
            $this->db->lich_su_chat->insertOne([
                'ma_chat' => $this->getNextNumericId('lich_su_chat', 'ma_chat'),
                'ma_kh' => $maKh,
                'ma_nv' => $staffId,
                'noi_dung' => trim($content),
                'thoi_gian' => new \MongoDB\BSON\UTCDateTime()
            ]);
            $this->chatRowsMemo = [];
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function getUnreadStaffRepliesCount(int $maKh): int {
        $messages = $this->getChatMessages($maKh);
        if (empty($messages)) return 0;

        // Get last read time
        $customer = $this->db->khach_hang->findOne(['ma_kh' => $maKh]);
        $lastReadTime = null;
        if ($customer && isset($customer['last_chat_read'])) {
            $dateObj = $customer['last_chat_read'];
            $lastReadTime = $dateObj instanceof \MongoDB\BSON\UTCDateTime ? $dateObj->toDateTime()->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->getTimestamp() : null;
        }

        if ($lastReadTime === null) {
            // No last read, use last customer message logic
            $lastCustomerTime = null;
            foreach (array_reverse($messages) as $msg) {
                if (empty($msg['ma_nv'])) {
                    $lastCustomerTime = strtotime($msg['thoi_gian']);
                    break;
                }
            }
            if ($lastCustomerTime === null) {
                return count(array_filter($messages, fn($m) => !empty($m['ma_nv'])));
            }
            $count = 0;
            foreach ($messages as $msg) {
                if (!empty($msg['ma_nv']) && strtotime($msg['thoi_gian']) > $lastCustomerTime) {
                    $count++;
                }
            }
            return $count;
        }

        // Count staff messages after last read time
        $count = 0;
        foreach ($messages as $msg) {
            if (!empty($msg['ma_nv']) && strtotime($msg['thoi_gian']) > $lastReadTime) {
                $count++;
            }
        }
        return $count;
    }

    public function updateLastChatRead(int $maKh): bool {
        try {
            $this->db->khach_hang->updateOne(
                ['ma_kh' => $maKh],
                ['$set' => ['last_chat_read' => new \MongoDB\BSON\UTCDateTime()]]
            );
            if (class_exists('TaiKhoan', false)) { TaiKhoan::forgetRequestCache(); }
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}
