<?php
declare(strict_types=1);

/** Read-only filters shared by the dashboard and the existing aftercare listing. */
final class AftercareWorkQueue
{
    private const GROUPS = [
        'requested' => [
            'label' => 'Yêu cầu đổi trả mới',
            'tab' => '',
            'criteria' => ['status' => 'requested'],
        ],
        'waiting_return' => [
            'label' => 'Chờ nhận hàng trả',
            'tab' => '',
            'criteria' => ['status' => ['$in' => ['approved', 'awaiting_return']]],
        ],
        'waiting_refund_approval' => [
            'label' => 'Chờ duyệt hoàn tiền',
            'tab' => '',
            'criteria' => [
                'status' => 'received',
                'resolution' => ['$in' => [null, 'refund']],
                'refund_amount' => ['$gt' => 0],
            ],
        ],
        'incomplete' => [
            'label' => 'Phiếu hoàn chưa hoàn tất',
            'tab' => 'refunds',
            'criteria' => ['status' => 'refund_pending'],
        ],
    ];

    public static function filter(string $status, bool $refundTab): ?array
    {
        $group = self::GROUPS[$status] ?? null;
        return $group && ($group['tab'] === 'refunds') === $refundTab ? $group['criteria'] : null;
    }

    public static function filterLabels(bool $refundTab): array
    {
        $labels = [];
        foreach (self::GROUPS as $status => $group) {
            if (($group['tab'] === 'refunds') === $refundTab) $labels[$status] = $group['label'];
        }
        return $labels;
    }

    public static function overview($db): array
    {
        $db = method_exists($db, 'raw') ? $db->raw() : $db;
        $criteria = array_column(self::GROUPS, 'criteria');
        $facets = [];
        foreach (self::GROUPS as $status => $group) {
            $facets[$status] = [['$match' => $group['criteria']], ['$count' => 'total']];
        }
        // Match eligible statuses before the facets so the database can use the status index.
        $rows = $db->order_aftercare->aggregate([
            ['$match' => ['$or' => $criteria]],
            ['$project' => ['_id' => 0, 'status' => 1, 'resolution' => 1, 'refund_amount' => 1]],
            ['$facet' => $facets],
        ], ['maxTimeMS' => 2000])->toArray();
        $counts = $rows[0] ?? [];

        $overview = [];
        foreach (self::GROUPS as $status => $group) {
            $overview[] = [
                'status' => $status,
                'label' => $group['label'],
                'tab' => $group['tab'],
                'count' => (int)($counts[$status][0]['total'] ?? 0),
            ];
        }
        return $overview;
    }
}
