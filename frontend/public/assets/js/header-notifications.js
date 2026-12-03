(() => {
  const panels = [...document.querySelectorAll('[data-header-notices]')];
  const firstPanel = panels[0];
  const inbox = document.getElementById('headerNoticeInbox');
  const toggle = document.getElementById('headerNoticeToggle');
  if (!firstPanel || !inbox || !toggle) return;

  const { listUrl, readUrl } = firstPanel.dataset;
  const iconByType = {
    order: 'fa-solid fa-box',
    review: 'fa-regular fa-star',
    promotion: 'fa-solid fa-tags',
    reward: 'fa-solid fa-gift'
  };
  let items = [];
  let csrf = '';
  let state = 'idle';
  let filter = 'all';
  let loading = false;
  let returnFocus;
  let pollTimer;

  function relativeTime(timestamp) {
    const seconds = Math.max(0, Math.floor(Date.now() / 1000 - Number(timestamp || 0)));
    if (seconds < 60) return 'Vừa xong';
    if (seconds < 3600) return `${Math.floor(seconds / 60)} phút trước`;
    if (seconds < 86400) return `${Math.floor(seconds / 3600)} giờ trước`;
    const days = Math.floor(seconds / 86400);
    return days === 1 ? 'Hôm qua' : `${days} ngày trước`;
  }

  function visibleItems(panel) {
    const source = filter === 'unread' && inbox.contains(panel)
      ? items.filter((item) => !item.read)
      : items;
    return panel.dataset.noticeView === 'compact' ? source.slice(0, 4) : source;
  }

  function renderItem(panel, item) {
    const template = panel.querySelector('[data-notice-template]');
    const node = template.content.firstElementChild.cloneNode(true);
    node.href = item.href;
    node.dataset.noticeId = item.id;
    node.classList.toggle('is-unread', !item.read);
    node.querySelector('[data-notice-title]').textContent = item.title;
    node.querySelector('[data-notice-message]').textContent = item.message;
    const time = node.querySelector('[data-notice-time]');
    time.dateTime = item.created_at;
    time.textContent = relativeTime(item.timestamp);
    node.querySelector('[data-notice-unread]').hidden = Boolean(item.read);
    node.querySelector('[data-notice-icon] i').className = iconByType[item.type] || 'far fa-bell';
    return node;
  }

  function render() {
    const unreadCount = items.filter((item) => !item.read).length;
    for (const dot of document.querySelectorAll('[data-notice-dot]')) dot.hidden = unreadCount === 0;
    toggle.setAttribute('aria-label', unreadCount ? `Thông báo, ${unreadCount} chưa đọc` : 'Thông báo');

    for (const panel of panels) {
      const list = panel.querySelector('[data-notice-list]');
      const visible = visibleItems(panel);
      list.replaceChildren(...visible.map((item) => renderItem(panel, item)));
      const emptyText = filter === 'unread' && inbox.contains(panel)
        ? 'Bạn không có thông báo chưa đọc.'
        : 'Bạn chưa có thông báo trong 30 ngày gần đây.';
      const messages = {
        loading: 'Đang tải thông báo…',
        login: 'Vui lòng đăng nhập lại để xem thông báo.',
        error: 'Không tải được thông báo. Vui lòng thử lại.',
        ready: visible.length ? '' : emptyText,
        idle: ''
      };
      panel.querySelector('[data-notice-status]').textContent = messages[state] ?? '';
      panel.querySelector('[data-notice-retry]').hidden = state !== 'error';
      panel.querySelector('[data-notice-mark-all]').setAttribute('aria-disabled', String(unreadCount === 0 || state !== 'ready'));
    }
  }

  async function loadNotices({ silent = false } = {}) {
    if (loading || !listUrl) return;
    loading = true;
    if (!silent) state = 'loading';
    render();
    try {
      const response = await fetch(listUrl, {
        cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(8000)
      });
      if (response.status === 401) {
        state = 'login';
        return;
      }
      if (!response.ok) throw new Error('Could not load notifications');
      const result = await response.json();
      if (result.ok !== true || !Array.isArray(result.items)) throw new Error('Invalid notifications response');
      items = result.items;
      csrf = typeof result.csrf === 'string' ? result.csrf : csrf;
      state = 'ready';
    } catch {
      if (!silent || state !== 'ready') state = 'error';
    } finally {
      loading = false;
      render();
    }
  }

  async function markRead(ids) {
    const uniqueIds = [...new Set(ids)].filter(Boolean);
    if (!uniqueIds.length || !readUrl || !csrf) return;
    const original = items.map((item) => ({ ...item }));
    items = items.map((item) => uniqueIds.includes(item.id) ? { ...item, read: true } : item);
    render();
    try {
      const response = await fetch(readUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ ids: uniqueIds }), keepalive: true, signal: AbortSignal.timeout(8000)
      });
      const result = await response.json();
      if (!response.ok || result.ok !== true) throw new Error('Could not mark notifications read');
      csrf = typeof result.csrf === 'string' ? result.csrf : csrf;
    } catch {
      items = original;
      state = 'error';
      render();
    }
  }

  function setFilter(value) {
    filter = value === 'unread' ? 'unread' : 'all';
    for (const button of inbox.querySelectorAll('[data-notice-filter]')) {
      button.setAttribute('aria-pressed', String(button.dataset.noticeFilter === filter));
    }
    render();
  }

  function startPolling() {
    clearInterval(pollTimer);
    pollTimer = window.setInterval(() => {
      if (!document.hidden) loadNotices({ silent: true });
    }, 60000);
  }

  function handleClick(event) {
    const target = event.target;
    const viewAll = target.closest('[data-notice-view-all]');
    if (viewAll) {
      returnFocus = document.getElementById(viewAll.closest('.header-notice-mobile') ? 'headerAccountDropdown' : 'headerNoticeToggle');
      window.bootstrap.Dropdown.getInstance(returnFocus)?.hide();
      setFilter('all');
      window.bootstrap.Offcanvas.getOrCreateInstance(inbox).show();
    }
    const filterButton = target.closest('[data-notice-filter]');
    if (filterButton) setFilter(filterButton.dataset.noticeFilter);
    if (target.closest('[data-notice-retry]')) loadNotices();
    const notice = target.closest('[data-notice-item]');
    if (notice) markRead([notice.dataset.noticeId]);
    const markAll = target.closest('[data-notice-mark-all]');
    if (markAll && markAll.getAttribute('aria-disabled') !== 'true') {
      markRead(items.filter((item) => !item.read).map((item) => item.id));
    }
  }

  inbox.addEventListener('show.bs.offcanvas', () => loadNotices());
  inbox.addEventListener('hidden.bs.offcanvas', () => {
    const trigger = returnFocus?.isConnected ? returnFocus : document.getElementById('headerAccountDropdown');
    trigger?.focus();
  });
  document.addEventListener('shown.bs.dropdown', (event) => {
    if (event.target.id === 'headerNoticeToggle') loadNotices();
  });
  document.addEventListener('toggle', (event) => {
    if (event.target.matches?.('.header-notice-mobile[open]')) loadNotices();
  }, true);
  document.addEventListener('hidden.bs.dropdown', (event) => {
    if (event.target.id === 'headerAccountDropdown') document.querySelector('.header-notice-mobile')?.removeAttribute('open');
  });
  document.querySelector('.header-account-dropdown')?.addEventListener('click', (event) => {
    if (event.target.closest('.header-notice-mobile summary, .header-notice-mobile button, .header-notice-mobile a')) {
      event.stopPropagation();
      handleClick(event);
    }
  });
  document.addEventListener('click', handleClick);
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) loadNotices({ silent: true });
  });

  loadNotices({ silent: true });
  startPolling();
})();
