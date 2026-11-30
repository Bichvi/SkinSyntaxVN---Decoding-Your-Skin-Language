<?php
declare(strict_types=1);

use MongoDB\BSON\UTCDateTime;

/** Serializes publication, account choices and review inserts for one customer. */
final class ReviewInvitationDelivery
{
    private $db;
    public function __construct($db) {
        $this->db = method_exists($db, 'raw') ? $db->raw() : $db;
    }
    public function locked(int $owner, callable $callback): mixed {
        if ($owner <= 0) throw new InvalidArgumentException('Missing customer.');
        $key = ['_id' => $owner];
        $preferences = $this->db->review_invitation_preferences;
        try {
            $preferences->updateOne($key, ['$setOnInsert' => ['enabled' => true]], ['upsert' => true]);
        } catch (Throwable $e) {
            if ((int)$e->getCode() !== 11000) throw $e;
        }
        $session = $this->db->getManager()->startSession();
        try {
            \MongoDB\with_transaction($session, function () use ($session, $preferences, $key, $callback, &$result) {
                $opts = ['session' => $session];
                $preferences->updateOne($key, ['$inc' => ['revision' => 1]], $opts);
                $pref = $preferences->findOne($key, $opts);
                $result = $callback($opts, $pref);
            }, ['writeConcern' => new \MongoDB\Driver\WriteConcern('majority')]);
            return $result;
        } finally {
            $session->endSession();
        }
    }
    public function preference(int $owner): bool {
        return ($this->db->review_invitation_preferences->findOne(['_id' => $owner])['enabled'] ?? true) === true;
    }
    public function setPreference(int $owner, bool $enabled): void {
        $this->locked($owner, function ($opts) use ($owner,$enabled) {
            $this->db->review_invitation_preferences->updateOne(['_id'=>$owner], ['$set'=>['enabled'=>$enabled]], $opts);
        });
    }
    public function action(int $owner, string $key, string $sku, string $action): bool {
        $field = ['dismiss'=>'dismissed_at','display'=>'first_displayed_at','view'=>'account_seen_at'][$action] ?? null;
        if (!$field || $key === '') return false;
        return $this->locked($owner, function ($opts,$pref) use ($owner,$key,$sku,$action,$field) {
            $match = ['_id'=>$key,'customer_id'=>$owner,'product_id'=>$sku,'reviewed_at'=>null,'dismissed_at'=>null];
            if ($action !== 'dismiss') {
                if (!$pref['enabled']) return false;
                $match['account_sent_at'] = ['$type'=>'date'];
            }
            $invite = $this->db->review_invitations->findOne($match,$opts);
            if (!$invite && $action === 'dismiss') {
                $rows = (new ProductReviewInvitations($this->db))->pendingItems($owner);
                foreach ($rows as $row) {
                    if ($row['product_id'] === $sku && (new DanhGia($this->db))->reviewPurchaseKey($row['order_id'],$row['order_item_id']) === $key) {
                        $this->db->review_invitation_preferences->updateOne(['_id'=>$owner],['$addToSet'=>['dismissed_keys'=>$key]],$opts);
                        return true;
                    }
                }
            }
            if (!$invite || !$this->activeBatch((string)($invite['batch_id'] ?? ''), $opts)) return false;
            $this->db->review_invitations->updateOne($match, [['$set'=>[$field=>['$ifNull'=>['$'.$field,new UTCDateTime()]]]]], $opts);
            return true;
        });
    }
    public function activeBatch(string $id, array $opts = []): bool {
        return ProductReviewInvitations::enabled() && ProductReviewInvitations::batchAllowed($id)
            && (bool)$this->db->review_invitation_batches->findOne(['_id'=>$id,'active'=>true], $opts);
    }
    /** The approved manifest is a bounded set of exact purchase tuples; each pass checks current business data. */
    public function process(string $batch, int $owner, string $phase, ?DateTimeImmutable $clock = null, ?int $onlyOrder = null): int {
        if (!ProductReviewInvitations::enabled() || !ProductReviewInvitations::batchAllowed($batch)
            || !in_array($phase,['prepare','publish'],true)) return 0;
        $now = ($clock ?? new DateTimeImmutable())->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'));
        $time = new UTCDateTime($now);
        return $this->locked($owner,function ($opts,$pref) use ($owner,$batch,$phase,$time,$now,$onlyOrder) {
            if (!$pref['enabled']) return 0;
            $manifest = $this->db->review_invitation_batches->findOne(['_id'=>$batch,'active'=>true,'policy_version'=>'v1'], $opts);
            if (!$manifest || count($manifest['lines']) > 30) return 0;
            // A concurrent pause invalidates a transaction that has observed this batch.
            $this->db->review_invitation_batches->updateOne(['_id'=>$batch,'active'=>true], ['$inc'=>['revision'=>1]], $opts);
            $day = 86400000;
            $stamp = (int)(string)$time;
            if ($phase === 'publish' && ((int)$now->format('G') < 9 || (int)$now->format('G') >= 20 ||
                $stamp - ProductReviewInvitations::dateMillis($pref['last_notification_at'] ?? null) < 7*$day)) return 0;
            $updates = 0;
            $recent = [];
            foreach (($manifest['recent_customers'] ?? []) as $visit) {
                if (ProductReviewInvitations::dateMillis($visit['at']) > $stamp-60000) $recent[(int)$visit['owner']] = $visit;
            }
            if (!isset($recent[$owner]) && count($recent) >= 5) return 0;
            foreach ($manifest['lines'] as $tuple) {
                if ((int)$tuple['customer_id'] !== $owner || ($onlyOrder !== null && (string)$tuple['order_id'] !== (string)$onlyOrder)) continue;
                $oid = (string)$tuple['order_id'];
                $item = (string)$tuple['order_item_id'];
                $sku = (string)$tuple['product_id'];
                $key = (new DanhGia($this->db))->reviewPurchaseKey($oid,$item);
                if (in_array($key,(array)($pref['dismissed_keys'] ?? []),true)) continue;
                if (!$key || !$this->eligible($owner,$oid,$item,$sku,$stamp,$opts)) continue;
                $col = $this->db->review_invitations;
                if ($phase === 'prepare') {
                    $result = $col->updateOne(['_id'=>$key], ['$setOnInsert'=>['batch_id'=>$batch,'policy_version'=>'v1','created_at'=>$time,
                        'customer_id'=>$owner,'order_id'=>$oid,'order_item_id'=>$item,'product_id'=>$sku]], ['upsert'=>true]+$opts);
                    $updates += $result->getUpsertedCount();
                    continue;
                }
                $match = ['_id'=>$key,'batch_id'=>$batch,'dismissed_at'=>null,'account_seen_at'=>null,'reviewed_at'=>null];
                $invite = $col->findOne($match,$opts);
                if (!$invite) continue;
                $sent = ProductReviewInvitations::dateMillis($invite['account_sent_at'] ?? null);
                if ($sent && ($stamp-$sent < 7*$day || $stamp-$sent >= 30*$day || isset($invite['reminded_at']))) continue;
                $col->updateOne($match,['$set'=>[$sent ? 'reminded_at':'account_sent_at'=>$time]],$opts);
                $updates++;
            }
            if ($updates) {
                $recent[$owner] = ['owner'=>$owner, 'at'=>$time];
                $this->db->review_invitation_batches->updateOne(['_id'=>$batch],['$set'=>['recent_customers'=>array_values($recent)]],$opts);
            }
            if ($phase === 'publish' && $updates) {
                $this->db->review_invitation_preferences->updateOne(['_id'=>$owner], ['$set'=>['last_notification_at'=>$time]], $opts);
                $this->db->review_invitation_events->insertOne(['batch_id'=>$batch,'customer_id'=>$owner,'published_at'=>$time,'line_count'=>$updates],$opts);
            }
            return $updates;
        });
    }
    private function eligible(int $owner,string $oid,string $item,string $sku,int $now,array $opts): bool {
        $oids = self::ids($oid);
        $orders = $this->db->hoa_don->find(['ma_hoa_don'=>['$in'=>$oids]],$opts)->toArray();
        if (count($orders)!==1 || (int)$orders[0]['ma_kh'] !== $owner) return false;
        $order = $orders[0];
        $date = ProductReviewInvitations::dateMillis($order['ngay_hoan_thanh'] ?? null) ?: ProductReviewInvitations::dateMillis($order['thoi_gian_hoan_thanh'] ?? null);
        if (!$date || $now-$date < 48*3600000) return false;
        $raw = (string)($order['trang_thai'] ?? '');
        $norm = (string)($order['trang_thai_normalized'] ?? '');
        if ($raw !== '' && $norm !== '' && OrderTabs::orderStatus(['trang_thai'=>$raw]) !== OrderTabs::orderStatus(['trang_thai'=>$norm])) return false;
        $model = new DanhGia($this->db);
        $key = $model->reviewPurchaseKey($oid,$item);
        $row = $model->reviewPurchaseRows($orders,$sku)[$key] ?? null;
        if (!$row || $row['reviewed']) return false;
        $lines = 0;
        foreach ($this->db->chi_tiet_hoa_don->find(['ma_hoa_don'=>['$in'=>$oids]],$opts) as $detail) {
            foreach (['ma_chi_tiet_hoa_don','id_chi_tiet_hoa_don','idChiTietHoaDon','order_item_id','id'] as $field) {
                if (isset($detail[$field]) && trim((string)$detail[$field]) !== '') {
                    if ((string)$detail[$field] === $item) $lines++;
                    break;
                }
            }
        }
        $catalog = new SanPham($this->db);
        if ($lines !== 1 || !$catalog->findReviewProductsBySkus([$sku]) || $this->db->san_pham->countDocuments($catalog->buildProductIdQuery($sku),$opts)!==1) return false;
        $profile = $this->db->khach_hang->findOne(['ma_kh'=>$owner],$opts);
        $email = trim((string)($profile['email'] ?? ''));
        if ($email === '') return false;
        $identity = ['email'=>new \MongoDB\BSON\Regex('^'.preg_quote($email,'/').'$','i')];
        if ($this->db->khach_hang->countDocuments($identity,$opts)!==1 || $this->db->nguoidung->countDocuments($identity,$opts)!==1 ||
            $this->db->nhan_vien->findOne($identity,$opts)) return false;
        foreach (['danh_gia','danh_gia_san_pham'] as $name) {
            $candidate = ['$and'=>[['$or'=>[['ma_kh'=>['$in'=>self::ids((string)$owner)]],['ma_khach_hang'=>['$in'=>self::ids((string)$owner)]]]],
                ['$or'=>[['ma_san_pham'=>['$in'=>self::ids($sku)]],['id'=>['$in'=>self::ids($sku)]]]]]];
            if ($this->db->{$name}->findOne(['_id'=>$key],$opts)) return false;
            foreach ($this->db->{$name}->find($candidate,$opts) as $review) {
                $o = (string)($review['ma_hoa_don'] ?? $review['idHoaDon'] ?? $review['order_id'] ?? '');
                $i = (string)($review['ma_chi_tiet_hoa_don'] ?? $review['idChiTietHoaDon'] ?? $review['order_item_id'] ?? '');
                if (($o==='' || $o===$oid) && ($i==='' || $i===$item)) return false;
            }
        }
        return true;
    }
    private static function ids(string $id): array {
        return (string)(int)$id === $id ? [$id,(int)$id] : [$id];
    }
}
