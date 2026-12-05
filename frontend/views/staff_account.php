<?php $accountHubAvatar = true; ?>
<link rel="stylesheet" href="<?= h(BASE_URL . '/assets/css/account-hub.css?v=1') ?>">
<div class="account-dashboard container py-4">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div><h1 class="h3">Tài khoản nhân viên</h1><p class="text-muted mb-0">Quản lý ảnh đại diện và mật khẩu của bạn.</p></div>
    <a class="btn btn-outline-brand" href="<?= h(BASE_URL . '/index.php?r=' . (current_role() === 'admin' ? 'admin_dashboard' : 'staff_dashboard')) ?>">Về trang làm việc</a>
  </div>
  <div class="row g-4">
    <section class="col-lg-6" aria-label="Thông tin nhân viên">
      <div class="account-surface p-4 mb-3"><h2 class="h5">Thông tin tài khoản</h2>
        <dl class="mb-0"><dt>Họ tên</dt><dd><?= h($staffAccount['ho_ten'] ?? '') ?></dd>
          <dt>Email</dt><dd class="text-break"><?= h($staffAccount['email'] ?? '') ?></dd>
          <dt>Số điện thoại</dt><dd><?= h($staffAccount['so_dien_thoai'] ?? $staffAccount['sdt'] ?? 'Chưa cập nhật') ?></dd>
          <dt>Vai trò</dt><dd><?= current_role() === 'admin' ? 'Quản trị viên' : 'Nhân viên' ?></dd></dl>
        <p class="small text-muted mb-0">Liên hệ quản lý để đổi thông tin liên hệ hoặc quyền làm việc.</p>
      </div>
      <?php require __DIR__ . '/partials/account_avatar.php'; ?>
    </section>
    <section class="col-lg-6" aria-labelledby="staff-password-title">
      <form class="account-surface p-4" action="<?= h(BASE_URL . '/index.php?r=doimatkhau') ?>" method="post" data-staff-password>
        <h2 id="staff-password-title" class="h5">Đổi mật khẩu</h2>
        <input type="hidden" name="csrf" value="<?= h($_SESSION['staff_password_csrf']) ?>">
        <label class="form-label" for="staff-current-password">Mật khẩu hiện tại</label>
        <input class="form-control mb-3" id="staff-current-password" name="mat_khau_hien_tai" type="password" autocomplete="current-password" required>
        <label class="form-label" for="staff-new-password">Mật khẩu mới</label>
        <input class="form-control" id="staff-new-password" name="mat_khau_moi" type="password" autocomplete="new-password" minlength="10" maxlength="72" aria-describedby="staff-password-hint" required>
        <p class="small text-muted mt-1" id="staff-password-hint">Từ 10 đến 72 ký tự. Sau khi đổi, các phiên đăng nhập cũ sẽ hết hiệu lực.</p>
        <label class="form-label" for="staff-confirm-password">Nhập lại mật khẩu mới</label>
        <input class="form-control mb-3" id="staff-confirm-password" name="xac_nhan_mat_khau" type="password" autocomplete="new-password" minlength="10" maxlength="72" required>
        <p data-staff-password-status role="status"></p>
        <button type="submit" class="btn btn-brand">Đổi mật khẩu</button>
        <a class="d-inline-block ms-3" href="<?= h(BASE_URL . '/index.php?auth=forgot') ?>">Quên mật khẩu?</a>
      </form>
    </section>
  </div>
</div>
<script src="<?= h(BASE_URL . '/assets/js/staff-account.js?v=1') ?>" defer></script>
