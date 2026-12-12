<?php
$aiChatUser = $_SESSION['user'] ?? [];
$aiChatIdentitySource = trim((string)($aiChatUser['email'] ?? ''));
if ($aiChatIdentitySource === '') {
  $aiChatIdentitySource = trim((string)($aiChatUser['id'] ?? ''));
}
if ($aiChatIdentitySource === '') {
  $aiChatIdentitySource = 'guest';
}

$aiChatStorageScope = strtolower((string)preg_replace('/[^a-zA-Z0-9_-]+/', '-', $aiChatIdentitySource));
$aiChatStorageScope = trim($aiChatStorageScope, '-');
if ($aiChatStorageScope === '') {
  $aiChatStorageScope = 'guest';
}

// Lấy hồ sơ da từ khảo sát (nếu đã đăng nhập)
$aiChatSkinProfile = null;
$aiChatEmail = trim((string)($aiChatUser['email'] ?? ''));
if ($aiChatEmail !== '' && $pdo !== null) {
  try {
    if (class_exists('TaiKhoan')) {
        $taiKhoanModel = new TaiKhoan($pdo);
        $skinProfile = $taiKhoanModel->getSelectedSkinProfileByEmail($aiChatEmail);
        $khachHang = $taiKhoanModel->getCustomerForSelectedProfileByEmail($aiChatEmail);
        
        // Kiểm tra loại da hợp lệ (không rỗng và không phải "Chưa xác định")
        $loaiDaRaw = trim((string)($skinProfile['loai_da'] ?? ''));
        if ($loaiDaRaw !== '' && mb_strtolower($loaiDaRaw, 'UTF-8') !== 'chưa xác định') {
            $aiChatSkinProfile = [
                'loai_da'   => $loaiDaRaw,
                'van_de_da' => trim((string)($skinProfile['van_de_da'] ?? '')),
                'ngan_sach' => (int)($skinProfile['ngan_sach'] ?? 0),
                'thanh_phan_tranh' => trim((string)($khachHang['thanh_phan_tranh'] ?? '')),
                'profile_id' => (string)($skinProfile['profile_id'] ?? ''),
                'profile_name' => trim((string)($skinProfile['display_name'] ?? 'Hồ sơ của tôi')),
                'profile_type' => (string)($skinProfile['profile_type'] ?? 'self'),
            ];
        }
    }
  } catch (Throwable $e) {
    $aiChatSkinProfile = null;
  }
}

// Menu "Trợ giúp": chỉ nhóm + câu hỏi mẫu (không gửi answer/sections xuống client).
$aiChatHelp = [];
try {
  $aiChatSupport = (new SupportKnowledge())->data();
  foreach (($aiChatSupport['groups'] ?? []) as $gKey => $gVal) {
    $aiChatHelp[$gKey] = ['key' => (string)$gKey, 'title' => (string)($gVal['title'] ?? ''), 'icon' => (string)($gVal['icon'] ?? 'fa-circle-question'), 'questions' => []];
  }
  foreach (($aiChatSupport['articles'] ?? []) as $aArt) {
    $gKey = $aArt['group'] ?? '';
    if (!isset($aiChatHelp[$gKey])) continue;
    foreach (array_slice(array_values(array_filter($aArt['questions'] ?? [], 'is_string')), 0, 2) as $aQ) {
      $aiChatHelp[$gKey]['questions'][] = $aQ;
    }
  }
  $aiChatHelp = array_values(array_filter($aiChatHelp, static fn($g) => $g['questions'] !== []));
} catch (Throwable $e) {
  $aiChatHelp = [];
}
$aiChatHelpUrl = (defined('BASE_URL') && trim(BASE_URL) !== '' ? rtrim(BASE_URL, '/') . '/' : '') . 'index.php?r=ho_tro_khach_hang';
// Backend root differs per layout (XAMPP repo: <repo>/backend, Docker: /var/www/html): derive it from the
// file that defines ss_env (backend/app/config/config.php) instead of a fixed relative path.
$aiChatBackendRoot = dirname(__DIR__, 3) . '/backend';
if (function_exists('ss_env')) {
  try {
    $aiChatBackendRoot = dirname((string)(new ReflectionFunction('ss_env'))->getFileName(), 3);
  } catch (Throwable $e) {
    // keep the repo-relative default
  }
}
$chatPurchaseController = $aiChatBackendRoot . '/app/controllers/ShopAssistantController.php';
if (is_file($chatPurchaseController)) {
  require_once $chatPurchaseController;
}
$aiChatPurchaseCsrf = class_exists('ShopAssistantController') ? ShopAssistantController::csrfToken() : '';
$aiChatVnpayHost = '';
if (defined('VNPAY_URL') && trim((string)VNPAY_URL) !== '') {
  $aiChatVnpayHost = (string)(parse_url((string)VNPAY_URL, PHP_URL_HOST) ?: '');
}
$aiChatAgentV2 = '0';
$chatAgentGate = $aiChatBackendRoot . '/app/services/ChatAgentGate.php';
try {
  if (is_file($chatAgentGate)) {
    require_once $chatAgentGate;
    if (class_exists('ChatAgentGate') && function_exists('ss_env')) {
      $aiChatAgentV2 = (new ChatAgentGate(RedisLite::shared(), ['SYNA_AGENT_V2' => ss_env('SYNA_AGENT_V2', '')]))->agentEnabled() ? '1' : '0';
    }
  }
} catch (Throwable $e) {
  $aiChatAgentV2 = '0';
}
$aiLabelScanOn = function_exists('ss_env')
  && in_array(strtolower(trim((string)ss_env('LABEL_SCAN_ENABLED', '0'))), ['1', 'true', 'on', 'yes'], true);
