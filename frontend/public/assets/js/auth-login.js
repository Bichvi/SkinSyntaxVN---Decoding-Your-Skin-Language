(() => {
  'use strict';
  if (window.ssInlineLogin) return;
  window.ssInlineLogin = true;
  document.addEventListener('submit', async event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-auth-login]')) return;
    event.preventDefault();
    if (form.dataset.submitting === '1') return;
    let error = form.querySelector('[data-login-error]');
    if (!error) {
      error = document.createElement('p');
      error.className = 'alert alert-danger';
      error.dataset.loginError = '';
      error.setAttribute('role', 'alert');
      form.prepend(error);
    }
    error.hidden = true;
    form.dataset.submitting = '1';
    form.setAttribute('aria-busy', 'true');
    const button = form.querySelector('[type="submit"]');
    if (button) button.disabled = true;
    const timeout = new AbortController();
    const timer = setTimeout(() => timeout.abort(), 15000);
    try {
      const response = await fetch(form.action, {method: 'POST', credentials: 'same-origin',
        headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
        body: new FormData(form), signal: timeout.signal});
      const data = await response.json();
      if (!response.ok || data.ok !== true) throw new Error(data.message || 'Chưa thể đăng nhập. Vui lòng thử lại.');
      const next = new URL(data.redirect, location.href);
      if (next.origin !== location.origin) throw new Error('Đường dẫn đăng nhập không hợp lệ.');
      location.assign(next.href);
    } catch (failure) {
      error.textContent = failure.name === 'AbortError' ? 'Kết nối đang chậm. Bạn thử đăng nhập lại nhé.'
        : failure instanceof SyntaxError || failure instanceof TypeError ? 'Chưa thể kết nối. Vui lòng thử lại.' : failure.message;
      error.hidden = false;
      form.querySelector('[name="mat_khau"]')?.focus({preventScroll: true});
    } finally {
      clearTimeout(timer);
      delete form.dataset.submitting;
      form.removeAttribute('aria-busy');
      if (button) button.disabled = false;
    }
  });
})();
