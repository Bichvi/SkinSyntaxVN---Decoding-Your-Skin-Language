(() => {
  const panel = document.getElementById('pane-danh-gia');
  if (!panel) return;

  const filters = panel.querySelector('.review-filter-tabs');
  const error = document.getElementById('product-review-filter-error');
  const photoDialog = document.getElementById('product-review-photo');
  const fullPhoto = photoDialog?.querySelector('img');
  const currentProduct = new URL(location.href).searchParams.get('id');
  let request;

  async function loadReviews(url, pushHistory, focusLink) {
    request?.abort();
    const controller = new AbortController();
    request = controller;
    const previous = document.getElementById('product-review-results');
    previous.setAttribute('aria-busy', 'true');
    error.hidden = true;
    const fragment = new URL(url);
    fragment.searchParams.set('review_fragment', '1');
    try {
      const response = await fetch(fragment, { signal: controller.signal });
      if (!response.ok) throw new Error('Review request failed');
      const html = new DOMParser().parseFromString(await response.text(), 'text/html');
      const results = html.getElementById('product-review-results');
      if (!results) throw new Error('Review results missing');
      if (controller.signal.aborted) return;
      previous.replaceWith(results);
      if (focusLink) {
        const target = results.querySelector('[aria-current="page"]') || results;
        if (target === results) target.tabIndex = -1;
        target.focus({ preventScroll: true });
      }
      for (const link of filters.querySelectorAll('a')) {
        const query = new URL(link.href).searchParams;
        const active = ['review_star', 'review_filter'].every(key =>
          query.get(key) === url.searchParams.get(key));
        link.classList.toggle('is-active', active);
        if (active) link.setAttribute('aria-current', 'true');
        else link.removeAttribute('aria-current');
      }
      if (pushHistory && url.href !== location.href) history.pushState({ productReviews: true }, '', url);
    } catch (failure) {
      if (controller.signal.aborted) return;
      error.textContent = 'Chưa thể tải đánh giá. Vui lòng thử lại.';
      error.hidden = false;
    } finally {
      if (request === controller) {
        previous.removeAttribute('aria-busy');
        request = null;
      }
    }
  }

  panel.addEventListener('click', event => {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
    const photo = event.target.closest('[data-review-photo]');
    if (photo && typeof photoDialog?.showModal === 'function' && fullPhoto) {
      event.preventDefault();
      fullPhoto.referrerPolicy = 'no-referrer';
      fullPhoto.alt = photo.querySelector('img').alt;
      fullPhoto.src = photo.href;
      photoDialog.showModal();
      return;
    }
    const link = event.target.closest('.review-filter-tabs a, #product-review-results .pagination a');
    if (!link) return;
    const url = new URL(link.href);
    if (url.origin !== location.origin) return;
    event.preventDefault();
    url.hash = 'tab-danh-gia';
    loadReviews(url, true, !filters.contains(link));
  });
  photoDialog?.addEventListener('close', () => fullPhoto?.removeAttribute('src'));

  window.addEventListener('popstate', () => {
    const url = new URL(location.href);
    if (url.searchParams.get('id') === currentProduct) loadReviews(url, false, false);
  });

  const body = document.getElementById('reviewBody');
  const count = document.getElementById('reviewBodyCount');
  const images = document.getElementById('reviewImages');
  const reward = panel.querySelector('[data-review-reward]');
  const estimate = reward?.querySelector('[data-review-estimate]');
  const updateReward = () => {
    if (!reward || !body || !images || !estimate) return;
    const letters = Array.from(body.value.replace(/[\p{Z}\s]+/gu, '')).length;
    const hasDetail = letters >= Number(reward.dataset.minDetail);
    const hasPhoto = images.validity.valid && images.files.length > 0;
    reward.querySelector('[data-review-detail-goal]').dataset.earned = String(hasDetail);
    reward.querySelector('[data-review-photo-goal]').dataset.earned = String(hasPhoto);
    const amount = Number(reward.dataset.base) + Number(reward.dataset.bonus) * (Number(hasDetail) + Number(hasPhoto));
    const copy = 'Dự kiến tối đa ' + amount + ' Xu nếu đánh giá hợp lệ.';
    if (estimate.textContent !== copy) estimate.textContent = copy;
  };
  if (body && count) {
    const updateCount = () => {
      count.textContent = body.value.length.toLocaleString('vi-VN') + ' / 2.000 ký tự';
      updateReward();
    };
    body.addEventListener('input', updateCount);
    updateCount();
  }

  if (!images) return;
  const form = images.form;
  const submitError = document.getElementById('reviewSubmitError');
  const submit = form.querySelector('button[type="submit"]');
  form.addEventListener('invalid', event => {
    if (!submitError.hidden) return;
    const messages = { so_sao: 'Bạn chưa chọn số sao.', noi_dung: 'Bạn chưa viết nhận xét.' };
    submitError.textContent = messages[event.target.name] || event.target.validationMessage;
    submitError.hidden = false;
  }, true);
  form.addEventListener('input', () => { submitError.hidden = true; });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (submit.disabled) return;
    submit.disabled = true;
    form.setAttribute('aria-busy', 'true');
    submitError.hidden = true;
    const originalLabel = submit.textContent;
    submit.textContent = 'Đang gửi…';
    let navigating = false;
    try {
      const response = await fetch(form.action, {
        method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' },
        cache: 'no-store',
      });
      if (response.status === 413) throw new Error('Ảnh gửi lên quá lớn. Bạn có thể bỏ bớt ảnh hoặc chọn ảnh nhỏ hơn.');
      if (response.redirected || response.status === 401 || response.status === 403) {
        throw new Error('Phiên đăng nhập không còn hợp lệ. Hãy mở lại trang từ tài khoản khách hàng.');
      }
      if (!(response.headers.get('Content-Type') || '').includes('application/json')) {
        throw new Error('Chưa nhận được kết quả gửi. Hãy kiểm tra danh sách đánh giá trước khi thử lại.');
      }
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Chưa thể gửi đánh giá.');
      const destination = new URL(result.url, location.href);
      if (destination.origin !== location.origin) throw new Error('Đã lưu đánh giá. Hãy tải lại trang để xem.');
      location.replace(destination);
      navigating = true;
    } catch (failure) {
      submitError.textContent = failure instanceof TypeError
        ? 'Mất kết nối khi gửi. Hãy kiểm tra danh sách đánh giá trước khi thử lại.'
        : failure.message;
      submitError.hidden = false;
      submitError.focus();
    } finally {
      if (!navigating) {
        submit.disabled = false;
        submit.textContent = originalLabel;
        form.removeAttribute('aria-busy');
      }
    }
  });
  const imageError = document.getElementById('reviewImageError');
  images.addEventListener('change', () => {
    const files = Array.from(images.files);
    let message = '';
    if (files.length > 5) message = 'Bạn có thể tải tối đa 5 ảnh.';
    else if (files.some(file => file.size > 5 * 1024 * 1024)) message = 'Mỗi ảnh phải có dung lượng tối đa 5 MB.';
    else if (files.some(file => file.type && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type))) message = 'Chỉ nhận ảnh JPG, PNG hoặc WebP hợp lệ, tối đa 5 MB và 16 triệu pixel mỗi ảnh.';
    imageError.textContent = message || (files.length ? 'Đã chọn ' + files.length + ' ảnh.' : '');
    imageError.classList.toggle('text-danger', Boolean(message));
    imageError.classList.toggle('text-muted', !message);
    images.setCustomValidity(message);
    updateReward();
  });
})();
