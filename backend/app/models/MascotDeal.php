<?php
declare(strict_types=1);

/**
 * Kho deal livestream mascot Syna (collection ai_live_deals).
 * validateConfig() và counts() là logic thuần, dùng được khi $db = null.
 */
class MascotDeal
{
    public const COLLECTION = 'ai_live_deals';
    public const HOLD_SECONDS = 600;
    public const MAX_HOLDS_PER_OWNER = 2;

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function ensureIndexes(): void
    {
        $this->db->{self::COLLECTION}->createIndex(
            ['campaign_id' => 1, 'product_id' => 1],
            ['unique' => true, 'name' => 'uniq_campaign_product']
        );
    }

    /**
     * @return array{ok:bool,errors:string[],warnings:string[],value:array}
     */
    public function validateConfig(array $input, int $giaBan, int $sold, int $held, ?int $stock = null): array
    {
        $errors = [];
        $warnings = [];

        $giaLive = self::intOrNull($input['gia_live'] ?? null);
        $soSuat = self::intOrNull($input['so_suat'] ?? null);
        $gioiHan = array_key_exists('gioi_han_moi_khach', $input) && $input['gioi_han_moi_khach'] !== '' && $input['gioi_han_moi_khach'] !== null
            ? self::intOrNull($input['gioi_han_moi_khach'])
            : 2;
        $soPhutMo = self::intOrNull($input['so_phut_mo'] ?? null);
        $active = filter_var($input['active'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;

        if ($giaLive === null || $giaLive <= 0) {
            $errors[] = 'Giá live phải lớn hơn 0.';
        } elseif ($giaLive >= $giaBan) {
            $errors[] = 'Giá live phải thấp hơn giá bán hiện tại.';
        }

        if ($soSuat === null || $soSuat < 1) {
            $errors[] = 'Số suất phải từ 1 trở lên.';
        } elseif ($soSuat < $sold + $held) {
            $errors[] = 'Số suất không được thấp hơn số đã bán và đang giữ (' . ($sold + $held) . ').';
        }

        if ($gioiHan === null || $gioiHan < 1) {
            $errors[] = 'Giới hạn mỗi khách phải từ 1 trở lên.';
        } elseif ($soSuat !== null && $soSuat >= 1 && $gioiHan > $soSuat) {
            $errors[] = 'Giới hạn mỗi khách không được lớn hơn số suất.';
        }

        if ($soPhutMo === null || $soPhutMo < 1 || $soPhutMo > 240) {
            $errors[] = 'Số phút mở deal phải từ 1 đến 240.';
        }

        if ($stock !== null && $soSuat !== null && $soSuat > $stock) {
            $warnings[] = 'Số suất lớn hơn tồn kho hiện tại (' . $stock . ').';
        }

        return [
            'ok' => $errors === [],
            'errors' => $errors,
            'warnings' => $warnings,
            'value' => [
                'gia_live' => $giaLive ?? 0,
                'so_suat' => $soSuat ?? 0,
                'gioi_han_moi_khach' => $gioiHan ?? 0,
                'so_phut_mo' => $soPhutMo ?? 0,
                'active' => (bool) $active,
            ],
        ];
    }

    /**
     * Upsert cấu hình; không đụng sold, sold_by, holds.
     */
    public function saveConfig(string $campaignId, string $productId, array $value, string $adminId): bool
    {
        $result = $this->db->{self::COLLECTION}->updateOne(
            ['campaign_id' => $campaignId, 'product_id' => $productId],
            [
                '$set' => [
                    'gia_live' => (int) $value['gia_live'],
                    'so_suat' => (int) $value['so_suat'],
                    'gioi_han_moi_khach' => (int) $value['gioi_han_moi_khach'],
                    'so_phut_mo' => (int) $value['so_phut_mo'],
                    'active' => (bool) ($value['active'] ?? true),
                    'updated_at' => new MongoDB\BSON\UTCDateTime(),
                    'updated_by' => $adminId,
                ],
                '$setOnInsert' => [
                    'campaign_id' => $campaignId,
                    'product_id' => $productId,
                    'sold' => 0,
                    'sold_by' => new stdClass(),
                    'holds' => [],
                ],
            ],
            ['upsert' => true]
        );

        return $result->getMatchedCount() > 0 || $result->getUpsertedCount() > 0;
    }

    /**
     * @return array<string,array> product_id => deal doc (mảng thuần)
     */
    public function forCampaign(string $campaignId): array
    {
        $out = [];
        foreach ($this->db->{self::COLLECTION}->find(['campaign_id' => $campaignId]) as $doc) {
            $arr = self::toPlain($doc);
            $out[(string) ($arr['product_id'] ?? '')] = $arr;
        }
        return $out;
    }

    /**
     * @return array{sold:int,held:int,remaining:int}
     */
    public function counts(array $deal, int $now): array
    {
        $sold = (int) ($deal['sold'] ?? 0);
        $held = 0;
        foreach ((array) ($deal['holds'] ?? []) as $hold) {
            $hold = (array) $hold;
            if (($hold['order_id'] ?? null) !== null) {
                continue;
            }
            if (!empty($hold['released'])) {
                continue;
            }
            if (self::toTimestamp($hold['expires_at'] ?? 0) <= $now) {
                continue;
            }
            $held += (int) ($hold['qty'] ?? 0);
        }
        $remaining = max(0, (int) ($deal['so_suat'] ?? 0) - $sold - $held);

        return ['sold' => $sold, 'held' => $held, 'remaining' => $remaining];
    }

    // ------------------------------------------------------------------
    // Giữ suất, chuyển thành đơn, trả suất (mỗi thao tác là một lệnh nguyên tử)
    // ------------------------------------------------------------------

    /**
     * Giữ suất. Một findOneAndUpdate dạng pipeline (MongoDB 4.2+) dọn hold hết hạn,
     * kiểm sức chứa, giới hạn mỗi khách, hạn mức số lần giữ rồi mới thêm hold.
     * Cấp được hay không đọc từ tài liệu trả về (dấu last_hold_req).
     * Logic phải khớp MascotDeal::canGrant() / applyHold().
     *
     * @return array{ok:true,hold_id:string,qty:int,gia_live:int,expires_at:int}|array{ok:false,code:string}
     */
    public function hold(string $campaignId, string $productId, string $owner, int $qty, int $now): array
    {
        if (!self::validOwner($owner)) {
            return ['ok' => false, 'code' => 'not_found'];
        }
        if ($qty < 1) {
            return ['ok' => false, 'code' => 'limit'];
        }
        $coll = $this->db->{self::COLLECTION};
        $holdId = bin2hex(random_bytes(12));
        $token = bin2hex(random_bytes(12));
        $ownerE = ['$literal' => $owner];
        $uncommitted = static fn(string $v): array => ['$eq' => [['$ifNull' => ['$$' . $v . '.order_id', null]], null]];
        $activeHold = ['$and' => [
            $uncommitted('h'),
            ['$ne' => ['$$h.released', true]],
            ['$gt' => ['$$h.expires_at', $now]],
        ]];
        $mineHold = ['$and' => [$uncommitted('h'), ['$eq' => ['$$h.owner', $ownerE]]]];
        $holdsOrEmpty = ['$ifNull' => ['$holds', ['$literal' => []]]];
        $soldBy = ['$ifNull' => ['$sold_by', ['$literal' => new stdClass()]]];

        $pipeline = [
            // 1. dọn hold chưa gắn đơn đã hết hạn hoặc đã trả
            ['$set' => ['holds' => ['$filter' => [
                'input' => $holdsOrEmpty,
                'as' => 'h',
                'cond' => ['$or' => [
                    ['$ne' => [['$ifNull' => ['$$h.order_id', null]], null]],
                    ['$and' => [['$ne' => ['$$h.released', true]], ['$gt' => ['$$h.expires_at', $now]]]],
                ]],
            ]]]],
            // 2. đo
            ['$set' => [
                '_held' => ['$sum' => ['$map' => [
                    'input' => ['$filter' => ['input' => '$holds', 'as' => 'h', 'cond' => $activeHold]],
                    'as' => 'h', 'in' => '$$h.qty',
                ]]],
                '_my_qty' => ['$sum' => ['$map' => [
                    'input' => ['$filter' => ['input' => '$holds', 'as' => 'h', 'cond' => $mineHold]],
                    'as' => 'h', 'in' => '$$h.qty',
                ]]],
                '_sold_owner' => ['$sum' => ['$map' => [
                    'input' => ['$filter' => [
                        'input' => ['$objectToArray' => $soldBy],
                        'as' => 'e',
                        'cond' => ['$eq' => ['$$e.k', $ownerE]],
                    ]],
                    'as' => 'e', 'in' => '$$e.v',
                ]]],
                '_made' => ['$size' => ['$filter' => [
                    'input' => ['$ifNull' => ['$holds_made', ['$literal' => []]]],
                    'as' => 'm',
                    'cond' => ['$eq' => ['$$m', $ownerE]],
                ]]],
            ]],
            // 3. quyết định
            ['$set' => ['_ok' => ['$and' => [
                ['$eq' => ['$active', true]],
                ['$lte' => [['$add' => [['$ifNull' => ['$sold', 0]], ['$subtract' => ['$_held', '$_my_qty']], $qty]], ['$ifNull' => ['$so_suat', 0]]]],
                ['$lte' => [['$add' => ['$_sold_owner', $qty]], ['$ifNull' => ['$gioi_han_moi_khach', 2]]]],
                ['$or' => [['$gt' => ['$_my_qty', 0]], ['$lt' => ['$_made', self::MAX_HOLDS_PER_OWNER]]]],
            ]]]],
            // 4. áp dụng khi được cấp
            ['$set' => [
                'holds' => ['$cond' => [
                    ['$eq' => ['$_ok', true]],
                    ['$cond' => [
                        ['$gt' => ['$_my_qty', 0]],
                        ['$map' => ['input' => '$holds', 'as' => 'h', 'in' => ['$cond' => [
                            $mineHold,
                            ['$mergeObjects' => ['$$h', ['qty' => $qty]]],
                            '$$h',
                        ]]]],
                        ['$concatArrays' => ['$holds', [[
                            'hold_id' => ['$literal' => $holdId],
                            'owner' => $ownerE,
                            'qty' => $qty,
                            'gia_live' => ['$ifNull' => ['$gia_live', 0]],
                            'created_at' => $now,
                            'expires_at' => $now + self::HOLD_SECONDS,
                            'order_id' => null,
                            'pay_by' => null,
                            'released' => false,
                        ]]]],
                    ]],
                    '$holds',
                ]],
                'holds_made' => ['$cond' => [
                    ['$and' => [['$eq' => ['$_ok', true]], ['$eq' => ['$_my_qty', 0]]]],
                    ['$concatArrays' => [['$ifNull' => ['$holds_made', ['$literal' => []]]], [$ownerE]]],
                    ['$ifNull' => ['$holds_made', ['$literal' => []]]],
                ]],
                'last_hold_req' => ['$cond' => [['$eq' => ['$_ok', true]], ['$literal' => $token], ['$ifNull' => ['$last_hold_req', null]]]],
            ]],
            ['$unset' => ['_held', '_my_qty', '_sold_owner', '_made', '_ok']],
        ];

        $after = $coll->findOneAndUpdate(
            ['campaign_id' => $campaignId, 'product_id' => $productId],
            $pipeline,
            ['returnDocument' => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]
        );
        if ($after === null) {
            return ['ok' => false, 'code' => 'not_found'];
        }
        $doc = self::toPlain($after);
        if (($doc['last_hold_req'] ?? null) === $token) {
            $mine = self::ownerActiveHold($doc, $owner, $now);
            if ($mine !== null) {
                return [
                    'ok' => true,
                    'hold_id' => (string) $mine['hold_id'],
                    'qty' => (int) $mine['qty'],
                    'gia_live' => (int) ($mine['gia_live'] ?? 0),
                    'expires_at' => self::toTimestamp($mine['expires_at'] ?? 0),
                ];
            }
        }
        $code = self::canGrant($doc, $owner, $qty, $now);
        return ['ok' => false, 'code' => $code !== '' ? $code : 'sold_out'];
    }

    /**
     * Hold còn hiệu lực của owner trong một deal, kèm campaign_id/product_id.
     */
    public function activeHold(string $campaignId, string $productId, string $owner, int $now): ?array
    {
        $doc = $this->db->{self::COLLECTION}->findOne(['campaign_id' => $campaignId, 'product_id' => $productId]);
        if ($doc === null) {
            return null;
        }
        return self::withDealRef(self::ownerActiveHold(self::toPlain($doc), $owner, $now), self::toPlain($doc));
    }

    /**
     * Hold còn hiệu lực của owner cho sản phẩm ở bất kỳ chiến dịch nào (dùng cho giá giỏ).
     * Nhiều chiến dịch: lấy hold hết hạn muộn nhất.
     */
    public function activeHoldForOwner(string $owner, string $productId, int $now): ?array
    {
        $cursor = $this->db->{self::COLLECTION}->find([
            'product_id' => $productId,
            'holds' => ['$elemMatch' => [
                'owner' => $owner,
                'order_id' => null,
                'released' => ['$ne' => true],
                'expires_at' => ['$gt' => $now],
            ]],
        ]);
        $best = null;
        foreach ($cursor as $doc) {
            $doc = self::toPlain($doc);
            $h = self::withDealRef(self::ownerActiveHold($doc, $owner, $now), $doc);
            if ($h !== null && ($best === null || self::toTimestamp($h['expires_at'] ?? 0) > self::toTimestamp($best['expires_at'] ?? 0))) {
                $best = $h;
            }
        }
        return $best;
    }

    /**
     * Chỉ giảm số lượng hold; qty = 0 là trả suất. Nguyên tử, không đổi expires_at.
     */
    public function changeHoldQty(string $holdId, string $owner, int $qty, int $now): bool
    {
        if ($qty < 0 || $holdId === '') {
            return false;
        }
        $match = [
            'hold_id' => $holdId,
            'owner' => $owner,
            'order_id' => null,
            'released' => ['$ne' => true],
            'expires_at' => ['$gt' => $now],
        ];
        if ($qty > 0) {
            $match['qty'] = ['$gte' => $qty];
            $set = ['holds.$.qty' => $qty];
        } else {
            $set = ['holds.$.released' => true];
        }
        $r = $this->db->{self::COLLECTION}->updateOne(['holds' => ['$elemMatch' => $match]], ['$set' => $set]);
        return $r->getMatchedCount() > 0;
    }

    /**
     * Chuyển hold thành đơn: hold của owner còn hạn, chưa gắn đơn, qty <= hold.qty.
     * Gắn order_id/pay_by, đặt qty hold = qty, cộng sold và sold_by[owner] trong cùng một lệnh.
     */
    public function commitHold(string $holdId, string $owner, int $qty, int $orderId, ?int $payBy, int $now): bool
    {
        if ($qty < 1 || $holdId === '' || !self::validOwner($owner)) {
            return false;
        }
        $r = $this->db->{self::COLLECTION}->updateOne(
            ['holds' => ['$elemMatch' => [
                'hold_id' => $holdId,
                'owner' => $owner,
                'order_id' => null,
                'released' => ['$ne' => true],
                'expires_at' => ['$gt' => $now],
                'qty' => ['$gte' => $qty],
            ]]],
            [
                '$set' => ['holds.$.order_id' => $orderId, 'holds.$.pay_by' => $payBy, 'holds.$.qty' => $qty],
                '$inc' => ['sold' => $qty, 'sold_by.' . $owner => $qty],
            ]
        );
        return $r->getModifiedCount() > 0;
    }

    /**
     * Trả suất của một đơn. Mỗi deal là một findOneAndUpdate pipeline đặt released=true
     * và trừ sold/sold_by trong cùng lệnh, nên gọi lại trả 0. Trả về tổng số suất đã trả.
     */
    public function releaseForOrder(int $orderId): int
    {
        $coll = $this->db->{self::COLLECTION};
        $relCond = ['$and' => [
            ['$eq' => ['$$h.order_id', $orderId]],
            ['$ne' => ['$$h.released', true]],
        ]];
        $pipeline = [
            ['$set' => [
                '_rel' => ['$filter' => ['input' => ['$ifNull' => ['$holds', ['$literal' => []]]], 'as' => 'h', 'cond' => $relCond]],
            ]],
            ['$set' => [
                'sold' => ['$max' => [0, ['$subtract' => [
                    ['$ifNull' => ['$sold', 0]],
                    ['$sum' => ['$map' => ['input' => '$_rel', 'as' => 'r', 'in' => '$$r.qty']]],
                ]]]],
                'sold_by' => ['$arrayToObject' => ['$map' => [
                    'input' => ['$objectToArray' => ['$ifNull' => ['$sold_by', ['$literal' => new stdClass()]]]],
                    'as' => 'e',
                    'in' => [
                        'k' => '$$e.k',
                        'v' => ['$max' => [0, ['$subtract' => [
                            '$$e.v',
                            ['$sum' => ['$map' => [
                                'input' => ['$filter' => ['input' => '$_rel', 'as' => 'r', 'cond' => ['$eq' => ['$$r.owner', '$$e.k']]]],
                                'as' => 'r', 'in' => '$$r.qty',
                            ]]],
                        ]]]],
                    ],
                ]]],
                'holds' => ['$map' => ['input' => '$holds', 'as' => 'h', 'in' => ['$cond' => [
                    $relCond,
                    ['$mergeObjects' => ['$$h', ['released' => true]]],
                    '$$h',
                ]]]],
            ]],
            ['$unset' => ['_rel']],
        ];
        $total = 0;
        for ($i = 0; $i < 50; $i++) {
            $before = $coll->findOneAndUpdate(
                ['holds' => ['$elemMatch' => ['order_id' => $orderId, 'released' => ['$ne' => true]]]],
                $pipeline,
                ['returnDocument' => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_BEFORE]
            );
            if ($before === null) {
                break;
            }
            foreach ((array) (self::toPlain($before)['holds'] ?? []) as $h) {
                $h = (array) $h;
                if (($h['order_id'] ?? null) === $orderId && empty($h['released'])) {
                    $total += (int) ($h['qty'] ?? 0);
                }
            }
        }
        return $total;
    }

    /**
     * Gỡ đơn khỏi hold (đơn ghi lỗi): order_id và pay_by về null, trừ sold/sold_by theo qty,
     * không đụng expires_at, qty, holds_made. Mỗi deal là một findOneAndUpdate pipeline nguyên tử;
     * gọi lại trả 0. Trả về tổng số suất đã gỡ.
     */
    public function unbindOrder(int $orderId): int
    {
        $coll = $this->db->{self::COLLECTION};
        $relCond = ['$and' => [
            ['$eq' => ['$$h.order_id', $orderId]],
            ['$ne' => ['$$h.released', true]],
        ]];
        $pipeline = [
            ['$set' => [
                '_rel' => ['$filter' => ['input' => ['$ifNull' => ['$holds', ['$literal' => []]]], 'as' => 'h', 'cond' => $relCond]],
            ]],
            ['$set' => [
                'sold' => ['$max' => [0, ['$subtract' => [
                    ['$ifNull' => ['$sold', 0]],
                    ['$sum' => ['$map' => ['input' => '$_rel', 'as' => 'r', 'in' => '$$r.qty']]],
                ]]]],
                'sold_by' => ['$arrayToObject' => ['$map' => [
                    'input' => ['$objectToArray' => ['$ifNull' => ['$sold_by', ['$literal' => new stdClass()]]]],
                    'as' => 'e',
                    'in' => [
                        'k' => '$$e.k',
                        'v' => ['$max' => [0, ['$subtract' => [
                            '$$e.v',
                            ['$sum' => ['$map' => [
                                'input' => ['$filter' => ['input' => '$_rel', 'as' => 'r', 'cond' => ['$eq' => ['$$r.owner', '$$e.k']]]],
                                'as' => 'r', 'in' => '$$r.qty',
                            ]]],
                        ]]]],
                    ],
                ]]],
                'holds' => ['$map' => ['input' => '$holds', 'as' => 'h', 'in' => ['$cond' => [
                    $relCond,
                    ['$mergeObjects' => ['$$h', ['order_id' => null, 'pay_by' => null]]],
                    '$$h',
                ]]]],
            ]],
            ['$unset' => ['_rel']],
        ];
        $total = 0;
        for ($i = 0; $i < 50; $i++) {
            $before = $coll->findOneAndUpdate(
                ['holds' => ['$elemMatch' => ['order_id' => $orderId, 'released' => ['$ne' => true]]]],
                $pipeline,
                ['returnDocument' => MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_BEFORE]
            );
            if ($before === null) {
                break;
            }
            foreach ((array) (self::toPlain($before)['holds'] ?? []) as $h) {
                $h = (array) $h;
                if (($h['order_id'] ?? null) === $orderId && empty($h['released'])) {
                    $total += (int) ($h['qty'] ?? 0);
                }
            }
        }
        return $total;
    }

    /**
     * order_id của các suất đã gắn đơn có pay_by < now và chưa trả.
     *
     * @return int[]
     */
    public function expiredUnpaidOrders(?string $campaignId, int $now): array
    {
        $filter = ['holds' => ['$elemMatch' => [
            'order_id' => ['$ne' => null],
            'pay_by' => ['$ne' => null, '$lt' => $now],
            'released' => ['$ne' => true],
        ]]];
        if ($campaignId !== null) {
            $filter['campaign_id'] = $campaignId;
        }
        $ids = [];
        foreach ($this->db->{self::COLLECTION}->find($filter) as $doc) {
            foreach ((array) (self::toPlain($doc)['holds'] ?? []) as $h) {
                $h = (array) $h;
                if (($h['order_id'] ?? null) !== null && ($h['pay_by'] ?? null) !== null
                    && empty($h['released']) && self::toTimestamp($h['pay_by']) < $now) {
                    $ids[(int) $h['order_id']] = true;
                }
            }
        }
        return array_map('intval', array_keys($ids));
    }

    /**
     * Hạn trả tiền (pay_by) của suất giá live đã gắn với đơn; null nếu đơn không có suất hoặc không có hạn.
     */
    public function payByForOrder(int $orderId): ?int
    {
        if ($orderId <= 0) {
            return null;
        }
        $best = null;
        $cursor = $this->db->{self::COLLECTION}->find([
            'holds' => ['$elemMatch' => ['order_id' => $orderId, 'released' => ['$ne' => true]]],
        ]);
        foreach ($cursor as $doc) {
            foreach ((array) (self::toPlain($doc)['holds'] ?? []) as $h) {
                $h = (array) $h;
                if ((int) ($h['order_id'] ?? 0) !== $orderId || !empty($h['released']) || ($h['pay_by'] ?? null) === null) {
                    continue;
                }
                $ts = self::toTimestamp($h['pay_by']);
                if ($ts > 0 && ($best === null || $ts < $best)) {
                    $best = $ts;
                }
            }
        }
        return $best;
    }

    /**
     * Phân loại đơn có suất quá hạn thanh toán: cancel | release (đơn đã hủy, chỉ trả suất) | skip.
     * Chỉ đơn bank_transfer_qr chưa thanh toán bị hủy; COD và đơn đã trả tiền không bao giờ.
     */
    public static function classifyExpiredOrder(array $order): string
    {
        require_once __DIR__ . '/../services/CommercePolicy.php';
        if (strtolower(trim((string) ($order['hinh_thuc_thanh_toan'] ?? ''))) !== 'bank_transfer_qr') {
            return 'skip';
        }
        if (CommercePolicy::paid($order)) {
            return 'skip';
        }
        $status = CommercePolicy::status((string) ($order['trang_thai_normalized'] ?? $order['trang_thai'] ?? ''));
        if ($status === 'cancelled') {
            return 'release';
        }
        return 'cancel';
    }

    /** Trả suất nhưng không bao giờ ném lỗi (dùng trong luồng hủy đơn). Trả 0 nếu lỗi. */
    public static function releaseSafely(MascotDeal $store, int $orderId): int
    {
        try {
            return $store->releaseForOrder($orderId);
        } catch (Throwable $e) {
            error_log('Mascot release failed for order ' . $orderId . ': ' . get_class($e));
            return 0;
        }
    }

    /**
     * Hủy các đơn SePay giữ giá live quá hạn 15 phút chưa trả tiền; trả suất. Trả số đơn đã hủy.
     * $loadOrder và $cancel chỉ để thay thế khi test.
     */
    public function cancelExpiredLiveTransfers(?string $campaignId, int $now, ?callable $loadOrder = null, ?callable $cancel = null): int
    {
        $loadOrder ??= fn(int $id) => ($row = $this->db->hoa_don->findOne(['ma_hoa_don' => $id])) ? (array) $row : null;
        $cancel ??= function (int $id, string $reason, array $actor): bool {
            require_once __DIR__ . '/../services/CommerceAftercare.php';
            return (new CommerceAftercare($this->db))->transition($id, 'cancelled', $reason, $actor);
        };
        $actor = ['role' => 'system', 'id' => 'payment_expiry', 'name' => 'Hệ thống'];
        $done = 0;
        foreach ($this->expiredUnpaidOrders($campaignId, $now) as $orderId) {
            try {
                $order = $loadOrder((int) $orderId);
                if (!$order) {
                    continue;
                }
                $kind = self::classifyExpiredOrder($order);
                if ($kind === 'release') {
                    $this->releaseForOrder((int) $orderId);
                } elseif ($kind === 'cancel' && $cancel((int) $orderId, 'Quá hạn thanh toán suất giá live', $actor)) {
                    $done++;
                    $this->releaseForOrder((int) $orderId);
                }
            } catch (Throwable $e) {
                error_log('Mascot live expiry failed for order ' . (int) $orderId . ': ' . get_class($e));
            }
        }
        return $done;
    }

    /**
     * Phần thuần của hold(): '' nếu cấp được, hoặc sold_out|limit|hold_quota|inactive.
     * Pipeline trong hold() phải cho cùng kết quả.
     */
    public static function canGrant(array $deal, string $owner, int $qty, int $now): string
    {
        if (empty($deal['active'])) {
            return 'inactive';
        }
        if ($qty < 1) {
            return 'limit';
        }
        $deal = self::toPlain($deal);
        $held = 0;
        $mine = 0;
        foreach (self::activeHolds($deal, $now) as $h) {
            $held += (int) ($h['qty'] ?? 0);
            if (($h['owner'] ?? null) === $owner) {
                $mine += (int) ($h['qty'] ?? 0);
            }
        }
        $sold = (int) ($deal['sold'] ?? 0);
        $soldOwner = (int) (((array) ($deal['sold_by'] ?? []))[$owner] ?? 0);
        $made = count(array_filter((array) ($deal['holds_made'] ?? []), static fn($o) => $o === $owner));
        $limit = (int) ($deal['gioi_han_moi_khach'] ?? 2);

        if ($sold + ($held - $mine) + $qty > (int) ($deal['so_suat'] ?? 0)) {
            return 'sold_out';
        }
        if ($mine === 0 && $made >= self::MAX_HOLDS_PER_OWNER) {
            return 'hold_quota';
        }
        if ($soldOwner + $qty > $limit) {
            return 'limit';
        }
        return '';
    }

    /**
     * Áp dụng hold lên bản sao deal (bản thuần của giai đoạn 1 đến 4 trong pipeline).
     * Chỉ dùng cho test đơn vị; không kiểm điều kiện (gọi canGrant trước).
     */
    public static function applyHold(array $deal, string $owner, int $qty, string $holdId, int $now): array
    {
        $deal = self::toPlain($deal);
        $holds = [];
        foreach ((array) ($deal['holds'] ?? []) as $h) {
            $h = (array) $h;
            $committed = ($h['order_id'] ?? null) !== null;
            if ($committed || (empty($h['released']) && self::toTimestamp($h['expires_at'] ?? 0) > $now)) {
                $holds[] = $h;
            }
        }
        $found = false;
        foreach ($holds as $i => $h) {
            if (($h['owner'] ?? null) === $owner && ($h['order_id'] ?? null) === null) {
                $holds[$i]['qty'] = $qty;
                $found = true;
            }
        }
        $made = (array) ($deal['holds_made'] ?? []);
        if (!$found) {
            $holds[] = [
                'hold_id' => $holdId, 'owner' => $owner, 'qty' => $qty,
                'gia_live' => (int) ($deal['gia_live'] ?? 0),
                'created_at' => $now, 'expires_at' => $now + self::HOLD_SECONDS,
                'order_id' => null, 'pay_by' => null, 'released' => false,
            ];
            $made[] = $owner;
        }
        $deal['holds'] = $holds;
        $deal['holds_made'] = $made;
        return $deal;
    }

    /**
     * Có commit được không (bản thuần của bộ lọc trong commitHold).
     */
    public static function canCommit(array $deal, string $holdId, string $owner, int $qty, int $now): bool
    {
        if ($qty < 1) {
            return false;
        }
        foreach ((array) ($deal['holds'] ?? []) as $h) {
            $h = (array) $h;
            if (($h['hold_id'] ?? null) === $holdId && ($h['owner'] ?? null) === $owner
                && ($h['order_id'] ?? null) === null && empty($h['released'])
                && self::toTimestamp($h['expires_at'] ?? 0) > $now && (int) ($h['qty'] ?? 0) >= $qty) {
                return true;
            }
        }
        return false;
    }

    /**
     * Bản thuần của commitHold (chỉ cho test đơn vị).
     */
    public static function applyCommit(array $deal, string $holdId, string $owner, int $qty, int $orderId, ?int $payBy): array
    {
        foreach ((array) ($deal['holds'] ?? []) as $i => $h) {
            $h = (array) $h;
            if (($h['hold_id'] ?? null) === $holdId) {
                $h['order_id'] = $orderId;
                $h['pay_by'] = $payBy;
                $h['qty'] = $qty;
                $deal['holds'][$i] = $h;
            }
        }
        $deal['sold'] = (int) ($deal['sold'] ?? 0) + $qty;
        $soldBy = (array) ($deal['sold_by'] ?? []);
        $soldBy[$owner] = (int) ($soldBy[$owner] ?? 0) + $qty;
        $deal['sold_by'] = $soldBy;
        return $deal;
    }

    /**
     * Bản thuần của releaseForOrder cho một deal (chỉ cho test đơn vị).
     *
     * @return array{0:array,1:int} [deal mới, số suất trả]
     */
    public static function applyRelease(array $deal, int $orderId): array
    {
        $back = 0;
        $soldBy = (array) ($deal['sold_by'] ?? []);
        foreach ((array) ($deal['holds'] ?? []) as $i => $h) {
            $h = (array) $h;
            if (($h['order_id'] ?? null) === $orderId && empty($h['released'])) {
                $q = (int) ($h['qty'] ?? 0);
                $back += $q;
                $o = (string) ($h['owner'] ?? '');
                $soldBy[$o] = max(0, (int) ($soldBy[$o] ?? 0) - $q);
                $h['released'] = true;
                $deal['holds'][$i] = $h;
            }
        }
        $deal['sold'] = max(0, (int) ($deal['sold'] ?? 0) - $back);
        $deal['sold_by'] = $soldBy;
        return [$deal, $back];
    }

    /**
     * Bản thuần của unbindOrder cho một deal (chỉ cho test đơn vị).
     *
     * @return array{0:array,1:int} [deal mới, số suất gỡ]
     */
    public static function applyUnbind(array $deal, int $orderId): array
    {
        $back = 0;
        $soldBy = (array) ($deal['sold_by'] ?? []);
        foreach ((array) ($deal['holds'] ?? []) as $i => $h) {
            $h = (array) $h;
            if (($h['order_id'] ?? null) === $orderId && empty($h['released'])) {
                $q = (int) ($h['qty'] ?? 0);
                $back += $q;
                $o = (string) ($h['owner'] ?? '');
                $soldBy[$o] = max(0, (int) ($soldBy[$o] ?? 0) - $q);
                $h['order_id'] = null;
                $h['pay_by'] = null;
                $deal['holds'][$i] = $h;
            }
        }
        $deal['sold'] = max(0, (int) ($deal['sold'] ?? 0) - $back);
        $deal['sold_by'] = $soldBy;
        return [$deal, $back];
    }

    private static function validOwner(string $owner): bool
    {
        return $owner !== '' && strpos($owner, '.') === false && $owner[0] !== '$';
    }

    /**
     * @return array[] hold chưa gắn đơn, chưa trả, còn hạn
     */
    private static function activeHolds(array $deal, int $now): array
    {
        $out = [];
        foreach ((array) ($deal['holds'] ?? []) as $h) {
            $h = (array) $h;
            if (($h['order_id'] ?? null) === null && empty($h['released'])
                && self::toTimestamp($h['expires_at'] ?? 0) > $now) {
                $out[] = $h;
            }
        }
        return $out;
    }

    private static function ownerActiveHold(array $deal, string $owner, int $now): ?array
    {
        foreach (self::activeHolds($deal, $now) as $h) {
            if (($h['owner'] ?? null) === $owner) {
                return $h;
            }
        }
        return null;
    }

    private static function withDealRef(?array $hold, array $deal): ?array
    {
        if ($hold === null) {
            return null;
        }
        $hold['campaign_id'] = (string) ($deal['campaign_id'] ?? '');
        $hold['product_id'] = (string) ($deal['product_id'] ?? '');
        $hold['expires_at'] = self::toTimestamp($hold['expires_at'] ?? 0);
        return $hold;
    }

    private static function intOrNull($v): ?int
    {
        if (is_int($v)) {
            return $v;
        }
        if (is_float($v) && floor($v) === $v) {
            return (int) $v;
        }
        if (is_string($v) && preg_match('/^\s*-?\d+\s*$/', $v)) {
            return (int) trim($v);
        }
        return null;
    }

    private static function toTimestamp($v): int
    {
        if ($v instanceof MongoDB\BSON\UTCDateTime) {
            return intdiv((int) (string) $v, 1000);
        }
        return (int) $v;
    }

    private static function toPlain($v)
    {
        if ($v instanceof MongoDB\Model\BSONDocument || $v instanceof MongoDB\Model\BSONArray) {
            $v = $v->getArrayCopy();
        } elseif (is_object($v) && !($v instanceof MongoDB\BSON\UTCDateTime) && !($v instanceof MongoDB\BSON\ObjectId)) {
            $v = (array) $v;
        }
        if (is_array($v)) {
            foreach ($v as $k => $item) {
                $v[$k] = self::toPlain($item);
            }
        }
        return $v;
    }
}
