<?php $entryMode = in_array($_GET['auth'] ?? '', ['register','forgot'], true) ? $_GET['auth'] : 'login'; ?>
<section class="container py-5 text-center" aria-label="Tài khoản SkinSyntaxVN">
  <img src="<?= h(($loadingAssets ?? BASE_URL . '/assets') . '/images/syna-running/syna-loader-v1.webp') ?>" width="180" height="180" alt="SYNA" decoding="async">
  <h1 class="h3 fw-bold mt-3">Chào mừng bạn đến SkinSyntaxVN</h1>
  <p class="text-muted">Đăng nhập để tiếp tục chăm sóc da cùng SYNA.</p>
  <div class="d-flex flex-wrap justify-content-center gap-3 mt-4">
    <button class="btn btn-success px-4" type="button" data-bs-toggle="modal" data-bs-target="#authModal" data-auth-tab="<?= h($entryMode) ?>">Mở biểu mẫu tài khoản</button>
    <a class="btn btn-outline-success px-4" href="<?= h(BASE_URL . '/index.php?r=tatca') ?>">Tiếp tục xem sản phẩm</a>
  </div>
</section>
