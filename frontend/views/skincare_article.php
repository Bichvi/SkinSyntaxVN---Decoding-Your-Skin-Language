<?php
$article = $article ?? [];
$relatedProducts = $relatedProducts ?? [];
$canonical = BASE_URL . '/index.php?r=cam_nang_bai_viet&slug=' . rawurlencode((string)($article['slug'] ?? ''));
$schema = ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => (string)($article['title'] ?? ''), 'description' => (string)($article['excerpt'] ?? ''), 'mainEntityOfPage' => $canonical];
?>
<link rel="canonical" href="<?= h($canonical) ?>">
<script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<main class="container my-4">
  <article>
    <?php $cover = $article['cover_media']['storage_key'] ?? ''; ?>
    <?php if (is_string($cover) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $cover)): ?>
      <img class="img-fluid rounded mb-4" src="<?= h(BASE_URL . '/uploads/content/' . $cover) ?>" alt="<?= h((string)($article['title'] ?? '')) ?>" loading="lazy">
    <?php endif; ?>
    <p class="text-muted"><?= h((string)($article['category_slug'] ?? '')) ?></p>
    <h1 class="h1 fw-bold"><?= h((string)($article['title'] ?? '')) ?></h1>
    <p class="lead"><?= h((string)($article['excerpt'] ?? '')) ?></p>
    <div class="content-article-body"><?= (string)($article['body_html'] ?? '') ?></div>
    <?php if ($relatedProducts): ?>
      <section class="mt-5">
        <h2 class="h4">Sản phẩm liên quan</h2>
        <div class="row g-3">
          <?php foreach ($relatedProducts as $product): ?>
            <div class="col-6 col-md-3">
              <a class="card h-100 text-decoration-none" href="<?= h(BASE_URL . '/index.php?r=chitiet&id=' . rawurlencode((string)($product['ma_san_pham'] ?? ''))) ?>">
                <div class="card-body">
                  <h3 class="h6"><?= h((string)($product['ten_san_pham'] ?? '')) ?></h3>
                  <p class="small text-success mb-0"><?= h(number_format((int)($product['gia_ban'] ?? 0), 0, ',', '.')) ?> đ</p>
                </div>
              </a>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>
    <p class="mt-4"><a class="btn btn-success" href="<?= h(BASE_URL . '/index.php?r=goiy') ?>">Hỏi SYNA về routine của bạn</a></p>
  </article>
</main>
