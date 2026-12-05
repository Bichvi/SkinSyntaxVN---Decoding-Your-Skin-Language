<?php
if (!is_logged_in()) return;

$feedbackFeature = trim((string)($feedbackFeature ?? ''));
$feedbackRole = current_role();
$feedbackTemplate = SurveyService::templateFor($feedbackFeature, $feedbackRole);
if ($feedbackTemplate === null) return;
$isRoutineSurvey = $feedbackFeature === 'recommendation';
$feedbackCommentPrompt = match ($feedbackFeature) {
    'recommendation' => 'Sau khi xem routine, điều gì còn khiến bạn khó chọn sản phẩm hoặc quyết định bước chăm sóc tiếp theo?',
    'syna_chat' => 'Bạn còn cần SYNA làm rõ điều gì sau câu trả lời vừa rồi?',
    'customer_account' => 'Bạn còn gặp khó khăn ở thao tác nào trong khu vực Tài khoản?',
    'staff_workspace' => 'Bước nào khi xử lý đơn hàng còn gây khó khăn cho bạn?',
    'admin_workspace' => 'Thông tin nào trên trang tổng quan còn khó tìm hoặc khó hiểu?',
    default => 'Góp ý thêm',
};

$_SESSION['feature_feedback_csrf'] ??= bin2hex(random_bytes(24));
$feedbackAccountId = SurveyService::accountId(current_user() ?? []);
if ($feedbackAccountId === '' || session_status() !== PHP_SESSION_ACTIVE) return;
$feedbackInteractionId = SurveyService::issueInteraction($_SESSION, $feedbackTemplate, $feedbackRole, $feedbackAccountId);
$feedbackDialogId = 'survey-dialog-' . substr($feedbackInteractionId, 0, 10);
$surveyInviteSecret = ss_env('SURVEY_PARTICIPANT_SECRET', $_SESSION['feature_feedback_csrf']);
$surveyInviteKey = hash_hmac('sha256', implode(':', ['survey-invite', $feedbackRole, $feedbackAccountId, $feedbackTemplate['id'], $feedbackTemplate['version']]), $surveyInviteSecret);
$feedbackPrompt = trim((string)($feedbackPrompt ?? 'Bạn đánh giá trải nghiệm vừa rồi thế nào?'));
$surveyAssetBase = BASE_URL;
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(dirname(__DIR__, 3) . '/index.php') &&
    !str_ends_with($surveyAssetBase, '/frontend/public')) {
    $surveyAssetBase .= '/frontend/public';
}
?>
<?php if ($feedbackFeature === 'syna_chat'): ?>
  <p class="survey-chat-hint" data-syna-survey-hint>Hỏi SYNA về chăm sóc da. Sau khi nhận tư vấn, bạn có thể đánh giá ngay tại đây.</p>
