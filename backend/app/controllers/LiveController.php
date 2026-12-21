<?php
require_once __DIR__ . '/../services/LiveOffer.php';
require_once __DIR__ . '/../services/LiveDiscovery.php';

require_once __DIR__ . '/../services/ProductEventTracker.php';
require_once __DIR__ . '/../services/AiIdolReplaySessions.php';
require_once __DIR__ . '/../services/LiveSyna.php';
require_once __DIR__ . '/../services/LiveSynaResponder.php';
require_once __DIR__ . '/../services/LiveSynaAiClient.php';
require_once __DIR__ . '/../services/LiveText.php';
require_once __DIR__ . '/../services/LiveBuyIntent.php';
require_once __DIR__ . '/../services/ChatOrderOtp.php';
require_once __DIR__ . '/../services/Mailer.php';
require_once __DIR__ . '/../services/RateLimiter.php';
require_once __DIR__ . '/../models/PhienLive.php';
require_once __DIR__ . '/../services/CacheService.php';
require_once __DIR__ . '/../models/MascotDeal.php';
require_once __DIR__ . '/../services/MascotLiveClock.php';
require_once __DIR__ . '/../services/LiveKitEgressService.php';

class LiveController {
    private const VIEWER_ACTIVE_SECONDS = 45;

    private $pdo;
    /** @var array{deal?:object,campaign?:callable,product?:callable,now?:callable} Ghi đè phụ thuộc mascot (dùng cho test). */
    private array $mascotDeps = [];

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    /** Tiêm phụ thuộc cho API deal mascot: deal (MascotDeal), campaign(id): ?array, product(id): ?array{price,stock}, now(): int. */
    public function setMascotLiveDeps(array $deps): void {
        $this->mascotDeps = $deps;
    }

    private function recordingPlaybackSecret(): string {
        return LiveKitConfig::env('LIVE_RECORDING_PLAYBACK_SECRET') ?: LiveKitConfig::env('LIVEKIT_API_SECRET');
    }

    private function recordingPlaybackUrl(string $liveId): string {
        $expires = time() + 3600;
        $signature = hash_hmac('sha256', $liveId . '|' . $expires, $this->recordingPlaybackSecret());
        return rtrim((string)BASE_URL, '/') . '/index.php?r=api_live_recording&id=' . rawurlencode($liveId)
            . '&exp=' . $expires . '&sig=' . rawurlencode($signature);
    }

    private function validRecordingPlaybackSignature(string $liveId): bool {
        $expires = (int)($_GET['exp'] ?? 0);
        $signature = trim((string)($_GET['sig'] ?? ''));
        $secret = $this->recordingPlaybackSecret();
        if ($liveId === '' || $expires < time() || $signature === '' || $secret === '') return false;
        return hash_equals(hash_hmac('sha256', $liveId . '|' . $expires, $secret), $signature);
    }

    private function localRecordingPath(array $live): ?string {
        $relative = trim((string)($live['recording_file_path'] ?? ''));
        if ($relative === '') {
            $raw = trim((string)($live['url_ban_ghi'] ?? ''));
            $path = parse_url($raw, PHP_URL_PATH);
            if (is_string($path) && preg_match('~^/uploads/live_recordings/([A-Za-z0-9_-]+\.(?:webm|mp4|ogv))$~i', $path, $m)) {
                $relative = 'uploads/live_recordings/' . $m[1];
            }
        }
        if (!preg_match('~^uploads/live_recordings/([A-Za-z0-9_-]+\.(?:webm|mp4|ogv))$~i', str_replace('\\', '/', $relative), $m)) return null;
        $root = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\');
        if ($root === '') return null;
        $path = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'live_recordings' . DIRECTORY_SEPARATOR . $m[1];
        $realRoot = realpath($root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'live_recordings');
        $realPath = is_file($path) ? realpath($path) : false;
        if ($realRoot === false || $realPath === false || !str_starts_with(strtolower($realPath), strtolower($realRoot . DIRECTORY_SEPARATOR))) return null;
        return $realPath;
    }

    private function localRecordingMetadata(array $live): array {
        $path = $this->localRecordingPath($live);
        if ($path === null || !is_file($path)) return ['ok' => false, 'status' => 'missing', 'path' => $path];
        $size = (int)@filesize($path);
        $mime = function_exists('mime_content_type') ? strtolower((string)@mime_content_type($path)) : '';
        if ($size < 1 || !in_array($mime, ['video/mp4', 'video/webm', 'video/ogg'], true)) {
            return ['ok' => false, 'status' => 'invalid', 'path' => $path, 'size' => $size, 'mime' => $mime];
        }
        return ['ok' => true, 'status' => 'complete', 'path' => $path, 'size' => $size, 'mime' => $mime];
    }

