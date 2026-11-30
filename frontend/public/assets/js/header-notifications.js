(() => {
  const firstPanel = document.querySelector('[data-header-notices]');
  if (!firstPanel) return;

  const { summaryUrl, readKey } = firstPanel.dataset;
  const storageKey = readKey && 'skinsyntax:notice:checkin:' + readKey;
  const inbox = document.getElementById('headerNoticeInbox');
  let returnFocus;
  let read = false;
  try {
    read = Boolean(storageKey && (localStorage.getItem(storageKey) || sessionStorage.getItem(storageKey)));
  } catch {
    // Keep immediate read feedback even when browser storage is blocked.
  }

  let loading = false;
  let state = 'idle';
  let filter = 'all';

  function render() {
    const hasUnread = state === 'ready' && !read;
    for (const dot of document.querySelectorAll('[data-notice-dot]')) dot.hidden = !hasUnread;
    document.getElementById('headerNoticeToggle').setAttribute('aria-label', hasUnread ? 'Thông báo, 1 chưa đọc' : 'Thông báo');

    for (const panel of document.querySelectorAll('[data-header-notices]')) {
      const unreadOnly = inbox.contains(panel) && filter === 'unread';
      const showItem = state === 'ready' && (!unreadOnly || hasUnread);
      const messages = {
        loading: 'Đang tải thông báo…',
        login: 'Vui lòng đăng nhập lại để xem thông báo.',
        error: 'Không tải được thông báo.',
        empty: unreadOnly ? 'Bạn không có thông báo chưa đọc.' : 'Bạn chưa có thông báo.',
        ready: showItem ? (hasUnread ? 'Có 1 thông báo chưa đọc.' : 'Đã đọc tất cả thông báo.') : 'Bạn không có thông báo chưa đọc.'
      };
      const status = panel.querySelector('[data-notice-status]');
      status.classList.toggle('visually-hidden', showItem);
      status.textContent = messages[state] ?? '';
      panel.querySelector('[data-notice-retry]').hidden = state !== 'error';
      panel.querySelector('[data-notice-item]').hidden = !showItem;
      panel.querySelector('[data-notice-unread]').hidden = !hasUnread;
      panel.querySelector('[data-notice-mark-all]').setAttribute('aria-disabled', String(!hasUnread));
    }
  }

  async function loadNotices() {
    if (loading) return;
    loading = true;
    state = 'loading';
    render();
    try {
      const response = await fetch(summaryUrl, { cache: 'no-store', signal: AbortSignal.timeout(8000) });
      if (response.status === 401) {
        state = 'login';
        return;
      }
      if (!response.ok) throw new Error('Could not load rewards');
      const result = await response.json();
      if (result.ok !== true || typeof result.checkin?.can_checkin !== 'boolean') {
        throw new Error('Invalid rewards response');
      }
      state = result.checkin.can_checkin ? 'ready' : 'empty';
    } catch {
      state = 'error';
    } finally {
      loading = false;
      render();
    }
  }

  function markRead() {
    if (state !== 'ready' || read) return;
    read = true;
    render();
    if (!storageKey) return;
    try {
      localStorage.setItem(storageKey, '1');
    } catch {
      try {
        sessionStorage.setItem(storageKey, '1');
      } catch {
        // The current page has already been updated.
      }
    }
  }

  function setFilter(value) {
    filter = value;
    for (const button of inbox.querySelectorAll('[data-notice-filter]')) {
      button.setAttribute('aria-pressed', String(button.dataset.noticeFilter === filter));
    }
    render();
  }

  function handleClick(event) {
    const target = event.target;
    const viewAll = target.closest('[data-notice-view-all]');
    if (viewAll) {
      const triggerId = viewAll.closest('.header-notice-mobile') ? 'headerAccountDropdown' : 'headerNoticeToggle';
      returnFocus = document.getElementById(triggerId);
      window.bootstrap.Dropdown.getInstance(returnFocus)?.hide();
      setFilter('all');
      window.bootstrap.Offcanvas.getOrCreateInstance(inbox).show();
    }
    const filterButton = target.closest('[data-notice-filter]');
    if (filterButton) setFilter(filterButton.dataset.noticeFilter);
    if (target.closest('[data-notice-retry]')) loadNotices();
    if (target.closest('[data-notice-mark-all], [data-notice-item]')) markRead();
  }

  inbox.addEventListener('show.bs.offcanvas', loadNotices);
  inbox.addEventListener('hidden.bs.offcanvas', () => {
    const trigger = returnFocus?.isConnected ? returnFocus
      : document.getElementById('headerAccountDropdown');
    trigger?.focus();
  });

  window.addEventListener('storage', (event) => {
    if (!storageKey || event.key !== storageKey || event.newValue !== '1') return;
    read = true;
    render();
  });

  document.addEventListener('shown.bs.dropdown', (event) => {
    if (event.target.id === 'headerNoticeToggle') loadNotices();
  });
  document.addEventListener('toggle', (event) => {
    if (event.target.matches?.('.header-notice-mobile[open]')) loadNotices();
  }, true);
  document.addEventListener('hidden.bs.dropdown', (event) => {
    if (event.target.id !== 'headerAccountDropdown') return;
    const mobile = document.querySelector('.header-notice-mobile');
    if (mobile) mobile.open = false;
  });

  // The account live region can be replaced after the page has loaded.
  document.querySelector('.header-account-dropdown').addEventListener('click', (event) => {
    if (event.target.closest('.header-notice-mobile summary, .header-notice-mobile button')) {
      event.stopPropagation();
      handleClick(event);
    }
  });
  document.addEventListener('click', handleClick);
})();
