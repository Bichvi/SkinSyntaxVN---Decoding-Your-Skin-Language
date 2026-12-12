<?php

/**
 * Persistence boundary for live commerce sessions.
 *
 * Live sessions are intentionally data-driven. This model must not seed demo
 * rooms or manufacture replay URLs when the database is empty or unavailable.
 */
class PhienLive {
    private $db;
    private bool $chatIndexEnsured = false;

    // Background tabs throttle timers; allow a grace window for healthy publishers.
    public const STREAM_FRESH_SECONDS = 300;

    private const ALLOWED_STATUSES = [
        'scheduled', 'ready', 'live', 'interrupted', 'ended',
        'processing', 'replay_ready', 'recording_failed'
    ];

    public function __construct($db) {
        $this->db = $db;
    }

    private function idFilter($id): array {
        $value = trim((string)$id);
        $or = [
            ['ma_phong' => $value],
            ['ma_phong' => is_numeric($value) ? (int)$value : $value],
            ['id' => $value],
        ];
        if (class_exists('MongoDB\\BSON\\ObjectId') && preg_match('/^[a-f0-9]{24}$/i', $value)) {
            $or[] = ['_id' => new MongoDB\BSON\ObjectId($value)];
        }
        return ['$or' => $or];
    }

    private function nextNumericId(): int {
        try {
            $last = $this->db->phien_live->findOne([], ['sort' => ['ma_phong' => -1], 'projection' => ['ma_phong' => 1]]);
            return $last && is_numeric($last['ma_phong'] ?? null) ? ((int)$last['ma_phong'] + 1) : 1;
        } catch (Throwable $e) {
            return 1;
        }
    }

    public function getAllLives(): array {
        try {
            $cursor = $this->db->phien_live->find([], ['sort' => ['created_at' => -1, 'khung_gio_bat_dau' => -1]]);
            return array_map([$this, 'normalizeDoc'], iterator_to_array($cursor));
        } catch (Throwable $e) {
            // Fail closed with an empty state; never replace a DB failure with
            // fabricated rooms or video URLs.
            return [];
        }
    }

    public function getActiveLives(): array {
        return array_values(array_filter($this->getAllLives(), fn(array $live): bool => ($live['status'] ?? '') === 'live'));
    }

    /** Same homepage priority and ordering, without materializing the entire live history. */
    public function findHomepageLive(): ?array {
        return $this->selectHomepageLive([]);
    }

    /** Display-only projection; never fetch recording/AI payloads for a home banner. */
    public function findHomepageLiveForDisplay(): ?array {
        return $this->selectHomepageLive(array_fill_keys([
            'ma_phong','id','tieu_de','streamer','quyen_xem','trang_thai','stream_state','stream_last_seen',
            'recording_status','url_ban_ghi','khung_gio_bat_dau','khung_gio_ket_thuc','created_at',
            'tom_tat_phien_live','mo_ta','ma_san_pham_ghim','gia_uu_dai_live','danh_sach_deal','thumbnail',
        ],1));
    }

