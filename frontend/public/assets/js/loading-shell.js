/* The HTML and CSS shell is already visible before this script runs. */
(() => {
  const root = document.querySelector('[data-ss-loader]');
  const retry = root?.querySelector('[data-ss-retry]');
  if (!retry) return;
  let watchdog;
  let pending = false;

  function showError(kind) {
    clearTimeout(watchdog);
    pending = false;
    if (window.SkinSyntaxLoading) window.SkinSyntaxLoading.shellError(kind);
    else {
      document.body.dataset.storefrontPreview = kind;
      root.dataset.ssState = kind;
      root.querySelector('[data-ss-loading-title]').textContent = 'Chưa thể tải nội dung lúc này';
      root.querySelector('[data-ss-loading-subtitle]').textContent = 'Vui lòng kiểm tra kết nối rồi thử lại.';
      retry.hidden = false;
    }
  }

  const reconcile = () => {
    if (pending) return;
    if (!navigator.onLine) {
      showError('offline');
      return;
    }
    pending = true;
    const next = new URL(retry.href);
    next.hash = location.hash;
    // The worker normally answers at 20s. A blocked worker or stalled native
    // navigation also needs a deadline while the original document is visible.
    watchdog = setTimeout(() => {
      window.stop();
      showError('timeout');
    }, navigator.serviceWorker?.controller ? 25000 : 20000);
    if (next.href === location.href) location.reload();
    else location.replace(next.href);
  };
  window.addEventListener('pagehide', () => clearTimeout(watchdog));
  // Network readiness can lag the online event, especially after reconnecting
  // a controlled tab. Coalesce events and give the network stack a moment.
  let reconnectTimer;
  function resumeOfflinePage() {
    clearTimeout(reconnectTimer);
    if (document.body.dataset.storefrontPreview === 'offline' && navigator.onLine) {
      reconnectTimer = setTimeout(reconcile, 300);
    }
  }
  window.addEventListener('online', resumeOfflinePage);
  window.addEventListener('pageshow', resumeOfflinePage);
  resumeOfflinePage();
  window.addEventListener('offline', () => {
    clearTimeout(reconnectTimer);
    if (pending) window.stop();
    showError('offline');
  });
  if (document.body.dataset.storefrontPreview === 'loading') {
    reconcile();
  }
})();
