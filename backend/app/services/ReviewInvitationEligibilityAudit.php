<?php
declare(strict_types=1);
use MongoDB\BSON\UTCDateTime;
use MongoDB\Database;
use MongoDB\Driver\Session;

require_once __DIR__ . '/../models/DanhGia.php';
require_once __DIR__ . '/../models/SanPham.php';

final class InvitationAuditReads
{
    public function __construct(private Database $db, private Session $snapshot) {}

    public function __get(string $name): object
    {
        return new class($this->db->selectCollection($name), $this->snapshot) {
            public function __construct(private MongoDB\Collection $collection, private Session $snapshot) {}

            public function find(array $filter = [], array $options = []): Traversable
            {
                return $this->collection->find($filter, [
                    'session' => $this->snapshot,
                    'typeMap' => ['root' => 'array', 'document' => 'array'],
                    'maxTimeMS' => 30000,
                ] + $options);
            }
        };
    }

    public function rows(string $name, array $fields, bool $includeId = false): Traversable
    {
        return $this->{$name}->find([], ['projection' => ['_id' => (int)$includeId] + array_fill_keys($fields, 1)]);
    }
}

function auditId(array $row, array $fields): string
{
    foreach ($fields as $field) {
        $value = $row[$field] ?? null;
        if ((is_int($value) || is_string($value)) && trim((string)$value) !== '') {
            return trim((string)$value);
        }
    }
    return '';
}

function auditIncrement(array &$counts, string $key): void
{
    $counts[$key] = ($counts[$key] ?? 0) + 1;
}

function auditAccounts(InvitationAuditReads $reads): array
{
    $owners = $profilesByEmail = $logins = $staff = $markedLogin = $markedOwner = [];
    foreach ($reads->rows('nguoidung', ['email', 'is_test_account']) as $row) {
        $email = mb_strtolower((string)($row['email'] ?? ''), 'UTF-8');
        auditIncrement($logins, $email);
        if (($row['is_test_account'] ?? null) === true) $markedLogin[$email] = true;
    }
    foreach ($reads->rows('nhan_vien', ['email']) as $row) {
        $staff[mb_strtolower((string)($row['email'] ?? ''), 'UTF-8')] = true;
    }
    foreach ($reads->rows('khach_hang', ['ma_kh', 'email', 'is_test_account']) as $row) {
        $id = auditId($row, ['ma_kh']);
        $email = mb_strtolower((string)($row['email'] ?? ''), 'UTF-8');
        $owners[$id][] = $email;
        if (($row['is_test_account'] ?? null) === true || isset($markedLogin[$email])) $markedOwner[$id] = true;
        auditIncrement($profilesByEmail, $email);
    }
    $accountReasons = [];
    foreach ($owners as $id => $emails) {
        $email = $emails[0];
        // The login and customer resolvers compare case-insensitively. Staff wins a collision.
        $accountReasons[$id] = match (true) {
            (int)$id <= 0 || count($emails) !== 1 => 'ambiguous_customer_id',
            $email === '' || trim($email) !== $email => 'unusable_profile_email',
            $profilesByEmail[$email] !== 1 => 'ambiguous_profile_email',
            isset($staff[$email]) => 'staff_login_overlap',
            !isset($logins[$email]) => 'missing_login',
            $logins[$email] !== 1 => 'ambiguous_login',
            default => 'unique_customer_login',
        };
    }
    return [$accountReasons, $markedOwner];
}

/** Resolve every alias used by the PDP. Count each catalog document only once per lookup. */
function auditCatalogLookup(InvitationAuditReads $reads): array
{
    $lookup = [];
    foreach ($reads->rows('san_pham', ['ma_san_pham', 'id'], true) as $row) {
        $document = serialize($row['_id']);
        foreach (['_id', 'ma_san_pham', 'id'] as $field) {
            if (isset($row[$field])) $lookup[$field][serialize($row[$field])][$document] = true;
        }
    }
    return $lookup;
}

function auditCatalogMatches(SanPham $products, array $lookup, string $sku): int
{
    $matches = [];
    foreach ($products->buildProductIdQuery($sku)['$or'] as $clause) {
        $field = array_key_first($clause);
        $matches += $lookup[$field][serialize($clause[$field])] ?? [];
    }
    return count($matches);
}

