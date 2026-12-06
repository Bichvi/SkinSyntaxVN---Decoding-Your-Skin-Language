<?php
$reviewPendingUrl = BASE_URL . '/index.php?r=hoso&tab=review-pending';
$reviewInvitationCsrf = $reviewInvitationCsrf ?? '';
?>
<section class="bg-white border rounded-3 p-3 p-md-4" aria-labelledby="pending-review-title">
  <h2 class="h5 mb-3" id="pending-review-title">Sản phẩm chờ đánh giá</h2>
  <?php if (!empty($reviewPending['items']) && ProductReviewReward::enabled()): ?>
    <p class="alert alert-warning mb-3"><i class="fa-solid fa-coins me-1" aria-hidden="true"></i>
      <strong>Tối đa <?= ProductReviewReward::BASE_XU + 2 * ProductReviewReward::BONUS_XU ?> Xu mỗi đánh giá.</strong>
      Viết chi tiết và thêm ảnh để nhận thêm Xu, trong hạn mức mỗi ngày.
    </p>
  <?php endif; ?>
  <?php if (!empty($noticeCount)): ?>
    <p role="status" class="alert alert-info">Bạn có <?= (int)$noticeCount ?> sản phẩm được mời đánh giá trong lần thông báo này.</p>
  <?php endif; ?>
  <?php if ($reviewInvitationCsrf !== ''): ?>
    <form method="post" action="<?= h($reviewPendingUrl) ?>" class="mb-3">
      <input type="hidden" name="review_csrf" value="<?= h($reviewInvitationCsrf) ?>">
      <input type="hidden" name="review_action" value="preference">
      <input type="hidden" name="enabled" value="<?= $invitePreference ? '0' : '1' ?>">
      <button class="btn btn-outline-secondary btn-sm"><?= $invitePreference ? 'Tắt lời mời đánh giá' : 'Bật lời mời đánh giá' ?></button>
    </form>
  <?php endif; ?>
  <?php if ($reviewPending === null): ?>
    <p class="mb-0" role="status">Chưa tải được sản phẩm chờ đánh giá. Vui lòng thử lại.</p>
  <?php elseif ($reviewPending['items'] === []): ?>
    <?php $renderAccountEmpty('Chưa có sản phẩm chờ đánh giá', 'Sản phẩm đủ điều kiện đánh giá sẽ xuất hiện tại đây sau khi đơn hàng hoàn tất.', 'Xem đơn hàng', $accountOrdersUrl); ?>
  <?php else: ?>
    <ul class="list-unstyled mb-0">
      <?php foreach ($reviewPending['items'] as $item): ?>
        <?php
          $reviewUrl = BASE_URL . '/index.php?' . http_build_query([
              'r' => 'chitiet', 'id' => $item['product_id'], 'tab' => 'danh-gia',
              'review_order' => $item['order_id'], 'review_item' => $item['order_item_id'],
          ]) . '#tab-danh-gia';
          $date = ProductReviewInvitations::dateMillis($item['order_date']);
          $dateText = $date > 0 ? (new DateTimeImmutable('@' . intdiv($date, 1000)))
              ->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('d/m/Y') : '';
        ?>
        <li class="d-flex flex-column flex-sm-row align-items-sm-center gap-3 py-3 border-top" data-pending-review-item>
          <div class="d-flex align-items-center gap-3 flex-grow-1">
            <img class="border rounded object-fit-contain flex-shrink-0" width="64" height="64" loading="lazy" src="<?= h(resolve_image_url($item['image'])) ?>" alt="">
            <div class="text-break">
              <div class="fw-semibold"><?= h($item['name']) ?></div>
              <?php if ($item['variant'] !== ''): ?><div class="small text-muted"><?= h($item['variant']) ?></div><?php endif; ?>
              <div class="small text-muted">Đơn #<?= h($item['order_id']) ?><?= $dateText !== '' ? ' · Đặt ngày ' . h($dateText) : '' ?></div>
              <?php $completed = ProductReviewInvitations::dateMillis($item['completed_date'] ?? null); ?>
              <?php if ($completed): ?><div class="small text-muted">Hoàn tất ngày <?= h(date('d/m/Y',intdiv($completed,1000))) ?></div><?php endif; ?>
              <?php if ($item['state'] === 'sent'): ?>
                <span class="badge bg-success-subtle text-success-emphasis mt-1">Được mời đánh giá</span>
                <?php if ($item['reminder_due']): ?><small class="d-block">Có thể nhắc từ <?= h(date('d/m/Y', intdiv($item['reminder_due'],1000))) ?></small><?php endif; ?>
              <?php elseif ($item['state'] !== 'not_sent'): ?>
                <small><?= h(ProductReviewInvitations::STATES[$item['state']] ?? '') ?></small>
              <?php endif; ?>
            </div>
          </div>
          <?php if ($reviewInvitationCsrf !== '' && in_array($item['state'],['not_sent','sent','pending','viewed'],true)): ?>
            <form method="post" action="<?= h($reviewPendingUrl) ?>" data-invite-state="<?= h($item['state']) ?>">
              <input type="hidden" name="review_action" value="dismiss">
              <input type="hidden" name="review_csrf" value="<?= h($reviewInvitationCsrf) ?>">
              <?php foreach (['product_id','order_id','order_item_id'] as $field): ?>
                <input type="hidden" name="<?= h($field) ?>" value="<?= h($item[$field]) ?>">
              <?php endforeach; ?>
              <button class="btn btn-link btn-sm">Bỏ qua</button>
            </form>
          <?php endif; ?>
          <?php if ($item['state'] === 'sent' && $reviewInvitationCsrf !== ''): ?>
            <form class="flex-shrink-0" method="post" action="<?= h($reviewPendingUrl) ?>">
              <input type="hidden" name="open_review_invitation" value="1">
              <input type="hidden" name="review_csrf" value="<?= h($reviewInvitationCsrf) ?>">
              <input type="hidden" name="product_id" value="<?= h($item['product_id']) ?>">
              <input type="hidden" name="order_id" value="<?= h($item['order_id']) ?>">
              <input type="hidden" name="order_item_id" value="<?= h($item['order_item_id']) ?>">
              <button type="submit" class="btn btn-sm btn-outline-brand w-100" aria-label="<?= h('Viết đánh giá ' . $item['name'] . ', đơn ' . $item['order_id']) ?>">Viết đánh giá</button>
            </form>
          <?php else: ?>
            <a class="btn btn-sm btn-outline-brand flex-shrink-0" href="<?= h($reviewUrl) ?>" aria-label="<?= h('Viết đánh giá ' . $item['name'] . ', đơn ' . $item['order_id']) ?>">Viết đánh giá</a>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($reviewPending['pages'] > 1): ?>
      <nav class="d-flex justify-content-between align-items-center gap-2 mt-3 border-top pt-3" aria-label="Trang sản phẩm chờ đánh giá">
        <?php $page = $reviewPending['page']; ?>
        <span><?php if ($page > 1): ?><a href="<?= h($reviewPendingUrl . '&review_pending_page=' . ($page - 1) . '#tab-review-pending') ?>">Trang trước</a><?php endif; ?></span>
        <span class="small text-muted">Trang <?= (int)$page ?>/<?= (int)$reviewPending['pages'] ?></span>
        <span><?php if ($page < $reviewPending['pages']): ?><a href="<?= h($reviewPendingUrl . '&review_pending_page=' . ($page + 1) . '#tab-review-pending') ?>">Trang sau</a><?php endif; ?></span>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
