<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/CommercePolicy.php';

final class CustomerAftercare
{
    public const ACTIVE = ['requested','accepted','approved','awaiting_return','received','exchange_manual','refund_pending'];
    public const FILTERS = ['all'=>'Tất cả','active'=>'Đang xử lý','received'=>'Đã trả hàng',
        'refunded'=>'Đã hoàn tiền','rejected'=>'Từ chối'];
    private const SUMMARY = ['order_id'=>1,'status'=>1,'refund_state'=>1,'refund_amount'=>1,
        'refund_recorded_amount'=>1,'kind'=>1,'reason'=>1,'created_at'=>1];

    public function __construct(private $db) {}

    public static function lineUsage(iterable $requests): array
    {
        $usage = [];
        foreach ($requests as $request) {
            if (($request['kind'] ?? '') !== 'return' || ($request['status'] ?? '') === 'rejected') continue;
            foreach ($request['items'] ?? [] as $line) {
                $key = (string)$line['line_id'];
                $usage[$key]['used'] = ($usage[$key]['used'] ?? 0) + (int)$line['qty'];
                $usage[$key]['active'] = ($usage[$key]['active'] ?? false) || in_array($request['status'], self::ACTIVE, true);
            }
        }
        return $usage;
    }

    public static function status(array $request): string
    {
        if ($request['status'] === 'refund_pending') {
            return match (CommercePolicy::refundState($request)) {
                'processing' => 'Đang hoàn tiền',
                'failed' => 'Hoàn tiền thất bại',
                default => 'Chờ hoàn tiền',
            };
        }
        if ($request['status'] === 'refunded') return self::isFullyRefunded($request) ? 'Đã hoàn tiền' : 'Cần đối chiếu khoản hoàn';
        return CommercePolicy::labels()[$request['status']] ?? 'Chưa xác định';
    }

    public static function isFullyRefunded(array $request): bool
    {
        $approved = (int)($request['refund_amount'] ?? 0);
        return $request['status'] === 'refunded' && $approved > 0 && CommercePolicy::recordedAmount($request) === $approved;
    }

    public function activeCount(int $customerId): int
    {
        return $this->db->order_aftercare->countDocuments(['customer_id'=>$customerId,'status'=>['$in'=>self::ACTIVE]]);
    }

    public function latestForOrders(int $customerId, array $ids): array
    {
        if (!$ids) return [];
        $latest = [];
        $rows = $this->db->order_aftercare->find(['customer_id'=>$customerId, 'order_id'=>['$in'=>$ids]],
            ['projection'=>self::SUMMARY,'sort'=>['created_at'=>-1,'_id'=>-1]]);
        foreach ($rows as $row) $latest[(int)$row['order_id']] ??= (array)$row;
        return $latest;
    }

    public function page(int $customerId, array $input): array
    {
        $filter = is_string($input['aftercare_state'] ?? null) && isset(self::FILTERS[$input['aftercare_state']])
            ? $input['aftercare_state'] : 'all';
        $search = is_string($input['q_aftercare'] ?? null) ? mb_substr(trim($input['q_aftercare']), 0, 100) : '';
        $match = ['customer_id'=>$customerId];
        $match += match ($filter) {
            'active' => ['status'=>['$in'=>self::ACTIVE]],
            'received' => ['kind'=>'return', '$or'=>[['received_at'=>['$exists'=>true,'$ne'=>null]],
                ['status'=>['$in'=>['received','exchange_manual','refund_pending','refunded','closed']]]]],
            'refunded' => ['status'=>'refunded','refund_amount'=>['$gt'=>0],
                '$expr'=>['$eq'=>[['$ifNull'=>['$refund_recorded_amount','$refund_amount']],'$refund_amount']]],
            'rejected' => ['status'=>'rejected'],
            default => [],
        };
        if ($search !== '') {
            $code = ltrim($search, '#');
            $number = filter_var($code, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $match[$number === false ? '_id' : 'order_id'] = $number === false ? $code : $number;
        }
        $limit = 10;
        $pages = max(1, (int)ceil($this->db->order_aftercare->countDocuments($match) / $limit));
        $page = max(1, min($pages, filter_var($input['aftercare_page'] ?? 1, FILTER_VALIDATE_INT) ?: 1));
        $rows = $this->db->order_aftercare->find($match,['projection'=>self::SUMMARY,
            'sort'=>['created_at'=>-1,'_id'=>-1],'skip'=>($page-1)*$limit,'limit'=>$limit]);
        return ['filter'=>$filter,'search'=>$search,'page'=>$page,'pages'=>$pages,
            'items'=>array_map(static fn($row)=>(array)$row, iterator_to_array($rows,false))];
    }
}
