<section class="tab-pane fade show active" style="display:block" id="tab-aftercare" role="tabpanel" aria-labelledby="btn-tab-aftercare">
  <header class="mb-3">
    <h2 class="h4">Đổi trả &amp; hoàn tiền</h2>
    <a href="<?= h(BASE_URL . '/index.php?r=doi_tra_hoan_tien') ?>">Chính sách đổi trả và hoàn tiền</a>
  </header>
  <?php if ($aftercarePage === null): ?>
    <p class="alert alert-light border">Chưa tải được yêu cầu đổi trả. Vui lòng tải lại trang để thử lại.</p>
  <?php else:
    $state = $aftercarePage['filter'];
    $query = $aftercarePage['search'];
    $pageUrl = static fn(int $page) => BASE_URL . '/index.php?' . http_build_query([
        'r'=>'hoso','tab'=>'aftercare','aftercare_state'=>$state,'q_aftercare'=>$query,'aftercare_page'=>$page,
    ]) . '#tab-aftercare';
  ?>
    <form method="get" action="<?= h(BASE_URL . '/index.php#tab-aftercare') ?>" role="search" aria-label="Tìm yêu cầu hậu mãi" class="row g-2 align-items-end mb-3">
      <input type="hidden" name="r" value="hoso"><input type="hidden" name="tab" value="aftercare">
      <div class="col-12 col-md">
        <label for="aftercare-query" class="form-label">Mã đơn hoặc mã yêu cầu</label>
        <input id="aftercare-query" name="q_aftercare" type="search" class="form-control" maxlength="100" value="<?= h($query) ?>">
      </div>
      <div class="col-8 col-md-auto">
        <label for="aftercare-state" class="form-label">Trạng thái</label>
        <select class="form-select" id="aftercare-state" name="aftercare_state">
          <?php foreach (CustomerAftercare::FILTERS as $value=>$label): ?>
            <option value="<?= h($value) ?>"<?= $value === $state ? ' selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-4 col-md-auto"><button class="btn btn-success w-100" type="submit">Tìm</button></div>
    </form>
    <?php if (!$aftercarePage['items']): ?>
      <?php if ($state === 'all' && $query === ''): ?>
        <div class="card card-body"><p class="mb-2">Bạn chưa có yêu cầu đổi trả hoặc hoàn tiền.</p><p class="mb-0"><a href="<?= h($accountOrdersUrl) ?>">Xem lịch sử đơn hàng</a></p></div>
      <?php else: ?>
        <div class="card card-body"><p class="mb-2">Không có yêu cầu khớp với bộ lọc.</p><p class="mb-0"><a href="<?= h($accountAftercareUrl) ?>">Xóa bộ lọc</a></p></div>
      <?php endif; ?>
    <?php else: ?>
      <ul class="list-unstyled d-grid gap-2">
        <?php foreach ($aftercarePage['items'] as $row):
          $detailUrl = BASE_URL . '/index.php?' . http_build_query(['r'=>'order_aftercare','order_id'=>$row['order_id'],'request_id'=>$row['_id']]) . '#aftercare-focus';
          $created = CommercePolicy::timestamp($row['created_at'] ?? null);
        ?>
          <li class="card"><div class="card-body d-flex flex-wrap align-items-start justify-content-between gap-2">
            <div class="text-break" style="min-width:0">
              <h3 class="h6 mb-1">Đơn #<?= (int)$row['order_id'] ?> · <?= h($row['kind'] === 'cancellation' ? 'Hoàn tiền sau hủy đơn' : 'Yêu cầu đổi trả') ?></h3>
              <p class="mb-1 small text-muted"><?= h($row['_id']) ?><?php if ($created): ?> · <?= h(date('d/m/Y H:i', $created)) ?><?php endif; ?></p>
              <p class="mb-0 fw-semibold text-success"><?= h(CustomerAftercare::status($row)) ?></p>
            </div>
            <a class="btn btn-outline-success" href="<?= h($detailUrl) ?>" aria-label="Xem yêu cầu <?= h($row['_id']) ?>">Xem chi tiết</a>
          </div></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($aftercarePage['pages']>1): ?>
        <nav aria-label="Phân trang yêu cầu hậu mãi" class="d-flex align-items-center flex-wrap gap-2">
          <?php if ($aftercarePage['page']>1): ?><a class="btn btn-outline-success" href="<?= h($pageUrl($aftercarePage['page']-1)) ?>">Trang trước</a><?php endif; ?>
          <span>Trang <?= $aftercarePage['page'] ?> / <?= $aftercarePage['pages'] ?></span>
          <?php if ($aftercarePage['page']<$aftercarePage['pages']): ?><a class="btn btn-outline-success" href="<?= h($pageUrl($aftercarePage['page']+1)) ?>">Trang sau</a><?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
</section>
