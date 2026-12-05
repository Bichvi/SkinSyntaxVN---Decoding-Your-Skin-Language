<?php
declare(strict_types=1);

final class StaffIdentity
{
    /** Public display fields, one query for all staff in a message/review page. */
    public static function load($db, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));
        if (!$ids) return [];
        $items = [];
        foreach ($db->nhan_vien->find(['ma_nv' => ['$in' => $ids]],
            ['projection' => ['ma_nv' => 1, 'ho_ten' => 1, 'avatar_key' => 1, 'avatar_version' => 1]]) as $row) {
            $row = (array)$row;
            $items[(int)$row['ma_nv']] = [
                'name' => (string)($row['ho_ten'] ?? 'Nhân viên hỗ trợ'),
                'avatar_url' => function_exists('account_avatar_url') ? account_avatar_url($row) : '',
            ];
        }
        return $items;
    }
}
