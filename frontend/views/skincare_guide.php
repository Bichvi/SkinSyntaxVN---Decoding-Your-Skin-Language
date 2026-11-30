<?php
$guideTopics = $guideTopics ?? [];
$guideCategory = $guideCategory ?? '';
$guideUrl = static fn(string $category = '', int $page = 1): string => BASE_URL . '/index.php?' . http_build_query(
    ['r' => 'cam_nang'] + ($category !== '' ? ['category' => $category] : []) + ($page > 1 ? ['page' => $page] : [])
);
?>
<main class="container my-4 my-lg-5">
  <h1 class="h2 fw-bold mb-3">Cẩm nang &amp; Tin tức</h1>
  <?php if ($guideTopics): ?>
    <nav aria-label="Chủ đề cẩm nang" class="d-flex flex-wrap gap-2 mb-4">
      <a class="storefront-nav-link" href="<?= h($guideUrl()) ?>"<?= $guideCategory === '' ? ' aria-current="page"' : '' ?>>Mới nhất</a>
      <?php foreach ($guideTopics as $slug => $label): ?>
        <a class="storefront-nav-link" href="<?= h($guideUrl($slug)) ?>"<?= $guideCategory === $slug ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>
  <?php if (empty($result['items'])): ?>
    <p role="status">Chưa có bài viết được xuất bản.</p>
  <?php else: ?>
    <div class="row g-3">
      <?php foreach ($result['items'] as $articleItem): ?>
        <article class="col-md-6 col-lg-4">
          <div class="card h-100">
            <div class="card-body">
              <?php if (isset($guideTopics[$articleItem['category_slug'] ?? ''])): ?>
                <span class="small text-muted"><?= h($guideTopics[$articleItem['category_slug']]) ?></span>
              <?php endif; ?>
              <h2 class="h5 mt-2"><a href="<?= h(BASE_URL . '/index.php?r=cam_nang_bai_viet&slug=' . rawurlencode((string)$articleItem['slug'])) ?>"><?= h((string)$articleItem['title']) ?></a></h2>
              <p class="mb-0"><?= h((string)($articleItem['excerpt'] ?? '')) ?></p>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <?php if ($result['pages'] > 1): ?>
      <nav class="d-flex gap-3 my-4" aria-label="Phân trang bài viết">
        <?php if ($result['page'] > 1): ?><a href="<?= h($guideUrl($guideCategory, $result['page'] - 1)) ?>" rel="prev">Trang trước</a><?php endif; ?>
        <span>Trang <?= (int)$result['page'] ?> / <?= (int)$result['pages'] ?></span>
        <?php if ($result['page'] < $result['pages']): ?><a href="<?= h($guideUrl($guideCategory, $result['page'] + 1)) ?>" rel="next">Trang sau</a><?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</main>
