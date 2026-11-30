<?php
$indexUrl = BASE_URL . '/index.php';
$brandPageUrl = static fn(int $number): string => $indexUrl . '?' . http_build_query([
    'r' => 'danhmuc', 'view' => 'brands', 'q' => $query, 'page' => $number,
]);
?>
<main class="container my-4">
  <h1 class="h2 fw-bold">Thương hiệu</h1>
  <p class="text-muted">Chọn thương hiệu để xem sản phẩm trong catalog.</p>
  <form action="<?= h($indexUrl) ?>" method="get" class="mb-4">
    <input type="hidden" name="r" value="danhmuc">
    <input type="hidden" name="view" value="brands">
    <label for="brand-directory-query" class="form-label">Tìm thương hiệu</label>
    <div class="d-flex gap-2">
      <input id="brand-directory-query" class="form-control w-auto" type="search" name="q" maxlength="100" value="<?= h($query) ?>">
      <button class="btn btn-brand" type="submit">Tìm</button>
    </div>
  </form>
  <?php if ($loadFailed): ?>
    <p class="alert alert-warning" role="status">Hiện chưa thể tải thương hiệu. Vui lòng thử lại sau.</p>
  <?php elseif (!$brands): ?>
    <p role="status">Không tìm thấy thương hiệu có sản phẩm phù hợp.</p>
  <?php else: ?>
    <p><?= (int)$totalBrands ?> thương hiệu</p>
    <ul class="list-unstyled row gx-4 gy-0">
      <?php foreach ($brands as $brand): ?>
        <?php $brandUrl = $indexUrl . '?' . http_build_query(['r' => 'tatca', 'thuong_hieu' => [$brand['name']]]); ?>
        <li class="col-12 col-sm-6 col-lg-4">
          <a class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom link-success" href="<?= h($brandUrl) ?>">
            <span><?= h($brand['name']) ?></span>
            <small class="text-muted text-nowrap"><?= (int)$brand['count'] ?> sản phẩm</small>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($lastPage > 1): ?>
      <nav class="d-flex align-items-center gap-3 my-4" aria-label="Phân trang thương hiệu">
        <?php if ($page > 1): ?><a href="<?= h($brandPageUrl($page - 1)) ?>" rel="prev">Trang trước</a><?php endif; ?>
        <span>Trang <?= $page ?> / <?= $lastPage ?></span>
        <?php if ($page < $lastPage): ?><a href="<?= h($brandPageUrl($page + 1)) ?>" rel="next">Trang sau</a><?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</main>
