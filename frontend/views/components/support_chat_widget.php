<?php
$supportChatEnabled = false;
$supportChatMessages = [];
$supportChatCustomerId = 0;
$supportChatDraft = (string)($_SESSION['support_chat_draft'] ?? '');
unset($_SESSION['support_chat_draft']);

if (is_logged_in() && current_role() === 'khach_hang') {
  if (!class_exists('QuanTri')) {
    $quantriPaths = [
      __DIR__ . '/../../../backend/app/models/QuanTri.php',
      __DIR__ . '/../../models/QuanTri.php',
      dirname(__DIR__, 3) . '/backend/app/models/QuanTri.php',
      dirname(__DIR__, 2) . '/app/models/QuanTri.php'
    ];
    foreach ($quantriPaths as $qp) {
      if (file_exists($qp)) {
        require_once $qp;
        break;
      }
    }
  }

  $supportChatModel = new QuanTri($pdo);
  $supportChatUser = current_user() ?? [];
  // Nhớ ma_kh theo email trong session để các trang sau khỏi quét regex khach_hang.email (không dùng được index).
  $supportChatEmail = strtolower(trim((string)($supportChatUser['email'] ?? '')));
  $supportChatMemo = $_SESSION['support_chat_ma_kh'] ?? null;
  if (is_array($supportChatMemo) && $supportChatEmail !== '' && ($supportChatMemo['email'] ?? null) === $supportChatEmail && (int)($supportChatMemo['ma_kh'] ?? 0) > 0) {
    $supportChatCustomerId = (int)$supportChatMemo['ma_kh'];
  } else {
    $supportChatCustomer = $supportChatModel->getCustomerByEmail((string)($supportChatUser['email'] ?? ''), (string)($supportChatUser['ho_ten'] ?? ''));
    $supportChatCustomerId = (int)($supportChatCustomer['ma_kh'] ?? 0);
    if ($supportChatCustomerId > 0 && $supportChatEmail !== '' && session_status() === PHP_SESSION_ACTIVE) {
      $_SESSION['support_chat_ma_kh'] = ['email' => $supportChatEmail, 'ma_kh' => $supportChatCustomerId];
    } elseif (isset($_SESSION['support_chat_ma_kh'])) {
      unset($_SESSION['support_chat_ma_kh']);
    }
  }
  if ($supportChatCustomerId > 0) {
    $supportChatMessages = $supportChatModel->getChatMessages($supportChatCustomerId);
    $supportChatEnabled = true;
  }
}
?>
<?php if ($supportChatEnabled): ?>
  <div class="support-chat-widget" data-support-chat-widget>
    <button class="support-chat-widget__trigger" type="button" data-support-chat-toggle aria-expanded="false" aria-controls="supportChatPanel" aria-label="Mở chat hỗ trợ" title="Mở chat hỗ trợ">
      <span class="support-chat-widget__trigger-icon"><i class="fa-regular fa-comments"></i></span>
      <span class="support-chat-widget__trigger-text">
        <strong>Chat hỗ trợ</strong>
        <small>Nhắn cho SkinSyntax</small>
      </span>
    </button>

    <section class="support-chat-widget__panel" id="supportChatPanel" data-support-chat-panel hidden>
      <header class="support-chat-widget__panel-head">
        <div>
          <div class="support-chat-widget__panel-title">Hỗ trợ khách hàng</div>
          <div class="support-chat-widget__panel-subtitle">Đơn hàng, sản phẩm và chăm sóc da</div>
        </div>
        <div class="support-chat-widget__panel-actions">
          <button class="support-chat-widget__expand" type="button" data-support-chat-expand aria-pressed="false" aria-label="Phóng to chat hỗ trợ">
            <i class="fa-solid fa-expand"></i>
          </button>
          <button class="support-chat-widget__close" type="button" data-support-chat-close aria-label="Đóng chat hỗ trợ">
            <i class="fa-solid fa-xmark"></i>
          </button>
        </div>
      </header>

      <div class="support-chat-widget__stream" data-support-chat-stream>
        <?php if (empty($supportChatMessages)): ?>
          <div class="support-chat-widget__empty">
            <i class="fa-regular fa-comment-dots"></i>
            <div>Chưa có tin nhắn nào. Gửi câu hỏi để nhân viên hỗ trợ phản hồi cho bạn.</div>
          </div>
        <?php else: ?>
          <?php foreach ($supportChatMessages as $message): ?>
            <?php $isStaff = !empty($message['ma_nv']); ?>
            <div class="support-chat-widget__bubble-row <?= $isStaff ? 'support-chat-widget__bubble-row--staff' : 'support-chat-widget__bubble-row--customer' ?>">
              <div class="support-chat-widget__bubble <?= $isStaff ? 'support-chat-widget__bubble--staff' : 'support-chat-widget__bubble--customer' ?>">
                <div class="support-chat-widget__bubble-author">
                  <?php if ($isStaff && !empty($message['staff_avatar_url'])): ?><img src="<?= h($message['staff_avatar_url']) ?>" alt="" width="28" height="28" class="rounded-circle me-1" style="object-fit:cover" loading="lazy"><?php endif; ?>
                  <?= h($isStaff ? ($message['ten_nhan_vien'] ?? 'Nhân viên hỗ trợ') : ($message['ten_khach_hang'] ?? 'Bạn')) ?></div>
                <div class="support-chat-widget__bubble-text"><?= nl2br_safe($message['noi_dung'] ?? '') ?></div>
                <div class="support-chat-widget__bubble-time"><?= h(!empty($message['thoi_gian']) ? date('d/m/Y H:i', strtotime((string)($message['thoi_gian'] ?? ''))) : '') ?></div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <form method="post" action="<?= BASE_URL ?>/index.php?r=chat_send" class="support-chat-widget__form">
        <label class="form-label visually-hidden" for="supportChatInput">Nội dung cần hỗ trợ</label>
        <div class="support-chat-widget__composer">
          <button class="support-chat-widget__icon-btn" type="button" data-support-chat-sticker-toggle aria-expanded="false" aria-controls="supportChatStickerTray" title="Chèn sticker">
            <i class="fa-regular fa-face-smile" aria-hidden="true"></i>
          </button>
          <textarea class="form-control support-chat-widget__textarea" id="supportChatInput" name="noi_dung" rows="2" placeholder="Nhập tin nhắn…" required><?= htmlspecialchars((string)($supportChatDraft ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
          <button type="submit" class="btn support-chat-widget__submit">Gửi</button>
        </div>
        <div class="support-chat-widget__sticker-tray" id="supportChatStickerTray" data-support-chat-sticker-tray hidden>
          <button type="button" class="support-chat-widget__sticker" data-support-chat-sticker="🙂">🙂</button>
          <button type="button" class="support-chat-widget__sticker" data-support-chat-sticker="🥰">🥰</button>
          <button type="button" class="support-chat-widget__sticker" data-support-chat-sticker="😍">😍</button>
          <button type="button" class="support-chat-widget__sticker" data-support-chat-sticker="👍">👍</button>
          <button type="button" class="support-chat-widget__sticker" data-support-chat-sticker="🙏">🙏</button>
          <button type="button" class="support-chat-widget__sticker" data-support-chat-sticker="❤️">❤️</button>
          <button type="button" class="support-chat-widget__sticker" data-support-chat-sticker="✨">✨</button>
          <button type="button" class="support-chat-widget__sticker" data-support-chat-sticker="🔥">🔥</button>
        </div>
        <div class="support-chat-widget__form-row">
          <span>Nhân viên hỗ trợ sẽ phản hồi tại đây.</span>
        </div>
      </form>
    </section>
  </div>

  <style>
    .support-chat-widget {
      position: fixed;
      right: 24px;
      bottom: 88px;
      z-index: 1080;
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      gap: 14px;
    }

    .support-chat-widget__trigger {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      width: 200px;
      height: 52px;
      box-sizing: border-box;
      border: 1px solid #C8DACF;
      border-radius: 999px;
      padding: 8px 16px;
      background: #EBF2EE;
      color: #183B2B;
      box-shadow: 0 4px 14px rgba(24, 59, 43, 0.1);
      font-weight: 600;
      transition: all 0.22s ease;
    }

    .support-chat-widget__trigger:hover {
      transform: translateY(-2px);
      background: #DEEAE3;
    }

    .support-chat-widget.is-open .support-chat-widget__trigger {
      display: none;
    }

    .support-chat-widget__trigger-icon {
      width: 34px;
      height: 34px;
      border-radius: 6px;
      display: grid;
      place-items: center;
      background: rgba(24, 59, 43, 0.1);
      font-size: 16px;
      color: #183B2B;
    }

    .support-chat-widget__trigger-icon i {
      transition: transform 0.24s ease;
    }

    .support-chat-widget.is-open .support-chat-widget__trigger-icon i {
      transform: scale(1.08);
    }

    .support-chat-widget__trigger-text {
      display: grid;
      text-align: left;
      line-height: 1.2;
    }

    .support-chat-widget__trigger-text small {
      color: #183B2B;
      font-size: 11px;
      font-weight: 500;
      opacity: 0.8;
    }

    .support-chat-widget__panel {
      width: min(460px, calc(100vw - 24px));
      max-height: min(78vh, 760px);
      border-radius: 12px;
      overflow: hidden;
      background: #fff;
      box-shadow: 0 10px 30px rgba(15, 23, 42, 0.12);
      border: 1px solid var(--border);
      display: flex;
      flex-direction: column;
      opacity: 0;
      transform: translateY(18px) scale(0.96);
      transform-origin: bottom right;
      pointer-events: none;
      transition: opacity 0.22s ease, transform 0.28s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.28s ease;
      will-change: transform, opacity;
    }

    .support-chat-widget__panel[hidden] {
      display: none !important;
    }

    .support-chat-widget.is-open .support-chat-widget__panel {
      opacity: 1;
      transform: translateY(0) scale(1);
      pointer-events: auto;
      box-shadow: 0 34px 70px rgba(15, 23, 42, 0.24);
    }

    body.support-chat-expanded {
      overflow: hidden;
    }

    .support-chat-widget.is-open.is-expanded {
      inset: 0 !important;
      bottom: var(--chat-keyboard-offset, 0px) !important;
      top: auto !important;
      width: auto;
      height: 100vh;
      height: var(--chat-viewport-height, 100dvh);
      z-index: 2050 !important;
      align-items: stretch;
    }

    .support-chat-widget.is-open.is-expanded .support-chat-widget__panel {
      width: 100%;
      height: 100%;
      max-height: none;
      border: 0;
      border-radius: 0;
      box-shadow: none;
      transform: none;
      transition: none;
    }

    .support-chat-widget__panel-head {
      display: flex;
      justify-content: space-between;
      gap: 12px;
      align-items: flex-start;
      padding: 18px 20px;
      background: #F3F7F4;
      border-bottom: 1px solid var(--border);
    }

    .support-chat-widget.is-expanded .support-chat-widget__panel-head {
      padding-top: max(18px, env(safe-area-inset-top));
      padding-right: max(20px, env(safe-area-inset-right));
      padding-left: max(20px, env(safe-area-inset-left));
    }

    .support-chat-widget__panel-title {
      font-size: 16px;
      font-weight: 800;
      color: #183B2B;
    }

    .support-chat-widget__panel-subtitle {
      margin-top: 4px;
      color: #52675D;
      font-size: 13px;
      line-height: 1.5;
    }

    .support-chat-widget__panel-actions {
      display: flex;
      gap: 8px;
      flex: 0 0 auto;
    }

    .support-chat-widget__expand,
    .support-chat-widget__close {
      width: 36px;
      height: 36px;
      border-radius: 50%;
      border: 1px solid var(--border);
      background: #fff;
      color: #183B2B;
    }

    .support-chat-widget__expand[aria-pressed='true'],
    .support-chat-widget__expand:hover,
    .support-chat-widget__close:hover {
      background: #E5EEE8;
      color: #183B2B;
    }

    .support-chat-widget__stream {
      flex: 1 1 340px;
      min-height: 0;
      max-height: 520px;
      overflow-y: auto;
      padding: 18px;
      background: #F8FAF8;
    }

    .support-chat-widget.is-expanded .support-chat-widget__stream {
      min-height: 0;
      max-height: none;
      overscroll-behavior: contain;
    }

    .support-chat-widget.is-expanded .support-chat-widget__empty {
      min-height: 100%;
    }

    .support-chat-widget__empty {
      min-height: 220px;
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: center;
      gap: 12px;
      text-align: center;
      color: #6b7280;
      padding: 16px;
    }

    .support-chat-widget__empty i {
      font-size: 30px;
      color: var(--brand);
    }

    .support-chat-widget__bubble-row {
      display: flex;
      margin-bottom: 12px;
    }

    .support-chat-widget__bubble-row--staff {
      justify-content: flex-start;
    }

    .support-chat-widget__bubble-row--customer {
      justify-content: flex-end;
    }

    .support-chat-widget__bubble {
      max-width: 82%;
      border-radius: 14px;
      padding: 12px 14px;
    }

    .support-chat-widget__bubble--customer {
      background: #E5EEE8;
      color: #183B2B;
      border: 1px solid #CFDED4;
      border-bottom-right-radius: 5px;
    }

    .support-chat-widget__bubble--staff {
      background: #fff;
      color: #203329;
      border: 1px solid var(--border);
      border-bottom-left-radius: 5px;
    }

    .support-chat-widget__bubble-author {
      font-size: 12px;
      font-weight: 800;
      margin-bottom: 4px;
    }

    .support-chat-widget__bubble-text {
      line-height: 1.6;
      word-break: break-word;
    }

    .support-chat-widget__bubble-time {
      margin-top: 8px;
      font-size: 12px;
      opacity: 0.78;
    }

    .support-chat-widget__form {
      position: relative;
      flex-shrink: 0;
      border-top: 1px solid var(--border);
      padding: 16px 18px 18px;
      background: #fff;
    }

    .support-chat-widget.is-expanded .support-chat-widget__form {
      padding-right: max(18px, env(safe-area-inset-right));
      padding-bottom: max(18px, env(safe-area-inset-bottom));
      padding-left: max(18px, env(safe-area-inset-left));
    }

    .support-chat-widget__composer {
      display: grid;
      grid-template-columns: 46px minmax(0, 1fr) auto;
      gap: 10px;
      align-items: end;
    }

    .support-chat-widget__icon-btn {
      width: 46px;
      height: 46px;
      border-radius: 14px;
      border: 1px solid var(--border);
      background: #F3F7F4;
      color: #183B2B;
      font-size: 18px;
      transition: background 0.15s ease;
    }

    .support-chat-widget__icon-btn:hover,
    .support-chat-widget__icon-btn[aria-expanded='true'] {
      background: #E5EEE8;
    }

    .support-chat-widget__textarea {
      resize: none;
      min-height: 46px;
      max-height: 120px;
      border-color: var(--border);
      background: #F8FAF8;
      border-radius: 12px;
      padding: 12px 14px;
      line-height: 1.5;
    }

    .support-chat-widget__textarea:focus {
      border-color: var(--brand);
      box-shadow: 0 0 0 .2rem rgba(45, 90, 39, .14);
    }

    .support-chat-widget__submit {
      border: 0;
      background: var(--brand);
      color: #fff;
      font-weight: 700;
      border-radius: 12px;
      min-width: 74px;
      height: 46px;
      padding-inline: 18px;
    }

    .support-chat-widget__submit:hover,
    .support-chat-widget__submit:focus-visible {
      background: var(--brand-2);
      color: #fff;
    }

    .support-chat-widget__sticker-tray {
      position: absolute;
      inset-inline: 10px;
      bottom: calc(100% + 8px);
      z-index: 1;
      max-height: min(180px, 40vh);
      overflow-y: auto;
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      padding: 10px;
      border-radius: 16px;
      background: #F3F7F4;
      border: 1px solid var(--border);
    }

    .support-chat-widget__sticker-tray[hidden] {
      display: none;
    }

    .support-chat-widget__sticker {
      width: 40px;
      height: 40px;
      border: 0;
      border-radius: 12px;
      background: #fff;
      font-size: 20px;
      line-height: 1;
    }

    .support-chat-widget__sticker:hover {
      background: #E5EEE8;
    }

    .support-chat-widget__form-row {
      margin-top: 10px;
      display: flex;
      justify-content: flex-start;
      align-items: center;
      gap: 12px;
      color: #6b7280;
      font-size: 12px;
    }

    @media (max-width: 767.98px) {
      .support-chat-widget__trigger {
        justify-content: center;
      }

      .support-chat-widget__panel-head,
      .support-chat-widget__form {
        flex-shrink: 0;
        padding: 8px 10px;
      }

      .support-chat-widget__expand,
      .support-chat-widget__close {
        min-width: 44px;
        min-height: 44px;
      }

      .support-chat-widget__stream,
      .support-chat-widget.is-expanded .support-chat-widget__stream {
        min-height: 0;
        max-height: none;
        overscroll-behavior: contain;
      }

      .support-chat-widget__textarea {
        min-width: 0;
        font-size: 16px;
      }

      .support-chat-widget__form-row {
        flex-direction: column;
        align-items: stretch;
      }
    }
  </style>

  <script>
    document.addEventListener('DOMContentLoaded', function () {
      var widget = document.querySelector('[data-support-chat-widget]');
      if (!widget) {
        return;
      }

      var panel = widget.querySelector('[data-support-chat-panel]');
      var trigger = widget.querySelector('[data-support-chat-toggle]');
      var closeButton = widget.querySelector('[data-support-chat-close]');
      var expandButton = widget.querySelector('[data-support-chat-expand]');
      var stream = widget.querySelector('[data-support-chat-stream]');
      var form = widget.querySelector('.support-chat-widget__form');
      var textarea = widget.querySelector('.support-chat-widget__textarea');
      var stickerToggle = widget.querySelector('[data-support-chat-sticker-toggle]');
      var stickerTray = widget.querySelector('[data-support-chat-sticker-tray]');
      var stickers = widget.querySelectorAll('[data-support-chat-sticker]');
      var externalTriggers = document.querySelectorAll('[data-support-chat-toggle]');
      var reopenStorageKey = 'supportChatReopen';
      var expandedStorageKey = 'supportChatExpanded';
      var closeTimer = null;

      var emitLayoutState = function () {
        window.dispatchEvent(new CustomEvent('skinsyntax:support-chat-layout', {
          detail: {
            open: widget.classList.contains('is-open'),
            height: widget.offsetHeight || 0,
            bottom: parseFloat(window.getComputedStyle(widget).bottom) || 0,
          }
        }));
      };

      var scrollToBottom = function () {
        if (stream) {
          stream.scrollTop = stream.scrollHeight;
        }
      };

      var syncExpandedState = function () {
        var expanded = widget.classList.contains('is-expanded');
        var open = widget.classList.contains('is-open');
        document.body.classList.toggle('support-chat-expanded', expanded && open);
        if (expandButton) {
          expandButton.setAttribute('aria-pressed', expanded ? 'true' : 'false');
          expandButton.setAttribute('aria-label', expanded ? 'Thu nhỏ chat hỗ trợ' : 'Phóng to chat hỗ trợ');
          expandButton.setAttribute('title', expanded ? 'Thu nhỏ' : 'Phóng to');
          expandButton.innerHTML = expanded
            ? '<i class="fa-solid fa-compress"></i>'
            : '<i class="fa-solid fa-expand"></i>';
        }
        try {
          window.sessionStorage.setItem(expandedStorageKey, expanded ? '1' : '0');
        } catch (error) {
        }
        emitLayoutState();
      };

      var openWidget = function () {
        if (!panel || !trigger) {
          return;
        }
        if (closeTimer) {
          window.clearTimeout(closeTimer);
          closeTimer = null;
        }
        panel.hidden = false;
        window.requestAnimationFrame(function () {
          trigger.setAttribute('aria-expanded', 'true');
          widget.classList.add('is-open');
          syncExpandedState();
          scrollToBottom();
          if (textarea) {
            textarea.focus({ preventScroll: true });
          }
        });
      };

      var closeStickerTray = function () {
        if (!stickerTray || !stickerToggle) {
          return;
        }
        stickerTray.hidden = true;
        stickerToggle.setAttribute('aria-expanded', 'false');
      };

      var openStickerTray = function () {
        if (!stickerTray || !stickerToggle) {
          return;
        }
        stickerTray.hidden = false;
        stickerToggle.setAttribute('aria-expanded', 'true');
      };

      var closeWidget = function () {
        if (!panel || !trigger) {
          return;
        }
        trigger.setAttribute('aria-expanded', 'false');
        var wasExpanded = widget.classList.contains('is-expanded');
        if (wasExpanded) {
          panel.hidden = true;
        }
        widget.classList.remove('is-open');
        widget.classList.remove('is-expanded');
        closeStickerTray();
        trigger.focus({ preventScroll: true });
        syncExpandedState();
        if (closeTimer) {
          window.clearTimeout(closeTimer);
        }
        if (!wasExpanded) {
          closeTimer = window.setTimeout(function () {
            panel.hidden = true;
            closeTimer = null;
            emitLayoutState();
          }, 280);
        }
        try {
          window.sessionStorage.removeItem(reopenStorageKey);
        } catch (error) {
        }
      };

      externalTriggers.forEach(function (button) {
        button.addEventListener('click', function (event) {
          event.preventDefault();
          if (panel.hidden) {
            openWidget();
          } else if (button === trigger) {
            closeWidget();
          } else {
            openWidget();
          }
        });
      });

      if (closeButton) {
        closeButton.addEventListener('click', function () {
          closeWidget();
        });
      }

      if (expandButton) {
        expandButton.addEventListener('click', function () {
          widget.classList.toggle('is-expanded');
          syncExpandedState();
          scrollToBottom();
        });
      }

      if (form) {
        form.addEventListener('submit', function () {
          try {
            window.sessionStorage.setItem(reopenStorageKey, '1');
          } catch (error) {
          }
        });
      }

      if (stickerToggle) {
        stickerToggle.addEventListener('click', function () {
          if (!stickerTray) {
            return;
          }
          if (stickerTray.hidden) {
            openStickerTray();
          } else {
            closeStickerTray();
          }
        });
      }

      stickers.forEach(function (button) {
        button.addEventListener('click', function () {
          if (!textarea) {
            return;
          }
          var sticker = button.getAttribute('data-support-chat-sticker') || '';
          var currentValue = textarea.value.trim();
          textarea.value = currentValue ? (textarea.value + ' ' + sticker) : sticker;
          textarea.focus();
          textarea.dispatchEvent(new Event('input', { bubbles: true }));
        });
      });

      document.addEventListener('click', function (event) {
        if (!widget.contains(event.target)) {
          closeStickerTray();
        }
      });

      document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && widget.classList.contains('is-open')) {
          if (stickerTray && !stickerTray.hidden) {
            closeStickerTray();
          } else {
            closeWidget();
          }
        }
      });

      try {
        if (window.sessionStorage.getItem(reopenStorageKey) === '1') {
          widget.classList.toggle('is-expanded', window.sessionStorage.getItem(expandedStorageKey) === '1');
          openWidget();
          window.sessionStorage.removeItem(reopenStorageKey);
        }
      } catch (error) {
      }

      scrollToBottom();
      syncExpandedState();

      window.addEventListener('resize', function () {
        emitLayoutState();
      });
    });
  </script>
<?php endif; ?>