    private function selectHomepageLive(array $projection): ?array {
        try {
            $cursor = $this->db->phien_live->find(['quyen_xem' => ['$ne' => 'private']], [
                'sort' => ['created_at' => -1, 'khung_gio_bat_dau' => -1],
                'projection' => $projection,
            ]);
            $upcoming = null;
            foreach ($cursor as $doc) {
                $live = $this->normalizeDoc($doc);
                if (($live['quyen_xem'] ?? 'public') === 'private') continue;
                if (($live['status'] ?? '') === 'live') return $live;
                if ($upcoming === null && in_array($live['status'] ?? '', ['scheduled', 'ready'], true)) {
                    $upcoming = $live;
                }
            }
            return $upcoming;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function getUpcomingLives(): array {
        return array_values(array_filter($this->getAllLives(), fn(array $live): bool => in_array(($live['status'] ?? ''), ['scheduled', 'ready'], true)));
    }

    public function findById($id): ?array {
        try {
            $doc = $this->db->phien_live->findOne($this->idFilter($id));
            return $doc ? $this->normalizeDoc($doc) : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function findByEgressId(string $egressId): ?array {
        $egressId = trim($egressId);
        if ($egressId === '') return null;
        try {
            $doc = $this->db->phien_live->findOne(['egress_id' => $egressId]);
            return $doc ? $this->normalizeDoc($doc) : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function getLiveById($id): ?array {
        return $this->findById($id);
    }

    public function taoPhienLive(array $data) {
        $title = trim((string)($data['tieu_de'] ?? ''));
        $streamer = trim((string)($data['streamer'] ?? ''));
        if ($title === '') return false;
        if ($streamer === '') $streamer = 'SkinSyntax Host';

        try {
            $now = date('Y-m-d H:i:s');
            $status = $this->normalizeInputStatus((string)($data['trang_thai'] ?? 'scheduled'));
            // "Phát ngay" means open the Studio ready to publish after the
            // operator grants camera/microphone permission; it must not mark
            // the room LIVE before a real LiveKit video track exists.
            if (($data['hinh_thuc_phat'] ?? '') === 'now') {
                $status = 'ready';
                $data['khung_gio_bat_dau'] = $now;
            }
            if ($status === 'live') $status = 'ready';
            $nextId = $this->nextNumericId();
            $payload = [
                'ma_phong' => $nextId,
                'tieu_de' => mb_substr($title, 0, 180),
                'streamer' => mb_substr($streamer, 0, 120),
                'khung_gio_bat_dau' => trim((string)($data['khung_gio_bat_dau'] ?? '')),
                'khung_gio_ket_thuc' => trim((string)($data['khung_gio_ket_thuc'] ?? '')),
                'ma_san_pham_ghim' => trim((string)($data['ma_san_pham_ghim'] ?? '')),
                'gia_uu_dai_live' => max(0, (float)($data['gia_uu_dai_live'] ?? 0)),
                'so_luong_kho_deal' => max(0, (int)($data['so_luong_kho_deal'] ?? 0)),
                'danh_sach_deal' => is_array($data['danh_sach_deal'] ?? null) ? $data['danh_sach_deal'] : [],
                'bat_ai_cohost' => !empty($data['bat_ai_cohost']),
                'server_livekit_url' => trim((string)($data['server_livekit_url'] ?? (defined('LIVEKIT_URL') ? LIVEKIT_URL : ''))),
                'trang_thai' => $status,
                'stream_state' => 'offline',
                'stream_last_seen' => null,
                'stream_source' => trim((string)($data['stream_source'] ?? 'camera')),
                'thumbnail' => trim((string)($data['thumbnail'] ?? $data['hinh_anh'] ?? '')),
                'tom_tat_phien_live' => trim((string)($data['tom_tat_phien_live'] ?? $data['mo_ta'] ?? '')),
                'publisher_staff_id' => trim((string)($data['publisher_staff_id'] ?? '')),
                'quyen_xem' => ($data['quyen_xem'] ?? '') === 'private' ? 'private' : 'public',
                'live_staff' => (array)($data['live_staff'] ?? []),
                'cho_phep_guest_chat' => !isset($data['cho_phep_guest_chat']) || !empty($data['cho_phep_guest_chat']),
                'cho_phep_tha_tim' => !isset($data['cho_phep_tha_tim']) || !empty($data['cho_phep_tha_tim']),
                'cho_phep_voucher' => !isset($data['cho_phep_voucher']) || !empty($data['cho_phep_voucher']),
                'tu_dong_recording' => !empty($data['tu_dong_recording']),
                'active_voucher' => null,
                'recording_status' => 'not_started',
                'url_ban_ghi' => '',
                'recording_mime' => '',
                'recording_size' => 0,
                'recording_error' => '',
                'recording_file_path' => '',
                'recording_storage' => '',
                'recording_duration' => 0,
                'recording_started_at' => 0,
                'recording_ended_at' => 0,
                'recording_etag' => '',
                'luot_xem' => 0,
                'reaction_count' => 0,
                'created_at' => $now,
                'updated_at' => $now
            ];
            $res = $this->db->phien_live->insertOne($payload);
            return $res->getInsertedCount() > 0 ? (string)$nextId : false;
        } catch (Throwable $e) {
            error_log('[SkinSyntax Live] session_create_failed exception=' . get_class($e) . ' code=' . (int)$e->getCode());
            return false;
        }
    }

    public function capNhatPhienLive($id, array $data): bool {
        $allowed = [
            'tieu_de', 'streamer', 'khung_gio_bat_dau', 'khung_gio_ket_thuc',
            'ma_san_pham_ghim', 'gia_uu_dai_live', 'so_luong_kho_deal',
            'bat_ai_cohost', 'server_livekit_url', 'url_ban_ghi',
            'tom_tat_phien_live', 'trang_thai', 'recording_status',
            'recording_mime', 'recording_size', 'recording_error', 'recording_file_path', 'recording_storage',
            'recording_duration', 'recording_started_at', 'recording_ended_at', 'recording_etag',
            'publisher_staff_id', 'publisher_avatar_key', 'publisher_avatar_version', 'live_staff', 'syna_revision',
            'thumbnail', 'stream_source', 'cho_phep_guest_chat', 'cho_phep_tha_tim', 'cho_phep_voucher', 'tu_dong_recording',
            'active_voucher', 'egress_id',
            'deal_bat_dau', 'deal_ket_thuc', 'pin_duration_minutes', 'pin_waiting_for_live'
        ];
        $set = [];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $data)) continue;
            if ($key === 'trang_thai') $set[$key] = $this->normalizeInputStatus((string)$data[$key]);
            elseif ($key === 'gia_uu_dai_live') $set[$key] = max(0, (float)$data[$key]);
            elseif (in_array($key, ['so_luong_kho_deal', 'recording_size', 'recording_duration', 'recording_started_at', 'recording_ended_at', 'pin_duration_minutes'], true)) $set[$key] = max(0, (int)$data[$key]);
            elseif (in_array($key, ['bat_ai_cohost', 'cho_phep_guest_chat', 'cho_phep_tha_tim', 'cho_phep_voucher', 'tu_dong_recording', 'pin_waiting_for_live'], true)) $set[$key] = !empty($data[$key]);
            elseif (in_array($key, ['active_voucher', 'live_staff'], true)) $set[$key] = $data[$key];
            else $set[$key] = is_string($data[$key]) ? trim($data[$key]) : $data[$key];
        }
        if (!$set) return false;
        $set['updated_at'] = date('Y-m-d H:i:s');
        try {
            $res = $this->db->phien_live->updateOne($this->idFilter($id), ['$set' => $set]);
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function setActiveVoucher($id, array $voucherData): bool {
        try {
            $res = $this->db->phien_live->updateOne($this->idFilter($id), [
                '$set' => [
                    'active_voucher' => $voucherData,
                    'updated_at' => date('Y-m-d H:i:s')
                ]
            ]);
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function clearActiveVoucher($id): bool {
        try {
            $res = $this->db->phien_live->updateOne($this->idFilter($id), [
                '$set' => [
                    'active_voucher' => null,
                    'updated_at' => date('Y-m-d H:i:s')
                ]
            ]);
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function xoaPhienLive($id): bool {
        try {
            $res = $this->db->phien_live->deleteOne($this->idFilter($id));
            return $res->getDeletedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function doiTrangThai($id, string $status): bool {
        $status = $this->normalizeInputStatus($status);
        if (!in_array($status, self::ALLOWED_STATUSES, true)) return false;
        $set = ['trang_thai' => $status, 'updated_at' => date('Y-m-d H:i:s')];
        if ($status === 'ended') {
            $set['stream_state'] = 'offline';
            $set['stream_last_seen'] = null;
            $set['recording_status'] = 'processing';
        }
        try {
            $res = $this->db->phien_live->updateOne($this->idFilter($id), ['$set' => $set]);
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function updateStreamState($id, string $state, string $source = ''): bool {
        $state = strtolower(trim($state));
        if (!in_array($state, ['offline', 'live', 'interrupted', 'ended'], true)) return false;
        $set = ['stream_state' => $state, 'stream_last_seen' => $state === 'live' ? time() : null, 'updated_at' => date('Y-m-d H:i:s')];
        if ($state === 'live') {
            $set['trang_thai'] = 'live';
            $set['stream_source'] = $source;
        } elseif ($state === 'interrupted') {
            $set['trang_thai'] = 'interrupted';
        } elseif ($state === 'ended') {
            $set['trang_thai'] = 'ended';
        } else {
            $set['trang_thai'] = 'ready';
        }
        try {
            $filter = $this->idFilter($id) + ['trang_thai' => ['$nin' => ['ended', 'ketthuc', 'cancelled', 'replay_ready', 'recording_failed']]];
            $res = $this->db->phien_live->updateOne($filter, ['$set' => $set]);
            if ($state === 'live' && $res->getMatchedCount() > 0) {
                $pending = $this->db->phien_live->findOne($filter + ['pin_waiting_for_live' => true]);
                if ($pending) {
                    $minutes = (int)$pending['pin_duration_minutes'];
                    $this->db->phien_live->updateOne($this->idFilter($id) + [
                        'trang_thai' => 'live',
                        'pin_waiting_for_live' => true, 'pin_duration_minutes' => $minutes,
                        'ma_san_pham_ghim' => $pending['ma_san_pham_ghim'],
                    ], ['$set' => [
                        'pin_waiting_for_live' => false,
                        'deal_bat_dau' => $set['updated_at'],
                        'deal_ket_thuc' => $minutes > 0 ? date('Y-m-d H:i:s', $set['stream_last_seen'] + $minutes * 60) : '',
                    ]]);
                }
            }
            if ($state === 'ended' && $res->getMatchedCount() > 0) {
                $this->db->phien_live->updateOne($this->idFilter($id) + [
                    'recording_status' => ['$nin' => ['recording_failed', 'replay_ready']],
                ], ['$set' => ['recording_status' => 'processing']]);
            }
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function touchStream($id): bool {
        try {
            $filter = ['$and' => [
                $this->idFilter($id),
                ['trang_thai' => ['$in' => ['live', 'danglive']]],
            ]];
            $res = $this->db->phien_live->updateOne($filter, ['$set' => [
                'stream_state' => 'live', 'stream_last_seen' => time(), 'trang_thai' => 'live', 'updated_at' => date('Y-m-d H:i:s')
            ]]);
            return $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function tangLuotXem($id): bool {
        try {
            $res = $this->db->phien_live->updateOne($this->idFilter($id), ['$inc' => ['luot_xem' => 1], '$set' => ['updated_at' => date('Y-m-d H:i:s')]]);
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function ghimSanPham($id, string $productId, ?float $livePrice = null, int $durationMinutes = 15, int $dealStock = 0): bool {
        $productId = trim($productId);
        if ($productId === '' || $dealStock < 1) return false;
        try {
            $now = date('Y-m-d H:i:s');
            $room = $this->findById($id);
            if (!$room || in_array($room['status'], ['ended', 'replay_ready', 'recording_failed'], true)) return false;
            $waiting = in_array($room['status'], ['ready', 'scheduled'], true);
            $durationMinutes = max(0, $durationMinutes);
            $set = [
                'ma_san_pham_ghim' => $productId,
                'pin_waiting_for_live' => $waiting,
                'deal_bat_dau' => $waiting ? '' : $now,
                'deal_ket_thuc' => !$waiting && $durationMinutes > 0 ? date('Y-m-d H:i:s', time() + $durationMinutes * 60) : '',
                'pin_duration_minutes' => $durationMinutes,
                'so_luong_kho_deal' => $dealStock,
                'updated_at' => $now
            ];
            if ($livePrice !== null && $livePrice > 0) $set['gia_uu_dai_live'] = $livePrice;
            $filter = $this->idFilter($id) + ['trang_thai' => $room['trang_thai'] ?? null];
            $res = $this->db->phien_live->updateOne($filter, ['$set' => $set]);
            if ($waiting && !$res->getMatchedCount()) {
                $set['pin_waiting_for_live'] = false;
                $set['deal_bat_dau'] = $now;
                $set['deal_ket_thuc'] = $durationMinutes > 0 ? date('Y-m-d H:i:s', time() + $durationMinutes * 60) : '';
                $res = $this->db->phien_live->updateOne($this->idFilter($id) + ['trang_thai' => 'live'], ['$set' => $set]);
            }
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function themDealSanPham($id, array $dealData): bool {
        $productId = trim((string)($dealData['ma_san_pham'] ?? ''));
        if ($productId === '') return false;
        $deal = [
            'deal_id' => 'deal_' . bin2hex(random_bytes(8)),
            'ma_san_pham' => $productId,
            'gia_uu_dai_live' => max(0, (float)($dealData['gia_uu_dai_live'] ?? 0)),
            'so_luong_kho_deal' => max(0, (int)($dealData['so_luong_kho_deal'] ?? 0)),
            'khung_gio_bat_dau' => trim((string)($dealData['khung_gio_bat_dau'] ?? '')),
            'khung_gio_ket_thuc' => trim((string)($dealData['khung_gio_ket_thuc'] ?? '')),
            'starts_at' => max(0, (int)($dealData['starts_at'] ?? 0)),
            'ends_at' => max(0, (int)($dealData['ends_at'] ?? 0)),
            'trang_thai' => trim((string)($dealData['trang_thai'] ?? 'scheduled')),
        ];
        if ($deal['so_luong_kho_deal'] < 1) return false;
        try {
            $res = $this->db->phien_live->updateOne($this->idFilter($id), ['$push' => ['danh_sach_deal' => $deal], '$set' => ['updated_at' => date('Y-m-d H:i:s')]]);
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function xoaDealSanPham($id, string $dealId): bool {
        if ($dealId === '') return false;
        try {
            $live = $this->findById($id);
            $dealIds = array_column(array_filter((array)($live['danh_sach_deal'] ?? []), 'is_array'), 'deal_id');
            if (!$live || !in_array($dealId, array_map('strval', $dealIds), true)) return false;
            $res = $this->db->phien_live->updateOne($this->idFilter($id), ['$pull' => ['danh_sach_deal' => ['deal_id' => $dealId]], '$set' => ['updated_at' => date('Y-m-d H:i:s')]]);
            return $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function reserveRecordingStart($id): bool {
        try {
            $result = $this->db->phien_live->updateOne($this->idFilter($id) + [
                'trang_thai' => 'live',
                'egress_id' => ['$in' => [null, '']],
                'recording_status' => ['$in' => [null, '', 'not_started']],
                'recording_start_requested_at' => null,
            ], ['$set' => ['recording_start_requested_at' => time()]]);
            return $result->getModifiedCount() === 1;
        } catch (Throwable $error) {
            return false;
        }
    }

    public function reserveBrowserRecording(string $id, string $owner, string $key, bool $afterQuotaRejection, string $target): bool {
        $filter = $this->idFilter($id) + [
            'trang_thai' => 'live',
            'egress_id' => ['$in' => [null, '']],
            'recording_status' => 'not_started',
            'browser_recording_owner' => null,
            'recording_start_requested_at' => $afterQuotaRejection ? ['$gt' => 0] : null,
        ];
        try {
            return $this->db->phien_live->updateOne($filter, ['$set' => [
                'browser_recording_owner' => $owner,
                'recording_start_requested_at' => time(),
                'recording_file_path' => $key,
                'recording_storage' => 'r2_browser',
                'recording_storage_target' => $target,
                'recording_status' => 'recording',
                'recording_started_at' => time(),
            ]])->getModifiedCount() === 1;
        } catch (Throwable $error) {
            return false;
        }
    }

    public function prepareBrowserUpload(string $id, string $owner, int $size): bool {
        try {
            return $this->db->phien_live->updateOne($this->idFilter($id) + [
                'trang_thai' => 'ended',
                'recording_storage' => 'r2_browser',
                'browser_recording_owner' => $owner,
                'recording_status' => 'processing',
                'browser_upload_size' => ['$in' => [null, $size]],
            ], ['$set' => ['browser_upload_size' => $size]])->getMatchedCount() === 1;
        } catch (Throwable $error) {
            return false;
        }
    }

    public function markRecordingStarted($id, string $egressId, string $filePath, string $storage = 'r2', string $target = ''): bool {
        $egressId = trim($egressId);
        $filePath = trim($filePath);
        if ($egressId === '' || $filePath === '') return false;
        try {
            $res = $this->db->phien_live->updateOne($this->idFilter($id) + [
                'recording_status' => ['$ne' => 'replay_ready'],
                'egress_id' => ['$in' => [null, '', $egressId]],
            ], ['$set' => [
                'egress_id' => $egressId,
                'recording_status' => 'recording',
                'recording_file_path' => $filePath,
                'recording_storage' => trim($storage),
                'recording_storage_target' => $target,
                'recording_started_at' => time(),
                'recording_ended_at' => 0,
                'recording_duration' => 0,
                'recording_size' => 0,
                'recording_mime' => '',
                'recording_etag' => '',
                'recording_error' => '',
                'url_ban_ghi' => '',
                'updated_at' => date('Y-m-d H:i:s')
            ]]);
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function saveRecording($id, string $url, string $mime, int $size, array $metadata = []): bool {
        if (($metadata['verified'] ?? false) !== true) return false;
        try {
            $filter = $this->idFilter($id) + ['recording_status' => ['$ne' => 'replay_ready']];
            $set = [
                'url_ban_ghi' => trim($url), 'recording_status' => 'replay_ready', 'recording_mime' => trim($mime),
                'recording_size' => max(0, $size), 'recording_error' => '', 'trang_thai' => 'replay_ready',
                'stream_state' => 'offline', 'updated_at' => date('Y-m-d H:i:s')
            ];
            foreach (['egress_id', 'recording_file_path', 'recording_storage', 'recording_etag'] as $key) {
                if (array_key_exists($key, $metadata)) $set[$key] = is_string($metadata[$key]) ? trim($metadata[$key]) : $metadata[$key];
            }
            foreach (['recording_duration', 'recording_started_at', 'recording_ended_at'] as $key) {
                if (array_key_exists($key, $metadata)) $set[$key] = max(0, (int)$metadata[$key]);
            }
            $res = $this->db->phien_live->updateOne($filter, ['$set' => $set]);
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function setRecordingError($id, string $message): bool {
        try {
            $res = $this->db->phien_live->updateOne($this->idFilter($id), ['$set' => [
                'recording_error' => mb_substr(trim($message), 0, 500),
                'updated_at' => date('Y-m-d H:i:s')
            ]]);
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function failRecording($id, string $message): bool {
        try {
            $res = $this->db->phien_live->updateOne($this->idFilter($id) + ['recording_status' => ['$ne' => 'replay_ready']], ['$set' => [
                'recording_status' => 'recording_failed', 'recording_error' => mb_substr(trim($message), 0, 500),
                'updated_at' => date('Y-m-d H:i:s')
            ]]);
            return $res->getModifiedCount() > 0 || $res->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function saveChat(array $message): ?array {
        try {
            $message['created_at'] = date(DATE_ATOM);
            $message['timestamp_ms'] = (int)round(microtime(true) * 1000);
            $id = $message['_id'];
            unset($message['_id']);
            $this->db->phien_live_chats->updateOne(['_id' => $id], ['$setOnInsert' => $message], ['upsert' => true]);
            return $this->getChat($message['room_id'], $id);
        } catch (Throwable $e) {
            return null;
        }
    }

    // Compatibility for callers that do not need the threaded/idempotent saveChat contract.
    public function luuTinNhanChat(string $roomId, string $senderName, string $message, bool $isAi = false, bool $isOrder = false, string $senderType = 'customer', string $senderId = '', string $clientMessageId = '', bool $isQuestion = false, string $replyToClientMessageId = '', string $replyToMessage = '', string $replyToSenderName = ''): bool {
        try {
            $this->db->phien_live_chats->insertOne([
                'room_id' => $roomId, 'sender_id' => trim($senderId),
                'sender_type' => trim($senderType) ?: ($isAi ? 'ai' : 'customer'),
                'sender_name' => mb_substr(trim($senderName), 0, 80), 'message' => mb_substr(trim($message), 0, 1000),
                'is_ai' => $isAi, 'is_order' => $isOrder, 'is_question' => $isQuestion,
                'client_message_id' => trim($clientMessageId),
                'reply_to_client_message_id' => trim($replyToClientMessageId),
                'reply_to_message' => mb_substr(trim($replyToMessage), 0, 1000),
                'reply_to_sender_name' => mb_substr(trim($replyToSenderName), 0, 80),
                'created_at' => date(DATE_ATOM),
                'timestamp_ms' => (int)round(microtime(true) * 1000),
            ]);
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function addStudioVideo(string $room, array $video): bool {
        $result = $this->db->phien_live->updateOne($this->idFilter($room), ['$push' => ['studio_videos' => $video]]);
        return $result->getModifiedCount() > 0;
    }

    private function chatFilter(string $room, string $id): array {
        if (preg_match('/^[a-f0-9]{24}$/iD', $id)) $id = new MongoDB\BSON\ObjectId($id);
        return ['room_id' => $room, '_id' => $id, 'hidden' => ['$ne' => true]];
    }

    public function getChat(string $room, string $id): ?array {
        $data = $this->db->phien_live_chats->findOne($this->chatFilter($room, $id));
        return $data ? (array)$data : null;
    }

    public function claimSyna(string $room, string $id, string $owner, bool $rescue = false): ?array {
        $now = time();
        $filter = $this->chatFilter($room, $id) + ['ai_pending' => true, 'answered' => ['$ne' => true]];
        if ($rescue) {
            $filter['timestamp_ms'] = ['$gte' => ($now - 120) * 1000, '$lte' => ($now - 6) * 1000];
        } else {
            $filter['ai_owner'] = $owner;
            $filter['timestamp_ms'] = ['$gte' => ($now - 60) * 1000];
        }
        $data = $this->db->phien_live_chats->findOneAndUpdate($filter, [
            '$unset' => ['ai_pending' => ''],
            '$set' => ['ai_state' => 'answering', 'ai_claimed_at' => (int)round(microtime(true) * 1000)],
        ]);
        return $data ? (array)$data : null;
    }

    /** Streamer turned Syna off: questions still waiting for a claim fail at once (answering ones are handled by the 'disabled' path). */
    public function failPendingSyna($room): int {
        try {
            return (int)$this->db->phien_live_chats->updateMany(
                ['room_id' => (string)$room, 'ai_pending' => true],
                ['$unset' => ['ai_pending' => ''], '$set' => ['ai_state' => 'failed']]
            )->getModifiedCount();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /** Fail one message that is still waiting for a claim; false when it was already claimed, answered or missing. */
    public function failPendingSynaOne(string $room, string $id): bool {
        try {
            return $this->db->phien_live_chats->updateOne(
                $this->chatFilter($room, $id) + ['ai_pending' => true],
                ['$unset' => ['ai_pending' => ''], '$set' => ['ai_state' => 'failed']]
            )->getModifiedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function setAiState(string $room, string $id, string $state): bool {
        try {
            return $this->db->phien_live_chats->updateOne($this->chatFilter($room, $id), ['$set' => ['ai_state' => $state]])->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function markAnswered(string $room, string $id, bool $bySyna = false): bool {
        try {
            $set = ['answered' => true] + ($bySyna ? ['ai_state' => 'answered'] : []);
            return $this->db->phien_live_chats->updateOne($this->chatFilter($room, $id), ['$set' => $set])->getMatchedCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public function moderateChat(string $room, string $id, string $action): bool {
        $filter = $this->chatFilter($room, $id);
        if ($action === 'mute') {
            $message = $this->db->phien_live_chats->findOne($filter);
            if (!$message || !empty($message['is_ai']) || empty($message['sender_id'])) return false;
            $this->db->phien_live_chat_mutes->updateOne(
                ['_id' => hash('sha256', $room . ':' . $message['sender_id'])],
                ['$set' => ['expires_at' => time() + 300]], ['upsert' => true]
            );
            return true;
        }
        $field = $action === 'hide' ? 'hidden' : 'is_pinned';
        return $this->db->phien_live_chats->updateOne($filter, ['$set' => [$field => $action !== 'unpin']])->getMatchedCount() > 0;
    }

    public function isChatMuted(string $room, string $sender): bool {
        return (bool)$this->db->phien_live_chat_mutes->findOne([
            '_id' => hash('sha256', $room . ':' . $sender), 'expires_at' => ['$gt' => time()],
        ]);
    }

    public function findChatMessage(string $roomId, string $clientMessageId, string $senderId, bool $isAi): ?array {
        if ($roomId === '' || trim($clientMessageId) === '' || trim($senderId) === '') return null;
        try {
            $item = $this->db->phien_live_chats->findOne([
                'room_id' => $roomId,
                'client_message_id' => trim($clientMessageId),
                'sender_id' => trim($senderId),
                'is_ai' => $isAi ? true : ['$ne' => true],
                'hidden' => ['$ne' => true],
            ], ['sort' => ['timestamp_ms' => -1]]);
            return $item ? (array)$item : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function getLichSuChat(string $roomId, int $limit = 100, string $mode = 'all', int $afterMs = 0): array {
        try {
            $filter = ['room_id' => (string)$roomId, 'hidden' => ['$ne' => true]];
            if ($mode === 'featured') $filter['$or'] = [['is_pinned' => true], ['is_order' => true]];
            if ($mode === 'qa') $filter['is_question'] = true;
            $limit = min(200, max(1, $limit));
            if ($afterMs > 0) {
                $filter['timestamp_ms'] = ['$gt' => $afterMs];
                $sortDir = 1;
            } else {
                $sortDir = -1;
            }
            $cursor = $this->db->phien_live_chats->find($filter, ['sort' => ['timestamp_ms' => $sortDir, '_id' => $sortDir], 'limit' => $limit]);
            $items = [];
            foreach ($cursor as $item) $items[] = $item;
            if ($sortDir === -1) $items = array_reverse($items);
            if ($mode === 'qa' && $items) {
                $questionIds = [];
                $seen = [];
                foreach ($items as $item) {
                    $qid = isset($item['_id']) ? (string)$item['_id'] : '';
                    if ($qid !== '') { $questionIds[] = $qid; $seen[$qid] = true; }
                }
                $replies = $this->db->phien_live_chats->find(
                    ['room_id' => (string)$roomId, 'reply_to' => ['$in' => $questionIds], 'hidden' => ['$ne' => true]],
                    ['sort' => ['timestamp_ms' => 1, '_id' => 1], 'limit' => 200]
                );
                foreach ($replies as $reply) {
                    $rid = isset($reply['_id']) ? (string)$reply['_id'] : '';
                    if ($rid === '' || isset($seen[$rid])) continue;
                    $seen[$rid] = true;
                    $items[] = $reply;
                }
                usort($items, static fn($x, $y) => ((int)($x['timestamp_ms'] ?? 0)) <=> ((int)($y['timestamp_ms'] ?? 0)));
            }
            $results = [];
            foreach ($items as $item) {
                $results[] = [
                    'id' => isset($item['_id']) ? (string)$item['_id'] : '', 'client_message_id' => (string)($item['client_message_id'] ?? ''),
                    'sender_id' => (string)($item['sender_id'] ?? ''),
                    'sender_type' => (string)($item['sender_type'] ?? (!empty($item['is_ai']) ? 'ai' : 'customer')),
                    'sender_name' => (string)($item['sender_name'] ?? 'Khách hàng'), 'message' => (string)($item['message'] ?? ''),
                    'sender_avatar' => (string)($item['sender_avatar'] ?? ''),
                    'reply_to_client_message_id' => (string)($item['reply_to_client_message_id'] ?? ''),
                    'reply_to_message' => (string)($item['reply_to_message'] ?? ''),
                    'reply_to_sender_name' => (string)($item['reply_to_sender_name'] ?? ''),
                    'is_ai' => !empty($item['is_ai']), 'is_order' => !empty($item['is_order']), 'is_question' => !empty($item['is_question']),
                    'is_pinned' => !empty($item['is_pinned']), 'created_at' => (string)($item['created_at'] ?? ''),
                    'reply_to' => (string)($item['reply_to'] ?? ''),
                    'ai_state' => (string)($item['ai_state'] ?? ''), 'answered' => !empty($item['answered']),
                    'chatbot_handoff' => isset($item['chatbot_handoff']) ? (array)$item['chatbot_handoff'] : null,
                    'buy_offer' => isset($item['buy_offer']) ? (array)$item['buy_offer'] : null,
                    'ts' => (int)($item['timestamp_ms'] ?? 0)
                ];
            }
            return $results;
        } catch (Throwable $e) {
            return [];
        }
    }

    public function recordReaction(string $roomId, string $identity): int {
        try {
            $now = time();
            $this->db->phien_live_reactions->insertOne(['room_id' => $roomId, 'identity' => $identity, 'created_at' => $now]);
            $this->db->phien_live->updateOne($this->idFilter($roomId), ['$inc' => ['reaction_count' => 1]]);
            return (int)$this->db->phien_live_reactions->countDocuments(['room_id' => $roomId, 'created_at' => ['$gte' => $now - 3600]]);
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function normalizeInputStatus(string $status): string {
        $status = strtolower(trim($status));
        return match ($status) {
            'chuamoi', 'upcoming' => 'scheduled',
            'danglive' => 'ready',
            'ketthuc', 'cancelled' => 'ended',
            'tamdung', 'paused' => 'interrupted',
            default => in_array($status, self::ALLOWED_STATUSES, true) ? $status : 'scheduled'
        };
    }

    private function resolveStatus(array $arr): string {
        $raw = strtolower(trim((string)($arr['trang_thai'] ?? 'scheduled')));
        $streamState = strtolower(trim((string)($arr['stream_state'] ?? '')));
        $lastSeen = (int)($arr['stream_last_seen'] ?? 0);
        $recording = strtolower(trim((string)($arr['recording_status'] ?? '')));
        if (in_array($raw, ['danglive', 'live'], true)) return $streamState === 'live' && $lastSeen >= (time() - self::STREAM_FRESH_SECONDS) ? 'live' : 'ready';
        if (in_array($raw, ['chuamoi', 'upcoming'], true)) return 'scheduled';
        if (in_array($raw, ['ketthuc', 'cancelled', 'ended'], true)) {
            return match ($recording) {
                'replay_ready' => 'replay_ready',
                'recording_failed' => 'recording_failed',
                default => 'ended',
            };
        }
        if (in_array($raw, self::ALLOWED_STATUSES, true)) return $raw === 'live' && !($streamState === 'live' && $lastSeen >= (time() - self::STREAM_FRESH_SECONDS)) ? 'ready' : $raw;
        return 'scheduled';
    }

    private function normalizeDoc($doc): array {
        $arr = (array)$doc;
        $arr['id'] = (string)($arr['ma_phong'] ?? $arr['id'] ?? '');
        $arr['tieu_de'] = (string)($arr['tieu_de'] ?? '');
        $arr['streamer'] = (string)($arr['streamer'] ?? '');
        $arr['khung_gio_bat_dau'] = (string)($arr['khung_gio_bat_dau'] ?? '');
        $arr['khung_gio_ket_thuc'] = (string)($arr['khung_gio_ket_thuc'] ?? '');
        $arr['ma_san_pham_ghim'] = (string)($arr['ma_san_pham_ghim'] ?? '');
        $arr['gia_uu_dai_live'] = (float)($arr['gia_uu_dai_live'] ?? 0);
        // The Mongo driver returns nested arrays as BSONArray (Traversable), not PHP arrays.
        $deals = $arr['danh_sach_deal'] ?? null;
        if ($deals instanceof Traversable) $deals = iterator_to_array($deals, false);
        $arr['danh_sach_deal'] = is_array($deals) ? array_values((array)json_decode(json_encode($deals), true)) : [];
        $arr['bat_ai_cohost'] = !empty($arr['bat_ai_cohost']);
        $arr['server_livekit_url'] = (string)($arr['server_livekit_url'] ?? (defined('LIVEKIT_URL') ? LIVEKIT_URL : ''));
        $arr['url_ban_ghi'] = (string)($arr['url_ban_ghi'] ?? '');
        // Older development records used Google's public sample videos. They
        // are not SkinSyntax recordings and must never be presented as replay.
        if (str_contains($arr['url_ban_ghi'], 'commondatastorage.googleapis.com/gtv-videos-bucket/sample/')) {
            $arr['url_ban_ghi'] = '';
            $arr['recording_status'] = 'recording_failed';
        }
        $arr['stream_state'] = (string)($arr['stream_state'] ?? 'offline');
        $arr['stream_last_seen'] = (int)($arr['stream_last_seen'] ?? 0);
        $arr['stream_source'] = (string)($arr['stream_source'] ?? 'camera');
        $arr['thumbnail'] = (string)($arr['thumbnail'] ?? '');
        $arr['tom_tat_phien_live'] = (string)($arr['tom_tat_phien_live'] ?? $arr['mo_ta'] ?? '');
        $arr['cho_phep_guest_chat'] = !isset($arr['cho_phep_guest_chat']) || !empty($arr['cho_phep_guest_chat']);
        $arr['cho_phep_tha_tim'] = !isset($arr['cho_phep_tha_tim']) || !empty($arr['cho_phep_tha_tim']);
        $arr['cho_phep_voucher'] = !isset($arr['cho_phep_voucher']) || !empty($arr['cho_phep_voucher']);
        $arr['tu_dong_recording'] = !empty($arr['tu_dong_recording']);
        $activeVoucher = $arr['active_voucher'] ?? null;
        if ($activeVoucher instanceof Traversable) $activeVoucher = iterator_to_array($activeVoucher);
        $arr['active_voucher'] = is_array($activeVoucher) ? $activeVoucher : null;
        $arr['egress_id'] = (string)($arr['egress_id'] ?? '');
        $arr['recording_file_path'] = (string)($arr['recording_file_path'] ?? '');
        $arr['recording_storage'] = (string)($arr['recording_storage'] ?? '');
        $arr['recording_duration'] = (int)($arr['recording_duration'] ?? 0);
        $arr['recording_started_at'] = (int)($arr['recording_started_at'] ?? 0);
        $arr['recording_ended_at'] = (int)($arr['recording_ended_at'] ?? 0);
        $arr['recording_etag'] = (string)($arr['recording_etag'] ?? '');
        // A legacy URL is only metadata. It must not promote a session to
        // replay_ready until the controller has verified the actual object.
        $arr['recording_status'] = (string)($arr['recording_status'] ?? 'not_started');
        $arr['recording_error'] = (string)($arr['recording_error'] ?? '');
        $arr['luot_xem'] = (int)($arr['luot_xem'] ?? 0);
        $arr['reaction_count'] = (int)($arr['reaction_count'] ?? 0);
        $arr['status'] = $this->resolveStatus($arr);
        return $arr;
    }
}
