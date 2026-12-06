<?php
use MongoDB\BSON\UTCDateTime;

$reviews = $reviews ?? [];
$selectedReview = $selectedReview ?? null;
$selectedReviewId = (int)($selectedReviewId ?? 0);
$selectedReviewRef = (string)($selectedReviewRef ?? '');
$reviewSummary = $reviewSummary ?? ['total' => 0, 'pending' => 0, 'replied' => 0];
$reviewSku = (string)($filters['review_sku'] ?? '');
$reviewStatus = (string)($filters['review_status'] ?? '');
$q = trim((string)($q ?? ''));
$filters = $filters ?? [];
$filterOptions = $filterOptions ?? [];
$soSao = (int)($filters['so_sao'] ?? 0);
$trangThaiPhanHoi = trim((string)($filters['trang_thai_phan_hoi'] ?? ''));
$trangThaiDon = trim((string)($filters['trang_thai_don'] ?? ''));
$khoangNgay = trim((string)($filters['khoang_ngay'] ?? ''));
$maKh = trim((string)($filters['ma_kh'] ?? ''));
$maVanDon = trim((string)($filters['ma_van_don'] ?? ''));
$sdtKhachHang = trim((string)($filters['sdt_khach_hang'] ?? ''));
$limit = max(10, min(200, (int)($filters['limit'] ?? 60)));

$formatDate = static function ($value): string {
    if ($value instanceof UTCDateTime) {
        return $value->toDateTime()->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('d/m/Y H:i');
    }
    $text = trim((string)($value ?? ''));
    if ($text === '' || $text === '0') return 'Chưa có ngày';
    $ts = strtotime($text);
    return ($ts !== false && $ts > 0) ? date('d/m/Y H:i', $ts) : 'Chưa có ngày';
};

$baseQuery = [
    'r' => 'staff_reviews',
    'q' => $q,
    'so_sao' => $soSao > 0 ? (string)$soSao : '',
    'review_sku' => $reviewSku,
    'review_status' => $reviewStatus,
    'trang_thai_phan_hoi' => $trangThaiPhanHoi,
    'trang_thai_don' => $trangThaiDon,
    'khoang_ngay' => $khoangNgay,
    'ma_kh' => $maKh,
    'ma_van_don' => $maVanDon,
    'sdt_khach_hang' => $sdtKhachHang,
    'limit' => (string)$limit,
];
$returnQuery = $baseQuery;
$returnQuery['detail'] = (string)$selectedReviewId;
$returnQuery['review_ref'] = $selectedReviewRef;
unset($returnQuery['r']);
$returnQueryString = http_build_query(array_filter($returnQuery, static fn($v) => (string)$v !== ''));
?>

