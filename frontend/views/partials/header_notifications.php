<div class="header-notice-content" data-header-notices
     data-summary-url="<?= h(BASE_URL . '/index.php?r=reward_summary') ?>"
     data-read-key="<?= h($notificationKey) ?>">
  <div class="header-notice-actions">
    <?php if (!empty($fullNotificationList)): ?>
      <div class="header-notice-filters" role="group" aria-label="Lọc thông báo">
        <button type="button" data-notice-filter="all" aria-pressed="true">Tất cả</button>
        <button type="button" data-notice-filter="unread" aria-pressed="false">Chưa đọc</button>
      </div>
    <?php else: ?>
      <button type="button" data-notice-view-all aria-controls="headerNoticeInbox" aria-haspopup="dialog">Xem tất cả</button>
    <?php endif; ?>
    <button type="button" data-notice-mark-all aria-disabled="true">Đánh dấu tất cả đã đọc</button>
  </div>
  <p class="header-notice-status" data-notice-status role="status"></p>
  <button class="header-notice-retry" data-notice-retry type="button" hidden>Thử lại</button>
  <a class="header-notice-item" data-notice-item href="<?= h(BASE_URL . '/index.php?r=phan_thuong') ?>" hidden>
    <i class="fas fa-gift" aria-hidden="true"></i>
    <span>
      <strong>Điểm danh nhận Xu</strong>
      <small>Bạn có thể điểm danh hôm nay.</small>
    </span>
    <span class="header-notice-unread" data-notice-unread hidden>Chưa đọc</span>
  </a>
  <noscript><a href="<?= h(BASE_URL . '/index.php?r=phan_thuong') ?>">Xem trạng thái điểm danh</a></noscript>
</div>
