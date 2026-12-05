<?php
$reviews = $reviews ?? [];
$reviewErrorMessage = $reviewErrorMessage ?? '';
$reviewCurrentPage = (int)($reviewPagination['page'] ?? 1);
$reviewTotalPages = (int)($reviewPagination['total_pages'] ?? 1);
$activeReviewStar = (int)($_GET['review_star'] ?? 0);
$activeReviewStar = $activeReviewStar >= 1 && $activeReviewStar <= 5 ? $activeReviewStar : 0;
$activeReviewFilter = ($_GET['review_filter'] ?? '') === 'images' ? 'images' : '';
?>
<section id="product-review-results" aria-label="Kết quả đánh giá" aria-live="polite">
<?php if ($reviewErrorMessage !== ''): ?>
  <div class="alert alert-warning"><?= h($reviewErrorMessage) ?></div>
<?php elseif (empty($reviews)): ?>
  <?php $emptyStarLabels = [5 => 'Rất hài lòng', 4 => 'Hài lòng', 3 => 'Bình thường', 2 => 'Không hài lòng', 1 => 'Rất không hài lòng']; ?>
  <?php if ($activeReviewStar >= 1 && $activeReviewStar <= 5): ?>
    <div class="detail-empty-state">Chưa có đánh giá <?= (int)$activeReviewStar ?> sao cho sản phẩm này<?= isset($emptyStarLabels[$activeReviewStar]) ? ' (' . h($emptyStarLabels[$activeReviewStar]) . ')' : '' ?>.</div>
  <?php elseif ($activeReviewFilter === 'images'): ?>
    <div class="detail-empty-state">Chưa có đánh giá kèm hình ảnh cho sản phẩm này.</div>
  <?php else: ?>
    <div class="detail-empty-state">Chưa có nhận xét cho sản phẩm này.</div>
  <?php endif; ?>
