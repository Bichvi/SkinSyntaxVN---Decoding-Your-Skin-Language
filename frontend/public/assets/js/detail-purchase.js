(function () {
  'use strict';

  const bar = document.querySelector('[data-detail-purchase-bar]');
  const purchase = document.querySelector('.detail-buy');
  if (!bar || !purchase) return;

  const header = document.querySelector('.site-header');
  const actions = bar.querySelector('.detail-purchase-bar__actions');
  const buttons = Array.from(bar.querySelectorAll('[data-detail-purchase]'));
  const mainControls = '[data-live-region="pd-buy"]';
  const sourceButton = (action) => purchase.querySelector('[data-detail-cart="' + action + '"] button');
  const add = buttons[0];
  const buy = buttons[1];
  const chatTriggers = Array.from(document.querySelectorAll('[data-ai-chat-widget] [data-ai-chat-toggle], [data-support-chat-widget] [data-support-chat-toggle]'));
  let pending = '';
  let frame = 0;
  let widgetShift = 0;
  document.body.classList.add('detail-purchase-page');

  function syncQuantity(form) {
    const quantity = purchase.querySelector('#detailQuantity');
    if (!quantity || quantity.disabled) return;
    const value = Math.min(Number(quantity.max) || 999, Math.max(1, Math.floor(Number(quantity.value)) || 1));
    quantity.value = value;
    for (const input of form.querySelectorAll('.qty-input')) input.value = value;
  }

  function syncBar() {
    frame = 0;
    const controls = purchase.querySelector(mainControls);
    if (!controls) return;
    const stickyHeaderBottom = Math.max(0, header ? header.getBoundingClientRect().bottom : 0);
    const purchaseRect = controls.getBoundingClientRect();
    const show = purchaseRect.bottom <= stickyHeaderBottom;
    if (!show && !bar.hidden && bar.contains(document.activeElement)) {
      const focused = document.activeElement;
      const equivalent = focused.dataset.detailPurchase ? sourceButton(focused.dataset.detailPurchase) : document.querySelector('.detail-favorite--gallery');
      equivalent?.focus({ preventScroll: true });
    }
    bar.hidden = !show;
    document.body.classList.toggle('detail-purchase-visible', show);
    const barHeight = show ? bar.offsetHeight : 0;
    document.documentElement.style.setProperty('--detail-purchase-height', barHeight + 'px');

    let shift = barHeight;
    if (!show && purchaseRect.top < innerHeight && purchaseRect.bottom > stickyHeaderBottom) {
      for (const trigger of chatTriggers) {
        if (!trigger.getClientRects().length || trigger.getAttribute('aria-expanded') === 'true') continue;
        const bounds = trigger.getBoundingClientRect();
        const top = bounds.top + widgetShift;
        const bottom = bounds.bottom + widgetShift;
        if (bounds.left < purchaseRect.right && bounds.right > purchaseRect.left
            && top < purchaseRect.bottom && bottom > purchaseRect.top) {
          shift = Math.max(shift, bottom - purchaseRect.top + 10);
        }
      }
    }
    widgetShift = shift;
    document.documentElement.style.setProperty('--detail-widget-shift', shift + 'px');
  }

  function scheduleBar() {
    if (!frame) frame = requestAnimationFrame(syncBar);
  }

  function render() {
    const price = document.querySelector('[data-live-region="pd-price"]');
    if (price) {
      for (const [target, source] of [['price', '.current'], ['market', '.market'], ['discount', '[data-detail-discount]']]) {
        const output = bar.querySelector('[data-sticky-' + target + ']');
        const text = price.querySelector(source)?.textContent.trim() || '';
        output.textContent = target === 'discount' ? text.replace(/^Giảm\s+/u, '-') : text;
        output.hidden = !text;
      }
    }
    const inStock = !purchase.querySelector('#detailQuantity')?.disabled;
    actions.setAttribute('aria-busy', String(Boolean(pending)));
    for (const button of buttons) {
      button.disabled = Boolean(pending) || !inStock || !sourceButton(button.dataset.detailPurchase);
    }
    add.textContent = pending === 'add' ? 'Đang thêm…' : inStock ? 'Thêm vào giỏ hàng' : 'Hết hàng';
    buy.textContent = pending === 'buy' ? 'Đang xử lý…' : 'Mua ngay';
    scheduleBar();
  }

  purchase.addEventListener('submit', (event) => {
    if (event.target.matches('[data-detail-cart]')) syncQuantity(event.target);
  });
  bar.addEventListener('click', (event) => {
    const action = event.target.closest('[data-detail-purchase]');
    if (!action || action.disabled || pending) return;
    const button = sourceButton(action.dataset.detailPurchase);
    if (button && !button.disabled) button.form.requestSubmit(button);
  });
  document.addEventListener('skinsyntax:detail-cart-pending', (event) => {
    pending = event.detail;
    render();
  });

  const productSummary = purchase.closest('.row');
  if (productSummary) {
    new MutationObserver(render).observe(productSummary, { childList: true, subtree: true, characterData: true });
    new ResizeObserver(scheduleBar).observe(productSummary);
  }
  if (header) {
    new ResizeObserver(() => {
      const headerHeight = getComputedStyle(header).position === 'sticky' ? header.offsetHeight : 0;
      document.documentElement.style.setProperty('--detail-header-height', headerHeight + 'px');
      scheduleBar();
    }).observe(header);
  }
  new ResizeObserver(scheduleBar).observe(bar);
  window.addEventListener('scroll', scheduleBar, { passive: true });
  window.addEventListener('resize', scheduleBar);
  window.addEventListener('pageshow', render);
  render();
})();
