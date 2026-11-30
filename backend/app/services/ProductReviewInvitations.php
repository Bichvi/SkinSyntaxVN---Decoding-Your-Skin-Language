<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/DanhGia.php';
require_once __DIR__ . '/../models/SanPham.php';

require_once __DIR__ . '/ReviewInvitationDelivery.php';

use MongoDB\BSON\UTCDateTime;

final class ProductReviewInvitations
{
    public const STATES = [
        'not_sent' => 'Chưa gửi lời mời',
        'sent' => 'Đã gửi',
        'pending' => 'Đã tạo',
        'viewed' => 'Đã xem',
        'dismissed' => 'Đã bỏ qua',
        'reviewed' => 'Đã đánh giá',
    ];

    private const ORDER_PROJECTION = [
        '_id' => 0, 'ma_hoa_don' => 1, 'ma_kh' => 1, 'ngay_dat' => 1,
        'trang_thai' => 1, 'trang_thai_normalized' => 1, 'ngay_hoan_thanh'=>1, 'thoi_gian_hoan_thanh'=>1,
    ];

    private DanhGia $reviews;
    private SanPham $products;

    public function __construct(private $db)
    {
        $this->reviews = new DanhGia($db);
        $this->products = new SanPham($db);
    }

    public static function enabled(): bool
    {
        return (function_exists('ss_env') ? ss_env('PRODUCT_REVIEW_INVITATIONS_ENABLED') : getenv('PRODUCT_REVIEW_INVITATIONS_ENABLED')) === '1';
    }

    public static function approvedBatchId(): string
    {
        return trim((string)(function_exists('ss_env') ? ss_env('REVIEW_INVITATION_BATCH_ID') : getenv('REVIEW_INVITATION_BATCH_ID')));
    }

    public static function batchAllowed(string $batchId): bool
    {
        $approved = self::approvedBatchId();
        return $approved !== '' && hash_equals($approved, $batchId);
    }

    public function pendingItems(int $customerId): array
    {
        if ($customerId <= 0) return [];
        $items = [];
        $preferences = $this->db->review_invitation_preferences->findOne(['_id'=>$customerId]);
        $skipped = array_flip((array)($preferences['dismissed_keys'] ?? []));
        $delivery = new ReviewInvitationDelivery($this->db);
        $active = [];
        foreach ($this->purchaseBatches(['ma_kh' => ['$in' => [$customerId, (string)$customerId]]]) as $purchases) {
            $pending = $this->pendingPurchases($purchases);
            $invitations = $this->invitationsByPurchase(array_keys($pending));
            foreach ($pending as $key => $item) {
                $invite = $invitations[$key] ?? [];
                if ($invite) {
                    $id = (string)($invite['batch_id'] ?? '');
                    $active[$id] ??= $delivery->activeBatch($id);
                    if (!$active[$id] || !($preferences['enabled'] ?? true)) $invite = [];
                }
                $item['state'] = isset($skipped[$key]) ? 'dismissed' : self::state($invite);
                $item['reminder_due'] = $item['state'] === 'sent' && !isset($invite['reminded_at'])
                    ? self::dateMillis($invite['account_sent_at']) + 7 * 86400000 : null;
                $items[] = $item;
            }
        }
        usort($items, static fn(array $a, array $b) => self::dateMillis($b['order_date']) <=> self::dateMillis($a['order_date']));
        return $items;
    }

    /** Called after completion is persisted. Retrying completion for one order is safe. */
    public function inviteCompletedOrder(int $orderId): void
    {
        if (!self::enabled() || $orderId <= 0) return;
        foreach ($this->db->review_invitation_batches->find(['_id'=>self::approvedBatchId(),'active'=>true, 'lines.order_id'=>(string)$orderId]) as $batch) {
            foreach ($batch['lines'] as $line) {
                if ((string)$line['order_id'] === (string)$orderId) {
                    (new ReviewInvitationDelivery($this->db))->process((string)$batch['_id'], (int)$line['customer_id'], 'prepare', null, $orderId);
                    break;
                }
            }
        }
    }

    public function markSeen(int $customerId, string $orderId, string $itemId, string $productId): bool
    {
        return (new ReviewInvitationDelivery($this->db))->action($customerId, $this->reviews->reviewPurchaseKey($orderId,$itemId),$productId,'view');
    }