<?php else: ?>
  <div class="d-flex flex-column gap-3">
    <?php foreach ($reviews as $review): ?>
      <div class="review-item">
        <div class="review-item__head">
          <div class="review-item__author">
            <div class="review-item__name"><?= h($review['ten_khach_hang'] ?? 'Khách hàng') ?></div>
            <?php if (!empty($review['da_mua_hang'])): ?><div class="review-item__badges"><span class="review-item__badge">Đã mua hàng</span></div><?php endif; ?>
            <?php
              $reviewStars = max(0, min(5, (int)($review['so_sao'] ?? 0)));
              $starLabels = [5 => 'Rất hài lòng', 4 => 'Hài lòng', 3 => 'Bình thường', 2 => 'Không hài lòng', 1 => 'Rất không hài lòng'];
            ?>
            <span class="review-stars-display" aria-label="<?= $reviewStars ?> sao">
              <?php for ($star = 1; $star <= 5; $star++): ?><i class="fa-solid fa-star <?= $star > $reviewStars ? 'is-empty' : '' ?>"></i><?php endfor; ?>
            </span>
            <?php if ($reviewStars > 0): ?><span class="small fw-semibold text-warning ms-2"><?= h($starLabels[$reviewStars] ?? '') ?></span><?php endif; ?>
          </div>
          <div class="review-item__date"><?= h(!empty($review['ngay_danh_gia']) ? date('d/m/Y H:i', strtotime((string)$review['ngay_danh_gia'])) : '') ?></div>
        </div>
        <?php if (!empty($review['tieu_de'])): ?>
          <h6 class="fw-bold mb-1 text-break"><?= h((string)$review['tieu_de']) ?></h6>
        <?php endif; ?>
        <div class="review-item__content"><?= nl2br_safe($review['noi_dung'] ?? '') ?></div>
        <?php $reviewImagesRaw = $review['hinh_anh'] ?? []; $reviewImages = is_array($reviewImagesRaw) ? array_values(array_filter(array_map('strval', $reviewImagesRaw))) : split_image_urls((string)$reviewImagesRaw, 6); ?>
        <?php if (!empty($reviewImages)): ?>
          <div class="review-item__images">
            <?php foreach ($reviewImages as $photoIndex => $reviewImage): ?>
              <?php $reviewImageUrl = resolve_image_url($reviewImage); ?>
              <a href="<?= h($reviewImageUrl) ?>" data-review-photo referrerpolicy="no-referrer" aria-label="Xem ảnh đánh giá <?= $photoIndex + 1 ?>">
                <img src="<?= h($reviewImageUrl) ?>" alt="Ảnh đánh giá <?= $photoIndex + 1 ?>" loading="lazy" decoding="async" width="72" height="72" referrerpolicy="no-referrer" onerror="this.parentElement.remove();">
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php $shopReply = $review['phan_hoi_shop'] ?? null; if (is_object($shopReply)) $shopReply = (array)$shopReply; ?>
        <?php if (!empty($shopReply['noi_dung'])): ?>
          <div class="review-item__reply"><div class="small text-muted mb-1 d-flex align-items-center gap-2">
            <?php if (!empty($shopReply['staff_avatar_url'])): ?><img src="<?= h($shopReply['staff_avatar_url']) ?>" alt="" width="28" height="28" class="rounded-circle" style="object-fit:cover" loading="lazy"><?php endif; ?>
            Phản hồi từ <?= h($shopReply['ten_nhan_vien'] ?? 'SkinSyntax') ?> · SkinSyntax
          </div><div class="review-item__reply-box"><?= nl2br_safe($shopReply['noi_dung'] ?? '') ?></div></div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($reviewTotalPages > 1): ?>
    <?php
      $reviewPageQuery = [
        'r' => 'chitiet',
        'id' => $productIdForForms,
        'tab' => 'danh-gia',
      ];
      foreach (['review_order', 'review_item'] as $field) {
      if (is_string($_GET[$field] ?? null) && $_GET[$field] !== '') $reviewPageQuery[$field] = $_GET[$field];
    }
    if ($activeReviewStar > 0) $reviewPageQuery['review_star'] = $activeReviewStar;
      if ($activeReviewFilter === 'images') $reviewPageQuery['review_filter'] = 'images';
      $reviewPageUrl = static function (int $page) use ($reviewPageQuery): string {
        $query = $reviewPageQuery;
        $query['review_page'] = $page;
        return BASE_URL . '/index.php?' . http_build_query($query) . '#tab-danh-gia';
      };
      $reviewPageStart = max(1, $reviewCurrentPage - 2);
      $reviewPageEnd = min($reviewTotalPages, $reviewCurrentPage + 2);
    ?>
    <nav class="mt-4" aria-label="Phân trang đánh giá">
      <ul class="pagination pagination-sm justify-content-center mb-0">
        <li class="page-item <?= $reviewCurrentPage <= 1 ? 'disabled' : '' ?>">
          <?php if ($reviewCurrentPage > 1): ?>
            <a class="page-link" href="<?= h($reviewPageUrl($reviewCurrentPage - 1)) ?>" aria-label="Trang đánh giá trước">Trước</a>
          <?php else: ?>
            <span class="page-link" aria-disabled="true">Trước</span>
          <?php endif; ?>
        </li>
        <?php for ($pageNumber = $reviewPageStart; $pageNumber <= $reviewPageEnd; $pageNumber++): ?>
          <li class="page-item <?= $pageNumber === $reviewCurrentPage ? 'active' : '' ?>">
            <a class="page-link" href="<?= h($reviewPageUrl($pageNumber)) ?>" <?= $pageNumber === $reviewCurrentPage ? 'aria-current="page"' : '' ?>><?= $pageNumber ?></a>
          </li>
        <?php endfor; ?>
        <li class="page-item <?= $reviewCurrentPage >= $reviewTotalPages ? 'disabled' : '' ?>">
          <?php if ($reviewCurrentPage < $reviewTotalPages): ?>
            <a class="page-link" href="<?= h($reviewPageUrl($reviewCurrentPage + 1)) ?>" aria-label="Trang đánh giá sau">Sau</a>
          <?php else: ?>
            <span class="page-link" aria-disabled="true">Sau</span>
          <?php endif; ?>
        </li>
      </ul>
    </nav>
  <?php endif; ?>
<?php endif; ?>
</section>
