(() => {
  const form = document.querySelector('[data-staff-password]');
  form?.addEventListener('submit', async event => {
    event.preventDefault();
    const button = form.querySelector('[type="submit"]'), status = form.querySelector('[data-staff-password-status]');
    if (button.disabled) return;
    button.disabled = true;
    status.textContent = 'Đang đổi mật khẩu…';
    try {
      const response = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'X-Requested-With': 'XMLHttpRequest'}});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Chưa đổi được mật khẩu.');
      status.textContent = result.message;
      form.reset();
      const url = new URL(result.redirect, location.href);
      if (url.origin === location.origin) location.assign(url.href);
    } catch (error) {status.textContent = error instanceof SyntaxError ? 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.' : error.message;}
    finally {button.disabled = false;}
  });
})();
