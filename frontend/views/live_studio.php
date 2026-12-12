<?php
// frontend/views/live_studio.php - Dedicated Live Studio for Admins & Streamers
$pageTitle = 'Live Studio - ' . ($live['tieu_de'] ?? 'SkinSyntax Live');
$role = current_role();
$user = current_user() ?? [];
$isStaff = in_array($role, ['admin', 'nhanvien'], true);
if (!$isStaff) {
    header('Location: ' . BASE_URL . '/index.php?r=admin_login');
    exit;
}

$liveId = (string)($live['id'] ?? '');
$displayStreamer = trim((string)preg_replace('/\s*&?\s*AI\s*Co[-\s]?Host\b/iu', '', (string)($live['streamer'] ?? '')));
$displayStreamer = $displayStreamer !== '' ? $displayStreamer : 'SkinSyntax Host';
$liveStatus = (string)($live['status'] ?? 'scheduled');
$activeVoucher = $live['active_voucher'] ?? null;
$canPublish = !empty($studioAccess['publish']);
$canManageVoucher = !empty($studioAccess['voucher']);
$assignedPublisher = (string)($live['publisher_staff_id'] ?? '');
$supportStaff = (array)($live['live_staff'] ?? []);
$deals = $live['danh_sach_deal'] ?? [];
$pinnedProduct = $pinnedProduct ?? null;
$csrfToken = $_SESSION['live_csrf'] ?? bin2hex(random_bytes(24));
$_SESSION['live_csrf'] = $csrfToken;
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($pageTitle) ?></title>
  <link rel="icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/images/favicon.svg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/bootstrap.min.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/bootstrap-icons.min.css">
  <style>
    :root {
      --studio-bg: #f3f6f2;
      --studio-panel: #ffffff;
      --studio-card: #f7faf7;
      --studio-border: #d7e1da;
      --studio-primary: #2d6a4f;
      --studio-primary-strong: #174c38;
      --studio-accent: #40916c;
      --studio-text: #17251e;
      --studio-muted: #607268;
      --studio-danger: #d92d45;
      --studio-warning: #a76700;
      --studio-focus: #f1b843;
    }
    body {
      background: var(--studio-bg);
      color: var(--studio-text);
      font-family: 'Quicksand', -apple-system, BlinkMacSystemFont, sans-serif;
      min-height: 100vh;
      margin: 0;
      padding: 0;
      overflow-x: hidden;
    }
    .studio-topbar {
      background: var(--studio-panel);
      border-bottom: 1px solid var(--studio-border);
      padding: 10px 20px;
      position: sticky;
      top: 0;
      z-index: 100;
      overflow: hidden;
      isolation: isolate;
      min-height: 76px;
    }
    .studio-topbar__cover { position:absolute; inset:0; z-index:0; overflow:hidden; pointer-events:none; }
    .studio-topbar__cover img { width:100%; height:100%; object-fit:cover; object-position:center 42%; opacity:.14; }
    .studio-topbar > :not(.studio-topbar__cover) { position:relative; z-index:1; }
    .studio-video-container {
      position: relative;
      background: #000;
      aspect-ratio: 16/9;
      border-radius: 12px;
      overflow: hidden;
      border: 1px solid var(--studio-border);
    }
    .studio-video-container video {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
    .studio-panel {
      background: var(--studio-panel);
      border: 1px solid var(--studio-border);
      border-radius: 12px;
      padding: 16px;
      box-shadow: 0 10px 28px rgba(23, 76, 56, 0.07);
    }
    .studio-chat-container {
      display: flex;
      flex-direction: column;
      height: 520px;
      background: var(--studio-panel);
      border: 1px solid var(--studio-border);
      border-radius: 12px;
      overflow: hidden;
    }
    .studio-workspace{display:grid;grid-template-columns:minmax(0,1fr) minmax(270px,30%);gap:16px;align-items:start}
    .studio-workspace>div{min-width:0}
    .studio-chat-column{position:sticky;top:80px}
    .studio-chat-column .studio-chat-container{height:calc(100dvh - 100px);min-height:300px}
    .studio-workspace:fullscreen{background:var(--studio-bg);padding:12px;overflow:auto;grid-template-columns:minmax(0,1fr) minmax(245px,28%)}
    .studio-workspace:fullscreen .studio-chat-column{top:0}
    .studio-workspace:fullscreen .studio-chat-container{height:calc(100dvh - 24px)}
    @media(max-width:740px){.studio-workspace:not(:fullscreen){grid-template-columns:minmax(0,1fr)}.studio-workspace:not(:fullscreen) .studio-chat-column{position:static}}
    .studio-chat-messages {
      flex: 1;
      overflow-y: auto;
      padding: 12px;
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .chat-msg-row {
      display: flex;
      align-items: flex-start;
      gap: 8px;
      font-size: 0.85rem;
      padding: 4px 6px;
      border-radius: 6px;
      transition: background 0.15s ease;
      position: relative;
    }
    .chat-msg-row:hover {
      background: #f1f6f2;
    }
    .chat-msg-actions {
      display: flex;
      flex-shrink: 0;
      align-self: flex-start;
      gap: 4px;
      background: var(--studio-card);
      padding: 2px 4px;
      border-radius: 4px;
      border: 1px solid var(--studio-border);
    }
    .chat-badge {
      font-size: 0.68rem;
      font-weight: 700;
      padding: 1px 6px;
      border-radius: 999px;
    }
    .chat-badge-admin { background: #b45309; color: #fff; }
    .chat-badge-streamer { background: #15803d; color: #fff; }
    .chat-badge-ai { background: #0369a1; color: #fff; }
    .chat-badge-guest { background: #475569; color: #cbd5e1; }
    .studio-dock-tabs .nav-link {
      color: var(--studio-muted);
      border: 1px solid transparent;
      border-radius: 8px;
      font-weight: 600;
      padding: 8px 14px;
    }
    .studio-dock-tabs .nav-link.active {
      color: #fff;
      background: var(--studio-primary);
      border-color: var(--studio-primary);
    }
    .vu-meter-bar {
      height: 4px;
      border-radius: 2px;
      background: rgba(255, 255, 255, 0.22);
      overflow: hidden;
      margin-top: 4px;
    }
    .vu-meter-fill {
      height: 100%;
      width: 0%;
      background: linear-gradient(90deg, #52b788, #ffb703, #e63946);
      transition: width 0.08s linear;
    }
    .studio-badge-pulse {
      animation: pulse 1.5s infinite;
    }
    @keyframes pulse {
      0% { opacity: 1; }
      50% { opacity: 0.4; }
      100% { opacity: 1; }
    }
    .pin-comment-banner {
      background: #edf7f0;
      border: 1px solid #b8d9c3;
      padding: 6px 10px;
      font-size: 0.8rem;
      margin: 6px;
      border-radius: 4px;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }

    .studio-topbar strong,
    .studio-topbar .text-light,
    .studio-panel .text-light,
    .studio-chat-container .text-light { color: var(--studio-text) !important; }
    .studio-topbar .text-muted,
    .studio-panel .text-muted,
    .studio-chat-container .text-muted { color: var(--studio-muted) !important; }
    .studio-panel .bg-dark,
    .studio-chat-container .bg-dark,
    .studio-panel .alert-dark { background: #f7faf7 !important; }
    .studio-panel .border-secondary,
    .studio-chat-container .border-secondary { border-color: var(--studio-border) !important; }
    .studio-panel .form-control,
    .studio-panel .form-select,
    .studio-chat-container .form-control {
      min-height: 42px;
      color: var(--studio-text) !important;
      background: #fff !important;
      border-color: #b9c8be !important;
      font-size: 0.92rem;
    }
    .studio-panel .form-control::placeholder,
    .studio-chat-container .form-control::placeholder { color: #75867c; opacity: 1; }
    .studio-panel .form-control:focus,
    .studio-panel .form-select:focus,
    .studio-chat-container .form-control:focus {
      border-color: var(--studio-primary) !important;
      box-shadow: 0 0 0 3px rgba(45, 106, 79, 0.15);
    }
    .studio-panel .btn-outline-light,
    .studio-topbar .btn-outline-light {
      color: var(--studio-primary-strong);
      border-color: #9fb6a8;
      background: #fff;
    }
    .studio-panel .btn-outline-light:hover,
    .studio-topbar .btn-outline-light:hover {
      color: #fff;
      background: var(--studio-primary-strong);
      border-color: var(--studio-primary-strong);
    }
    .studio-panel .table-dark {
      --bs-table-color: var(--studio-text);
      --bs-table-bg: #fff;
      --bs-table-border-color: var(--studio-border);
      --bs-table-hover-color: var(--studio-text);
      --bs-table-hover-bg: #f2f7f3;
    }
    .studio-panel code { color: #9b2450; }
    .studio-topbar .bg-dark { background: #f5f8f5 !important; }
    .studio-topbar .badge.bg-dark { color: var(--studio-text) !important; }
    .studio-dock-tabs { overflow-x: auto; flex-wrap: nowrap; scrollbar-width: thin; }
    .studio-dock-tabs .nav-link { white-space: nowrap; }
    .studio-chat-messages { background: #fff; }
    .studio-chat-compose { background: #f7faf7; }
    .studio-chat-empty { color: var(--studio-muted); text-align: center; padding: 48px 24px; }
    .chat-avatar {
      width: 32px;
      height: 32px;
      flex: 0 0 32px;
      object-fit: cover;
      border-radius: 50%;
      background: #dcebe1;
    }
    .catalog-combobox { position: relative; }
    .catalog-results {
      position: absolute;
      z-index: 40;
      inset-inline: 0;
      top: calc(100% + 6px);
      max-height: 360px;
      overflow-y: auto;
      padding: 6px;
      background: #fff;
      border: 1px solid var(--studio-border);
      border-radius: 12px;
      box-shadow: 0 18px 40px rgba(19, 51, 38, 0.16);
    }
    .catalog-result {
      display: grid;
      grid-template-columns: 48px minmax(0, 1fr) auto;
      gap: 12px;
      align-items: center;
      width: 100%;
      min-height: 64px;
      padding: 8px;
      color: var(--studio-text);
      background: transparent;
      border: 0;
      border-radius: 9px;
      text-align: left;
    }
    .catalog-result:hover,
    .catalog-result:focus-visible { background: #edf6f0; outline: 2px solid var(--studio-primary); outline-offset: -2px; }
    .catalog-result img,
    .deal-product-image { width: 48px; height: 48px; object-fit: contain; background: #fff; border: 1px solid #e0e7e2; border-radius: 9px; }
    .catalog-result__name { display: block; font-weight: 700; line-height: 1.3; }
    .catalog-result__meta { display: block; margin-top: 3px; color: var(--studio-muted); font-size: 0.78rem; }
    .catalog-result { display: block; min-width: 0; padding: 10px; border-bottom: 1px solid #e4ebe6; }
    .catalog-result:last-of-type { border-bottom: 0; }
    .catalog-result__top { display: grid; grid-template-columns: 20px 42px minmax(0,1fr) auto; gap: 9px; align-items: center; min-width: 0; }
    .catalog-result__top img { width: 42px; height: 42px; }
    .catalog-result__copy { min-width: 0; }
    .catalog-result__name { display: block; min-width: 0; overflow-wrap: anywhere; white-space: normal; line-height: 1.35; }
    .catalog-result__meta { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .catalog-result__top > strong { max-width: 150px; white-space: nowrap; }
    .catalog-result__fields { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 8px; margin: 9px 0 0 29px; }
    .catalog-result__fields label { font-size: .68rem; color: var(--studio-muted); }
    .catalog-result__fields input,.catalog-result__fields select { min-width: 0; width: 100%; min-height: 34px; padding: 4px 7px; font-size: .8rem; }
    .catalog-result__fields button { grid-column: 1 / -1; }
    .catalog-batch-bar { position: sticky; bottom: 0; display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px; background: #eef7f1; border-top: 1px solid var(--studio-border); }
    @media (max-width: 600px) { .catalog-result__fields { grid-template-columns: repeat(2,minmax(0,1fr)); margin-left: 0; } }
    .selected-product {
      display: grid;
      grid-template-columns: 56px minmax(0, 1fr) auto;
      gap: 12px;
      align-items: center;
      padding: 12px;
      background: #eef7f1;
      border: 1px solid #bdd9c5;
      border-radius: 12px;
    }
    .studio-field-label { display: block; margin-bottom: 6px; color: #3f5147; font-size: 0.8rem; font-weight: 700; }
    .deal-product-cell { display: grid; grid-template-columns: 48px minmax(180px, 1fr); gap: 10px; align-items: center; min-width: 260px; }
    .pin-countdown { font-variant-numeric: tabular-nums; }
    :focus-visible { outline: 3px solid var(--studio-focus); outline-offset: 2px; }
    ::selection { color: #fff; background: var(--studio-primary); }

    @media (max-width: 991.98px) {
      .studio-chat-container { height: 460px; margin-top: 16px; }
      .studio-topbar { position: static; }
    }
    @media (max-width: 767.98px) {
      .studio-panel { padding: 13px; }
      .selected-product { grid-template-columns: 48px minmax(0, 1fr); }
      .selected-product > button { grid-column: 1 / -1; }
      .catalog-result { grid-template-columns: 42px minmax(0, 1fr); }
      .catalog-result > span:last-child { grid-column: 2; }
    }
    @media (prefers-reduced-motion: reduce) {
      .studio-badge-pulse { animation: none; }
      * { scroll-behavior: auto !important; }
    }
  </style>
</head>
<body>

  <!-- ==================== TOP NAVIGATION ==================== -->
  <header class="studio-topbar d-flex align-items-center justify-content-between flex-wrap gap-2">
    <?php if (!empty($live['thumbnail'])): ?><div class="studio-topbar__cover" aria-hidden="true"><img src="<?= h(live_cover_url((string)$live['id'], (string)$live['thumbnail'])) ?>" alt=""></div><?php endif; ?>
    <div class="d-flex align-items-center gap-3">
      <a href="<?= BASE_URL ?>/index.php?r=admin_lives" class="btn btn-sm btn-outline-light rounded-pill px-3">
        <i class="bi bi-chevron-left me-1"></i>Về Admin Live
      </a>
      <div>
        <strong class="d-block" style="font-size: 1rem; color: #fff;">
          <i class="bi bi-broadcast text-danger me-2"></i><?= h($live['tieu_de'] ?? 'Live Studio') ?>
        </strong>
        <small class="text-muted" style="font-size: 0.78rem;">
          Mã phòng: <code>#<?= h($liveId) ?></code> · Người dẫn: <strong class="text-light"><?= h($displayStreamer) ?></strong>
        </small>
      </div>
    </div>

    <!-- METRICS & STATUS BADGES -->
    <div class="d-flex align-items-center gap-2 flex-wrap">
      <span id="badgeConnection" class="badge bg-secondary rounded-pill px-3 py-1.5 fw-bold">
        <i class="bi bi-circle-fill me-1" style="font-size: 0.6rem;"></i><span id="txtConnection">Chưa kết nối</span>
      </span>

      <span id="badgeTimer" class="badge bg-dark border rounded-pill px-3 py-1.5 text-light fw-bold" style="border-color: var(--studio-border) !important;">
        <i class="bi bi-clock me-1 text-warning"></i><span id="txtTimer">00:00:00</span>
      </span>

      <span id="badgeViewers" class="badge bg-dark border rounded-pill px-3 py-1.5 text-light fw-bold" style="border-color: var(--studio-border) !important;">
        <i class="bi bi-eye-fill me-1 text-primary"></i><span id="txtViewers">0</span> người xem
      </span>

      <span id="badgeRecording" class="badge bg-dark border rounded-pill px-3 py-1.5 text-muted fw-bold" style="border-color: var(--studio-border) !important;">
        <i class="bi bi-record-circle me-1 text-danger"></i><span id="txtRecording">Ghi hình: Chờ phát</span>
      </span>

      <a href="<?= BASE_URL ?>/index.php?r=live&amp;id=<?= urlencode($liveId) ?>" target="_blank" class="btn btn-sm btn-outline-success rounded-pill px-3 fw-bold" title="Mở trang khách xem">
        <i class="bi bi-box-arrow-up-right me-1"></i>Trang khách
      </a>
    </div>
  </header>

  <!-- ==================== MAIN STUDIO INTERFACE ==================== -->
  <main class="container-fluid p-3">
    <!-- ALERT NOTIFICATIONS -->
    <div id="studioAlertBox" style="display: none;" class="alert alert-warning alert-dismissible fade show rounded-3 p-3 mb-3" role="alert">
      <i class="bi bi-exclamation-triangle-fill me-2"></i><span id="studioAlertText"></span>
      <button type="button" class="btn-close" onclick="document.getElementById('studioAlertBox').style.display='none'"></button>
    </div>

    <div class="studio-workspace" id="studioWorkspace">
      <!-- ==================== CỘT TRÁI: VIDEO PREVIEW & ĐIỀU KHIỂN ==================== -->
      <div>
        <!-- 16:9 PREVIEW BOX -->
        <div class="studio-video-container mb-3 position-relative">
          <video id="studioPreviewVideo" autoplay playsinline muted></video>
          <button type="button" id="studioFullscreen" class="btn btn-dark btn-sm position-absolute top-0 end-0 m-3" aria-label="Toàn màn hình Studio cùng khung chat"><i class="bi bi-arrows-fullscreen" aria-hidden="true"></i></button>

          <!-- OVERLAY LIVE BADGE -->
          <div class="position-absolute top-0 start-0 p-3 d-flex align-items-center gap-2">
            <span id="studioLiveTag" class="badge bg-danger rounded-pill px-3 py-1.5 fw-bold studio-badge-pulse" style="display: none;">
              🔴 TRỰC TIẾP
            </span>
            <span id="studioPreviewTag" class="badge bg-dark bg-opacity-75 text-light rounded-pill px-3 py-1.5 fw-semibold border border-secondary">
              <i class="bi bi-camera me-1"></i>XEM TRƯỚC (PREVIEW)
            </span>
          </div>

          <!-- AUDIO VU METER OVERLAY -->
          <div class="position-absolute bottom-0 start-0 end-0 p-2" style="background: linear-gradient(0deg, rgba(0,0,0,0.8), transparent);">
            <div class="d-flex align-items-center justify-content-between text-white extra-small mb-1 px-1">
              <span><i class="bi bi-mic-fill me-1 text-success"></i>Âm lượng Microphone</span>
              <span id="vuLevelTxt">0%</span>
            </div>
            <div class="vu-meter-bar">
              <div id="vuMeterFill" class="vu-meter-fill"></div>
            </div>
          </div>
        </div>

        <!-- TOOLBAR ĐIỀU KHIỂN THIẾT BỊ & NGUỒN PHÁT -->
        <div class="studio-panel mb-3">
          <div class="row g-2 align-items-center mb-3">
            <div class="col-md-5">
              <label class="form-label text-muted extra-small fw-bold mb-1"><i class="bi bi-camera-video me-1"></i>Camera</label>
              <select id="studioCameraSelect" class="form-select form-select-sm bg-dark text-light border-secondary">
                <option value="">Đang dò tìm camera...</option>
              </select>
            </div>
            <div class="col-md-5">
              <label class="form-label text-muted extra-small fw-bold mb-1"><i class="bi bi-mic me-1"></i>Microphone</label>
              <select id="studioMicSelect" class="form-select form-select-sm bg-dark text-light border-secondary">
                <option value="">Đang dò tìm micro...</option>
              </select>
            </div>
            <div class="col-md-2">
              <label class="form-label text-muted extra-small fw-bold mb-1">Thiết bị</label>
              <button type="button" class="btn btn-sm btn-outline-secondary w-100" onclick="refreshMediaDevices()" title="Quét lại thiết bị">
                <i class="bi bi-arrow-repeat"></i> Quét lại
              </button>
            </div>
          </div>

          <?php if ($canPublish): ?>
          <!-- BUTTONS ROW -->
          <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 pt-2 border-top border-secondary">
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <button type="button" id="btnToggleCam" class="btn btn-sm btn-outline-light rounded-pill px-3 fw-semibold" onclick="toggleCamera()">
                <i id="iconToggleCam" class="bi bi-camera-video-fill me-1 text-success"></i><span id="lblToggleCam">Tắt Camera</span>
              </button>

              <button type="button" id="btnToggleMic" class="btn btn-sm btn-outline-light rounded-pill px-3 fw-semibold" onclick="toggleMicrophone()">
                <i id="iconToggleMic" class="bi bi-mic-fill me-1 text-success"></i><span id="lblToggleMic">Tắt Mic</span>
              </button>

              <button type="button" id="btnScreenShare" class="btn btn-sm btn-outline-light rounded-pill px-3 fw-semibold" onclick="toggleScreenShare()">
                <i class="bi bi-display me-1 text-info"></i><span id="lblScreenShare">Chia sẻ màn hình</span>
              </button>

              <div class="dropdown d-inline">
                <button class="btn btn-sm btn-outline-light rounded-pill px-3 dropdown-toggle fw-semibold" type="button" data-bs-toggle="dropdown">
                  <i class="bi bi-sliders me-1 text-warning"></i>Nguồn: <span id="lblActiveSource">Camera</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-dark">
                  <li><a class="dropdown-item active" href="javascript:void(0)" onclick="switchMediaSource('camera')"><i class="bi bi-camera-video me-2"></i>Webcam trực tiếp</a></li>
                  <li><a class="dropdown-item" href="javascript:void(0)" onclick="switchMediaSource('screen')"><i class="bi bi-display me-2"></i>Màn hình máy tính</a></li>
                  <li><a class="dropdown-item" href="javascript:void(0)" onclick="openFilePickerForSource('video')"><i class="bi bi-file-play me-2"></i>Tải video MP4/WebM...</a></li>
                </ul>
              </div>
              <label class="btn btn-sm btn-outline-secondary rounded-pill mb-0" for="studioCameraBackdrop">Chọn ảnh nền khung camera</label>
              <input type="file" id="studioCameraBackdrop" accept="image/jpeg,image/png,image/webp" class="visually-hidden" onchange="setStudioCameraBackdrop(this)">
              <button type="button" id="studioClearBackdrop" class="btn btn-sm btn-outline-secondary rounded-pill" onclick="setStudioCameraBackdrop()" hidden>Bỏ nền</button>
              <input type="file" id="studioFileInput" accept="video/mp4,video/webm" style="display: none;" onchange="handleFileSourceSelected(this)">
            </div>

            <!-- CHÍNH NÚT PHÁT / DỪNG -->
            <div class="d-flex align-items-center gap-2">
              <button type="button" id="btnGoLive" class="btn btn-success fw-bold px-4 py-2 rounded-pill shadow" onclick="startStreaming()" style="background: #2D6A4F; border: none;">
                <i class="bi bi-broadcast me-1.5"></i>Bắt đầu phát trực tiếp
              </button>
              <button type="button" id="btnPauseLive" class="btn btn-warning fw-bold px-3 py-2 rounded-pill" onclick="pauseStreaming()" style="display: none;">
                <i class="bi bi-pause-fill me-1"></i>Tạm dừng
              </button>
              <button type="button" id="btnEndLive" class="btn btn-danger fw-bold px-3 py-2 rounded-pill" onclick="endStreaming()" style="display: none;">
                <i class="bi bi-stop-circle-fill me-1"></i>Kết thúc phát
              </button>
            </div>
          </div>
          <?php else: ?>
            <p class="small mt-3 mb-0">Bạn đang hỗ trợ phiên này. Người phụ trách phát điều khiển camera và microphone.</p>
          <?php endif; ?>
        </div>

        <?php if ($role === 'admin'): ?>
        <details class="studio-panel">
          <summary class="fw-bold">Phân công phiên live</summary>
          <form class="mt-3" data-studio-assignment>
            <label class="form-label" for="studioPublisher">Người phụ trách phát</label>
            <div class="d-flex flex-wrap gap-2">
              <select class="form-select w-auto" id="studioPublisher" name="publisher">
                <option value="">Chưa phân công</option>
                <?php foreach ($studioStaff as $staff): $staffId = (string)($staff['ma_nv'] ?? ''); if ($staffId === '') continue; ?>
                  <option value="<?= h($staffId) ?>" <?= $staffId === $assignedPublisher ? 'selected' : '' ?>><?= h($staff['ho_ten'] ?? $staffId) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn btn-success">Lưu người phụ trách</button>
            </div>
          </form>
          <form class="mt-3" data-studio-assignment>
            <label class="form-label" for="studioSupport">Nhân viên hỗ trợ</label>
            <select class="form-select w-auto mb-2" id="studioSupport" name="staff" required>
              <option value="">Chọn nhân viên</option>
              <?php foreach ($studioStaff as $staff): $staffId = (string)($staff['ma_nv'] ?? ''); if ($staffId === '') continue; ?>
                <option value="<?= h($staffId) ?>"><?= h($staff['ho_ten'] ?? $staffId) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="d-flex flex-wrap gap-3 mb-2">
              <label><input type="checkbox" name="pin" value="1"> Sản phẩm</label>
              <label><input type="checkbox" name="moderate" value="1"> Chat</label>
              <label><input type="checkbox" name="voucher" value="1"> Voucher có sẵn</label>
            </div>
            <button type="submit" class="btn btn-outline-success">Lưu quyền hỗ trợ</button>
          </form>
          <?php foreach ($supportStaff as $staffId => $grants): ?>
            <?php
              $grants = (array)$grants;
              $staffName = (string)$staffId;
              foreach ($studioStaff as $staff) {
                  if ((string)($staff['ma_nv'] ?? '') === (string)$staffId) $staffName = (string)($staff['ho_ten'] ?? $staffId);
              }
              $labels = [];
              foreach (['pin' => 'Sản phẩm', 'moderate' => 'Chat', 'voucher' => 'Voucher'] as $key => $label) {
                  if (!empty($grants[$key])) $labels[] = $label;
              }
            ?>
            <form class="d-flex flex-wrap align-items-center gap-2 mt-2" data-studio-assignment>
              <span><?= h($staffName) ?> · <?= h($labels ? implode(', ', $labels) : 'Chưa có quyền') ?></span>
              <input type="hidden" name="staff" value="<?= h((string)$staffId) ?>">
              <input type="hidden" name="remove_staff" value="1">
              <button type="submit" class="btn btn-sm btn-outline-danger">Gỡ quyền</button>
            </form>
          <?php endforeach; ?>
          <p class="small mt-3 mb-0">Gửi liên kết Studio cho nhân viên sau khi phân công. Họ mở bằng tài khoản nhân viên của mình.</p>
        </details>
        <?php endif; ?>

        <!-- ==================== KHU VỰC ĐIỀU HÀNH (BOTTOM DOCK) ==================== -->
        <div class="studio-panel">
          <ul class="nav nav-pills studio-dock-tabs mb-3 gap-1 border-bottom border-secondary pb-2" id="studioDockTabs" role="tablist">
            <li class="nav-item">
              <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tabDockProducts"><i class="bi bi-bag-check me-1"></i>Sản phẩm (<?= count($deals) ?>)</button>
            </li>
            <li class="nav-item">
              <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabDockVouchers"><i class="bi bi-ticket-perforated me-1"></i>Voucher / Ưu đãi</button>
            </li>
            <li class="nav-item">
              <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabDockSources"><i class="bi bi-collection-play me-1"></i>Nguồn video</button>
            </li>
            <li class="nav-item">
              <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabDockSyna"><i class="bi bi-robot me-1"></i>Trợ lý SYNA</button>
            </li>
            <li class="nav-item">
              <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabDockMetrics"><i class="bi bi-graph-up me-1"></i>Thống kê</button>
            </li>
            <li class="nav-item">
              <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tabDockRecordings"><i class="bi bi-film me-1"></i>Bản ghi</button>
            </li>
          </ul>

          <div class="tab-content" id="studioDockContent">
            <!-- TAB SẢN PHẨM -->
            <div class="tab-pane fade show active" id="tabDockProducts">
              <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                  <span class="text-muted small">Đang giới thiệu:</span>
                  <span id="currentPinnedTxt" class="badge bg-success rounded-pill px-3 py-1">
                    <?= $pinnedProduct ? h($pinnedProduct['ten_san_pham']) : 'Chưa có sản phẩm ghim' ?>
                  </span>
                  <span id="pinCountdown" class="badge bg-light border text-dark pin-countdown" <?= empty($live['ma_san_pham_ghim']) ? 'hidden' : '' ?>></span>
                  <button type="button" id="btnUnpinProduct" class="btn btn-sm btn-outline-danger" onclick="unpinProduct()" <?= empty($live['ma_san_pham_ghim']) ? 'hidden' : '' ?>>Bỏ ghim</button>
                </div>
                <div>
                  <label for="pinDurationSelect" class="studio-field-label mb-1">Thời lượng ghim mặc định</label>
                  <select id="pinDurationSelect" class="form-select form-select-sm" aria-label="Thời lượng ghim sản phẩm">
                    <option value="5">5 phút</option>
                    <option value="10" selected>10 phút</option>
                    <option value="15">15 phút</option>
                    <option value="0">Không giới hạn</option>
                  </select>
                </div>
              </div>

              <!-- FORM THÊM NHANH DEAL SẢN PHẨM -->
              <div class="p-3 mb-3 rounded-3 border" style="background: #f8faf8; border-color: var(--studio-border) !important;">
                <strong class="d-block mb-3 text-light"><i class="bi bi-plus-circle me-1 text-success"></i>Thêm sản phẩm vào phiên</strong>
                <form id="formAddDeal" onsubmit="submitAddDeal(event)">
                  <input type="hidden" name="csrf" value="<?= h($csrfToken) ?>">
                  <input type="hidden" name="live_id" value="<?= h($liveId) ?>">
                  <input type="hidden" name="product_id" id="dealProductId" required>

                  <div class="catalog-combobox mb-3">
                    <label for="catalogSearchInput" class="studio-field-label">Tìm sản phẩm theo tên, thương hiệu hoặc mã</label>
                    <div class="input-group">
                      <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                      <input type="search" id="catalogSearchInput" class="form-control" placeholder="Ví dụ: serum, L'Oréal hoặc 6376" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="catalogSearchResults" aria-expanded="false">
                    </div>
                    <div id="catalogSearchResults" class="catalog-results" role="list" hidden></div>
                  </div>

                  <div id="selectedProductCard" class="selected-product mb-3" hidden aria-live="polite">
                    <img id="selectedProductImage" src="" alt="">
                    <div class="min-w-0">
                      <strong id="selectedProductName" class="d-block"></strong>
                      <span id="selectedProductMeta" class="text-muted small"></span>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="clearSelectedProduct()">Chọn sản phẩm khác</button>
                  </div>

                  <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                      <label for="dealOriginalPrice" class="studio-field-label">Giá bán hiện tại</label>
                      <input type="text" id="dealOriginalPrice" class="form-control" value="Chọn sản phẩm trước" readonly>
                    </div>
                    <div class="col-md-4">
                      <label for="dealPriceInput" class="studio-field-label">Giá ưu đãi trong Live (VNĐ)</label>
                      <input type="number" name="gia_uu_dai_live" id="dealPriceInput" class="form-control" placeholder="Nhập giá ưu đãi" min="1000" required disabled>
                    </div>
                    <div class="col-md-2">
                      <label for="dealStockInput" class="studio-field-label">Số lượng giới hạn</label>
                      <input type="number" name="so_luong_kho_deal" id="dealStockInput" class="form-control" placeholder="Số lượng" min="1" required disabled>
                    </div>
                    <div class="col-md-2">
                      <button type="submit" id="btnAddDeal" class="btn btn-success w-100 fw-bold" disabled>Thêm vào Live</button>
                    </div>
                    <div class="col-md-6">
                      <label for="studioDealDuration" class="studio-field-label">Thời gian mở bán kể từ lúc thêm</label>
                      <select class="form-select" id="studioDealDuration" name="duration_minutes">
                        <option value="15">15 phút</option>
                        <option value="30" selected>30 phút</option>
                        <option value="60">60 phút</option>
                        <option value="0">Đến khi kết thúc live</option>
                      </select>
                    </div>
                  </div>
                </form>
              </div>

              <!-- DANH SÁCH DEALS TRONG PHIÊN -->
              <div class="table-responsive">
                <table class="table table-dark table-hover align-middle mb-0 extra-small">
                  <thead>
                    <tr class="text-muted border-secondary">
                      <th>Sản phẩm</th>
                      <th>Giá gốc</th>
                      <th>Giá Live</th>
                      <th>Số lượng</th>
                      <th>Hiển thị</th>
                      <th class="text-end">Hành động</th>
                    </tr>
                  </thead>
                  <tbody id="studioDealsTableBody">
                    <?php if (!empty($deals)): ?>
                      <?php foreach ($deals as $dl): ?>
                        <?php
                          $isThisPinned = ($live['ma_san_pham_ghim'] ?? '') == ($dl['ma_san_pham'] ?? '');
                        ?>
                        <tr id="dealRow_<?= h($dl['deal_id'] ?? $dl['ma_san_pham']) ?>">
                          <td>
                            <div class="deal-product-cell">
                              <img class="deal-product-image" src="<?= h($dl['hinh_anh'] ?? '') ?>" alt="">
                              <div>
                                <strong class="d-block"><?= h($dl['ten_san_pham'] ?? $dl['ma_san_pham']) ?></strong>
                                <small class="text-muted"><?= h($dl['thuong_hieu'] ?? '') ?> · Mã <?= h($dl['ma_san_pham']) ?></small>
                                <?php if ($isThisPinned): ?>
                                  <span class="badge bg-danger rounded-pill mt-1">Đang ghim</span>
                                <?php endif; ?>
                              </div>
                            </div>
                          </td>
                          <td><?= vnd($dl['gia_kho'] ?? 0) ?></td>
                          <td class="text-success fw-bold"><?= vnd($dl['gia_uu_dai_live'] ?? 0) ?></td>
                          <td><span class="badge bg-light border text-dark"><?= (int)($dl['so_luong_kho_deal'] ?? 0) ?> SP</span><small class="d-block text-muted mt-1">Tồn: <?= $dl['ton_kho'] === null ? 'Chưa rõ' : number_format((int)$dl['ton_kho']) ?></small></td>
                          <td class="text-muted"><?= $isThisPinned ? '<span data-pin-row-countdown>Đang tính…</span>' : 'Trong danh sách' ?></td>
                          <td class="text-end">
                            <button type="button" class="btn btn-sm btn-success fw-bold" onclick="pinProduct('<?= h($dl['ma_san_pham']) ?>', <?= (float)$dl['gia_uu_dai_live'] ?>, <?= (int)($dl['so_luong_kho_deal'] ?? 0) ?>, '<?= h(addslashes((string)($dl['ten_san_pham'] ?? $dl['ma_san_pham']))) ?>')">
                              <i class="bi bi-pin-angle-fill me-1"></i>Ghim
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger" aria-label="Gỡ sản phẩm khỏi phiên" onclick="deleteDeal('<?= h($dl['deal_id'] ?? '') ?>')">
                              <i class="bi bi-trash"></i>
                            </button>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <tr id="dealsEmptyRow">
                        <td colspan="6" class="text-center text-muted p-4">Chưa có sản phẩm trong phiên. Hãy tìm và thêm sản phẩm ở phía trên.</td>
                      </tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- TAB VOUCHER / ƯU ĐÃI -->
            <div class="tab-pane fade" id="tabDockVouchers">
              <?php if ($canManageVoucher): ?>
              <div class="row g-3">
                <?php if ($role === 'admin'): ?>
                <!-- FORM TẠO NHANH VOUCHER VÀ PHÁT NGAY -->
                <div class="col-md-7">
                  <div class="p-3 rounded-3" style="background: rgba(255,255,255,0.03); border: 1px solid var(--studio-border);">
                    <h6 class="text-warning fw-bold mb-3"><i class="bi bi-lightning-charge-fill me-1"></i>+ Tạo &amp; Phát Voucher chớp nhoáng (Flash Drop)</h6>
                    <form id="formQuickVoucher" onsubmit="submitQuickVoucher(event)" class="row g-2">
                      <div class="col-md-8">
                        <label class="form-label extra-small text-muted mb-1">Tên Voucher</label>
                        <input type="text" name="ten_voucher" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="VD: Tri ân khách Live 50K" value="Flash Deal Live 50K" required>
                      </div>
                      <div class="col-md-4">
                        <label class="form-label extra-small text-muted mb-1">Mã Code (In hoa)</label>
                        <input type="text" name="ma_code" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="VD: LIVE50K" value="LIVE<?= strtoupper(substr(bin2hex(random_bytes(2)), 0, 4)) ?>" required>
                      </div>
                      <div class="col-md-4">
                        <label class="form-label extra-small text-muted mb-1">Loại giảm</label>
                        <select name="loai_giam" class="form-select form-select-sm bg-dark text-light border-secondary">
                          <option value="fixed">Số tiền cố định (VNĐ)</option>
                          <option value="percent">Phần trăm (%)</option>
                        </select>
                      </div>
                      <div class="col-md-4">
                        <label class="form-label extra-small text-muted mb-1">Giá trị giảm</label>
                        <input type="number" name="gia_tri_giam" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="VD: 50000 hoặc 20" value="50000" required>
                      </div>
                      <div class="col-md-4">
                        <label class="form-label extra-small text-muted mb-1">Thời lượng phát</label>
                        <select name="thoi_luong_phut" class="form-select form-select-sm bg-dark text-light border-secondary">
                          <option value="5">5 Phút</option>
                          <option value="10" selected>10 Phút</option>
                          <option value="15">15 Phút</option>
                          <option value="30">30 Phút</option>
                        </select>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label extra-small text-muted mb-1">Đơn tối thiểu (VNĐ)</label>
                        <input type="number" name="gia_tri_don_toi_thieu" class="form-control form-control-sm bg-dark text-light border-secondary" value="200000">
                      </div>
                      <div class="col-md-6">
                        <label class="form-label extra-small text-muted mb-1">Số lượng voucher</label>
                        <input type="number" name="so_luong" class="form-control form-control-sm bg-dark text-light border-secondary" value="100">
                      </div>
                      <div class="col-12 text-end mt-3">
                        <button type="submit" class="btn btn-sm btn-warning fw-bold px-3 rounded-pill text-dark">
                          <i class="bi bi-broadcast me-1"></i>Tạo &amp; Phát Lên Màn Hình Ngay
                        </button>
                      </div>
                    </form>
                  </div>
                </div>

                <?php endif; ?>
                <!-- TRẠNG THÁI VOUCHER ĐANG PHÁT & DANH SÁCH CÓ SẴN -->
                <div class="col-md-5">
                  <div class="p-3 rounded-3 mb-3 border border-secondary" style="background: rgba(255,255,255,0.03);">
                    <h6 class="fw-bold text-light mb-2"><i class="bi bi-broadcast text-danger me-1"></i>Voucher đang phát trên màn hình:</h6>
                    <div id="activeVoucherBox">
                      <?php if (!empty($activeVoucher)): ?>
                        <div class="p-2.5 bg-success bg-opacity-25 border border-success rounded-3 mb-2">
                          <strong class="d-block text-success fs-6"><i class="bi bi-ticket-perforated-fill me-1"></i>[<?= h($activeVoucher['ma_code']) ?>] <?= h($activeVoucher['ten_voucher']) ?></strong>
                          <small class="text-light d-block">Giảm: <strong><?= $activeVoucher['loai_giam'] === 'percent' ? $activeVoucher['gia_tri_giam'] . '%' : vnd($activeVoucher['gia_tri_giam']) ?></strong> · Hiệu lực đến: <?= h($activeVoucher['ket_thuc']) ?></small>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-danger w-100 rounded-pill" onclick="endVoucherDrop()">
                          <i class="bi bi-x-circle me-1"></i>Kết thúc phát voucher này
                        </button>
                      <?php else: ?>
                        <p class="text-muted small mb-0">Hiện chưa có voucher nào đang phát trên màn hình.</p>
                      <?php endif; ?>
                    </div>
                  </div>

                  <!-- PHÁT VOUCHER CÓ SẴN TỪ HỆ THỐNG -->
                  <div class="p-3 rounded-3 border border-secondary" style="background: rgba(255,255,255,0.03);">
                    <label class="form-label extra-small text-muted mb-1">Hoặc chọn Voucher có sẵn:</label>
                    <div class="d-flex gap-2">
                      <select id="selectExistingVoucher" class="form-select form-select-sm bg-dark text-light border-secondary">
                        <option value="">-- Chọn voucher hệ thống --</option>
                        <?php foreach ($availableVouchers ?? [] as $av): ?>
                          <option value="<?= h($av['ma_code'] ?? '') ?>">[<?= h($av['ma_code'] ?? '') ?>] <?= h($av['ten_voucher'] ?? '') ?></option>
                        <?php endforeach; ?>
                      </select>
                      <button type="button" class="btn btn-sm btn-outline-warning text-nowrap fw-bold" onclick="dropExistingVoucher()">
                        Phát ngay
                      </button>
                    </div>
                  </div>
                </div>
              </div>
              <?php else: ?>
              <p class="small">Bạn chưa được phân công quản lý voucher của phiên này.</p>
              <?php endif; ?>
            </div>
            <!-- TAB NGUỒN VIDEO -->
            <div class="tab-pane fade" id="tabDockSources">
              <div class="row g-3">
                <div class="col-md-6">
                  <div class="p-3 rounded-3 border border-secondary" style="background: rgba(255,255,255,0.03);">
                    <strong class="d-block text-light small mb-2"><i class="bi bi-collection-play me-1 text-primary"></i>Chọn video tải lên để phát:</strong>
                    <p class="text-muted extra-small mb-3">Chọn video MP4/WebM có sẵn trên máy để phát cho người xem.</p>
                    <button type="button" class="btn btn-sm btn-outline-light rounded-pill px-3" onclick="openFilePickerForSource('video')">
                      <i class="bi bi-upload me-1"></i>Chọn tệp video từ máy tính
                    </button>
                  </div>
                </div>
                <div class="col-md-6">
                  <div class="p-3 rounded-3 border border-secondary bg-white">
                    <strong class="d-block text-light mb-2"><i class="bi bi-display me-1 text-warning"></i>OBS Studio (tùy chọn nâng cao)</strong>
                    <span class="badge bg-secondary mb-2">Chưa cấu hình</span>
                    <p class="text-muted small mb-0">Bạn không cần OBS khi phát bằng camera, microphone hoặc chia sẻ màn hình trên trình duyệt. Mục này chỉ dùng khi hệ thống đã được cấu hình riêng cho OBS.</p>
                  </div>
                </div>
              </div>
            </div>

            <!-- TAB TRỢ LÝ SYNA -->
            <div class="tab-pane fade" id="tabDockSyna">
              <div class="p-3 rounded-3 border border-secondary" style="background: rgba(255,255,255,0.03);">
                <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                  <div>
                    <strong class="d-block text-light"><i class="bi bi-robot text-success me-2"></i>Trợ lý SYNA trong phiên livestream</strong>
                    <small class="text-muted">SYNA chỉ trả lời khi người xem gọi @syna kèm câu hỏi.</small>
                    <?php if ($canPublish): ?>
                      <label class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" id="studioSynaToggle" <?= !empty($live['bat_ai_cohost']) ? 'checked' : '' ?>>
                        <span class="form-check-label">Bật trợ lý trong chat</span>
                      </label>
                    <?php endif; ?>
                  </div>
                  <button type="button" class="btn btn-sm btn-success rounded-pill px-3 fw-bold" onclick="sendSynaReminder()">
                    <i class="bi bi-chat-heart-fill me-1"></i>Gửi lời nhắc hỏi SYNA vào chat
                  </button>
                </div>
                <div class="alert alert-dark border-secondary small text-light mb-0">
                  <i class="bi bi-info-circle me-1 text-info"></i>
                  Khi người xem chỉ gõ <code>@syna</code> mà không kèm câu hỏi, hệ thống gửi một lời chào ngắn và không xử lý tư vấn.
                </div>
              </div>
            </div>

            <!-- TAB THỐNG KÊ -->
            <div class="tab-pane fade" id="tabDockMetrics">
              <div class="row g-3">
                <div class="col-md-3">
                  <div class="p-3 bg-dark rounded-3 border border-secondary text-center">
                    <span class="text-muted extra-small d-block">Người xem hiện tại</span>
                    <strong class="fs-4 text-primary" id="metricActiveViewers">0</strong>
                  </div>
                </div>
                <div class="col-md-3">
                  <div class="p-3 bg-dark rounded-3 border border-secondary text-center">
                    <span class="text-muted extra-small d-block">Bình luận trong phiên</span>
                    <strong class="fs-4 text-info" id="metricChatMessages">0</strong>
                  </div>
                </div>
                <div class="col-md-3">
                  <div class="p-3 bg-dark rounded-3 border border-secondary text-center">
                    <span class="text-muted extra-small d-block">Tổng lượt xem</span>
                    <strong class="fs-4 text-light"><?= number_format((int)($live['luot_xem'] ?? 0)) ?></strong>
                  </div>
                </div>
                <div class="col-md-3">
                  <div class="p-3 bg-dark rounded-3 border border-secondary text-center">
                    <span class="text-muted extra-small d-block">Đơn hàng tạo ra</span>
                    <strong class="fs-4 text-warning"><?= (int)($live['tong_don_hang'] ?? 0) ?></strong>
                  </div>
                </div>
                <div class="col-md-3">
                  <div class="p-3 bg-dark rounded-3 border border-secondary text-center">
                    <span class="text-muted extra-small d-block">Doanh thu Live</span>
                    <strong class="fs-4 text-success"><?= vnd($live['tong_doanh_thu'] ?? 0) ?></strong>
                  </div>
                </div>
              </div>
            </div>

            <!-- TAB BẢN GHI -->
            <div class="tab-pane fade" id="tabDockRecordings">
              <div class="p-3 rounded-3 border border-secondary" style="background: rgba(255,255,255,0.03);">
                <strong class="d-block text-light small mb-2"><i class="bi bi-film me-1 text-info"></i>Tình trạng bản ghi:</strong>
                <p class="text-muted extra-small mb-2">Nếu phiên này bật ghi hình, video xem lại chỉ xuất hiện sau khi hệ thống kiểm tra tệp đã hoàn tất và phát được.</p>
                <div id="recordingDetailsBox">
                  <?php $studioRecordingStatus = (string)($live['recording_status'] ?? 'not_started'); $studioRecordingAvailable = !empty($live['recording_available']) && trim((string)($live['recording_url'] ?? '')) !== ''; ?>
                  <span class="badge bg-secondary rounded-pill px-3 py-1">Trạng thái: <?= h($studioRecordingStatus) ?></span>
                  <?php if ($studioRecordingAvailable): ?>
                    <div class="mt-2">
                      <a href="<?= h($live['recording_url']) ?>" target="_blank" class="btn btn-sm btn-outline-success rounded-pill px-3">
                        <i class="bi bi-play-circle me-1"></i>Xem lại video bản ghi
                      </a>
                    </div>
                  <?php elseif ($studioRecordingStatus === 'replay_ready'): ?>
                    <div class="small text-warning mt-2">Bản ghi không khả dụng.</div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ==================== CỘT PHẢI: CHAT REALTIME (YOUTUBE LIVE STYLE) ==================== -->
      <div class="studio-chat-column">
        <div class="studio-chat-container">
          <!-- CHAT HEADER -->
          <div class="p-2.5 border-bottom border-secondary d-flex align-items-center justify-content-between bg-dark">
            <div class="d-flex align-items-center gap-2">
              <strong class="text-light small"><i class="bi bi-chat-left-text-fill text-success me-1.5"></i>Trò chuyện trực tiếp</strong>
              <span id="chatCountBadge" class="badge bg-secondary rounded-pill extra-small">0</span>
              <span id="chatLiveStatus" class="badge <?= $liveStatus === 'live' ? 'bg-success' : 'bg-light text-dark border' ?>"><?= $liveStatus === 'live' ? 'Đang nhận tin' : 'Mở khi bắt đầu Live' ?></span>
            </div>
            <div class="btn-group btn-group-sm">
              <button type="button" class="btn btn-outline-secondary btn-sm active extra-small px-2 py-0.5" id="btnFilterAllChat" onclick="filterChat('all')">Tất cả</button>
              <button type="button" class="btn btn-outline-secondary btn-sm extra-small px-2 py-0.5" id="btnFilterSynaChat" onclick="filterChat('syna')">@syna</button>
            </div>
          </div>

          <!-- PINNED COMMENT BANNER (NẾU CÓ) -->
          <div id="studioPinnedCommentBanner" class="pin-comment-banner" style="display: none;">
            <div class="d-flex align-items-center gap-2 text-truncate">
              <i class="bi bi-pin-angle-fill text-warning"></i>
              <span id="studioPinnedCommentText" class="text-truncate"></span>
            </div>
            <button type="button" class="btn btn-link text-dark p-0 ms-2" onclick="unpinComment()" title="Bỏ ghim">
              <i class="bi bi-x"></i>
            </button>
          </div>

          <!-- CHAT MESSAGES BODY -->
          <div id="studioChatBody" class="studio-chat-messages">
            <div class="studio-chat-empty" data-chat-empty>
              <i class="bi bi-chat-dots d-block fs-3 mb-1 text-secondary"></i>
              Chưa có bình luận. Tin nhắn mới sẽ xuất hiện tại đây mà không cần tải lại trang.
            </div>
          </div>

          <!-- CHAT INPUT FOOTER -->
          <div class="p-2.5 border-top border-secondary studio-chat-compose">
            <div id="studioChatReply" class="alert alert-success py-1 mb-2" hidden><span></span> <button type="button" class="btn btn-link btn-sm" onclick="setStudioChatReply(null)">Bỏ trả lời</button></div>
            <form id="studioChatForm" onsubmit="sendStudioChat(event)" class="d-flex gap-2">
              <input type="text" id="studioChatInput" class="form-control form-control-sm bg-dark text-light border-secondary" placeholder="Nhập tin nhắn với tư cách Admin..." autocomplete="off">
              <button type="submit" class="btn btn-sm btn-primary px-3 fw-bold" style="background: var(--studio-primary); border: none;">
                <i class="bi bi-send-fill"></i>
              </button>
            </form>
            <div class="mt-1 text-muted extra-small">Nhấn Enter để gửi. Tin nhắn được lưu trong đúng phiên này.</div>
          </div>
        </div>
      </div>
    </div>
  </main>

  <!-- SCRIPTS -->
  <script src="<?= BASE_URL ?>/assets/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/livekit-client@2.6.0/dist/livekit-client.umd.min.js" crossorigin="anonymous"></script>
  <script src="<?= BASE_URL ?>/assets/js/live-studio-media.js?v=<?= time() ?>"></script>

  <script>
    // GLOBAL STATE
    const LIVE_ID = '<?= addslashes($liveId) ?>';
    const CSRF_TOKEN = '<?= addslashes($csrfToken) ?>';
    const BASE_URL = '<?= addslashes(BASE_URL) ?>';
    const INITIAL_LIVE_STATUS = '<?= addslashes($liveStatus) ?>';
    const CAN_PUBLISH = <?= $canPublish ? 'true' : 'false' ?>;
    let room = null;
    let studioMedia = null;
    let publisherToken = '';
    let publisherTokenRefreshAt = 0;
    let activeStudioSource = 'camera';
    let isStreaming = false;
    let isPaused = false;
    let streamActionPending = false;
    let publisherHeartbeatPending = false;
    let browserRecorder = null;
    let browserRecordingBlob = null;
    let browserRecordingDone = null;
    let browserRecordingLimitReached = false;
    let studioEnded = false;
    const browserRecordingLimit = 256 * 1024 * 1024;
    const browserRecordingId = window.crypto?.randomUUID?.() || '';
    const browserRecordingMime = window.MediaRecorder
      ? ['video/mp4;codecs=avc1.42001f,mp4a.40.2', 'video/mp4'].find(type => MediaRecorder.isTypeSupported(type))
      : null;
    let streamTimer = null;
    let streamSeconds = 0;
    let vuInterval = null;
    let currentPinnedProductId = '<?= addslashes((string)($live['ma_san_pham_ghim'] ?? '')) ?>';
    let lastChatTimestamp = 0;
    let chatMessages = [];
    // Vòng cứu hộ @syna: câu hỏi còn 'pending' quá 6 s thì nhân sự trong studio nhận lại (tối đa 120 s, mỗi câu thử một lần).
    let synaServerOffsetMs = 0;
    const synaPending = new Map();
    const synaRescueTried = new Set();
    let synaRescueInFlight = false;
    let activeChatFilter = 'all';
    let selectedCatalogProduct = null;
    const selectedCatalogProducts = new Map();
    let catalogSearchTimer = null;
    let catalogSearchController = null;
    let pinEndsAt = <?= (int)(strtotime((string)($live['deal_ket_thuc'] ?? '')) ?: 0) ?>;
    let pinWaiting = <?= !empty($live['pin_waiting_for_live']) ? 'true' : 'false' ?>;
    let pinServerOffsetMs = 0;

    async function fetchStudioJson(url, options = {}) {
      const response = await fetch(url, options);
      const contentType = (response.headers.get('content-type') || '').toLowerCase();
      const raw = await response.text();
      if (!contentType.includes('application/json')) {
        console.error('[SkinSyntax Live] non_json_response', {url: response.url, status: response.status, contentType});
        throw new Error(`Máy chủ trả về dữ liệu không hợp lệ (HTTP ${response.status}). Vui lòng thử lại hoặc gửi mã lỗi này cho người quản trị.`);
      }
      let data;
      try {
        data = raw ? JSON.parse(raw) : {};
      } catch (error) {
        console.error('[SkinSyntax Live] invalid_json_response', {url: response.url, status: response.status});
        throw new Error(`Không đọc được phản hồi từ máy chủ (HTTP ${response.status}).`);
      }
      if (!response.ok && !data.message) data.message = `Yêu cầu thất bại (HTTP ${response.status}).`;
      return data;
    }

    // 1. KHỞI TẠO STUDIO
    document.addEventListener('DOMContentLoaded', async () => {
      const synaToggle = document.getElementById('studioSynaToggle');
      synaToggle?.addEventListener('change', async () => {
        const enabled = synaToggle.checked;
        synaToggle.disabled = true;
        try {
          const body = new URLSearchParams({csrf: CSRF_TOKEN, room_id: LIVE_ID, action: 'syna', enabled: enabled ? '1' : '0'});
          const data = await fetchStudioJson(BASE_URL + '/index.php?r=api_live_manage', {method: 'POST', body});
          if (!data.ok) throw new Error(data.message || 'Chưa cập nhật được trợ lý SYNA.');
          showStudioNotice(enabled ? 'Đã bật SYNA trong chat.' : 'Đã tắt SYNA trong chat.');
        } catch (error) {
          synaToggle.checked = !enabled;
          showStudioAlert(error.message);
        } finally {
          synaToggle.disabled = false;
        }
      });
      document.getElementById('studioFullscreen')?.addEventListener('click', async () => {
        try {
          if (document.fullscreenElement) await document.exitFullscreen();
          else await document.getElementById('studioWorkspace').requestFullscreen();
        } catch {
          showStudioAlert('Trình duyệt chưa mở được chế độ toàn màn hình.');
        }
      });
      if (CAN_PUBLISH) {
        initPreviewMedia();
        refreshMediaDevices();
      }
      document.querySelectorAll('[data-studio-assignment]').forEach(form => {
        form.addEventListener('submit', async event => {
          event.preventDefault();
          const button = form.querySelector('button[type="submit"]');
          button.disabled = true;
          try {
            const body = new URLSearchParams(new FormData(form));
            body.set('csrf', CSRF_TOKEN);
            body.set('room_id', LIVE_ID);
            body.set('action', 'assign');
            const result = await fetchStudioJson(BASE_URL + '/index.php?r=api_live_manage', {method: 'POST', body});
            if (!result.ok) throw new Error(result.message || 'Không lưu được phân công.');
            if (body.get('remove_staff') === '1') form.remove();
            showStudioNotice('Đã lưu phân công. Danh sách quyền cập nhật khi mở lại Studio.');
          } catch (error) {
            showStudioAlert(error.message);
          } finally {
            button.disabled = false;
          }
        });
      });
      startHeartbeatPoll();
      loadChatHistory();
      bindCatalogSearch();
      refreshStudioProducts();
      // Keep the deal/pin panel in sync when another admin or staff member
      // changes the same session. DataChannel remains the fast path; polling
      // is the recovery path after a reconnect or a page refresh.
      setInterval(refreshStudioProducts, 3000);
      updatePinCountdown();
      setInterval(updatePinCountdown, 1000);
      if (CAN_PUBLISH && INITIAL_LIVE_STATUS === 'live') {
        showStudioNotice('Phiên đang diễn ra. Kiểm tra nguồn phát rồi bấm Bắt đầu phát trực tiếp để phát từ tab này.');
      }
    });

    // 2. KHỞI TẠO MEDIA PREVIEW
    async function initPreviewMedia() {
      const videoEl = document.getElementById('studioPreviewVideo');
      try {
        studioMedia = new LiveStudioMedia(videoEl, (sourceKind) => {
          if (sourceKind === 'screen') {
            activeStudioSource = '';
            document.getElementById('lblActiveSource').textContent = 'Đã dừng chia sẻ';
            showStudioAlert('Chia sẻ màn hình đã kết thúc. Camera và microphone vẫn giữ nguyên trạng thái tắt; hãy chủ động chọn nguồn phát tiếp theo.');
          } else {
            showStudioAlert('Nguồn phát đã kết thúc. Hãy chủ động chọn một nguồn khác để tiếp tục.');
          }
        });
        await studioMedia.select('camera', null, false);
        document.getElementById('lblActiveSource').textContent = 'Camera';
        startVuMeter();
      } catch (err) {
        console.warn('initPreviewMedia error:', err);
        showStudioAlert('Không thể mở Camera/Mic mặc định: ' + (err.message || 'Hãy kiểm tra quyền trình duyệt'));
      }
    }

    let backgroundRevision = 0;
    async function setStudioCameraBackdrop(input) {
      if (!studioMedia) {
        showStudioAlert('Hãy mở camera trước khi chọn ảnh nền.');
        return;
      }
      const revision = ++backgroundRevision;
      const clear = document.getElementById('studioClearBackdrop');
      if (!input) {
        studioMedia.cameraBackdrop = null;
        clear.hidden = true;
        return;
      }
      const file = input.files[0];
      input.value = '';
      if (!file) return;
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
        showStudioAlert('Hãy chọn ảnh JPG, PNG hoặc WebP dưới 5 MB.');
        return;
      }
      const image = new Image();
      const url = URL.createObjectURL(file);
      image.src = url;
      try {
        await image.decode();
        if (revision === backgroundRevision) {
          studioMedia.cameraBackdrop = image;
          clear.hidden = false;
        }
      } catch {
        showStudioAlert('Không đọc được ảnh nền camera.');
      } finally {
        URL.revokeObjectURL(url);
      }
    }

    // VU METER
    function startVuMeter() {
      if (vuInterval) clearInterval(vuInterval);
      vuInterval = setInterval(() => {
        if (!studioMedia) return;
        const level = studioMedia.getAudioLevel();
        const fillEl = document.getElementById('vuMeterFill');
        const txtEl = document.getElementById('vuLevelTxt');
        if (fillEl) fillEl.style.width = level + '%';
        if (txtEl) txtEl.textContent = level + '%';
      }, 100);
    }

    // QUÉT THIẾT BỊ MEDIA
    async function refreshMediaDevices() {
      try {
        const devices = await navigator.mediaDevices.enumerateDevices();
        const camSelect = document.getElementById('studioCameraSelect');
        const micSelect = document.getElementById('studioMicSelect');

        camSelect.innerHTML = '<option value="">-- Mặc định --</option>';
        micSelect.innerHTML = '<option value="">-- Mặc định --</option>';

        devices.forEach((d, idx) => {
          if (d.kind === 'videoinput') {
            const opt = document.createElement('option');
            opt.value = d.deviceId;
            opt.textContent = d.label || `Camera ${idx + 1}`;
            camSelect.appendChild(opt);
          } else if (d.kind === 'audioinput') {
            const opt = document.createElement('option');
            opt.value = d.deviceId;
            opt.textContent = d.label || `Microphone ${idx + 1}`;
            micSelect.appendChild(opt);
          }
        });

        camSelect.onchange = () => {
          studioMedia.select('camera', null, false, camSelect.value, micSelect.value);
        };
        micSelect.onchange = () => {
          studioMedia.select('camera', null, false, camSelect.value, micSelect.value);
        };
      } catch (e) {
        console.warn('enumerateDevices error:', e);
      }
    }

    // TẮT / BẬT CAMERA
    function toggleCamera() {
      if (!studioMedia) return;
      const isMuted = studioMedia.toggleCameraMute();
      const btn = document.getElementById('btnToggleCam');
      const lbl = document.getElementById('lblToggleCam');
      if (isMuted) {
        btn.classList.replace('btn-outline-light', 'btn-danger');
        lbl.textContent = 'Bật Camera';
        document.getElementById('iconToggleCam')?.classList.replace('bi-camera-video-fill', 'bi-camera-video-off-fill');
      } else {
        btn.classList.replace('btn-danger', 'btn-outline-light');
        lbl.textContent = 'Tắt Camera';
        document.getElementById('iconToggleCam')?.classList.replace('bi-camera-video-off-fill', 'bi-camera-video-fill');
      }
    }

    // TẮT / BẬT MIC
    function toggleMicrophone() {
      if (!studioMedia) return;
      const isMuted = studioMedia.toggleMicMute();
      const btn = document.getElementById('btnToggleMic');
      const lbl = document.getElementById('lblToggleMic');
      if (isMuted) {
        btn.classList.replace('btn-outline-light', 'btn-danger');
        lbl.textContent = 'Bật Mic';
        document.getElementById('iconToggleMic')?.classList.replace('bi-mic-fill', 'bi-mic-mute-fill');
      } else {
        btn.classList.replace('btn-danger', 'btn-outline-light');
        lbl.textContent = 'Tắt Mic';
        document.getElementById('iconToggleMic')?.classList.replace('bi-mic-mute-fill', 'bi-mic-fill');
      }
    }

    // CHIA SẺ MÀN HÌNH
    async function toggleScreenShare() {
      if (!studioMedia) return;
      try {
        await studioMedia.select('screen');
        activeStudioSource = 'screen';
        document.getElementById('lblActiveSource').textContent = 'Màn hình';
      } catch (err) {
        showStudioAlert('Không thể chia sẻ màn hình: ' + err.message);
      }
    }

    // CHUYỂN NGUỒN MEDIA
    async function switchMediaSource(kind) {
      if (!studioMedia) return;
      try {
        await studioMedia.select(kind);
        activeStudioSource = kind === 'file' ? 'video' : kind;
        document.getElementById('lblActiveSource').textContent = kind === 'camera' ? 'Camera' : (kind === 'screen' ? 'Màn hình' : 'Video AI');
      } catch (err) {
        showStudioAlert('Không thể đổi nguồn phát: ' + err.message);
      }
    }

    function openFilePickerForSource(kind) {
      document.getElementById('studioFileInput').click();
    }

    async function handleFileSourceSelected(input) {
      const file = input.files?.[0];
      if (!file || !studioMedia) return;
      try {
        await studioMedia.select('file', file, true);
        activeStudioSource = 'video';
        document.getElementById('lblActiveSource').textContent = 'Video: ' + file.name.substring(0, 15) + '...';
      } catch (e) {
        showStudioAlert('Lỗi mở file video: ' + e.message);
      }
    }

    // ==================== LIVE STREAMING CONTROLS ====================
    async function fetchPublisherGrant(preflight = false) {
      const grant = await fetchStudioJson(BASE_URL + '/index.php?r=api_live_token&id=' + encodeURIComponent(LIVE_ID) + '&studio=1' +
        (preflight ? '&preflight=1' : ''), {cache: 'no-store'});
      if (!grant.ok || !grant.data?.can_publish || !grant.data?.participant_token) {
        throw new Error(grant.message || 'Không thể cấp quyền phát trực tiếp');
      }
      publisherToken = grant.data.participant_token;
      publisherTokenRefreshAt = Date.now() + 50 * 60 * 1000;
      return grant.data;
    }

    async function writeStudioStreamState(state) {
      if (['live', 'heartbeat'].includes(state) && Date.now() >= publisherTokenRefreshAt) {
        await fetchPublisherGrant();
      }
      const result = await fetchStudioJson(BASE_URL + '/index.php?r=api_live_stream_state', {
        method: 'POST',
        body: new URLSearchParams({
          csrf: CSRF_TOKEN, live_id: LIVE_ID, state, source: activeStudioSource, publisher_token: publisherToken,
          browser_recording_supported: browserRecordingMime && browserRecordingId ? '1' : '0',
          browser_recording_id: browserRecordingId
        })
      });
      if (!result.ok) throw new Error(result.message || 'Không thể đồng bộ trạng thái phát');
      return result;
    }

    function startBrowserRecording() {
      if (browserRecorder || browserRecordingDone) return;
      const media = studioMedia.output;
      const tracks = media.getVideoTracks();
      if (studioMedia.source?.audio_fallback !== true) tracks.push(...media.getAudioTracks());
      const recorder = new MediaRecorder(new MediaStream(tracks), {
        mimeType: browserRecordingMime, videoBitsPerSecond: 750000, audioBitsPerSecond: 64000
      });
      const chunks = [];
      let bytes = 0;
      browserRecordingDone = new Promise(resolve => {
        recorder.ondataavailable = ({data}) => {
          if (!data.size || browserRecordingLimitReached) return;
          if (bytes + data.size > browserRecordingLimit) {
            browserRecordingLimitReached = true;
            if (recorder.state !== 'inactive') recorder.stop();
            showStudioAlert('Bản ghi vượt giới hạn 256 MB. Phiên vẫn đang phát.');
            return;
          }
          bytes += data.size;
          chunks.push(data);
        };
        recorder.onstop = () => {
          browserRecordingBlob = browserRecordingLimitReached || !bytes ? null : new Blob(chunks, {type: 'video/mp4'});
          resolve();
        };
        recorder.onerror = () => {
          browserRecordingLimitReached = true;
          showStudioAlert('Trình duyệt không ghi hình được. Phiên vẫn đang phát.');
        };
      });
      recorder.start(1000);
      browserRecorder = recorder;
    }

    async function sendBrowserRecording() {
      if (browserRecorder?.state !== 'inactive') browserRecorder?.stop();
      await browserRecordingDone;
      const blob = browserRecordingBlob;
      if (!blob) throw new Error('Không có bản ghi MP4 để tải lên.');
      const update = (action) => fetchStudioJson(BASE_URL + '/index.php?r=api_live_browser_recording', {
        method: 'POST',
        body: new URLSearchParams({
          csrf: CSRF_TOKEN, live_id: LIVE_ID, size: String(blob.size), action, browser_recording_id: browserRecordingId
        })
      });
      const grant = await update('prepare');
      if (!grant.ok) throw new Error(grant.message || 'Chưa cấp được quyền tải bản ghi.');
      if (!grant.complete) {
        const response = await fetch(grant.upload_url, {
          method: 'PUT', credentials: 'omit', body: blob,
          headers: {'Content-Type': 'video/mp4', 'If-None-Match': '*'}
        }).catch(() => null);
        if (response && !response.ok && response.status !== 412) {
          throw new Error('R2 chưa nhận bản ghi. Hãy kiểm tra quyền tải lên và bấm lưu lại.');
        }
        const saved = await update('complete');
        if (!saved.ok) throw new Error(saved.message || 'Chưa xác minh được bản ghi trên R2.');
      }
      browserRecordingBlob = null;
    }

    async function refreshStudioPublisherHeartbeat() {
      if (!isStreaming || isPaused || streamActionPending || publisherHeartbeatPending || room?.state !== 'connected') return;
      publisherHeartbeatPending = true;
      try {
        await writeStudioStreamState('heartbeat');
      } catch (error) {
        console.warn('[SkinSyntax Live] studio_publisher_heartbeat_failed', {name: error.name});
      } finally {
        publisherHeartbeatPending = false;
      }
    }

    async function startStreaming() {
      if (!CAN_PUBLISH || streamActionPending || isStreaming) return;
      const btnGo = document.getElementById('btnGoLive');
      btnGo.disabled = true;
      btnGo.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Đang kết nối phòng phát...';

      try {
        // 1. LẤY TOKEN LIVEKIT PUBLISHER
        const grant = await fetchPublisherGrant(true);
        const livekitUrl = grant.server_url;
        if (!livekitUrl) throw new Error('Hệ thống chưa có địa chỉ phòng phát.');

        // 2. KẾT NỐI LIVEKIT ROOM
        room = new LivekitClient.Room({ adaptiveStream: true, dynacast: true });

        room.on(LivekitClient.RoomEvent.ConnectionStateChanged, (state) => {
          console.info('[SkinSyntax Live] studio_room_state', state);
        });
        room.on(LivekitClient.RoomEvent.LocalTrackPublished, (publication) => {
          console.info('[SkinSyntax Live] studio_local_track_published', {kind: publication?.kind || 'unknown', source: publication?.source || 'unknown'});
        });
        room.on(LivekitClient.RoomEvent.TrackSubscribed, (track, publication, participant) => {
          console.info('[SkinSyntax Live] studio_track_subscribed', {kind: track?.kind || publication?.kind || 'unknown', participant: participant?.identity || 'unknown'});
        });

        // LẮNG NGHE SỰ KIỆN DATA CHANNEL (REALTIME ZERO-LAG CHAT, PIN, VOUCHER)
        room.on(LivekitClient.RoomEvent.DataReceived, (payload, participant) => {
          try {
            const str = new TextDecoder().decode(payload);
            const msg = JSON.parse(str);
            handleDataChannelMessage(msg);
          } catch (e) {}
        });

        room.on(LivekitClient.RoomEvent.Reconnecting, () => {
          if (browserRecorder?.state === 'recording') browserRecorder.pause();
        });
        room.on(LivekitClient.RoomEvent.Disconnected, () => {
          updateConnectionState('disconnected', 'Mất kết nối phòng phát');
          if (!isStreaming || streamActionPending) return;
          if (browserRecorder?.state === 'recording') browserRecorder.pause();
          isStreaming = false;
          isPaused = false;
          clearInterval(streamTimer);
          btnGo.disabled = false;
          btnGo.textContent = 'Kết nối lại để phát';
          btnGo.style.display = 'inline-block';
          document.getElementById('btnPauseLive').style.display = 'none';
          document.getElementById('studioLiveTag').style.display = 'none';
        });
        room.on(LivekitClient.RoomEvent.Reconnected, () => {
          updateConnectionState('connected', 'Đã kết nối lại phòng phát');
          if (!isPaused && browserRecorder?.state === 'paused') browserRecorder.resume();
          void refreshStudioPublisherHeartbeat();
        });

        try {
          await room.connect(livekitUrl, publisherToken);
        } catch (error) {
          const quota = Number(error?.status) === 429 ||
            /resource.exhausted|quota|capacity|limit exceeded|too many/i.test(error?.message || '');
          throw new Error(quota
            ? 'LiveKit đang giới hạn phòng phát. Kiểm tra Usage và Quotas của dự án, rồi thử lại.'
            : 'Không kết nối được phòng phát. Kiểm tra mạng và trạng thái LiveKit, rồi thử lại.');
        }
        updateConnectionState('connected', 'Đã kết nối phòng phát');

        // 3. PUBLISH TRACKS TỪ STUDIO MEDIA
        if (studioMedia) {
          if (!studioMedia.videoOutput || studioMedia.videoOutput.readyState !== 'live') {
            throw new Error('Camera chưa có luồng hình ảnh thật.');
          }
          console.info('[SkinSyntax Live] studio_publish_check', {video: studioMedia.videoOutput.readyState, audioFallback: Boolean(studioMedia.source?.audio_fallback), audioTracks: studioMedia.audioOutput?.readyState === 'live' ? 1 : 0});
          if (studioMedia.videoOutput) {
            const videoSource = activeStudioSource === 'screen' ? LivekitClient.Track.Source.ScreenShare : LivekitClient.Track.Source.Camera;
            const videoPublication = await room.localParticipant.publishTrack(studioMedia.videoOutput, { name: activeStudioSource === 'screen' ? 'screen-share' : 'camera', source: videoSource });
            if (!videoPublication?.trackSid) throw new Error('Hệ thống chưa xác nhận hình ảnh đã được gửi.');
          }
          const sourceHasRealAudio = studioMedia.source?.kind === 'file'
            || (!studioMedia.source?.audio_fallback && Number(studioMedia.source?.audio_track_count || 0) > 0);
          if (studioMedia.audioOutput && sourceHasRealAudio) {
            const audioSource = activeStudioSource === 'screen'
              ? (LivekitClient.Track.Source.ScreenShareAudio || LivekitClient.Track.Source.Microphone)
              : LivekitClient.Track.Source.Microphone;
            const audioPublication = await room.localParticipant.publishTrack(studioMedia.audioOutput, { name: activeStudioSource === 'screen' ? 'screen-audio' : 'microphone', source: audioSource });
            if (!audioPublication?.trackSid) throw new Error('Hệ thống chưa xác nhận âm thanh đã được gửi.');
          } else {
            console.info('[SkinSyntax Live] studio_audio_not_published', {source: activeStudioSource || 'none', reason: 'no_real_audio_track'});
          }
        }

        // 4. GỌI BACKEND CẬP NHẬT TRẠNG THÁI 'live' (ĐỒNG THỜI KÍCH HOẠT LIVEKIT EGRESS GHI HÌNH)
        const stream = await writeStudioStreamState('live');

        // 5. CẬP NHẬT GIAO DIỆN PHÁT THẬT
        isStreaming = true;
        isPaused = false;
        document.getElementById('btnPauseLive').onclick = pauseStreaming;
        document.getElementById('btnPauseLive').textContent = 'Tạm dừng';
        document.getElementById('studioLiveTag').style.display = 'inline-block';
        document.getElementById('studioPreviewTag').style.display = 'none';
        btnGo.style.display = 'none';
        document.getElementById('btnPauseLive').style.display = 'inline-block';
        document.getElementById('btnEndLive').style.display = 'inline-block';
        const chatStatus = document.getElementById('chatLiveStatus');
        chatStatus.className = 'badge bg-success';
        chatStatus.textContent = 'Đang nhận tin';
        document.getElementById('txtRecording').textContent = studioMedia?.source?.audio_fallback ? 'Đang phát hình · Chưa có âm thanh thật' : 'Đang phát · Đang chờ bản ghi';
        if (stream.recording_mode === 'browser') {
          try {
            startBrowserRecording();
            if (browserRecorder?.state === 'paused') browserRecorder.resume();
            document.getElementById('txtRecording').textContent = 'Đang ghi dự phòng trên trình duyệt';
          } catch (error) {
            showStudioAlert('Không bắt đầu được ghi MP4 dự phòng. Phiên vẫn đang phát.');
          }
        } else if (stream.recording_notice) {
          showStudioAlert(stream.recording_notice);
        }

        startStreamTimer();
      } catch (err) {
        console.error('[SkinSyntax Live] studio_start_failed', {name: err.name});
        try { await room?.disconnect(); } catch (cleanupError) {}
        room = null;
        publisherToken = '';
        isStreaming = false;
        showStudioAlert('Lỗi bắt đầu phát: ' + err.message);
        btnGo.disabled = false;
        btnGo.innerHTML = '<i class="bi bi-broadcast me-1.5"></i>Bắt đầu phát trực tiếp';
        updateConnectionState('error', 'Lỗi kết nối');
      }
    }

    async function pauseStreaming() {
      if (!isStreaming || streamActionPending) return;
      streamActionPending = true;
      try {
        await writeStudioStreamState('interrupted');
        isPaused = true;
        if (browserRecorder?.state === 'recording') browserRecorder.pause();
        document.getElementById('txtConnection').textContent = 'Đang tạm dừng';
        document.getElementById('btnPauseLive').textContent = 'Tiếp tục phát';
        document.getElementById('btnPauseLive').onclick = resumeStreaming;
      } catch (error) {
        showStudioAlert(error.message);
      } finally {
        streamActionPending = false;
      }
    }

    async function resumeStreaming() {
      if (!isStreaming || streamActionPending) return;
      streamActionPending = true;
      try {
        await writeStudioStreamState('live');
        isPaused = false;
        if (browserRecorder?.state === 'paused') browserRecorder.resume();
        document.getElementById('txtConnection').textContent = 'Đang phát sóng';
        document.getElementById('btnPauseLive').innerHTML = '<i class="bi bi-pause-fill me-1"></i>Tạm dừng';
        document.getElementById('btnPauseLive').onclick = pauseStreaming;
      } catch (error) {
        showStudioAlert(error.message);
      } finally {
        streamActionPending = false;
      }
    }

    async function endStreaming() {
      if (streamActionPending) return;
      if (!studioEnded && !confirm('Bạn có chắc chắn muốn kết thúc phiên phát trực tiếp này?')) return;
      streamActionPending = true;
      const btnEnd = document.getElementById('btnEndLive');
      btnEnd.disabled = true;
      btnEnd.textContent = 'Đang đóng...';

      try {
        // DỪNG RECORDING & CẬP NHẬT TRẠNG THÁI 'ended'
        if (!studioEnded) {
          await writeStudioStreamState('ended');
          studioEnded = true;
          isStreaming = false;
          if (browserRecorder?.state !== 'inactive') browserRecorder?.stop();
          if (room) await room.disconnect();
          clearInterval(streamTimer);
        }
        if (browserRecorder) {
          btnEnd.textContent = 'Đang tải bản ghi lên R2…';
          await sendBrowserRecording();
        } else {
          await waitForRecordingCompletion();
        }
        alert('Phiên phát trực tiếp đã kết thúc thành công!');
        window.location.href = BASE_URL + '/index.php?r=admin_lives';
      } catch (error) {
        btnEnd.disabled = false;
        btnEnd.textContent = studioEnded ? 'Thử lưu bản ghi lại' : 'Kết thúc phát';
        showStudioAlert(error.message);
      } finally {
        streamActionPending = false;
      }
    }

    async function waitForRecordingCompletion() {
      const label = document.getElementById('txtRecording');
      for (let attempt = 0; attempt < 15; attempt++) {
        try {
          const response = await fetch(BASE_URL + '/index.php?r=api_live_recording_status&id=' + encodeURIComponent(LIVE_ID), {cache: 'no-store'});
          const data = await response.json();
          if (data.recording_available) {
            if (label) label.textContent = 'Bản ghi đã sẵn sàng';
            return data;
          }
          if (label) label.textContent = data.recording_status === 'recording_failed' ? 'Không tạo được bản ghi' : 'Đang hoàn tất bản ghi…';
        } catch (e) {}
        await new Promise(resolve => setTimeout(resolve, 2000));
      }
      if (label) label.textContent = 'Bản ghi chưa xác minh được';
      return null;
    }

    function updateConnectionState(status, text) {
      const badge = document.getElementById('badgeConnection');
      const txt = document.getElementById('txtConnection');
      txt.textContent = text;
      if (status === 'connected') {
        badge.className = 'badge bg-success rounded-pill px-3 py-1.5 fw-bold';
      } else if (status === 'error' || status === 'disconnected') {
        badge.className = 'badge bg-danger rounded-pill px-3 py-1.5 fw-bold';
      } else {
        badge.className = 'badge bg-secondary rounded-pill px-3 py-1.5 fw-bold';
      }
    }

    function startStreamTimer() {
      streamSeconds = 0;
      if (streamTimer) clearInterval(streamTimer);
      streamTimer = setInterval(() => {
        streamSeconds++;
        const h = String(Math.floor(streamSeconds / 3600)).padStart(2, '0');
        const m = String(Math.floor((streamSeconds % 3600) / 60)).padStart(2, '0');
        const s = String(streamSeconds % 60).padStart(2, '0');
        document.getElementById('txtTimer').textContent = `${h}:${m}:${s}`;
      }, 1000);
    }

    // ==================== REALTIME CHAT (YOUTUBE LIVE STYLE) ====================
    async function loadChatHistory(reset = false) {
      try {
        const after = !reset && lastChatTimestamp ? Math.max(0, lastChatTimestamp - 1) : 0;
        const data = await fetchStudioJson(BASE_URL + '/index.php?r=api_live_chat_history&room_id=' + encodeURIComponent(LIVE_ID) + (after ? '&after=' + encodeURIComponent(after) : ''), {cache: 'no-store'});
        const messages = Array.isArray(data.chats) ? data.chats : (Array.isArray(data.data) ? data.data : []);
        if (data.ok) {
          if (Number.isFinite(Number(data.server_time_ms)) && Number(data.server_time_ms) > 0) {
            synaServerOffsetMs = Number(data.server_time_ms) - Date.now();
          }
          if (reset) {
            synaPending.clear();
            chatMessages.length = 0;
            lastChatTimestamp = 0;
            document.getElementById('studioChatBody').querySelectorAll('.chat-msg-row').forEach(row => row.remove());
            document.getElementById('chatCountBadge').textContent = '0';
            document.getElementById('metricChatMessages').textContent = '0';
          }
          messages.forEach(c => appendChatMessage(c));
          trackSynaPending(messages);
          if (reset || !studioPinnedMessageId) {
            const pinned = messages.filter(message => message.is_pinned).pop();
            studioPinnedMessageId = pinned?.id || '';
            document.getElementById('studioPinnedCommentText').textContent = pinned?.message || '';
            document.getElementById('studioPinnedCommentBanner').style.display = pinned ? 'flex' : 'none';
          }
          void rescueSynaQuestion();
        }
      } catch (error) {
        console.warn('[SkinSyntax Live] chat_history_failed', {name: error?.name || 'Error'});
      }
    }

    function trackSynaPending(messages) {
      const now = Date.now() + synaServerOffsetMs;
      messages.forEach(message => {
        if (!message || !message.id) return;
        if (message.is_ai && message.reply_to) {
          synaPending.delete(message.reply_to);
          return;
        }
        const state = message.ai_state || '';
        const ts = Number(message.ts) || 0;
        if (state === 'pending' && !message.answered && ts > 0 && now - ts <= 120000) {
          if (!synaPending.has(message.id)) synaPending.set(message.id, ts);
        } else if (state !== 'pending') {
          synaPending.delete(message.id);
        }
      });
    }

    async function rescueSynaQuestion() {
      if (synaRescueInFlight) return;
      const now = Date.now() + synaServerOffsetMs;
      let candidate = null;
      for (const [id, ts] of [...synaPending]) {
        if (now - ts > 120000) {
          synaPending.delete(id);
          synaRescueTried.delete(id);
          continue;
        }
        if (now - ts < 6000 || synaRescueTried.has(id)) continue;
        if (!candidate || ts < candidate.ts) candidate = {id, ts};
      }
      if (!candidate) return;
      synaRescueInFlight = true;
      synaRescueTried.add(candidate.id);
      try {
        const reply = await fetchStudioJson(BASE_URL + '/index.php?r=api_live_syna', {
          method: 'POST',
          body: new URLSearchParams({ csrf: CSRF_TOKEN, room_id: LIVE_ID, message_id: candidate.id, rescue: '1' }),
        });
        if (reply.ok) {
          synaPending.delete(candidate.id);
          if (reply.syna_chat) {
            appendChatMessage(reply.syna_chat);
            broadcastDataChannel({ type: 'chat_message' });
          }
          void loadChatHistory();
        }
      } catch (error) {
        console.warn('[SkinSyntax Live] syna_rescue_failed', {name: error?.name || 'Error'});
      } finally {
        synaRescueInFlight = false;
      }
    }

    let studioReplyId = '';
    function setStudioChatReply(message) {
      studioReplyId = message?.id || '';
      const bar = document.getElementById('studioChatReply');
      bar.hidden = !studioReplyId;
      bar.querySelector('span').textContent = message ? 'Trả lời @' + (message.sender_name || 'Khách') + ' · ' + (message.message || '').slice(0, 85) : '';
      if (message) document.getElementById('studioChatInput').focus();
    }

    function appendChatMessage(c) {
      if (!c || !c.id || chatMessages.some(m => m.id === c.id)) return;
      chatMessages.push(c);
      lastChatTimestamp = Math.max(lastChatTimestamp, Number(c.ts || 0));

      const body = document.getElementById('studioChatBody');
      body.querySelector('[data-chat-empty]')?.remove();
      const isSyna = Boolean(c.is_ai || c.sender_type === 'ai' || (c.message && c.message.toLowerCase().includes('@syna')));

      const row = document.createElement('div');
      row.className = 'chat-msg-row';
      row.dataset.msgId = c.id;
      row.dataset.isSyna = isSyna ? '1' : '0';

      let roleBadge = '<span class="chat-badge chat-badge-guest">Khách</span>';
      if (c.sender_type === 'admin') roleBadge = '<span class="chat-badge chat-badge-admin">Admin</span>';
      else if (c.sender_type === 'streamer') roleBadge = '<span class="chat-badge chat-badge-streamer">Host</span>';
      else if (c.sender_type === 'employee') roleBadge = '<span class="chat-badge chat-badge-streamer">Nhân viên</span>';
      else if (c.sender_type === 'customer') roleBadge = '<span class="chat-badge chat-badge-guest">Khách hàng</span>';
      else if (c.sender_type === 'ai' || c.is_ai) roleBadge = '<span class="chat-badge chat-badge-ai">SYNA</span>';

      const createdAt = c.created_at ? new Date(c.created_at) : null;
      const displayTime = createdAt && !Number.isNaN(createdAt.getTime())
        ? createdAt.toLocaleTimeString('vi-VN', {hour: '2-digit', minute: '2-digit'})
        : '';

      const parent = c.reply_to ? chatMessages.find(message => message.id === c.reply_to) : null;
      const target = c.reply_to_sender_name || parent?.sender_name;
      row.innerHTML = `
        <div data-chat-avatar style="flex-shrink:0;">
          <div class="chat-avatar d-flex align-items-center justify-content-center text-white fw-bold" style="font-size:0.75rem;background:#2d6a4f;">
            ${escapeHtml((c.sender_name || 'K').charAt(0).toUpperCase())}
          </div>
        </div>
        <div style="flex:1;min-width:0;">
          <div class="d-flex align-items-center gap-1.5 flex-wrap">
            <strong class="text-light" style="font-size:0.82rem;">${escapeHtml(c.sender_name || 'Khách')}</strong>
            ${roleBadge}
            <small class="text-muted extra-small ms-auto">${displayTime}</small>
          </div>
          ${c.reply_to ? `<div class="small text-success border-start border-2 ps-2 mt-1">${target ? `Trả lời @${escapeHtml(target)}` : 'Trả lời một bình luận'}${parent ? ` · ${escapeHtml((parent.message || '').slice(0, 85))}` : ''}</div>` : ''}
          <div class="text-light-50 mt-0.5" style="font-size:0.85rem;white-space:pre-line;word-break:break-word;">
            ${escapeHtml(c.message || '')}
          </div>
        </div>
        <div class="chat-msg-actions">
          <button type="button" data-chat-reply class="btn btn-sm btn-link text-success p-0" aria-label="Trả lời bình luận"><i class="bi bi-reply"></i></button>
          <button type="button" data-chat-pin class="btn btn-sm btn-link text-warning p-0" aria-label="Ghim bình luận"><i class="bi bi-pin-angle"></i></button>
          <button type="button" data-chat-delete class="btn btn-sm btn-link text-danger p-0" aria-label="Ẩn bình luận"><i class="bi bi-trash"></i></button>
        </div>
      `;
      if (c.sender_avatar) {
        const image = document.createElement('img');
        image.className = 'chat-avatar';
        image.alt = '';
        image.src = c.sender_avatar;
        image.addEventListener('error', () => {
          image.remove();
          const fallback = row.querySelector('[data-chat-avatar] > div');
          if (fallback) fallback.hidden = false;
        }, {once: true});
        row.querySelector('[data-chat-avatar]').prepend(image);
        row.querySelector('[data-chat-avatar] > div').hidden = true;
      }
      row.querySelector('[data-chat-reply]')?.addEventListener('click', () => setStudioChatReply(c));
      row.querySelector('[data-chat-pin]')?.addEventListener('click', () => pinComment(c));
      row.querySelector('[data-chat-delete]')?.addEventListener('click', () => deleteComment(c.id));

      if (activeChatFilter === 'syna' && !isSyna) {
        row.style.display = 'none';
      }

      body.appendChild(row);
      body.scrollTop = body.scrollHeight;

      document.getElementById('chatCountBadge').textContent = chatMessages.length;
      const metric = document.getElementById('metricChatMessages');
      if (metric) metric.textContent = chatMessages.length.toLocaleString('vi-VN');
    }

    async function sendStudioChat(e) {
      e.preventDefault();
      const input = document.getElementById('studioChatInput');
      const text = input.value.trim();
      if (!text) return;

      const replyId = studioReplyId;
      input.value = '';
      try {
        const clientMessageId = window.crypto?.randomUUID?.() || ('studio-' + Date.now() + '-' + Math.random().toString(36).slice(2));
        const data = await fetchStudioJson(BASE_URL + '/index.php?r=api_live_chat', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({
            csrf: CSRF_TOKEN,
            room_id: LIVE_ID,
            message: text,
            client_message_id: clientMessageId,
            reply_to: replyId,
          })
        });
        if (data.ok && data.chat) {
          if (studioReplyId === replyId) setStudioChatReply(null);
          appendChatMessage(data.chat);
          broadcastDataChannel({ type: 'chat_message' });
          if (data.syna_chat) {
            appendChatMessage(data.syna_chat);
          } else if (data.ai_status === 'pending') {
            const reply = await fetchStudioJson(BASE_URL + '/index.php?r=api_live_syna', {
              method: 'POST',
              body: new URLSearchParams({ csrf: CSRF_TOKEN, room_id: LIVE_ID, message_id: data.id }),
            });
            if (reply.ok && reply.syna_chat) {
              appendChatMessage(reply.syna_chat);
              broadcastDataChannel({ type: 'chat_message' });
            }
          }
        } else {
          input.value = text;
          showStudioAlert(data.message || 'Không gửi được tin nhắn.');
        }
      } catch (err) {
        if (!input.value) input.value = text;
        console.warn('sendStudioChat error:', err);
      }
    }

    function filterChat(filter) {
      activeChatFilter = filter;
      document.getElementById('btnFilterAllChat').classList.toggle('active', filter === 'all');
      document.getElementById('btnFilterSynaChat').classList.toggle('active', filter === 'syna');

      document.querySelectorAll('.chat-msg-row').forEach(row => {
        if (filter === 'all') {
          row.style.display = 'flex';
        } else {
          row.style.display = (row.dataset.isSyna === '1') ? 'flex' : 'none';
        }
      });
    }

    let studioPinnedMessageId = '';

    async function saveChatAction(action, id) {
      const result = await fetchStudioJson(BASE_URL + '/index.php?r=api_live_manage', {
        method: 'POST',
        body: new URLSearchParams({ csrf: CSRF_TOKEN, action, message_id: id, room_id: LIVE_ID }),
      });
      if (!result.ok) showStudioAlert('Chưa cập nhật được bình luận. Hãy thử lại.');
      return result.ok;
    }

    async function pinComment(message) {
      if (!await saveChatAction('pin', message.id)) return;
      studioPinnedMessageId = message.id;
      const banner = document.getElementById('studioPinnedCommentBanner');
      const txtEl = document.getElementById('studioPinnedCommentText');
      txtEl.textContent = message.message;
      banner.style.display = 'flex';
      broadcastDataChannel({ type: 'chat_moderated' });
    }

    async function unpinComment() {
      if (!studioPinnedMessageId || !await saveChatAction('unpin', studioPinnedMessageId)) return;
      studioPinnedMessageId = '';
      document.getElementById('studioPinnedCommentBanner').style.display = 'none';
      broadcastDataChannel({ type: 'chat_moderated' });
    }

    async function deleteComment(msgId) {
      try {
        if (!await saveChatAction('hide', msgId)) return;
        const el = document.querySelector(`[data-msg-id="${msgId}"]`);
        if (el) el.remove();
        broadcastDataChannel({ type: 'chat_moderated' });
      } catch (e) {}
    }

    function insertEmoji(emoji) {
      const input = document.getElementById('studioChatInput');
      input.value += emoji;
      input.focus();
    }

    // ==================== MULTI-PRODUCT & PINNING ====================
    const formatVnd = value => new Intl.NumberFormat('vi-VN').format(Number(value || 0)) + ' đ';

    function bindCatalogSearch() {
      const input = document.getElementById('catalogSearchInput');
      const results = document.getElementById('catalogSearchResults');
      input.addEventListener('input', () => {
        window.clearTimeout(catalogSearchTimer);
        catalogSearchTimer = window.setTimeout(() => searchCatalogProducts(input.value), 280);
      });
      input.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown' && !results.hidden) {
          event.preventDefault();
          results.querySelector('button')?.focus();
        }
        if (event.key === 'Escape') hideCatalogResults();
      });
      document.addEventListener('click', event => {
        if (!event.target.closest('.catalog-combobox')) hideCatalogResults();
      });
    }

    function hideCatalogResults() {
      const input = document.getElementById('catalogSearchInput');
      const results = document.getElementById('catalogSearchResults');
      results.hidden = true;
      input.setAttribute('aria-expanded', 'false');
    }

    async function searchCatalogProducts(rawQuery) {
      const query = rawQuery.trim();
      const input = document.getElementById('catalogSearchInput');
      const results = document.getElementById('catalogSearchResults');
      catalogSearchController?.abort();
      if (query.length < 2) {
        results.innerHTML = '<div class="p-3 text-muted small">Nhập ít nhất 2 ký tự để tìm trong catalog.</div>';
        results.hidden = query.length === 0;
        input.setAttribute('aria-expanded', results.hidden ? 'false' : 'true');
        return;
      }
      catalogSearchController = new AbortController();
      results.hidden = false;
      results.innerHTML = '<div class="p-3 text-muted small">Đang tìm sản phẩm…</div>';
      input.setAttribute('aria-expanded', 'true');
      try {
        const data = await fetchStudioJson(BASE_URL + '/index.php?r=api_search_catalog_products&live_id=' + encodeURIComponent(LIVE_ID) + '&q=' + encodeURIComponent(query), {cache: 'no-store', signal: catalogSearchController.signal});
        if (!data.ok) throw new Error(data.message || 'Không tải được kết quả. Hãy thử lại.');
        const products = Array.isArray(data.products) ? data.products : [];
        if (!products.length) {
          results.innerHTML = '<div class="p-3 text-muted small">Không tìm thấy sản phẩm phù hợp.</div>';
          return;
        }
        results.replaceChildren(...products.map(product => {
          const productId = String(product.id || product.ma_san_pham || '');
          const saved = selectedCatalogProducts.get(productId) || {};
          const row = document.createElement('div');
          row.className = 'catalog-result';
          row.dataset.productId = productId;
          const image = document.createElement('img');
          image.src = product.img || product.hinh_anh || '';
          image.alt = '';
          const copy = document.createElement('span');
          const name = document.createElement('span');
          name.className = 'catalog-result__name';
          name.textContent = product.name || product.ten_san_pham || ('Sản phẩm ' + product.id);
          const meta = document.createElement('span');
          meta.className = 'catalog-result__meta';
          meta.textContent = `${product.thuong_hieu || 'Chưa có thương hiệu'} · Mã ${product.id} · Tồn ${product.stock_known ? Number(product.stock).toLocaleString('vi-VN') : 'chưa rõ'}`;
          copy.className = 'catalog-result__copy';
          copy.append(name, meta);
          const price = document.createElement('strong');
          price.textContent = product.stock_known && Number(product.stock) < 1 ? 'Tạm hết hàng' : (product.formatted_price || formatVnd(product.price));
          const checkbox = document.createElement('input');
          checkbox.type = 'checkbox';
          checkbox.className = 'catalog-product-check';
          checkbox.checked = selectedCatalogProducts.has(productId);
          checkbox.disabled = product.stock_known && Number(product.stock) < 1;
          checkbox.setAttribute('aria-label', 'Chọn ' + (product.name || product.ten_san_pham || ('sản phẩm ' + productId)));
          const top = document.createElement('div');
          top.className = 'catalog-result__top';
          top.append(checkbox, image, copy, price);
          const fields = document.createElement('div');
          fields.className = 'catalog-result__fields';
          const stockMax = product.stock_known && Number(product.stock) > 0 ? String(Number(product.stock)) : '';
          const livePrice = makeCatalogField('Giá Live (đ)', 'number', saved.price ?? (Number(product.price || product.gia_ban || 0) || ''), {min: '1', step: '1', required: true});
          const quantity = makeCatalogField('Số lượng', 'number', saved.qty ?? '1', {min: '1', max: stockMax, required: true});
          const duration = document.createElement('label');
          duration.append(document.createTextNode('Thời gian mở bán'));
          const durationSelect = document.createElement('select');
          durationSelect.className = 'form-select form-select-sm catalog-deal-duration';
          [['15','15 phút'],['30','30 phút'],['60','60 phút'],['0','Đến khi kết thúc live']].forEach(([value,label]) => {
            const option = document.createElement('option'); option.value = value; option.textContent = label;
            if (String(saved.duration ?? '30') === value) option.selected = true;
            durationSelect.append(option);
          });
          duration.append(durationSelect);
          fields.append(livePrice, quantity, duration);
          const updateSelection = () => {
            if (checkbox.checked) selectedCatalogProducts.set(productId, {product, price: livePrice.querySelector('input').value, qty: quantity.querySelector('input').value, duration: durationSelect.value});
            else selectedCatalogProducts.delete(productId);
            updateCatalogBatchBar();
          };
          checkbox.addEventListener('change', updateSelection);
          [livePrice.querySelector('input'), quantity.querySelector('input'), durationSelect].forEach(control => control.addEventListener('input', updateSelection));
          row.append(top, fields);
          return row;
        }));
        const batch = document.createElement('div');
        batch.className = 'catalog-batch-bar';
        batch.innerHTML = '<span data-catalog-selected-count>Chọn sản phẩm cần thêm</span><button type="button" class="btn btn-success btn-sm fw-bold" data-add-catalog-batch disabled>Thêm sản phẩm đã chọn</button>';
        batch.querySelector('[data-add-catalog-batch]').addEventListener('click', addSelectedCatalogDeals);
        results.append(batch);
        updateCatalogBatchBar();
      } catch (error) {
        if (error.name === 'AbortError') return;
        const message = document.createElement('div');
        message.className = 'p-3 text-danger small';
        message.setAttribute('role', 'status');
        message.textContent = error.message || 'Không tải được kết quả. Hãy thử lại.';
        results.replaceChildren(message);
      }
    }

    function makeCatalogField(title, type, value, attributes = {}) {
      const label = document.createElement('label');
      label.append(document.createTextNode(title));
      const input = document.createElement('input');
      input.type = type; input.className = 'form-control form-control-sm'; input.value = value;
      Object.entries(attributes).forEach(([key, val]) => { if (val !== '') input.setAttribute(key, val); });
      label.append(input);
      return label;
    }

    function updateCatalogBatchBar() {
      const count = selectedCatalogProducts.size;
      const label = document.querySelector('[data-catalog-selected-count]');
      const button = document.querySelector('[data-add-catalog-batch]');
      if (label) label.textContent = count ? `Đã chọn ${count} sản phẩm` : 'Chọn sản phẩm cần thêm';
      if (button) { button.disabled = count === 0; button.textContent = count ? `Thêm ${count} sản phẩm vào phiên` : 'Thêm sản phẩm đã chọn'; }
    }

    async function addSelectedCatalogDeals() {
      const button = document.querySelector('[data-add-catalog-batch]');
      if (!button || !selectedCatalogProducts.size) return;
      const entries = Array.from(selectedCatalogProducts.entries());
      button.disabled = true;
      let added = 0;
      const failures = [];
      for (const [productId, item] of entries) {
        const price = Number(item.price);
        const quantity = Number(item.qty);
        const maxStock = item.product.stock_known ? Number(item.product.stock) : null;
        if (!Number.isFinite(price) || price <= 0 || !Number.isInteger(quantity) || quantity < 1 || (maxStock !== null && quantity > maxStock)) {
          const overStock = Number.isInteger(quantity) && quantity >= 1 && maxStock !== null && quantity > maxStock;
          failures.push(overStock
            ? 'Sản phẩm không còn bán hoặc số lượng Live vượt tồn kho hiện tại.'
            : `${item.product.name || 'Mã ' + productId}: kiểm tra lại giá ưu đãi và số lượng (tồn hiện tại ${maxStock === null ? 'chưa rõ' : maxStock}).`);
          continue;
        }
        const params = new URLSearchParams({
          ajax: '1', csrf: CSRF_TOKEN, live_id: LIVE_ID, product_id: productId,
          gia_uu_dai_live: String(price), so_luong_kho_deal: String(quantity), duration_minutes: String(item.duration)
        });
        try {
          const data = await fetchStudioJson(BASE_URL + '/index.php?r=admin_live_add_deal', {
            method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'}, body: params
          });
          if (!data.ok) throw new Error(data.message || 'Không thể thêm sản phẩm');
          selectedCatalogProducts.delete(productId);
          added++;
        } catch (error) {
          failures.push(`${item.product.name || 'Mã ' + productId}: ${error.message}`);
        }
      }
      await refreshStudioProducts();
      if (added) broadcastDataChannel({type: 'products_changed'});
      updateCatalogBatchBar();
      if (failures.length) showStudioAlert((added ? `${added} sản phẩm đã thêm. ` : '') + failures.join(' · '));
      else if (added) showStudioNotice(added === 1 ? 'Đã thêm sản phẩm vào phiên. Nguồn video hiện tại được giữ nguyên.' : `Đã thêm ${added} sản phẩm vào phiên. Nguồn video hiện tại được giữ nguyên.`);
      button.disabled = selectedCatalogProducts.size === 0;
    }

    function selectCatalogProduct(product) {
      selectedCatalogProduct = product;
      document.getElementById('dealProductId').value = product.id || product.ma_san_pham || '';
      document.getElementById('selectedProductImage').src = product.img || product.hinh_anh || '';
      document.getElementById('selectedProductImage').alt = product.name || product.ten_san_pham || '';
      document.getElementById('selectedProductName').textContent = product.name || product.ten_san_pham || '';
      document.getElementById('selectedProductMeta').textContent = `${product.thuong_hieu || 'Chưa có thương hiệu'} · Mã ${product.id} · Tồn ${product.stock_known ? Number(product.stock).toLocaleString('vi-VN') : 'chưa rõ'}`;
      document.getElementById('dealOriginalPrice').value = formatVnd(product.price || product.gia_ban);
      const price = document.getElementById('dealPriceInput');
      const stock = document.getElementById('dealStockInput');
      price.disabled = false;
      price.value = Number(product.price || product.gia_ban || 0) || '';
      stock.disabled = false;
      stock.value = '';
      if (product.stock_known) stock.max = String(Math.max(0, Number(product.stock)));
      else stock.removeAttribute('max');
      document.getElementById('btnAddDeal').disabled = false;
      document.getElementById('selectedProductCard').hidden = false;
      document.getElementById('catalogSearchInput').value = product.name || product.ten_san_pham || '';
      hideCatalogResults();
      price.focus();
    }

    function clearSelectedProduct() {
      selectedCatalogProduct = null;
      document.getElementById('formAddDeal').reset();
      document.getElementById('dealProductId').value = '';
      document.getElementById('selectedProductCard').hidden = true;
      document.getElementById('dealOriginalPrice').value = 'Chọn sản phẩm trước';
      document.getElementById('dealPriceInput').disabled = true;
      document.getElementById('dealStockInput').disabled = true;
      document.getElementById('btnAddDeal').disabled = true;
      document.getElementById('catalogSearchInput').focus();
    }

    function getPinDuration() {
      return document.getElementById('pinDurationSelect')?.value || '10';
    }

    function updatePinCountdown() {
      const badge = document.getElementById('pinCountdown');
      const rowCountdown = document.querySelector('[data-pin-row-countdown]');
      if (!currentPinnedProductId) {
        badge.hidden = true;
        return;
      }
      if (!pinEndsAt) {
        badge.hidden = false;
        badge.textContent = pinWaiting ? 'Bắt đầu khi lên sóng' : 'Không giới hạn';
        if (rowCountdown) rowCountdown.textContent = badge.textContent;
        return;
      }
      const serverNow = Math.floor((Date.now() + pinServerOffsetMs) / 1000);
      const remaining = Math.max(0, pinEndsAt - serverNow);
      const minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
      const seconds = String(remaining % 60).padStart(2, '0');
      badge.hidden = false;
      badge.textContent = remaining > 0 ? `${minutes}:${seconds}` : 'Đã hết thời gian';
      if (rowCountdown) rowCountdown.textContent = badge.textContent;
    }

    async function refreshStudioProducts() {
      try {
        const payload = await fetchStudioJson(BASE_URL + '/index.php?r=api_live_products&id=' + encodeURIComponent(LIVE_ID), {cache: 'no-store'});
        if (!payload.ok || !payload.data) return;
        const data = payload.data;
        pinServerOffsetMs = Number(data.server_time || 0) * 1000 - Date.now();
        pinEndsAt = Number(data.pin_ends_at || 0);
        pinWaiting = Boolean(data.pin_waiting_for_live);
        currentPinnedProductId = data.pinned_product_id || data.expired_pinned_product_id || '';
        document.getElementById('btnUnpinProduct').hidden = !currentPinnedProductId;
        const pinnedName = data.pinned_product?.ten_san_pham || (data.expired_pinned_product_id ? 'Đã hết thời gian ghim' : 'Chưa có sản phẩm ghim');
        document.getElementById('currentPinnedTxt').textContent = pinnedName;
        document.getElementById('currentPinnedTxt').className = 'badge rounded-pill px-3 py-1 ' + (data.pin_active ? 'bg-success' : 'bg-secondary');
        renderStudioDeals(data.deals || [], data.pinned_product_id || '');
        updatePinCountdown();
      } catch (error) {
        console.warn('[SkinSyntax Live] product_refresh_failed', {name: error?.name || 'Error'});
      }
    }

    function renderStudioDeals(deals, pinnedId) {
      const tbody = document.getElementById('studioDealsTableBody');
      if (!deals.length) {
        tbody.innerHTML = '<tr id="dealsEmptyRow"><td colspan="6" class="text-center text-muted p-4">Chưa có sản phẩm trong phiên. Hãy tìm và thêm sản phẩm ở phía trên.</td></tr>';
        return;
      }
      tbody.innerHTML = deals.map(deal => {
        const isPinned = String(deal.product_id) === String(pinnedId);
        const stockText = deal.stock === null || typeof deal.stock === 'undefined' ? 'Chưa rõ' : Number(deal.stock).toLocaleString('vi-VN');
        return `<tr id="dealRow_${escapeHtml(deal.id)}">
          <td><div class="deal-product-cell"><img class="deal-product-image" src="${escapeHtml(deal.image || '')}" alt=""><div><strong class="d-block">${escapeHtml(deal.name || deal.product_id)}</strong><small class="text-muted">${escapeHtml(deal.brand || '')} · Mã ${escapeHtml(deal.product_id)}</small>${isPinned ? '<span class="badge bg-danger rounded-pill mt-1">Đang ghim</span>' : ''}</div></div></td>
          <td>${formatVnd(deal.original_price)}</td>
          <td class="text-success fw-bold">${formatVnd(deal.price)}</td>
          <td><span class="badge bg-light border text-dark">${Number(deal.limit || 0).toLocaleString('vi-VN')} SP</span><small class="d-block text-muted mt-1">Tồn: ${stockText}</small></td>
          <td class="text-muted">${isPinned ? '<span data-pin-row-countdown>Đang tính…</span>' : 'Trong danh sách'}</td>
          <td class="text-end"><button type="button" class="btn btn-sm btn-success fw-bold me-1" data-pin-product><i class="bi bi-pin-angle-fill me-1"></i>Ghim</button><button type="button" class="btn btn-sm btn-outline-danger" data-delete-deal aria-label="Gỡ sản phẩm khỏi phiên"><i class="bi bi-trash"></i></button></td>
        </tr>`;
      }).join('');
      deals.forEach(deal => {
        const row = document.getElementById('dealRow_' + deal.id);
        row?.querySelector('[data-pin-product]')?.addEventListener('click', () => pinProduct(deal.product_id, deal.price, deal.limit, deal.name));
        row?.querySelector('[data-delete-deal]')?.addEventListener('click', () => deleteDeal(deal.id));
      });
    }

    async function pinProduct(productId, price, stock, productName = '') {
      try {
        const data = await fetchStudioJson(BASE_URL + '/index.php?r=admin_live_pin_product', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({
            csrf: CSRF_TOKEN,
            live_id: LIVE_ID,
            product_id: productId,
            gia_uu_dai_live: price,
            so_luong_kho_deal: stock,
            duration_minutes: getPinDuration(),
            ajax: '1'
          })
        });
        if (data.ok) {
          currentPinnedProductId = productId;
          pinEndsAt = Number(data.pin_ends_at || 0);
          pinWaiting = Boolean(data.pin_waiting_for_live);
          document.getElementById('currentPinnedTxt').textContent = productName || ('Sản phẩm ' + productId);
          broadcastDataChannel({ type: 'pin_product', product_id: productId, price: price, pin_ends_at: pinEndsAt });
          await refreshStudioProducts();
          showStudioNotice(data.message || 'Đã ghim sản phẩm.');
        } else {
          showStudioAlert(data.message || 'Không thể ghim sản phẩm.');
        }
      } catch (e) {
        showStudioAlert(e.message || 'Không thể ghim sản phẩm.');
      }
    }

    async function unpinProduct() {
      if (!currentPinnedProductId) return;
      try {
        const data = await fetchStudioJson(BASE_URL + '/index.php?r=api_live_manage', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({csrf: CSRF_TOKEN, room_id: LIVE_ID, action: 'product_unpin'})
        });
        if (!data.ok) throw new Error(data.message || 'Không thể bỏ ghim sản phẩm.');
        currentPinnedProductId = '';
        pinEndsAt = 0;
        await refreshStudioProducts();
        broadcastDataChannel({type: 'products_changed'});
        showStudioNotice('Đã bỏ ghim. Sản phẩm vẫn được giữ trong danh sách của phiên.');
      } catch (error) {
        showStudioAlert(error.message || 'Không thể bỏ ghim sản phẩm.');
      }
    }

    async function submitAddDeal(e) {
      e.preventDefault();
      const form = e.target;
      const formData = new FormData(form);
      const params = new URLSearchParams(formData);
      params.set('ajax', '1');
      params.set('csrf', CSRF_TOKEN);

      try {
        const submitButton = document.getElementById('btnAddDeal');
        submitButton.disabled = true;
        const data = await fetchStudioJson(BASE_URL + '/index.php?r=admin_live_add_deal', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: params
        });
        if (data.ok) {
          clearSelectedProduct();
          await refreshStudioProducts();
          broadcastDataChannel({type: 'products_changed'});
          showStudioNotice('Đã thêm sản phẩm vào phiên. Nguồn video hiện tại được giữ nguyên.');
        } else {
          showStudioAlert(data.message || 'Không thể thêm sản phẩm');
          submitButton.disabled = false;
        }
      } catch (e) {
        document.getElementById('btnAddDeal').disabled = false;
        showStudioAlert(e.message || 'Không thể thêm sản phẩm.');
      }
    }

    async function deleteDeal(dealId) {
      if (!confirm('Xóa deal này khỏi phiên?')) return;
      try {
        const data = await fetchStudioJson(BASE_URL + '/index.php?r=admin_live_delete_deal', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ csrf: CSRF_TOKEN, live_id: LIVE_ID, deal_id: dealId, ajax: '1' })
        });
        if (data.ok) {
          await refreshStudioProducts();
          broadcastDataChannel({type: 'products_changed'});
        } else {
          showStudioAlert(data.message || 'Không thể xóa deal.');
        }
      } catch (e) {
        showStudioAlert(e.message || 'Không thể gỡ sản phẩm.');
      }
    }

    // ==================== LIVE VOUCHER DROPS ====================
    async function submitQuickVoucher(e) {
      e.preventDefault();
      const form = e.target;
      const params = new URLSearchParams(new FormData(form));
      params.set('room_id', LIVE_ID);
      params.set('csrf', CSRF_TOKEN);

      try {
        const res = await fetch(BASE_URL + '/index.php?r=api_live_quick_voucher', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: params
        });
        const data = await res.json();
        if (data.ok) {
          alert(data.message);
          renderActiveVoucher(data.voucher);
          broadcastDataChannel({ type: 'voucher_dropped', voucher: data.voucher });
        } else {
          showStudioAlert(data.message || 'Lỗi tạo voucher');
        }
      } catch (err) {
        showStudioAlert('Lỗi kết nối tạo voucher');
      }
    }

    async function dropExistingVoucher() {
      const code = document.getElementById('selectExistingVoucher').value;
      if (!code) {
        showStudioAlert('Thiếu mã voucher.');
        return;
      }
      try {
        const res = await fetch(BASE_URL + '/index.php?r=api_live_drop_voucher', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ csrf: CSRF_TOKEN, room_id: LIVE_ID, ma_code: code, thoi_luong_phut: 15 })
        });
        const data = await res.json();
        if (data.ok) {
          alert(data.message);
          renderActiveVoucher(data.voucher);
          broadcastDataChannel({ type: 'voucher_dropped', voucher: data.voucher });
        } else {
          showStudioAlert(data.message || 'Không thể phát voucher.');
        }
      } catch (e) {
        showStudioAlert('Lỗi kết nối phát voucher');
      }
    }

    async function endVoucherDrop() {
      try {
        const res = await fetch(BASE_URL + '/index.php?r=api_live_end_voucher', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ csrf: CSRF_TOKEN, room_id: LIVE_ID })
        });
        let data = {};
        try { data = await res.json(); } catch (parseErr) {}
        document.getElementById('activeVoucherBox').innerHTML = '<p class="text-muted small mb-0">Hiện chưa có voucher nào đang phát trên màn hình.</p>';
        broadcastDataChannel({ type: 'voucher_ended' });
        if (data.message) showStudioNotice(data.message);
      } catch (e) {}
    }

    function renderActiveVoucher(v) {
      const box = document.getElementById('activeVoucherBox');
      box.innerHTML = `
        <div class="p-2.5 bg-success bg-opacity-25 border border-success rounded-3 mb-2">
          <strong class="d-block text-success fs-6"><i class="bi bi-ticket-perforated-fill me-1"></i>[${escapeHtml(v.ma_code)}] ${escapeHtml(v.ten_voucher)}</strong>
          <small class="text-light d-block">Giảm: <strong>${v.loai_giam === 'percent' ? v.gia_tri_giam + '%' : Number(v.gia_tri_giam).toLocaleString('vi-VN') + ' đ'}</strong> · Hiệu lực ${v.duration_minutes || 10} phút</small>
        </div>
        <button type="button" class="btn btn-sm btn-outline-danger w-100 rounded-pill" onclick="endVoucherDrop()">
          <i class="bi bi-x-circle me-1"></i>Kết thúc phát voucher này
        </button>
      `;
    }

    // ==================== SYNA REMINDER ====================
    async function sendSynaReminder() {
      try {
        const res = await fetch(BASE_URL + '/index.php?r=api_live_syna_reminder', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ csrf: CSRF_TOKEN, room_id: LIVE_ID })
        });
        const data = await res.json();
        if (data.ok) {
          alert('Đã gửi lời nhắc hỏi SYNA vào phòng chat!');
          loadChatHistory();
        } else {
          showStudioAlert(data.message || 'Không thể gửi lời nhắc');
        }
      } catch (e) {
        showStudioAlert('Lỗi mạng gửi lời nhắc SYNA');
      }
    }

    // ==================== WEBRTC DATA CHANNEL BROADCAST ====================
    function broadcastDataChannel(msg) {
      if (!room || !room.localParticipant) return;
      try {
        const bytes = new TextEncoder().encode(JSON.stringify(msg));
        room.localParticipant.publishData(bytes, { reliable: true });
      } catch (e) {
        console.warn('broadcastDataChannel failed:', e);
      }
    }

    function handleDataChannelMessage(msg) {
      if (msg.type === 'chat_message') {
        void loadChatHistory();
      } else if (msg.type === 'chat_moderated') {
        void loadChatHistory(true);
      } else if (msg.type === 'pin_product' || msg.type === 'products_changed') {
        refreshStudioProducts();
      }
    }

    // ==================== HEARTBEAT & VIEWER POLL ====================
    function startHeartbeatPoll() {
      setInterval(refreshStudioPublisherHeartbeat, 15000);
      document.addEventListener('visibilitychange', () => {
        if (!document.hidden) void refreshStudioPublisherHeartbeat();
      });
      setInterval(async () => {
        if (document.hidden) return;
        try {
          const res = await fetch(BASE_URL + '/index.php?r=api_live_active_viewers&id=' + encodeURIComponent(LIVE_ID), {cache: 'no-store'});
          const data = await res.json();
          if (data.ok) {
            const count = data.counts?.[LIVE_ID] || 0;
            document.getElementById('txtViewers').textContent = count;
            document.getElementById('metricActiveViewers').textContent = count;
          }
        } catch (e) {}
      }, 5000);

      // Chat polling fallback
      setInterval(() => {
        loadChatHistory();
      }, 3000);
    }

    function showStudioAlert(text) {
      const box = document.getElementById('studioAlertBox');
      const txt = document.getElementById('studioAlertText');
      txt.textContent = text;
      box.className = 'alert alert-warning alert-dismissible fade show rounded-3 p-3 mb-3';
      box.style.display = 'block';
    }

    function showStudioNotice(text) {
      const box = document.getElementById('studioAlertBox');
      const txt = document.getElementById('studioAlertText');
      txt.textContent = text;
      box.className = 'alert alert-success alert-dismissible fade show rounded-3 p-3 mb-3';
      box.style.display = 'block';
    }

    function escapeHtml(str) {
      if (!str) return '';
      return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
  </script>
</body>
</html>
