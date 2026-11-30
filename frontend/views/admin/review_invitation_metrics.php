<?php
$inviteFilters = $invitationReport['filters'];
$inviteSummary = $invitationReport['summary'];
?>
<section class="admin-card mb-3 p-3" id="review-invitations" aria-labelledby="review-invitations-title">
    <h2 class="h6 fw-bold mb-3" id="review-invitations-title">Lời mời đánh giá</h2>
    <form class="row g-2 align-items-end" method="get" action="index.php#review-invitations">
        <input type="hidden" name="r" value="staff_reviews">
        <input type="hidden" name="invite_metrics" value="1">
        <label class="col-6 col-lg">
            <span class="form-label small mb-1">Từ ngày</span>
            <input class="form-control form-control-sm" name="invite_from" type="date" value="<?= h($inviteFilters['invite_from']) ?>">
        </label>
        <label class="col-6 col-lg">
            <span class="form-label small mb-1">Đến ngày</span>
            <input class="form-control form-control-sm" name="invite_to" type="date" value="<?= h($inviteFilters['invite_to']) ?>">
        </label>
        <label class="col-6 col-lg">
            <span class="form-label small mb-1">SKU</span>
            <input class="form-control form-control-sm" name="invite_sku" type="text" maxlength="80" value="<?= h($inviteFilters['invite_sku']) ?>">
        </label>
        <label class="col-6 col-lg">
            <span class="form-label small mb-1">Trạng thái lời mời</span>
            <select class="form-select form-select-sm" name="invite_state">
                <option value="">Tất cả</option>
                <?php foreach (ProductReviewInvitations::STATES as $value => $label): ?>
                    <option value="<?= h($value) ?>"<?= $inviteFilters['invite_state'] === $value ? ' selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="col-12 col-lg-auto">
            <button class="btn btn-sm btn-outline-secondary" type="submit">Lọc lời mời</button>
        </div>
    </form>
    <?php if ($invitationReport['error'] !== ''): ?>
        <p class="text-danger small mt-3 mb-0" role="alert"><?= h($invitationReport['error']) ?></p>
    <?php elseif ($inviteSummary): ?>
        <dl class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-2 mt-3 mb-2">
            <?php foreach ([
                'pending' => 'Sản phẩm chờ đánh giá', 'customers' => 'Khách đã được mời',
                'eligible_customers'=>'Khách còn đủ điều kiện xét mời', 'created'=>'Lời mời đã tạo', 'displayed'=>'Đã hiển thị',
                'viewed'=>'Đã xem','dismissed'=>'Đã bỏ qua','immature'=>'Chưa đủ 30 ngày','mature'=>'Đủ 30 ngày',
                'muted'=>'Khách đã tắt lời mời','matching_state'=>'Đã phát khớp trạng thái',
                'sent' => 'Lời mời đã phát', 'total_reviews' => 'Đánh giá nhận được',
                'received' => 'Đánh giá từ nhóm được mời', 'rate' => 'Tỷ lệ phản hồi',
            ] as $key => $label): ?>
                <div class="col" data-invite-metric="<?= h($key) ?>">
                    <dt class="small text-muted fw-normal"><?= h($label) ?></dt>
                    <dd class="fw-semibold fs-5 mb-0"><?=
                        $key !== 'rate' ? number_format($inviteSummary[$key], 0, ',', '.')
                            : ($inviteSummary['rate'] === null ? '—' : number_format($inviteSummary['rate'], 1, ',', '.') . '%')
                    ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
        <p class="small text-muted mb-0">Tỷ lệ tính theo lần phát đầu trong khoảng ngày đã chọn và các lời mời đã đủ 30 ngày. Bộ lọc trạng thái chỉ áp dụng cho số lời mời khớp trạng thái. Dòng chờ và khách tắt lời mời được đếm ở thời điểm hiện tại.</p>
    <?php endif; ?>
</section>
