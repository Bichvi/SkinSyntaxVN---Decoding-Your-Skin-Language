<?php
declare(strict_types=1);

require_once __DIR__.'/ChatAgentIdentity.php';

/** Read-only order outcomes. Draft expiry never erases a committed order. */
final class ChatOrderReceipts
{
    public function __construct(private $db = null) {}

    public static function checkoutKey(string $draftId): string
    {
        return hash('sha256', 'chat-order:'.$draftId);
    }

    public static function trackingUrl(): string
    {
        return rtrim(defined('BASE_URL') ? BASE_URL : '.', '/').'/index.php?r=hoso#tab-orders';
    }

    public static function receipt(string $draftId, array $order): array
    {
        return ['status'=>'created', 'draft_id'=>$draftId, 'order_id'=>(int)$order['ma_hoa_don'],
            'total'=>(int)($order['tong_tien'] ?? 0),
            'payment_method'=>(string)($order['hinh_thuc_thanh_toan'] ?? 'cod'),
            'payment_status'=>(string)($order['payment_status'] ?? 'pending'),
            'tracking_url'=>self::trackingUrl()];
    }

    /** One bounded batch, private to the authenticated account. No receiver/OTP fields. */
    public function forDrafts(array $draftIds, array $user): array
    {
        $email = strtolower(trim((string)($user['email'] ?? '')));
        $sub = trim((string)($user['sub'] ?? ChatAgentIdentity::subFor($user)));
        $draftIds = array_values(array_unique(array_filter($draftIds, static fn($id)=>is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id))));
        if ($this->db === null || $email === '' || $sub === '' || !$draftIds || count($draftIds)>50) return [];
        $keys = [];
        foreach ($draftIds as $id) $keys[hash('sha256', $email.':'.self::checkoutKey($id))] = $id;
        $orders = [];
        foreach ($this->db->commerce_checkout_keys->find(['_id'=>['$in'=>array_keys($keys)]], ['projection'=>['_id'=>1,'order_id'=>1]]) as $row) {
            $id = $keys[(string)$row['_id']] ?? null;
            if ($id !== null && (int)($row['order_id'] ?? 0)>0) $orders[$id] = (int)$row['order_id'];
        }
        // Orders placed before deterministic checkout keys already have an
        // audited draft -> order mapping. Never infer an order from dates/items.
        $missing = array_values(array_diff($draftIds, array_keys($orders)));
        if ($missing) foreach ($this->db->chat_agent_audit->find([
            'actor'=>$sub, 'action'=>'chat_order_confirm', 'source'=>'php', 'outcome'=>'created',
            'params.draft_id'=>['$in'=>$missing],
        ], ['projection'=>['_id'=>0,'params.draft_id'=>1,'params.order_id'=>1], 'sort'=>['ts'=>-1]]) as $row) {
            $params = (array)($row['params'] ?? []);
            $id = (string)($params['draft_id'] ?? '');
            if (in_array($id, $missing, true) && !isset($orders[$id]) && (int)($params['order_id'] ?? 0)>0) $orders[$id]=(int)$params['order_id'];
        }
        if (!$orders) return [];
        $customerIds = [];
        foreach ($this->db->khach_hang->find(['email'=>new MongoDB\BSON\Regex('^'.preg_quote($email,'/').'$', 'i')], ['projection'=>['_id'=>0,'ma_kh'=>1]]) as $row) {
            $customerIds[] = $row['ma_kh'];
        }
        if (!$customerIds) return [];
        $owned = [];
        foreach ($this->db->hoa_don->find(['ma_hoa_don'=>['$in'=>array_values($orders)], 'ma_kh'=>['$in'=>$customerIds]], [
            'projection'=>['_id'=>0,'ma_hoa_don'=>1,'tong_tien'=>1,'hinh_thuc_thanh_toan'=>1,'payment_status'=>1],
        ]) as $row) $owned[(int)$row['ma_hoa_don']] = (array)$row;
        $receipts = [];
        foreach ($orders as $id=>$orderId) if (isset($owned[$orderId])) $receipts[$id]=self::receipt($id,$owned[$orderId]);
        return $receipts;
    }
}