    private function recordingObjectKey(array $live): ?string {
        $key = trim((string)($live['recording_file_path'] ?? ''));
        $id = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($live['id'] ?? $live['ma_phong'] ?? ''));
        // Older Antigravity records stored only a public R2 URL. Treat its
        // path as a candidate key, never as proof of availability; the
        // authenticated HEAD check below remains mandatory.
        if ($key === '') {
            $legacyPath = parse_url(trim((string)($live['url_ban_ghi'] ?? '')), PHP_URL_PATH);
            $key = is_string($legacyPath) ? ltrim($legacyPath, '/') : '';
        }
        if ($key === '' || $id === '' || !preg_match('~^live-recordings/live_' . preg_quote(trim((string)$id, '_'), '~') . '_[A-Za-z0-9_-]+\.mp4$~', $key)) return null;
        return $key;
    }

    private function recordingAvailability(PhienLive $model, array $live): array {
        if (($live['recording_status'] ?? '') !== 'replay_ready' || $this->recordingPlaybackSecret() === '') {
            return ['available' => false, 'live' => $live];
        }
        if (($live['recording_storage'] ?? '') === 'local' || $this->localRecordingPath($live) !== null) {
            $meta = $this->localRecordingMetadata($live);
            return ['available' => !empty($meta['ok']), 'live' => $live, 'meta' => $meta];
        }
        $key = $this->recordingObjectKey($live);
        if ($key === null) return ['available' => false, 'live' => $live];
        $service = LiveKitEgressService::forRecording($live);
        $meta = $service->verifyObject($key);
        return ['available' => !empty($meta['ok']), 'live' => $live, 'meta' => $meta];
    }

    /**
     * Reconcile a recording without trusting StopEgress or a guessed URL.
     * A replay URL is written only after local file checks or an authenticated
     * R2 HEAD confirms a non-empty video object.
     */
    private function syncLiveRecording(PhienLive $model, array $live, ?array $eventInfo = null): array {
        if (($live['recording_status'] ?? '') === 'replay_ready') return $this->recordingAvailability($model, $live);
        if (($live['recording_storage'] ?? '') === 'r2_browser') {
            return ['available' => false, 'status' => 'pending', 'live' => $live];
        }
        $service = LiveKitEgressService::forRecording($live);
        $status = $eventInfo ? $service->normalizeEgressStatus($eventInfo) : '';
        if (in_array($status, ['EGRESS_FAILED', 'EGRESS_ABORTED', 'EGRESS_LIMIT_REACHED'], true)) {
            $message = trim((string)($eventInfo['error'] ?? 'Egress không hoàn tất bản ghi.'));
            $model->failRecording($live['id'], $message !== '' ? $message : 'Egress không hoàn tất bản ghi.');
            return ['available' => false, 'status' => 'failed', 'live' => $model->findById($live['id']) ?? $live];
        }
        if ($eventInfo !== null && $status !== 'EGRESS_COMPLETE') {
            return ['available' => false, 'status' => 'pending', 'live' => $live, 'message' => 'Egress chưa báo hoàn tất.'];
        }
        // Egress can finish independently of the publisher. Only reconcile
        // a replay after the live session has reached a terminal state.
        $liveStatus = strtolower((string)($live['status'] ?? $live['trang_thai'] ?? ''));
        if (!in_array($liveStatus, ['ended', 'processing', 'recording_failed'], true)) {
            return ['available' => false, 'status' => 'pending', 'live' => $live, 'message' => 'Phiên vẫn đang phát; chờ Egress hoàn tất.'];
        }

        $storage = strtolower(trim((string)($live['recording_storage'] ?? '')));
        if ($storage === 'local' || $this->localRecordingPath($live) !== null) {
            $meta = $this->localRecordingMetadata($live);
            if (!empty($meta['ok'])) {
                $saved = $model->saveRecording($live['id'], $this->recordingPlaybackUrl((string)$live['id']), (string)$meta['mime'], (int)$meta['size'], [
                    'verified' => true,
                    'recording_file_path' => (string)($live['recording_file_path'] ?? ''),
                    'recording_storage' => 'local',
                    'recording_ended_at' => time()
                ]);
                $fresh = $model->findById($live['id']) ?? $live;
                return ['available' => $saved || ($fresh['recording_status'] ?? '') === 'replay_ready', 'status' => 'complete', 'live' => $fresh, 'meta' => $meta];
            }
            return ['available' => false, 'status' => $meta['status'] ?? 'pending', 'live' => $live, 'meta' => $meta];
        }

        $key = $this->recordingObjectKey($live);
        if ($key === null || !$service->isStorageConfigured()) {
            return ['available' => false, 'status' => 'pending', 'live' => $live, 'message' => 'Chưa có đường dẫn R2 hoặc cấu hình R2 chưa đầy đủ.'];
        }
        $meta = $service->verifyObject($key);
        if (!empty($meta['ok'])) {
            $fileMeta = $eventInfo ? $service->egressFileMetadata($eventInfo) : [];
            $saved = $model->saveRecording($live['id'], $this->recordingPlaybackUrl((string)$live['id']), (string)$meta['mime'], (int)$meta['size'], [
                'verified' => true,
                'recording_file_path' => $key,
                'recording_storage' => 'r2',
                'recording_duration' => (int)($fileMeta['duration'] ?? 0),
                'recording_started_at' => (int)($fileMeta['started_at'] ?? 0),
                'recording_ended_at' => (int)($fileMeta['ended_at'] ?? 0),
                'recording_etag' => (string)($meta['etag'] ?? ''),
                'egress_id' => (string)($live['egress_id'] ?? ($eventInfo['egress_id'] ?? $eventInfo['egressId'] ?? ''))
            ]);
            $fresh = $model->findById($live['id']) ?? $live;
            return ['available' => $saved || ($fresh['recording_status'] ?? '') === 'replay_ready', 'status' => 'complete', 'live' => $fresh, 'meta' => $meta];
        }
        if (!empty($meta['message'])) $model->setRecordingError($live['id'], (string)$meta['message']);
        return ['available' => false, 'status' => $meta['status'] ?? 'pending', 'live' => $model->findById($live['id']) ?? $live, 'meta' => $meta];
    }

    public function index(): void {
        if (!empty($_GET['studio']) && in_array(current_role(), ['admin', 'nhanvien'], true)) {
            $this->studio();
            return;
        }

        global $db;
        $mongoDb = $db ?? $this->pdo;
        
        $spModel = new SanPham($mongoDb);

        require_once __DIR__ . '/../models/PhienLive.php';
        $phienLiveModel = new PhienLive($mongoDb);
        $rawLives = array_values(array_filter($phienLiveModel->getAllLives(), fn(array $live): bool => $this->canViewLive($live)));
        $now = time();
        $cutoff = $now - self::VIEWER_ACTIVE_SECONDS;
        $activeViewerMap = [];

        try {
            if (is_object($mongoDb)) { // MongoDB\Database has no __isset, so isset($db->coll) is always false
                $cursor = $mongoDb->phien_live_viewers->aggregate([
                    ['$match' => ['last_seen' => ['$gte' => $cutoff]]],
                    ['$group' => ['_id' => '$room_id', 'total' => ['$sum' => 1]]]
                ]);
                foreach ($cursor as $doc) {
                    $activeViewerMap[(string)$doc['_id']] = (int)$doc['total'];
                }
            }
        } catch (Throwable $e) {
            // Silence
        }

        $selectedId = trim((string)($_GET['id'] ?? $_GET['room_id'] ?? $_GET['room'] ?? ''));
        $liveDirectoryOnly = $selectedId === '' && ($_GET['view'] ?? '') === 'all';
        $preferAiLive = $selectedId === '' && ($_GET['view'] ?? '') === 'syna';

        // Gom id sản phẩm ghim -> 1 query thay vì N query tuần tự
        $pinnedIds = [];
        foreach ($rawLives as $live) {
            if (!empty($live['ma_san_pham_ghim'])) {
                $pinnedIds[] = (string)$live['ma_san_pham_ghim'];
            }
        }
        $productsById = $spModel->findManyByIds($pinnedIds);

        $liveSessions = [];
        foreach ($rawLives as $idx => $live) {
            $roomId = (string)($live['ma_phong'] ?? $live['id'] ?? ($idx + 1));
            $p = null;
            if (!empty($live['ma_san_pham_ghim'])) {
                $p = $productsById[(string)$live['ma_san_pham_ghim']] ?? null;
            }
            $cover = trim((string)($live['thumbnail'] ?? ''));
            $thumbImg = $cover !== '' ? live_cover_url($roomId, $cover) : (!empty($p['link_hinh_anh']) ? resolve_image_url((string)$p['link_hinh_anh']) : '');

            $st = (string)($live['status'] ?? 'scheduled');

            $recordingAvailable = false;
            if ($roomId === $selectedId) {
                if (in_array(($live['recording_status'] ?? ''), ['recording', 'processing'], true)) {
                    $reconciled = $this->syncLiveRecording($phienLiveModel, $live);
                    $live = $reconciled['live'] ?? $live;
                }
                $recordingCheck = $this->recordingAvailability($phienLiveModel, $live);
                $recordingAvailable = !empty($recordingCheck['available']);
                $st = (string)($live['status'] ?? $st);
            }
            
            // EXACT REAL-TIME VIEWER COUNT (0 or 1+ from active session heartbeat)
            $realViewers = 0;
            if ($st === 'live') {
                $realViewers = (int)($activeViewerMap[$roomId] ?? 0);
            }

            $urlBanGhi = $recordingAvailable ? $this->recordingPlaybackUrl($roomId) : '';

            $totalViews = (int)($live['luot_xem'] ?? 0);
            $peakViewers = (int)($live['mat_do_nguoi_xem_dinh'] ?? 0);
            $totalRevenue = (float)($live['tong_doanh_thu'] ?? 0);
            $totalOrders = (int)($live['tong_don_hang'] ?? 0);
            $totalUnits = (int)($live['tong_san_pham_ban'] ?? 0);
            $cr = (float)($live['ty_le_chot_don'] ?? 0);

            $liveSessions[] = [
                'id' => $roomId,
                'title' => (string)($live['tieu_de'] ?? ''),
                'discovery_time' => LiveDiscovery::timestamp($st === 'replay_ready'
                    ? ($live['recording_ended_at'] ?: ($live['updated_at'] ?? $live['created_at'] ?? ''))
                    : ($live['created_at'] ?? '')),
                'khung_gio_bat_dau' => (string)($live['khung_gio_bat_dau'] ?? ''),
                'streamer' => (string)($live['streamer'] ?? ''),
                'streamer_avatar' => account_avatar_url([
                    'avatar_key' => $live['publisher_avatar_key'] ?? '',
                    'avatar_version' => $live['publisher_avatar_version'] ?? '',
                ]),
                'viewers' => $realViewers,
                'status' => $st,
                'live_permissions' => array_intersect_key($this->liveAudience($live), array_flip(['publish', 'moderate', 'pin'])),
                'bat_ai_cohost' => $live['bat_ai_cohost'],
                'stream_source' => (string)($live['stream_source'] ?? ''),
                'publisher_staff_id' => (string)($live['publisher_staff_id'] ?? ''),
                'studio_videos' => $this->liveAudience($live)['publish'] ? (array)($live['studio_videos'] ?? []) : [],
                'thumbnail' => $thumbImg,
                'pinned_product' => $p,
                'gia_uu_dai_live' => (float)($live['gia_uu_dai_live'] ?? ($p['gia_ban'] ?? 0)),
                'server_livekit_url' => (string)($live['server_livekit_url'] ?? (defined('LIVEKIT_URL') ? LIVEKIT_URL : '')),
                'url_ban_ghi' => $urlBanGhi,
                'recording_available' => $recordingAvailable,
                'recording_status' => (string)($live['recording_status'] ?? 'not_started'),
                'tom_tat_phien_live' => (string)($live['tom_tat_phien_live'] ?? ''),
                'luot_xem' => $totalViews,
                'mat_do_nguoi_xem_dinh' => $peakViewers,
                'tong_doanh_thu' => $totalRevenue,
                'tong_don_hang' => $totalOrders,
                'tong_san_pham_ban' => $totalUnits,
                'ty_le_chot_don' => $cr,
                'danh_sach_deal' => $live['danh_sach_deal'] ?? [],
                'top_san_pham' => is_array($live['top_san_pham'] ?? null) ? $live['top_san_pham'] : [],
                'description' => 'Khung giờ Live: ' . ($live['khung_gio_bat_dau'] ?? '') . ' - Giá sốc trong Live: ' . number_format($live['gia_uu_dai_live'] ?? 0) . 'đ'
            ];
        }

        $aiReplaySessions = $this->findAiIdolReplays($mongoDb, $spModel);
        $skinKey = null;
        $email = trim((string)((current_user() ?? [])['email'] ?? ''));
        if ($email !== '' && current_role() === 'khach_hang') {
            try {
                require_once __DIR__ . '/../models/TaiKhoan.php';
                $account = new TaiKhoan($mongoDb);
                $customer = $account->getKhachHangByEmail($email);
                if (!empty($customer['recommendation_consent'] ?? $customer['privacy_consent'] ?? false)) {
                    $skinKey = LiveDiscovery::skinKey($account->getCustomerForSelectedProfileByEmail($email));
                }
            } catch (Throwable $error) {
                error_log('Live discovery profile unavailable: ' . get_class($error));
            }
        }
        $liveSessions = LiveDiscovery::rank(array_merge($liveSessions, $aiReplaySessions), $skinKey);

        $currentLive = null;

        if ($selectedId !== '') {
            foreach ($liveSessions as $session) {
                if ((string)$session['id'] === $selectedId) {
                    $currentLive = $session;
                    break;
                }
            }
        }

        if (!$currentLive && !$liveDirectoryOnly && !$preferAiLive) {
            $uncheckedReplay = true;
            foreach ($liveSessions as $session) {
                if (!in_array($session['status'], ['live', 'replay_ready', 'ready', 'interrupted', 'scheduled'], true)) continue;
                if ($session['status'] === 'replay_ready' && empty($session['recording_available'])) {
                    if (!$uncheckedReplay) continue;
                    $uncheckedReplay = false;
                    $doc = $phienLiveModel->findById($session['id']);
                    if (!$doc || empty($this->recordingAvailability($phienLiveModel, $doc)['available'])) continue;
                    $session['recording_available'] = true;
                    $session['url_ban_ghi'] = $this->recordingPlaybackUrl($session['id']);
                }
                $currentLive = $session;
                break;
            }
        }

        if ($currentLive && !empty($currentLive['id'])) {
            $curId = (string)$currentLive['id'];
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            // Unique live views are counted by api_live_ping after the room is
            // verified LIVE, not by a page refresh or a fabricated fallback.
        }

        // live.php only resolves the current session's deal products, so load just those.
        $dealProductIds = [];
        foreach ((array)($currentLive['danh_sach_deal'] ?? []) as $deal) {
            $pid = trim((string)(is_array($deal) ? ($deal['ma_san_pham'] ?? '') : ''));
            if ($pid !== '') $dealProductIds[$pid] = $pid;
        }
        $allProducts = $dealProductIds ? array_values($spModel->findManyByIds(array_values($dealProductIds))) : [];
        // AI Idol đang phát trên kênh nội bộ (null nếu không có) + sản phẩm theo thứ tự show.
        $aiIdolLive = $this->findAiIdolLive($mongoDb);
        $showAiIdolLive = !empty($aiIdolLive) && !$liveDirectoryOnly && $selectedId === '' &&
            ($preferAiLive || ($currentLive['status'] ?? '') !== 'live');
        if ($showAiIdolLive) $currentLive = null;
        $aiIdolProducts = [];
        if ($showAiIdolLive && !empty($aiIdolLive['product_ids'])) {
            try {
                $aiNumbers = (array)($aiIdolLive['numbers'] ?? []);
                $aiWanted = $aiNumbers ? array_map('strval', array_keys($aiNumbers)) : $aiIdolLive['product_ids'];
                $aiRows = $spModel->findManyByIds($aiWanted);
                $aiIdolProducts = self::orderAiIdolProducts($aiIdolLive['product_ids'], $aiNumbers, $aiRows);
            } catch (Throwable $e) {
                $aiIdolProducts = [];
            }
        }

        $viewDir = defined('VIEW_DIR') ? VIEW_DIR : __DIR__ . '/../views';
        $liveFavoriteIds = [];
        if ($currentLive && is_logged_in()) {
            require_once __DIR__ . '/../models/ProductFavorite.php';
            try {
                $liveFavoriteIds = (new ProductFavorite($mongoDb))->idsForAccount(ProductFavorite::accountKey(current_user() ?? []));
            } catch (Throwable $error) {
                error_log('Live favorites unavailable: ' . get_class($error));
            }
        }
        require_once $viewDir . '/live.php';
    }

    /**
     * Chiến dịch AI Idol đang LIVE trên kênh nội bộ và còn trong khung giờ phát, hoặc null.
     * Không bao giờ ném lỗi để trang /live không bị hỏng.
     */
    private function findAiIdolLive($mongoDb, string $campaignId = ''): ?array {
        try {
            // isset() on MongoDB\Database collection properties is always false, so check the type instead.
            if (!($mongoDb instanceof MongoDB\Database)) {
                return null;
            }
            $filter = [
                'status' => 'LIVE',
                'platforms' => 'internal',
                'master_video_path' => ['$nin' => [null, '']],
                'ends_at' => ['$gt' => new MongoDB\BSON\UTCDateTime(time() * 1000)],
            ];
            if ($campaignId !== '') {
                $filter['_id'] = new MongoDB\BSON\ObjectId($campaignId);
            }
            $doc = $mongoDb->ai_idol_campaigns->findOne($filter, ['sort' => ['started_at' => -1]]);
            $live = $doc ? $this->aiIdolLiveFromDoc($doc) : null;
            if ($live !== null) {
                return $live;
            }
            // Không có phiên LIVE thật: thử phiên phát lại đang chạy (Syna rerun).
            // Nếu một campaign khác đang LIVE thật thì phiên LIVE thật luôn thắng, không trả rerun.
            if ($campaignId !== '') {
                $anyFilter = $filter;
                unset($anyFilter['_id']);
                $anyRealLive = $mongoDb->ai_idol_campaigns->findOne($anyFilter, ['projection' => ['_id' => 1]]) !== null;
                if ($anyRealLive) {
                    return null;
                }
            }
            require_once __DIR__ . '/../services/SynaRerun.php';
            $rerun = (new SynaRerun($mongoDb))->active(time(), $campaignId);
            $rerunBase = null;
            if ($rerun !== null && $rerun['campaign_id'] !== '') {
                $baseDoc = $mongoDb->ai_idol_campaigns->findOne(['_id' => new MongoDB\BSON\ObjectId($rerun['campaign_id'])]);
                $rerunBase = $baseDoc ? $this->aiIdolLiveFromDoc($baseDoc) : null;
            }
            return self::resolveAiIdolLive(null, $rerun, $rerunBase);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Phiên LIVE thật thắng; nếu không có thì dùng phiên phát lại đã dựng trên campaign gốc; thiếu một trong hai thì null.
     */
    public static function resolveAiIdolLive(?array $liveBase, ?array $rerun, ?array $rerunBase, bool $anyRealLive = false): ?array {
        if ($liveBase !== null) {
            return $liveBase;
        }
        if ($anyRealLive) {
            return null;
        }
        if ($rerun === null || $rerunBase === null) {
            return null;
        }
        return SynaRerun::liveView($rerun, $rerunBase);
    }

    /** Map một tài liệu ai_idol_campaigns sang mảng phiên live cho trang /live. */
    private function aiIdolLiveFromDoc($doc): array {
        $toTs = static function ($v): int {
            return $v instanceof MongoDB\BSON\UTCDateTime ? (int)floor(((int)(string)$v) / 1000) : 0;
        };
        $pids = [];
        foreach ((array)($doc['product_ids'] ?? []) as $pid) {
            $pid = trim((string)$pid);
            if ($pid !== '') {
                $pids[] = $pid;
            }
        }
        return [
            'id' => (string)$doc['_id'],
            'name' => (string)($doc['name'] ?? ''),
            'started_at_ts' => $toTs($doc['started_at'] ?? null),
            'ends_at_ts' => $toTs($doc['ends_at'] ?? null),
            'duration_seconds' => (float)($doc['duration_seconds'] ?? 0),
            'product_ids' => $pids,
            'numbers' => $this->aiIdolShowNumbers($doc),
            'status' => (string)($doc['status'] ?? ''),
            'program' => $this->aiIdolProgramPlain($doc['program'] ?? null),
        ];
    }

    /** Chuyển program (BSON) thành mảng PHP thuần; sai dạng thì trả mảng rỗng. */
    private function aiIdolProgramPlain($program): array {
        try {
            if ($program === null) {
                return [];
            }
            $plain = json_decode(json_encode($program), true);
            return is_array($plain) ? array_values($plain) : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Số thứ tự món theo show_plan, chỉ cho món đã lên sóng (có trong program, kind=product).
     * Chiến dịch cũ (không phải clip_library_v1) hoặc thiếu program/show_plan -> mảng rỗng.
     */
    private function aiIdolShowNumbers($doc): array {
        try {
            if ((string)($doc['show_format'] ?? '') !== 'clip_library_v1') {
                return [];
            }
            $toArr = static function ($v): array {
                if (is_array($v)) {
                    return $v;
                }
                return $v instanceof Traversable ? iterator_to_array($v) : [];
            };
            $program = $toArr($doc['program'] ?? null);
            $plan = $toArr($doc['show_plan'] ?? null);
            $planProducts = $toArr($plan['products'] ?? null);
            if (!$program || !$planProducts) {
                return [];
            }
            $aired = [];
            foreach ($program as $item) {
                $item = $toArr($item);
                if ((string)($item['kind'] ?? '') === 'product') {
                    $pid = trim((string)($item['product_id'] ?? ''));
                    if ($pid !== '') {
                        $aired[$pid] = true;
                    }
                }
            }
            $numbers = [];
            foreach ($planProducts as $entry) {
                $entry = $toArr($entry);
                $pid = trim((string)($entry['product_id'] ?? ''));
                $num = (int)($entry['number'] ?? 0);
                if ($pid !== '' && $num > 0 && isset($aired[$pid])) {
                    $numbers[$pid] = $num;
                }
            }
            asort($numbers);
            return $numbers;
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Lọc + sắp xếp dòng sản phẩm AI Idol. Có $numbers: chỉ món có số, theo số tăng dần.
     * Không có: giữ thứ tự $productIds như cũ.
     */
    private static function orderAiIdolProducts(array $productIds, array $numbers, array $rows): array {
        $order = $productIds;
        if ($numbers) {
            asort($numbers);
            $order = array_map('strval', array_keys($numbers));
        }
        $out = [];
        foreach ($order as $pid) {
            if (isset($rows[$pid])) {
                $out[] = $rows[$pid];
            }
        }
        return $out;
    }

    /**
     * Finished Syna AI Idol campaigns with a stored replay, mapped to live.php session entries.
     * Never throws so the /live page cannot break.
     */
    private function findAiIdolReplays($mongoDb, SanPham $spModel, int $limit = 30): array {
        try {
            if (!($mongoDb instanceof MongoDB\Database)) {
                return [];
            }
            $cursor = $mongoDb->ai_idol_campaigns->find([
                'platforms' => 'internal',
                'status' => ['$in' => ['COMPLETED', 'PARTIAL_FAILURE']],
                'replay.video_url' => ['$exists' => true, '$nin' => [null, '']],
            ], [
                'sort' => ['completed_at' => -1],
                'limit' => $limit,
                'projection' => ['name' => 1, 'replay' => 1, 'product_ids' => 1, 'completed_at' => 1],
                'typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
            ]);
            $campaigns = [];
            $firstIds = [];
            foreach ($cursor as $doc) {
                $doc['_id'] = (string)$doc['_id'];
                $first = '';
                foreach ((array)($doc['product_ids'] ?? []) as $pid) {
                    $pid = trim((string)$pid);
                    if ($pid !== '') {
                        $first = $pid;
                        break;
                    }
                }
                $doc['_first_pid'] = $first;
                if ($first !== '') {
                    $firstIds[] = $first;
                }
                $campaigns[] = $doc;
            }
            if (!$campaigns) {
                return [];
            }
            $products = $firstIds ? $spModel->findManyByIds(array_values(array_unique($firstIds))) : [];
            $sessions = [];
            foreach ($campaigns as $doc) {
                $p = $doc['_first_pid'] !== '' ? ($products[$doc['_first_pid']] ?? null) : null;
                $img = !empty($p['link_hinh_anh']) ? resolve_image_url((string)$p['link_hinh_anh']) : '';
                $session = AiIdolReplaySessions::toSession($doc, is_array($p) ? $p : null, $img);
                if ($session !== null) {
                    $session['discovery_time'] = LiveDiscovery::timestamp($doc['completed_at'] ?? null);
                    $session['recording_available'] = true;
                    $sessions[] = $session;
                }
            }
            return $sessions;
        } catch (Throwable $e) {
            return [];
        }
    }

    /** Proxy video master của chiến dịch AI Idol đang phát (chỉ khi chiến dịch đó đang LIVE). */
    public function streamAiIdolLiveVideo(): void {
        $id = trim((string)($_GET['id'] ?? ''));
        $deny = static function (): void {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            echo 'Video not found or unavailable.';
            exit;
        };
        if (!preg_match('/^[a-f0-9]{24}$/i', $id)) {
            $deny();
        }
        global $db;
        $mongoDb = $db ?? $this->pdo;
        if (!$this->findAiIdolLive($mongoDb, $id)) {
            $deny();
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        $flaskUrl = rtrim((string)(getenv('AI_IDOL_ENDPOINT') ?: 'http://ai-idol-service:5003'), '/');
        $ch = curl_init($flaskUrl . '/api/ai-idol/campaigns/' . rawurlencode($id) . '/video');
        $requestHeaders = [];
        if (!empty($_SERVER['HTTP_RANGE'])) {
            $requestHeaders[] = 'Range: ' . $_SERVER['HTTP_RANGE'];
        }
        $redirected = false;
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => $requestHeaders,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$redirected): int {
                $length = strlen($line);
                if (preg_match('#^HTTP/\S+\s+(\d+)#i', trim($line), $m)) {
                    $status = (int)$m[1];
                    $redirected = $status >= 300 && $status < 400;
                    if (!$redirected) {
                        http_response_code($status);
                        header('Cache-Control: no-store', true);
                    }
                } elseif (!$redirected && preg_match('/^(Content-Type|Content-Length|Content-Range|Accept-Ranges):/i', $line)) {
                    header(trim($line), true);
                }
                return $length;
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$redirected): int {
                if (!$redirected) {
                    echo $chunk;
                    flush();
                }
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        if (!headers_sent()) {
            if ($ok === false) {
                http_response_code(502);
                header('Content-Type: text/plain; charset=utf-8');
                echo 'Cannot stream video source.';
            } elseif ($redirected) {
                http_response_code(404);
                header('Content-Type: text/plain; charset=utf-8');
                header('Cache-Control: no-store');
                echo 'Video not found or unavailable.';
            }
        }
        curl_close($ch);
        exit;
    }

    public function apiLivekitToken(): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');

        $liveId = trim((string)($_GET['id'] ?? $_POST['id'] ?? $_GET['room'] ?? $_POST['room'] ?? ''));
        if ($liveId === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Thiếu mã phiên livestream.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/PhienLive.php';
        $phienLiveModel = new PhienLive($mongoDb);
        $liveDoc = $phienLiveModel->findById($liveId);

        if (!$liveDoc || !$this->canViewLive($liveDoc)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => 'Phiên LiveStream không tồn tại'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        // Every browser, server-side track probe and Egress call must address
        // the same canonical room. `ma_phong` is an admin display number and
        // can differ from the document id after imports.
        $roomName = 'skinsyntax_room_' . (string)($liveDoc['id'] ?? $liveId);
        $status = (string)($liveDoc['status'] ?? 'scheduled');
        $audience = $this->liveAudience($liveDoc);
        $isHostOrAdmin = $audience['publish'] && ($_GET['studio'] ?? '') === '1';

        if ((!$isHostOrAdmin && $status !== 'live') ||
            ($isHostOrAdmin && !in_array($status, ['scheduled', 'ready', 'live', 'interrupted'], true))) {
            http_response_code(409);
            echo json_encode(['ok' => false, 'code' => 'stream_not_live', 'message' => $status === 'replay_ready' ? 'Phiên này chỉ có bản ghi xem lại.' : 'Streamer chưa phát luồng trực tiếp.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $displayName = (string)((current_user() ?? [])['ho_ten'] ?? 'Khách vãng lai');
        $identity = $isHostOrAdmin ? 'publisher_' . substr(hash('sha256', $roomName), 0, 24) : 'viewer_' . bin2hex(random_bytes(18));

        $canPublish = $isHostOrAdmin;

        $wsUrl = LiveKitConfig::publicUrl();
        $apiKey = LiveKitConfig::env('LIVEKIT_API_KEY');
        $apiSecret = LiveKitConfig::env('LIVEKIT_API_SECRET');
        if (!LiveKitConfig::valid()) {
            http_response_code(503);
            echo json_encode(['ok' => false, 'code' => 'livekit_not_configured', 'message' => 'Hệ thống phát video chưa được cài đặt. Vui lòng liên hệ quản trị hệ thống.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($canPublish && ($_GET['preflight'] ?? '') === '1') {
            $service = new LiveKitEgressService();
            $check = $service->checkRooms($roomName);
            if ($check['ok'] && LiveKitConfig::env('LIVEKIT_INTERNAL_URL') !== '') {
                $check = $service->checkRooms($roomName, true);
            }
            if (!$check['ok']) {
                $this->liveJson(['ok' => false, 'code' => $check['code'], 'message' => $check['message']], 503);
                return;
            }
        }

        $ttlSeconds = 3600; // TTL ngắn: 1 giờ
        $metadata = $canPublish ? hash_hmac('sha256', session_id(), $apiSecret) : '';
        $token = $this->buildLivekitJwtToken($apiKey, $apiSecret, $roomName, $identity, $displayName, $canPublish, $ttlSeconds, false, $metadata, $audience['type'] !== 'guest');
        error_log('[SkinSyntax Live] token_issued live_id=' . (string)$liveDoc['id'] . ' role=' . ($canPublish ? 'publisher' : 'viewer') . ' status=' . $status);

        echo json_encode([
            'ok' => true,
            'data' => [
                'url' => $wsUrl,
                'server_url' => $wsUrl,
                'token' => $token,
                'participant_token' => $token,
                'roomName' => $roomName,
                'identity' => $identity,
                'display_name' => $displayName,
                'can_publish' => $canPublish,
                'stream_status' => $status
            ],
            'message' => 'Đã kết nối với hệ thống phát video'
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function apiSearchCatalogProducts(): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');

        $q = trim((string)($_GET['q'] ?? $_POST['q'] ?? ''));
        $liveId = trim((string)($_GET['live_id'] ?? $_POST['live_id'] ?? ''));
        if (!in_array(current_role(), ['admin', 'nhanvien'], true) || $liveId === '') {
            $this->liveJson(['ok' => false, 'message' => 'Bạn không có quyền tìm sản phẩm cho phiên này.'], 403);
            return;
        }

        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/SanPham.php';
        require_once __DIR__ . '/../models/PhienLive.php';
        $live = (new PhienLive($mongoDb))->findById($liveId);
        if (!$live || !$this->liveAudience($live)['pin']) {
            $this->liveJson(['ok' => false, 'message' => 'Bạn chưa được phân công quản lý sản phẩm của phiên này.'], 403);
            return;
        }
        if (mb_strlen($q) < 2) {
            $this->liveJson(['ok' => true, 'query' => $q, 'products' => [], 'items' => []]);
            return;
        }
        $spModel = new SanPham($mongoDb);

        try {
            $results = $spModel->paginate(1, 20, $q);
        } catch (\MongoDB\Driver\Exception\RuntimeException $error) {
            error_log('Live catalog search unavailable: ' . get_class($error));
            $this->liveJson(['ok' => false, 'message' => 'Chưa kết nối được danh mục sản phẩm. Vui lòng thử lại.'], 503);
            return;
        }
        $items = array_slice((array)($results['items'] ?? []), 0, 20);

        $out = [];
        foreach ($items as $p) {
            $pId = (string)($p['ma_san_pham'] ?? $p['id'] ?? '');
            $pName = (string)($p['ten_san_pham'] ?? '');
            $pPrice = (float)($p['gia_ban'] ?? 0);
            $pBrand = (string)($p['thuong_hieu'] ?? 'SkinSyntax');
            $pStock = $p['ton_kho_hien_thi'] ?? $p['so_luong_ton_kho'] ?? $p['so_luong_ton'] ?? $p['so_luong_kho'] ?? $p['so_luong'] ?? $p['ton_kho'] ?? $p['stock'] ?? $p['quantity'] ?? null;
            $pStock = $pStock === null || $pStock === '' ? null : max(0, (int)$pStock);
            $image = '';
            foreach (['link_hinh_anh', 'hinh_anh'] as $field) {
                $value = $p[$field] ?? null;
                if ($value instanceof \Traversable) $value = iterator_to_array($value);
                foreach (is_array($value) ? $value : [$value] as $candidate) {
                    if (is_string($candidate) && trim($candidate) !== '') {
                        $image = $candidate;
                        break 2;
                    }
                }
            }
            $pImg = resolve_image_url($image);

            $out[] = [
                'id' => $pId,
                'ma_san_pham' => $pId,
                'ten_san_pham' => $pName,
                'thuong_hieu' => $pBrand,
                'name' => $pName,
                'price' => $pPrice,
                'gia_ban' => $pPrice,
                'formatted_price' => function_exists('vnd') ? vnd($pPrice) : number_format($pPrice) . ' đ',
                'stock' => $pStock,
                'stock_known' => $pStock !== null,
                'img' => $pImg,
                'hinh_anh' => $pImg
            ];
        }

        $this->liveJson([
            'ok' => true,
            'query' => $q,
            'products' => $out,
            'items' => $out
        ]);
    }


    private function buildLivekitJwtToken(string $apiKey, string $apiSecret, string $room, string $identity, string $name, bool $canPublish = false, int $ttlSeconds = 3600, bool $roomAdmin = false, string $metadata = '', bool $canPublishData = true): string {
        $header = json_encode(['alg' => 'HS256', 'typ' => 'JWT']);
        $now = time();
        $payload = json_encode([
            'iss' => $apiKey,
            'sub' => $identity,
            'name' => $name,
            'metadata' => $metadata,
            'nbf' => $now - 5,
            'exp' => $now + $ttlSeconds,
            'video' => [
                'room' => $room,
                'roomJoin' => !$roomAdmin,
                'canPublish' => $canPublish,
                'canSubscribe' => true,
                'canPublishData' => $canPublishData,
                'canUpdateOwnMetadata' => false,
                'roomAdmin' => $roomAdmin,
                'roomRecord' => $roomAdmin,
                'roomList' => $roomAdmin,
            ]
        ]);

        $b64Header = rtrim(strtr(base64_encode($header), '+/', '-_'), '=');
        $b64Payload = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');

        $signature = hash_hmac('sha256', $b64Header . "." . $b64Payload, $apiSecret, true);
        $b64Signature = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

        return $b64Header . "." . $b64Payload . "." . $b64Signature;
    }

    public function apiLiveStreamState(): void {
        while (ob_get_level() > 0) @ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        if (!is_logged_in()) {
            $this->liveJson(['ok' => false, 'code' => 'login_required', 'message' => 'Phiên đăng nhập đã hết hạn. Hãy đăng nhập lại để tiếp tục phát.'], 401);
            return;
        }
        if (!$this->livePost()) return;

        $liveId = trim((string)($_POST['live_id'] ?? $_GET['live_id'] ?? $_POST['id'] ?? $_GET['id'] ?? ''));
        $state = strtolower(trim((string)($_POST['state'] ?? $_GET['state'] ?? '')));
        if ($liveId === '' || !in_array($state, ['offline', 'live', 'interrupted', 'ended', 'heartbeat'], true)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Thiếu phiên live hoặc trạng thái không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/PhienLive.php';
        $model = new PhienLive($mongoDb);
        $live = $model->findById($liveId);
        if (!$live) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => 'Phiên livestream không tồn tại.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!$this->liveAudience($live)['publish']) {
            $this->liveJson(['ok' => false, 'message' => 'Bạn chưa được phân công phát phiên này.'], 403);
            return;
        }
        $source = (string)($_POST['source'] ?? '');
        if ($state === 'live' || $state === 'heartbeat') {
            $publisherToken = trim((string)($_POST['publisher_token'] ?? ''));
            if (!$this->verifyLivekitPublisherToken($publisherToken, $live['id'])) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'message' => 'Không xác minh được phiên publisher LiveKit.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($state === 'live') {
                $sourceValid = in_array($source, ['camera', 'video', 'ai_video', 'screen'], true);
                $videoConfirmed = $sourceValid && $this->hasLiveVideoTrack($live);
                error_log('[SkinSyntax Live] publish_confirm live_id=' . (string)$live['id'] . ' source=' . ($source !== '' ? $source : 'missing') . ' video_track=' . ($videoConfirmed ? '1' : '0'));
                if (!$videoConfirmed) {
                $this->liveJson(['ok' => false, 'message' => 'LiveKit chưa xác nhận luồng hình ảnh đang phát.'], 409);
                return;
                }
            }
        }
        if (in_array(($live['status'] ?? ''), ['ended', 'replay_ready', 'recording_failed'], true) && $state !== 'offline') {
            http_response_code(409);
            echo json_encode(['ok' => false, 'message' => 'Phiên đã kết thúc và không thể phát lại.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($state === 'heartbeat') {
            if (!$model->touchStream($live['id'])) {
                http_response_code(409);
                echo json_encode(['ok' => false, 'code' => 'not_live', 'message' => 'Phiên không còn ở trạng thái phát.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            echo json_encode(['ok' => true, 'live_id' => $liveId, 'state' => 'live'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        $ok = $model->updateStreamState($live['id'], $state, $source);
        $recordingMode = '';
        $recordingNotice = '';
        $browserId = (string)($_POST['browser_recording_id'] ?? '');
        $browserRequested = ($_POST['browser_recording_supported'] ?? '') === '1' &&
            preg_match('/^[a-f0-9-]{36}$/D', $browserId);
        $browserOwner = hash('sha256', session_id() . ':' . $browserId);
        if ($ok && $state === 'live') {
            $publisher = current_user() ?? [];
            $model->capNhatPhienLive($live['id'], [
                'publisher_avatar_key' => (string)($publisher['avatar_key'] ?? ''),
                'publisher_avatar_version' => (string)($publisher['avatar_version'] ?? ''),
            ]);
            // Trigger LiveKit Egress if configured and requested
            try {
                require_once __DIR__ . '/../services/LiveKitEgressService.php';
                $egress = LiveKitEgressService::forNewRecording();
                $browserStorage = LiveKitEgressService::dedicatedRecordingStorage();
                $useBrowser = $browserRequested && $browserStorage->browserRecordingEnabled();
                $preferBrowser = LiveKitConfig::env('LIVE_RECORDING_MODE') === 'browser';
                $recordingRequested = !empty($live['tu_dong_recording']);
                $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
                if ($recordingRequested && $preferBrowser && $useBrowser) {
                    $key = 'live-recordings/live_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$live['id']) . '_browser_' . bin2hex(random_bytes(16)) . '.mp4';
                    if (($live['recording_status'] ?? '') === 'not_started') {
                        if (!$browserStorage->allowsBrowserUpload($origin)) {
                            $recordingNotice = 'Live đang phát. R2 chưa cho phép tải MP4 từ địa chỉ Studio này. Kiểm tra CORS cho PUT.';
                            $model->failRecording($live['id'], $recordingNotice);
                        } else {
                            $model->reserveBrowserRecording((string)$live['id'], $browserOwner, $key, false, $browserStorage->storageTarget());
                        }
                    }
                } elseif ($recordingRequested && $preferBrowser) {
                    $recordingNotice = $browserStorage->getStorageConfig() === null
                        ? 'Live đang phát. Chưa có cấu hình bucket R2 riêng cho bản ghi.'
                        : 'Live đang phát. Chưa bật ghi dự phòng hoặc trình duyệt chưa hỗ trợ ghi MP4.';
                    $model->failRecording($live['id'], $recordingNotice);
                } elseif ($recordingRequested && !$egress->isStorageConfigured()) {
                    $recordingNotice = 'Live đang phát. Kiểm tra cấu hình bucket R2 riêng cho bản ghi.';
                    $model->failRecording($live['id'], $recordingNotice);
                } elseif ($recordingRequested && $model->reserveRecordingStart($live['id'])) {
                    $room = 'skinsyntax_room_' . $live['id'];
                    $egressRes = $egress->startRoomRecording($room, (string)$live['id']);
                    if (!empty($egressRes['ok']) && !empty($egressRes['egress_id'])) {
                        $marked = $model->markRecordingStarted($live['id'], (string)$egressRes['egress_id'], (string)$egressRes['file_path'], 'r2', $egress->storageTarget());
                        if ($marked) {
                            error_log('[SkinSyntax Live] egress_started live_id=' . (string)$live['id'] . ' storage=r2');
                            $latest = $model->findById($live['id']);
                            if (in_array($latest['status'] ?? '', ['ended', 'recording_failed'], true)) {
                                $egress->stopRecording((string)$egressRes['egress_id']);
                            }
                        } else {
                            $model->setRecordingError($live['id'], 'Không lưu được thông tin Egress vào phiên live.');
                            $cleanup = $egress->stopRecording((string)$egressRes['egress_id']);
                            error_log('[SkinSyntax Live] egress_metadata_save_failed live_id=' . (string)$live['id'] . ' cleanup=' . (!empty($cleanup['ok']) ? '1' : '0'));
                        }
                    } elseif (empty($egressRes['ok'])) {
                        $code = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($egressRes['code'] ?? 'unknown'));
                        $diagnosis = 'http=' . (int)($egressRes['status_code'] ?? 0) . ' code=' . substr($code, 0, 48);
                        error_log('[SkinSyntax Live] egress_start_failed live_id=' . (string)$live['id'] . ' ' . $diagnosis);
                        $quota = (int)($egressRes['status_code'] ?? 0) === 429 && $code === 'resource_exhausted';
                        $key = 'live-recordings/live_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$live['id']) . '_browser_' . bin2hex(random_bytes(16)) . '.mp4';
                        $browserAllowed = $quota && $useBrowser && $browserStorage->allowsBrowserUpload($origin);
                        if (!$browserAllowed || !$model->reserveBrowserRecording((string)$live['id'], $browserOwner, $key, true, $browserStorage->storageTarget())) {
                            $recordingNotice = $quota
                                ? 'Live vẫn đang phát. LiveKit Egress đã chạm giới hạn. Kiểm tra Usage và Quotas hoặc bật ghi hình dự phòng.'
                                : 'Live vẫn đang phát. Không khởi động được bản ghi LiveKit. Kiểm tra Egress và R2.';
                            if ($quota && $useBrowser && !$browserAllowed) {
                                $recordingNotice = 'Live vẫn đang phát. Egress chạm giới hạn và R2 chưa cho Studio tải MP4. Kiểm tra CORS cho PUT.';
                            }
                            $model->failRecording($live['id'], $recordingNotice);
                        }
                    }
                }
                $current = $model->findById($live['id']);
                if (($current['recording_storage'] ?? '') === 'r2_browser' &&
                    hash_equals((string)($current['browser_recording_owner'] ?? ''), $browserOwner)) {
                    $recordingMode = 'browser';
                } elseif (!empty($current['egress_id'])) {
                    $recordingMode = 'egress';
                }
            } catch (Throwable $e) {
                $model->failRecording($live['id'], 'Không khởi động được ghi hình LiveKit.');
                error_log('Auto LiveKit Egress failed: ' . get_class($e));
            }
        } elseif ($ok && $state === 'ended') {
            // Stop LiveKit Egress if active
            if (!empty($live['egress_id'])) {
                try {
                    require_once __DIR__ . '/../services/LiveKitEgressService.php';
                    $egress = new LiveKitEgressService();
                    $stop = $egress->stopRecording((string)$live['egress_id']);
                    error_log('[SkinSyntax Live] egress_stop_requested live_id=' . (string)$live['id'] . ' ok=' . (!empty($stop['ok']) ? '1' : '0'));
                    if (empty($stop['ok']) && !empty($stop['message'])) $model->setRecordingError($live['id'], (string)$stop['message']);
                } catch (Throwable $e) {
                    $model->setRecordingError($live['id'], 'Không thể gửi lệnh dừng ghi hình LiveKit.');
                }
            }
            if ((string)($_POST['no_recording'] ?? '') === '1' && empty($live['egress_id']) && empty($live['recording_start_requested_at'])) {
                $model->failRecording($live['id'], 'Phiên phát không có bản ghi video.');
            }
        }
        echo json_encode(['ok' => $ok, 'live_id' => $liveId, 'state' => $state,
            'recording_mode' => $recordingMode, 'recording_notice' => $recordingNotice], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function apiLiveBrowserRecording(): void {
        if (!$this->livePost()) return;
        global $db;
        $model = new PhienLive($db ?? $this->pdo);
        $id = trim((string)($_POST['live_id'] ?? ''));
        $live = $model->findById($id);
        $owner = hash('sha256', session_id() . ':' . (string)($_POST['browser_recording_id'] ?? ''));
        if (!$live || !$this->liveAudience($live)['publish'] || ($live['recording_storage'] ?? '') !== 'r2_browser' ||
            !hash_equals((string)($live['browser_recording_owner'] ?? ''), $owner)) {
            $this->liveJson(['ok' => false, 'message' => 'Bạn không có quyền gửi bản ghi này.'], 403);
            return;
        }
        if (($live['recording_status'] ?? '') === 'replay_ready') {
            $this->liveJson(['ok' => true, 'complete' => true]);
            return;
        }
        $id = (string)$live['id'];
        $service = LiveKitEgressService::forRecording($live);
        $key = $this->recordingObjectKey($live);
        $size = (int)($_POST['size'] ?? 0);
        if (!$key || $size < 16 || $size > 256 * 1024 * 1024 ||
            !$model->prepareBrowserUpload($id, $owner, $size)) {
            $this->liveJson(['ok' => false, 'message' => 'Kết thúc phiên trước khi gửi bản ghi MP4 tối đa 256 MB.'], 409);
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'prepare') {
            $url = $service->signBrowserObject('PUT', $key, $size);
            $this->liveJson($url ? ['ok' => true, 'upload_url' => $url] :
                ['ok' => false, 'message' => 'Chưa thể cấp địa chỉ tải lên R2.'], $url ? 200 : 503);
            return;
        }
        if ($action !== 'complete') {
            $this->liveJson(['ok' => false], 422);
            return;
        }

        $meta = $service->verifyObject($key);
        if (empty($meta['ok']) || (int)$meta['size'] !== $size || !$service->hasMp4Header($key)) {
            $this->liveJson(['ok' => false, 'message' => 'R2 chưa xác nhận bản ghi MP4 hợp lệ. Hãy thử lưu lại.'], 422);
            return;
        }
        $saved = $model->saveRecording($id, $this->recordingPlaybackUrl($id), 'video/mp4', $size, [
            'verified' => true,
            'recording_etag' => $meta['etag'],
            'recording_ended_at' => time(),
        ]);
        $complete = $saved || ($model->findById($id)['recording_status'] ?? '') === 'replay_ready';
        $this->liveJson(['ok' => $complete, 'complete' => $complete], $complete ? 200 : 503);
    }

    private function verifyLivekitPublisherToken(string $token, string $liveId): bool {
        $parts = explode('.', $token);
        if (count($parts) !== 3) return false;
        $decode = static function (string $value): ?array {
            $value = strtr($value, '-_', '+/');
            $value .= str_repeat('=', (4 - strlen($value) % 4) % 4);
            $decoded = base64_decode($value, true);
            $json = $decoded === false ? null : json_decode($decoded, true);
            return is_array($json) ? $json : null;
        };
        $payload = $decode($parts[1]);
        $room = 'skinsyntax_room_' . $liveId;
        if (!$payload || (int)($payload['exp'] ?? 0) < time() ||
            ($payload['sub'] ?? '') !== 'publisher_' . substr(hash('sha256', $room), 0, 24)) return false;
        $video = $payload['video'] ?? [];
        if (($video['room'] ?? '') !== $room || empty($video['canPublish'])) return false;
        $secret = function_exists('ss_env') ? ss_env('LIVEKIT_API_SECRET', '') : (getenv('LIVEKIT_API_SECRET') ?: '');
        if ($secret === '' || in_array(strtolower($secret), ['secret', 'your_secret'], true)) return false;
        if (!hash_equals(hash_hmac('sha256', session_id(), $secret), (string)($payload['metadata'] ?? ''))) return false;
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $parts[0] . '.' . $parts[1], $secret, true)), '+/', '-_'), '=');
        return hash_equals($expected, $parts[2]);
    }

    private function hasLiveVideoTrack(array $live): bool {
        $url = LiveKitConfig::roomServiceUrl();
        $apiKey = LiveKitConfig::env('LIVEKIT_API_KEY');
        $secret = LiveKitConfig::env('LIVEKIT_API_SECRET');
        if (!is_string($url) || !preg_match('~^https?://~i', $url) || !$apiKey || !$secret || !function_exists('curl_init')) return false;
        $room = 'skinsyntax_room_' . $live['id'];
        $identity = 'publisher_' . substr(hash('sha256', $room), 0, 24);
        $token = $this->buildLivekitJwtToken($apiKey, $secret, $room, 'live-room-check', '', false, 30, true);

        // Retry loop: up to 3 attempts with 400ms delay to accommodate WebRTC track publication negotiation
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $ch = curl_init(rtrim($url, '/') . '/twirp/livekit.RoomService/GetParticipant');
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
                CURLOPT_POSTFIELDS => json_encode(['room' => $room, 'identity' => $identity]),
            ]);
            $body = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $errno = curl_errno($ch);
            curl_close($ch);
            error_log('[SkinSyntax Live] track_probe live_id=' . (string)$live['id'] . ' attempt=' . $attempt . ' http=' . $status . ' curl_errno=' . $errno);
            if ($status === 200 && is_string($body)) {
                $participant = json_decode($body, true);
                if (hash_equals(hash_hmac('sha256', session_id(), $secret), (string)($participant['metadata'] ?? ''))) {
                    $trackCount = is_array($participant['tracks'] ?? null) ? count($participant['tracks']) : 0;
                    error_log('[SkinSyntax Live] track_probe_result live_id=' . (string)$live['id'] . ' tracks=' . $trackCount);
                    foreach (($participant['tracks'] ?? []) as $track) {
                        if (in_array(($track['type'] ?? null), ['VIDEO', 1], true) && empty($track['muted'])) return true;
                    }
                }
            }
            if ($attempt < 3) {
                usleep(400000);
            }
        }
        return false;
    }

    public function apiLiveReaction(): void {
        while (ob_get_level() > 0) @ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        $liveId = trim((string)($_POST['live_id'] ?? $_GET['live_id'] ?? $_POST['id'] ?? $_GET['id'] ?? ''));
        if ($liveId === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Thiếu phiên livestream.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/PhienLive.php';
        $model = new PhienLive($mongoDb);
        $live = $model->findById($liveId);
        if (!$live || !$this->canViewLive($live) || ($live['status'] ?? '') !== 'live') {
            http_response_code(409);
            echo json_encode(['ok' => false, 'message' => 'Chỉ có thể thả tim khi phiên đang phát thật.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (session_status() === PHP_SESSION_NONE) @session_start();
        $identity = is_logged_in() ? 'usr_' . (string)(current_user()['ma_nd'] ?? '') : 'guest_' . substr(hash('sha256', session_id()), 0, 20);
        $count = $model->recordReaction($liveId, $identity);
        echo json_encode(['ok' => $count > 0, 'reaction_count' => $count], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function liveJson(array $data, int $code = 200): void {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** Thẻ mua chỉ trả cho người đã hỏi Syna; người xem khác không nhận được. */
    private static function viewerBuyOffer(?array $offer, string $viewerId): ?array {
        if (!$offer || $viewerId === '' || (string)($offer['owner'] ?? '') !== $viewerId) return null;
        unset($offer['owner']);
        return $offer;
    }

    private function publicLiveChat(array $message, string $viewerId = ''): array {
        return [
            'id' => (string)($message['id'] ?? $message['_id'] ?? ''),
            'client_message_id' => (string)($message['client_message_id'] ?? ''),
            'sender_id' => (string)($message['sender_id'] ?? ''),
            'sender_type' => (string)($message['sender_type'] ?? (!empty($message['is_ai']) ? 'ai' : 'customer')),
            'sender_name' => (string)($message['sender_name'] ?? 'Khách hàng'),
            'sender_avatar' => (string)($message['sender_avatar'] ?? ''),
            'message' => (string)($message['message'] ?? ''),
            'is_ai' => !empty($message['is_ai']),
            'is_question' => !empty($message['is_question']),
            'is_pinned' => !empty($message['is_pinned']),
            'reply_to' => (string)($message['reply_to'] ?? ''),
            'reply_to_sender_name' => (string)($message['reply_to_sender_name'] ?? ''),
            'reply_to_message' => (string)($message['reply_to_message'] ?? ''),
            'ai_state' => (string)($message['ai_state'] ?? ''),
            'answered' => !empty($message['answered']),
            'chatbot_handoff' => isset($message['chatbot_handoff']) ? (array)$message['chatbot_handoff'] : null,
            'created_at' => (string)($message['created_at'] ?? ''),
            'ts' => (int)($message['ts'] ?? $message['timestamp_ms'] ?? 0),
            'buy_offer' => self::viewerBuyOffer(isset($message['buy_offer']) ? (array)$message['buy_offer'] : null, $viewerId),
        ];
    }

    private function livePost(): bool {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $token = (string)($_SESSION['live_csrf'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $token !== '' &&
            hash_equals($token, (string)($_POST['csrf'] ?? ''))) return true;
        $this->liveJson(['ok' => false, 'message' => 'Vui lòng mở lại trang livestream rồi thử lại.'], 403);
        return false;
    }

    private function liveAudience(array $live): array {
        $role = current_role();
        $user = current_user() ?? [];
        $staffId = preg_replace('/^staff-/', '', (string)($user['ma_nv'] ?? $user['id'] ?? ''));
        $assigned = $role === 'nhanvien' && $staffId !== '' &&
            hash_equals((string)($live['publisher_staff_id'] ?? ''), $staffId);
        $staffRoles = $role === 'nhanvien' && $staffId !== '' ? (array)($live['live_staff'] ?? []) : [];
        $permissions = (array)($staffRoles[$staffId] ?? []);
        return [
            'type' => $assigned ? 'streamer' : match ($role) {
                'admin' => 'admin', 'nhanvien' => 'employee', 'guest' => 'guest', default => 'customer',
            },
            'publish' => $role === 'admin' || $assigned,
            'moderate' => $role === 'admin' || $assigned || !empty($permissions['moderate']),
            'pin' => $role === 'admin' || $assigned || !empty($permissions['pin']),
            'voucher' => $role === 'admin' || !empty($permissions['voucher']),
            'id' => $role === 'guest' ? 'guest:' . hash('sha256', session_id())
                : ($role . ':' . (string)($user['ma_nv'] ?? $user['ma_kh'] ?? $user['ma_nd'] ?? $user['id'] ?? hash('sha256', session_id()))),
        ];
    }

    private function canViewLive(array $live): bool {
        if (($live['quyen_xem'] ?? 'public') !== 'private') return true;
        $access = $this->liveAudience($live);
        return $access['publish'] || $access['pin'] || $access['moderate'] || $access['voucher'];
    }

    public function apiLiveChat(): void {
        if (!$this->livePost()) return;
        if (!is_logged_in()) {
            $this->liveJson(['ok' => false, 'message' => 'Vui lòng đăng nhập để bình luận trong livestream.'], 401);
            return;
        }
        global $db;
        $model = new PhienLive($db ?? $this->pdo);
        $live = $model->findById(trim((string)($_POST['room_id'] ?? '')));
        $message = trim((string)($_POST['message'] ?? ''));
        $nonce = (string)($_POST['client_message_id'] ?? '');
        if (!$live || !$this->canViewLive($live) || ($live['status'] !== 'live' && !in_array(current_role(), ['admin', 'nhanvien'], true))) {
            $this->liveJson(['ok' => false, 'message' => 'Phiên này chưa phát hoặc đã kết thúc.'], 409);
            return;
        }
        if ($message === '' || mb_strlen($message) > 1000 || !preg_match('/^[a-zA-Z0-9_-]{12,80}$/D', $nonce)) {
            $this->liveJson(['ok' => false, 'message' => 'Tin nhắn hoặc mã gửi không hợp lệ.'], 422);
            return;
        }
        $room = $live['id'];
        $sender = $this->liveAudience($live);
        $question = LiveSyna::question($message);
        $aiStatus = $question === null ? 'none' : (empty($live['bat_ai_cohost']) || $live['status'] !== 'live' ? 'disabled' : 'pending');
        if ($question === '' && $aiStatus === 'pending') $aiStatus = 'canned_greeting';
        $user = current_user() ?? [];
        $name = (string)($user['ho_ten'] ?? $user['ten'] ?? 'Thành viên SkinSyntax');
        $avatar = account_avatar_url($user, true);
        $id = 'chat-' . hash('sha256', $room . ':' . $sender['id'] . ':' . $nonce);
        try {
            $saved = $model->getChat($room, $id);
            if (!$saved) {
                if ($model->isChatMuted($room, $sender['id'])) {
                    $this->liveJson(['ok' => false, 'message' => 'Bạn đang bị tạm tắt quyền chat trong phòng này.'], 403);
                    return;
                }
                $rateKey = 'live_chat_rate_' . $room;
                $recent = array_values(array_filter((array)($_SESSION[$rateKey] ?? []), fn($time) => $time > time() - 20));
                if (count($recent) >= 5) {
                    $this->liveJson(['ok' => false, 'message' => 'Bạn gửi hơi nhanh. Vui lòng chờ vài giây.'], 429);
                    return;
                }
                $replyTo = (string)($_POST['reply_to'] ?? '');
                $parent = $replyTo !== '' ? $model->getChat($room, $replyTo) : null;
                if ($replyTo !== '' && !$parent) {
                    $this->liveJson(['ok' => false, 'message' => 'Tin nhắn được trả lời đã bị ẩn hoặc không còn tồn tại.'], 422);
                    return;
                }
                $document = [
                    '_id' => $id, 'room_id' => $room, 'sender_id' => $sender['id'], 'sender_type' => $sender['type'],
                    'sender_name' => mb_substr($name, 0, 40), 'message' => $message, 'client_message_id' => $nonce,
                    'sender_avatar' => $avatar, 'is_question' => $question !== null || str_contains($message, '?'), 'reply_to' => $replyTo,
                    'reply_to_sender_name' => (string)($parent['sender_name'] ?? ''),
                ];
                $flags = ['mark_answered' => false];
                if ($parent) {
                    $flags = LiveSyna::replyFlags($parent, (string)$sender['type'], $message);
                    $document['reply_to_message'] = $flags['reply_to_message'];
                    if ($flags['is_question'] !== null) $document['is_question'] = $flags['is_question'];
                }
                if ($aiStatus === 'pending') {
                    $document += [
                        'ai_state' => 'pending', 'ai_pending' => true, 'ai_owner' => hash('sha256', session_id()),
                        'ai_question' => $question, 'ai_pinned_id' => $live['ma_san_pham_ghim'],
                        'ai_pinned_price' => $live['gia_uu_dai_live'], 'syna_revision' => $live['syna_revision'] ?? '',
                    ];
                }
                $saved = $model->saveChat($document);
                if (!$saved) throw new RuntimeException('Chat was not saved');
                if (!empty($flags['mark_answered'])) $model->markAnswered($room, $replyTo);
                $_SESSION[$rateKey] = [...$recent, time()];
            }
            $reply = null;
            if ($aiStatus === 'canned_greeting' && LiveSyna::question((string)$saved['message']) === '') {
                $reply = $model->saveChat([
                    '_id' => 'syna-' . substr($id, 5), 'room_id' => $room, 'sender_id' => 'syna',
                    'sender_type' => 'ai', 'sender_name' => 'SYNA',
                    'message' => 'Syna đây! Bạn muốn hỏi về sản phẩm nào trong phiên live?',
                    'is_ai' => true, 'reply_to' => $id, 'reply_to_sender_name' => (string)($saved['sender_name'] ?? ''),
                ]);
            }
            $this->liveJson(['ok' => true, 'id' => (string)$saved['_id'],
                'chat' => $this->publicLiveChat($saved),
                'syna_reply' => $reply['message'] ?? null,
                'syna_chat' => $reply ? $this->publicLiveChat($reply) : null,
                'ai_status' => empty($saved['ai_pending']) && $aiStatus === 'pending' ? 'none' : $aiStatus]);
        } catch (Throwable $e) {
            error_log('Live chat persistence failed: ' . get_class($e));
            $this->liveJson(['ok' => false, 'message' => 'Không thể lưu tin nhắn. Vui lòng thử lại.'], 503);
        }
    }

    public function apiLiveSyna(): void {
        ignore_user_abort(true);
        if (!$this->livePost()) return;
        if (!is_logged_in()) {
            $this->liveJson(['ok' => false, 'ai_status' => 'disabled'], 401);
            return;
        }
        global $db;
        $mongo = $db ?? $this->pdo;
        $model = new PhienLive($mongo);
        $live = $model->findById(trim((string)($_POST['room_id'] ?? '')));
        if (!$live || !$this->canViewLive($live) || $live['status'] !== 'live' || !$live['bat_ai_cohost']) {
            $earlyId = (string)($_POST['message_id'] ?? '');
            if ($live && preg_match('/^chat-[a-f0-9]{64}$/D', $earlyId)) $model->failPendingSynaOne($live['id'], $earlyId);
            $this->liveJson(['ok' => false, 'ai_status' => 'disabled'], 409);
            return;
        }
        $room = $live['id'];
        $id = (string)($_POST['message_id'] ?? '');
        if (!preg_match('/^chat-[a-f0-9]{64}$/D', $id)) {
            $this->liveJson(['ok' => false, 'ai_status' => 'unavailable'], 422);
            return;
        }
        $rescue = ($_POST['rescue'] ?? '') === '1';
        if ($rescue && !LiveSyna::canRescue($this->liveAudience($live))) {
            $this->liveJson(['ok' => false, 'ai_status' => 'forbidden'], 403);
            return;
        }
        $owner = hash('sha256', session_id());
        $callerViewerId = (string)$this->liveAudience($live)['id'];
        session_write_close();
        $claimed = false;
        try {
            $job = $model->claimSyna($room, $id, $owner, $rescue);
            if (!$job || $job['syna_revision'] !== ($live['syna_revision'] ?? '')) {
                if ($job) $model->setAiState($room, $id, 'failed');
                $this->liveJson(['ok' => false, 'ai_status' => 'handled'], 409);
                return;
            }
            $claimed = true;
            $buyOffer = null;
            $handoff = null;
            $toStaff = false;
            $answerJob = function (bool $allowAi) use ($model, $room, $id, $job, $mongo, &$buyOffer, &$handoff, &$toStaff) {
                $current = $model->findById($room);
                if (!$current || $current['status'] !== 'live' || !$current['bat_ai_cohost'] ||
                    ($current['syna_revision'] ?? '') !== $job['syna_revision'] ||
                    !$model->getChat($room, $id) || $model->isChatMuted($room, $job['sender_id'])) return '';
                $job['live_offers'] = LiveOffer::openDeals($current, time());
                $job['live_offer_prices'] = [];
                $job['live_product_ids'] = [];
                foreach ((array)($current['danh_sach_deal'] ?? []) as $offer) {
                    $productId = trim((string)($offer['ma_san_pham'] ?? ''));
                    if ($productId !== '') $job['live_product_ids'][$productId] = $productId;
                }
                foreach ($job['live_offers'] as $offer) {
                    $productId = trim((string)($offer['ma_san_pham'] ?? ''));
                    if ($productId !== '' && !array_key_exists($productId, $job['live_offer_prices'])) {
                        $job['live_offer_prices'][$productId] = (float)($offer['gia_uu_dai_live'] ?? 0);
                    }
                    if ($productId !== '') $job['live_product_ids'][$productId] = $productId;
                }
                $pinnedId = trim((string)($current['ma_san_pham_ghim'] ?? $job['ai_pinned_id'] ?? ''));
                if ($pinnedId !== '') {
                    $job['live_product_ids'][$pinnedId] = $pinnedId;
                    $job['ai_pinned_id'] = $pinnedId;
                    $job['ai_pinned_price'] = (float)($current['gia_uu_dai_live'] ?? $job['ai_pinned_price'] ?? 0);
                }
                $job['live_product_ids'] = array_values($job['live_product_ids']);
                $catalog = new SanPham($mongo);
                $sessionProducts = $catalog->findManyByIds($job['live_product_ids']);
                $liveProducts = array_filter($sessionProducts,
                    static fn($product) => $catalog->isProductAvailable($product));
                $reply = $this->liveBuyReply($catalog, $current, $liveProducts, (string)$job['ai_question'],
                    (string)$job['sender_id'], (string)$room);
                if ($reply !== null) {
                    $buyOffer = $reply['offer'];
                    return $reply['answer'];
                }
                $handoffFlag = getenv('LIVE_SYNA_HANDOFF_ENABLED');
                $aiOutage = !$allowAi && LiveSynaAiClient::fromEnv() !== null;
                $responder = new LiveSynaResponder($catalog, $allowAi ? LiveSynaAiClient::fromEnv() : null, RedisLite::shared(),
                    $handoffFlag === false || trim((string)$handoffFlag) !== '0', $aiOutage);
                $out = $responder->respond((string)$room, (string)$job['ai_question'], $sessionProducts,
                    (array)$job['live_offer_prices'], (string)($job['ai_pinned_id'] ?? ''),
                    fn() => $this->liveSynaAnswer($catalog, $job));
                $handoff = $out['handoff'] ?? null;
                if (($out['source'] ?? '') === 'staff') {
                    $toStaff = true;
                    error_log('[LIVE_SYNA] advice question left for staff');
                    return '';
                }
                return (string)$out['answer'];
            };
            $result = RedisLite::shared() !== null
                ? LiveSyna::run($room, $job['sender_id'], fn() => $answerJob(true))
                : ['status' => 'redis_down'];
            if ($result['status'] === 'redis_down') {
                $result = LiveSyna::runWithoutQueue(fn() => $answerJob(false));
            }
            if ($toStaff && $result['status'] === 'unavailable') $result['status'] = 'staff';
            if ($result['status'] === 'answered') {
                $current = $model->findById($room);
                if (!$current || $current['status'] !== 'live' || !$current['bat_ai_cohost'] ||
                    ($current['syna_revision'] ?? '') !== $job['syna_revision']) {
                    $result['status'] = 'disabled';
                } elseif (!$model->getChat($room, $id) || !($savedReply = $model->saveChat([
                    '_id' => 'syna-' . substr($id, 5), 'room_id' => $room, 'sender_id' => 'syna',
                    'sender_type' => 'ai', 'sender_name' => 'SYNA', 'message' => mb_substr($result['answer'], 0, 1800),
                    'is_ai' => true, 'reply_to' => $id,
                    'reply_to_sender_name' => (string)($job['sender_name'] ?? ''),
                    'reply_to_message' => mb_substr((string)($job['message'] ?? ''), 0, 120),
                ] + ($buyOffer !== null ? ['buy_offer' => $buyOffer] : [])
                  + ($handoff !== null ? ['chatbot_handoff' => $handoff] : [])))) {
                    $result['status'] = 'unavailable';
                } else {
                    $model->markAnswered($room, $id, true);
                }
            }
            if ($result['status'] !== 'answered') $model->setAiState($room, $id, 'failed');
            $this->liveJson(['ok' => $result['status'] === 'answered', 'ai_status' => $result['status'],
                'syna_chat' => isset($savedReply) ? $this->publicLiveChat($savedReply, $callerViewerId) : null]);
        } catch (Throwable $e) {
            error_log('Live SYNA request failed: ' . get_class($e));
            if ($claimed) $model->setAiState($room, $id, 'failed');
            $this->liveJson(['ok' => false, 'ai_status' => 'unavailable'], 503);
        }
    }

    private function liveBuyReply(SanPham $catalog, array $live, array $liveProducts, string $question, string $ownerId, string $room): ?array {
        $intent = LiveBuyIntent::match($question, $liveProducts);
        if ($intent['status'] === 'multi') {
            $first = (string)($liveProducts[(string)($intent['product_ids'][0] ?? '')]['ten_san_pham'] ?? 'sản phẩm');
            return ['answer' => 'Syna chuẩn bị được từng sản phẩm một. Bạn gửi lần lượt nhé, ví dụ: @syna mua 1 ' . $first . '.', 'offer' => null];
        }
        if ($intent['status'] === 'many') {
            $lines = [];
            foreach (array_slice($intent['product_ids'], 0, 8) as $productId) {
                $lines[] = '• ' . (string)($liveProducts[$productId]['ten_san_pham'] ?? 'Sản phẩm') . ' (mã ' . $productId . ')';
            }
            return ['answer' => "Trong phiên có vài sản phẩm khớp:\n" . implode("\n", $lines) .
                "\nBạn nói rõ tên sản phẩm muốn mua giúp Syna nhé.", 'offer' => null];
        }
        if ($intent['status'] !== 'one') return null;
        $productId = (string)$intent['product_id'];
        $deal = LiveOffer::find($live, $productId, time());
        if ($deal === null) return null;
        $name = (string)($liveProducts[$productId]['ten_san_pham'] ?? 'Sản phẩm');
        $stock = $catalog->getProductStock($liveProducts[$productId]);
        if ($stock !== null && $stock <= 0) {
            return ['answer' => $name . ' hiện đã hết hàng nên Syna chưa tạo đơn được. Bạn xem các sản phẩm khác trong mục Sản phẩm nhé.', 'offer' => null];
        }
        $quantity = (int)$intent['quantity'];
        $price = (float)($deal['gia_uu_dai_live'] ?? 0);
        $cap = null;
        if ($stock !== null) $cap = $stock;
        $dealLimit = (int)($deal['so_luong_kho_deal'] ?? 0);
        if ($dealLimit > 0) $cap = $cap === null ? $dealLimit : min($cap, $dealLimit);
        $note = '';
        if ($cap !== null && $quantity > $cap) {
            $quantity = $cap;
            $note = ' (shop chỉ còn ' . $cap . ' sản phẩm cho ưu đãi này)';
        }
        $offer = [
            'owner' => $ownerId, 'room' => $room, 'product_id' => $productId,
            'deal_id' => (string)($deal['deal_id'] ?? ''), 'name' => $name, 'price' => $price, 'quantity' => $quantity,
        ];
        return ['answer' => 'Syna đã chuẩn bị đơn cho bạn: ' . $name . ' · ' . number_format($price, 0, ',', '.') . ' đ × ' . $quantity . $note .
            '. Bấm Xác nhận đặt hàng bên dưới, Syna sẽ gửi mã OTP qua email để xác nhận nhé.', 'offer' => $offer];
    }

    private function liveSynaAnswer(SanPham $catalog, array $job): string {
        $question = $job['ai_question'];
        $folded = LiveText::fold($question);
        $redirect = LiveSyna::REDIRECT;
        if (preg_match(LiveSyna::CHECKOUT_PATTERN, $folded)) {
            $reminder = 'Bạn chọn món trong giỏ sản phẩm Live rồi bấm Mua nhanh để xác nhận địa chỉ và thanh toán riêng. Đừng gửi địa chỉ hoặc số điện thoại trong chat công khai nhé.';
            return preg_match(LiveSyna::SHIPPING_PATTERN, $folded)
                ? $reminder . ' Phí và thời gian giao hàng hiện ở bước Mua nhanh.'
                : $reminder;
        }

        $offers = $job['live_offers'] ?? [];
        $liveProductIds = array_values(array_unique(array_filter(array_map(
            static fn($id) => trim((string)$id),
            (array)($job['live_product_ids'] ?? array_column($offers, 'ma_san_pham'))
        ))));
        $liveProducts = $catalog->findManyByIds($liveProductIds);
        $liveProducts = array_filter($liveProducts, static fn($product, $id) =>
            in_array((string)$id, $liveProductIds, true) && $catalog->isProductAvailable($product), ARRAY_FILTER_USE_BOTH);
        $orderedLiveProducts = [];
        foreach ($liveProductIds as $productId) {
            if (isset($liveProducts[$productId])) $orderedLiveProducts[$productId] = $liveProducts[$productId];
        }
        $named = LiveBuyIntent::identify($question, $orderedLiveProducts);

        $asksForList = preg_match('/\b(?:bao nhieu|may|nhung|cac|danh sach) (?:san pham|mon|combo)\b|\b(?:san pham|mon|combo) nao\b/', $folded);
        if ($orderedLiveProducts && $asksForList && preg_match('/\b(phien|live|ghim|gioi thieu|mo ban|sale)\b/', $folded)) {
            $lines = [];
            foreach ($orderedLiveProducts as $productId => $product) {
                $price = (float)(($job['live_offer_prices'] ?? [])[$productId] ?? 0);
                if (count($lines) < 8) {
                    $lines[] = '• ' . (string)($product['ten_san_pham'] ?? 'Sản phẩm') . ' (mã ' . $productId . ')' .
                        ($price > 0 ? ' · ' . number_format($price, 0, ',', '.') . ' đ' : '') .
                        ($catalog->getProductStock($product) === 0 ? ' · hết hàng' : '');
                }
            }
            if ($lines) return 'Hiện có ' . count($orderedLiveProducts) . " sản phẩm trong phiên live:\n" . implode("\n", $lines) .
                "\nBạn mở mục Sản phẩm trên màn hình live để xem từng ưu đãi và đặt hàng nhé.";
        }

        $matches = [];
        preg_match_all('/["“]([^"”]{3,160})["”]/u', $question, $quoted);
        if (!$quoted[1] && preg_match('/^(?:(?:co|goi y|tu van)\s+)?(serum|kem duong|sua rua mat|kem chong nang|nuoc tay trang)(?:\s+(?:nao|khong|a|nhe))*[?!.]*$/', $folded, $category)) {
            $recommendations = [];
            foreach ($orderedLiveProducts as $id => $product) {
                $name = (string)$product['ten_san_pham'];
                $text = LiveText::fold($name . ' ' . ($product['loai_san_pham'] ?? ''));
                if (!str_contains(' ' . $text . ' ', ' ' . $category[1] . ' ')) continue;
                $price = (float)(($job['live_offer_prices'] ?? [])[$id] ?? 0);
                $recommendations[$id] = '• ' . $name . ($price > 0 ? ' · ' . number_format($price, 0, ',', '.') . ' đ' : '') .
                    ($catalog->getProductStock($product) === 0 ? ' · hết hàng' : '');
                if (count($recommendations) === 3) break;
            }
            if ($recommendations) {
                return "Syna tìm thấy các sản phẩm đang mở bán trong phiên:\n" . implode("\n", $recommendations) .
                    "\nBạn có thể mở mục Sản phẩm để xem ưu đãi đang áp dụng.";
            }
        }
        $catalogQuestion = preg_match('/\b(gia|sale|ton kho|con hang|co hang|het hang|thanh phan|so sanh|san pham|hang nao|xuat xu|dang ghim|cach dung|cong dung)\b/', $folded) ||
            $named['status'] === 'one';
        if ($catalogQuestion || $quoted[1]) {
            $terms = $quoted[1];
            if (!$terms && !preg_match('/\b(dang ghim|duoc ghim|nay|tren live)\b/', $folded)) {
                $lookup = preg_replace('/\b(?:so sanh|thanh phan|ton kho|con hang|co hang|het hang|bao nhieu|xuat xu|san pham|syna oi|giup minh|the nao|cach dung|cong dung|gia(?: cua)?|sale|khong|a)\b/', ' ', $folded);
                $terms = preg_split('/\b(?:voi|hay|va)\b/', $lookup);
            }
            foreach (array_slice($terms, 0, 2) as $term) {
                $term = trim(preg_replace('/\s+/u', ' ', $term), " \t\n\r?.,!:;");
                if (mb_strlen($term) < 3) continue;
                $candidates = [];
                foreach ($orderedLiveProducts as $item) {
                    $name = LiveText::fold((string)($item['ten_san_pham'] ?? ''));
                    $searchable = LiveText::fold($name . ' ' . ($item['thuong_hieu'] ?? '') . ' ' . ($item['loai_san_pham'] ?? '') . ' ' . ($item['ma_san_pham'] ?? ''));
                    $target = LiveText::fold($term);
                    if ($name === $target) {
                        $candidates = [$item];
                        break;
                    }
                    if ($searchable !== '' && str_contains(' ' . $searchable . ' ', ' ' . $target . ' ')) $candidates[] = $item;
                }
                if (count($candidates) === 1) {
                    $matches[] = $candidates[0];
                }
                elseif (count($candidates) > 1 && count($terms) === 1) {
                    $lines = [];
                    foreach (array_slice($candidates, 0, 5) as $candidate) {
                        $sku = (string)$candidate['ma_san_pham'];
                        $price = (float)($job['live_offer_prices'][$sku] ?? $candidate['gia_ban'] ?? 0);
                        $lines[] = '• ' . $candidate['ten_san_pham'] . ' (mã ' . $sku . ')' .
                            ($price > 0 ? ' · ' . number_format($price, 0, ',', '.') . ' đ' : '');
                    }
                    return "Có vài sản phẩm khớp trong phiên:\n" . implode("\n", $lines) . "\nBạn muốn xem mã nào?";
                }
                elseif ($quoted[1] || count($terms) > 1) {
                    return $redirect;
                }
            }
            if (!$matches && !empty($job['ai_pinned_id']) &&
                (preg_match('/\b(san pham ghim|san pham dang ghim|san pham nay|mon nay|sp ghim|sp dang ghim|sp nay)\b/', $folded) ||
                    preg_match('/^(gia bao nhieu|(?:con|co) hang(?: (?:khong|k|ko))?)[?!.\s]*$/', $folded))) {
                $product = $orderedLiveProducts[(string)$job['ai_pinned_id']] ?? null;
                if ($product) $matches[] = $product;
            }
            if (!$matches && $named['status'] === 'one' && isset($orderedLiveProducts[$named['product_id']])) {
                $matches[] = $orderedLiveProducts[$named['product_id']];
            }
            if ($matches) {
                $lines = [];
                foreach ($matches as $item) {
                    $name = (string)($item['ten_san_pham'] ?? '');
                    $price = (float)($item['gia_ban'] ?? 0);
                    $productId = (string)($item['ma_san_pham'] ?? '');
                    $isPinned = isset(($job['live_offer_prices'] ?? [])[$productId]);
                    $livePrice = (float)(($job['live_offer_prices'] ?? [])[$productId] ?? 0);
                    $stock = $catalog->getProductStock($item);
                    $ingredients = $item['thanh_phan_day_du'] ?? $item['thanh_phan_full'] ?? $item['thanh_phan_chinh'] ?? '';
                    if (is_iterable($ingredients)) {
                        $ingredients = implode(', ', array_filter(array_map(
                            static fn($item) => LiveText::itemText(is_object($item) ? (array)$item : $item),
                            is_array($ingredients) ? $ingredients : iterator_to_array($ingredients)
                        )));
                    } else $ingredients = LiveText::itemText($ingredients);
                    $line = $name . ' · ' . ($price > 0 ? number_format($price, 0, ',', '.') . ' đ' : 'chưa có giá niêm yết');
                    if ($isPinned && $livePrice > 0) $line .= ' · giá ưu đãi trong phiên ' . number_format($livePrice, 0, ',', '.') . ' đ';
                    $line .= ' · ' . ($stock === null ? 'chưa xác nhận tồn kho' : ($stock > 0 ? 'còn ' . $stock : 'hết hàng'));
                    if (count($matches) > 1 || str_contains($folded, 'thanh phan')) {
                        $line .= "\nThành phần: " . ($ingredients !== '' ? mb_substr(strip_tags($ingredients), 0, 450) : 'chưa có dữ liệu');
                    }
                    if (str_contains($folded, 'xuat xu')) $line .= ' · xuất xứ: ' . ((string)($item['xuat_xu'] ?? '') ?: 'chưa có dữ liệu');
                    if (preg_match('/\b(phu hop|co hop|cach dung|cong dung|huong dan|lam sang|co tot|tri mun|duong am|tac dung)\b/', $folded)) {
                        $field = preg_match('/\b(cach dung|huong dan)\b/', $folded) ? 'hdsd' : 'mo_ta';
                        $description = trim(strip_tags(LiveText::itemText($item[$field] ?? '')));
                        $line .= "\nMô tả từ danh mục: " . ($description ? mb_substr($description, 0, 360) : 'chưa có dữ liệu đủ để đánh giá hoặc hướng dẫn.');
                    }
                    $lines[] = $line;
                }
                return implode("\n\n", $lines);
            }
            return $redirect;
        }
        if (preg_match('/^(?:(?:tu van|goi y)\s+)?((?:serum|kem duong|sua rua mat|kem chong nang|nuoc tay trang)\b.*?)\s+nao\b/', $folded, $recommend)) {
            $term = trim($recommend[1]);
            $words = explode(' ', $term);
            $names = [];
            foreach ($orderedLiveProducts as $item) {
                $name = (string)($item['ten_san_pham'] ?? '');
                $text = ' ' . LiveText::fold($name . ' ' . ($item['loai_san_pham'] ?? '')) . ' ';
                if (!$catalog->isProductAvailable($item) ||
                    array_filter($words, static fn($word) => !str_contains($text, ' ' . $word . ' '))) continue;
                $names[] = $name;
                if (count($names) >= 3) break;
            }
            if ($names) return "Các sản phẩm trong phiên khớp từ khóa bạn hỏi:\n• " . implode("\n• ", $names) .
                "\nBạn có thể gửi tên cụ thể để Syna kiểm tra thành phần và tồn kho.";
            return $redirect;
        }
        return $redirect;
    }

    public function apiLiveManage(): void {
        if (!$this->livePost()) return;
        global $db;
        $model = new PhienLive($db ?? $this->pdo);
        $live = $model->findById(trim((string)($_POST['room_id'] ?? '')));
        if (!$live) {
            $this->liveJson(['ok' => false], 404);
            return;
        }
        $action = (string)($_POST['action'] ?? '');
        $access = $this->liveAudience($live);
        $ok = false;
        try {
            if ($action === 'syna' && $access['publish']) {
                $ok = $model->capNhatPhienLive($live['id'], [
                    'bat_ai_cohost' => ($_POST['enabled'] ?? '') === '1', 'syna_revision' => bin2hex(random_bytes(12)),
                ]);
                if ($ok && ($_POST['enabled'] ?? '') !== '1') $model->failPendingSyna((string)$live['id']);
            } elseif ($action === 'video_upload' && $access['publish']) {
                $this->uploadStudioVideo($model, $live['id']);
                return;
            } elseif ($action === 'assign' && current_role() === 'admin') {
                $currentPublisher = (string)($live['publisher_staff_id'] ?? '');
                $publisher = trim((string)($_POST['publisher'] ?? $currentPublisher));
                $staff = trim((string)($_POST['staff'] ?? ''));
                $remove = ($_POST['remove_staff'] ?? '') === '1' && $staff !== '';
                require_once __DIR__ . '/../models/QuanTri.php';
                $accounts = new QuanTri($db ?? $this->pdo);
                $isActiveStaff = static fn(string $id): bool => ctype_digit($id) && $accounts->isStaffAccountActive((int)$id);
                if (($publisher !== '' && $publisher !== $currentPublisher && !$isActiveStaff($publisher)) ||
                    ($staff !== '' && !($remove ? ctype_digit($staff) : $isActiveStaff($staff)))) {
                    $this->liveJson(['ok' => false, 'message' => 'Hãy chọn tài khoản nhân viên đang hoạt động.'], 422);
                    return;
                }
                if ($publisher !== $currentPublisher && in_array($live['trang_thai'] ?? $live['status'], ['live', 'danglive', 'interrupted'], true)) {
                    $this->liveJson(['ok' => false, 'message' => 'Không thể đổi người phát trong khi phiên đang diễn ra.'], 409);
                    return;
                }
                $permissions = (array)($live['live_staff'] ?? []);
                if ($remove) {
                    unset($permissions[$staff]);
                } elseif ($staff !== '') {
                    $permissions[$staff] = [
                        'pin' => ($_POST['pin'] ?? '') === '1',
                        'moderate' => ($_POST['moderate'] ?? '') === '1',
                        'voucher' => ($_POST['voucher'] ?? '') === '1',
                    ];
                }
                $ok = $model->capNhatPhienLive($live['id'], ['publisher_staff_id' => $publisher, 'live_staff' => (object)$permissions]);
            } elseif ($access['pin'] && in_array($action, ['product_pin', 'deal_add'], true)) {
                $id = trim((string)($_POST['product_id'] ?? ''));
                $catalog = new SanPham($db ?? $this->pdo);
                $product = $id !== '' ? $catalog->findById($id, true) : null;
                $stock = $product ? $catalog->getProductStock($product) : null;
                $limit = (int)($_POST['so_luong_kho_deal'] ?? 0);
                $price = (float)($_POST['gia_uu_dai_live'] ?? 0);
                if (!$product || $limit < 1 || ($stock !== null && $limit > $stock) || $price < 0 ||
                    in_array($live['status'], ['ended', 'replay_ready', 'recording_failed'], true)) {
                    $this->liveJson(['ok' => false, 'message' => 'Kiểm tra mã sản phẩm, giá và tồn kho trước khi ghim.'], 422);
                    return;
                }
                $price = $price ?: (float)($product['gia_ban'] ?? 0);
                $durationRaw = trim((string)($_POST['duration_minutes'] ?? '15'));
                $duration = $durationRaw === '0' ? 0 : min(240, max(5, (int)$durationRaw));
                $ok = $action === 'product_pin' ? $model->ghimSanPham($live['id'], $id, $price, $duration, $limit)
                    : $model->themDealSanPham($live['id'], [
                        'ma_san_pham' => $id, 'so_luong_kho_deal' => $limit, 'gia_uu_dai_live' => $price,
                        'starts_at' => time(), 'ends_at' => $duration > 0 ? time() + $duration * 60 : 0,
                        'trang_thai' => 'active',
                    ]);
            } elseif ($access['pin'] && $action === 'deal_delete') {
                $ok = $model->xoaDealSanPham($live['id'], (string)($_POST['deal_id'] ?? ''));
            } elseif ($access['pin'] && $action === 'product_unpin') {
                $ok = $model->capNhatPhienLive($live['id'], [
                    'ma_san_pham_ghim' => '',
                    'gia_uu_dai_live' => 0,
                    'deal_bat_dau' => '',
                    'deal_ket_thuc' => '',
                    'pin_duration_minutes' => 0,
                    'pin_waiting_for_live' => false,
                ]);
            } elseif ($access['moderate'] && in_array($action, ['pin', 'unpin', 'hide', 'mute'], true)) {
                $ok = $model->moderateChat($live['id'], (string)($_POST['message_id'] ?? ''), $action);
            } else {
                $this->liveJson(['ok' => false], 403);
                return;
            }
        } catch (Throwable $e) {
            error_log('Live management request failed: ' . get_class($e));
        }
        $this->liveJson(['ok' => $ok], $ok ? 200 : 422);
    }

    private function uploadStudioVideo(PhienLive $model, string $room): void {
        $file = $_FILES['source_video'] ?? [];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
            ($file['size'] ?? 0) < 1 || $file['size'] > 18 * 1024 * 1024 ||
            !is_uploaded_file($file['tmp_name']) || mime_content_type($file['tmp_name']) !== 'video/mp4') {
            $this->liveJson(['ok' => false, 'message' => 'Chọn tệp MP4 hợp lệ, tối đa 18 MB.'], 422);
            return;
        }
        $root = rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/\\');
        $dir = $root . '/uploads/live_studio';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $this->liveJson(['ok' => false, 'message' => 'Không mở được thư mục lưu video.'], 503);
            return;
        }
        $fileName = bin2hex(random_bytes(16)) . '.mp4';
        $target = $dir . '/' . $fileName;
        if (!move_uploaded_file($file['tmp_name'], $target)) {
            $this->liveJson(['ok' => false, 'message' => 'Không tải lên được tệp.'], 503);
            return;
        }
        $video = ['url' => BASE_URL . '/uploads/live_studio/' . $fileName,
            'name' => mb_substr(basename((string)$file['name']), 0, 120),
            'source' => ($_POST['ai_video'] ?? '') === '1' ? 'ai_video' : 'video'];
        try {
            if (!$model->addStudioVideo($room, $video)) throw new RuntimeException('Video metadata not saved');
        } catch (Throwable $e) {
            unlink($target);
            throw $e;
        }
        $this->liveJson(['ok' => true, 'video' => $video]);
    }

    public function apiLiveChatHistory(): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

        global $db;
        $mongoDb = $db ?? $this->pdo;

        $roomId = trim((string)($_GET['room_id'] ?? $_GET['id'] ?? $_POST['room_id'] ?? $_POST['id'] ?? ''));
        if ($roomId === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Thiếu mã phiên livestream.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $mode = strtolower(trim((string)($_GET['mode'] ?? $_POST['mode'] ?? 'all')));
        if (!in_array($mode, ['all', 'featured', 'qa'], true)) $mode = 'all';

        require_once __DIR__ . '/../models/PhienLive.php';
        $phienLiveModel = new PhienLive($mongoDb);
        $afterMs = max(0, (int)($_GET['after'] ?? $_POST['after'] ?? 0));
        $live = $phienLiveModel->findById($roomId);
        if ($live && !$this->canViewLive($live)) {
            $this->liveJson(['ok' => false, 'message' => 'Phiên không khả dụng.'], 404);
            return;
        }
        $history = $live ? $phienLiveModel->getLichSuChat($live['id'], 100, $mode, $afterMs) : [];
        $viewerId = $live ? $this->liveAudience($live)['id'] : '';
        foreach ($history as &$historyItem) {
            $historyItem['buy_offer'] = self::viewerBuyOffer($historyItem['buy_offer'] ?? null, $viewerId);
        }
        unset($historyItem);
        header('Cache-Control: no-store');

        echo json_encode([
            'ok' => true,
            'data' => $history,
            // Compatibility alias for the dedicated Studio while older
            // customer clients continue to read `data`.
            'chats' => $history,
            'server_time_ms' => (int)round(microtime(true) * 1000),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function callAiRagService(string $url, array $payload, int $timeout = 4): array {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            return ['ok' => false];
        }

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'Content-Length: ' . strlen($body),
        ];

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_TIMEOUT, max(2, $timeout));
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
            $responseBody = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($status >= 200 && $status < 300 && $responseBody !== false) {
                $decoded = json_decode((string)$responseBody, true);
                if (is_array($decoded) && ($decoded['ok'] ?? false) === true && empty($decoded['fallback']) &&
                    empty($decoded['degraded']) && is_string($decoded['answer'] ?? null) &&
                    !str_contains($decoded['answer'], 'quicksend:')) {
                    return ['answer' => trim($decoded['answer']), 'products' => (array)($decoded['products'] ?? [])];
                }
            }
        }
        return ['ok' => false];
    }

    public function apiLiveEgressWebhook(): void {
        while (ob_get_level() > 0) @ob_end_clean();
        $raw = (string)file_get_contents('php://input');
        $authorization = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if ($authorization === '' && function_exists('getallheaders')) {
            foreach ((array)getallheaders() as $name => $value) {
                if (strcasecmp((string)$name, 'Authorization') === 0) { $authorization = (string)$value; break; }
            }
        }
        $service = new LiveKitEgressService();
        $claims = $service->verifyWebhook($raw, $authorization);
        if ($claims === null) {
            $this->liveJson(['ok' => false, 'message' => 'Webhook LiveKit không hợp lệ.'], 401);
            return;
        }
        $event = json_decode($raw, true);
        if (!is_array($event)) {
            $this->liveJson(['ok' => false, 'message' => 'Payload webhook không hợp lệ.'], 400);
            return;
        }
        $info = $service->extractWebhookEgressInfo($event);
        $egressId = trim((string)($info['egress_id'] ?? $info['egressId'] ?? ''));
        global $db;
        $model = new PhienLive($db ?? $this->pdo);
        $live = $egressId !== '' ? $model->findByEgressId($egressId) : null;
        if (!$live) {
            $this->liveJson(['ok' => true, 'ignored' => true, 'message' => 'Webhook không thuộc phiên SkinSyntax nào.'], 202);
            return;
        }
        $eventName = strtolower(trim((string)($event['event'] ?? '')));
        if ($eventName !== 'egress_ended') {
            $this->liveJson(['ok' => true, 'event' => $eventName, 'live_id' => (string)$live['id']], 200);
            return;
        }
        $result = $this->syncLiveRecording($model, $live, $info);
        $this->liveJson([
            'ok' => true,
            'live_id' => (string)$live['id'],
            'recording_status' => (string)($result['live']['recording_status'] ?? ($result['status'] ?? 'processing')),
            'recording_available' => !empty($result['available'])
        ], !empty($result['available']) || ($result['status'] ?? '') === 'failed' ? 200 : 202);
    }

    public function apiLiveRecordingStatus(): void {
        while (ob_get_level() > 0) @ob_end_clean();
        $liveId = trim((string)($_GET['id'] ?? $_GET['live_id'] ?? ''));
        if ($liveId === '') { $this->liveJson(['ok' => false, 'message' => 'Thiếu mã phiên livestream.'], 422); return; }
        global $db;
        $model = new PhienLive($db ?? $this->pdo);
        $live = $model->findById($liveId);
        if (!$live || !$this->canViewLive($live)) { $this->liveJson(['ok' => false, 'message' => 'Phiên livestream không tồn tại.'], 404); return; }
        if (in_array(($live['recording_status'] ?? ''), ['recording', 'processing'], true)) {
            $live = $this->syncLiveRecording($model, $live)['live'] ?? $live;
        }
        $check = $this->recordingAvailability($model, $live);
        $available = !empty($check['available']);
        $this->liveJson([
            'ok' => true,
            'live_id' => (string)$live['id'],
            'recording_status' => $available ? 'replay_ready' : (string)($live['recording_status'] ?? 'not_started'),
            'recording_available' => $available,
            'recording_url' => $available ? $this->recordingPlaybackUrl((string)$live['id']) : '',
            'recording_mime' => $available ? (string)($check['meta']['mime'] ?? $live['recording_mime'] ?? '') : '',
            'recording_size' => $available ? (int)($check['meta']['size'] ?? $live['recording_size'] ?? 0) : 0,
            'recording_duration' => (int)($live['recording_duration'] ?? 0),
            'recording_error' => (string)($live['recording_error'] ?? '')
        ]);
    }

    public function apiLiveRecording(): void {
        $liveId = trim((string)($_GET['id'] ?? $_GET['live_id'] ?? ''));
        if ($liveId === '') { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo 'Bản ghi không khả dụng'; return; }
        if (!$this->validRecordingPlaybackSignature($liveId)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            echo 'Bản ghi không khả dụng';
            return;
        }
        global $db;
        $model = new PhienLive($db ?? $this->pdo);
        $live = $model->findById($liveId);
        if (!$live || !$this->canViewLive($live)) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo 'Bản ghi không khả dụng'; return; }
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        if (in_array(($live['recording_status'] ?? ''), ['recording', 'processing'], true)) $live = $this->syncLiveRecording($model, $live)['live'] ?? $live;
        $check = $this->recordingAvailability($model, $live);
        if (empty($check['available'])) {
            http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); echo 'Bản ghi không khả dụng'; return;
        }
        while (ob_get_level() > 0) @ob_end_clean();
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $range = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));
        if (($live['recording_storage'] ?? '') !== 'local' && $this->localRecordingPath($live) === null) {
            $key = $this->recordingObjectKey($live);
            if ($key === null) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo 'Bản ghi không khả dụng'; return; }
            $service = LiveKitEgressService::forRecording($live);
            if (($live['recording_storage'] ?? '') === 'r2_browser' && ($live['quyen_xem'] ?? 'public') !== 'private' && $method === 'GET') {
                $direct = $service->signBrowserObject('GET', $key);
                if ($direct !== null) {
                    header('Cache-Control: private, no-store');
                    header('Referrer-Policy: no-referrer');
                    header('Location: ' . $direct, true, 307);
                    return;
                }
            }
            $result = $service->streamObject($key, $method === 'HEAD' ? 'HEAD' : 'GET', $range !== '' ? $range : null,
                static function (int $status, array $headers): void {
                    http_response_code($status);
                    foreach (['content-type', 'content-length', 'content-range', 'accept-ranges', 'etag', 'last-modified', 'content-disposition'] as $key) {
                        if (isset($headers[$key])) header(ucwords(str_replace('-', '-', $key), '-') . ': ' . $headers[$key], true);
                    }
                    if (!isset($headers['content-type'])) header('Content-Type: video/mp4');
                    if (!isset($headers['accept-ranges'])) header('Accept-Ranges: bytes');
                    header('Cache-Control: private, no-store');
                }, static function (string $chunk): int { echo $chunk; flush(); return strlen($chunk); });
            if (empty($result['ok']) && !headers_sent()) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo 'Bản ghi không khả dụng'; }
            return;
        }
        $path = $this->localRecordingPath($live);
        $size = (int)@filesize((string)$path);
        $mime = (string)($check['meta']['mime'] ?? $live['recording_mime'] ?? 'video/mp4');
        $start = 0; $end = max(0, $size - 1); $partial = false;
        if ($range !== '' && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m)) {
            if ($m[1] === '' && $m[2] !== '') $start = max(0, $size - (int)$m[2]);
            else { $start = (int)$m[1]; if ($m[2] !== '') $end = min($end, (int)$m[2]); }
            if ($start > $end || $start >= $size) { http_response_code(416); header('Content-Range: bytes */' . $size); return; }
            $partial = true;
        }
        http_response_code($partial ? 206 : 200);
        header('Content-Type: ' . $mime);
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . (string)($end - $start + 1));
        if ($partial) header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        header('Cache-Control: private, no-store');
        if ($method === 'HEAD') return;
        $fh = @fopen((string)$path, 'rb');
        if (!$fh) { http_response_code(404); return; }
        fseek($fh, $start); $remaining = $end - $start + 1;
        while ($remaining > 0 && !feof($fh)) { $chunk = fread($fh, min(1024 * 1024, $remaining)); if ($chunk === false || $chunk === '') break; echo $chunk; $remaining -= strlen($chunk); flush(); }
        fclose($fh);
    }

    public function apiLiveProducts(): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

        global $db;
        $mongoDb = $db ?? $this->pdo;

        $roomId = trim((string)($_GET['id'] ?? $_GET['room_id'] ?? $_GET['room'] ?? ''));
        if ($roomId === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Thiếu mã phiên livestream.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        require_once __DIR__ . '/../models/PhienLive.php';
        $phienLiveModel = new PhienLive($mongoDb);
        $live = $phienLiveModel->findById($roomId);

        if (!$live || !$this->canViewLive($live)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'message' => 'Phiên Live không tồn tại']);
            exit;
        }

        if (isset($_GET['cover'])) {
            $key = (string)($live['thumbnail'] ?? '');
            if (!preg_match('~^uploads/live_thumbnails/([a-f0-9]{32}\.(jpg|png|webp))$~D', $key, $cover)
                || $_GET['cover'] !== $cover[1]) {
                http_response_code(404);
                return;
            }
            $path = dirname(__DIR__, 2) . '/public/' . $key;
            if (!is_file($path) || !is_readable($path)) {
                http_response_code(404);
                return;
            }
            header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$cover[2]]);
            header('X-Content-Type-Options: nosniff');
            readfile($path);
            return;
        }

        $detailId = trim((string)($_GET['product_detail'] ?? ''));
        if ($detailId !== '') {
            $ids = array_map('strval', array_column($live['danh_sach_deal'], 'ma_san_pham'));
            $ids[] = (string)($live['ma_san_pham_ghim'] ?? '');
            $product = in_array($detailId, $ids, true) ? (new SanPham($mongoDb))->findById($detailId, true) : null;
            if (!$product) {
                $this->liveJson(['ok' => false], 404);
                return;
            }
            $details = [];
            foreach (['mo_ta' => 'Mô tả', 'thanh_phan_day_du' => 'Thành phần', 'hdsd' => 'Cách dùng', 'xuat_xu' => 'Xuất xứ'] as $field => $label) {
                $raw = $product[$field] ?? ($field === 'thanh_phan_day_du' ? ($product['thanh_phan_full'] ?? $product['thanh_phan_chinh'] ?? '') : '');
                if (is_iterable($raw)) {
                    $items = is_array($raw) ? $raw : iterator_to_array($raw);
                    $raw = LiveText::itemText($items) ?: implode(', ', array_filter(array_map(
                        static fn($item) => LiveText::itemText(is_object($item) ? (array)$item : $item), $items
                    )));
                }
                $formatted = preg_replace('~<br\s*/?>|</(?:p|li|div)>~i', "\n", LiveText::itemText($raw));
                $value = html_entity_decode(strip_tags($formatted), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (trim($value) !== '') $details[] = ['label' => $label, 'text' => trim($value)];
            }
            $this->liveJson(['ok' => true, 'details' => $details]);
            return;
        }
        if (in_array(($live['recording_status'] ?? ''), ['recording', 'processing'], true)) {
            $live = $this->syncLiveRecording($phienLiveModel, $live)['live'] ?? $live;
        }
        $recordingCheck = $this->recordingAvailability($phienLiveModel, $live);
        $recordingAvailable = !empty($recordingCheck['available']);

        $spModel = new SanPham($mongoDb);
        $pinnedProduct = null;
        if (!empty($live['ma_san_pham_ghim'])) {
            $pinnedProduct = $spModel->findById($live['ma_san_pham_ghim'], true);
        }
        $now = time();
        $deals = $live['danh_sach_deal'];
        $activeOffers = LiveOffer::openDeals($live, $now);
        $activeIds = array_fill_keys(array_column($activeOffers, 'deal_id'), true);
        $dealProducts = $spModel->findManyByIds(array_column($deals, 'ma_san_pham'));
        $publicDeals = [];
        foreach ($deals as $deal) {
            $id = (string)($deal['ma_san_pham'] ?? '');
            if ($id === '' || !isset($dealProducts[$id]) || !$spModel->isProductAvailable($dealProducts[$id])) continue;
            $publicDeals[] = [
                'id' => (string)($deal['deal_id'] ?? ''), 'product_id' => $id,
                'name' => (string)($dealProducts[$id]['ten_san_pham'] ?? ''),
                'brand' => (string)($dealProducts[$id]['thuong_hieu'] ?? ''),
                'image' => resolve_image_url(product_image_source($dealProducts[$id])),
                'original_price' => (float)($dealProducts[$id]['gia_ban'] ?? 0),
                'price' => (float)($deal['gia_uu_dai_live'] ?? 0),
                'limit' => (int)($deal['so_luong_kho_deal'] ?? 0),
                'stock' => $spModel->getProductStock($dealProducts[$id]),
                'ends_at' => (int)($deal['ends_at'] ?? 0),
                'available_now' => $live['status'] === 'live' && isset($activeIds[(string)($deal['deal_id'] ?? '')]),
            ];
        }

        $pinStartedAt = strtotime((string)($live['deal_bat_dau'] ?? '')) ?: 0;
        $pinEndsAt = strtotime((string)($live['deal_ket_thuc'] ?? '')) ?: 0;
        $pinWaiting = !empty($live['pin_waiting_for_live']);
        $pinUnlimited = !empty($live['ma_san_pham_ghim']) && !$pinWaiting && $pinEndsAt === 0;
        $pinActive = !empty($live['ma_san_pham_ghim']) && ($pinWaiting || $pinUnlimited || $pinEndsAt > $now);
        $countdownSeconds = $pinActive && $pinEndsAt > 0 ? max(0, $pinEndsAt - $now) : 0;

        $livePrice = (float)($live['gia_uu_dai_live'] ?? ($pinnedProduct['gia_ban'] ?? 0));
        $originalPrice = (float)($pinnedProduct['gia_ban'] ?? $livePrice);
        $marketPrice = (float)($pinnedProduct['gia_thi_truong'] ?? 0);
        
        $discountPercent = 0;
        if ($marketPrice > $livePrice && $marketPrice > 0) {
            $discountPercent = round((($marketPrice - $livePrice) / $marketPrice) * 100);
        }

        echo json_encode([
            'ok' => true,
            'data' => [
                'live_id' => (string)$live['id'],
                'title' => (string)$live['tieu_de'],
                'status' => (string)($live['status'] ?? 'scheduled'),
                'bat_ai_cohost' => $live['bat_ai_cohost'],
                'stream_source' => (string)($live['stream_source'] ?? ''),
                'streamer_avatar' => account_avatar_url([
                    'avatar_key' => $live['publisher_avatar_key'] ?? '',
                    'avatar_version' => $live['publisher_avatar_version'] ?? '',
                ]),
                'syna_queue' => current_role() === 'admin' && ($_GET['queue'] ?? '') === '1' ? LiveSyna::queued($live['id']) : null,
                'syna_limit' => current_role() === 'admin' && ($_GET['queue'] ?? '') === '1' ? LiveSyna::roomLimit() : null,
                'recording_url' => $recordingAvailable ? $this->recordingPlaybackUrl((string)$live['id']) : '',
                'recording_available' => $recordingAvailable,
                'recording_status' => (string)($live['recording_status'] ?? 'not_started'),
                'recording_mime' => $recordingAvailable ? (string)($recordingCheck['meta']['mime'] ?? $live['recording_mime'] ?? '') : '',
                'recording_size' => $recordingAvailable ? (int)($recordingCheck['meta']['size'] ?? $live['recording_size'] ?? 0) : 0,
                'recording_duration' => (int)($live['recording_duration'] ?? 0),
                'recording_error' => (string)($live['recording_error'] ?? ''),
                'active_voucher' => $live['active_voucher'] ?? null,
                'deals' => $publicDeals,
                'server_time' => $now,
                'pinned_product_id' => $pinActive ? (string)$live['ma_san_pham_ghim'] : '',
                'expired_pinned_product_id' => !$pinActive ? (string)($live['ma_san_pham_ghim'] ?? '') : '',
                'pin_started_at' => $pinStartedAt,
                'pin_ends_at' => $pinEndsAt,
                'pin_duration_minutes' => (int)($live['pin_duration_minutes'] ?? 0),
                'pin_waiting_for_live' => $pinWaiting,
                'pin_unlimited' => $pinUnlimited,
                'pin_active' => $pinActive,
                'gia_uu_dai_live' => $livePrice,
                'gia_ban_goc' => $originalPrice,
                'gia_thi_truong' => $marketPrice,
                'discount_percent' => $discountPercent,
                'countdown_seconds' => $countdownSeconds,
                'pinned_product' => $pinnedProduct && $pinActive ? [
                    'ma_san_pham' => (string)($pinnedProduct['ma_san_pham'] ?? ''),
                    'ten_san_pham' => (string)($pinnedProduct['ten_san_pham'] ?? ''),
                    'thuong_hieu' => (string)($pinnedProduct['thuong_hieu'] ?? 'SkinSyntax'),
                    'deal_limit' => (int)($live['so_luong_kho_deal'] ?? 0),
                    'link_hinh_anh' => resolve_image_url((string)($pinnedProduct['link_hinh_anh'] ?? '')),
                    'so_luong_ton_kho' => isset($pinnedProduct['so_luong_ton_kho']) && $pinnedProduct['so_luong_ton_kho'] !== '' ? (int)$pinnedProduct['so_luong_ton_kho'] : null,
                    'trang_thai_kho' => (string)($pinnedProduct['trang_thai_kho'] ?? 'con_hang')
                ] : null
            ]
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function adminLivePinProduct(): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!$this->livePost()) return;

        $role = current_role();
        $liveId = trim((string)($_POST['live_id'] ?? $_GET['live_id'] ?? $_POST['id'] ?? $_GET['id'] ?? ''));
        $productId = trim((string)($_POST['product_id'] ?? $_GET['product_id'] ?? $_POST['ma_san_pham'] ?? $_GET['ma_san_pham'] ?? ''));
        $livePrice = isset($_POST['gia_uu_dai_live']) ? (float)$_POST['gia_uu_dai_live'] : (isset($_GET['gia_uu_dai_live']) ? (float)$_GET['gia_uu_dai_live'] : null);
        $durationRaw = trim((string)($_POST['duration_minutes'] ?? $_GET['duration_minutes'] ?? '15'));
        $durationMinutes = $durationRaw === '0' ? 0 : min(240, max(5, (int)$durationRaw));
        $dealStock = (int)($_POST['so_luong_kho_deal'] ?? $_GET['so_luong_kho_deal'] ?? 0);

        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (!empty($_POST['ajax']) || !empty($_GET['ajax']));

        $targetUrl = BASE_URL . '/index.php?r=live' . ($liveId !== '' ? '&id=' . urlencode($liveId) : '');

        if (!in_array($role, ['admin', 'nhanvien'], true)) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'message' => 'Bạn không có quyền thực hiện thao tác này'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            set_flash('error', 'Bạn không có quyền thực hiện thao tác này');
            header('Location: ' . $targetUrl);
            exit;
        }

        if ($liveId === '' || $productId === '' || $dealStock < 1) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'message' => 'Vui lòng chọn phiên, sản phẩm và nhập số lượng bán tối đa.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            set_flash('error', 'Vui lòng chọn phiên, sản phẩm và nhập số lượng bán tối đa.');
            header('Location: ' . $targetUrl);
            exit;
        }

        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/PhienLive.php';
        $phienLiveModel = new PhienLive($mongoDb);

        $targetLive = $phienLiveModel->getLiveById($liveId);
        if (!$targetLive || !$this->liveAudience($targetLive)['pin']) {
            $this->liveJson(['ok' => false, 'message' => 'Bạn chưa được phân công quản lý sản phẩm của phiên này.'], 403);
            return;
        }
        $st = (string)($targetLive['status'] ?? 'ready');

        if (in_array($st, ['ended', 'replay_ready', 'recording_failed'], true)) {
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'message' => 'Phiên LiveStream này đã KẾT THÚC. Không thể ghim sản phẩm mới!'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            set_flash('error', 'Phiên LiveStream này đã KẾT THÚC. Không thể ghim sản phẩm mới!');
            header('Location: ' . $targetUrl);
            exit;
        }

        $ok = $phienLiveModel->ghimSanPham($liveId, $productId, $livePrice, $durationMinutes, $dealStock);
        $pin = $ok ? $phienLiveModel->findById($liveId) : null;
        $pinWaiting = !empty($pin['pin_waiting_for_live']);
        $pinMessage = $pinWaiting ? 'Đã ghim sản phẩm. Thời gian ưu đãi bắt đầu khi lên sóng.'
            : ($durationMinutes > 0 ? "Đã ghim sản phẩm #{$productId} trong {$durationMinutes} phút." : "Đã ghim sản phẩm #{$productId} không giới hạn thời gian.");

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => $ok,
                'message' => $ok ? $pinMessage : 'Không thể chọn sản phẩm',
                'live_id' => $liveId,
                'pinned_product_id' => $productId,
                'gia_uu_dai_live' => $livePrice,
                'pin_duration_minutes' => $durationMinutes,
                'pin_waiting_for_live' => $pinWaiting,
                'pin_started_at' => strtotime((string)($pin['deal_bat_dau'] ?? '')) ?: 0,
                'pin_ends_at' => strtotime((string)($pin['deal_ket_thuc'] ?? '')) ?: 0,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        set_flash($ok ? 'success' : 'error', $ok ? $pinMessage : 'Không thể chọn sản phẩm');
        header('Location: ' . $targetUrl);
        exit;
    }

    public function apiUploadLiveRecording(): void {
        if (!$this->livePost()) return;
        global $db;
        $model = new PhienLive($db ?? $this->pdo);
        $room = $model->findById(trim((string)($_POST['live_id'] ?? '')));
        if (!$room || !$this->liveAudience($room)['publish'] || ($room['recording_storage'] ?? '') === 'r2_browser' || !empty($room['egress_id'])) {
            $this->liveJson(['ok' => false, 'message' => 'Bạn chưa được phân công lưu bản ghi phiên này.'], 403);
            return;
        }
        if ($room['status'] === 'replay_ready') {
            $available = $this->recordingAvailability($model, $room);
            if (!empty($available['available'])) {
                $this->liveJson(['ok' => true, 'url' => $this->recordingPlaybackUrl((string)$room['id'])]);
            } else {
                $this->liveJson(['ok' => false, 'message' => 'Bản ghi không khả dụng.'], 404);
            }
            return;
        }
        // Keep the upstream incremental-upload contract behind ownership and CSRF guards.
        if (isset($_POST['upload_id'])) {
            if ((string)($_POST['final'] ?? '') === '1' && !in_array($room['status'], ['ended', 'recording_failed'], true)) {
                $this->liveJson(['ok' => false, 'message' => 'Kết thúc phiên trước khi hoàn tất bản ghi.'], 409);
                return;
            }
            $this->handleChunkedRecordingUpload();
            return;
        }
        if (!in_array($room['status'], ['ended', 'recording_failed'], true)) {
            $this->liveJson(['ok' => false, 'message' => 'Phiên phải kết thúc trước khi tải bản ghi.'], 409);
            return;
        }
        $file = $_FILES['video_blob'] ?? [];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) ||
            ($file['size'] ?? 0) < 1 || $file['size'] > 1024 * 1024 * 1024) {
            $this->liveJson(['ok' => false, 'message' => 'Tệp bản ghi trống hoặc vượt mức tải lên.'], 422);
            return;
        }
        $uploadId = (string)($_POST['recording_id'] ?? '');
        if ($uploadId === '') {
            $this->storeRecording($model, $room['id'], $file['tmp_name'], (int)$file['size']);
            return;
        }
        $partSize = 4 * 1024 * 1024;
        $index = filter_var($_POST['part_index'] ?? '', FILTER_VALIDATE_INT);
        $count = filter_var($_POST['part_count'] ?? '', FILTER_VALIDATE_INT);
        if (!preg_match('/^[a-z0-9_-]{12,80}$/iD', $uploadId) || $index === false || $count === false ||
            $count < 1 || $count > 256 || $index < 0 || $index >= $count ||
            $file['size'] > $partSize || ($index !== $count - 1 && $file['size'] !== $partSize)) {
            $this->liveJson(['ok' => false, 'message' => 'Phần bản ghi không hợp lệ.'], 422);
            return;
        }
        $directory = sys_get_temp_dir() . '/skinsyntax-recording-parts';
        if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
            $this->liveJson(['ok' => false, 'message' => 'Không mở được thư mục ghép bản ghi.'], 503);
            return;
        }
        $key = hash('sha256', $_SERVER['DOCUMENT_ROOT'] . ':' . $room['id'] . ':' . session_id() . ':' . $uploadId);
        $path = $directory . '/' . $key . '.part';
        $dest = @fopen($path, 'c+b');
        if (!$dest || !flock($dest, LOCK_EX)) {
            if ($dest) fclose($dest);
            $this->liveJson(['ok' => false, 'message' => 'Không thể ghi phần bản ghi.'], 503);
            return;
        }
        $completed = false;
        try {
            $start = $index * $partSize;
            $bytes = fstat($dest)['size'];
            if ($bytes === $start) {
                $source = fopen($file['tmp_name'], 'rb');
                if (!$source || fseek($dest, $start) !== 0) throw new RuntimeException('Cannot read recording part');
                try {
                    if (stream_copy_to_stream($source, $dest) !== (int)$file['size'] || !fflush($dest)) {
                        ftruncate($dest, $start);
                        throw new RuntimeException('Cannot append recording part');
                    }
                } finally {
                    fclose($source);
                }
            } elseif ($bytes < $start + $file['size'] || fseek($dest, $start) !== 0 ||
                hash('sha256', fread($dest, $file['size'])) !== hash_file('sha256', $file['tmp_name'])) {
                $this->liveJson(['ok' => false, 'message' => 'Phần bản ghi bị thiếu hoặc đã thay đổi.'], 409);
                return;
            }
            if ($index < $count - 1) {
                $this->liveJson(['ok' => true]);
                return;
            }
            $completeSize = $start + $file['size'];
            if (fstat($dest)['size'] !== $completeSize) {
                $this->liveJson(['ok' => false, 'message' => 'Độ dài bản ghi không khớp.'], 409);
                return;
            }
            $completed = $this->storeRecording($model, $room['id'], $path, $completeSize, $dest);
        } catch (Throwable $e) {
            $this->liveJson(['ok' => false, 'message' => 'Không thể ghép bản ghi.'], 503);
        } finally {
            flock($dest, LOCK_UN);
            fclose($dest);
            if ($completed) unlink($path);
        }
    }

    private function storeRecording(PhienLive $model, string $room, string $source, int $size, $parts = null): bool {
        if ($parts) {
            rewind($parts);
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer(fread($parts, min($size, 32768)));
        } else $mime = mime_content_type($source);
        $extension = ['video/webm' => 'webm', 'video/mp4' => 'mp4', 'video/ogg' => 'ogv'][$mime] ?? null;
        if (!$extension) {
            $model->failRecording($room, 'Không nhận dạng được định dạng video.');
            $this->liveJson(['ok' => false, 'message' => 'Chỉ chấp nhận bản ghi WebM, MP4 hoặc OGG.'], 415);
            return false;
        }
        $directory = rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/\\') . '/uploads/live_recordings';
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            $this->liveJson(['ok' => false, 'message' => 'Không mở được thư mục lưu bản ghi.'], 503);
            return false;
        }
        $filename = 'live_rec_' . bin2hex(random_bytes(16)) . '.' . $extension;
        $target = $directory . '/' . $filename;
        if ($parts) {
            rewind($parts);
            $output = @fopen($target, 'xb');
            $saved = $output && stream_copy_to_stream($parts, $output) === $size;
            if ($output) fclose($output);
        } else $saved = move_uploaded_file($source, $target);
        if (!$saved) {
            if (is_file($target)) unlink($target);
            $this->liveJson(['ok' => false, 'message' => 'Không thể lưu tệp bản ghi.'], 503);
            return false;
        }
        $relativePath = 'uploads/live_recordings/' . $filename;
        $url = $this->recordingPlaybackUrl($room);
        if (!$model->saveRecording($room, $url, $mime, $size, [
            'verified' => true,
            'recording_file_path' => $relativePath,
            'recording_storage' => 'local',
            'recording_ended_at' => time()
        ])) {
            unlink($target);
            $this->liveJson(['ok' => false, 'message' => 'Không lưu được thông tin bản ghi.'], 503);
            return false;
        }
        $this->liveJson(['ok' => true, 'url' => $url]);
        return true;
    }


    /**
     * Chunked append upload for live recordings (called from apiUploadLiveRecording
     * when POST upload_id is present). Chunks must arrive in order (seq 0,1,2...).
     */
    private function handleChunkedRecordingUpload(): void {
        $reply = static function (int $code, array $body): void {
            http_response_code($code);
            echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        };

        $liveId = trim((string)($_POST['live_id'] ?? $_GET['live_id'] ?? ''));
        $uploadId = trim((string)($_POST['upload_id'] ?? ''));
        $seqRaw = (string)($_POST['seq'] ?? '');
        $finalRaw = (string)($_POST['final'] ?? '');
        if ($liveId === '' || !preg_match('/^[A-Za-z0-9-]{8,64}$/', $uploadId)
            || !preg_match('/^\d+$/', $seqRaw) || !in_array($finalRaw, ['0', '1'], true)) {
            $reply(422, ['ok' => false, 'message' => 'Tham số upload bản ghi không hợp lệ.']);
        }
        $seq = (int)$seqRaw;
        $final = $finalRaw === '1';

        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/PhienLive.php';
        $model = new PhienLive($mongoDb);
        $live = $model->findById($liveId);
        if (!$live) {
            $reply(404, ['ok' => false, 'message' => 'Phiên livestream không tồn tại.']);
        }
        // failRecording() sets trang_thai=recording_failed, which would end a stream that is
        // still on air. Mid-stream chunk errors only fail this request; the client then
        // finalizes with what the server already has once the host ends the session.
        $failRec = static function (string $message) use ($final, $model, $liveId): void {
            if ($final) $model->failRecording($liveId, $message);
        };
        // A retried final call after a successful finalize must stay idempotent.
        if ($final && ($live['status'] ?? '') === 'replay_ready') {
            $available = $this->recordingAvailability($model, $live);
            if (!empty($available['available'])) {
                $reply(200, ['ok' => true, 'url' => $this->recordingPlaybackUrl((string)$live['id']), 'message' => 'Bản ghi đã được lưu trước đó.']);
            }
            $reply(404, ['ok' => false, 'message' => 'Bản ghi không khả dụng.']);
        }

        $file = $_FILES['video_blob'] ?? null;
        $fileError = $file ? (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($file && !in_array($fileError, [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], true)) {
            $reply(422, ['ok' => false, 'message' => 'Upload thất bại với mã lỗi ' . $fileError]);
        }
        $hasChunk = $file && $fileError === UPLOAD_ERR_OK && (int)($file['size'] ?? 0) > 0;
        if (!$hasChunk && !$final) {
            $reply(422, ['ok' => false, 'message' => 'Thiếu dữ liệu video của đoạn recording.']);
        }

        $baseDir = rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/\\') . '/uploads/live_recordings';
        $tmpDir = sys_get_temp_dir() . '/skinsyntax-live-recording-chunks';
        if (!is_dir($tmpDir)) @mkdir($tmpDir, 0700, true);
        if (!is_dir($baseDir)) @mkdir($baseDir, 0755, true);
        $safeLiveId = preg_replace('/[^A-Za-z0-9_-]/', '', $liveId);
        $stem = $tmpDir . '/' . hash('sha256', $_SERVER['DOCUMENT_ROOT'] . ':' . $live['id'] . ':' . session_id() . ':' . $uploadId);
        $partPath = $stem . '.part';
        $metaPath = $stem . '.json';
        $maxTotal = 2 * 1024 * 1024 * 1024;

        $metaFh = @fopen($metaPath, 'c+');
        if (!$metaFh || !flock($metaFh, LOCK_EX)) {
            if ($metaFh) fclose($metaFh);
            $failRec('Không thể khóa file tạm của recording.');
            $reply(500, ['ok' => false, 'message' => 'Không thể ghi file tạm recording.']);
        }
        $release = static function () use ($metaFh): void {
            flock($metaFh, LOCK_UN);
            fclose($metaFh);
        };
        $meta = json_decode((string)stream_get_contents($metaFh), true);
        if (!is_array($meta)) $meta = ['next_seq' => 0, 'bytes' => 0, 'mime' => ''];
        $nextSeq = (int)($meta['next_seq'] ?? 0);

        if ($seq > $nextSeq) {
            $release();
            $reply(409, ['ok' => false, 'code' => 'out_of_order', 'expected' => $nextSeq, 'message' => 'Đoạn recording không đúng thứ tự.']);
        }

        if ($seq === $nextSeq && $hasChunk) {
            if ($seq === 0) {
                $mime = function_exists('mime_content_type') ? (string)(mime_content_type($file['tmp_name']) ?: $file['type']) : (string)$file['type'];
                $mimeBase = strtolower(trim(explode(';', $mime)[0]));
                if (!in_array($mimeBase, ['video/webm', 'video/mp4', 'video/ogg'], true)) {
                    $release();
                    @unlink($metaPath);
                    @unlink($partPath);
                    $failRec('Định dạng recording không được hỗ trợ: ' . $mimeBase);
                    $reply(415, ['ok' => false, 'message' => 'Chỉ chấp nhận recording WebM, MP4 hoặc OGG.']);
                }
                $meta['mime'] = $mimeBase;
            }
            $size = (int)$file['size'];
            if ((int)($meta['bytes'] ?? 0) + $size > $maxTotal) {
                $release();
                @unlink($metaPath);
                @unlink($partPath);
                $failRec('Bản ghi vượt quá giới hạn 2 GB.');
                $reply(413, ['ok' => false, 'message' => 'Bản ghi vượt quá giới hạn 2 GB.']);
            }
            $in = @fopen($file['tmp_name'], 'rb');
            $out = @fopen($partPath, 'ab');
            $copied = ($in && $out) ? stream_copy_to_stream($in, $out) : false;
            if ($in) fclose($in);
            if ($out) fclose($out);
            if ($copied === false || $copied !== $size) {
                $release();
                $failRec('Không thể ghi đoạn recording vào vùng lưu trữ tạm.');
                $reply(500, ['ok' => false, 'message' => 'Không thể ghi đoạn recording.']);
            }
            $meta['bytes'] = (int)($meta['bytes'] ?? 0) + $size;
            $meta['next_seq'] = $nextSeq + 1;
            ftruncate($metaFh, 0);
            rewind($metaFh);
            fwrite($metaFh, json_encode($meta));
            fflush($metaFh);
        }
        // seq < next_seq: idempotent retry, nothing appended.

        if (!$final) {
            $release();
            $reply(200, ['ok' => true, 'seq' => $seq, 'next_seq' => (int)($meta['next_seq'] ?? 0)]);
        }

        $totalBytes = (int)($meta['bytes'] ?? 0);
        if ($totalBytes <= 0 || !is_file($partPath)) {
            $release();
            @unlink($metaPath);
            @unlink($partPath);
            $failRec('Không có dữ liệu video được ghi.');
            $reply(422, ['ok' => false, 'message' => 'Không có dữ liệu video được ghi.']);
        }

        $mimeBase = (string)($meta['mime'] ?? 'video/webm');
        $ext = $mimeBase === 'video/mp4' ? 'mp4' : ($mimeBase === 'video/ogg' ? 'ogv' : 'webm');
        $filename = 'live_rec_' . $safeLiveId . '_' . time() . '.' . $ext;
        $targetPath = $baseDir . '/' . $filename;
        if (!@rename($partPath, $targetPath)) {
            $release();
            $failRec('Không thể lưu file recording vào vùng lưu trữ bền vững.');
            $reply(500, ['ok' => false, 'message' => 'Không thể hoàn tất file video đã quay']);
        }
        $release();
        @unlink($metaPath);

        $relativePath = 'uploads/live_recordings/' . $filename;
        $publicUrl = $this->recordingPlaybackUrl($liveId);
        $saved = $model->saveRecording($liveId, $publicUrl, $mimeBase, $totalBytes, [
            'verified' => true,
            'recording_file_path' => $relativePath,
            'recording_storage' => 'local',
            'recording_ended_at' => time()
        ]);
        if (!$saved) {
            @unlink($targetPath);
            $reply(503, ['ok' => false, 'message' => 'Không lưu được thông tin bản ghi.']);
        }
        $reply(200, [
            'ok' => true,
            'url' => $publicUrl,
            'message' => 'Đã tự động lưu bản ghi video Livestream thành công!'
        ]);
    }

    public function adminLiveAddDeal(): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!$this->livePost()) return;

        $role = current_role();
        if (!in_array($role, ['admin', 'nhanvien'], true)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Bạn không có quyền thực hiện thao tác này']);
            exit;
        }

        $liveId = trim((string)($_POST['live_id'] ?? $_GET['live_id'] ?? ''));
        $productId = trim((string)($_POST['product_id'] ?? $_GET['product_id'] ?? ''));
        $price = (float)($_POST['gia_uu_dai_live'] ?? $_GET['gia_uu_dai_live'] ?? 0);
        $qty = (int)($_POST['so_luong_kho_deal'] ?? 0);
        $start = trim((string)($_POST['khung_gio_bat_dau'] ?? date('H:i')));
        $end = trim((string)($_POST['khung_gio_ket_thuc'] ?? date('H:i', strtotime('+30 minutes'))));
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || !empty($_POST['ajax']);

        if ($liveId === '' || $productId === '' || $qty < 1 || $price <= 0) {
            if ($isAjax) {
                $this->liveJson(['ok' => false, 'message' => 'Hãy chọn sản phẩm, nhập giá Live và số lượng bán hợp lệ.'], 422);
                return;
            }
            set_flash('error', 'Vui lòng chọn phiên, sản phẩm và nhập số lượng bán tối đa.');
            header('Location: ' . BASE_URL . '/index.php?r=admin_lives');
            exit;
        }

        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/PhienLive.php';
        $phienLiveModel = new PhienLive($mongoDb);

        $live = $phienLiveModel->findById($liveId);
        if (!$live || !$this->liveAudience($live)['pin']) {
            $this->liveJson(['ok' => false, 'message' => 'Bạn chưa được phân công quản lý sản phẩm của phiên này.'], 403);
            return;
        }
        require_once __DIR__ . '/../models/SanPham.php';
        $catalog = new SanPham($mongoDb);
        $product = $catalog->findById($productId, true);
        $stock = $product ? $catalog->getProductStock($product) : null;
        if (!$product || !$catalog->isProductAvailable($product) || ($stock !== null && $qty > $stock)) {
            $this->liveJson(['ok' => false, 'message' => 'Sản phẩm không còn bán hoặc số lượng Live vượt tồn kho hiện tại.'], 422);
            return;
        }
        $ok = $phienLiveModel->themDealSanPham($liveId, [
            'ma_san_pham' => $productId,
            'gia_uu_dai_live' => $price,
            'so_luong_kho_deal' => $qty,
            'khung_gio_bat_dau' => $start,
            'khung_gio_ket_thuc' => $end,
            'starts_at' => isset($_POST['duration_minutes']) ? time() : ($start !== '' ? (strtotime($start) ?: 0) : 0),
            'ends_at' => isset($_POST['duration_minutes'])
                ? ((int)$_POST['duration_minutes'] === 0 ? 0 : time() + min(240, max(5, (int)$_POST['duration_minutes'])) * 60)
                : ($end !== '' ? (strtotime($end . ((strcmp($end, $start) < 0) ? ' +1 day' : '')) ?: 0) : 0),
            'trang_thai' => 'sap_dien_ra'
        ]);

        if ($isAjax) {
            $this->liveJson([
                'ok' => $ok,
                'message' => $ok ? 'Đã thêm sản phẩm vào phiên phát.' : 'Không thể thêm sản phẩm.',
                'product' => $ok ? [
                    'id' => $productId,
                    'name' => (string)($product['ten_san_pham'] ?? ''),
                    'brand' => (string)($product['thuong_hieu'] ?? ''),
                    'image' => resolve_image_url(product_image_source($product)),
                    'original_price' => (float)($product['gia_ban'] ?? 0),
                    'live_price' => $price,
                    'stock' => $stock,
                    'deal_limit' => $qty,
                ] : null,
            ], $ok ? 200 : 422);
            return;
        }

        $redirectUrl = !empty($_POST['redirect_live']) ? (BASE_URL . '/index.php?r=live&id=' . urlencode($liveId)) : (BASE_URL . '/index.php?r=admin_lives');
        set_flash($ok ? 'success' : 'error', $ok ? 'Đã thêm sản phẩm ưu đãi mới vào phiên phát!' : 'Không thể thêm sản phẩm');
        header('Location: ' . $redirectUrl);
        exit;
    }


    public function adminLiveDeleteDeal(): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!$this->livePost()) return;

        $role = current_role();
        if (!in_array($role, ['admin', 'nhanvien'], true)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Bạn không có quyền thực hiện thao tác này']);
            exit;
        }

        $liveId = trim((string)($_POST['live_id'] ?? $_GET['live_id'] ?? ''));
        $dealId = trim((string)($_POST['deal_id'] ?? $_GET['deal_id'] ?? ''));
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || !empty($_POST['ajax']);

        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/PhienLive.php';
        $phienLiveModel = new PhienLive($mongoDb);

        $live = $phienLiveModel->findById($liveId);
        if (!$live || !$this->liveAudience($live)['pin']) {
            $this->liveJson(['ok' => false, 'message' => 'Bạn chưa được phân công quản lý sản phẩm của phiên này.'], 403);
            return;
        }
        $ok = $phienLiveModel->xoaDealSanPham($liveId, $dealId);

        if ($isAjax) {
            $this->liveJson(['ok' => $ok, 'message' => $ok ? 'Đã xóa sản phẩm khỏi phiên phát.' : 'Không thể xóa deal.'], $ok ? 200 : 422);
            return;
        }

        set_flash($ok ? 'success' : 'error', $ok ? 'Đã xóa sản phẩm khỏi danh sách deal Live!' : 'Không thể xóa deal');
        header('Location: ' . BASE_URL . '/index.php?r=admin_lives');
        exit;
    }

    public function apiLiveAddToCart(): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->livePost()) return;

        global $db;
        $mongoDb = $db ?? $this->pdo;

        $liveId = trim((string)($_POST['live_id'] ?? $_GET['live_id'] ?? $_POST['room_id'] ?? $_GET['room_id'] ?? $_POST['id'] ?? $_GET['id'] ?? ''));
        $productId = trim((string)($_POST['product_id'] ?? $_GET['product_id'] ?? $_POST['ma_san_pham'] ?? $_GET['ma_san_pham'] ?? ''));
        $qty = max(1, (int)($_POST['quantity'] ?? $_GET['quantity'] ?? $_POST['qty'] ?? $_GET['qty'] ?? 1));

        $liveDoc = $liveId !== '' ? (new PhienLive($mongoDb))->findById($liveId) : null;
        if ($liveDoc && !$this->canViewLive($liveDoc)) {
            $this->liveJson(['ok' => false], 404);
            return;
        }
        $campaignId = (string)($_POST['campaign_id'] ?? '');
        $aiLive = !$liveDoc && preg_match('/^[a-f0-9]{24}$/iD', $campaignId) ? $this->findAiIdolLive($mongoDb, $campaignId) : null;
        if ((!$liveDoc || $liveDoc['status'] !== 'live') && !$aiLive) {
            $this->liveJson(['ok' => false, 'message' => 'Phiên livestream hiện chưa phát hoặc đã kết thúc.'], 409);
            return;
        }
        $deal = $liveDoc ? LiveOffer::find($liveDoc, $productId, time(), (string)($_POST['deal_id'] ?? '')) : null;
        $limit = (int)($deal['so_luong_kho_deal'] ?? 0);
        $offered = $deal !== null || in_array($productId, $aiLive['product_ids'] ?? [], true);
        $catalog = new SanPham($mongoDb);
        $product = $productId !== '' && $offered ? $catalog->findById($productId, true) : null;
        if (!$product || !$catalog->isProductAvailable($product)) {
            $this->liveJson(['ok' => false, 'message' => 'Sản phẩm đã hết hàng hoặc không còn trong phiên.'], 422);
            return;
        }
        $quickBuy = ($_POST['buy_now'] ?? '') === '1';
        if ($quickBuy && in_array(current_role(), ['admin', 'nhanvien'], true)) {
            $this->liveJson(['ok' => false, 'message' => 'Hãy dùng tài khoản khách hàng để mua sản phẩm.'], 403);
            return;
        }
        $stock = $catalog->getProductStock($product);
        $inCart = (int)($_SESSION['gio_hang'][$productId] ?? 0);
        $total = $quickBuy ? max($inCart, $qty) : $inCart + $qty;
        if (($stock !== null && $total > $stock) || ($limit > 0 && $total > $limit)) {
            $this->liveJson(['ok' => false, 'message' => 'Số lượng vượt tồn kho hoặc giới hạn mua của phiên.'], 422);
            return;
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!isset($_SESSION['gio_hang']) || !is_array($_SESSION['gio_hang'])) {
            $_SESSION['gio_hang'] = [];
        }

        $_SESSION['gio_hang'][$productId] = $total;
        if ($deal !== null) {
            $_SESSION['live_cart_offers'][$productId] = [
                'room' => (string)$liveDoc['id'], 'deal' => (string)($deal['deal_id'] ?? ''), 'quantity' => $total,
            ];
        }
        if ($quickBuy) {
            $_SESSION['checkout_items'] = [$productId => $qty];
            unset($_SESSION['checkout_voucher'], $_SESSION['checkout_points'], $_SESSION['checkout_address_choice'], $_SESSION['checkout_new_receiver']);
            $_SESSION['checkout_payment_method'] = 'cod';
        }
        if ($total > $inCart) ProductEventTracker::record($mongoDb, 'add_to_cart', $productId);

        $cartCount = 0;
        foreach ($_SESSION['gio_hang'] as $q) {
            $cartCount += (int)$q;
        }

        echo json_encode([
            'ok' => true,
            'message' => ' Đã thêm sản phẩm ưu đãi Live vào giỏ hàng thành công!',
            'cart_count' => $cartCount,
            'product_id' => $productId,
            'quantity' => $qty,
            'checkout_url' => $quickBuy ? BASE_URL . '/index.php?r=thanhtoan' : null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function mascotJson(array $data, int $code = 200): void {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function mascotNow(): int {
        return isset($this->mascotDeps['now']) ? (int)($this->mascotDeps['now'])() : time();
    }

    private function mascotDealStore(): object {
        if (isset($this->mascotDeps['deal'])) return $this->mascotDeps['deal'];
        global $db;
        return new MascotDeal($db ?? $this->pdo);
    }

    private function mascotCampaign(string $campaignId): ?array {
        if (isset($this->mascotDeps['campaign'])) return ($this->mascotDeps['campaign'])($campaignId);
        if (!preg_match('/^[a-f0-9]{24}$/iD', $campaignId)) return null;
        global $db;
        return $this->findAiIdolLive($db ?? $this->pdo, $campaignId);
    }

    /** @return array{price:int,stock:?int}|null */
    private function mascotProduct(string $productId): ?array {
        if (isset($this->mascotDeps['product'])) return ($this->mascotDeps['product'])($productId);
        global $db;
        $catalog = new SanPham($db ?? $this->pdo);
        $product = $catalog->findById($productId, true);
        if (!$product || !$catalog->isProductAvailable($product)) return null;
        return ['price' => (int)($product['gia_ban'] ?? 0), 'stock' => $catalog->getProductStock($product)];
    }

    /** Mã chủ sở hữu suất = mã khách hàng đăng nhập (ma_kh); '' nếu không xác định được. */
    private function mascotOwnerId(): string {
        $user = current_user() ?? [];
        return trim((string)($user['ma_kh'] ?? $user['id'] ?? ''));
    }

    /** Hook quét lười đơn chuyển khoản quá hạn (Task 6 bổ sung MascotDeal::cancelExpiredLiveTransfers). */
    private function mascotSweepExpired(object $store, string $campaignId, int $now): void {
        if (!method_exists($store, 'cancelExpiredLiveTransfers')) return;
        try {
            $store->cancelExpiredLiveTransfers($campaignId, $now);
        } catch (Throwable $e) {
            error_log('Mascot expiry sweep failed: ' . get_class($e));
        }
    }

    public function apiMascotLiveState(): void {
        while (ob_get_level() > 0 && !isset($this->mascotDeps['now'])) {
            @ob_end_clean();
        }
        $campaignId = trim((string)($_GET['campaign_id'] ?? ''));
        $now = $this->mascotNow();
        $empty = ['ok' => true, 'now' => $now, 'current_product' => null, 'deals' => [], 'my_holds' => []];
        try {
            $campaign = $this->mascotCampaign($campaignId);
            if (!$campaign) {
                $this->mascotJson($empty);
                return;
            }
            $store = $this->mascotDealStore();
            $this->mascotSweepExpired($store, $campaignId, $now);
            $owner = '';
            if (is_logged_in() && !in_array(current_role(), ['admin', 'nhanvien'], true)) {
                $owner = $this->mascotOwnerId();
            }
            $deals = [];
            $myHolds = [];
            foreach ($store->forCampaign($campaignId) as $productId => $deal) {
                $productId = (string)$productId;
                $counts = $store->counts($deal, $now);
                $state = MascotLiveClock::dealState($campaign, $deal, $now);
                $product = $this->mascotProduct($productId);
                $deals[] = [
                    'product_id' => $productId,
                    'gia_live' => (int)($deal['gia_live'] ?? 0),
                    'gia_goc' => (int)($product['price'] ?? 0),
                    'so_suat' => (int)($deal['so_suat'] ?? 0),
                    'sold' => $counts['sold'],
                    'held' => $counts['held'],
                    'remaining' => $counts['remaining'],
                    'open' => $state['open'],
                    'upcoming' => $state['upcoming'],
                    'sold_out' => !$state['open'] && $this->mascotSoldOut($campaign, $deal, $counts['remaining'], $now),
                    'closes_in' => $state['closes_in'],
                    'gioi_han_moi_khach' => (int)($deal['gioi_han_moi_khach'] ?? 2),
                ];
                if ($owner !== '') {
                    $hold = $store->activeHold($campaignId, $productId, $owner, $now);
                    if ($hold) {
                        $myHolds[] = [
                            'product_id' => $productId,
                            'qty' => (int)($hold['qty'] ?? 0),
                            'expires_in' => max(0, (int)($hold['expires_at'] ?? 0) - $now),
                        ];
                    }
                }
            }
            $this->mascotJson([
                'ok' => true, 'now' => $now,
                'current_product' => MascotLiveClock::currentProduct($campaign, $now),
                'deals' => $deals, 'my_holds' => $myHolds,
            ]);
        } catch (Throwable $e) {
            error_log('Mascot live state failed: ' . get_class($e));
            $this->mascotJson($empty);
        }
    }

    /** Deal đang bật, đang trong giờ mở nhưng đã hết suất (để báo "Hết suất" thay vì "đã đóng"). */
    private function mascotSoldOut(array $campaign, array $deal, int $remaining, int $now): bool {
        if ($remaining > 0 || empty($deal['active'])) return false;
        return MascotLiveClock::dealState($campaign, array_merge($deal, ['so_suat' => PHP_INT_MAX]), $now)['open'];
    }

    public function apiMascotLiveHold(): void {
        while (ob_get_level() > 0 && !isset($this->mascotDeps['now'])) {
            @ob_end_clean();
        }
        if (!$this->livePost()) return;
        if (!is_logged_in()) {
            $this->mascotJson(['ok' => false, 'code' => 'unauthorized', 'message' => 'Vui lòng đăng nhập để giữ suất.'], 401);
            return;
        }
        if (in_array(current_role(), ['admin', 'nhanvien'], true)) {
            $this->mascotJson(['ok' => false, 'code' => 'forbidden', 'message' => 'Hãy dùng tài khoản khách hàng để mua sản phẩm.'], 403);
            return;
        }
        $owner = $this->mascotOwnerId();
        $campaignId = trim((string)($_POST['campaign_id'] ?? ''));
        $productId = trim((string)($_POST['product_id'] ?? ''));
        $qty = (int)($_POST['qty'] ?? 1);
        $mode = (string)($_POST['mode'] ?? 'cart') === 'buy_now' ? 'buy_now' : 'cart';
        if ($owner === '') {
            $this->mascotJson(['ok' => false, 'code' => 'unauthorized', 'message' => 'Vui lòng đăng nhập để giữ suất.'], 401);
            return;
        }
        if ($campaignId === '' || $productId === '' || $qty < 1 || $qty > 99) {
            $this->mascotJson(['ok' => false, 'code' => 'invalid_request', 'message' => 'Yêu cầu giữ suất không hợp lệ.'], 400);
            return;
        }
        try {
            $now = $this->mascotNow();
            $closed = ['ok' => false, 'code' => 'closed', 'message' => 'Deal này đã đóng hoặc chưa mở.'];
            $campaign = $this->mascotCampaign($campaignId);
            $store = $this->mascotDealStore();
            $this->mascotSweepExpired($store, $campaignId, $now);
            $deal = $campaign ? ($store->forCampaign($campaignId)[$productId] ?? null) : null;
            if (!$campaign || !$deal || !MascotLiveClock::dealState($campaign, $deal, $now)['open']) {
                // Deal đang trong giờ mở nhưng không còn suất: báo hết suất thay vì "đã đóng".
                if ($campaign && $deal && $this->mascotSoldOut($campaign, $deal, $store->counts($deal, $now)['remaining'], $now)) {
                    $this->mascotJson(['ok' => false, 'code' => 'sold_out', 'message' => 'Deal đã hết suất.'], 409);
                    return;
                }
                $this->mascotJson($closed, 409);
                return;
            }
            $product = $this->mascotProduct($productId);
            if (!$product) {
                $this->mascotJson(['ok' => false, 'code' => 'not_found', 'message' => 'Sản phẩm đã hết hàng hoặc không còn trong phiên.'], 404);
                return;
            }
            if ($product['stock'] !== null && $qty > (int)$product['stock']) {
                $this->mascotJson(['ok' => false, 'code' => 'limit', 'message' => 'Số lượng vượt tồn kho.'], 422);
                return;
            }
            $res = $store->hold($campaignId, $productId, $owner, $qty, $now);
            if (empty($res['ok'])) {
                $code = (string)($res['code'] ?? 'closed');
                $map = [
                    'sold_out' => [409, 'Deal đã hết suất.'],
                    'limit' => [422, 'Bạn đã đạt giới hạn số suất cho deal này.'],
                    'hold_quota' => [422, 'Bạn đã giữ suất tối đa số lần cho deal này.'],
                ];
                if (!isset($map[$code])) {
                    $this->mascotJson($closed, 409);
                    return;
                }
                $this->mascotJson(['ok' => false, 'code' => $code, 'message' => $map[$code][1]], $map[$code][0]);
                return;
            }
            $held = (int)$res['qty'];
            $holdId = (string)$res['hold_id'];
            $expiresIn = max(0, (int)$res['expires_at'] - $now);
            if (!isset($_SESSION['gio_hang']) || !is_array($_SESSION['gio_hang'])) {
                $_SESSION['gio_hang'] = [];
            }
            $before = (int)($_SESSION['gio_hang'][$productId] ?? 0);
            $_SESSION['gio_hang'][$productId] = $held;
            $_SESSION['live_cart_offers'][$productId] = [
                'kind' => 'mascot', 'campaign' => $campaignId, 'hold_id' => $holdId, 'quantity' => $held,
            ];
            if ($mode === 'buy_now') {
                $_SESSION['checkout_items'] = [$productId => $held];
                unset($_SESSION['checkout_voucher'], $_SESSION['checkout_points'], $_SESSION['checkout_address_choice'], $_SESSION['checkout_new_receiver']);
                $_SESSION['checkout_payment_method'] = 'cod';
            }
            $cartCount = 0;
            foreach ($_SESSION['gio_hang'] as $q) {
                $cartCount += (int)$q;
            }
            $message = sprintf('Đã giữ suất, còn %d:%02d để thanh toán', intdiv($expiresIn, 60), $expiresIn % 60);
            if ($before > 0 && $before !== $held) {
                $message .= '. Số lượng trong giỏ được đổi thành ' . $held . ' theo số suất giữ.';
            }
            $this->mascotJson([
                'ok' => true, 'hold_id' => $holdId, 'expires_in' => $expiresIn, 'cart_count' => $cartCount,
                'message' => $message,
                'checkout_url' => $mode === 'buy_now' ? BASE_URL . '/index.php?r=thanhtoan' : null,
            ]);
        } catch (Throwable $e) {
            error_log('Mascot live hold failed: ' . get_class($e));
            $this->mascotJson(['ok' => false, 'code' => 'server_error', 'message' => 'Không thể giữ suất lúc này.'], 500);
        }
    }

    /**
     * Kiểm tra chung cho gửi mã và xác nhận mua qua Syna: đăng nhập, không phải nhân viên, phiên đang live,
     * thẻ mua thuộc người hỏi và ưu đãi còn mở. Trả null sau khi đã phản hồi lỗi.
     * @return array{sub:string,draft:string,offer:array,room:string,deal:array}|null
     */
    private function liveOrderContext(): ?array {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!$this->livePost()) return null;
        if (!is_logged_in()) {
            $this->liveJson(['ok' => false, 'code' => 'unauthorized', 'message' => 'Vui lòng đăng nhập để đặt hàng.'], 401);
            return null;
        }
        if (in_array(current_role(), ['admin', 'nhanvien'], true)) {
            $this->liveJson(['ok' => false, 'code' => 'forbidden', 'message' => 'Hãy dùng tài khoản khách hàng để mua sản phẩm.'], 403);
            return null;
        }
        global $db;
        $model = new PhienLive($db ?? $this->pdo);
        $live = $model->findById(trim((string)($_POST['room_id'] ?? '')));
        if (!$live || !$this->canViewLive($live) || ($live['status'] ?? '') !== 'live') {
            $this->liveJson(['ok' => false, 'code' => 'live_ended', 'message' => 'Phiên livestream hiện chưa phát hoặc đã kết thúc.'], 409);
            return null;
        }
        $room = (string)$live['id'];
        $sub = $this->liveAudience($live)['id'];
        $messageId = trim((string)($_POST['message_id'] ?? ''));
        $message = $messageId !== '' ? $model->getChat($room, $messageId) : null;
        $offer = $message && !empty($message['is_ai']) && isset($message['buy_offer']) ? (array)$message['buy_offer'] : [];
        if (!$offer || (string)($offer['owner'] ?? '') !== $sub || (string)($offer['room'] ?? '') !== $room) {
            $this->liveJson(['ok' => false, 'code' => 'not_found', 'message' => 'Không tìm thấy đơn hàng Syna đã chuẩn bị.'], 404);
            return null;
        }
        $productId = (string)($offer['product_id'] ?? '');
        $dealId = (string)($offer['deal_id'] ?? '');
        $quantity = (int)($offer['quantity'] ?? 0);
        $deal = LiveOffer::find($live, $productId, time(), $dealId);
        if ($deal === null || $quantity < 1 || $quantity > 10) {
            $this->liveJson(['ok' => false, 'code' => 'offer_closed', 'message' => 'Ưu đãi này đã kết thúc hoặc không còn trong phiên.'], 409);
            return null;
        }
        return [
            'sub' => 'live:' . $sub,
            'draft' => 'live:' . $room . ':' . $productId . ':' . $dealId . ':' . $quantity,
            'offer' => $offer, 'room' => $room, 'deal' => $deal,
        ];
    }

    private function liveOrderError(DomainException $error): void {
        $status = (int)$error->getCode();
        if ($status < 400 || $status > 599) $status = 400;
        $code = $error instanceof ChatOrderOtpException ? $error->getErrorCode() : 'invalid_request';
        $this->liveJson(['ok' => false, 'code' => $code, 'message' => $error->getMessage()], $status);
    }

    public function apiLiveOrderOtp(): void {
        $context = $this->liveOrderContext();
        if ($context === null) return;
        try {
            $user = current_user() ?? [];
            $email = trim((string)($user['email'] ?? ''));
            if ($email === '' || !Mailer::validAddress($email)) {
                throw new DomainException('Tài khoản chưa có email hợp lệ để nhận mã xác nhận.', 422);
            }
            $rate = RateLimiter::shared()->hit('live_order_otp', $context['sub'], 3, 600);
            if (empty($rate['allowed'])) throw new DomainException('Bạn yêu cầu mã quá nhiều lần. Vui lòng thử lại sau.', 429);

            if (!isset($_SESSION) || !is_array($_SESSION)) $_SESSION = [];
            $otp = new ChatOrderOtp($_SESSION);
            $code = $otp->issue($context['sub'], $context['draft']);
            $mailer = Mailer::fromEnv();
            $sent = false;
            try {
                require_once __DIR__ . '/ChatAgentController.php';
                $sent = $mailer->send($email, 'SkinSyntax - Mã xác nhận đơn hàng', ChatAgentController::otpEmailHtml($code));
            } catch (Throwable $e) {
                $sent = false;
            }
            if (!$sent) {
                $otp->consume($context['sub']);
                throw new ChatOrderOtpException('Không gửi được email xác nhận. Vui lòng thử lại sau.', 502, 'mail_failed');
            }
            if ($mailer->isDemo()) error_log('[live_order_otp demo] code=' . $code);
            $this->liveJson([
                'ok' => true, 'email_masked' => Mailer::maskEmail($email),
                'expires_in' => ChatOrderOtp::TTL, 'resend_in' => ChatOrderOtp::COOLDOWN,
            ]);
        } catch (DomainException $e) {
            $this->liveOrderError($e);
        } catch (Throwable $e) {
            error_log('Live order OTP failed: ' . get_class($e));
            $this->liveJson(['ok' => false, 'code' => 'server_error', 'message' => 'Không thể gửi mã xác nhận lúc này.'], 500);
        }
    }

    public function apiLiveOrderConfirm(): void {
        $context = $this->liveOrderContext();
        if ($context === null) return;
        try {
            if (!isset($_SESSION) || !is_array($_SESSION)) $_SESSION = [];
            $otp = new ChatOrderOtp($_SESSION);
            $otp->verify($context['sub'], $context['draft'], (string)($_POST['otp'] ?? ''));
            $otp->consume($context['sub']);
        } catch (DomainException $e) {
            $this->liveOrderError($e);
            return;
        } catch (Throwable $e) {
            error_log('Live order OTP verify failed: ' . get_class($e));
            $this->liveJson(['ok' => false, 'code' => 'server_error', 'message' => 'Không thể xác nhận lúc này.'], 500);
            return;
        }
        // Số lượng, sản phẩm và ưu đãi lấy từ thẻ đã lưu, không tin giá trị client gửi lên.
        $offer = $context['offer'];
        $_POST['live_id'] = $_POST['room_id'] = $context['room'];
        $_POST['product_id'] = (string)$offer['product_id'];
        $_POST['deal_id'] = (string)$offer['deal_id'];
        $_POST['quantity'] = (string)(int)$offer['quantity'];
        unset($_POST['qty'], $_POST['ma_san_pham'], $_POST['campaign_id']);
        $_POST['buy_now'] = '1';
        $this->apiLiveAddToCart();
    }

    public function apiLivePing(): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');

        $roomId = trim((string)($_GET['room'] ?? $_POST['room'] ?? $_GET['id'] ?? $_POST['id'] ?? ''));
        if ($roomId === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => 'Thiếu mã phiên livestream.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $sessionId = session_id() ?: 'guest_' . substr(hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '') . '|' . (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 20);

        global $db;
        $mongoDb = $db ?? $this->pdo;

        $now = time();
        $cutoff = $now - self::VIEWER_ACTIVE_SECONDS;
        $activeCount = 0;

        require_once __DIR__ . '/../models/PhienLive.php';
        $phienLiveModel = new PhienLive($mongoDb);
        $live = $phienLiveModel->findById($roomId);
        if ($live && !$this->canViewLive($live)) {
            $this->liveJson(['ok' => false], 404);
            return;
        }
        if (!$live || ($live['status'] ?? '') !== 'live') {
            echo json_encode(['ok' => true, 'room_id' => $roomId, 'active_viewers' => 0, 'stream_status' => $live['status'] ?? 'missing', 'pinned_product_id' => (string)($live['ma_san_pham_ghim'] ?? '')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        try {
            if (is_object($mongoDb)) { // MongoDB\Database has no __isset, so isset($db->coll) is always false
                $mongoDb->phien_live_viewers->updateOne(
                    ['room_id' => (string)$roomId, 'session_id' => (string)$sessionId],
                    ['$set' => ['last_seen' => $now, 'room_id' => (string)$roomId, 'session_id' => (string)$sessionId]],
                    ['upsert' => true]
                );
                $countViewers = static fn() => $mongoDb->phien_live_viewers->countDocuments([
                    'room_id' => (string)$roomId,
                    'last_seen' => ['$gte' => $cutoff]
                ]);
                try {
                    $activeCount = (int)CacheService::getInstance()->remember('live:viewers:' . $roomId, 5, $countViewers);
                } catch (Throwable $cacheError) {
                    $activeCount = (int)$countViewers();
                }
                if (empty($_SESSION['counted_live_view_' . $roomId])) {
                    $_SESSION['counted_live_view_' . $roomId] = true;
                    $phienLiveModel->tangLuotXem($roomId);
                }
            }
        } catch (Throwable $e) {
            $activeCount = 0;
        }

        echo json_encode([
            'ok' => true,
            'room_id' => $roomId,
            'active_viewers' => max(0, (int)$activeCount),
            'stream_status' => 'live',
            'pinned_product_id' => (string)($live['ma_san_pham_ghim'] ?? '')
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function apiLiveActiveViewers(): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');

        global $db;
        $mongoDb = $db ?? $this->pdo;

        $now = time();
        $cutoff = $now - self::VIEWER_ACTIVE_SECONDS;
        $counts = [];
        $requestedId = trim((string)($_GET['id'] ?? ''));
        $model = new PhienLive($mongoDb);
        if ($requestedId !== '') {
            $live = $model->findById($requestedId);
            if (!$live || !$this->canViewLive($live)) {
                $this->liveJson(['ok' => false, 'counts' => (object)[]], 404);
                return;
            }
            try {
                $counts[$live['id']] = $mongoDb->phien_live_viewers->countDocuments([
                    'room_id' => $live['id'], 'last_seen' => ['$gte' => $cutoff],
                ]);
            } catch (Throwable $error) {
                $counts[$live['id']] = 0;
            }
            $this->liveJson(['ok' => true, 'counts' => (object)$counts]);
            return;
        }
        $visible = [];
        foreach ($model->getAllLives() as $live) {
            if ($this->canViewLive($live)) $visible[(string)$live['id']] = true;
        }

        try {
            if (is_object($mongoDb)) { // MongoDB\Database has no __isset, so isset($db->coll) is always false
                $cursor = $mongoDb->phien_live_viewers->aggregate([
                    ['$match' => ['last_seen' => ['$gte' => $cutoff]]],
                    ['$group' => ['_id' => '$room_id', 'total' => ['$sum' => 1]]]
                ]);
                foreach ($cursor as $doc) {
                    if (isset($visible[(string)$doc['_id']])) $counts[(string)$doc['_id']] = (int)$doc['total'];
                }
            }
        } catch (Throwable $e) {
            // Silence
        }

        echo json_encode([
            'ok' => true,
            'counts' => $counts
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function studio(): void {
        $user = current_user();
        $role = current_role();
        if (!in_array($role, ['admin', 'nhanvien'], true)) {
            redirect(BASE_URL . '/index.php?r=admin_login');
            return;
        }

        $liveId = trim((string)($_GET['id'] ?? $_GET['room_id'] ?? ''));
        if ($liveId === '') {
            redirect(BASE_URL . '/index.php?r=admin_lives');
            return;
        }

        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/PhienLive.php';
        require_once __DIR__ . '/../models/SanPham.php';
        require_once __DIR__ . '/../models/Voucher.php';

        $phienLiveModel = new PhienLive($mongoDb);
        $live = $phienLiveModel->findById($liveId);
        if (!$live) {
            set_flash('error', 'Phiên livestream không tồn tại.');
            redirect(BASE_URL . '/index.php?r=admin_lives');
            return;
        }

        $studioAccess = $this->liveAudience($live);
        if (!array_filter(array_intersect_key($studioAccess, array_flip(['publish', 'pin', 'moderate', 'voucher'])))) {
            http_response_code(403);
            echo 'Bạn chưa được phân công hỗ trợ phiên live này.';
            return;
        }
        $studioStaff = [];
        if ($role === 'admin') {
            require_once __DIR__ . '/../models/QuanTri.php';
            $studioStaff = (new QuanTri($mongoDb))->listStaff();
        }

        $spModel = new SanPham($mongoDb);
        $dealProductIds = array_values(array_filter(array_map(
            static fn(array $deal): string => trim((string)($deal['ma_san_pham'] ?? '')),
            (array)($live['danh_sach_deal'] ?? [])
        )));
        $dealProducts = $dealProductIds ? $spModel->findManyByIds($dealProductIds) : [];
        $enrichedDeals = [];
        foreach ((array)($live['danh_sach_deal'] ?? []) as $deal) {
            $productId = trim((string)($deal['ma_san_pham'] ?? ''));
            $product = $dealProducts[$productId] ?? null;
            $deal['ten_san_pham'] = (string)($product['ten_san_pham'] ?? $productId);
            $deal['thuong_hieu'] = (string)($product['thuong_hieu'] ?? '');
            $deal['gia_kho'] = (float)($product['gia_ban'] ?? 0);
            $deal['hinh_anh'] = $product ? resolve_image_url(product_image_source($product)) : '';
            $deal['ton_kho'] = $product ? $spModel->getProductStock($product) : null;
            $enrichedDeals[] = $deal;
        }
        $live['danh_sach_deal'] = $enrichedDeals;

        $pinnedProduct = null;
        if (!empty($live['ma_san_pham_ghim'])) {
            $pinnedProduct = $spModel->findById($live['ma_san_pham_ghim'], true);
        }

        $voucherModel = new Voucher($mongoDb);
        $availableVouchers = $studioAccess['voucher'] ? $voucherModel->listVouchers() : [];

        // The studio must never render the legacy URL field as a playable
        // recording. Reuse the same local/R2 verification gate as playback
        // and the admin list so stale historical metadata cannot create a
        // broken replay button.
        $recordingCheck = $this->recordingAvailability($phienLiveModel, $live);
        $live['recording_available'] = !empty($recordingCheck['available']);
        $live['recording_url'] = $live['recording_available'] ? $this->recordingPlaybackUrl((string)$live['id']) : '';

        if (session_status() === PHP_SESSION_NONE) session_start();
        $_SESSION['live_csrf'] ??= bin2hex(random_bytes(24));

        $pageTitle = 'Live Studio - ' . ($live['tieu_de'] ?? 'SkinSyntax Live');
        $viewDir = defined('VIEW_DIR') ? VIEW_DIR : __DIR__ . '/../views';
        $studioFile = $viewDir . '/live_studio.php';
        if (is_file($studioFile)) {
            require_once $studioFile;
        } else {
            $_GET['studio'] = '1';
            $this->index();
        }
    }

    public function apiLiveClaimVoucher(): void {
        while (ob_get_level() > 0) @ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->livePost()) return;

        $liveId = trim((string)($_POST['room_id'] ?? $_POST['live_id'] ?? $_GET['id'] ?? ''));
        if ($liveId === '') {
            $this->liveJson(['ok' => false, 'message' => 'Thiếu mã phiên live.'], 422);
            return;
        }

        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/PhienLive.php';
        require_once __DIR__ . '/../models/Voucher.php';
        require_once __DIR__ . '/../models/CustomerVoucher.php';

        $phienLiveModel = new PhienLive($mongoDb);
        $live = $phienLiveModel->findById($liveId);
        if (!$live || !$this->canViewLive($live) || $live['status'] !== 'live' || empty($live['active_voucher'])) {
            $this->liveJson(['ok' => false, 'message' => 'Hiện tại không có voucher nào đang phát trong phiên.'], 404);
            return;
        }

        $activeVoucher = (array)$live['active_voucher'];
        $code = trim((string)($activeVoucher['ma_code'] ?? ''));
        $requestedCode = trim((string)($_POST['ma_code'] ?? ''));
        $dropEnd = strtotime((string)($activeVoucher['ket_thuc'] ?? '')) ?: 0;
        if ($code === '' || ($requestedCode !== '' && $requestedCode !== $code) || ($dropEnd > 0 && $dropEnd <= time())) {
            $this->liveJson(['ok' => false, 'message' => 'Voucher không hợp lệ.'], 422);
            return;
        }

        $voucherModel = new Voucher($mongoDb);
        $voucherDoc = $voucherModel->getVoucherByCode($code);
        if (!$voucherDoc) {
            $this->liveJson(['ok' => false, 'message' => 'Voucher không tồn tại trên hệ thống.'], 404);
            return;
        }

        if (($voucherDoc['trang_thai'] ?? '') !== 'active') {
            $this->liveJson(['ok' => false, 'message' => 'Voucher đã tạm ngưng hoặc kết thúc.'], 400);
            return;
        }
        $now = time();
        if (!empty($voucherDoc['ngay_ket_thuc']) && strtotime($voucherDoc['ngay_ket_thuc']) < $now) {
            $this->liveJson(['ok' => false, 'message' => 'Voucher đã hết hạn sử dụng.'], 400);
            return;
        }

        $totalQty = $voucherDoc['so_luong'] ?? null;
        $usedQty = (int)($voucherDoc['so_luong_da_dung'] ?? 0);
        if ($totalQty !== null && $usedQty >= $totalQty) {
            $this->liveJson(['ok' => false, 'message' => 'Voucher đã được nhận hết số lượng giới hạn.'], 400);
            return;
        }

        if (session_status() === PHP_SESSION_NONE) session_start();
        $isLoggedIn = is_logged_in();
        $user = current_user() ?? [];
        $userId = $user['ma_nd'] ?? $user['id'] ?? null;

        $_SESSION['claimed_live_vouchers'] ??= [];
        if (!$isLoggedIn && isset($_SESSION['claimed_live_vouchers'][$code])) {
            $this->liveJson(['ok' => false, 'already_claimed' => true, 'code' => $code, 'message' => 'Bạn đã nhận voucher này rồi.'], 409);
            return;
        }

        if ($isLoggedIn && $userId) {
            $existing = $mongoDb->customer_vouchers->findOne([
                'customer_id' => (string)$userId,
                'voucher_id' => (int)$voucherDoc['ma_voucher']
            ]);
            if ($existing) {
                $this->liveJson(['ok' => false, 'already_claimed' => true, 'code' => $code, 'message' => 'Bạn đã nhận voucher này rồi.'], 409);
                return;
            }

            try {
                $mongoDb->customer_vouchers->insertOne([
                    'customer_id' => (string)$userId,
                    'voucher_id' => (int)$voucherDoc['ma_voucher'],
                    'code' => $code,
                    'status' => 'ACTIVE',
                    'claimed_at' => date('Y-m-d H:i:s'),
                    'source' => 'livestream',
                    'live_room_id' => $liveId
                ]);
            } catch (Throwable $e) {}
        }

        $_SESSION['claimed_live_vouchers'][$code] = [
            'code' => $code,
            'name' => $voucherDoc['ten_voucher'] ?? $code,
            'discount' => $voucherDoc['gia_tri_giam'] ?? 0,
            'type' => $voucherDoc['loai_giam'] ?? 'fixed',
            'min_order' => $voucherDoc['gia_tri_don_toi_thieu'] ?? 0,
            'claimed_at' => time()
        ];

        $mongoDb->voucher->updateOne(
            ['ma_code' => $code],
            ['$inc' => ['so_luong_da_dung' => 1]]
        );

        $this->liveJson([
            'ok' => true,
            'code' => $code,
            'name' => $voucherDoc['ten_voucher'] ?? $code,
            'discount' => $voucherDoc['gia_tri_giam'] ?? 0,
            'type' => $voucherDoc['loai_giam'] ?? 'fixed',
            'min_order' => $voucherDoc['gia_tri_don_toi_thieu'] ?? 0,
            'message' => 'Chúc mừng! Đã nhận voucher ' . $code . ' thành công! Mã đã lưu vào phiên mua sắm.'
        ]);
    }

    public function apiLiveQuickVoucher(): void {
        while (ob_get_level() > 0) @ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        if (!is_logged_in() || current_role() !== 'admin') {
            $this->liveJson(['ok' => false, 'message' => 'Bạn không có quyền quản lý voucher.'], 403);
            return;
        }
        if (!$this->livePost()) return;

        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/PhienLive.php';
        require_once __DIR__ . '/../models/Voucher.php';

        $phienLiveModel = new PhienLive($mongoDb);
        $liveId = trim((string)($_POST['room_id'] ?? $_POST['live_id'] ?? ''));
        $live = $phienLiveModel->findById($liveId);
        if (!$live) {
            $this->liveJson(['ok' => false, 'message' => 'Phiên live không tồn tại.'], 404);
            return;
        }

        $code = strtoupper(trim(preg_replace('/\s+/u', '', (string)($_POST['ma_code'] ?? ''))));
        $name = trim((string)($_POST['ten_voucher'] ?? ''));
        $type = strtolower(trim((string)($_POST['loai_giam'] ?? 'fixed')));
        $value = (float)($_POST['gia_tri_giam'] ?? 0);
        $minOrder = (float)($_POST['gia_tri_don_toi_thieu'] ?? 0);
        $maxDiscount = !empty($_POST['giam_toi_da']) ? (float)$_POST['giam_toi_da'] : null;
        $quantity = !empty($_POST['so_luong']) ? (int)$_POST['so_luong'] : 100;
        $durationMinutes = max(5, (int)($_POST['thoi_luong_phut'] ?? 30));

        if ($code === '' || $name === '' || $value <= 0) {
            $this->liveJson(['ok' => false, 'message' => 'Vui lòng nhập đầy đủ mã, tên và giá trị giảm.'], 422);
            return;
        }

        $startAt = date('Y-m-d H:i:s');
        $endAt = date('Y-m-d H:i:s', strtotime("+{$durationMinutes} minutes"));

        $voucherModel = new Voucher($mongoDb);
        $existing = $voucherModel->getVoucherByCode($code);
        if (!$existing) {
            $saveOk = $voucherModel->saveVoucher([
                'ma_code' => $code,
                'ten_voucher' => $name,
                'mo_ta' => "Voucher độc quyền phiên livestream #{$liveId}",
                'loai_giam' => $type,
                'gia_tri_giam' => $value,
                'gia_tri_don_toi_thieu' => $minOrder,
                'giam_toi_da' => $maxDiscount,
                'so_luong' => $quantity,
                'trang_thai' => 'active',
                'ngay_bat_dau' => $startAt,
                'ngay_ket_thuc' => $endAt,
            ]);
            if (!$saveOk) {
                $this->liveJson(['ok' => false, 'message' => $voucherModel->getLastErrorMessage() ?: 'Không thể tạo voucher.'], 422);
                return;
            }
        }

        $voucherData = [
            'ma_code' => $code,
            'ten_voucher' => $name,
            'loai_giam' => $type,
            'gia_tri_giam' => $value,
            'giam_toi_da' => $maxDiscount,
            'gia_tri_don_toi_thieu' => $minOrder,
            'so_luong' => $quantity,
            'bat_dau' => $startAt,
            'ket_thuc' => $endAt,
            'duration_minutes' => $durationMinutes,
            'created_at' => time()
        ];
        $phienLiveModel->setActiveVoucher($liveId, $voucherData);

        $phienLiveModel->saveChat([
            '_id' => 'voucher-' . bin2hex(random_bytes(12)),
            'room_id' => (string)$live['id'],
            'sender_id' => 'system',
            'sender_type' => 'admin',
            'sender_name' => 'Quản lý Live',
            'message' => "🎉 ƯU ĐÃI NÓNG: Voucher [{$code}] giảm " . ($type === 'percent' ? "{$value}%" : number_format($value) . "đ") . " vừa được phát lên màn hình! Bấm 'Nhận voucher' ngay!",
            'is_pinned' => true
        ]);

        $this->liveJson([
            'ok' => true,
            'message' => "Đã tạo và phát voucher [{$code}] thành công lên màn hình live!",
            'voucher' => $voucherData
        ]);
    }

    public function apiLiveDropVoucher(): void {
        while (ob_get_level() > 0) @ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->livePost()) return;

        global $db;
        $mongoDb = $db ?? $this->pdo;
        require_once __DIR__ . '/../models/PhienLive.php';
        require_once __DIR__ . '/../models/Voucher.php';

        $phienLiveModel = new PhienLive($mongoDb);
        $liveId = trim((string)($_POST['room_id'] ?? $_POST['live_id'] ?? ''));
        $live = $phienLiveModel->findById($liveId);
        if (!$live) {
            $this->liveJson(['ok' => false, 'message' => 'Phiên live không tồn tại.'], 404);
            return;
        }
        if (!$this->liveAudience($live)['voucher']) {
            $this->liveJson(['ok' => false, 'message' => 'Bạn không có quyền quản lý voucher của phiên này.'], 403);
            return;
        }

        $code = strtoupper(trim(preg_replace('/\s+/u', '', (string)($_POST['ma_code'] ?? ''))));
        if ($code === '') {
            $this->liveJson(['ok' => false, 'message' => 'Thiếu mã voucher.'], 422);
            return;
        }

        $voucherModel = new Voucher($mongoDb);
        $voucherDoc = $voucherModel->getVoucherByCode($code);
        if (!$voucherDoc) {
            $this->liveJson(['ok' => false, 'message' => 'Voucher không tồn tại trên hệ thống.'], 404);
            return;
        }

        $durationMinutes = max(5, (int)($_POST['thoi_luong_phut'] ?? 30));
        $voucherData = [
            'ma_code' => $code,
            'ten_voucher' => $voucherDoc['ten_voucher'] ?? $code,
            'loai_giam' => $voucherDoc['loai_giam'] ?? 'fixed',
            'gia_tri_giam' => $voucherDoc['gia_tri_giam'] ?? 0,
            'giam_toi_da' => $voucherDoc['giam_toi_da'] ?? null,
            'gia_tri_don_toi_thieu' => $voucherDoc['gia_tri_don_toi_thieu'] ?? 0,
            'so_luong' => $voucherDoc['so_luong'] ?? null,
            'bat_dau' => date('Y-m-d H:i:s'),
            'ket_thuc' => date('Y-m-d H:i:s', strtotime("+{$durationMinutes} minutes")),
            'duration_minutes' => $durationMinutes,
            'created_at' => time()
        ];
        if (!$phienLiveModel->setActiveVoucher($liveId, $voucherData)) {
            $this->liveJson(['ok' => false, 'message' => 'Không lưu được voucher cho phiên này.'], 503);
            return;
        }

        $this->liveJson([
            'ok' => true,
            'message' => "Đã phát voucher [{$code}] lên màn hình live!",
            'voucher' => $voucherData
        ]);
    }

    public function apiLiveEndVoucher(): void {
        while (ob_get_level() > 0) @ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->livePost()) return;
        global $db;
        $phienLiveModel = new PhienLive($db ?? $this->pdo);
        $liveId = trim((string)($_POST['room_id'] ?? $_POST['live_id'] ?? ''));
        $live = $phienLiveModel->findById($liveId);
        if (!$live || !$this->liveAudience($live)['voucher']) {
            $this->liveJson(['ok' => false, 'message' => 'Bạn không có quyền quản lý voucher của phiên này.'], 403);
            return;
        }
        if (!$phienLiveModel->clearActiveVoucher($liveId)) {
            $this->liveJson(['ok' => false, 'message' => 'Không lưu được trạng thái voucher.'], 503);
            return;
        }
        $this->liveJson(['ok' => true, 'message' => 'Đã kết thúc phát voucher trên màn hình.']);
    }

    public function apiLiveSynaReminder(): void {
        while (ob_get_level() > 0) @ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->livePost()) return;
        $liveId = trim((string)($_POST['room_id'] ?? $_POST['live_id'] ?? ''));
        global $db;
        $phienLiveModel = new PhienLive($db ?? $this->pdo);
        $live = $phienLiveModel->findById($liveId);
        if (!$live || ($live['status'] ?? '') !== 'live') {
            $this->liveJson(['ok' => false, 'message' => 'Phiên chưa phát sóng thật.'], 400);
            return;
        }
        if (!$this->liveAudience($live)['moderate']) {
            $this->liveJson(['ok' => false, 'message' => 'Bạn không có quyền gửi lời nhắc trong phiên này.'], 403);
            return;
        }

        $reminderText = "Bạn có câu hỏi về sản phẩm hoặc skincare? Hãy nhập @syna kèm câu hỏi để tui hỗ trợ nhé! 💚";
        $phienLiveModel->saveChat([
            '_id' => 'reminder-' . bin2hex(random_bytes(12)),
            'room_id' => (string)$live['id'],
            'sender_id' => 'syna_reminder',
            'sender_type' => 'ai',
            'sender_name' => 'SYNA',
            'message' => $reminderText,
            'is_ai' => true
        ]);

        $this->liveJson(['ok' => true, 'message' => 'Đã gửi lời nhắc SYNA vào chat.']);
    }
}