function auditReviews(InvitationAuditReads $reads, DanhGia $model): array
{
    $orderFields = ['ma_hoa_don', 'idHoaDon', 'order_id'];
    $itemFields = ['ma_chi_tiet_hoa_don', 'idChiTietHoaDon', 'order_item_id'];
    $fields = array_merge($orderFields, $itemFields, ['ma_khach_hang', 'ma_kh', 'ma_san_pham', 'id',
        'ma_danh_gia', 'legacy_ma_danh_gia', 'review_source']);
    $referenced = $partial = $migrationRefs = $legacyIds = $totals = [];
    foreach (['danh_gia_san_pham', 'danh_gia'] as $collection) {
        $stats = ['documents' => 0, 'with_order_and_item' => 0, 'missing_order_or_item' => 0,
            'unlinked_with_customer_and_sku' => 0, 'source_customer_order' => 0];
        foreach ($reads->rows($collection, $fields, true) as $row) {
            $stats['documents']++;
            if (($row['review_source'] ?? null) === 'customer_order') $stats['source_customer_order']++;
            $order = auditId($row, $orderFields);
            $item = auditId($row, $itemFields);
            $key = $model->reviewPurchaseKey($order, $item);
            $id = (string)$row['_id'];
            if (str_starts_with($id, 'purchase:')) $referenced[$id] = true;
            if ($key !== '') {
                $referenced[$key] = true;
                $stats['with_order_and_item']++;
            } else {
                $stats['missing_order_or_item']++;
                $owner = auditId($row, ['ma_khach_hang', 'ma_kh']);
                $sku = auditId($row, ['ma_san_pham', 'id']);
                if ($owner !== '' && $sku !== '') {
                    $stats['unlinked_with_customer_and_sku']++;
                    $partial[$owner][$sku][] = [$order, $item];
                }
            }
            if ($collection === 'danh_gia') {
                $legacyIds[auditId($row, ['ma_danh_gia'])] = true;
            } elseif (($legacy = auditId($row, ['legacy_ma_danh_gia'])) !== '') {
                auditIncrement($migrationRefs, $legacy);
            }
        }
        $totals[$collection] = $stats;
    }
    $totals['modern_migration_refs_matching_legacy'] = array_sum(array_intersect_key($migrationRefs, $legacyIds));
    return [$totals, $referenced, $partial];
}