<div class="container-fluid px-4 py-4">
    <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-3">
        <div>
            <h1 class="h4 fw-bold mb-0" style="color: var(--admin-text);">Đánh giá sản phẩm</h1>
        </div>
        <a class="btn btn-sm btn-outline-secondary" href="index.php?r=staff_reviews&amp;invite_metrics=1#review-invitations">Báo cáo lời mời đánh giá</a>
    </div>
    <p class="small text-muted mb-3">
        Tổng: <strong><?= (int)$reviewSummary['total'] ?></strong>
        <span class="ms-3">Chờ duyệt: <strong><?= (int)$reviewSummary['pending'] ?></strong></span>
        <span class="ms-3">Đã phản hồi: <strong><?= (int)$reviewSummary['replied'] ?></strong></span>
    </p>

    <?php if (isset($invitationReport)): ?>
        <?php require __DIR__ . '/review_invitation_metrics.php'; ?>
    <?php endif; ?>

    <div class="admin-card mb-3 p-3" style="border-radius: 8px !important;">
        <form class="row g-2" method="get" action="index.php" data-live-filter="true" data-live-target="#reviewList" data-live-also="#reviewDetail">
            <input type="hidden" name="r" value="staff_reviews">
            <div class="col-lg-4 col-md-6">
                <input type="text" class="form-control" name="q" autocomplete="off" value="<?= h($q) ?>" placeholder="Tìm đánh giá hoặc sản phẩm" aria-label="Tìm đánh giá" style="border-radius: 6px; border-color: var(--admin-border); font-size: 0.85rem;">
            </div>
            <div class="col-lg-2 col-md-3">
                <select class="form-select" name="so_sao" style="border-radius: 6px; border-color: var(--admin-border); font-size: 0.85rem;">
                    <option value="">Tất cả sao</option>
                    <?php foreach ([5,4,3,2,1] as $star): ?>
                        <option value="<?= $star ?>" <?= $soSao === $star ? 'selected' : '' ?>><?= $star ?> Sao</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2 col-md-3">
                <select class="form-select" name="trang_thai_phan_hoi" style="border-radius: 6px; border-color: var(--admin-border); font-size: 0.85rem;">
                    <option value="">Tất cả phản hồi</option>
                    <option value="chua_phan_hoi" <?= $trangThaiPhanHoi === 'chua_phan_hoi' ? 'selected' : '' ?>>Chưa phản hồi</option>
                    <option value="da_phan_hoi" <?= $trangThaiPhanHoi === 'da_phan_hoi' ? 'selected' : '' ?>>Đã phản hồi</option>
                </select>
            </div>
            <div class="col-lg-4 col-md-4 d-flex gap-2">
                <input type="text" class="form-control" name="ma_van_don" autocomplete="off" value="<?= h($maVanDon) ?>" placeholder="Mã đơn" aria-label="Mã đơn hàng" style="border-radius: 6px; border-color: var(--admin-border); font-size: 0.85rem;">
                <button type="submit" class="btn text-white fw-semibold px-3" style="background: #183B2B; border-radius: 6px; font-size: 0.85rem;">Lọc</button>
                <a href="index.php?r=staff_reviews" class="btn btn-outline-secondary text-nowrap px-3" style="border-radius: 6px; font-size: 0.85rem;">Đặt lại</a>
            </div>
            <div class="col-md-4">
                <input class="form-control" name="review_sku" aria-label="Mã sản phẩm" placeholder="Mã sản phẩm" value="<?= h($reviewSku) ?>">
            </div>
            <div class="col-md-4">
                <select class="form-select" name="review_status" aria-label="Trạng thái hiển thị">
                    <?php foreach (['' => 'Tất cả trạng thái', 'cho_duyet' => 'Chờ duyệt', 'hien_thi' => 'Đang hiển thị', 'an' => 'Đã ẩn'] as $value => $label): ?>
                        <option value="<?= h($value) ?>" <?= $reviewStatus === $value ? 'selected' : '' ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
    </div>

    <div class="row g-4">
        <!-- Reviews List Panel (Left) -->
        <div class="col-xl-5 live-region" id="reviewList" aria-live="polite">
            <div class="admin-card p-0 overflow-hidden mb-0" style="border-radius: 8px !important;">
                <div class="p-3 border-bottom background-subtle d-flex align-items-center justify-content-between">
                    <h6 class="fw-bold mb-0" style="color: var(--admin-text);">Đánh giá</h6>
                    <span class="badge bg-secondary-subtle text-secondary px-2 py-0.5" style="border-radius: 4px; font-size: 0.75rem;"><?= count($reviews) ?></span>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($reviews)): ?>
                        <div class="text-muted text-center py-5">Hiện chưa có đánh giá nào cần phản hồi.</div>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($reviews as $review): ?>
                                <?php
                                    $itemId = (int)($review['ma_danh_gia'] ?? 0);
                                    $query = $baseQuery;
                                    $query['detail'] = (string)$itemId;
                                    $query['review_ref'] = (string)($review['review_ref'] ?? '');
                                    $detailUrl = 'index.php?' . http_build_query(array_filter($query, static fn($v) => (string)$v !== ''));
                                    $isActive = $query['review_ref'] !== '' ? $query['review_ref'] === $selectedReviewRef
                                        : $itemId > 0 && $itemId === $selectedReviewId && $selectedReviewRef === '';
                                    $hasReply = trim((string)($review['phan_hoi'] ?? '')) !== '';
                                    $starCount = max(0, min(5, (int)($review['so_sao'] ?? 0)));
                                ?>
                                <a class="list-group-item list-group-item-action p-3 border-bottom <?= $isActive ? 'bg-light border-start border-3 border-dark' : '' ?>" href="<?= h($detailUrl) ?>">
                                    <div class="d-flex gap-2.5 gap-2 align-items-start">
                                        <img src="<?= h(resolve_image_url($review['link_hinh_anh'] ?? '')) ?>" alt="" style="width:44px;height:44px;object-fit:cover;border-radius:6px;border:1px solid var(--admin-border);" onerror="this.style.display='none'">
                                        <div class="flex-grow-1" style="min-width:0;">
                                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-1">
                                                <div class="fw-semibold small" style="color: var(--admin-text);">#<?= h((string)$itemId) ?> · <span class="text-warning"><?= str_repeat('★', $starCount) ?></span></div>
                                                <span class="status-pill flex-shrink-0 <?= $hasReply ? 'status-pill-completed' : 'status-pill-pending' ?>"><?= $hasReply ? 'Đã trả lời' : 'Chờ trả lời' ?></span>
                                            </div>
                                            <div class="small fw-semibold text-truncate mb-0.5" style="color: var(--admin-text); font-size: 0.82rem;"><?= h((string)($review['ten_khach_hang'] ?? 'Khách hàng')) ?></div>
                                            <div class="small text-muted text-truncate" style="font-size: 0.76rem;"><?= h((string)($review['ten_san_pham'] ?? 'Sản phẩm')) ?></div>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Detail & Reply Panel (Right) -->
        <div class="col-xl-7 live-region" id="reviewDetail" aria-live="polite">
            <div class="admin-card p-3.5 mb-0" style="border-radius: 8px !important;">
                <?php if (!$selectedReview): ?>
                    <div class="text-center text-muted py-5 d-flex flex-column align-items-center justify-content-center">
                        <i class="bi bi-star-half fs-1 text-muted mb-2 opacity-50"></i>
                        <h6 class="fw-bold mb-1">Chưa chọn đánh giá nào</h6>
                        <p class="small text-muted mb-0">Chọn một đánh giá ở bên trái để xem và trả lời.</p>
                    </div>
                <?php else: ?>
                    <?php $selectedProductId = (string)($selectedReview['ma_san_pham'] ?? ''); $productUrl = $selectedProductId !== '' ? 'index.php?r=chitiet&id=' . rawurlencode($selectedProductId) : '#'; ?>
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3 pb-2 border-bottom">
                        <div>
                            <h5 class="fw-bold mb-1 text-break" style="color: var(--admin-text);"><?= h($selectedReview['tieu_de'] ?? ('Đánh giá #' . ($selectedReview['ma_danh_gia'] ?? ''))) ?></h5>
                            <div class="small text-muted"><?= h((string)($selectedReview['ten_khach_hang'] ?? 'Khách hàng')) ?> · <span class="text-warning fw-bold"><?= (int)($selectedReview['so_sao'] ?? 0) ?>/5 sao</span></div>
                        </div>
                        <span class="status-pill <?= trim((string)($selectedReview['phan_hoi'] ?? '')) !== '' ? 'status-pill-completed' : 'status-pill-pending' ?>">
                            <?= trim((string)($selectedReview['phan_hoi'] ?? '')) !== '' ? 'Đã phản hồi' : 'Chưa phản hồi' ?>
                        </span>
                    </div>

                    <div class="p-3 mb-3 rounded" style="background: var(--admin-surface-subtle); border: 1px solid var(--admin-border);">
                        <div class="d-flex gap-3 align-items-start">
                            <img src="<?= h(resolve_image_url($selectedReview['link_hinh_anh'] ?? '')) ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:6px;border:1px solid var(--admin-border);" onerror="this.style.display='none'">
                            <div>
                                <div class="small text-muted" style="font-size: 0.76rem;">Mã SP: #<?= h((string)($selectedReview['ma_san_pham'] ?? '')) ?></div>
                                <div class="fw-semibold" style="color: var(--admin-text); font-size: 0.88rem;"><?= h((string)($selectedReview['ten_san_pham'] ?? 'Sản phẩm')) ?></div>
                                <div class="small text-muted" style="font-size: 0.78rem;"><?= h((string)($selectedReview['thuong_hieu'] ?? '')) ?></div>
                                <div class="mt-2 d-flex flex-wrap gap-2">
                                    <a class="btn btn-sm btn-outline-secondary px-2.5 py-1 <?= $selectedProductId === '' ? 'disabled' : '' ?>" href="<?= h($productUrl) ?>" target="_blank" style="border-radius: 4px; font-size: 0.78rem;"><i class="bi bi-box-arrow-up-right me-1"></i> Xem sản phẩm</a>
                                </div>
                            </div>
                        </div>
                            <div class="col-md-6"><strong>Ngày đánh giá:</strong> <?= h($formatDate($selectedReview['ngay_danh_gia'] ?? null)) ?></div>
                            <div class="col-md-6"><strong>Mã đơn:</strong> #<?= h((string)($selectedReview['ma_van_don'] ?? 'N/A')) ?></div>
                            <div class="col-md-6"><strong>Mã khách:</strong> #<?= h((string)($selectedReview['ma_kh'] ?? 'N/A')) ?></div>
                            <div class="col-md-6"><strong>SĐT:</strong> <?= h((string)($selectedReview['sdt_khach_hang'] ?? 'N/A')) ?></div>
                        </div>

                        <div class="mb-3 p-3 bg-light rounded-3 border">
                            <div class="fw-semibold mb-1">Nội dung</div>
                            <div><?= nl2br_safe((string)($selectedReview['noi_dung'] ?? '')) ?></div>
                            <?php foreach ((array)($selectedReview['hinh_anh'] ?? []) as $image): ?>
                                <?php if (is_string($image) && trim($image) !== ''): ?>
                                    <img class="mt-2 me-1 rounded object-fit-cover" src="<?= h(resolve_image_url($image)) ?>" alt="Ảnh đính kèm đánh giá" loading="lazy" width="80" height="80">
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>

                        <?php if (!empty($selectedReview['phan_hoi'])): ?>
                            <div class="mb-3 p-3 border rounded-3 bg-white">
                                <div class="fw-semibold mb-1">Phản hồi</div>
                                <div><?= nl2br_safe((string)($selectedReview['phan_hoi'] ?? '')) ?></div>
                                <div class="small text-muted mt-2">Nhân viên: <?= h((string)($selectedReview['ten_nhan_vien_phan_hoi'] ?? 'N/A')) ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if (current_role() === 'admin'): ?>
                            <?php
                            $moderationStatus = (string)($selectedReview['trang_thai'] ?? 'hien_thi');
                            $moderationHidden = in_array($moderationStatus, ['an', 'hidden'], true);
                            $moderationPending = in_array($moderationStatus, ['cho_duyet', 'pending'], true);
                            $moderationLabel = $moderationHidden ? 'Đang ẩn' : ($moderationPending ? 'Chờ duyệt' : 'Đang hiển thị');
                            $moderationFields = '<input type="hidden" name="review_csrf" value="' . h($reviewCsrf ?? '') . '">'
                                . '<input type="hidden" name="review_ref" value="' . h($selectedReviewRef) . '">'
                                . '<input type="hidden" name="ma_danh_gia" value="' . h((string)($selectedReview['ma_danh_gia'] ?? '')) . '">'
                                . '<input type="hidden" name="row_ref" value="' . h((string)($selectedReview['_source'] ?? 'danh_gia_san_pham')) . '">';
                            ?>
                            <div class="mb-3 p-3 border rounded-3 bg-white">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="fw-semibold me-1">Kiểm duyệt:</span>
                                    <span class="badge <?= $moderationHidden ? 'text-bg-secondary' : ($moderationPending ? 'text-bg-warning' : 'text-bg-success') ?>"><?= h($moderationLabel) ?></span>
                                    <div class="ms-auto d-flex flex-wrap gap-2">
                                        <?php if ($moderationHidden || $moderationPending): ?>
                                            <form method="post" action="index.php?r=admin_review_duyet" class="d-inline">
                                                <?= $moderationFields ?>
                                                <button type="submit" class="btn btn-sm btn-outline-success"><i class="bi bi-check2-circle me-1"></i>Duyệt</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (!$moderationHidden): ?>
                                            <form method="post" action="index.php?r=admin_review_an" class="d-inline">
                                                <?= $moderationFields ?>
                                                <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye-slash me-1"></i>Ẩn</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" action="index.php?r=admin_review_xoa" class="d-inline" onsubmit="return confirm('Bạn có chắc muốn xóa đánh giá này không?');">
                                            <?= $moderationFields ?>
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>Xóa</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="index.php?r=staff_review_reply" class="row g-2">
                            <input type="hidden" name="review_csrf" value="<?= h($reviewCsrf ?? '') ?>">
                            <input type="hidden" name="review_ref" value="<?= h($selectedReviewRef) ?>">
                            <input type="hidden" name="ma_danh_gia" value="<?= h((string)($selectedReview['ma_danh_gia'] ?? '')) ?>">
                            <input type="hidden" name="row_ref" value="<?= h((string)($selectedReview['_source'] ?? 'danh_gia_san_pham')) ?>">
                            <input type="hidden" name="return_query" value="<?= h($returnQueryString) ?>">
                            <div class="col-12">
                                <label class="form-label fw-semibold" for="reviewReply"><?= !empty($selectedReview['phan_hoi']) ? 'Sửa phản hồi' : 'Viết phản hồi' ?></label>
                                <textarea class="form-control" id="reviewReply" name="phan_hoi" rows="4" placeholder="Nhập phản hồi" required data-word-limit="1000"></textarea>
                                <div class="form-text" data-word-counter>Số từ: 0/1000</div>
                            </div>
                            <div class="col-md-4 d-grid">
                                <button type="submit" class="btn btn-primary" data-reply-submit><?= !empty($selectedReview['phan_hoi']) ? 'Lưu thay đổi' : 'Gửi phản hồi' ?></button>
                            </div>
                        </form>
                        <?php if (current_role() === 'admin'): ?>
                            <?php if (($selectedReview['review_source'] ?? '')==='customer_order'): ?>
                            <form method="post" action="index.php?r=review_reward_reject" class="mt-3 border rounded p-3">
                              <input type="hidden" name="commerce_csrf" value="<?= h(CommerceCsrf::token()) ?>">
                              <input type="hidden" name="review_ref" value="<?= h($selectedReviewRef) ?>"><input type="hidden" name="ma_danh_gia" value="<?= (int)$selectedReviewId ?>">
                              <label class="form-label w-100">Lý do từ chối đánh giá<textarea name="rejection_reason" class="form-control" minlength="10" maxlength="1000" required></textarea></label>
                              <p class="small text-muted">Chỉ áp dụng khi có vi phạm được xác minh. Không từ chối vì sao thấp. Ẩn bài đơn thuần giữ nguyên thưởng; từ chối sẽ ghi bút toán thu hồi số Xu đã thực cấp.</p>
                              <button class="btn btn-outline-danger btn-sm">Từ chối và đối chiếu Xu thưởng</button>
                            </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var textarea = document.querySelector('textarea[name="phan_hoi"][data-word-limit]');
    var counter = document.querySelector('[data-word-counter]');
    var submitBtn = document.querySelector('[data-reply-submit]');
    if (!textarea || !counter || !submitBtn) return;
    var limit = parseInt(textarea.getAttribute('data-word-limit') || '1000', 10);
    var updateCounter = function () {
        var words = (textarea.value || '').trim() === '' ? 0 : textarea.value.trim().split(/\s+/u).length;
        counter.textContent = 'Số từ: ' + words + '/' + limit;
        counter.classList.toggle('text-danger', words > limit);
        submitBtn.disabled = words > limit;
        textarea.setCustomValidity(words > limit ? 'Nội dung phản hồi không được vượt quá ' + limit + ' từ.' : '');
    };
    textarea.addEventListener('input', updateCounter);
    updateCounter();
});
</script>

