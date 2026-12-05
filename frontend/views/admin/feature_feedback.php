<?php
$summary = $summary ?? ['participants' => 0, 'surveys' => 0, 'answers' => 0, 'satisfaction_rate' => 0, 'distribution' => [], 'criteria' => [], 'groups' => [], 'comments' => [], 'legacy_surveys' => 0];
$surveyFilters = $surveyFilters ?? ['from' => '', 'to' => '', 'feature' => '', 'role' => '', 'version' => ''];
$surveyTemplates = $surveyTemplates ?? [];
$featureLabels = [];
foreach ($surveyTemplates as $template) $featureLabels[$template['feature']] = $template['feature_label'];
$featureLabels += ['recommendation' => 'Gợi ý sản phẩm', 'customer_account' => 'Tài khoản khách hàng', 'admin_workspace' => 'Không gian quản trị', 'staff_workspace' => 'Công cụ nhân viên'];
$roleLabels = ['khach_hang' => 'Khách hàng', 'admin' => 'Quản trị viên', 'nhanvien' => 'Nhân viên', 'unknown' => 'Không xác định'];
$criteriaGroups = [];
$satisfactionByTemplate = [];
foreach ($summary['criteria'] as $criterion) {
    $groupLabel = ($roleLabels[$criterion['role']] ?? $criterion['role']) . ' · '
        . ($featureLabels[$criterion['feature']] ?? $criterion['feature']);
    $criteriaGroups[$groupLabel][] = $criterion;
}
foreach (($reportSummary['criteria'] ?? []) as $criterion) {
    if ($criterion['criterion'] === 'overall_satisfaction') {
        $satisfactionByTemplate[$criterion['template_id']] = $criterion;
    }
}
$currentTemplates = array_filter($surveyTemplates, static fn(array $template): bool =>
    $template['version'] === 4
    && ($surveyFilters['feature'] === '' || $surveyFilters['feature'] === $template['feature'])
    && ($surveyFilters['role'] === '' || in_array($surveyFilters['role'], $template['roles'], true)));
$reportLines = [];
foreach ($currentTemplates as $id => $template) {
    $item = $satisfactionByTemplate[$id] ?? null;
    $reportLines[] = $template['feature_label'] . ' — ' . (empty($item['count'])
        ? '[chưa có phiếu hợp lệ]'
        : sprintf('%d/%d người chọn mức 4–5 (%s%%)', $item['positive_count'], $item['count'], number_format($item['satisfaction_rate'], 1, ',', '.')));
}
$reportDraft = implode("\n", [
    'ĐÁNH GIÁ TRẢI NGHIỆM SAU DÙNG THỬ',
    'Thời gian: ' . ($surveyFilters['from'] ?: '[ngày bắt đầu]') . ' đến ' . ($surveyFilters['to'] ?: '[ngày kết thúc]'),
    'Đối tượng và cách mời: [vai trò, tiêu chí chọn, kênh mời]',
    'Nhiệm vụ đã thực hiện: [mô tả tác vụ tương ứng với từng nhóm]',
    'Số người được mời / hoàn thành tác vụ: [điền nếu đã theo dõi]',
    'Cách tính: giữ phiếu hợp lệ đầu tiên theo mã người tham gia trong từng chức năng. Mức 4–5 ở câu hài lòng được tính trên số người có điểm.',
    '',
    ...$reportLines,
    '',
    'Khó khăn ghi nhận: [chủ đề góp ý và số người đề cập]',
    'Đề xuất cải thiện: [thay đổi ứng với từng khó khăn]',
    'Giới hạn: [cỡ mẫu, cách tuyển, chức năng chưa có phản hồi]',
]);
$filterQuery = array_filter($surveyFilters, static fn($value) => $value !== '');
$exportUrl = static function (string $scope) use ($filterQuery): string {
    return BASE_URL . '/index.php?' . http_build_query(['r' => 'admin_feature_feedback', 'format' => 'csv', 'scope' => $scope] + $filterQuery);
};
$jsonUrl = BASE_URL . '/index.php?' . http_build_query(['r' => 'admin_feature_feedback', 'format' => 'json'] + $filterQuery);
$surveyAssetBase = BASE_URL;
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(dirname(__DIR__, 3) . '/index.php') &&
    !str_ends_with($surveyAssetBase, '/frontend/public')) {
    $surveyAssetBase .= '/frontend/public';
}
$barSegments = static function (array $distribution): string {
    $total = array_sum($distribution);
    $html = '';
    for ($score = 1; $score <= 5; $score++) {
        $count = (int)($distribution[$score] ?? 0);
        $width = $total > 0 ? round(100 * $count / $total, 2) : 0;
        if ($width <= 0) continue;
        $html .= '<span class="survey-likert__segment is-' . $score . '" style="width:' . $width . '%" title="Mức ' . $score . ': ' . $count . ' (' . $width . '%)"></span>';
    }
    return $html;
};
?>
<link rel="stylesheet" href="<?= h($surveyAssetBase . '/assets/css/survey-dashboard.css?v=' . (int)@filemtime(dirname(__DIR__, 2) . '/public/assets/css/survey-dashboard.css')) ?>">