    public function summary(string $sku, string $state, ?DateTimeImmutable $from, ?DateTimeImmutable $through): array
    {
        $fromTime = $from ? new UTCDateTime($from) : null;
        $endTime = $through ? new UTCDateTime($through->modify('+1 day')) : null;
        $timeBounds = array_filter(['$type' => 'date', '$gte' => $fromTime, '$lt' => $endTime]);
        $sentFilter = ['account_sent_at' => $timeBounds];
        $reviewFilter = ['review_source' => 'customer_order', 'ngay_danh_gia' => $timeBounds];
        if ($sku !== '') $sentFilter['product_id'] = $sku;
        if ($sku !== '') $reviewFilter['ma_san_pham'] = $sku;
        $totalReviews = $this->db->danh_gia_san_pham->countDocuments($reviewFilter);
        $metrics = ['sent'=>0,'received'=>0,'immature'=>0,'mature'=>0,'pending'=>0,'customers'=>0,'eligible_customers'=>0,
            'total_reviews'=>$totalReviews,'rate'=>null,'matching_state'=>0];
        $scope = $sku !== '' ? ['product_id'=>$sku] : [];
        foreach (['created'=>'created_at','displayed'=>'first_displayed_at','viewed'=>'account_seen_at','dismissed'=>'dismissed_at'] as $key=>$field) {
            $metrics[$key] = $this->db->review_invitations->countDocuments($scope+[$field=>$timeBounds]);
        }
        $metrics['muted'] = $this->db->review_invitation_preferences->countDocuments(['enabled'=>false]);
        $owners = [];
        foreach ($this->db->review_invitations->find($sentFilter) as $doc) {
            $sent = self::dateMillis($doc['account_sent_at']);
            $deadline = $sent + 30 * 86400000;
            $owners[(int)$doc['customer_id']] = true;
            $metrics['sent']++;
            $review = $this->db->danh_gia_san_pham->findOne(['_id'=>$doc['_id'],'review_source'=>'customer_order',
                'ma_khach_hang'=>$doc['customer_id'],'ma_san_pham'=>$doc['product_id'],
                'ma_hoa_don'=>['$in'=>[$doc['order_id'],(int)$doc['order_id']]],
                'ma_chi_tiet_hoa_don'=>['$in'=>[$doc['order_item_id'],(int)$doc['order_item_id']]]]);
            $submitted = self::dateMillis($review['ngay_danh_gia'] ?? null);
            if ($state === '' || self::state((array)$doc,$submitted >= $sent) === $state) $metrics['matching_state']++;
            if ($deadline > time()*1000) { $metrics['immature']++; continue; }
            $metrics['mature']++;
            if ($submitted >= $sent && $submitted < $deadline) $metrics['received']++;
        }
        // Pending and eligible use the same purchase snapshot as the read-only audit.
        $database = method_exists($this->db,'raw') ? $this->db->raw() : $this->db;
        require_once __DIR__.'/ReviewInvitationEligibilityAudit.php';
        $session = $database->getManager()->startSession(['snapshot'=>true]);
        try {
            $noManifest = null;
            $audit = runInvitationAudit(new InvitationAuditReads($database,$session),$noManifest,$sku);
            $metrics['eligible_customers'] = $audit['candidates']['distinct_eligible_customers'];
            $metrics['pending'] = $audit['candidates']['unreviewed_with_profile_visible_product'];
        } finally {
            $session->endSession();
        }
        $metrics['customers'] = count($owners);
        if ($metrics['mature']) $metrics['rate'] = 100*$metrics['received']/$metrics['mature'];
        return $metrics;
    }

    private function purchaseBatches(array $filter, string $sku = ''): Generator
    {
        $batch = [];
        foreach ($this->db->hoa_don->find($filter, ['projection' => self::ORDER_PROJECTION]) as $order) {
            $batch[] = $order;
            if (count($batch) === 150) {
                yield $this->reviews->reviewPurchaseRows($batch, $sku);
                $batch = [];
            }
        }
        if ($batch) yield $this->reviews->reviewPurchaseRows($batch, $sku);
    }

    private function pendingPurchases(array $rows): array
    {
        $rows = array_filter($rows, static fn(array $row) => !$row['reviewed']);
        if (!$rows) return [];
        $customers = [];
        foreach ($this->db->khach_hang->find(
            ['ma_kh' => ['$in' => array_values(array_unique(array_column($rows, 'customer_id')))]],
            ['projection' => ['ma_kh' => 1]]
        ) as $customer) {
            $customers[(int)$customer['ma_kh']] = true;
        }
        $products = $this->products->findReviewProductsBySkus(array_column($rows, 'product_id'));
        foreach ($rows as $key => $row) {
            $sku = $row['product_id'];
            $product = $products[$sku] ?? [];
            if (!isset($customers[$row['customer_id']]) || !$product) {
                unset($rows[$key]);
                continue;
            }
            $rows[$key]['name'] = (string)($product['ten_san_pham'] ?? $sku);
            $rows[$key]['image'] = (string)(($product['link_hinh_anh'] ?? '') ?: ($product['hinh_anh'] ?? ''));
            $variant = $row['variant'] ?: ($product['dung_tich'] ?? '');
            $rows[$key]['variant'] = is_scalar($variant) ? trim((string)$variant) : '';
        }
        return $rows;
    }

    private function invitationsByPurchase(array $keys): array
    {
        if (!$keys) return [];
        $invitations = [];
        foreach ($this->db->review_invitations->find(['_id' => ['$in' => $keys]]) as $doc) {
            $invitations[(string)$doc['_id']] = (array)$doc;
        }
        return $invitations;
    }

    private static function state(array $invite, bool $reviewed = false): string
    {
        if ($reviewed) return 'reviewed';
        if (isset($invite['reviewed_at'])) return 'reviewed';
        if (isset($invite['dismissed_at'])) return 'dismissed';
        if (isset($invite['account_seen_at'])) return 'viewed';
        if ($invite && !isset($invite['account_sent_at'])) return 'pending';
        return ($invite['account_sent_at'] ?? null) instanceof UTCDateTime ? 'sent' : 'not_sent';
    }

    public static function dateMillis(mixed $date): int
    {
        if ($date instanceof UTCDateTime) return (int)(string)$date;
        if (!is_string($date) || trim($date) === '') return 0;
        try {
            return (int)(new DateTimeImmutable($date, new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Uv');
        } catch (Exception) {
            return 0;
        }
    }
}
