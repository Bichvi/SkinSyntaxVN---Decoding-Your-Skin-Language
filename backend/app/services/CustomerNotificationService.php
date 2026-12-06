<?php
declare(strict_types=1);

require_once __DIR__ . '/OrderTabs.php';
require_once __DIR__ . '/../models/FlashSaleCampaign.php';

final class CustomerNotificationService
{
    public const WINDOW_DAYS = 30;
    private const MAX_MARK_READ_ITEMS = 5000;
    private const READ_COLLECTION = 'customer_notification_reads';

    private $db;
    /** @var callable */
    private $clock;

    public function __construct($db, ?callable $clock = null)
    {
        $this->db = is_object($db) && method_exists($db, 'raw') ? $db->raw() : $db;
        $this->clock = $clock ?? 'time';
    }

    public function listForCustomer(string $accountId, int $customerId, bool $canCheckin): array
    {
        $now = (int)($this->clock)();
        $threshold = $now - self::WINDOW_DAYS * 86400;
        $items = [];

        foreach (['orderItems', 'reviewInvitationItems', 'reviewStatusItems', 'promotionItems'] as $source) {
            try {
                foreach ($this->{$source}($customerId, $threshold, $now) as $item) {
                    $items[$item['id']] = $item;
                }
            } catch (Throwable $error) {
                error_log('Customer notifications ' . $source . ' unavailable: ' . get_class($error));
            }
        }

        if ($canCheckin) {
            $date = (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d');
            $items['reward:checkin:' . $date] = $this->item(
                'reward:checkin:' . $date,
                'reward',
                'Điểm danh nhận Xu',
                'Bạn đã đủ điều kiện điểm danh hôm nay.',
                $now,
                'index.php?r=phan_thuong'
            );
        }

        uasort($items, static fn(array $a, array $b): int => $b['timestamp'] <=> $a['timestamp']);
        $items = array_values($items);
        $readIds = $this->readIds($accountId, array_column($items, 'id'));
        $unread = 0;
        foreach ($items as &$item) {
            $item['read'] = isset($readIds[$item['id']]);
            if (!$item['read']) {
                $unread++;
            }
        }
        unset($item);

        return [
            'items' => $items,
            'total' => count($items),
            'unread_count' => $unread,
            'window_days' => self::WINDOW_DAYS,
        ];
    }

    public function markRead(string $accountId, array $notificationIds): int
    {
        $accountId = trim($accountId);
        $ids = array_slice(array_values(array_unique(array_filter(array_map(
            static fn($id): string => is_scalar($id) ? trim((string)$id) : '',
            $notificationIds
        )))), 0, self::MAX_MARK_READ_ITEMS);
        if ($accountId === '' || !$ids) {
            return 0;
        }

        $now = new \MongoDB\BSON\UTCDateTime((int)($this->clock)() * 1000);
        foreach ($ids as $id) {
            $documentId = hash('sha256', $accountId . "\0" . $id);
            $this->db->{self::READ_COLLECTION}->updateOne(
                ['_id' => $documentId, 'account_id' => $accountId],
                ['$setOnInsert' => [
                    '_id' => $documentId,
                    'account_id' => $accountId,
                    'notification_id' => $id,
                    'read_at' => $now,
                    'expires_at' => new \MongoDB\BSON\UTCDateTime(((int)($this->clock)() + 90 * 86400) * 1000),
                ]],
                ['upsert' => true]
            );
        }
        return count($ids);
    }

    private function orderItems(int $customerId, int $threshold, int $now): array
    {
        $rows = $this->db->hoa_don->find(
            ['ma_kh' => ['$in' => [$customerId, (string)$customerId]]],
            ['sort' => ['updated_at' => -1, 'ngay_dat' => -1]]
        );
        $items = [];
        foreach ($rows as $document) {
            $order = (array)$document;
            $orderId = trim((string)($order['ma_hoa_don'] ?? ''));
            if ($orderId === '') {
                continue;
            }
            $timestamp = $this->latestTimestamp($order, ['updated_at', 'ngay_hoan_thanh', 'thoi_gian_hoan_thanh', 'ngay_huy', 'ngay_dat', 'created_at']);
            foreach ((array)($order['order_history'] ?? []) as $event) {
                $timestamp = max($timestamp, self::timestamp(((array)$event)['at'] ?? null) ?? 0);
            }
            if ($timestamp < $threshold || $timestamp > $now + 300) {
                continue;
            }

            $status = OrderTabs::orderStatus($order);
            $payment = OrderTabs::paymentState($order);
            [$title, $message] = $this->orderCopy($orderId, $status, $payment);
            $items[] = $this->item(
                'order:' . $orderId . ':' . ($status ?: 'unknown') . ':' . $payment,
                'order',
                $title,
                $message,
                $timestamp,
                'index.php?r=hoso&tab=orders&q_don=' . rawurlencode($orderId) . '#tab-orders'
            );
        }
        return $items;
    }

    private function reviewInvitationItems(int $customerId, int $threshold, int $now): array
    {
        $rows = $this->db->review_invitations->find(
            ['customer_id' => ['$in' => [$customerId, (string)$customerId]]],
            ['sort' => ['reminded_at' => -1, 'account_sent_at' => -1]]
        );
        $items = [];
        foreach ($rows as $document) {
            $invite = (array)$document;
            if (!empty($invite['dismissed_at']) || !empty($invite['reviewed_at']) || empty($invite['account_sent_at'])) {
                continue;
            }
            $timestamp = $this->latestTimestamp($invite, ['reminded_at', 'account_sent_at', 'created_at']);
            if ($timestamp < $threshold || $timestamp > $now + 300) {
                continue;
            }
            $orderId = trim((string)($invite['order_id'] ?? ''));
            $productId = trim((string)($invite['product_id'] ?? ''));
            $key = trim((string)($invite['_id'] ?? ($orderId . ':' . $productId)));
            $items[] = $this->item(
                'review-invite:' . $key,
                'review',
                'Sản phẩm đang chờ bạn đánh giá',
                $orderId !== '' ? 'Đơn #' . $orderId . ' đã hoàn thành. Chia sẻ trải nghiệm của bạn.' : 'Chia sẻ trải nghiệm để giúp cộng đồng chọn sản phẩm phù hợp.',
                $timestamp,
                'index.php?r=hoso&tab=review-pending#tab-review-pending'
            );
        }
        return $items;
    }

    private function reviewStatusItems(int $customerId, int $threshold, int $now): array
    {
        $rows = $this->db->danh_gia_san_pham->find(
            ['ma_khach_hang' => ['$in' => [$customerId, (string)$customerId]]],
            ['sort' => ['updated_at' => -1, 'ngay_danh_gia' => -1]]
        );
        $items = [];
        foreach ($rows as $document) {
            $review = (array)$document;
            $timestamp = $this->latestTimestamp($review, ['updated_at', 'ngay_danh_gia', 'created_at']);
            if ($timestamp < $threshold || $timestamp > $now + 300) {
                continue;
            }
            $status = trim((string)($review['trang_thai'] ?? 'hien_thi')) ?: 'hien_thi';
            $reviewId = trim((string)($review['_id'] ?? $review['ma_danh_gia'] ?? ''));
            if ($reviewId === '') {
                continue;
            }
            $copy = [
                'cho_duyet' => ['Đánh giá đang chờ duyệt', 'SkinSyntax đang kiểm tra đánh giá bạn vừa gửi.'],
                'an' => ['Đánh giá đã được ẩn', 'Đánh giá hiện không hiển thị công khai.'],
                'hien_thi' => ['Đánh giá đã được đăng', 'Đánh giá của bạn đang hiển thị trên trang sản phẩm.'],
            ][$status] ?? ['Đánh giá đã được cập nhật', 'Mở sản phẩm để xem trạng thái đánh giá.'];
            $productId = trim((string)($review['ma_san_pham'] ?? ''));
            $href = $productId !== '' ? 'index.php?r=chitiet&id=' . rawurlencode($productId) . '&tab=danh-gia#tab-danh-gia' : 'index.php?r=hoso&tab=review-pending#tab-review-pending';
            $items[] = $this->item('review:' . $reviewId . ':' . $status, 'review', $copy[0], $copy[1], $timestamp, $href);
        }
        return $items;
    }

    private function promotionItems(int $customerId, int $threshold, int $now): array
    {
        unset($customerId);
        if (!$this->db instanceof \MongoDB\Database) {
            return [];
        }
        $model = new FlashSaleCampaign($this->db);
        $campaigns = $model->listCampaigns(['is_active' => ['$ne' => false]], ['sort' => ['start_at' => -1]], $now);
        $items = [];
        foreach ($campaigns as $campaign) {
            $status = (string)($campaign['status'] ?? '');
            if (!in_array($status, [FlashSaleCampaign::STATUS_ACTIVE, FlashSaleCampaign::STATUS_UPCOMING], true)) {
                continue;
            }
            $start = (int)($campaign['start_at_ts'] ?? 0);
            if ($start < $threshold || $start > $now + self::WINDOW_DAYS * 86400) {
                continue;
            }
            $id = (string)($campaign['ma_campaign'] ?? $campaign['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $name = trim((string)($campaign['ten_campaign'] ?? $campaign['name'] ?? 'Flash Sale')) ?: 'Flash Sale';
            $active = $status === FlashSaleCampaign::STATUS_ACTIVE;
            $title = $active ? $name . ' đang diễn ra' : $name . ' sắp bắt đầu';
            $message = $active ? 'Mở chương trình để xem các sản phẩm đang có giá ưu đãi.' : 'Lưu lịch để không bỏ lỡ các sản phẩm ưu đãi.';
            $items[] = $this->item('promotion:' . $id . ':' . strtolower($status), 'promotion', $title, $message, $start, 'index.php?r=flash_sale');
        }
        return $items;
    }

    private function readIds(string $accountId, array $ids): array
    {
        if ($accountId === '' || !$ids) {
            return [];
        }
        $read = [];
        foreach ($this->db->{self::READ_COLLECTION}->find([
            'account_id' => $accountId,
            'notification_id' => ['$in' => $ids],
        ], ['projection' => ['notification_id' => 1]]) as $document) {
            $id = trim((string)(((array)$document)['notification_id'] ?? ''));
            if ($id !== '') {
                $read[$id] = true;
            }
        }
        return $read;
    }

    private function item(string $id, string $type, string $title, string $message, int $timestamp, string $href): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'created_at' => gmdate('c', $timestamp),
            'timestamp' => $timestamp,
            'href' => $href,
        ];
    }

    private function orderCopy(string $orderId, string $status, string $payment): array
    {
        if ($payment === 'expired') {
            return ['Thanh toán đơn #' . $orderId . ' đã hết hạn', 'Bạn có thể mở đơn hàng để kiểm tra hoặc đặt lại.'];
        }
        if ($payment === 'failed') {
            return ['Thanh toán đơn #' . $orderId . ' chưa thành công', 'Mở đơn hàng để thử lại phương thức thanh toán.'];
        }
        if ($payment === 'awaiting') {
            return ['Đơn #' . $orderId . ' đang chờ thanh toán', 'Hoàn tất thanh toán để SkinSyntax xác nhận đơn hàng.'];
        }
        return [
            'confirmed' => ['Đơn #' . $orderId . ' đã được duyệt', 'Đơn hàng đã được xác nhận và đang chờ lấy hàng.'],
            'shipping' => ['Đơn #' . $orderId . ' đang được giao', 'Đơn hàng đang trên đường đến địa chỉ nhận hàng.'],
            'completed' => ['Đơn #' . $orderId . ' đã hoàn thành', 'Đơn hàng đã giao thành công. Bạn có thể đánh giá sản phẩm.'],
            'cancelled' => ['Đơn #' . $orderId . ' đã bị hủy', 'Mở chi tiết đơn để xem trạng thái và hỗ trợ sau mua.'],
            'pending' => ['Đơn #' . $orderId . ' đang chờ xác nhận', 'SkinSyntax đã nhận đơn và sẽ xác nhận sớm.'],
        ][$status] ?? ['Đơn #' . $orderId . ' đã được cập nhật', 'Mở đơn hàng để xem trạng thái mới nhất.'];
    }

    private function latestTimestamp(array $document, array $fields): int
    {
        $latest = 0;
        foreach ($fields as $field) {
            $latest = max($latest, self::timestamp($document[$field] ?? null) ?? 0);
        }
        return $latest;
    }

    public static function timestamp($value): ?int
    {
        if ($value instanceof \MongoDB\BSON\UTCDateTime) {
            return $value->toDateTime()->getTimestamp();
        }
        if ($value instanceof DateTimeInterface) {
            return $value->getTimestamp();
        }
        if (is_numeric($value)) {
            $number = (int)$value;
            return $number > 9999999999 ? (int)floor($number / 1000) : $number;
        }
        if (is_string($value) && trim($value) !== '') {
            $timestamp = strtotime($value);
            return $timestamp === false ? null : $timestamp;
        }
        return null;
    }
}