<main class="admin-content survey-dashboard">
  <header class="survey-dashboard__heading">
    <div>
      <h1>Khảo sát &amp; đánh giá</h1>
      <p>Xem người dùng hài lòng ở đâu và còn vướng ở bước nào sau khi dùng thử SkinSyntaxVN.</p>
    </div>
    <div class="survey-dashboard__exports">
      <a href="<?= h($exportUrl($surveyFilters['version'] === '4' ? 'report' : 'summary')) ?>"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i> Tải số liệu báo cáo (CSV)</a>
    </div>
  </header>

  <form class="survey-filter" method="get" action="<?= h(BASE_URL . '/index.php') ?>">
    <input type="hidden" name="r" value="admin_feature_feedback">
    <label>Từ ngày<input type="date" name="from" value="<?= h($surveyFilters['from']) ?>"></label>
    <label>Đến ngày<input type="date" name="to" value="<?= h($surveyFilters['to']) ?>"></label>
    <label>Chức năng<select name="feature"><option value="">Tất cả</option><?php foreach ($featureLabels as $value => $label): ?><option value="<?= h($value) ?>" <?= $surveyFilters['feature'] === $value ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
    <label>Vai trò<select name="role"><option value="">Tất cả</option><?php foreach (array_slice($roleLabels, 0, 3, true) as $value => $label): ?><option value="<?= h($value) ?>" <?= $surveyFilters['role'] === $value ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
    <label>Đợt khảo sát<select name="version">
      <?php foreach (['4' => 'Đợt hiện tại', '3' => 'Bộ câu hỏi trước (v3)', '2' => 'Bộ câu hỏi trước (v2)'] as $value => $label): ?>
        <option value="<?= h((string)$value) ?>" <?= $surveyFilters['version'] === (string)$value ? 'selected' : '' ?>><?= h($label) ?></option>
      <?php endforeach; ?>
    </select></label>
    <div class="survey-filter__actions"><button type="submit">Áp dụng</button><a href="<?= h(BASE_URL . '/index.php?r=admin_feature_feedback') ?>">Đặt lại</a></div>
  </form>

  <details class="survey-report-help">
    <summary>Cách lấy số liệu cho báo cáo</summary>
    <p>Chọn chức năng và khoảng ngày trước khi xuất. Với đợt hiện tại, CSV báo cáo lấy phiếu hợp lệ đầu tiên của mỗi mã trong từng chức năng. Các bản xuất dưới đây dùng để đối chiếu toàn bộ lượt gửi.</p>
    <div class="survey-dashboard__exports">
      <a href="<?= h($exportUrl('responses')) ?>">CSV từng câu trả lời</a>
      <a href="<?= h($exportUrl('summary')) ?>">CSV tổng hợp mọi phiếu</a>
      <a href="<?= h($jsonUrl) ?>">Dữ liệu JSON</a>
    </div>
  </details>

  <dl class="survey-kpi-strip">
    <div><dt>Mã người tham gia</dt><dd><?= number_format((int)$summary['participants'], 0, ',', '.') ?></dd></div>
    <div><dt>Phiếu đã gửi</dt><dd><?= number_format((int)$summary['surveys'], 0, ',', '.') ?></dd></div>
    <div><dt>Lượt chọn Không áp dụng</dt><dd><?= number_format((int)($summary['not_applicable_count'] ?? 0), 0, ',', '.') ?></dd></div>
  </dl>
  <?php if ($surveyFilters['version'] === '4' && $currentTemplates !== []): ?>
    <section class="survey-panel survey-satisfaction">
      <header><div><h2>Mức hài lòng theo chức năng</h2><p>Mỗi mã được tính một lần trong mỗi chức năng, theo phiếu hợp lệ đầu tiên trong khoảng đang lọc.</p></div></header>
      <table>
        <thead><tr><th scope="col">Chức năng</th><th scope="col">Số người chọn 4–5</th></tr></thead>
        <tbody>
          <?php foreach ($currentTemplates as $id => $template): $item = $satisfactionByTemplate[$id] ?? null; ?>
            <tr><th scope="row"><?= h($template['feature_label']) ?></th>
              <td><?= empty($item['count']) ? 'Chưa có phiếu' : sprintf('%d/%d (%s%%)', $item['positive_count'], $item['count'], number_format($item['satisfaction_rate'], 1, ',', '.')) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
    <details class="survey-panel survey-report-draft">
      <summary>Soạn phần báo cáo khóa luận</summary>
      <p>Web tự điền kết quả. Bổ sung các mục trong ngoặc vuông, rồi chép nội dung sang báo cáo. Các chỉnh sửa trong ô này chưa được lưu trên máy chủ.</p>
      <label for="survey-report-draft">Bản nháp đánh giá trải nghiệm</label>
      <textarea id="survey-report-draft" rows="16"><?= h($reportDraft) ?></textarea>
    </details>
  <?php endif; ?>

  <?php if ((int)$summary['surveys'] === 0): ?>
    <section class="survey-empty">
      <i class="bi bi-chat-square-text" aria-hidden="true"></i>
      <h2>Chưa có phản hồi trong phạm vi đang lọc</h2>
      <p>Thử mở rộng khoảng thời gian hoặc bắt đầu mời người dùng thật sau khi họ hoàn thành một trải nghiệm.</p>
    </section>
  <?php else: ?>
    <div class="survey-dashboard__grid">
      <section class="survey-panel survey-panel--wide">
        <header><div><h2>Chi tiết từng câu hỏi</h2><p>Mở một chức năng để xem phân bố điểm và góp ý ở phần bên dưới.</p></div></header>
        <div class="survey-criteria">
          <?php foreach ($criteriaGroups as $groupLabel => $items): ?>
          <details class="survey-question-group">
            <summary><?= h($groupLabel) ?> <span><?= count($items) ?> câu hỏi</span></summary>
          <?php foreach ($items as $criterion): ?>
            <article class="survey-criterion">
              <div class="survey-criterion__copy">
                <strong><?= h($criterion['criterion_label']) ?></strong>
                <span><?= h($featureLabels[$criterion['feature']] ?? $criterion['feature']) ?> · <?= h($roleLabels[$criterion['role']] ?? $criterion['role']) ?> · v<?= (int)$criterion['version'] ?> · <?= h($criterion['question_id']) ?></span>
                <p><?= h($criterion['question_text']) ?></p>
              </div>
              <div class="survey-criterion__score"><strong><?= $criterion['average'] === null ? '—' : number_format($criterion['average'], 2, ',', '.') ?></strong><span>Trung vị <?= $criterion['median'] === null ? '—' : number_format($criterion['median'], 1, ',', '.') ?> · n = <?= (int)$criterion['count'] ?></span></div>
              <div><div class="survey-likert" aria-hidden="true"><?= $barSegments($criterion['distribution']) ?></div>
                <table class="survey-rating-table">
                  <caption class="visually-hidden">Phân bố <?= h($criterion['question_id']) ?></caption>
                  <thead><tr><?php foreach (SurveyService::SCALE as $score => $label): ?><th scope="col" title="<?= h($label) ?>"><?= $score ?></th><?php endforeach; ?></tr></thead>
                  <tbody><tr><?php foreach ($criterion['distribution'] as $count): ?><td><?= (int)$count ?><?php if ($criterion['count'] > 0): ?> <small>(<?= number_format(100 * $count / $criterion['count'], 1, ',', '.') ?>%)</small><?php endif; ?></td><?php endforeach; ?></tr></tbody>
                </table>
              </div>
              <div class="survey-criterion__rate">
                <?php if ($criterion['count'] > 0): ?>
                  <?= number_format($criterion['satisfaction_rate'], 1, ',', '.') ?>% mức 4–5 (<?= (int)$criterion['positive_count'] ?>/<?= (int)$criterion['count'] ?>)
                <?php else: ?>Mức 4–5: —<?php endif; ?>
                <br>Không áp dụng: <?= (int)$criterion['not_applicable_count'] ?>
              </div>
            </article>
          <?php endforeach; ?>
          </details>
          <?php endforeach; ?>
        </div>
      </section>

    </div>

    <section class="survey-panel survey-comments">
      <header><div><h2>Góp ý tự do</h2><p>Mã người tham gia đã được giả danh; không hiển thị ID, email hoặc nội dung tư vấn.</p></div><strong><?= count($summary['comments']) ?> góp ý</strong></header>
      <?php if (!$summary['comments']): ?>
        <p class="survey-comments__empty">Chưa có góp ý tự do trong phạm vi này.</p>
      <?php else: ?>
        <div class="survey-comments__list">
          <?php foreach (array_slice($summary['comments'], 0, 100) as $comment): ?>
            <article>
              <div><strong><?= h($featureLabels[$comment['feature']] ?? $comment['feature']) ?></strong><span><?= h($roleLabels[$comment['role']] ?? $comment['role']) ?> · v<?= (int)$comment['version'] ?> · <?= h($comment['submitted_at']) ?></span></div>
              <p><?= nl2br(h($comment['comment'])) ?></p>
              <small>Mã giả danh: <?= h($comment['participant_code']) ?></small>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</main>
