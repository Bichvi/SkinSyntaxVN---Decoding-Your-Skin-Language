<?php
$avatarUser = current_user() ?? [];
$_SESSION['account_avatar_csrf'] ??= bin2hex(random_bytes(24));
$avatarUrl = account_avatar_url($avatarUser);
$isAccountHubAvatar = !empty($accountHubAvatar);
?>
<form class="<?= $isAccountHubAvatar ? 'account-surface account-avatar' : 'border rounded-3 p-3 bg-white my-3' ?>" action="<?= h(BASE_URL . '/index.php?r=account_avatar') ?>" method="post" enctype="multipart/form-data" data-profile-async>
  <input type="hidden" name="csrf" value="<?= h($_SESSION['account_avatar_csrf']) ?>">
  <?php if (!$isAccountHubAvatar): ?>
  <h2 class="fs-6 fw-bold">Ảnh đại diện</h2>
  <?php endif; ?>
  <div class="<?= $isAccountHubAvatar ? 'account-avatar__layout' : 'd-flex align-items-center flex-wrap gap-3' ?>">
    <span class="profile-photo" aria-hidden="true">
      <i class="fa-solid fa-user"></i>
      <img data-account-avatar <?= $avatarUrl !== '' ? 'src="' . h($avatarUrl) . '"' : 'hidden' ?> alt="">
    </span>
    <?php if ($isAccountHubAvatar): ?>
      <div class="account-avatar__body">
        <h3>Ảnh đại diện</h3>
        <p id="account-avatar-hint">JPG, PNG hoặc WebP, tối đa 512 KB. <?= in_array(current_role(), ['admin', 'nhanvien'], true) ? 'Ảnh hiển thị khi chat hỗ trợ, trả lời đánh giá và bình luận livestream.' : 'Ảnh hiển thị cùng bình luận livestream của bạn.' ?></p>
        <div class="account-avatar__actions">
          <input class="form-control" type="file" name="avatar" aria-label="Chọn ảnh đại diện mới" aria-describedby="account-avatar-hint" accept="image/jpeg,image/png,image/webp" required>
          <button class="btn btn-outline-brand" type="submit">Tải ảnh lên</button>
        </div>
        <p class="small mb-0" data-profile-status role="status"></p>
      </div>
    <?php else: ?>
      <label class="flex-grow-1">
        Chọn ảnh mới
        <input class="form-control mt-1" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required>
      </label>
      <button class="btn btn-brand" type="submit">Lưu ảnh</button>
    <?php endif; ?>
  </div>
  <?php if (!$isAccountHubAvatar): ?>
  <p class="small text-muted mt-2 mb-0">JPG, PNG hoặc WebP, tối đa 512 KB. Ảnh xuất hiện công khai cùng bình luận live của bạn.</p>
  <p class="small mb-0" data-profile-status role="status"></p>
  <?php endif; ?>
</form>
<script src="<?= h(BASE_URL . '/assets/js/profile-actions.js?v=1') ?>" defer></script>
