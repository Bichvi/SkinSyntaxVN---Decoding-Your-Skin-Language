<div class="header-notice-content" data-header-notices
     data-list-url="<?= h(BASE_URL . '/index.php?r=customer_notifications') ?>"
     data-read-url="<?= h(BASE_URL . '/index.php?r=customer_notifications_read') ?>"
     data-notice-view="<?= !empty($fullNotificationList) ? 'full' : 'compact' ?>">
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
  <div class="header-notice-list" data-notice-list></div>
  <template data-notice-template>
    <a class="header-notice-item" data-notice-item>
      <span class="header-notice-icon" data-notice-icon aria-hidden="true"><i class="far fa-bell"></i></span>
      <span class="header-notice-copy">
        <strong data-notice-title></strong>
        <small data-notice-message></small>
        <time data-notice-time></time>
      </span>
      <span class="header-notice-unread" data-notice-unread aria-label="Chưa đọc"></span>
    </a>
  </template>
  <noscript><a href="<?= h(BASE_URL . '/index.php?r=hoso&tab=orders#tab-orders') ?>">Xem trạng thái đơn hàng</a></noscript>
</div>
