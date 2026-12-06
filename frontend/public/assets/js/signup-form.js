(() => {
  const form = document.getElementById('authRegisterForm');
  if (!form) return;

  const fields = form.elements;
  const otpButton = form.querySelector('#authRegisterOtpButton');
  const otpStatus = form.querySelector('#authRegisterOtpHint');
  const security = form.querySelector('#authRegisterTurnstile');
  const securityStatus = form.querySelector('#authRegisterSecurityStatus');
  const securityRetry = form.querySelector('#authRegisterSecurityRetry');
  const submitButton = form.querySelector('[type="submit"]');
  const errors = new Map(Array.from(form.querySelectorAll('[data-signup-error]'), node => [node.dataset.signupError, node]));
  const birthFields = [fields.ngay_sinh, fields.thang_sinh, fields.nam_sinh];
  const requiredBeforeOtp = ['email', 'mat_khau', 'mat_khau2', 'ho_ten', 'ngay_sinh'];
  const requiredForSignup = [...requiredBeforeOtp, 'otp', 'terms_agree', 'privacy_consent'];
  const passwordPattern = /^(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9])[^\n]+$/;
  const encoder = new TextEncoder();
  const draftKey = 'skinsyntaxRegisterDraft';
  const draftNames = ['email', 'ho_ten', 'gioi_tinh', 'ngay_sinh', 'thang_sinh', 'nam_sinh', 'terms_agree', 'privacy_consent', 'email_opt_in'];
  let busy = '';
  let sentTo = form.dataset.otpEmail || '';
  let cooldownUntil = 0;
  let cooldownTimer;
  let widgetId;
  let securityToken = '';
  let securityLoading = false;

  function securityMessage(message, retry = false) {
    securityStatus.textContent = message;
    securityRetry.hidden = !retry;
  }

  function resetSecurity() {
    securityToken = '';
    securityMessage('Đang xác minh…');
    if (widgetId !== undefined && window.turnstile) window.turnstile.reset(widgetId);
    else loadSecurity();
  }

  function renderSecurity() {
    if (widgetId !== undefined || !security.getClientRects().length || !window.turnstile?.render) return;
    widgetId = window.turnstile.render(security, {
      sitekey: security.dataset.sitekey, action: 'signup_otp', language: 'vi',
      size: matchMedia('(max-width: 370px)').matches ? 'compact' : 'flexible', theme: 'light',
      callback(token) {
        securityToken = token;
        setError('captcha', '');
        securityMessage('Đã xác minh. Bạn có thể gửi mã OTP.');
      },
      'expired-callback'() {
        securityToken = '';
        securityMessage('Xác minh đã hết hạn. Vui lòng xác minh lại.', true);
      },
      'error-callback'() {
        securityToken = '';
        securityMessage('Không thể xác minh lúc này. Kiểm tra kết nối rồi thử lại.', true);
      },
      'timeout-callback'() {
        securityToken = '';
        securityMessage('Xác minh quá thời gian. Vui lòng thử lại.', true);
      },
    });
  }

  function loadSecurity() {
    if (!security.dataset.sitekey || !security.getClientRects().length) return;
    if (window.turnstile?.render) { renderSecurity(); return; }
    if (securityLoading) return;
    securityLoading = true;
    securityMessage('Đang chuẩn bị xác minh…');
    const script = document.createElement('script');
    script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    script.async = true;
    const timeout = window.setTimeout(() => {
      securityLoading = false;
      script.onload = script.onerror = null;
      script.remove();
      securityMessage('Tải xác minh quá lâu. Kiểm tra kết nối rồi thử lại.', true);
    }, 15000);
    script.onload = () => {
      window.clearTimeout(timeout);
      securityLoading = false;
      renderSecurity();
    };
    script.onerror = () => {
      window.clearTimeout(timeout);
      securityLoading = false;
      script.remove();
      securityMessage('Không tải được xác minh. Kiểm tra kết nối rồi thử lại.', true);
    };
    document.head.append(script);
  }

  function setError(name, message) {
    const error = errors.get(name) || errors.get('');
    error.textContent = message;
    const controls = name === 'ngay_sinh' ? birthFields : [fields[name]];
    controls.filter(Boolean).forEach(control => {
      if (message) control.setAttribute('aria-invalid', 'true');
      else control.removeAttribute('aria-invalid');
    });
  }

  function birthError() {
    const [day, month, year] = birthFields.map(field => Number(field.value));
    if (!day && !month && !year) return '';
    if (!day || !month || !year) return 'Chọn đủ ngày, tháng và năm sinh.';
    const date = new Date(year, month - 1, day);
    return date.getMonth() === month - 1 && date <= new Date() ? '' : 'Ngày sinh chưa hợp lệ.';
  }

  function validationMessage(name) {
    const field = fields[name];
    switch (name) {
      case 'email':
        if (!field.value.trim()) return 'Nhập email của bạn.';
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(field.value.trim()) && !field.validity.typeMismatch
          ? '' : 'Nhập địa chỉ email hợp lệ.';
      case 'mat_khau': {
        if (!field.value) return 'Nhập mật khẩu.';
        const length = encoder.encode(field.value).length;
        return length >= 8 && length <= 32 && passwordPattern.test(field.value)
          ? '' : 'Mật khẩu chưa đáp ứng yêu cầu.';
      }
      case 'mat_khau2':
        if (!field.value) return 'Xác nhận mật khẩu của bạn.';
        return field.value === fields.mat_khau.value ? '' : 'Mật khẩu xác nhận không khớp.';
      case 'ho_ten':
        return field.value.trim() ? '' : 'Nhập họ tên của bạn.';
      case 'ngay_sinh':
        return birthError();
      case 'otp':
        if (fields.email.value.trim().toLowerCase() !== sentTo.toLowerCase()) return 'Hãy gửi mã OTP cho email này trước khi đăng ký.';
        if (!field.value.trim()) return 'Nhập mã được gửi đến email của bạn.';
        return /^[0-9]{6}$/.test(field.value.trim()) ? '' : 'Mã OTP phải gồm đúng 6 chữ số.';
      case 'terms_agree':
        return field.checked ? '' : 'Xác nhận bạn đồng ý với điều khoản và chính sách bảo mật.';
      case 'privacy_consent':
        return field.checked ? '' : 'Xác nhận bạn đồng ý với chính sách xử lý dữ liệu cá nhân.';
    }
    return '';
  }

  function validate(names) {
    let firstInvalid;
    for (const name of names) {
      const message = validationMessage(name);
      setError(name, message);
      if (message && !firstInvalid) firstInvalid = fields[name];
    }
    firstInvalid?.focus();
    return !firstInvalid;
  }

  function checkedFieldValue(name) {
    const field = fields[name];
    return field.type === 'checkbox' ? (field.checked ? '1' : '0') : field.value;
  }

  function updateDraft(action) {
    try {
      if (action === 'save') {
        const values = Object.fromEntries(draftNames.map(name => [name, checkedFieldValue(name)]));
        sessionStorage.setItem(draftKey, JSON.stringify({ fields: values }));
      } else if (action === 'clear') {
        sessionStorage.removeItem(draftKey);
      } else {
        const values = JSON.parse(sessionStorage.getItem(draftKey))?.fields;
        if (!values) return;
        for (const name of draftNames) {
          if (typeof values[name] !== 'string') continue;
          const field = fields[name];
          if (field.type === 'checkbox') field.checked = values[name] === '1';
          else field.value = values[name];
        }
      }
    } catch {
      // Storage may be turned off. Current input values remain available in the form.
    }
  }

  function setOtpStatus(message, type = '') {
    otpStatus.textContent = message;
    otpStatus.dataset.state = type;
  }

  function updateButtons() {
    const remaining = Math.max(0, Math.ceil((cooldownUntil - Date.now()) / 1000));
    const label = sentTo ? 'Gửi lại mã OTP' : 'Gửi mã OTP';
    otpButton.disabled = Boolean(busy || remaining || !security.dataset.sitekey);
    otpButton.textContent = busy === 'otp' ? 'Đang gửi…' : remaining ? `${label} (${remaining}s)` : label;
    securityRetry.disabled = Boolean(busy);
    submitButton.disabled = Boolean(busy);
    submitButton.textContent = busy === 'submit' ? 'Đang đăng ký…' : 'Đăng ký';
    if (!remaining) window.clearInterval(cooldownTimer);
  }

  function startCooldown(seconds) {
    window.clearInterval(cooldownTimer);
    cooldownUntil = Date.now() + (Number(seconds) || 0) * 1000;
    cooldownTimer = window.setInterval(updateButtons, 250);
  }

  async function sendOtp() {
    if (busy || otpButton.disabled || !validate(requiredBeforeOtp)) return;
    if (!securityToken) {
      setError('captcha', 'Vui lòng hoàn tất xác minh bảo mật trước khi nhận mã OTP.');
      security.focus();
      loadSecurity();
      return;
    }
    const email = fields.email.value.trim();
    const token = securityToken;
    busy = 'otp';
    setOtpStatus('');
    setError('', '');
    updateButtons();

    try {
      const response = await fetch(form.dataset.otpUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ email, signup_token: fields.signup_token.value, 'cf-turnstile-response': token }),
      });
      const payload = await response.json();
      if (response.ok && payload.ok) {
        sentTo = email;
        fields.otp.value = '';
        startCooldown(60);
        if (fields.email.value.trim() === email) {
          setOtpStatus(payload.message || 'Mã OTP đã được gửi đến email của bạn.', 'success');
          setError('otp', '');
          fields.otp.focus();
        }
      } else if (Object.hasOwn(payload, 'field')) {
        setError(payload.field, payload.message || 'Vui lòng thử lại.');
        if (payload.field === 'captcha') security.focus();
      } else if ([409, 422].includes(response.status) && fields.email.value.trim() === email) {
        setError('email', payload.message || 'Kiểm tra lại email của bạn.');
        fields.email.focus();
      } else {
        if (response.status === 429) startCooldown(payload.retry_after);
        setOtpStatus(payload.message || 'Không gửi được mã OTP. Vui lòng thử lại.', 'error');
      }
    } catch {
      setOtpStatus('Không thể gửi mã OTP lúc này. Vui lòng thử lại.', 'error');
    } finally {
      busy = '';
      resetSecurity();
      updateButtons();
    }
  }

  function showRegistrationErrors(html) {
    const result = document.createElement('template');
    result.innerHTML = html;
    const returnedForm = result.content.querySelector('#authRegisterForm');
    if (!returnedForm) throw new Error('Registration response unavailable');
    fields.signup_token.value = returnedForm.elements.signup_token.value;
    sentTo = returnedForm.dataset.otpEmail || '';

    const messages = Array.from(returnedForm.querySelectorAll('[data-signup-error]'))
      .filter(node => node.textContent.trim());
    if (!messages.length) throw new Error('Registration error unavailable');
    for (const message of messages) {
      setError(message.dataset.signupError, message.textContent.trim());
    }
    const field = fields[messages[0].dataset.signupError];
    (field || submitButton).focus();
  }

  async function submitRegistration(event) {
    event.preventDefault();
    if (busy || !validate(requiredForSignup)) return;
    const body = new URLSearchParams(new FormData(form));
    body.set('email', fields.email.value.trim());
    body.set('otp', fields.otp.value.trim());
    busy = 'submit';
    setError('', '');
    updateButtons();

    try {
      // Keep the actual fields in this page while the existing POST validates and redirects.
      const response = await fetch(form.action, {
        method: 'POST',
        headers: { 'X-SkinSyntax-Signup': '1' },
        body,
        cache: 'no-store',
      });
      const destination = new URL(response.url);
      if (!response.ok || !response.redirected || destination.origin !== location.origin) {
        throw new Error('Registration response unavailable');
      }
      if (destination.searchParams.get('r') === 'khaosat') {
        updateDraft('clear');
        location.assign(destination.href);
        return;
      }
      if (destination.searchParams.get('auth') !== 'register') throw new Error('Unexpected registration redirect');
      showRegistrationErrors(await response.text());
    } catch {
      setError('', 'Chưa nhận được kết quả đăng ký. Vui lòng thử lại.');
    } finally {
      busy = '';
      updateButtons();
    }
  }

  form.noValidate = true;
  updateDraft('restore');
  for (const [name, node] of errors) if (node.textContent.trim()) setError(name, node.textContent.trim());

  form.addEventListener('input', event => {
    const name = event.target.name;
    if (draftNames.includes(name)) updateDraft('save');
    if (birthFields.includes(event.target)) {
      if (errors.get('ngay_sinh').textContent) setError('ngay_sinh', birthError());
    } else if (errors.has(name) && name) {
      const checkLive = name === 'mat_khau2' || (name === 'mat_khau' && errors.get(name).textContent);
      setError(name, checkLive && event.target.value ? validationMessage(name) : '');
    }
    if (name === 'mat_khau' && fields.mat_khau2.value) setError('mat_khau2', validationMessage('mat_khau2'));
    if (name === 'email') {
      setOtpStatus('');
      if (event.target.value.trim().toLowerCase() !== sentTo.toLowerCase()) fields.otp.value = '';
    }
  });
  fields.mat_khau.addEventListener('blur', () => {
    if (fields.mat_khau.value) setError('mat_khau', validationMessage('mat_khau'));
  });
  form.querySelectorAll('[data-signup-password]').forEach(toggle => {
    const input = form.querySelector('#' + toggle.dataset.signupPassword);
    const label = toggle.getAttribute('aria-label');
    toggle.addEventListener('click', () => {
      const visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      toggle.setAttribute('aria-label', visible ? label.replace(/^Hiện/, 'Ẩn') : label);
      toggle.querySelector('i').classList.toggle('fa-eye', !visible);
      toggle.querySelector('i').classList.toggle('fa-eye-slash', visible);
    });
  });
  securityRetry.addEventListener('click', resetSecurity);
  otpButton.addEventListener('click', sendOtp);
  form.addEventListener('submit', submitRegistration);
  if (form.dataset.otpCooldown) startCooldown(Number(form.dataset.otpCooldown));
  updateButtons();
  // The registration form also lives inside a hidden modal on ordinary pages.
  const visibility = new ResizeObserver(loadSecurity);
  visibility.observe(security);
  loadSecurity();
})();
