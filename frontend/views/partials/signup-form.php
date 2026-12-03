<?php
// AuthController loads SignupTurnstile in all three public entry points.
$signupTurnstile = SignupTurnstile::fromEnv();
if (empty($_SESSION['signup_form_token'])) $_SESSION['signup_form_token'] = bin2hex(random_bytes(32));
$signupOtpState = $_SESSION['signup_email_otp'] ?? [];
$signupOtpActive = is_array($signupOtpState) && ($signupOtpState['turnstile_verified'] ?? false) === true
    && (int)($signupOtpState['expires_at'] ?? 0) > time();
$signupError = $showAuthModalFlash && $authModalMode === 'register' ? (string)$flashErrorMessage : '';
$signupErrorField = match (true) {
    str_starts_with($signupError, 'Captcha') => 'captcha',
    str_contains($signupError, 'OTP') => 'otp',
    str_starts_with($signupError, 'Email') => 'email',
    str_starts_with($signupError, 'Mật khẩu nhập lại') => 'mat_khau2',
    str_starts_with($signupError, 'Mật khẩu') => 'mat_khau',
    str_starts_with($signupError, 'Bạn cần đồng ý') => 'terms_agree',
    default => '',
};
?>
<h3 class="signup-title">Đăng ký tài khoản</h3>
<p class="signup-intro">Tạo tài khoản SkinSyntax để lưu đơn hàng, routine và nhận gợi ý cá nhân hóa.</p>