<details class="border rounded p-3 mt-3"><summary>Đã đánh giá (<?= count($customerReviews) ?>)</summary>
  <?php foreach ($customerReviews as $review): ?><p><?= h($review['tieu_de'] ?? '') ?> · <?= (int)$review['so_sao'] ?>/5 · SKU <?= h($review['ma_san_pham']) ?></p><?php endforeach; ?>
</details>
<details class="border rounded p-3 mt-2"><summary>Lịch sử lời mời (<?= count($reviewHistory) ?>)</summary>
  <?php foreach ($reviewHistory as $invite):
    $state = isset($invite['reviewed_at']) ? 'reviewed' : (isset($invite['dismissed_at']) ? 'dismissed' : (isset($invite['account_seen_at']) ? 'viewed' : (isset($invite['account_sent_at']) ? 'sent' : 'pending')));
  ?><p>Đơn #<?= h($invite['order_id']) ?> · SKU <?= h($invite['product_id']) ?> · <?= h(ProductReviewInvitations::STATES[$state]) ?></p><?php endforeach; ?>
</details>
<script>
document.querySelectorAll('form[data-invite-state="sent"]').forEach(form => {
  let timer;
  const observer = new IntersectionObserver(entries => {
    clearTimeout(timer);
    if (entries[0].intersectionRatio >= 0.5) timer = setTimeout(async () => {
      if (document.hidden) return;
      const body = new FormData(form);
      body.set('review_action','display');
      try { if ((await fetch(form.action,{method:'POST',body})).ok) observer.disconnect(); } catch (_) {}
    },1000);
  },{threshold:0.5});
  observer.observe(form);
});
</script>
