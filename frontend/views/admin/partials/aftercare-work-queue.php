<?php if (!isset($aftercareWorkQueue)) return; ?>
<section class="admin-card mb-4 p-3 p-md-4" aria-labelledby="aftercare-work-heading">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 id="aftercare-work-heading" class="h6 fw-bold mb-0">
            <i class="bi bi-arrow-left-right text-success me-2" aria-hidden="true"></i>Hậu mãi cần xử lý
        </h2>
        <a href="index.php?r=admin_aftercare" class="btn btn-sm btn-outline-success">Mở quản lý hậu mãi</a>
    </div>
    <?php if ($aftercareWorkQueue === []): ?>
        <p class="text-muted mb-0">Chưa tải được số liệu. Bạn vẫn có thể mở danh sách hậu mãi.</p>
    <?php else: ?>
        <ul class="list-unstyled row g-0 border-top mb-0">
            <?php foreach ($aftercareWorkQueue as $queue):
                $query = ['r' => 'admin_aftercare', 'status' => $queue['status']];
                if ($queue['tab'] !== '') $query['tab'] = $queue['tab'];
            ?>
                <li class="col-12 col-lg-6">
                    <a href="index.php?<?= h(http_build_query($query)) ?>"
                       class="d-flex align-items-center justify-content-between gap-2 px-2 px-md-3 py-2 border-bottom text-body"
                       data-aftercare-queue="<?= h($queue['status']) ?>">
                        <span><?= h($queue['label']) ?></span>
                        <span class="d-inline-flex align-items-center gap-2">
                            <strong><?= number_format($queue['count'], 0, ',', '.') ?></strong>
                            <i class="bi bi-chevron-right" aria-hidden="true"></i>
                        </span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