<form class="signup-form" method="post" action="<?= h(BASE_URL . '/index.php?r=xulydangky') ?>" id="authRegisterForm"
      data-otp-url="<?= h(BASE_URL . '/index.php?r=gui_otp_dang_ky') ?>"
      data-otp-email="<?= h($signupOtpActive ? (string)$signupOtpState['email'] : '') ?>"
      data-otp-cooldown="<?= $signupOtpActive ? max(0, 60 - (time() - (int)$signupOtpState['sent_at'])) : 0 ?>">
  <input type="hidden" name="signup_token" value="<?= h($_SESSION['signup_form_token']) ?>">
  <div class="signup-error signup-form-message" data-signup-error="" role="alert"><?= $signupErrorField === '' ? h($signupError) : '' ?></div>

  <fieldset class="signup-section">
    <legend>Thông tin tài khoản</legend>
    <div class="signup-field">
      <label for="authRegisterEmail">Email</label>
      <input class="form-control" type="email" id="authRegisterEmail" name="email" value="<?= h((string)($signupOld['email'] ?? '')) ?>"
             autocomplete="email" autocapitalize="none" aria-describedby="authRegisterEmailError" required>
      <p class="signup-error" id="authRegisterEmailError" data-signup-error="email" aria-live="polite"><?= $signupErrorField === 'email' ? h($signupError) : '' ?></p>
    </div>
    <div class="signup-grid signup-grid--password">
      <?php foreach ([
          'mat_khau' => ['authRegisterPassword', 'Mật khẩu', 'mật khẩu'],
          'mat_khau2' => ['authRegisterPasswordConfirm', 'Xác nhận mật khẩu', 'mật khẩu xác nhận'],
      ] as $name => [$id, $label, $toggleLabel]): ?>
        <div class="signup-field">
          <label for="<?= $id ?>"><?= $label ?></label>
          <div class="signup-password">
            <input class="form-control" type="password" id="<?= $id ?>" name="<?= $name ?>" minlength="8" maxlength="32"
                   autocomplete="new-password" aria-describedby="<?= $id ?>Error<?= $name === 'mat_khau' ? ' authRegisterPasswordRule' : '' ?>" required>
            <button class="signup-password-toggle" type="button" data-signup-password="<?= $id ?>" aria-controls="<?= $id ?>"
                    aria-label="Hiện <?= $toggleLabel ?>">
              <i class="fa-regular fa-eye" aria-hidden="true"></i>
            </button>
          </div>
          <p class="signup-error" id="<?= $id ?>Error" data-signup-error="<?= $name ?>" aria-live="polite"><?= $signupErrorField === $name ? h($signupError) : '' ?></p>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="signup-hint" id="authRegisterPasswordRule">8–32 ký tự, gồm chữ hoa, chữ thường, số và ký tự đặc biệt.</p>
  </fieldset>

  <fieldset class="signup-section">
    <legend>Thông tin cá nhân</legend>
    <div class="signup-field">
      <label for="authRegisterFullName">Họ tên</label>
      <input class="form-control" type="text" id="authRegisterFullName" name="ho_ten" value="<?= h((string)($signupOld['ho_ten'] ?? '')) ?>"
             autocomplete="name" aria-describedby="authRegisterFullNameError" required>
      <p class="signup-error" id="authRegisterFullNameError" data-signup-error="ho_ten" aria-live="polite"></p>
    </div>
    <fieldset class="signup-field">
      <legend>Giới tính</legend>
      <div class="signup-options">
        <?php foreach (['Khong xac dinh' => 'Không xác định', 'Nam' => 'Nam', 'Nữ' => 'Nữ'] as $value => $label): ?>
          <label class="signup-choice">
            <input type="radio" name="gioi_tinh" value="<?= h($value) ?>" <?= (($signupOld['gioi_tinh'] ?? '') ?: 'Khong xac dinh') === $value ? 'checked' : '' ?>>
            <span><?= h($label) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <fieldset class="signup-field">
      <legend>Ngày sinh <span class="signup-optional">(không bắt buộc)</span></legend>
      <div class="signup-grid signup-grid--birthday">
        <?php foreach ([
            'ngay_sinh' => ['Day', 'Ngày', 'bday-day', $signupDayOptions],
            'thang_sinh' => ['Month', 'Tháng', 'bday-month', $signupMonthOptions],
            'nam_sinh' => ['Year', 'Năm', 'bday-year', $signupYearOptions],
        ] as $name => [$id, $label, $autocomplete, $options]): ?>
          <div class="signup-field">
            <label for="authRegisterBirth<?= $id ?>"><?= $label ?></label>
            <select class="form-select" id="authRegisterBirth<?= $id ?>" name="<?= $name ?>" autocomplete="<?= $autocomplete ?>" aria-describedby="authRegisterBirthError">
              <option value="">—</option>
              <?php foreach ($options as $option): ?>
                <option value="<?= $option ?>" <?= (string)($signupOld[$name] ?? '') === (string)$option ? 'selected' : '' ?>><?= $option ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="signup-error" id="authRegisterBirthError" data-signup-error="ngay_sinh" aria-live="polite"></p>
    </fieldset>
  </fieldset>

  <fieldset class="signup-section">
    <legend>Xác thực email</legend>
    <p class="signup-hint">Hoàn tất xác minh bảo mật, rồi bấm Gửi mã OTP. Mã được gửi đến email bạn đã nhập.</p>
    <div class="signup-field">
      <span class="signup-security-label" id="authRegisterSecurityLabel">Xác minh bảo mật</span>
      <div class="signup-turnstile" id="authRegisterTurnstile" tabindex="-1"
           role="group" aria-labelledby="authRegisterSecurityLabel" aria-describedby="authRegisterCaptchaError"
           data-sitekey="<?= h($signupTurnstile->siteKey()) ?>"></div>
      <p class="signup-hint" id="authRegisterSecurityStatus" role="status"><?= $signupTurnstile->configured() ? 'Đang chuẩn bị xác minh…' : 'Xác minh bảo mật chưa sẵn sàng. Vui lòng thử lại sau.' ?></p>
      <button class="signup-secondary" id="authRegisterSecurityRetry" type="button" hidden>Thử lại xác minh</button>
      <?php if ($signupTurnstile->testing()): ?><p class="signup-hint">Môi trường thử nghiệm: xác minh bảo mật đang dùng chế độ kiểm thử.</p><?php endif; ?>
      <noscript><p class="signup-error">Vui lòng bật JavaScript để xác minh bảo mật và nhận mã OTP.</p></noscript>
      <p class="signup-error" id="authRegisterCaptchaError" data-signup-error="captcha" aria-live="polite"><?= $signupErrorField === 'captcha' ? h($signupError) : '' ?></p>
    </div>
    <div class="signup-otp-action">
      <button class="signup-secondary" id="authRegisterOtpButton" type="button">Gửi mã OTP</button>
      <p class="signup-hint" id="authRegisterOtpHint" role="status"></p>
    </div>
    <div class="signup-field">
      <label for="authRegisterOtpInput">Mã OTP (6 chữ số)</label>
      <input class="form-control signup-otp-input" type="text" id="authRegisterOtpInput" name="otp" inputmode="numeric"
             maxlength="6" pattern="[0-9]{6}" autocomplete="one-time-code" aria-describedby="authRegisterOtpError" required>
      <p class="signup-error" id="authRegisterOtpError" data-signup-error="otp" aria-live="polite"><?= $signupErrorField === 'otp' ? h($signupError) : '' ?></p>
    </div>
  </fieldset>

  <fieldset class="signup-section signup-consents">
    <legend>Điều khoản và bảo mật</legend>
    <div class="signup-consent">
      <input id="authRegisterTerms" type="checkbox" name="terms_agree" value="1" <?= ($signupOld['terms_agree'] ?? '') === '1' ? 'checked' : '' ?>
             aria-describedby="authRegisterTermsError" required>
      <div>
        <label for="authRegisterTerms">Tôi đã đọc và đồng ý với <a href="<?= h(BASE_URL . '/legal/terms-of-service.html') ?>" target="_blank" rel="noopener">Điều kiện giao dịch chung</a> và <a href="<?= h(BASE_URL . '/legal/privacy-policy.html') ?>" target="_blank" rel="noopener">Chính sách bảo mật thông tin</a>.</label>
        <p class="signup-error" id="authRegisterTermsError" data-signup-error="terms_agree" aria-live="polite"><?= $signupErrorField === 'terms_agree' ? h($signupError) : '' ?></p>
      </div>
    </div>
    <div class="signup-consent">
      <input id="authRegisterPrivacy" type="checkbox" name="privacy_consent" value="1" <?= ($signupOld['privacy_consent'] ?? '') === '1' ? 'checked' : '' ?>
             aria-describedby="authRegisterPrivacyError" required>
      <div>
        <label for="authRegisterPrivacy">Tôi đồng ý với chính sách xử lý dữ liệu cá nhân của SkinSyntax.</label>
        <p class="signup-error" id="authRegisterPrivacyError" data-signup-error="privacy_consent" aria-live="polite"></p>
      </div>
    </div>
    <div class="signup-consent">
      <input id="authRegisterOptIn" type="checkbox" name="email_opt_in" value="1" <?= !isset($signupOld['email_opt_in']) || $signupOld['email_opt_in'] === '1' ? 'checked' : '' ?>>
      <label for="authRegisterOptIn">Nhận thông tin khuyến mãi qua email (không bắt buộc).</label>
    </div>
  </fieldset>

  <button class="btn signup-submit" type="submit">Đăng ký</button>
</form>