<?php endif; ?>
<div class="survey-invitation"
     data-survey-invitation
     data-survey-key="<?= h($surveyInviteKey) ?>"
     <?= $feedbackFeature === 'syna_chat' ? 'data-syna-survey hidden' : '' ?>
     data-survey-auto="<?= $feedbackFeature === 'recommendation' ? '1' : '0' ?>"
     data-survey-frequency-days="14">
  <button class="survey-invitation__trigger" type="button" data-survey-open aria-haspopup="dialog" aria-controls="<?= h($feedbackDialogId) ?>">
    <i class="bi bi-chat-square-heart" aria-hidden="true"></i>
    <span><?= $feedbackFeature === 'syna_chat' ? 'Đánh giá tư vấn SYNA' : 'Đánh giá trải nghiệm' ?></span>
  </button>

  <dialog class="survey-dialog" id="<?= h($feedbackDialogId) ?>" data-survey-dialog aria-labelledby="<?= h($feedbackDialogId) ?>-title">
    <form class="survey-form" action="<?= h(BASE_URL . '/index.php?r=feature_feedback') ?>" method="post" data-survey-form novalidate>
      <input type="hidden" name="csrf" value="<?= h($_SESSION['feature_feedback_csrf']) ?>">
      <input type="hidden" name="interaction_id" value="<?= h($feedbackInteractionId) ?>">

      <header class="survey-dialog__header">
        <div>
          <h2 id="<?= h($feedbackDialogId) ?>-title"><?= h($feedbackPrompt) ?></h2>
          <?php if ($isRoutineSurvey): ?>
            <p>Phản hồi giúp nhóm đánh giá trải nghiệm nhận gợi ý routine. Bạn có thể bỏ qua. Nếu không đặt ngân sách hoặc chưa xem giá, chọn “Không áp dụng” ở câu về ngân sách.</p>
          <?php elseif ($feedbackFeature === 'staff_workspace'): ?>
            <p>Trả lời dựa trên lần bạn vừa xử lý đơn hàng. Với bước chưa thực hiện, chọn “Không áp dụng” nếu có.</p>
          <?php elseif ($feedbackFeature === 'admin_workspace'): ?>
            <p>Trả lời sau khi xem trang tổng quan cho một khoảng thời gian cụ thể. Với nội dung chưa xem, chọn “Không áp dụng” nếu có.</p>
          <?php else: ?>
            <p>Chọn mức đồng ý với từng câu. <?= $feedbackTemplate['version'] >= 3 ? 'Nếu chưa trải nghiệm nội dung được hỏi, hãy chọn “Chưa sử dụng / Không áp dụng” khi có lựa chọn này.' : 'Góp ý của bạn giúp SkinSyntax cải thiện trải nghiệm.' ?></p>
          <?php endif; ?>
        </div>
        <button class="survey-dialog__close" type="button" data-survey-close aria-label="Đóng khảo sát">
          <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
      </header>

      <div class="survey-progress" aria-live="polite">
        <div class="survey-progress__copy"><strong data-survey-progress-text>0/<?= count($feedbackTemplate['questions']) ?> câu</strong><span>Có thể bỏ qua bất kỳ lúc nào</span></div>
        <div class="survey-progress__track" aria-hidden="true"><span data-survey-progress-bar></span></div>
      </div>

      <div class="survey-form__body">
      <div class="survey-questions">
        <?php foreach ($feedbackTemplate['questions'] as $index => $question): ?>
          <fieldset class="survey-question" data-survey-question>
            <legend><span><?= $index + 1 ?></span><?= h($question['text']) ?></legend>
            <div class="survey-question__options">
              <?php foreach (SurveyService::SCALE as $value => $label): ?>
                <?php $inputId = $feedbackDialogId . '-' . strtolower($question['id']) . '-' . $value; ?>
                <input id="<?= h($inputId) ?>" type="radio" name="answers[<?= h($question['id']) ?>]" value="<?= $value ?>" required>
                <label for="<?= h($inputId) ?>" title="<?= h($label) ?>"><strong><?= $value ?></strong><span><?= h($label) ?></span></label>
              <?php endforeach; ?>
              <?php if (!empty($question['allow_na'])): ?>
                <?php $naId = $feedbackDialogId . '-' . strtolower($question['id']) . '-na'; ?>
                <input id="<?= h($naId) ?>" type="radio" name="answers[<?= h($question['id']) ?>]" value="<?= h(SurveyService::NOT_APPLICABLE) ?>">
                <label class="survey-question__na" for="<?= h($naId) ?>">Chưa sử dụng / Không áp dụng</label>
              <?php endif; ?>
            </div>
          </fieldset>
        <?php endforeach; ?>
      </div>

      <label class="survey-comment">
        <span><?= h($feedbackCommentPrompt) ?> <small>Không bắt buộc</small></span>
        <textarea name="comment" maxlength="1000" rows="3" placeholder="Vui lòng tránh nhập tên, email, mã đơn hoặc thông tin sức khỏe cá nhân."></textarea>
      </label>
      </div>

      <p class="survey-form__error" data-survey-error role="alert" hidden></p>
      <div class="survey-form__actions">
        <button class="survey-button survey-button--secondary" type="button" data-survey-skip>Bỏ qua</button>
        <button class="survey-button survey-button--primary" type="submit" data-survey-submit>
          <span>Gửi đánh giá</span><i class="bi bi-arrow-right" aria-hidden="true"></i>
        </button>
      </div>
    </form>

    <section class="survey-success" data-survey-success hidden aria-live="polite">
      <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
      <h2>Cảm ơn bạn đã phản hồi</h2>
      <p>Đánh giá của bạn đã được lưu.</p>
      <button class="survey-button survey-button--primary" type="button" data-survey-close>Đóng</button>
    </section>
  </dialog>
</div>
<link rel="stylesheet" href="<?= h($surveyAssetBase . '/assets/css/survey-feedback.css?v=' . (int)@filemtime(dirname(__DIR__, 2) . '/public/assets/css/survey-feedback.css')) ?>">
<script src="<?= h($surveyAssetBase . '/assets/js/survey-feedback.js?v=' . (int)@filemtime(dirname(__DIR__, 2) . '/public/assets/js/survey-feedback.js')) ?>" defer></script>