function runInvitationAudit(InvitationAuditReads $reads, ?array &$pilot = null, string $onlySku = ''): array
{
    $reviews = new DanhGia($reads);
    $products = new SanPham($reads);
    [$accountReasons, $markedOwner] = auditAccounts($reads);
    [$reviewStats, $reviewReferences, $partialReviews] = auditReviews($reads, $reviews);
    $invited = $invitationKeys = $invitationStats = [];
    $invitationCount = 0;
    foreach ($reads->rows('review_invitations', ['order_id', 'order_item_id', 'account_sent_at', 'account_seen_at'], true) as $row) {
        $invitationCount++;
        $invited[(string)$row['_id']] = true;
        $key = $reviews->reviewPurchaseKey(auditId($row, ['order_id']), auditId($row, ['order_item_id']));
        if ($key !== '') {
            $invited[$key] = true;
            auditIncrement($invitationKeys, $key);
        }
        if (($row['account_sent_at'] ?? null) instanceof UTCDateTime) auditIncrement($invitationStats, 'sent_timestamp');
        if (($row['account_seen_at'] ?? null) instanceof UTCDateTime) auditIncrement($invitationStats, 'seen_timestamp');
    }

    $orders = $orderSizes = $orderStatuses = $statusConflict = $completionDates = [];
    $statusCounts = array_fill_keys(['pending', 'confirmed', 'shipping', 'completed', 'cancelled', 'unknown'], 0);
    $missingId = $differentStatuses = $completedNoDate = $completedWithDate = 0;
    foreach ($reads->rows('hoa_don', ['ma_hoa_don', 'ma_kh', 'ngay_dat', 'trang_thai', 'trang_thai_normalized',
        'ngay_hoan_thanh', 'thoi_gian_hoan_thanh']) as $order) {
        $id = auditId($order, ['ma_hoa_don']);
        $raw = trim((string)($order['trang_thai'] ?? ''));
        $norm = trim((string)($order['trang_thai_normalized'] ?? ''));
        $status = OrderTabs::orderStatus(['trang_thai' => $raw !== '' ? $raw : $norm]) ?: 'unknown';
        $statusCounts[$status]++;
        if ($raw !== '' && $norm !== '' && OrderTabs::orderStatus(['trang_thai' => $norm]) !== $status) {
            $differentStatuses++;
            $statusConflict[$id] = true;
        }
        if ($status === 'completed') {
            // Count only stored, parseable completion times, never the purchase or payment date.
            $hasDate = false;
            foreach (['ngay_hoan_thanh', 'thoi_gian_hoan_thanh'] as $field) {
                $v = $order[$field] ?? null;
                if ($v instanceof UTCDateTime || (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/D', $v) && strtotime($v) !== false)) {
                    $hasDate = true;
                    break;
                }
            }
            if ($hasDate) $completedWithDate++; else $completedNoDate++;
            $completionDates[$id] = $hasDate;
        }
        if ($id === '') {
            $missingId++;
            continue;
        }
        auditIncrement($orderSizes, $id);
        $orders[$id] = $order;
        $orderStatuses[$id] = $status;
    }

    $itemFields = ['ma_chi_tiet_hoa_don', 'id_chi_tiet_hoa_don', 'idChiTietHoaDon', 'order_item_id', 'id'];
    $skuFields = ['ma_san_pham', 'id_san_pham', 'product_id'];
    $lineSizes = $sameSku = $orderLines = $lineStatusCounts = [];
    $rawLines = $missingItem = $missingSku = 0;
    foreach ($reads->rows('chi_tiet_hoa_don', array_merge(['ma_hoa_don'], $itemFields, $skuFields)) as $line) {
        $rawLines++;
        $order = auditId($line, ['ma_hoa_don']);
        $item = auditId($line, $itemFields);
        $sku = auditId($line, $skuFields);
        $key = $reviews->reviewPurchaseKey($order, $item);
        $status = !isset($orders[$order]) ? 'no_parent' : ($orderSizes[$order] !== 1 ? 'ambiguous_parent' : $orderStatuses[$order]);
        auditIncrement($lineStatusCounts, $status);
        if ($item === '') $missingItem++;
        if ($sku === '') $missingSku++;
        if ($key !== '') auditIncrement($lineSizes, $key);
        if ($item !== '' && $sku !== '' && $status === 'completed') {
            $sameSku[$order][$sku][$item] = true;
            $orderLines[$order][$item] = true;
        }
    }
    $repeatedSku = 0;
    foreach ($sameSku as $skus) {
        foreach ($skus as $items) {
            if (count($items) > 1) $repeatedSku++;
        }
    }

    // Same read model as the account's "pending" list, including the writer's order-status and BSON type rules.
    $uniqueOrders = array_filter($orders, static fn($id) => $orderSizes[$id] === 1, ARRAY_FILTER_USE_KEY);
    $excluded = array_fill_keys(['ambiguous_line', 'conflicting_order_status', 'already_reviewed',
        'conflicting_review_reference', 'no_profile', 'no_unique_customer_login', 'unavailable_sku',
        'ambiguous_catalog_sku', 'unlinked_review_same_customer_sku', 'previous_invitation'], 0);
    $lookup = auditCatalogLookup($reads);
    $skuCounts = $loginExclusions = [];
    $eligible = $ownerSet = $skuSet = $eligibleOrders = $partialOwners = [];
    $pilotOwners = $muted = [];
    $dismissed = [];
    foreach ($reads->rows('review_invitation_preferences',['enabled','dismissed_keys'],true) as $pref) {
        $id = (int)$pref['_id'];
        if (($pref['enabled'] ?? true) === false) $muted[$id] = true;
        $dismissed[$id] = array_fill_keys((array)($pref['dismissed_keys'] ?? []),true);
    }
    $modelCount = $notReviewed = $accountPending = $withDate = $testLines = 0;
    foreach (array_chunk($uniqueOrders, 150) as $batch) {
        $rows = $reviews->reviewPurchaseRows($batch,$onlySku);
        $visible = $products->findReviewProductsBySkus(array_column($rows, 'product_id'));
        foreach ($rows as $key => $row) {
            $modelCount++;
            $owner = $row['customer_id'];
            $sku = $row['product_id'];
            $oid = $row['order_id'];
            if (!$row['reviewed']) {
                $notReviewed++;
                if (isset($accountReasons[$owner], $visible[$sku])) $accountPending++;
            }
            $skuCounts[$sku] ??= auditCatalogMatches($products, $lookup, $sku);
            $reason = null;
            if (($lineSizes[$key] ?? 0) !== 1) $reason = 'ambiguous_line';
            elseif (isset($statusConflict[$oid]) || $orderStatuses[$oid] !== 'completed') $reason = 'conflicting_order_status';
            elseif ($row['reviewed']) $reason = 'already_reviewed';
            elseif (isset($reviewReferences[$key])) $reason = 'conflicting_review_reference';
            elseif (!isset($accountReasons[$owner])) $reason = 'no_profile';
            elseif ($accountReasons[$owner] !== 'unique_customer_login') {
                $reason = 'no_unique_customer_login';
                auditIncrement($loginExclusions, $accountReasons[$owner]);
            }
            elseif (!isset($visible[$sku])) $reason = 'unavailable_sku';
            elseif (($skuCounts[$sku] ?? 0) !== 1) $reason = 'ambiguous_catalog_sku';
            elseif (isset($invited[$key])) $reason = 'previous_invitation';
            elseif (isset($muted[$owner])) $reason = 'muted_customer';
            elseif (isset($dismissed[$owner][$key])) $reason = 'dismissed_line';
            else {
                foreach ($partialReviews[$owner][$sku] ?? [] as [$possibleOrder, $possibleItem]) {
                    if (($possibleOrder === '' || $possibleOrder === $oid)
                        && ($possibleItem === '' || $possibleItem === $row['order_item_id'])) {
                        $reason = 'unlinked_review_same_customer_sku';
                        $partialOwners[$owner] = true;
                        break;
                    }
                }
            }
            if ($reason !== null) {
                auditIncrement($excluded,$reason);
                continue;
            }
            if (isset($eligible[$key])) throw new LogicException('Duplicate purchase in audit output.');
            $eligible[$key] = $ownerSet[$owner] = $skuSet[$sku] = $eligibleOrders[$oid] = true;
            if (!empty($completionDates[$oid])) $withDate++;
            if (isset($markedOwner[$owner])) $testLines++;
            if ($pilot !== null && count($pilot) < 30 && (isset($pilotOwners[$owner]) || count($pilotOwners)<10)
                && !isset($markedOwner[$owner]) && !isset($muted[$owner]) && (int)($orders[502305]['ma_kh'] ?? 0) !== $owner) {
                $order = $orders[$oid];
                $completed = $order['ngay_hoan_thanh'] ?? $order['thoi_gian_hoan_thanh'] ?? null;
                $when = $completed instanceof UTCDateTime ? (int)(string)$completed/1000 : (is_string($completed) ? strtotime($completed) : false);
                if (!empty($completionDates[$oid]) && $when && $when <= time()-48*3600) {
                    $pilot[] = array_intersect_key($row,array_flip(['customer_id','order_id','order_item_id','product_id']));
                    $pilotOwners[$owner] = true;
                }
            }
        }
    }
    if ($modelCount !== count($eligible) + array_sum($excluded) || $rawLines !== array_sum($lineStatusCounts)) {
        throw new LogicException('Audit partition did not reconcile.');
    }
    $duplicateGroups = static fn(array $sizes): int => count(array_filter($sizes, static fn($n) => $n > 1));
    return [
        'orders' => ['total' => array_sum($statusCounts), 'by_status_raw_first' => $statusCounts,
            'raw_normalized_conflicts' => $differentStatuses, 'missing_order_id' => $missingId,
            'duplicate_order_id_groups' => $duplicateGroups($orderSizes), 'completed_with_date' => $completedWithDate,
            'completed_without_date' => $completedNoDate],
        'items' => ['total' => $rawLines, 'by_parent_status' => $lineStatusCounts, 'missing_item_id' => $missingItem,
            'missing_sku' => $missingSku, 'duplicate_order_item_groups' => $duplicateGroups($lineSizes),
            'completed_orders_with_multiple_items' => count(array_filter($orderLines, static fn($items) => count($items) > 1)),
            'completed_order_sku_groups_with_multiple_distinct_items' => $repeatedSku],
        'reviews' => $reviewStats,
        'invitations' => ['documents' => $invitationCount, 'duplicate_order_item_groups' => $duplicateGroups($invitationKeys),
            'with_sent_timestamp' => $invitationStats['sent_timestamp'] ?? 0, 'with_seen_timestamp' => $invitationStats['seen_timestamp'] ?? 0],
        'candidates' => ['unique_parent_model_rows' => $modelCount, 'unreviewed_model_rows' => $notReviewed,
            'unreviewed_with_profile_visible_product' => $accountPending, 'exclusions_from_model_rows' => $excluded,
            'non_unique_customer_login_detail' => $loginExclusions,
            'lines_before_unlinked_review_hold' => count($eligible) + $excluded['unlinked_review_same_customer_sku'],
            'customers_before_unlinked_review_hold' => count($ownerSet + $partialOwners),
            'eligible_lines' => count($eligible), 'distinct_eligible_customers' => count($ownerSet),
            'distinct_eligible_orders' => count($eligibleOrders), 'distinct_eligible_skus' => count($skuSet),
            'eligible_lines_with_test_account_true' => $testLines,
            'eligible_customers_with_test_account_true' => count(array_intersect_key($ownerSet, $markedOwner)),
            'eligible_lines_with_completion_date' => $withDate, 'eligible_lines_without_completion_date' => count($eligible) - $withDate],
    ];
}