?>
<?php if ($pdo !== null): ?>
  <!-- Style the launcher before its HTML can paint in a streamed response. -->
  <style data-ai-chat-launcher-style>
    .ai-chat-widget {
      position: fixed;
      right: 24px;
      bottom: 24px;
      z-index: 1084;
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      gap: 12px;
      transition: bottom 0.28s cubic-bezier(0.22, 1, 0.36, 1);
    }

    .ai-chat-widget__trigger {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      width: 200px;
      padding: 8px 14px;
      border-radius: 20px;
      border: 1px solid rgba(255, 255, 255, 0.2);
      background: #183B2B;
      color: #ffffff;
      box-shadow: 0 8px 20px rgba(24, 59, 43, 0.22);
      cursor: pointer;
      transition: transform 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
      position: relative;
    }

    .ai-chat-widget__trigger:hover {
      background: #122B1F;
      box-shadow: 0 10px 24px rgba(24, 59, 43, 0.32);
      transform: translateY(-2px);
    }

    .ai-chat-widget__trigger:hover .ai-chat-widget__trigger-avatar img {
      transform: scale(1.08) translateY(-1px);
    }

    .ai-chat-widget.is-open .ai-chat-widget__trigger {
      display: none;
    }

    .ai-chat-widget__trigger-avatar {
      width: 34px;
      height: 34px;
      border-radius: 50%;
      overflow: hidden;
      flex-shrink: 0;
      background: #2D6A4F;
      border: 1px solid rgba(255, 255, 255, 0.3);
      display: grid;
      place-items: center;
    }

    .ai-chat-widget__trigger-avatar img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      transition: transform 0.2s ease;
    }

    .ai-chat-widget__trigger-text {
      display: flex;
      flex-direction: column;
      text-align: left;
      line-height: 1.25;
      min-width: 0;
    }

    .ai-chat-widget__trigger-text strong {
      font-size: 13px;
      font-weight: 600;
      color: #ffffff;
    }

    .ai-chat-widget__trigger-text small {
      color: rgba(248, 251, 255, 0.8);
      font-size: 11px;
      font-weight: 400;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    @media (max-width: 767.98px) {
      .ai-chat-widget__trigger {
        justify-content: center;
        max-width: none;
      }

      .ai-chat-widget__trigger-avatar {
        width: 36px;
        height: 36px;
      }
    }
  </style>
  <div class="ai-chat-widget" data-ai-chat-widget data-agent-v2="<?= $aiChatAgentV2 ?>" data-chat-csrf="<?= htmlspecialchars($aiChatPurchaseCsrf, ENT_QUOTES, 'UTF-8') ?>" data-vnpay-host="<?= htmlspecialchars($aiChatVnpayHost, ENT_QUOTES, 'UTF-8') ?>">
    <button class="ai-chat-widget__trigger" type="button" data-ai-chat-toggle aria-expanded="false" aria-controls="aiChatPanel" aria-label="Chat với Syna" title="Chat với Syna (AI Advisor)">
      <span class="ai-chat-widget__trigger-avatar" aria-hidden="true">
        <img src="<?= BASE_URL ?>/assets/images/syna-chat-144.png" width="34" height="34" alt="SYNA Mascot">
      </span>
      <span class="ai-chat-widget__trigger-text">
        <strong>Chat với Syna</strong>
        <small>Mình giúp bạn nhé</small>
      </span>
    </button>

    <section class="ai-chat-widget__panel" id="aiChatPanel" data-ai-chat-panel hidden>
      <?php if (!empty($_SESSION['user'])): ?>
        <aside class="ai-chat-widget__sidebar" data-ai-chat-sidebar>
          <div class="ai-chat-widget__sidebar-head">
            <h5>Cuộc hội thoại</h5>
            <button type="button" class="ai-chat-widget__new-chat-btn" data-ai-new-chat>
              <i class="fa-solid fa-plus"></i> Hội thoại mới
            </button>
          </div>
          <div class="ai-chat-widget__history-list" data-ai-history-list>
            <div class="ai-chat-widget__history-loading">Đang tải lịch sử...</div>
          </div>
        </aside>
      <?php endif; ?>

      <div class="ai-chat-widget__main-content">
        <header class="ai-chat-widget__panel-head">
        <div class="ai-chat-widget__panel-head-main">
          <div class="ai-chat-widget__panel-avatar" aria-hidden="true">
            <img src="<?= BASE_URL ?>/assets/images/syna-chat-144.png" alt="SYNA Mascot" style="width: 100%; height: 100%; object-fit: cover; border-radius: 10px;">
          </div>
          <div class="ai-chat-widget__panel-info">
            <div class="ai-chat-widget__panel-title">Syna</div>
            <div class="ai-chat-widget__status-compact" data-ai-chat-status>
               <span class="ai-chat-widget__status-dot"></span> Tư vấn da · Đã kết nối
            </div>
          </div>
        </div>
        <div class="ai-chat-widget__panel-actions">
          <button class="ai-chat-widget__action-btn" type="button" data-ai-chat-reset title="Hội thoại mới" aria-label="Hội thoại mới">
            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
          </button>
          <button class="ai-chat-widget__action-btn ai-chat-widget__action-btn--expand" type="button" data-ai-chat-expand title="Phóng to">
            <i class="fa-solid fa-expand"></i> <span>Phóng to</span>
          </button>
          <button class="ai-chat-widget__action-btn ai-chat-widget__action-btn--close" type="button" data-ai-chat-close title="Đóng">
            <i class="fa-solid fa-xmark"></i>
          </button>
        </div>
      </header>

      <div class="visually-hidden" aria-live="polite" data-ai-chat-announcer></div>
      <div class="ai-chat-widget__body">
      <div class="ai-chat-widget__quick-actions">
        <button type="button" class="ai-chat-widget__quick-chip" data-ai-chat-prompt="Phân tích nhanh giỏ hàng hiện tại và cảnh báo các cặp chất có thể xung đột.">Phân tích giỏ hàng</button>
        <button type="button" class="ai-chat-widget__quick-chip" data-ai-chat-prompt="Tìm giúp tôi vài sản phẩm phù hợp với da dầu mụn và giải thích ngắn gọn.">Da dầu mụn</button>
        <button type="button" class="ai-chat-widget__quick-chip" data-ai-chat-prompt="Tóm tắt giúp tôi các nhóm hoạt chất treatment phổ biến và cách dùng an toàn trong routine.">Thành phần</button>
        <?php if ($aiChatHelp): ?>
          <button type="button" class="ai-chat-widget__quick-chip" data-ai-help-toggle aria-haspopup="menu" aria-expanded="false" aria-controls="ai-chat-help-menu"><i class="fa-solid fa-circle-question" aria-hidden="true"></i> Trợ giúp</button>
        <?php endif; ?>

        <?php if (!empty($_SESSION['user'])): ?>
          <button type="button" class="ai-chat-widget__quick-chip ai-chat-widget__quick-chip--highlight" 
                  <?= $aiChatSkinProfile ? 'data-ai-chat-toggle-profile' : 'data-ai-chat-profile-restricted' ?>>
            Gợi ý theo hồ sơ da
          </button>
        <?php endif; ?>
      </div>

<?php if ($aiChatHelp): ?>
      <div class="ai-chat-help" id="ai-chat-help-menu" data-ai-help-menu role="menu" aria-label="Trợ giúp" hidden></div>
<?php endif; ?>

<?php if ($aiChatSkinProfile): ?>
      <div class="ai-chat-profile-banner" data-ai-profile-banner hidden
           data-profile="<?= htmlspecialchars(json_encode($aiChatSkinProfile, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?>">
        <div class="ai-chat-profile-banner__head">
          <span class="ai-chat-profile-banner__icon">
            <i class="fa-solid fa-wand-magic-sparkles"></i>
          </span>
          <div>
            <strong>Gợi ý theo hồ sơ da của bạn</strong>
            <span class="ai-chat-profile-banner__tag"><?= htmlspecialchars($aiChatSkinProfile['loai_da'], ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <button type="button" class="ai-chat-profile-banner__close" data-ai-chat-toggle-profile aria-label="Đóng gợi ý">
            <i class="fa-solid fa-xmark"></i>
          </button>
        </div>
        <p class="ai-chat-profile-banner__desc">Bạn muốn tìm sản phẩm nào phù hợp với <strong><?= htmlspecialchars($aiChatSkinProfile['loai_da'], ENT_QUOTES, 'UTF-8') ?></strong> và ngân sách của mình?</p>
        <div class="ai-chat-profile-banner__chips">
          <button type="button" class="ai-chat-profile-chip" data-category="Toner / Nước Cân Bằng Da">
            <i class="fa-solid fa-droplet"></i> Toner
          </button>

          <button type="button" class="ai-chat-profile-chip" data-category="Sữa Rửa Mặt">
            <i class="fa-solid fa-pump-soap"></i> Sữa rửa mặt
          </button>

          <button type="button" class="ai-chat-profile-chip" data-category="Tẩy Trang Mặt">
            <i class="fa-solid fa-leaf"></i> Tẩy trang
          </button>

          <button type="button" class="ai-chat-profile-chip" data-category="Serum / Tinh Chất">
            <i class="fa-solid fa-flask"></i> Serum
          </button>

          <button type="button" class="ai-chat-profile-chip" data-category="Kem / Gel / Dầu Dưỡng">
            <i class="fa-solid fa-jar"></i> Kem dưỡng
          </button>

          <button type="button" class="ai-chat-profile-chip" data-category="Chống Nắng Da Mặt">
            <i class="fa-solid fa-sun"></i> Chống nắng
          </button>

          <button type="button" class="ai-chat-profile-chip" data-category="Mặt Nạ Giấy">
            <i class="fa-solid fa-face-smile"></i> Mặt nạ
          </button>

          <button type="button" class="ai-chat-profile-chip" data-category="Hỗ Trợ Trị Mụn">
            <i class="fa-solid fa-prescription-bottle-medical"></i> Trị mụn
          </button>
        </div>
      </div>
<?php endif; ?>

      <div class="ai-chat-widget__stream" data-ai-chat-stream
           data-ai-skin-profile="<?= $aiChatSkinProfile ? htmlspecialchars(json_encode($aiChatSkinProfile, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') : '' ?>"
           data-ai-greeting-key="aiChatGreeting:<?= $aiChatStorageScope ?>">
        <div class="ai-chat-widget__welcome" data-ai-chat-welcome>
<?php if ($aiChatSkinProfile): ?>
          <h4>Syna chào bạn nè! Mình đã có hồ sơ da của bạn</h4>
          <p>Loại da: <strong><?= htmlspecialchars($aiChatSkinProfile['loai_da'], ENT_QUOTES, 'UTF-8') ?></strong><?php if (!empty($aiChatSkinProfile['thanh_phan_tranh'])): ?> · Tránh: <strong><?= htmlspecialchars($aiChatSkinProfile['thanh_phan_tranh'], ENT_QUOTES, 'UTF-8') ?></strong><?php endif; ?></p>
          <p style="margin-top:4px">Chọn loại sản phẩm bên dưới để Syna gợi ý ngay, hoặc hỏi Syna bất kỳ điều gì về skincare nhé!</p>
<?php else: ?>
          <h4>Syna chào bạn!</h4>
          <p>Để Syna xem thử nhé! Bạn có thể hỏi Syna về thành phần, sản phẩm phù hợp, routine treatment hoặc nhờ Syna phân tích giỏ hàng để phát hiện các cặp hoạt chất cần tránh. Syna luôn sẵn sàng đồng hành cùng bạn!</p>
<?php endif; ?>
        </div>
      </div>

      </div>
      <?php if (class_exists('SurveyService') && current_role() === 'khach_hang'): ?>
        <?php
        $feedbackFeature = 'syna_chat';
        $feedbackPrompt = 'Bạn thấy phần tư vấn của SYNA thế nào?';
        require dirname(__DIR__) . '/partials/feature_feedback.php';
        ?>
      <?php endif; ?>
      <form class="ai-chat-widget__form" data-ai-chat-form>
        <div class="ai-chat-widget__composer">
          <textarea class="form-control ai-chat-widget__textarea" rows="2" data-ai-chat-input aria-label="Nhập câu hỏi cho Syna" placeholder="Hỏi Syna về da, thành phần hoặc đơn hàng…" required></textarea>
          <button class="btn ai-chat-widget__submit" type="submit" data-ai-chat-submit>Gửi</button>
        </div>
<?php if ($aiLabelScanOn): ?>
        <div class="ai-label-attach">
          <button type="button" class="ai-label-attach__btn" data-ai-label-btn title="Chụp hoặc chọn ảnh bảng thành phần"><i class="fa-solid fa-camera" aria-hidden="true"></i> Gửi ảnh bảng thành phần</button>
          <input type="file" accept="image/jpeg,image/png,image/webp" data-ai-label-input hidden>
        </div>
<?php endif; ?>
      </form>
      </div>
    </section>
  </div>

  <style>
    .ai-chat-widget__panel {
      width: min(360px, calc(100vw - 24px));
      max-height: min(68vh, 520px);
      border-radius: 12px;
      overflow: hidden;
      background: #FAFAFA;
      border: 1px solid #dce7f3;
      box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
      display: flex;
      flex-direction: column;
      opacity: 0;
      transform: translateY(18px) scale(0.96);
      transform-origin: bottom right;
      pointer-events: none;
      transition: opacity 0.22s ease, transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), width 0.3s ease, max-height 0.3s ease;
    }

    /* Sidebar and main-content wrap */
    .ai-chat-widget__sidebar {
      display: none;
      width: 280px;
      flex-shrink: 0;
      background: #0f172a;
      color: #f1f5f9;
      border-right: 1px solid #1e293b;
      flex-direction: column;
    }

    .ai-chat-widget__sidebar-head {
      padding: 24px 20px 16px;
      border-bottom: 1px solid #1e293b;
      display: flex;
      flex-direction: column;
      gap: 16px;
    }

    .ai-chat-widget__sidebar-head h5 {
      margin: 0;
      font-size: 15px;
      font-weight: 600;
      color: #38bdf8;
      letter-spacing: 0.05em;
      text-transform: uppercase;
    }

    .ai-chat-widget__new-chat-btn {
      width: 100%;
      padding: 10px 16px;
      border-radius: 8px;
      border: 1px dashed #334155;
      background: rgba(51, 65, 85, 0.3);
      color: #cbd5e1;
      font-size: 13px;
      font-weight: 500;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      cursor: pointer;
      transition: all 0.2s ease;
    }

    .ai-chat-widget__new-chat-btn:hover {
      background: rgba(51, 65, 85, 0.6);
      color: #fff;
      border-color: #475569;
    }

    .ai-chat-widget__history-list {
      flex: 1;
      overflow-y: auto;
      padding: 12px 8px;
      display: flex;
      flex-direction: column;
      gap: 6px;
    }

    .ai-chat-widget__history-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 10px 12px;
      border-radius: 8px;
      cursor: pointer;
      transition: all 0.2s ease;
      color: #cbd5e1;
      min-width: 0;
      position: relative;
    }

    .ai-chat-widget__history-item:hover {
      background: #1e293b;
      color: #fff;
    }

    .ai-chat-widget__history-item.is-active {
      background: #1e293b;
      color: #38bdf8;
      font-weight: 500;
      border-left: 3px solid #38bdf8;
      border-top-left-radius: 0;
      border-bottom-left-radius: 0;
    }

    .ai-chat-widget__history-info {
      display: flex;
      flex-direction: column;
      min-width: 0;
      flex: 1;
    }

    .ai-chat-widget__history-title {
      font-size: 13px;
      font-weight: 500;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .ai-chat-widget__history-preview {
      font-size: 11px;
      color: #64748b;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
      margin-top: 2px;
    }

    .ai-chat-widget__history-delete-btn {
      background: transparent;
      border: 0;
      color: #64748b;
      padding: 4px;
      border-radius: 4px;
      cursor: pointer;
      display: none;
      transition: all 0.2s ease;
    }

    .ai-chat-widget__history-item:hover .ai-chat-widget__history-delete-btn {
      display: block;
    }

    .ai-chat-widget__history-delete-btn:hover {
      color: #f43f5e;
      background: rgba(244, 63, 94, 0.1);
    }

    .ai-chat-widget__history-loading,
    .ai-chat-widget__history-empty {
      text-align: center;
      padding: 24px 12px;
      font-size: 13px;
      color: #64748b;
    }

    .ai-chat-widget__main-content {
      display: flex;
      flex-direction: column;
      flex: 1;
      width: 100%;
      height: 100%;
      overflow: hidden;
    }

    .ai-chat-widget__body {
      display: contents;
    }

    .ai-chat-widget__panel[hidden] {
      display: none !important;
    }

    .ai-chat-widget.is-open .ai-chat-widget__panel {
      opacity: 1;
      transform: translateY(0) scale(1);
      pointer-events: auto;
    }

    @media (min-width: 768px) {
    .ai-chat-widget.is-open.is-expanded {
      position: fixed !important;
      top: 0 !important;
      left: 0 !important;
      right: 0 !important;
      bottom: 0 !important;
      width: 100vw !important;
      height: 100vh !important;
      z-index: 2147483647 !important;
      background: rgba(15, 23, 42, 0.4);
      backdrop-filter: blur(12px);
      padding: 0;
      margin: 0;
      display: block !important;
    }

    .ai-chat-widget.is-open.is-expanded .ai-chat-widget__panel {
      width: 100% !important;
      height: 100% !important;
      max-height: 100vh !important;
      border-radius: 0;
      transform: none !important;
      box-shadow: none;
      border: 0;
      display: flex;
      flex-direction: row !important;
      opacity: 1 !important;
      pointer-events: auto !important;
    }
    }

    .ai-chat-widget.is-expanded .ai-chat-widget__sidebar {
      display: flex;
    }

    .ai-chat-widget.is-expanded .ai-chat-widget__panel-head {
      padding: 24px 32px;
      background: #fff;
    }

    .ai-chat-widget.is-open.is-expanded .ai-chat-widget__panel-title {
      font-size: 22px;
    }

    .ai-chat-widget.is-open.is-expanded .ai-chat-widget__stream {
      padding: 30px 40px;
      max-height: none !important;
      flex: 1;
    }

    .ai-chat-widget.is-open.is-expanded .ai-chat-widget__form {
      padding: 24px 40px;
    }

    .ai-chat-widget.is-open.is-expanded .ai-chat-profile-banner {
      margin: 20px 40px;
      padding: 30px;
      border-radius: 24px;
    }

    /* Header Styles */
    .ai-chat-widget__panel-head {
      display: flex !important;
      justify-content: space-between !important;
      align-items: center !important;
      gap: 12px;
      padding: 12px 16px;
      background: #ffffff;
      border-bottom: 1px solid #edf2f7;
      flex-shrink: 0;
    }

    .ai-chat-widget__panel-head-main {
      display: flex !important;
      gap: 10px;
      align-items: center;
      flex: 1;
      min-width: 0;
    }

    .ai-chat-widget__panel-avatar {
      flex-shrink: 0;
      width: 40px;
      height: 40px;
      border-radius: 12px;
      display: grid;
      place-items: center;
      background: linear-gradient(135deg, #1a3a3a 0%, #2f6a4f 100%);
      color: #fff;
      font-size: 18px;
    }

    .ai-chat-widget__panel-info {
      flex: 1;
      min-width: 0;
    }

    .ai-chat-widget__panel-title {
      font-size: 15px;
      font-weight: 700;
      color: #1a202c;
      margin: 0;
      line-height: 1.2;
    }

    .ai-chat-widget__status-compact {
      font-size: 12px;
      color: #5d6f66;
      margin-top: 2px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    /* Compact panel: the expand button is icon-only so the status line fits.
       The label stays readable by screen readers. */
    .ai-chat-widget:not(.is-expanded) .ai-chat-widget__action-btn--expand {
      min-width: 32px;
    }

    .ai-chat-widget:not(.is-expanded) .ai-chat-widget__action-btn--expand span {
      position: absolute;
      width: 1px;
      height: 1px;
      overflow: hidden;
      clip: rect(0 0 0 0);
      white-space: nowrap;
    }

    .ai-chat-widget__status-compact .ai-chat-widget__status-dot {
      display: inline-block;
      vertical-align: middle;
      margin: -2px 4px 0 0;
    }

    .ai-chat-widget__status-dot {
      width: 6px;
      height: 6px;
      border-radius: 50%;
      background: #48bb78;
    }

    .ai-chat-widget__status-compact.is-fallback .ai-chat-widget__status-dot {
      background: #f6ad55;
    }

    .ai-chat-widget__panel-actions {
      display: flex !important;
      gap: 6px;
      flex-shrink: 0;
    }

    .ai-chat-widget__action-btn {
      height: 32px;
      padding: 0 8px;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
      background: #fff;
      color: #4a5568;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s ease;
    }

    .ai-chat-widget__action-btn:hover {
      background: #f7fafc;
      border-color: #cbd5e0;
      color: #2d3748;
    }

    .ai-chat-widget__action-btn--close {
      width: 32px;
      padding: 0;
    }

    .ai-chat-widget__action-btn i {
      font-size: 14px;
    }

    .ai-chat-widget.is-open.is-expanded .ai-chat-widget__panel-head {
      padding: 16px 24px;
    }

    .ai-chat-widget.is-open.is-expanded .ai-chat-widget__panel-title {
      font-size: 18px;
    }

    .ai-chat-widget__expand:hover {
      background: #f0f7f2;
      border-color: #b8d0bf;
      color: #1a4d32;
    }

    .ai-chat-widget__expand[aria-pressed='true'] {
      background: #eaf5ee;
      color: #1d5a3c;
      border-color: #b7d2bf;
    }

    .ai-chat-widget__reset:hover {
      background: #fff5f0;
      color: #a24a18;
      border-color: #edc7b3;
    }

    .ai-chat-widget__quick-actions {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
      padding: 12px 14px 0;
    }

    .ai-chat-widget__quick-chip {
      border: 1px solid #dce7db;
      background: #fff;
      color: #234234;
      border-radius: 999px;
      padding: 8px 12px;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.2s ease;
    }

    .ai-chat-widget__quick-chip:hover {
      background: #f0f7f2;
      border-color: #b8d0bf;
    }

    .ai-chat-widget__quick-chip--highlight {
      background: linear-gradient(135deg, #2f6a4f 0%, #173528 100%);
      color: #fff;
      border: 0;
      box-shadow: 0 4px 12px rgba(47, 106, 79, 0.2);
    }

    .ai-chat-widget__quick-chip--highlight:hover {
      background: linear-gradient(135deg, #3a8161 0%, #1f4635 100%);
      color: #fff;
      transform: translateY(-1px);
      box-shadow: 0 6px 16px rgba(47, 106, 79, 0.3);
    }

    .ai-chat-help { margin: 8px 14px 0; border: 1px solid #dce7db; border-radius: 12px; background: #fff; max-height: 50vh; flex-shrink: 0; overflow-y: auto; padding: 6px; }
    .ai-chat-help[hidden] { display: none; }
    .ai-chat-help__item { display: flex; align-items: center; gap: 8px; width: 100%; text-align: left; border: 0; background: transparent; color: #234234; font-size: 13px; line-height: 1.35; padding: 8px 10px; border-radius: 8px; cursor: pointer; }
    .ai-chat-help__item:hover, .ai-chat-help__item:focus-visible { background: #f0f7f2; outline: 2px solid #2f6a4f; outline-offset: -2px; }
    .ai-chat-help__item--back { font-weight: 700; }
    .ai-chat-help__item--link { color: #2f6a4f; font-weight: 700; text-decoration: none; }
    .ai-chat-help__icon { width: 20px; text-align: center; flex: 0 0 20px; }
    .ai-chat-widget__official { display: inline-block; font-size: 11px; font-weight: 700; color: #2f6a4f; background: #eaf4ee; border-radius: 999px; padding: 2px 8px; margin-bottom: 6px; }
    .ai-chat-widget__source { margin-top: 8px; padding: 6px 10px; border: 1px solid #dce7db; border-radius: 10px; background: #f7fbf8; font-size: 12px; }
    .ai-chat-widget__source p { display: inline; margin: 0; }
    .ai-chat-widget__chip-row { display: flex; flex-wrap: nowrap; gap: 6px; overflow-x: auto; margin-top: 8px; padding-bottom: 4px; }
    .ai-chat-widget__chip-row .ai-chat-quick-btn { flex: 0 0 auto; white-space: nowrap; border: 1px solid #183B2B; color: #183B2B; background: #EBF2EE; border-radius: 16px; padding: 4px 12px; text-decoration: none; font-size: 12px; font-weight: 600; }

    .ai-chat-profile-banner {
      margin: 10px 14px;
      padding: 12px 14px;
      background: linear-gradient(135deg, #f0f7f4 0%, #ffffff 100%);
      border: 1px solid #d5e5db;
      border-radius: 16px;
      box-shadow: 0 4px 12px rgba(47, 106, 79, 0.05);
      position: relative;
      animation: ai-slide-down 0.3s ease-out;
      flex-shrink: 0;
    }

    /* ... existing animation ... */

    .ai-chat-profile-banner__close {
      position: absolute;
      top: 10px;
      right: 10px;
      width: 24px;
      height: 24px;
      border-radius: 50%;
      border: 0;
      background: #e2e8df;
      color: #1a3a2a;
      display: grid;
      place-items: center;
      font-size: 11px;
      cursor: pointer;
    }

    .ai-chat-profile-banner__close:hover {
      background: #d5e1d3;
    }

    .ai-chat-profile-banner__head {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 6px;
    }

    .ai-chat-profile-banner__head strong {
      font-size: 13px;
      color: #1a202c;
    }

    .ai-chat-profile-banner__tag {
      background: #2f6a4f;
      color: #fff;
      padding: 2px 8px;
      border-radius: 6px;
      font-size: 10px;
      font-weight: 800;
      text-transform: uppercase;
    }

    .ai-chat-profile-banner__desc {
      font-size: 12px;
      color: #4a5568;
      margin: 0 0 10px;
      line-height: 1.4;
    }

    .ai-chat-profile-banner__chips {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }

    .ai-chat-profile-chip {
      background: #fff;
      border: 1px solid #e2e8f0;
      padding: 5px 10px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 600;
      color: #2d3748;
      cursor: pointer;
      transition: all 0.2s ease;
      display: flex;
      align-items: center;
      gap: 4px;
    }

    .ai-chat-profile-chip:hover {
      background: #f7fafc;
      border-color: #cbd5e0;
      transform: translateY(-1px);
    }

    .ai-chat-widget.is-open.is-expanded .ai-chat-profile-banner {
      margin: 16px 24px;
      padding: 20px;
    }

    .ai-chat-widget__stream {
      flex: 1;
      min-height: 120px;
      overflow-y: auto;
      padding: 14px;
      display: flex;
      flex-direction: column;
      gap: 12px;
      background: linear-gradient(180deg, #fbfcf8 0%, #ffffff 100%);
    }

    .ai-chat-widget.is-open.is-expanded .ai-chat-widget__stream {
      min-height: 200px;
    }

    .ai-chat-widget__welcome {
      border-radius: 18px;
      background: #ffffff;
      color: #172033;
      border: 1px solid #e2e8df;
      padding: 12px 14px;
      box-shadow: 0 12px 24px rgba(15, 23, 42, 0.08);
    }

    .ai-chat-widget__welcome h4 {
      font-size: 15px;
      margin-bottom: 6px;
      font-weight: 700;
      color: #183B2B;
    }

    .ai-chat-widget__welcome p {
      margin: 0;
      font-size: 13.5px;
      line-height: 1.6;
      color: #172033;
    }

    .ai-chat-widget__bubble-row {
      display: flex;
    }

    .ai-chat-widget__bubble-row--user {
      justify-content: flex-end;
    }

    .ai-chat-widget__bubble-row--assistant {
      justify-content: flex-start;
    }

    .ai-chat-widget__bubble-wrap {
      display: flex;
      min-width: 0;
      align-items: flex-end;
      gap: 10px;
      max-width: 92%;
    }

    .ai-chat-widget__bubble-avatar {
      width: 34px;
      height: 34px;
      flex: 0 0 34px;
      border-radius: 12px;
      display: grid;
      place-items: center;
      background: linear-gradient(135deg, #173a5c 0%, #4d8fd0 100%);
      color: #f4fbff;
      box-shadow: 0 10px 18px rgba(23, 58, 92, 0.14);
    }

    .ai-chat-widget__bubble {
      max-width: 100%;
      min-width: 0;
      overflow-wrap: anywhere;
      border-radius: 18px;
      padding: 12px 14px;
      box-shadow: 0 12px 24px rgba(15, 23, 42, 0.08);
    }

    .ai-chat-widget__bubble--user {
      background: #e5f5ea;
      color: #183126;
      border: 1px solid #c7e5d1;
    }

    .ai-chat-widget__bubble--assistant {
      background: #ffffff;
      color: #172033;
      border: 1px solid #e2e8df;
    }

    .ai-chat-widget__bubble-text {
      line-height: 1.6;
      word-break: break-word;
      font-size: 13.5px;
    }

    .ai-chat-widget__bubble-text p { margin: 0 0 8px; }
    .ai-chat-widget__bubble-text p:last-child { margin-bottom: 0; }
    .ai-chat-widget__bubble-text strong { font-weight: 700; color: #1a3a2a; }
    .ai-chat-widget__bubble-text ul,
    .ai-chat-widget__bubble-text ol { margin: 4px 0 8px 18px; padding: 0; }
    .ai-chat-widget__bubble-text li { margin-bottom: 3px; }
    .ai-chat-widget__bubble-text h1,
    .ai-chat-widget__bubble-text h2,
    .ai-chat-widget__bubble-text h3,
    .ai-chat-widget__bubble-text h4 { font-size: 13.5px; font-weight: 700; margin: 10px 0 4px; color: #1a3a2a; }
    .ai-chat-widget__bubble-text code { background: #eef3ed; padding: 1px 5px; border-radius: 4px; font-size: 12px; }
    .ai-chat-widget__bubble-text hr { border: none; border-top: 1px dashed #d9e0d5; margin: 8px 0; }

    .ai-chat-widget__fallback-note {
      margin-bottom: 10px;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 7px 10px;
      border-radius: 12px;
      background: #fff7e7;
      color: #8a5800;
      font-size: 12px;
      font-weight: 700;
    }

    .ai-chat-widget__fallback-note::before {
      content: '';
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: currentColor;
      opacity: 0.8;
    }

    .ai-chat-widget__meta-block {
      margin-top: 10px;
      padding-top: 10px;
      border-top: 1px dashed #d9e0d5;
      display: grid;
      gap: 8px;
    }

    .ai-chat-widget__meta-title {
      font-size: 12px;
      font-weight: 800;
      color: #44624e;
      text-transform: uppercase;
      letter-spacing: 0.06em;
    }

    .ai-chat-widget__meta-list {
      display: grid;
      gap: 8px;
      font-size: 13px;
      color: #475569;
    }

    .ai-chat-widget__meta-card {
      border: 1px solid #e2e8df;
      border-radius: 16px;
      padding: 12px 13px;
      background: #fbfdfb;
      box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.75);
    }

    .ai-chat-widget__meta-card-product {
      display: grid;
      grid-template-columns: 52px minmax(0, 1fr);
      gap: 10px;
      align-items: start;
    }

    .ai-chat-widget__meta-card-image {
      width: 52px;
      height: 52px;
      border-radius: 12px;
      overflow: hidden;
      background: linear-gradient(180deg, #f0f6f8 0%, #e6f0eb 100%);
      border: 1px solid #dde7e2;
      display: grid;
      place-items: center;
      color: #7a8e84;
      font-size: 18px;
    }

    .ai-chat-widget__meta-card-image img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
    }

    .ai-chat-widget__meta-card-body {
      min-width: 0;
    }

    .ai-chat-widget__meta-card-thumb-link,
    .ai-chat-widget__meta-card-title-link {
      text-decoration: none;
      color: inherit;
    }

    .ai-chat-widget__meta-card-open {
      padding: 0;
      border: 0;
      background: transparent;
      text-align: inherit;
      color: inherit;
      cursor: pointer;
      width: 100%;
    }

    .ai-chat-widget__meta-card-title-link:hover .ai-chat-widget__meta-card-title {
      color: #1d6b46;
    }

    .ai-chat-widget__product-group {
      display: grid;
      gap: 10px;
      margin-bottom: 12px;
    }

    .ai-chat-widget__meta-card--warning {
      background: #fffaf1;
      border-color: #f3dec0;
    }

    .ai-chat-widget__inline-link {
      color: #2a6a4c;
      text-decoration: underline;
      font-weight: 600;
      transition: color 0.15s ease;
    }
    
    .ai-chat-widget__inline-link:hover {
      color: #17422f;
    }

    .ai-chat-widget__meta-card-title-link {
      text-decoration: none !important;
      color: inherit !important;
      display: block;
      text-align: left;
    }

    .ai-chat-widget__meta-card-title-link:hover .ai-chat-widget__meta-card-title {
      color: #2a6a4c;
      text-decoration: underline;
    }

    .ai-chat-widget__meta-card-thumb-link {
      display: block;
      flex-shrink: 0;
      transition: transform 0.2s ease;
      cursor: pointer;
    }

    .ai-chat-widget__meta-card-thumb-link:hover {
      transform: scale(1.05);
    }

    .ai-chat-widget__meta-card-title {
      color: #1d3526;
      font-weight: 800;
      line-height: 1.45;
    }

    .ai-chat-widget__meta-card-subtitle {
      margin-top: 4px;
      color: #607064;
      line-height: 1.55;
    }

    .ai-chat-widget__meta-card-price {
      margin-top: 6px;
      color: #2c6a4a;
      font-weight: 800;
    }

    .ai-chat-widget__meta-card-actions {
      margin-top: 10px;
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      align-items: center;
    }

    .ai-chat-widget__meta-card-link,
    .ai-chat-widget__meta-card-toggle {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-height: 34px;
      padding: 0 12px;
      border-radius: 999px;
      border: 1px solid #d5e3d9;
      background: #ffffff;
      color: #1d4f37;
      font-size: 12px;
      font-weight: 700;
      text-decoration: none;
      transition: transform 0.18s ease, box-shadow 0.18s ease, background 0.18s ease;
    }

    .ai-chat-widget__meta-card-link:hover,
    .ai-chat-widget__meta-card-toggle:hover {
      transform: translateY(-1px);
      box-shadow: 0 10px 18px rgba(15, 23, 42, 0.08);
      background: #f5fbf7;
      color: #143b2a;
    }

    /* Premium Product Action Buttons */
    .ai-chat-widget__meta-card-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-height: 34px;
      padding: 0 14px;
      border-radius: 999px;
      font-size: 11px;
      font-weight: 700;
      text-decoration: none;
      transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
      cursor: pointer;
      border: 1px solid #d5e3d9;
      background: #ffffff;
      color: #1d4f37;
      gap: 5px;
      outline: none;
    }

    .ai-chat-widget__meta-card-btn:hover {
      transform: translateY(-1.5px);
      box-shadow: 0 4px 12px rgba(29, 107, 70, 0.12);
    }

    .ai-chat-widget__meta-card-btn--cart {
      background: linear-gradient(135deg, #208753, #155e37);
      color: #ffffff;
      border: none;
      box-shadow: 0 2px 6px rgba(29, 107, 70, 0.2);
    }

    .ai-chat-widget__meta-card-btn--cart:hover {
      background: linear-gradient(135deg, #24995e, #1a7042);
      color: #ffffff;
      box-shadow: 0 4px 14px rgba(29, 107, 70, 0.3);
    }

    .ai-chat-widget__meta-card-btn--detail {
      background: #ffffff;
      color: #1d6b46;
      border: 1px solid #cae7d5;
    }

    .ai-chat-widget__meta-card-btn--detail:hover {
      background: #f0faf4;
      border-color: #a4dbba;
    }

    .ai-chat-widget__meta-card-btn--ask {
      background: #f0f6ff;
      color: #1d4ed8;
      border: 1px solid #bfdbfe;
    }

    .ai-chat-widget__meta-card-btn--ask:hover {
      background: #dbeafe;
      border-color: #93c5fd;
      color: #1e40af;
      box-shadow: 0 4px 12px rgba(29, 78, 216, 0.15);
    }

    .ai-chat-widget__meta-card-pricechip {
      display: inline-flex;
      align-items: center;
      min-height: 34px;
      padding: 0 12px;
      border-radius: 999px;
      background: #eaf7ef;
      color: #1d6b46;
      font-size: 12px;
      font-weight: 800;
      border: 1px solid #cae7d5;
    }

    .ai-chat-widget__meta-card-url {
      margin-top: 8px;
      padding: 10px 12px;
      border-radius: 12px;
      background: #f4f8f5;
      border: 1px dashed #cfe0d4;
      font-size: 12px;
      color: #476254;
      word-break: break-all;
    }

    .ai-chat-widget__meta-card-url[hidden] {
      display: none !important;
    }

    .ai-chat-widget__typing-row {
      display: flex;
      justify-content: flex-start;
    }

    .ai-chat-widget__typing-bubble {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 10px 16px;
      border-radius: 16px;
      background: #FFFFFF;
      border: 1px solid #E2EADF;
      box-shadow: 0 4px 12px rgba(45, 90, 39, 0.04);
      max-width: 90%;
    }

    .ai-chat-widget__typing-text {
      font-size: 13px;
      color: #5C705E;
      font-weight: 500;
      transition: opacity 0.2s ease-in-out;
      opacity: 1;
    }

    .ai-chat-widget__typing-dots {
      display: inline-flex;
      align-items: center;
      gap: 3px;
    }

    .ai-chat-widget__typing-dots span {
      width: 5px;
      height: 5px;
      border-radius: 50%;
      background: #2D5A27;
      animation: ai-chat-blink 1.4s infinite ease-in-out;
      display: inline-block;
    }

    .ai-chat-widget__typing-dots span:nth-child(2) { animation-delay: 0.2s; }
    .ai-chat-widget__typing-dots span:nth-child(3) { animation-delay: 0.4s; }

    @keyframes ai-chat-blink {
      0%, 80%, 100% { transform: scale(0.6); opacity: 0.3; }
      40% { transform: scale(1); opacity: 1; }
    }

    .ai-chat-widget__form {
      border-top: 1px solid #e2ebf5;
      padding: 14px;
      background: #fff;
    }

    .ai-chat-widget__composer {
      display: grid;
      grid-template-columns: minmax(0, 1fr) auto;
      gap: 10px;
      align-items: end;
    }

    .ai-chat-widget__textarea {
      resize: none;
      min-height: 46px;
      max-height: 120px;
      border-radius: 18px;
      border-color: #cfdeec;
      background: #fbfdff;
      padding: 11px 13px;
      line-height: 1.55;
    }

    .ai-chat-widget__textarea:focus {
      border-color: #84b89a;
      box-shadow: 0 0 0 0.2rem rgba(74, 140, 97, 0.12);
    }

    .ai-chat-widget__submit {
      border: 0;
      height: 46px;
      min-width: 78px;
      border-radius: 16px;
      background: #2f6a4f;
      color: #fff;
      font-weight: 800;
      padding-inline: 16px;
    }

    .ai-chat-widget__submit:hover {
      background: #24543f;
      color: #fff;
    }

    .ai-chat-widget__submit {
      white-space: nowrap;
    }

    .ai-chat-widget__submit:disabled {
      opacity: 0.7;
      cursor: wait;
    }

    .ai-chat-widget__submit.is-loading::before {
      content: "";
      display: inline-block;
      width: 14px;
      height: 14px;
      border: 2px solid currentColor;
      border-right-color: transparent;
      border-radius: 50%;
      margin-right: 6px;
      vertical-align: -2px;
      animation: ai-chat-submit-spin 0.8s linear infinite;
    }

    @keyframes ai-chat-submit-spin {
      to { transform: rotate(360deg); }
    }

    @media (prefers-reduced-motion: reduce) {
      .ai-chat-widget__submit.is-loading::before {
        animation: none;
      }
    }

    .ai-chat-widget__helper {
      margin-top: 10px;
      color: #64748b;
      font-size: 12px;
      line-height: 1.55;
    }

    @media (max-width: 767.98px) {
      .ai-chat-widget.is-expanded .ai-chat-widget__sidebar {
        width: 100%;
        max-height: min(30%, 180px);
        border-right: 0;
      }

      .ai-chat-widget__sidebar-head {
        padding: 6px 10px;
      }

      .ai-chat-widget__main-content {
        height: auto;
        min-height: 0;
      }

      .ai-chat-widget__body {
        display: flex;
        flex: 1;
        flex-direction: column;
        min-height: 0;
        overflow-y: auto;
        overscroll-behavior: contain;
      }

      .ai-chat-widget__panel-head,
      .ai-chat-widget.is-open.is-expanded .ai-chat-widget__panel-head {
        padding: 8px 10px;
        gap: 6px;
      }

      .ai-chat-widget__form,
      .ai-chat-widget.is-open.is-expanded .ai-chat-widget__form {
        flex-shrink: 0;
        padding: 8px 10px;
      }

      .ai-chat-widget__action-btn {
        min-width: 44px;
        height: 44px;
      }

      .ai-chat-widget__action-btn--expand span {
        display: none;
      }

      .ai-chat-widget.is-open.is-expanded .ai-chat-widget__panel-title {
        font-size: 15px;
      }

      .ai-chat-widget__stream,
      .ai-chat-widget.is-open.is-expanded .ai-chat-widget__stream {
        min-height: 64px;
        padding: 10px;
        overscroll-behavior: contain;
      }

      .ai-chat-widget__textarea {
        font-size: 16px;
        height: 54px;
      }

      .ai-chat-widget__submit {
        min-width: 0;
        max-width: 112px;
        height: auto;
        min-height: 46px;
        white-space: nowrap;
      }

      .ai-chat-widget__bubble-wrap {
        max-width: 100%;
      }

      /* Full-screen sheet on phones. style.css pins the widget with !important
         right/bottom; override them here and keep --chat-keyboard-offset so the
         composer still rides above the on-screen keyboard. */
      .ai-chat-widget.is-open {
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        bottom: var(--chat-keyboard-offset, 0px) !important;
        width: auto !important;
        gap: 0;
        align-items: stretch;
      }

      .ai-chat-widget.is-open .ai-chat-widget__panel,
      .ai-chat-widget.is-open.is-expanded .ai-chat-widget__panel {
        width: 100%;
        height: 100%;
        max-height: none;
        border-radius: 0;
        border: 0;
      }

      .ai-chat-widget__form,
      .ai-chat-widget.is-open.is-expanded .ai-chat-widget__form {
        padding-bottom: calc(8px + env(safe-area-inset-bottom));
      }

      .ai-chat-widget__quick-actions {
        flex-wrap: nowrap;
        overflow-x: auto;
        scrollbar-width: none;
        padding: 10px 10px 2px;
        -webkit-overflow-scrolling: touch;
      }

      .ai-chat-widget__quick-actions::-webkit-scrollbar {
        display: none;
      }

      .ai-chat-widget__quick-chip {
        flex-shrink: 0;
        white-space: nowrap;
      }

      body.has-open-ai-chat {
        overflow: hidden;
      }
    }

    body.has-expanded-ai-chat {
      overflow: hidden !important;
    }

    @media (min-width: 768px) {
    body.has-expanded-ai-chat .site-header {
      position: fixed !important;
      top: 0 !important;
      left: 0 !important;
      right: 0 !important;
      z-index: 2147483647 !important;
      box-shadow: 0 4px 20px rgba(15, 23, 42, 0.08);
      background: #fff;
    }

    body.has-expanded-ai-chat .ai-chat-widget.is-expanded {
      top: var(--site-header-height, 160px) !important;
      height: calc(100vh - var(--site-header-height, 160px)) !important;
      z-index: 2147483646 !important;
      bottom: auto !important;
    }

    body.has-expanded-ai-chat .ai-chat-widget.is-expanded .ai-chat-widget__panel {
      height: 100% !important;
      max-height: calc(100vh - var(--site-header-height, 160px)) !important;
    }
    }

    /* Chat order draft / invoice card */
    .ai-chat-agent-draft-card {
      --dc-green: #2f6a4f;
      --dc-green-dark: #25573f;
      --dc-tint: #f4f8f5;
      --dc-line: #e3ebe6;
      --dc-muted: #5d6f66;
      display: flex;
      flex-direction: column;
      gap: 12px;
      box-sizing: border-box;
      width: 100%;
      max-width: 100%;
      margin: 8px 0;
      padding: 14px;
      background: #fff;
      border: 1px solid var(--dc-line);
      border-radius: 14px;
      box-shadow: 0 2px 10px rgba(31, 45, 39, 0.07);
      color: #1f2d27;
      font-size: 13px;
      line-height: 1.4;
      text-align: left;
    }

    .ai-chat-agent-draft-card[hidden] { display: none; }

    .ai-chat-agent-draft-card * { box-sizing: border-box; }

    .ai-chat-agent-draft-card p,
    .ai-chat-agent-draft-card h4,
    .ai-chat-agent-draft-card h5,
    .ai-chat-agent-draft-card ul {
      margin: 0;
      padding: 0;
    }

    .ai-chat-agent-draft-card__head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 8px;
    }

    .ai-chat-agent-draft-card__head-text { min-width: 0; }

    .ai-chat-agent-draft-card__title {
      font-size: 15px;
      font-weight: 700;
      line-height: 1.3;
      color: #1f2d27;
    }

    .ai-chat-agent-draft-card__sub {
      margin-top: 2px;
      font-size: 12px;
      color: var(--dc-muted);
    }

    .ai-chat-agent-draft-card__countdown {
      flex: none;
      padding: 3px 10px;
      border-radius: 999px;
      background: #e6f1ea;
      color: #1f5a3f;
      font-size: 12px;
      font-weight: 700;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
    }

    .ai-chat-agent-draft-card__countdown:empty { display: none; }
    .ai-chat-agent-draft-card__countdown.is-warn { background: #fff1d6; color: #8a5a00; }
    .ai-chat-agent-draft-card__countdown.is-urgent { background: #fde4e1; color: #b42318; }
    .ai-chat-agent-draft-card__countdown.is-expired { background: #eceff0; color: #4b5a54; }

    .ai-chat-agent-draft-card .ai-chat-agent-draft-card__notice {
      padding: 8px 10px;
      border-radius: 8px;
      background: #eceff0;
      color: #3d4b45;
      font-weight: 600;
    }

    .ai-chat-agent-draft-card__notice[hidden] { display: none; }

    .ai-chat-agent-draft-card__items { list-style: none; }

    .ai-chat-agent-draft-card__item {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 8px 0;
      border-top: 1px solid var(--dc-line);
    }

    .ai-chat-agent-draft-card__item:first-child { border-top: 0; padding-top: 0; }
    .ai-chat-agent-draft-card__item:last-child { padding-bottom: 0; }

    .ai-chat-agent-draft-card__thumb {
      flex: none;
      width: 44px;
      height: 44px;
      border-radius: 10px;
      object-fit: cover;
      background: #edf4ef;
      border: 1px solid var(--dc-line);
    }

    .ai-chat-agent-draft-card__item-info {
      flex: 1 1 auto;
      min-width: 0;
      display: flex;
      flex-direction: column;
      gap: 2px;
    }

    .ai-chat-agent-draft-card__item-name {
      font-weight: 600;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
      overflow-wrap: anywhere;
    }

    .ai-chat-agent-draft-card__item-meta {
      font-size: 12px;
      color: var(--dc-muted);
    }

    .ai-chat-agent-draft-card__item-total {
      flex: none;
      margin-left: auto;
      font-weight: 700;
      white-space: nowrap;
      font-variant-numeric: tabular-nums;
    }

    .ai-chat-agent-draft-card__summary {
      padding: 10px;
      border-radius: 10px;
      background: var(--dc-tint);
      display: flex;
      flex-direction: column;
      gap: 6px;
    }

    .ai-chat-agent-draft-card__row {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 10px;
    }

    .ai-chat-agent-draft-card__row > span:first-child { color: var(--dc-muted); }
    .ai-chat-agent-draft-card__row > :last-child { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .ai-chat-agent-draft-card__row--discount > * { color: #1f6b3f !important; font-weight: 600; }
    .ai-chat-agent-draft-card__row--discount > span:first-child { white-space: normal; overflow-wrap: anywhere; }

    .ai-chat-agent-draft-card__divider {
      height: 1px;
      margin: 2px 0;
      background: #d4e2d9;
    }

    .ai-chat-agent-draft-card__row--total { align-items: center; }
    .ai-chat-agent-draft-card__row--total > span:first-child { color: #1f2d27; font-weight: 700; }
    .ai-chat-agent-draft-card__row--total > strong {
      font-size: 18px;
      font-weight: 800;
      color: var(--dc-green);
    }

    .ai-chat-agent-draft-card__delivery {
      display: flex;
      flex-direction: column;
      gap: 8px;
    }

    .ai-chat-agent-draft-card__info {
      display: flex;
      align-items: flex-start;
      gap: 10px;
    }

    .ai-chat-agent-draft-card__icon {
      flex: none;
      width: 18px;
      height: 18px;
      margin-top: 1px;
      color: var(--dc-green);
    }

    .ai-chat-agent-draft-card__info-body {
      min-width: 0;
      display: flex;
      flex-direction: column;
    }

    .ai-chat-agent-draft-card__info-label { font-size: 11px; color: var(--dc-muted); text-transform: uppercase; letter-spacing: 0.03em; }
    .ai-chat-agent-draft-card__info-value { font-weight: 600; overflow-wrap: anywhere; }
    .ai-chat-agent-draft-card__info-value.is-muted { color: var(--dc-muted); font-weight: 400; }

    .ai-chat-agent-draft-card .ai-chat-agent-draft-card__warning {
      padding: 8px 10px;
      border-radius: 8px;
      border-left: 4px solid #e0a100;
      background: #fff7e6;
      color: #8a5a00;
      font-size: 12.5px;
    }

    .ai-chat-agent-draft-card__error {
      margin: 0;
      color: #b42318;
      font-size: 13px;
      font-weight: 600;
    }

    /* Layout order: errors/warnings above, OTP panel, then the action buttons. */
    .ai-chat-agent-draft-card__otp { order: 1; }
    .ai-chat-agent-draft-card__actions { order: 2; }

    .ai-chat-agent-draft-card__actions {
      display: flex;
      flex-direction: column;
      align-items: stretch;
      gap: 8px;
    }

    .ai-chat-agent-draft-card__btn {
      font: inherit;
      cursor: pointer;
      border: 0;
      transition: background-color 0.15s ease, box-shadow 0.15s ease;
    }

    .ai-chat-agent-draft-card__btn--primary {
      width: 100%;
      min-height: 46px;
      padding: 10px 16px;
      border-radius: 10px;
      background: var(--dc-green);
      color: #fff;
      font-size: 15px;
      font-weight: 700;
      line-height: 1.2;
      box-shadow: 0 2px 6px rgba(47, 106, 79, 0.28);
    }

    .ai-chat-agent-draft-card__btn--primary:hover:not(:disabled) { background: var(--dc-green-dark); }

    .ai-chat-agent-draft-card__btn--primary:disabled {
      background: #d5ddd8;
      color: #5b6862;
      box-shadow: none;
      cursor: not-allowed;
    }

    .ai-chat-agent-draft-card__btn--text {
      align-self: center;
      padding: 8px 14px;
      min-height: 36px;
      background: transparent;
      color: #4b5a54;
      font-size: 13px;
      font-weight: 600;
      border-radius: 8px;
      text-decoration: underline;
      text-underline-offset: 2px;
    }

    .ai-chat-agent-draft-card__btn--text:hover:not(:disabled) { background: #f0f4f2; color: #1f2d27; }
    .ai-chat-agent-draft-card__btn--text:disabled { color: #7a8781; cursor: not-allowed; text-decoration: none; }

    .ai-chat-agent-draft-card__btn:focus-visible,
    .ai-chat-agent-draft-card__otp-input:focus-visible,
    .ai-chat-agent-draft-card__link:focus-visible {
      outline: 3px solid rgba(47, 106, 79, 0.45);
      outline-offset: 2px;
    }

    .ai-chat-agent-draft-card .ai-chat-agent-draft-card__hint {
      margin-top: -2px;
      text-align: center;
      font-size: 12px;
      color: var(--dc-muted);
    }

    .ai-chat-agent-draft-card__otp {
      display: flex;
      flex-direction: column;
      gap: 8px;
      padding: 12px;
      border-radius: 10px;
      background: var(--dc-tint);
      border: 1px solid var(--dc-line);
    }

    .ai-chat-agent-draft-card__otp-title { font-size: 15px; font-weight: 700; text-align: center; }
    .ai-chat-agent-draft-card__otp-hint { text-align: center; color: var(--dc-muted); overflow-wrap: anywhere; }
    .ai-chat-agent-draft-card__otp-status { text-align: center; color: var(--dc-green); font-weight: 600; }
    .ai-chat-agent-draft-card__otp .ai-chat-agent-draft-card__error { text-align: center; }

    .ai-chat-agent-draft-card__otp-input {
      width: 100%;
      padding: 10px;
      border: 1px solid #b9cbc0;
      border-radius: 10px;
      background: #fff;
      color: #1f2d27;
      font: inherit;
      font-size: 22px;
      font-weight: 700;
      letter-spacing: 8px;
      text-align: center;
    }

    .ai-chat-agent-draft-card__otp-input::placeholder {
      font-size: 14px;
      font-weight: 400;
      letter-spacing: 0;
      color: #6b7a73;
    }

    .ai-chat-agent-draft-card__otp-input:disabled { background: #eef2f0; color: #5b6862; }

    /* OTP step: the main confirm button and its hint step aside for the code panel. */
    .ai-chat-agent-draft-card.is-otp > .ai-chat-agent-draft-card__actions > .ai-chat-agent-draft-card__confirm,
    .ai-chat-agent-draft-card.is-otp > .ai-chat-agent-draft-card__actions > .ai-chat-agent-draft-card__hint {
      display: none;
    }

    .ai-chat-agent-draft-card.is-otp > .ai-chat-agent-draft-card__otp { order: 1; }
    .ai-chat-agent-draft-card.is-otp > .ai-chat-agent-draft-card__actions { order: 2; }

    .ai-chat-agent-draft-card.is-expired {
      opacity: 0.72;
    }

    .ai-chat-agent-draft-card.is-expired .ai-chat-agent-draft-card__otp { display: none; }

    .ai-chat-agent-draft-card__success {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 6px;
      text-align: center;
    }

    .ai-chat-agent-draft-card__success-icon {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 48px;
      height: 48px;
      border-radius: 50%;
      background: #e1f1e8;
      color: var(--dc-green);
    }

    .ai-chat-agent-draft-card__success-icon svg { width: 26px; height: 26px; stroke-width: 3; }
    .ai-chat-agent-draft-card__success-title { font-size: 16px; font-weight: 800; color: var(--dc-green); }
    .ai-chat-agent-draft-card__order-id { font-weight: 600; }
    .ai-chat-agent-draft-card__success .ai-chat-agent-draft-card__row { width: 100%; padding: 8px 10px; border-radius: 10px; background: var(--dc-tint); }

    .ai-chat-agent-draft-card__link {
      margin-top: 4px;
      color: var(--dc-green);
      font-weight: 700;
      text-decoration: underline;
      text-underline-offset: 2px;
    }

    .ai-chat-agent-draft-card__link:hover { color: var(--dc-green-dark); }

    .ai-chat-agent-draft-card__note { text-align: center; color: var(--dc-muted); }

    @media (max-width: 360px) {
      .ai-chat-agent-draft-card { padding: 12px; }
      .ai-chat-agent-draft-card__otp-input { letter-spacing: 5px; }
    }

    @media (prefers-reduced-motion: reduce) {
      .ai-chat-agent-draft-card__btn { transition: none; }
    }
  </style>

  <script src="<?= BASE_URL ?>/assets/js/chat-agent-stream.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/chat-agent-stream.js') ?: '1' ?>"></script>
<?php if ($aiLabelScanOn): ?>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/ai-chat-label-scan.css?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/css/ai-chat-label-scan.css') ?: '1' ?>">
  <script src="<?= BASE_URL ?>/assets/js/ai-chat-label-scan.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/public/assets/js/ai-chat-label-scan.js') ?: '1' ?>"></script>
<?php endif; ?>
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      var widget = document.querySelector('[data-ai-chat-widget]');
      if (!widget) {
        return;
      }

      var panel = widget.querySelector('[data-ai-chat-panel]');
      var trigger = widget.querySelector('[data-ai-chat-toggle]');
      var closeButton = widget.querySelector('[data-ai-chat-close]');
      var expandButton = widget.querySelector('[data-ai-chat-expand]');
      var resetButton = widget.querySelector('[data-ai-chat-reset]');
      var stream = widget.querySelector('[data-ai-chat-stream]');
      var welcome = widget.querySelector('[data-ai-chat-welcome]');
      var form = widget.querySelector('[data-ai-chat-form]');
      var input = widget.querySelector('[data-ai-chat-input]');
      var submit = widget.querySelector('[data-ai-chat-submit]');
      var announcer = widget.querySelector('[data-ai-chat-announcer]');
      var synaSurvey = widget.querySelector('[data-syna-survey]');
      var synaSurveyHint = widget.querySelector('[data-syna-survey-hint]');
      var setSynaSurveyVisible = function (visible) {
        if (synaSurvey) synaSurvey.hidden = !visible;
        if (synaSurveyHint) synaSurveyHint.hidden = visible;
      };
      var surveyConversation = 0;
      var resetSynaSurvey = function () {
        surveyConversation++;
        setSynaSurveyVisible(false);
      };
      var showSynaSurvey = function (conversation) {
        if (conversation === surveyConversation) setSynaSurveyVisible(true);
      };
      var status = widget.querySelector('[data-ai-chat-status]');
      var quickPrompts = widget.querySelectorAll('[data-ai-chat-prompt]');

      var thinkingMessages = [
        "Syna đang xem xét thông tin bạn cung cấp...",
        "Syna đang tìm sản phẩm phù hợp với làn da của bạn...",
        "Syna đang đối chiếu thông tin sản phẩm...",
        "Syna đang kiểm tra thành phần...",
        "Syna đang xem xét công dụng sản phẩm...",
        "Syna đang chọn lọc thông tin phù hợp...",
        "Syna đang tổng hợp tư vấn...",
        "Syna đang hoàn thiện gợi ý cho bạn nè..."
      ];
      var loadingInterval = null;
      var currentLoadingTextIndex = 0;
      var agentSendGeneration = 0;
      var toggleProfileBtns = widget.querySelectorAll('[data-ai-chat-toggle-profile]');
      var profileRestrictedBtn = widget.querySelector('[data-ai-chat-profile-restricted]');
      var profileBanner = widget.querySelector('[data-ai-profile-banner]');
      var storageScope = <?= json_encode($aiChatStorageScope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
      var storageKey = 'aiChatMessagesV4:' + storageScope;
      var closeTimer = null;
      var messages = [];
      var defaultBottom = parseFloat(window.getComputedStyle(widget).bottom || '88') || 88;
      var expandedStorageKey = 'aiChatExpandedV4:' + storageScope;
      if (window.SkinSyntaxAgent && widget.dataset.agentV2 === '1') {
        window.SkinSyntaxAgent.configure({
          endpoint: '<?= (defined('BASE_URL') && trim(BASE_URL) !== '') ? rtrim(BASE_URL, '/') . '/index.php?r=ai_chat_agent_stream' : 'index.php?r=ai_chat_agent_stream' ?>',
          confirmEndpoint: '<?= (defined('BASE_URL') && trim(BASE_URL) !== '') ? rtrim(BASE_URL, '/') . '/index.php?r=chat_order_confirm' : 'index.php?r=chat_order_confirm' ?>',
          otpEndpoint: '<?= (defined('BASE_URL') && trim(BASE_URL) !== '') ? rtrim(BASE_URL, '/') . '/index.php?r=chat_order_otp' : 'index.php?r=chat_order_otp' ?>',
          csrf: widget.dataset.chatCsrf || '',
          vnpayHost: widget.dataset.vnpayHost || ''
        });
      }

      var activeConversationId = null;
      var conversationLoadGeneration = 0;
      var sidebar = widget.querySelector('[data-ai-chat-sidebar]');
      var historyList = widget.querySelector('[data-ai-history-list]');
      var newChatBtn = widget.querySelector('[data-ai-new-chat]');
      var userLoggedIn = <?= json_encode(!empty($_SESSION['user'])) ?>;

      var conversationsRequestSeq = 0;
      var loadConversations = function () {
        if (!userLoggedIn || !historyList) return;
        // Chỉ hiện "Đang tải" ở lần đầu; các lần sau làm mới ngầm, giữ nguyên danh sách cũ.
        var hasItems = !!historyList.querySelector('.ai-chat-widget__history-item');
        if (!hasItems) {
          historyList.innerHTML = '<div class="ai-chat-widget__history-loading">Đang tải lịch sử...</div>';
        }
        var requestSeq = ++conversationsRequestSeq;

        fetch('index.php?r=ai_chat_get_conversations')
          .then(function(res) { return res.json(); })
          .then(function(data) {
            if (requestSeq !== conversationsRequestSeq) return;
            if (data.ok && data.conversations) {
              renderConversationList(data.conversations);
            } else if (!hasItems) {
              historyList.innerHTML = '<div class="ai-chat-widget__history-empty">Không thể tải lịch sử</div>';
            }
          })
          .catch(function() {
            if (requestSeq !== conversationsRequestSeq || hasItems) return;
            historyList.innerHTML = '<div class="ai-chat-widget__history-empty">Không thể tải lịch sử</div>';
          });
      };

      // Hiện ngay hội thoại vừa tạo ở đầu danh sách, không chờ tải lại.
      var addPendingConversation = function (convId, firstMessage) {
        if (!userLoggedIn || !historyList || !convId) return;
        if (historyList.querySelector('[data-conv-id="' + String(convId).replace(/"/g, '') + '"]')) return;
        var title = String(firstMessage || '').trim();
        if (title.length > 50) title = title.slice(0, 50) + '...';
        if (!title) title = 'Cuộc trò chuyện mới';
        var placeholder = historyList.querySelector('.ai-chat-widget__history-loading, .ai-chat-widget__history-empty');
        if (placeholder) placeholder.remove();
        historyList.querySelectorAll('.ai-chat-widget__history-item.is-active').forEach(function (item) {
          item.classList.remove('is-active');
        });
        var item = document.createElement('div');
        item.className = 'ai-chat-widget__history-item is-active';
        item.setAttribute('data-conv-id', convId);
        item.innerHTML = '<div class="ai-chat-widget__history-info">'
          + '<span class="ai-chat-widget__history-title">' + escapeHtml(title) + '</span>'
          + '<span class="ai-chat-widget__history-preview">Đang trả lời...</span>'
          + '</div>';
        item.addEventListener('click', function () { selectConversation(convId); });
        historyList.insertBefore(item, historyList.firstChild);
      };

      var renderConversationList = function (conversations) {
        if (!historyList) return;
        if (conversations.length === 0) {
          historyList.innerHTML = '<div class="ai-chat-widget__history-empty">Chưa có cuộc trò chuyện nào</div>';
          return;
        }
        
        var html = conversations.map(function (c) {
          var activeClass = (activeConversationId === c.id) ? ' is-active' : '';
          var title = escapeHtml(c.title);
          var preview = escapeHtml(c.last_message_preview || 'Chưa có tin nhắn');
          
          return '<div class="ai-chat-widget__history-item' + activeClass + '" data-conv-id="' + c.id + '">'
            + '<div class="ai-chat-widget__history-info">'
            + '<span class="ai-chat-widget__history-title">' + title + '</span>'
            + '<span class="ai-chat-widget__history-preview">' + preview + '</span>'
            + '</div>'
            + '<button type="button" class="ai-chat-widget__history-delete-btn" data-delete-conv-id="' + c.id + '" title="Xóa">'
            + '<i class="fa-solid fa-trash-can"></i>'
            + '</button>'
            + '</div>';
        }).join('');
        
        historyList.innerHTML = html;
        
        var items = historyList.querySelectorAll('.ai-chat-widget__history-item');
        items.forEach(function (item) {
          item.addEventListener('click', function (e) {
            if (e.target.closest('.ai-chat-widget__history-delete-btn')) return;
            var convId = this.getAttribute('data-conv-id');
            selectConversation(convId);
          });
        });
        
        var deleteBtns = historyList.querySelectorAll('.ai-chat-widget__history-delete-btn');
        deleteBtns.forEach(function (btn) {
          btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var convId = this.getAttribute('data-delete-conv-id');
            if (confirm('Bạn có chắc chắn muốn xóa cuộc trò chuyện này?')) {
              deleteConversation(convId);
            }
          });
        });
      };

      var selectConversation = function (convId) {
        resetSynaSurvey();
        var loadGeneration = ++conversationLoadGeneration;
        agentSendGeneration += 1;
        if (window.SkinSyntaxAgent && typeof window.SkinSyntaxAgent.abort === 'function') window.SkinSyntaxAgent.abort();
        if (loadingInterval) { clearInterval(loadingInterval); loadingInterval = null; }
        setLoading(false);
        activeConversationId = convId;
        try {
          window.sessionStorage.setItem('aiChatActiveConversationIdV4:' + storageScope, convId);
        } catch (e) {}
        
        var items = historyList.querySelectorAll('.ai-chat-widget__history-item');
        items.forEach(function (item) {
          if (item.getAttribute('data-conv-id') === convId) {
            item.classList.add('is-active');
          } else {
            item.classList.remove('is-active');
          }
        });
        
        stream.innerHTML = '<div style="text-align:center; padding:20px; color:#757575;">Đang tải cuộc trò chuyện...</div>';
        if (welcome) welcome.hidden = true;
        
        fetch('index.php?r=ai_chat_get_messages&conversation_id=' + encodeURIComponent(convId), { cache: 'no-store' })
          .then(function(res) { return res.json(); })
          .then(function(data) {
            if (loadGeneration !== conversationLoadGeneration || activeConversationId !== convId) return;
            if (data.ok && data.conversation) {
              messages = data.conversation.messages.map(function(m, idx) {
                var item = {
                  role: m.role,
                  content: m.content,
                  products: m.products,
                  conflicts: m.conflicts,
                  draftRef: m.agent_ui && m.agent_ui.kind === 'draft_card' && m.agent_ui.payload
                    && /^[a-f0-9]{32}$/.test(m.agent_ui.payload.draft_id || '') ? m.agent_ui.payload.draft_id : null
                };
                // Tin quét nhãn: dựng lại thẻ từ kết quả đã lưu; ảnh không lưu nên chỉ hiện ghi chú
                if (m.label_scan && typeof m.label_scan === 'object') {
                  item.labelScan = m.label_scan;
                  item.id = 'h-' + convId + '-' + idx;
                }
                if (m.label_thumb) {
                  item.labelThumb = true;
                  item.id = 'h-' + convId + '-' + idx;
                }
                return item;
              });
              saveMessages();
              renderMessages();
              scrollToBottom();
              // Committed orders outlive the temporary draft. Restore all recent
              // confirmations in one owner-checked batch; only the latest open
              // draft can offer another confirmation action.
              var references=Array.from(new Set(messages.filter(function(m){return m.role==='assistant' && m.draftRef;}).map(function(m){return m.draftRef;}))).slice(-50);
              var latestRef=references[references.length-1];
              if (references.length) {
                fetch('index.php?r=chat_order_draft&'+(references.length===1?'draft_id=':'draft_ids=') + encodeURIComponent(references.join(',')), { cache: 'no-store' })
                  .then(function (res) { return res.json().then(function(body){body.http_status=res.status;return body;}); })
                  .then(function (result) {
                    if (loadGeneration !== conversationLoadGeneration || activeConversationId !== convId) return;
                    var statuses=result.results || {};
                    if(references.length===1)statuses[latestRef]=result;
                    messages.forEach(function(message){
                      var status=statuses[message.draftRef];if(!status)return;
                      if(status.ok && status.status==='created' && status.receipt && status.receipt.draft_id===message.draftRef){
                        message.content='Đã tạo thành công đơn hàng #'+status.receipt.order_id+'. Bạn có thể theo dõi đơn hàng bên dưới.';
                        message.agentUi={kind:'order_created',payload:status.receipt,messageId:'history-draft:'+message.draftRef};
                      }else if(message.draftRef===latestRef){
                        if(status.ok && status.card && status.card.draft_id===latestRef)message.agentUi={kind:'draft_card',payload:status.card,messageId:'history-draft:'+latestRef};
                        else if(result.http_status===404 || result.http_status===410 || (result.results && status.error==='Not found'))message.content+='\nĐơn nháp này không còn khả dụng. Bạn có thể nhờ Syna chuẩn bị lại.';
                      }
                    });
                    saveMessages();
                    renderMessages();
                  })
                  .catch(function () {});
              }
            } else {
              stream.innerHTML = '<div style="text-align:center; padding:20px; color:#f43f5e;">Lỗi tải cuộc trò chuyện</div>';
            }
          })
          .catch(function() {
            if (loadGeneration !== conversationLoadGeneration || activeConversationId !== convId) return;
            stream.innerHTML = '<div style="text-align:center; padding:20px; color:#f43f5e;">Lỗi kết nối tải cuộc trò chuyện</div>';
          });
      };

      var deleteConversation = function (convId) {
        fetch('index.php?r=ai_chat_delete_conversation&conversation_id=' + encodeURIComponent(convId), {
          method: 'POST'
        })
          .then(function(res) { return res.json(); })
          .then(function(data) {
            if (data.ok) {
              if (activeConversationId === convId) {
                resetSynaSurvey();
                activeConversationId = null;
                messages = [];
                renderMessages();
              }
              loadConversations();
            } else {
              alert('Không thể xóa cuộc trò chuyện: ' + (data.message || 'Lỗi không xác định'));
            }
          })
          .catch(function() {
            alert('Lỗi kết nối khi xóa cuộc trò chuyện');
          });
      };

      var escapeHtml = function (value) {
        return String(value || '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#39;');
      };

      var normalizeMarkdown = function (value) {
        var normalized = String(value || '');

        // The model sometimes escapes Markdown punctuation or closes a
        // product title containing a variant such as "[Mini]" one bracket
        // too late. Normalize both forms before HTML escaping/parsing.
        normalized = normalized.replace(/\*\*\[([^\]\r\n]+)\]\s+([^\]\r\n]+)\]\\?\(([^)\r\n]+)\\?\)\*\*/g, '**[[$1] $2]($3)**');
        normalized = normalized.replace(/\[((?:\[[^\]\r\n]+\]\s*)?[^\]\r\n]+)\]\\?\(([^)\r\n]+)\\?\)/g, '[$1]($2)');
        normalized = normalized.replace(/\\([\\[\]()_*`#&])/g, '$1');
        return normalized;
      };

      var safeMarkdownHref = function (value) {
        var href = String(value || '').replace(/&amp;/g, '&').trim();
        if (/^(?:quicksend|livepick):\S.*$/i.test(href)) {
          return escapeHtml(href);
        }
        if (/^(?:https?:\/\/|\/|\.\/|\?|#|index\.php(?:\?|$))/i.test(href)) {
          return escapeHtml(href);
        }
        return '#';
      };

      var formatMarkdown = function (text) {
        var safe = escapeHtml(normalizeMarkdown(text));
        // headers
        safe = safe.replace(/^####\s+(.+)$/gm, '<h4>$1</h4>');
        safe = safe.replace(/^###\s+(.+)$/gm, '<h3>$1</h3>');
        safe = safe.replace(/^##\s+(.+)$/gm, '<h2>$1</h2>');
        safe = safe.replace(/^#\s+(.+)$/gm, '<h1>$1</h1>');

        // Parse links before bold/italic so labels such as
        // [**[Mini] Serum...**](index.php?...), which are common in the
        // catalog, do not get broken by the nested variant brackets.
        var linkLabelPattern = '((?:\\*\\*|__)?(?:\\[[^\\]]+\\]\\s*)?[^\\]]+)';
        // quicksend links
        safe = safe.replace(new RegExp('\\[' + linkLabelPattern + '\\]\\(((?:quicksend|livepick):[^)]+)\\)', 'g'), function (_, label, url) {
          return '<a href="' + safeMarkdownHref(url) + '" class="ai-chat-quick-btn" style="display:inline-block; border: 1px solid #183B2B; color: #183B2B; background: #EBF2EE; border-radius: 16px; padding: 4px 12px; margin: 4px 2px; text-decoration: none; font-size: 12px; font-weight: 600; transition: all 0.2s;">' + label + '</a>';
        });
        // links
        safe = safe.replace(new RegExp('\\[' + linkLabelPattern + '\\]\\(([^)]+)\\)', 'g'), function (_, label, url) {
          return '<a href="' + safeMarkdownHref(url) + '" class="ai-chat-widget__inline-link">' + label + '</a>';
        });

        // bold + italic
        safe = safe.replace(/\*\*\*(.+?)\*\*\*/g, '<strong><em>$1</em></strong>');
        safe = safe.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
        safe = safe.replace(/\*(.+?)\*/g, '<em>$1</em>');
        // inline code
        safe = safe.replace(/`([^`]+)`/g, '<code>$1</code>');
        // hr
        safe = safe.replace(/^---$/gm, '<hr>');
        // unordered list items
        safe = safe.replace(/^[\*\-]\s+(.+)$/gm, '<li>$1</li>');
        // numbered list items
        safe = safe.replace(/^\d+\.\s+(.+)$/gm, '<li>$1</li>');
        // Block markup must stay outside paragraphs. Turning its source
        // newlines into <br> created blank rows between every list item.
        var blocks=[],paragraph=[],list=[];
        var flushParagraph=function(){if(paragraph.length){blocks.push('<p>'+paragraph.join('<br>')+'</p>');paragraph=[];}};
        var flushList=function(){if(list.length){blocks.push('<ul>'+list.join('')+'</ul>');list=[];}};
        safe.split(/\r?\n/).forEach(function(line){
          line=line.trim();
          if(/^<li>.*<\/li>$/.test(line)){flushParagraph();list.push(line);return;}
          if(!line){flushParagraph();return;}
          flushList();
          if(/^<(?:h[1-4]|hr)(?:>|\s)/.test(line)){flushParagraph();blocks.push(line);}
          else paragraph.push(line);
        });
        flushParagraph();flushList();
        return blocks.join('');
      };

      var scrollToBottom = function () {
        if (!stream) {
          return;
        }
        // One answer can span several assistant rows (text, then product cards).
        // Typing bubbles use the separate __typing-row class, so assistant rows
        // at the end are a finished answer. When that answer is taller than the
        // viewport, show where it begins instead of its end.
        var firstAnswerRow = null;
        var row = stream.lastElementChild;
        while (row && row.classList.contains('ai-chat-widget__bubble-row--assistant')) {
          firstAnswerRow = row;
          row = row.previousElementSibling;
        }
        if (firstAnswerRow) {
          var offset = firstAnswerRow.getBoundingClientRect().top - stream.getBoundingClientRect().top;
          var answerHeight = stream.scrollHeight - (stream.scrollTop + offset);
          if (answerHeight > stream.clientHeight) {
            stream.scrollTop = Math.max(0, stream.scrollTop + offset - 8);
            return;
          }
        }
        stream.scrollTop = stream.scrollHeight;
      };

      var syncLayout = function () {
        var isMobile = window.matchMedia('(max-width: 767.98px)').matches;
        if (panel) {
          if (isMobile) {
            panel.style.removeProperty('max-height');
            return;
          }
          var isExpanded = widget.classList.contains('is-expanded');
          var availableHeight = Math.max(300, window.innerHeight - 48);
          var maxHeightLimit = isExpanded ? 1200 : 620;
          panel.style.maxHeight = Math.min(maxHeightLimit, availableHeight) + 'px';
        }
      };

      var currencyFormatter = new Intl.NumberFormat('vi-VN');

      var renderMetaBlock = function (title, items) {
        if (!Array.isArray(items) || !items.length) {
          return '';
        }
        return '<div class="ai-chat-widget__meta-block">'
          + '<div class="ai-chat-widget__meta-title">' + escapeHtml(title) + '</div>'
          + '<div class="ai-chat-widget__meta-list">' + items.map(function (item) {
            return '<div>' + item + '</div>';
          }).join('') + '</div>'
          + '</div>';
      };

      var renderConflictCards = function (items) {
        if (!Array.isArray(items) || !items.length) {
          return [];
        }

        return items.map(function (conflict) {
          var title = escapeHtml((conflict.product_a || '') + ' + ' + (conflict.product_b || ''));
          var warning = escapeHtml(conflict.warning || 'Có xung đột cần lưu ý.');
          var recommendation = escapeHtml(conflict.recommendation || 'Nên tách buổi dùng hoặc giảm tần suất khi phối hợp.');
          return '<div class="ai-chat-widget__meta-card ai-chat-widget__meta-card--warning">'
            + '<div class="ai-chat-widget__meta-card-title">' + title + '</div>'
            + '<div class="ai-chat-widget__meta-card-subtitle">' + warning + '</div>'
            + '<div class="ai-chat-widget__meta-card-subtitle">Gợi ý: ' + recommendation + '</div>'
            + '</div>';
        });
      };

      var renderProductCards = function (items) {
        if (!Array.isArray(items) || !items.length) {
          return [];
        }

        var summarizeText = function (value, maxLength) {
          var text = String(value || '').replace(/\s+/g, ' ').trim();
          if (text === '') {
            return 'Mình sẽ giải thích kỹ hơn nếu bạn muốn so sánh sản phẩm này.';
          }

          if (text.length <= maxLength) {
            return text;
          }

          return text.slice(0, maxLength).replace(/[\s,;:.!?-]+$/g, '') + '...';
        };

        return items.map(function (product) {
          var title = escapeHtml(product.name || 'Sản phẩm liên quan');
          var brand = escapeHtml(product.brand || 'Chưa rõ thương hiệu');
          var rawSummary = product.summary || product.short_description || product.description || product.ingredients || '';
          
          var fullDescription = escapeHtml(rawSummary);
          var shortDescription = escapeHtml(summarizeText(rawSummary, 120));
          
          var descriptionBlock = '';
          if (rawSummary.length > 120) {
              var uniqueId = 'ai-product-desc-' + Math.random().toString(36).substring(2, 9);
              descriptionBlock = '<div class="ai-chat-widget__meta-card-subtitle" title="Nhấp để xem thêm/thu gọn" style="cursor: pointer;" onclick="var s=document.getElementById(\'' + uniqueId + '-short\'), f=document.getElementById(\'' + uniqueId + '-full\'); if(s.hidden){ s.hidden=false; f.hidden=true; } else { s.hidden=true; f.hidden=false; }">'
                + '<span id="' + uniqueId + '-short">' + shortDescription + ' <span style="color:#2c6a4a; font-weight:800; font-size:11px; white-space:nowrap;">[Xem thêm]</span></span>'
                + '<span id="' + uniqueId + '-full" hidden>' + fullDescription + ' <span style="color:#2c6a4a; font-weight:800; font-size:11px; white-space:nowrap;">[Thu gọn]</span></span>'
                + '</div>';
          } else {
              descriptionBlock = '<div class="ai-chat-widget__meta-card-subtitle">' + shortDescription + '</div>';
          }

          var price = product.price ? '<div class="ai-chat-widget__meta-card-pricechip">' + escapeHtml(currencyFormatter.format(product.price) + ' đ') + '</div>' : '';
          var imageUrl = String(product.image_url || '').trim();
          var detailUrl = String(product.detail_url || '').trim();
          var linkId = 'ai-product-link-' + String(product.id || title).replace(/[^a-zA-Z0-9_-]/g, '-');
          var fallbackImage = 'data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2292%22 height=%2292%22 viewBox=%220 0 92 92%22%3E%3Crect width=%2292%22 height=%2292%22 rx=%2214%22 fill=%22%23edf4ef%22/%3E%3Cpath d=%22M27 60l13-15 9 10 8-9 8 14H27z%22 fill=%22%2396aca0%22/%3E%3Ccircle cx=%2236%22 cy=%2233%22 r=%226%22 fill=%22%23bfd0c5%22/%3E%3C/svg%3E';
          var imageCore = imageUrl !== ''
            ? '<div class="ai-chat-widget__meta-card-image"><img src="' + escapeHtml(imageUrl) + '" alt="' + title + '" loading="lazy" onerror="this.onerror=null;this.src=\'' + fallbackImage + '\';"></div>'
            : '<div class="ai-chat-widget__meta-card-image"><img src="' + fallbackImage + '" alt="' + title + '" loading="lazy"></div>';
          var image = detailUrl !== ''
            ? '<a href="' + escapeHtml(detailUrl) + '" class="ai-chat-widget__meta-card-thumb-link">' + imageCore + '</a>'
            : imageCore;
            
          var cartAction = (detailUrl !== '' && product.id)
            ? '<button type="button" class="ai-chat-widget__meta-card-btn ai-chat-widget__meta-card-btn--cart" data-ai-add-cart="' + escapeHtml(product.id) + '">'
              + '<i class="fa-solid fa-cart-plus"></i> Thêm vào giỏ hàng'
              + '</button>'
            : '';
            
          var detailAction = detailUrl !== ''
            ? '<a href="' + escapeHtml(detailUrl) + '" class="ai-chat-widget__meta-card-btn ai-chat-widget__meta-card-btn--detail">'
              + '<i class="fa-solid fa-circle-info"></i> Xem chi tiết'
              + '</a>'
            : '';
            
          var askMoreAction = product.name
            ? '<button type="button" class="ai-chat-widget__meta-card-btn ai-chat-widget__meta-card-btn--ask" data-ai-ask-more="' + escapeHtml(product.name) + '" data-ai-ask-more-id="' + escapeHtml(product.id || '') + '">'
              + '<i class="fa-solid fa-comment-dots"></i> Hỏi kỹ hơn'
              + '</button>'
            : '';
            
          var toggleAction = detailUrl !== ''
            ? '<button type="button" class="ai-chat-widget__meta-card-toggle" data-ai-product-link-toggle data-target="' + escapeHtml(linkId) + '">Hiện link</button>'
            : '';
            
          var linkBlock = detailUrl !== ''
            ? '<div class="ai-chat-widget__meta-card-url" id="' + escapeHtml(linkId) + '" hidden>' + escapeHtml(detailUrl) + '</div>'
            : '';
          var titleBlock = detailUrl !== ''
            ? '<a href="' + escapeHtml(detailUrl) + '" class="ai-chat-widget__meta-card-title-link"><div class="ai-chat-widget__meta-card-title">' + title + '</div></a>'
            : '<div class="ai-chat-widget__meta-card-title">' + title + '</div>';

          return '<div class="ai-chat-widget__meta-card">'
            + '<div class="ai-chat-widget__meta-card-product">'
            + image
            + '<div class="ai-chat-widget__meta-card-body">'
            + titleBlock
            + '<div class="ai-chat-widget__meta-card-subtitle">' + brand + '</div>'
            + descriptionBlock
            + '<div class="ai-chat-widget__meta-card-actions">' + price + cartAction + detailAction + askMoreAction + toggleAction + '</div>'
            + linkBlock
            + '</div>'
            + '</div>'
            + '</div>';
        });
      };

      var updateStatus = function () {
        if (!status) {
          return;
        }

        status.innerHTML = '<span class="ai-chat-widget__status-dot"></span> Tư vấn da · Đã kết nối';
        status.classList.remove('is-fallback');
      };

      var renderMessages = function () {
        if (!stream) {
          return;
        }

        var html = '';
        if (messages.length === 0) {
          stream.innerHTML = welcome ? welcome.outerHTML : '';
          if (window.SkinSyntaxAgent && typeof window.SkinSyntaxAgent.cleanupDraftCards === 'function') {
            window.SkinSyntaxAgent.cleanupDraftCards(stream);
          }
          welcome = stream.querySelector('[data-ai-chat-welcome]');
          if (welcome) {
            welcome.hidden = false;
          }
          updateStatus();
          scrollToBottom();
          return;
        }

        if (welcome) {
          welcome.hidden = true;
        }

        // Older saved turns stored the clarification as a second assistant message.
        messages = messages.reduce(function (items, message) {
          var previous = items[items.length - 1];
          var question = message.agentUi && message.agentUi.kind === 'clarify'
            ? String((message.agentUi.payload || {}).question || '').trim() : '';
          if (question && !String(message.content || '').trim() && previous &&
              previous.role === 'assistant' && String(previous.content || '').trim() === question) {
            previous.agentUi = message.agentUi;
          } else {
            items.push(message);
          }
          return items;
        }, []);

        html = messages.map(function (message) {
          if (message.typing) {
            var initialText = thinkingMessages[currentLoadingTextIndex] || thinkingMessages[0];
            return '<div class="ai-chat-widget__typing-row">'
              + '<div class="ai-chat-widget__typing-bubble">'
              + '<span class="ai-chat-widget__typing-text" data-ai-typing-text>' + (message.typingText ? escapeHtml(message.typingText) : initialText) + '</span>'
              + '<span class="ai-chat-widget__typing-dots">'
              + '<span></span><span></span><span></span>'
              + '</span>'
              + '</div></div>';
          }

          var isUser = message.role === 'user';
          var meta = '';
          var contentPrefix = '';
          var contentSuffix = '';
          var agentUiHtml = '';
          if (!isUser) {
            var conflictCards = renderConflictCards(message.conflicts || []);
            var productCards = renderProductCards(message.products || []);
            meta += renderMetaBlock('Conflict Detection', conflictCards);
            if (productCards.length) {
              contentSuffix += '<div class="ai-chat-widget__product-group">' + productCards.join('') + '</div>';
            }
            if (message.commerce && window.SkinSyntaxPurchase) {
              contentSuffix += '<div class="ai-chat-widget__commerce-card" data-ai-commerce-card></div>';
            }
            if (message.labelScan && window.SkinSyntaxLabelScan) {
              contentSuffix += window.SkinSyntaxLabelScan.renderCard(message.labelScan, message.id, message.labelScanState);
            }
            if (message.agentUi) {
              agentUiHtml = '<div data-ai-agent-ui></div>';
            }

          }

          if (isUser && message.labelThumb && window.SkinSyntaxLabelScan) {
            contentPrefix += window.SkinSyntaxLabelScan.thumbHtml(message.id);
          }

          if (!isUser && !String(message.content || '').trim() && !contentPrefix && !contentSuffix && !meta && !agentUiHtml) {
            return '';
          }

          var supportContent = message.content;
          if (!isUser && message.intent_mode === 'STORE_SUPPORT') {
            var chipHtml = '';
            var sourceHtml = '';
            supportContent = String(supportContent || '').replace(/\[([^\]\r\n]+)\]\((quicksend:[^)\r\n]+)\)/g, function (_, label, url) {
              chipHtml += '<a href="' + escapeHtml(url) + '" class="ai-chat-quick-btn">' + escapeHtml(label) + '</a>';
              return '';
            });
            if (chipHtml !== '') {
              supportContent = supportContent.replace(/\n[^\n]{0,60}:[ \t]*$/, '');
            }
            supportContent = supportContent.replace(/^[ \t]*Nguồn:[ \t]*(.+)$/gm, function (_, rest) {
              sourceHtml += '<div class="ai-chat-widget__source">📄 Nguồn: ' + formatMarkdown(rest).replace(/^<p>|<\/p>$/g, '') + '</div>';
              return '';
            });
            contentPrefix += '<div class="ai-chat-widget__official">📘 Thông tin chính thức của SkinSyntax</div>';
            contentSuffix = sourceHtml + (chipHtml !== '' ? '<div class="ai-chat-widget__chip-row">' + chipHtml + '</div>' : '') + contentSuffix;
          }
          var formattedContent = isUser ? escapeHtml(message.content) : (message.labelScan ? '<p>' + escapeHtml(message.content) + '</p>' : formatMarkdown(supportContent));
          var mascotImgUrl = <?= json_encode(BASE_URL . '/assets/images/syna-chat-144.png') ?>;
          var avatar = isUser
            ? ''
            : '<div class="ai-chat-widget__bubble-avatar" aria-hidden="true" style="overflow:hidden;border-radius:10px;"><img src="' + mascotImgUrl + '" alt="SYNA Mascot" style="width:100%;height:100%;object-fit:cover;"></div>';

          return '<div class="ai-chat-widget__bubble-row ' + (isUser ? 'ai-chat-widget__bubble-row--user' : 'ai-chat-widget__bubble-row--assistant') + '">' 
            + '<div class="ai-chat-widget__bubble-wrap">'
            + avatar
            + '<div class="ai-chat-widget__bubble ' + (isUser ? 'ai-chat-widget__bubble--user' : 'ai-chat-widget__bubble--assistant') + '">' 
            + contentPrefix
            + '<div class="ai-chat-widget__bubble-text">' + formattedContent + '</div>'
            + agentUiHtml
            + contentSuffix
            + meta
            + '</div>'
            + '</div>'
            + '</div>';
        }).join('');

        stream.innerHTML = (welcome ? welcome.outerHTML : '') + html;
        if (window.SkinSyntaxAgent && typeof window.SkinSyntaxAgent.cleanupDraftCards === 'function') {
          window.SkinSyntaxAgent.cleanupDraftCards(stream);
        }
        welcome = stream.querySelector('[data-ai-chat-welcome]');
        if (welcome) {
          welcome.hidden = messages.length > 0;
        }
        if (window.SkinSyntaxAgent) {
          var agentUiMessages = messages.filter(function (item) { return item.role !== 'user' && item.agentUi; });
          stream.querySelectorAll('[data-ai-agent-ui]').forEach(function (target, index) {
            var item = agentUiMessages[index];
            if (item) window.SkinSyntaxAgent.renderUi(item.agentUi, target, {
              onSend: sendMessage,
              questionHandled: item.agentUi.kind === 'clarify' &&
                String((item.agentUi.payload || {}).question || '').trim() !== '' &&
                String(item.content || '').trim() === String((item.agentUi.payload || {}).question || '').trim()
            });
          });
        }
        updateStatus();
        if (window.SkinSyntaxPurchase) {
          var commerceMessages = messages.filter(function (item) { return item.role !== 'user' && item.commerce; });
          stream.querySelectorAll('[data-ai-commerce-card]').forEach(function (target, index) {
            var commerce = commerceMessages[index] ? commerceMessages[index].commerce : null;
            if (!commerce) return;
            target.innerHTML = window.SkinSyntaxPurchase.render(commerce);
          });
        }
        scrollToBottom();
      };

      var saveMessages = function () {
        try {
          var persistable = messages.slice(-12).filter(function (item) {
            return !item || item.typing !== true;
          }).map(function (item) {
            if (item && item.agentUi && (item.agentUi.kind === 'draft_card' || item.agentUi.kind === 'order_created')) {
              return { role: 'assistant', content: item.content || 'Đơn nháp', draftRef: item.agentUi.payload && item.agentUi.payload.draft_id };
            }
            return item;
          });
          window.sessionStorage.setItem(storageKey, JSON.stringify(persistable));
        } catch (error) {
        }
      };

      var clearMessages = function () {
        messages = [];
        try {
          window.sessionStorage.removeItem(storageKey);
        } catch (error) {
        }
        renderMessages();
        if (input) {
          input.value = '';
          input.style.height = 'auto';
        }
      };

      var addMessage = function (message) {
        messages.push(message);
        saveMessages();
        renderMessages();
      };

      var announcePending = false;
      var announceLatestAnswer = function () {
        if (!announcer) {
          return;
        }
        // Read every assistant message since the user's last question: an answer
        // may end with a product-card message that has no text of its own.
        var parts = [];
        for (var i = messages.length - 1; i >= 0; i--) {
          var item = messages[i];
          if (!item || item.role === 'user') {
            break;
          }
          if (item.role === 'assistant' && item.typing !== true && item.content) {
            parts.unshift(String(item.content));
          }
        }
        var plain = parts.join(' ')
          .replace(/<[^>]*>/g, ' ')
          .replace(/[*_`#>]+/g, '')
          .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
          .replace(/\s+/g, ' ')
          .trim();
        if (!plain) {
          return;
        }
        announcer.textContent = 'Syna trả lời: ' + plain.slice(0, 300);
      };

      var setLoading = function (loading) {
        if (loading) {
          announcePending = true;
        } else if (announcePending) {
          announcePending = false;
          announceLatestAnswer();
        }
        if (submit) {
          submit.disabled = loading;
          submit.textContent = 'Gửi';
          submit.classList.toggle('is-loading', !!loading);
          if (loading) {
            submit.setAttribute('aria-busy', 'true');
          } else {
            submit.removeAttribute('aria-busy');
          }
        }
      };

      var syncExpandedState = function () {
        if (widget.classList.contains('is-expanded') && !widget.classList.contains('is-open')) {
          widget.classList.remove('is-expanded');
        }
        var expanded = widget.classList.contains('is-expanded');
        if (expanded && widget.classList.contains('is-open')) {
          var header = document.querySelector('.site-header');
          var headerHeight = header ? header.offsetHeight : 160;
          document.documentElement.style.setProperty('--site-header-height', headerHeight + 'px');
          document.body.classList.add('has-expanded-ai-chat');
        } else {
          document.body.classList.remove('has-expanded-ai-chat');
        }
        if (expandButton) {
          expandButton.setAttribute('aria-pressed', expanded ? 'true' : 'false');
          var textSpan = expandButton.querySelector('span');
          var icon = expandButton.querySelector('i');
          if (expanded) {
             if(icon) icon.className = 'fa-solid fa-compress';
             if(textSpan) textSpan.textContent = 'Thu nhỏ';
          } else {
             if(icon) icon.className = 'fa-solid fa-expand';
             if(textSpan) textSpan.textContent = 'Phóng to';
          }
        }
        try {
          window.sessionStorage.setItem(expandedStorageKey, expanded ? '1' : '0');
        } catch (error) {
        }
      };

      var openWidget = function () {
        if (!panel || !trigger) {
          return;
        }
        if (closeTimer) {
          window.clearTimeout(closeTimer);
          closeTimer = null;
        }
        // sendMessage cũng gọi openWidget; chỉ tải lịch sử khi thật sự mở panel.
        var wasOpen = widget.classList.contains('is-open') && !panel.hidden;
        panel.hidden = false;
        window.requestAnimationFrame(function () {
          syncLayout();
          trigger.setAttribute('aria-expanded', 'true');
          widget.classList.add('is-open');
          document.body.classList.add('has-open-ai-chat');
          document.dispatchEvent(new CustomEvent('skinsyntax:syna-chat-opened'));
          if (window.sessionStorage.getItem(expandedStorageKey) === '1') {
            widget.classList.add('is-expanded');
          }
          if (userLoggedIn && !wasOpen) {
            loadConversations();
          }
          if (input && window.matchMedia('(min-width: 768px)').matches) {
            input.focus();
          }
          scrollToBottom();
        });
      };

      var closeWidget = function () {
        if (!panel || !trigger) {
          return;
        }
        agentSendGeneration += 1;
        if (window.SkinSyntaxAgent && typeof window.SkinSyntaxAgent.abort === 'function') {
          window.SkinSyntaxAgent.abort();
        }
        messages = messages.filter(function (item) { return !item || item.typing !== true; });
        saveMessages();
        if (loadingInterval) {
          clearInterval(loadingInterval);
          loadingInterval = null;
        }
        setLoading(false);
        trigger.setAttribute('aria-expanded', 'false');
        widget.classList.remove('is-open');
        document.body.classList.remove('has-open-ai-chat');

        // Đảm bảo gỡ bỏ trạng thái phóng to khi đóng widget toàn màn hình
        if (widget.classList.contains('is-expanded')) {
          widget.classList.remove('is-expanded');
          syncExpandedState();
        }

        if (closeTimer) {
          window.clearTimeout(closeTimer);
        }
        closeTimer = window.setTimeout(function () {
          panel.hidden = true;
          closeTimer = null;
        }, 280);
      };

      var sendMessage = function (text, skipAgent) {
        var startTime = Date.now();
        var content = String(text || '').trim();
        if (content === '') {
          return;
        }
        conversationLoadGeneration += 1;

        messages = messages.filter(function (item) { return !item || item.typing !== true; });

        var sendGeneration = ++agentSendGeneration;
        var isCurrentSend = function () { return sendGeneration === agentSendGeneration; };

        openWidget();
        addMessage({ role: 'user', content: content });
        setLoading(true);

        var typingId = 'typing-' + Date.now();
        messages.push({ role: 'assistant', content: '...', typing: true, id: typingId });
        renderMessages();

        if (loadingInterval) {
          clearInterval(loadingInterval);
        }
        currentLoadingTextIndex = 0;
        loadingInterval = setInterval(function() {
          currentLoadingTextIndex = (currentLoadingTextIndex + 1) % thinkingMessages.length;
          var textEl = widget.querySelector('[data-ai-typing-text]');
          if (textEl) {
            textEl.style.opacity = '0';
            setTimeout(function() {
              textEl.textContent = thinkingMessages[currentLoadingTextIndex];
              textEl.style.opacity = '1';
            }, 200);
          }
        }, 4000);

        var surveyConversationAtSend = surveyConversation;
        var currentProductId = null;
        try {
          var urlParams = new URLSearchParams(window.location.search);
          if (urlParams.get('r') === 'chitiet') {
            currentProductId = urlParams.get('id');
          }
        } catch (e) {
        }
        if (!skipAgent && widget.dataset.agentV2 === '1' && window.SkinSyntaxAgent) {
          var agentSendId = sendGeneration;
          var handedOffToLegacy = false;
          var isCurrentAgentSend = function () { return agentSendId === agentSendGeneration; };
          var agentMessage = messages[messages.length - 1];
          var agentText = '';
          var agentCompleted = false;
          var agentFailed = false;
          var agentNonAdviceUi = false;
          var finishAgent = function () {
            if (!isCurrentAgentSend()) return;
            if (agentMessage) {
              agentMessage.typing = false;
              agentMessage.content = agentText;
            }
            saveMessages();
            renderMessages();
          };
          window.SkinSyntaxAgent.send({
            message: content,
            conversationId: activeConversationId,
            currentProductId: currentProductId,
            scanMessageId: (messages.filter(function (item) { return item.labelScan && item.id; }).slice(-1)[0] || {}).id,
            recentUserMessages: !userLoggedIn ? messages.filter(function (item) { return item.role === 'user'; })
              .slice(0, -1).slice(-3).map(function (item) { return String(item.content || '').slice(0, 400); }) : undefined,
            onMeta: function (payload) {
              if (!isCurrentAgentSend()) return;
              if (payload.conversation_id && activeConversationId !== payload.conversation_id) {
                activeConversationId = payload.conversation_id;
                try { window.sessionStorage.setItem('aiChatActiveConversationIdV4:' + storageScope, activeConversationId); } catch (e) {}
                addPendingConversation(activeConversationId, content);
              }
            },
            onToken: function (payload) {
              if (!isCurrentAgentSend()) return;
              agentText += String(payload.text || '');
              var typing = messages.find(function (item) { return item.id === typingId; });
              if (typing) { typing.typing = false; typing.content = agentText; typing.id = typingId; }
              renderMessages();
            },
            onUi: function (payload) {
              if (!isCurrentAgentSend()) return;
              finishAgent();
              if (payload && payload.kind === 'product_list') {
                var productPayload = payload.payload || {};
                if (Array.isArray(productPayload.products)) {
                  addMessage({ role: 'assistant', content: '', products: productPayload.products });
                }
              } else {
                agentNonAdviceUi = true;
                agentMessage.agentUi = Object.assign({}, payload || {}, { messageId: typingId });
                renderMessages();
              }
            },
            onCartUpdated: function (payload) {
              if (!isCurrentAgentSend()) return;
              window.updateSkinSyntaxCartCount?.(payload.count);
            },
            onDone: function (payload) {
              agentCompleted = payload && payload.survey_eligible === true;
              finishAgent();
            },
            onError: function (payload) {
              if (!isCurrentAgentSend()) return;
              agentFailed = true;
              finishAgent();
              addMessage({ role: 'assistant', content: String(payload.message || 'AI hiện chưa phản hồi được. Vui lòng thử lại sau.'), conflicts: [], products: [] });
            }
          }).then(function (result) {
            if (!isCurrentAgentSend()) return;
            if (result && !result.aborted && !result.fallback && agentCompleted && !agentFailed && !agentNonAdviceUi && agentText.trim()) {
              showSynaSurvey(surveyConversationAtSend);
            }
            if (result && result.fallback === true && surveyConversationAtSend === surveyConversation) {
              handedOffToLegacy = true;
              messages = messages.filter(function (item) { return item.id !== typingId; });
              if (messages.length && messages[messages.length - 1].role === 'user' && messages[messages.length - 1].content === content) {
                messages.pop();
              }
              renderMessages();
              sendMessage(content, true);
            }
          }).catch(function () {
            if (!isCurrentAgentSend()) return;
            if (loadingInterval) { clearInterval(loadingInterval); loadingInterval = null; }
            setLoading(false);
          }).finally(function () {
            if (!isCurrentAgentSend() || handedOffToLegacy) return;
            if (loadingInterval) { clearInterval(loadingInterval); loadingInterval = null; }
            setLoading(false);
            // Refresh titles/previews after the server has acknowledged the saved turn.
            if (userLoggedIn) {
              window.setTimeout(loadConversations, 1200);
            }
          });
          return;
        }

        var chatApiUrl = '<?= (defined('BASE_URL') && trim(BASE_URL) !== '') ? rtrim(BASE_URL, '/') . '/index.php?r=ai_chat_assistant' : 'index.php?r=ai_chat_assistant' ?>';
        fetch(chatApiUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
          },
          body: JSON.stringify({
            message: content,
            current_product_id: currentProductId,
            conversation_id: activeConversationId,
            history: messages.filter(function (item) {
              return !item.typing;
            }).map(function (item) {
              return { role: item.role, content: item.content };
            })
          })
        })
          .then(function (response) {
            return response.json().then(function (payload) {
              return response.ok ? payload : { ok: false, message: payload && payload.message };
            }).catch(function () {
              return { ok: false, message: 'Phản hồi AI không hợp lệ.' };
            });
          })
          .then(function (payload) {
            if (!isCurrentSend()) return;
            messages = messages.filter(function (item) {
              return item.id !== typingId;
            });

            if (!payload || payload.ok !== true) {
              addMessage({
                role: 'assistant',
                content: (payload && payload.message) ? payload.message : 'AI hiện chưa phản hồi được. Vui lòng thử lại sau.',
                conflicts: [],
                products: []
              });
              return;
            }

            if (payload.conversation_id && activeConversationId !== payload.conversation_id) {
              activeConversationId = payload.conversation_id;
              try {
                window.sessionStorage.setItem('aiChatActiveConversationIdV4:' + storageScope, activeConversationId);
              } catch (e) {}
            }

            addMessage({
              role: 'assistant',
              content: String(payload.answer || '').trim(),
              conflicts: Array.isArray(payload.conflicts) ? payload.conflicts : [],
              products: Array.isArray(payload.products) ? payload.products : [],
              fallback: payload.fallback === true,
              fallbackReason: String(payload.fallback_reason || ''),
              statusMessage: String(payload.status_message || ''),
              fallbackNote: String(payload.fallback_note || ''),
              eval_scores: payload.eval_scores,
              pipeline_mode: payload.pipeline_mode,
              query_type: payload.query_type,
              intent_mode: payload.intent_mode,
              support_topic: payload.support_topic,
              sources: Array.isArray(payload.sources) ? payload.sources : [],
              suggested_questions: Array.isArray(payload.suggested_questions) ? payload.suggested_questions : [],
              commerce: payload.commerce || null,
              latency: payload.latency
            });

            var adviceIntents = ['PERSONALIZED', 'PERSONALIZED_PRODUCT', 'COSMETIC_KNOWLEDGE', 'PRODUCT_INQUIRY'];
            if (String(payload.answer || '').trim() && payload.fallback !== true &&
                adviceIntents.includes(payload.intent_mode) && !payload.support_topic && !payload.commerce) {
              showSynaSurvey(surveyConversationAtSend);
            }

            if (userLoggedIn) {
              loadConversations();
            }
          })
          .catch(function () {
            if (!isCurrentSend()) return;
            messages = messages.filter(function (item) {
              return item.id !== typingId;
            });
            var elapsed = ((Date.now() - startTime) / 1000).toFixed(2);
            addMessage({
              role: 'assistant',
              content: 'Không kết nối được tới AI service. Bạn có thể thử lại hoặc hỏi ngắn gọn hơn.',
              conflicts: [],
              products: [],
              fallback: true,
              fallbackReason: 'agent failed: APIStatusError',
              pipeline_mode: 'Agent -> Fallback',
              query_type: 'simple single-intent query',
              intent_mode: 'PRODUCT_INQUIRY',
              eval_scores: { ar: 0.0, gr: 0.0, cr: 0.0 },
              latency: parseFloat(elapsed)
            });
          })
          .finally(function () {
            if (!isCurrentSend()) return;
            if (loadingInterval) {
              clearInterval(loadingInterval);
              loadingInterval = null;
            }
            setLoading(false);
          });
      };

      if (trigger) {
        trigger.addEventListener('click', function () {
          if (panel.hidden) {
            openWidget();
          } else {
            closeWidget();
          }
        });
      }

      if (closeButton) {
        closeButton.addEventListener('click', function () {
          closeWidget();
        });
      }

      if (expandButton) {
        expandButton.addEventListener('click', function () {
          widget.classList.toggle('is-expanded');
          syncExpandedState();
          syncLayout();
          scrollToBottom();
        });
      }

      var startNewChat = function () {
        resetSynaSurvey();
        conversationLoadGeneration += 1;
        agentSendGeneration += 1;
        if (window.SkinSyntaxAgent && typeof window.SkinSyntaxAgent.abort === 'function') window.SkinSyntaxAgent.abort();
        if (loadingInterval) { clearInterval(loadingInterval); loadingInterval = null; }
        setLoading(false);
        activeConversationId = null;
        try {
          window.sessionStorage.removeItem('aiChatActiveConversationIdV4:' + storageScope);
        } catch (e) {}
        messages = [];
        saveMessages();
        renderMessages();
        injectGreeting(true);
        
        if (historyList) {
          var items = historyList.querySelectorAll('.ai-chat-widget__history-item');
          items.forEach(function (item) {
            item.classList.remove('is-active');
          });
        }
        if (input) {
          input.value = '';
          input.style.height = 'auto';
          input.focus();
        }
      };

      document.addEventListener('skinsyntax:chat-order-created',function(event){
        var receipt=event.detail||{};
        if(!/^[a-f0-9]{32}$/.test(receipt.draft_id||'') || !Number.isSafeInteger(Number(receipt.order_id)) || Number(receipt.order_id)<=0)return;
        messages.forEach(function(message){
          var ref=message.draftRef || (message.agentUi && message.agentUi.payload && message.agentUi.payload.draft_id);
          if(ref!==receipt.draft_id)return;
          message.draftRef=ref;
          message.content='Đã tạo thành công đơn hàng #'+receipt.order_id+'. Bạn có thể theo dõi đơn hàng bên dưới.';
          message.agentUi={kind:'order_created',payload:receipt};
        });
        saveMessages();renderMessages();
      });

      if (newChatBtn) {
        newChatBtn.addEventListener('click', startNewChat);
      }

      if (resetButton) {
        resetButton.addEventListener('click', startNewChat);
      }

      if (form) {
        form.addEventListener('submit', function (event) {
          event.preventDefault();
          if (!input) {
            return;
          }
          var content = input.value;
          input.value = '';
          sendMessage(content);
        });
      }

      if (input) {
        input.addEventListener('input', function () {
          input.style.height = 'auto';
          input.style.height = Math.min(input.scrollHeight, 130) + 'px';
        });

        // Desktop: Enter sends, Shift+Enter inserts a newline. Skip IME
        // composition (Telex/Unikey) and keep Enter as newline on mobile.
        input.addEventListener('keydown', function (event) {
          if (event.key !== 'Enter' || event.shiftKey || event.isComposing || event.keyCode === 229) {
            return;
          }
          if (!window.matchMedia('(min-width: 768px)').matches || (submit && submit.disabled)) {
            return;
          }
          event.preventDefault();
          if (form && typeof form.requestSubmit === 'function') {
            form.requestSubmit();
          } else if (submit) {
            submit.click();
          }
        });
      }

      var helpData = <?= json_encode($aiChatHelp, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
      var helpUrl = <?= json_encode($aiChatHelpUrl) ?>;
      var helpToggle = widget.querySelector('[data-ai-help-toggle]');
      var helpMenu = widget.querySelector('[data-ai-help-menu]');
      var helpGroupIndex = -1;

      var helpItems = function () {
        return Array.prototype.slice.call(helpMenu.querySelectorAll('[role="menuitem"]'));
      };
      var closeHelp = function (restoreFocus) {
        helpMenu.hidden = true;
        helpToggle.setAttribute('aria-expanded', 'false');
        if (restoreFocus) helpToggle.focus();
      };
      var renderHelp = function () {
        var html = '';
        if (helpGroupIndex < 0) {
          helpData.forEach(function (group, index) {
            html += '<button type="button" role="menuitem" class="ai-chat-help__item" data-help-group="' + index + '"><span class="ai-chat-help__icon"><i class="fa-solid ' + escapeHtml(group.icon) + '" aria-hidden="true"></i></span><span>' + escapeHtml(group.title) + '</span></button>';
          });
        } else {
          var group = helpData[helpGroupIndex];
          html += '<button type="button" role="menuitem" class="ai-chat-help__item ai-chat-help__item--back" data-help-back>← Quay lại</button>';
          group.questions.forEach(function (question, index) {
            html += '<button type="button" role="menuitem" class="ai-chat-help__item" data-help-question="' + index + '">' + escapeHtml(question) + '</button>';
          });
          html += '<a role="menuitem" class="ai-chat-help__item ai-chat-help__item--link" href="' + escapeHtml(helpUrl + '#nhom-' + group.key) + '">Xem tất cả trong Trung tâm hỗ trợ ↗</a>';
        }
        helpMenu.innerHTML = html;
        var first = helpItems()[0];
        if (first) first.focus();
      };
      if (helpToggle && helpMenu && helpData.length) {
        helpToggle.addEventListener('click', function () {
          if (!helpMenu.hidden) {
            closeHelp(true);
            return;
          }
          helpGroupIndex = -1;
          helpMenu.hidden = false;
          helpToggle.setAttribute('aria-expanded', 'true');
          renderHelp();
        });
        helpMenu.addEventListener('click', function (event) {
          var groupBtn = event.target.closest('[data-help-group]');
          if (groupBtn) {
            helpGroupIndex = parseInt(groupBtn.getAttribute('data-help-group'), 10);
            renderHelp();
            return;
          }
          if (event.target.closest('[data-help-back]')) {
            helpGroupIndex = -1;
            renderHelp();
            return;
          }
          var questionBtn = event.target.closest('[data-help-question]');
          if (questionBtn && helpGroupIndex >= 0) {
            var question = helpData[helpGroupIndex].questions[parseInt(questionBtn.getAttribute('data-help-question'), 10)];
            closeHelp(false);
            if (question) sendMessage(question);
          }
        });
        helpMenu.addEventListener('keydown', function (event) {
          var items = helpItems();
          var at = items.indexOf(document.activeElement);
          if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            var next = event.key === 'ArrowDown' ? (at + 1) % items.length : (at <= 0 ? items.length - 1 : at - 1);
            items[next].focus();
          } else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            if (helpGroupIndex >= 0) {
              helpGroupIndex = -1;
              renderHelp();
            } else {
              closeHelp(true);
            }
          }
        });
        document.addEventListener('click', function (event) {
          if (!helpMenu.hidden && event.composedPath().indexOf(helpMenu) === -1 && !event.target.closest('[data-ai-help-toggle]')) {
            closeHelp(false);
          }
        });
      }

      quickPrompts.forEach(function (button) {
        button.addEventListener('click', function () {
          sendMessage(button.getAttribute('data-ai-chat-prompt') || '');
        });
      });

      toggleProfileBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
          if (profileBanner) {
            profileBanner.hidden = !profileBanner.hidden;
            if (!profileBanner.hidden) {
              profileBanner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
          }
        });
      });

      if (profileRestrictedBtn) {
        profileRestrictedBtn.addEventListener('click', function () {
          addMessage({
            role: 'assistant',
            content: "Syna chào bạn nè! Bạn đã đăng nhập rồi nhưng để Syna có thể đưa ra gợi ý sản phẩm phù hợp nhất, bạn hãy dành 1 phút để [hoàn thành khảo sát da tại đây](<?= BASE_URL ?>/index.php?r=khaosat) nhé. Sau khi có hồ sơ da, Syna sẽ tư vấn sát nhất nhe!"
          });
        });
      }

      var profileChips = widget.querySelectorAll('.ai-chat-profile-chip');
      profileChips.forEach(function (button) {
        button.addEventListener('click', function () {
          var category = button.getAttribute('data-category') || '';
          if (category !== '') {
            if (profileBanner) {
              profileBanner.hidden = true;
            }
            sendMessage('Gợi ý cho tôi một vài sản phẩm phù hợp với da tôi thuộc nhóm: ' + category);
          }
        });
      });

      document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && widget.classList.contains('is-open')) {
          closeWidget();
        }
      });

      document.addEventListener('click', function (event) {
        var productFitTrigger = event.target.closest('[data-ai-product-fit]');
        if (productFitTrigger) {
          event.preventDefault();
          var fitProductName = (productFitTrigger.getAttribute('data-product-name') || 'sản phẩm này').trim();
          var fitProductId = (productFitTrigger.getAttribute('data-product-id') || '').trim();
          var fitProductLabel = fitProductId !== '' ? fitProductName + ' (mã ' + fitProductId + ')' : fitProductName;
          sendMessage('Sản phẩm ' + fitProductLabel + ' có phù hợp với tôi không? Hãy tư vấn theo đúng loại sản phẩm và mục đích sử dụng, chỉ dùng thông tin cá nhân có liên quan. Nếu thiếu thông tin cần thiết, hãy hỏi thêm trước khi kết luận.');
          return;
        }

        var quickSendLink = event.target.closest('a');
        if (quickSendLink) {
          var href = quickSendLink.getAttribute('href') || '';
          if (href.indexOf('quicksend:') === 0) {
            event.preventDefault();
            var text = href.substring(10);
            sendMessage(decodeURIComponent(text));
            return;
          }
          if (href.indexOf('livepick:') === 0) {
            event.preventDefault();
            var pickId = '';
            try { pickId = decodeURIComponent(href.substring(9)); } catch (pickErr) { pickId = ''; }
            var pickProduct = pickId !== '' ? findLiveHandoffProduct(pickId) : null;
            if (pickProduct) {
              var pickNow = Date.now();
              if (liveHandoffLast.key !== pickId || pickNow - liveHandoffLast.at >= 60000) {
                liveHandoffLast = { key: pickId, at: pickNow };
                showLiveHandoffOne(pickProduct);
              }
            }
            return;
          }
        }

        var openProduct = event.target.closest('[data-ai-open-product]');
        if (openProduct) {
          var openUrl = openProduct.getAttribute('data-url') || '';
          if (openUrl !== '') {
            window.location.href = openUrl;
          }
          return;
        }

        var askMore = event.target.closest('[data-ai-ask-more]');
        if (askMore) {
          var productName = askMore.getAttribute('data-ai-ask-more') || '';
          var askProductId = askMore.getAttribute('data-ai-ask-more-id') || '';
          if (productName !== '') {
            sendMessage('Hãy tư vấn chi tiết hơn về thành phần và cách dùng của sản phẩm: ' + productName + (askProductId ? ' (mã ' + askProductId + ')' : ''));
          }
          return;
        }

        var addCartBtn = event.target.closest('[data-ai-add-cart]');
        if (addCartBtn) {
          event.preventDefault();
          var productId = addCartBtn.getAttribute('data-ai-add-cart') || '';
          
          addCartBtn.disabled = true;
          var oldHTML = addCartBtn.innerHTML;
          addCartBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Đang thêm...';
          
          var formData = new FormData();
          formData.append('action', 'add_to_cart');
          formData.append('product_id', productId);
          formData.append('quantity', '1');
          
          fetch('<?= BASE_URL ?>/index.php?r=them_gio_hang_ajax', {
            method: 'POST',
            body: formData,
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            }
          })
          .then(function(res) { return res.json(); })
          .then(function(result) {
            if (result && result.ok) {
              if (typeof window.notifySynaCartAdded === 'function') {
                window.notifySynaCartAdded({ cartCount: result.cart_count });
              }
              var synaHero = document.querySelector('[data-syna-hero]');
              if (synaHero) synaHero.setAttribute('data-syna-cart-added', String(Date.now()));
              document.dispatchEvent(new CustomEvent('skinsyntax:cart-added', {
                detail: { cartCount: result.cart_count }
              }));
              addCartBtn.innerHTML = '<i class="fa-solid fa-check"></i> Đã thêm';
              
              window.updateSkinSyntaxCartCount?.(result.cart_count);
              if (typeof bounceCartHeader === 'function') {
                bounceCartHeader();
              }
              if (typeof showCartToast === 'function') {
                showCartToast(result.message || 'Đã thêm sản phẩm vào giỏ hàng', true);
              }
              
              window.setTimeout(function () {
                addCartBtn.disabled = false;
                addCartBtn.innerHTML = oldHTML;
              }, 1500);
            } else {
              if (typeof showCartToast === 'function') {
                showCartToast(result.message || 'Không thể thêm sản phẩm', false);
              } else {
                alert(result.message || 'Có lỗi xảy ra.');
              }
              addCartBtn.disabled = false;
              addCartBtn.innerHTML = oldHTML;
            }
          })
          .catch(function(err) {
            if (typeof showCartToast === 'function') {
              showCartToast('Không thể kết nối đến máy chủ.', false);
            } else {
              alert('Không thể kết nối đến máy chủ.');
            }
            addCartBtn.disabled = false;
            addCartBtn.innerHTML = oldHTML;
          });
          return;
        }

        var toggle = event.target.closest('[data-ai-product-link-toggle]');
        if (!toggle) {
          return;
        }

        var targetId = toggle.getAttribute('data-target') || '';
        var target = targetId ? document.getElementById(targetId) : null;
        if (!target) {
          return;
        }

        var shouldHide = !target.hidden;
        target.hidden = shouldHide;
        toggle.textContent = shouldHide ? 'Hiện link' : 'Ẩn link';
      });

      window.addEventListener('skinsyntax:support-chat-layout', function (event) {
        syncLayout(event.detail || null);
      });

      window.addEventListener('resize', function () {
        syncLayout();
      });

      // ── Auto-greeting (one-time per session) ─────────────────────────────
      var greetingKey = stream ? (stream.getAttribute('data-ai-greeting-key') || '') : '';

      var buildGreetingMessage = function () {
        var profileRaw = stream ? stream.getAttribute('data-ai-skin-profile') : '';
        var profile = null;
        try { profile = profileRaw ? JSON.parse(profileRaw) : null; } catch (e) {}

        if (!profile || !profile.loai_da) {
          // Khách chưa có hồ sơ da
          return 'Syna chào bạn nè! 👋\n\n'
            + 'Mình là **SYNA** — mascot và là AI Skincare Advisor của SkinSyntaxVN. '
            + 'Bạn có thể hỏi Syna về:\n'
            + '- Thành phần mỹ phẩm & cách phối hợp an toàn\n'
            + '- Gợi ý sản phẩm phù hợp từng loại da\n'
            + '- Phân tích giỏ hàng & phát hiện xung đột hoạt chất\n\n'
            + 'Để Syna tư vấn sát hơn, bạn có thể [hoàn thành khảo sát da tại đây](<?= BASE_URL ?>/index.php?r=khaosat) nhé!';
        }

        var loaiDa = profile.loai_da || '';
        var vande  = profile.van_de_da || '';
        var tranh  = profile.thanh_phan_tranh || '';
        var nganSach = parseInt(profile.ngan_sach || 0, 10);

        var lines = [];
        lines.push('SkinSyntax AI chào bạn!');
        lines.push('');
        lines.push('Mình đã ghi nhận tình trạng da của bạn là **' + loaiDa + '**' + (vande ? ' với vấn đề **' + vande + '**' : '') + '.');

        if (tranh) {
          lines.push('');
          lines.push('**Ưu tiên tránh các thành phần:** ' + tranh + '.');
          lines.push('Mình sẽ luôn lọc sản phẩm an toàn với danh sách này cho bạn!');
        }

        if (nganSach > 0) {
          var fmt = new Intl.NumberFormat('vi-VN').format(nganSach);
          lines.push('');
          lines.push('Ngân sách tối đa cho **1 sản phẩm** theo khảo sát của bạn: **' + fmt + ' đ**.');
          lines.push('Mình sẽ ưu tiên lọc sản phẩm không vượt mức này, trừ khi bạn yêu cầu khác.');
        }

        lines.push('');
        lines.push('Dưới đây là một số gợi ý nhanh — bạn muốn mình tìm sản phẩm nào hôm nay?');
        lines.push('*(Chọn loại sản phẩm ở nút bên dưới hoặc hỏi tự do nhé!)*');

        return lines.join('\n');
      };

      var injectGreeting = function (force) {
        if (!greetingKey) return;
        try {
          if (!force && window.sessionStorage.getItem(greetingKey) === '1') return;
          window.sessionStorage.setItem(greetingKey, '1');
        } catch (e) {}

        var greetText = buildGreetingMessage();
        messages.push({
          role: 'assistant',
          content: greetText,
          conflicts: [],
          products: []
        });
        // Don't save to message storage so it regenerates fresh each session
        renderMessages();
      };
      // â”€â”€ End auto-greeting â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

      try {
        if (userLoggedIn) {
          var savedConvId = window.sessionStorage.getItem('aiChatActiveConversationIdV4:' + storageScope);
          if (savedConvId && savedConvId !== 'null' && savedConvId !== 'undefined') {
            activeConversationId = savedConvId;
            selectConversation(savedConvId);
          }
        } else {
          var stored = window.sessionStorage.getItem(storageKey);
          if (stored) {
            var parsed = JSON.parse(stored);
            if (Array.isArray(parsed)) {
              messages = parsed.map(function (item) {
                if (item && item.agentUi && item.agentUi.kind === 'draft_card') {
                  return { role: 'assistant', content: 'Đơn nháp (đã hết phiên)' };
                }
                return item;
              });
            }
          }
        }
      } catch (error) {
      }

      var liveHandoffProducts = {};
      var findLiveHandoffProduct = function (id) {
        if (liveHandoffProducts[id]) {
          return liveHandoffProducts[id];
        }
        // After a reload the registry is empty: use the products stored on the
        // persisted message that carries this chip.
        for (var mi = messages.length - 1; mi >= 0; mi--) {
          var m = messages[mi];
          if (!m || m.role !== 'assistant' || !Array.isArray(m.products) || String(m.id || '').indexOf('live-handoff-') !== 0) {
            continue;
          }
          for (var pi = 0; pi < m.products.length; pi++) {
            if (m.products[pi] && String(m.products[pi].id) === id) {
              liveHandoffProducts[id] = m.products[pi];
              return m.products[pi];
            }
          }
        }
        return null;
      };
      var liveHandoffLast = { key: '', at: 0 };
      var liveHandoffLabel = function (value, max) {
        var clean = String(value == null ? '' : value).replace(/[\[\]()]/g, '').replace(/\s+/g, ' ').trim();
        return max && clean.length > max ? clean.slice(0, max).trim() : clean;
      };
      var liveHandoffEnc = function (value) {
        return encodeURIComponent(value).replace(/[!'()*]/g, function (c) {
          return '%' + c.charCodeAt(0).toString(16).toUpperCase();
        });
      };
      var liveHandoffCard = function (p) {
        return {
          id: p.id, name: p.name, brand: p.brand || '', image_url: p.image_url || '',
          detail_url: p.detail_url || '', price: p.price
        };
      };
      var showLiveHandoffOne = function (p) {
        var name = liveHandoffLabel(p.name);
        var content = 'Bạn có phải đang muốn hỏi về sản phẩm này không?\n\n'
          + '[Kiểm tra xuất xứ](quicksend:' + liveHandoffEnc('Xuất xứ của ' + name + ' là ở đâu?') + ') '
          + '[Có hợp da tôi không?](quicksend:' + liveHandoffEnc(name + ' có hợp với da của tôi không?') + ') '
          + '[Gợi ý routine](quicksend:' + liveHandoffEnc('Gợi ý routine có dùng ' + name + ' cho tôi') + ')';
        addMessage({
          role: 'assistant',
          id: 'live-handoff-' + p.id + '-' + Date.now(),
          content: content,
          products: [liveHandoffCard(p)]
        });
      };

      window.openSynaChat = function (context) {
        if (typeof openWidget === 'function') {
          openWidget();
        }
        var list = context && Array.isArray(context.products)
          ? context.products.filter(function (p) { return p && p.id != null && String(p.id) !== '' && p.name; }).slice(0, 3)
          : [];
        if (!list.length) {
          return;
        }
        var key = list.map(function (p) { return String(p.id); }).join(',');
        var now = Date.now();
        if (liveHandoffLast.key === key && now - liveHandoffLast.at < 60000) {
          return;
        }
        liveHandoffLast = { key: key, at: now };
        if (list.length === 1) {
          showLiveHandoffOne(list[0]);
          return;
        }
        list.forEach(function (p) { liveHandoffProducts[String(p.id)] = p; });
        var chips = list.map(function (p) {
          return '[Hỏi về ' + liveHandoffLabel(p.name, 40) + '](livepick:' + liveHandoffEnc(String(p.id)) + ')';
        }).join(' ');
        addMessage({
          role: 'assistant',
          id: 'live-handoff-' + key.replace(/[^A-Za-z0-9_,-]/g, '') + '-' + now,
          content: 'Bạn đang muốn hỏi sản phẩm nào?\n\n' + chips,
          products: list.map(liveHandoffCard)
        });
      };

      syncLayout();
      syncExpandedState();
<?php if ($aiLabelScanOn): ?>
      if (window.SkinSyntaxLabelScan) {
        window.SkinSyntaxLabelScan.init({
          widget: widget,
          form: form,
          endpoint: '<?= (defined('BASE_URL') && trim(BASE_URL) !== '') ? rtrim(BASE_URL, '/') . '/index.php?r=chat_label_scan' : 'index.php?r=chat_label_scan' ?>',
          csrf: widget.dataset.chatCsrf || '',
          getConversationId: function () { return activeConversationId; },
          isLoggedIn: userLoggedIn,
          role: <?= json_encode(function_exists('current_role') ? current_role() : 'guest') ?>,
          loginUrl: <?= json_encode((defined('BASE_URL') && trim(BASE_URL) !== '') ? rtrim(BASE_URL, '/') . '/index.php?auth=login' : 'index.php?auth=login', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
          addMessage: addMessage,
          patchMessage: function (id, patch) {
            var index = messages.findIndex(function (item) { return item && item.id === id; });
            if (index === -1) { return; }
            Object.assign(messages[index], patch);
            saveMessages();
            renderMessages();
          },
          replaceMessage: function (id, message) {
            var index = messages.findIndex(function (item) { return item && item.id === id; });
            if (index === -1) { messages.push(message); } else { messages[index] = message; }
            saveMessages();
            renderMessages();
          },
          escapeHtml: escapeHtml,
          renderProductCards: renderProductCards,
          sendMessage: sendMessage
        });
      }
<?php endif; ?>
      renderMessages();

      if (window.SkinSyntaxPurchase) {
        window.SkinSyntaxPurchase.mount(stream, {
          endpoint: '<?= BASE_URL ?>/index.php?r=chat_purchase_action',
          csrf: <?= json_encode($aiChatPurchaseCsrf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
          onQuote: function (offer, quote) {
            var target = messages.find(function (item) { return item.commerce && item.commerce.offer === offer; });
            if (target) {
              target.commerce = quote;
              renderMessages();
            }
          },
          onChange: function (offer) {
            var target = messages.find(function (item) { return item.commerce && item.commerce.offer === offer; });
            if (target) {
              target.commerce.stage = 'choose';
              renderMessages();
            }
          },
          onQuantity: function () {}
        });
      }

      // Inject greeting after first render if no prior history
      if (messages.length === 0) {
        injectGreeting();
      }
    });
  </script>
<?php endif; ?>
