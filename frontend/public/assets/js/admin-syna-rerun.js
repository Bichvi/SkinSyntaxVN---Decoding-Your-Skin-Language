/*
 * Khối "Phát lại livestream" trong trang admin AI Idol: chọn một phiên Syna đã kết thúc để phát lại
 * trên trang Live, xem thời gian còn lại và kết thúc sớm.
 * Các hàm thuần nằm trong _test để test bằng Node; phần DOM chỉ chạy trong trình duyệt.
 */
(function (root, factory) {
  const api = factory(root);
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.AdminSynaRerun = api;
}(typeof self !== 'undefined' ? self : this, function (global) {
  'use strict';

  const LIST_URL = 'index.php?r=admin_ai_idol_reruns';
  const START_URL = 'index.php?r=admin_ai_idol_rerun_start';
  const STOP_URL = 'index.php?r=admin_ai_idol_rerun_stop';
  const LIVE_LINK = 'index.php?r=live&view=syna';
  const REFRESH_MS = 15000;
  const TICK_MS = 1000;

  // ------------------------------------------------------------------ pure helpers

  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => (
    { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const pad2 = (n) => String(n).padStart(2, '0');

  /** Giây -> "mm:ss"; từ 3600 giây trở lên "h:mm:ss"; âm hoặc không hợp lệ thì "00:00". */
  function formatRemaining(seconds) {
    const total = Math.max(0, Math.floor(Number(seconds) || 0));
    const h = Math.floor(total / 3600);
    const m = Math.floor((total % 3600) / 60);
    const s = total % 60;
    return h > 0 ? `${h}:${pad2(m)}:${pad2(s)}` : `${pad2(m)}:${pad2(s)}`;
  }

  /** Số giây còn lại theo đồng hồ server: serverNow lúc tải, clientAt/clientNow là Date.now()/1000 lúc tải và lúc này. */
  function remainingFor(endsAtTs, serverNow, clientAt, clientNow) {
    const elapsed = Math.max(0, Number(clientNow) - Number(clientAt));
    return Math.max(0, Number(endsAtTs) - (Number(serverNow) + elapsed));
  }

  /** mode: 'active' (có phiên đang phát), 'idle' (có phiên để phát lại), 'empty' (không có phiên nào). */
  function panelModel(data) {
    const d = data && typeof data === 'object' ? data : {};
    const campaigns = Array.isArray(d.campaigns) ? d.campaigns : [];
    if (d.active) return { mode: 'active', active: d.active, campaigns, now: Number(d.now) || 0 };
    if (campaigns.length === 0) return { mode: 'empty', active: null, campaigns, now: Number(d.now) || 0 };
    return { mode: 'idle', active: null, campaigns, now: Number(d.now) || 0 };
  }

  function formatDate(ts) {
    const n = Number(ts);
    if (!Number.isFinite(n) || n <= 0) return '';
    const d = new Date(n * 1000);
    return `${pad2(d.getDate())}/${pad2(d.getMonth() + 1)}/${d.getFullYear()} ${pad2(d.getHours())}:${pad2(d.getMinutes())}`;
  }

  function listHtml(campaigns) {
    return `<ul class="rerun-list" style="list-style:none;margin:0;padding:0">${campaigns.map((c) => {
      const when = formatDate(c.completed_at_ts);
      return `
      <li class="rerun-row" style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 0;border-top:1px solid var(--line)">
        <span><strong>${esc(c.name || c.id)}</strong>${when ? `<br><small>Kết thúc ${esc(when)}</small>` : ''}</span>
        <button type="button" class="idol-btn secondary" data-rerun-start="${esc(c.id)}" data-rerun-name="${esc(c.name || c.id)}">Phát lại livestream</button>
      </li>`;
    }).join('')}</ul>`;
  }

  function activeHtml(active, remaining) {
    return `
    <div class="rerun-active" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
      <span><strong>${esc(active.name || active.campaign_id)}</strong><br>
        <span data-rerun-remaining>Đang phát lại · còn ${esc(formatRemaining(remaining))}</span></span>
      <span style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="idol-btn secondary" href="${LIVE_LINK}" target="_blank" rel="noopener">Mở trang Live</a>
        <button type="button" class="idol-btn danger" data-rerun-stop="${esc(active.rerun_id)}">Kết thúc</button>
      </span>
    </div>`;
  }

  function bodyHtml(model, remaining) {
    if (model.mode === 'active') return activeHtml(model.active, remaining);
    if (model.mode === 'idle') return listHtml(model.campaigns);
    return '<p class="empty compact">Chưa có phiên Syna nào đã kết thúc để phát lại.</p>';
  }

  /** Phản hồi tải danh sách đã cũ nếu một thao tác bắt đầu/kết thúc đã tăng bộ đếm sau khi nó được gửi. */
  function isStale(capturedSeq, currentSeq) {
    return Number(capturedSeq) !== Number(currentSeq);
  }

  const _test = { isStale, esc, formatRemaining, remainingFor, panelModel, listHtml, activeHtml, bodyHtml };

  // ------------------------------------------------------------------ browser only

  let current = null; // { host, body, msg, model, loadedAt, timer, tick, busy, destroyed }

  const csrf = () => (typeof global.AI_IDOL_CSRF === 'string' ? global.AI_IDOL_CSRF : '');
  const nowSec = () => Date.now() / 1000;

  async function request(url, options) {
    const response = await global.fetch(url, { credentials: 'same-origin', ...options });
    let data = null;
    try { data = await response.json(); } catch (e) { data = null; }
    if (!response.ok || !data || data.ok === false) {
      const err = new Error((data && data.message) || 'Không thực hiện được. Vui lòng thử lại.');
      err.status = response.status;
      throw err;
    }
    return data;
  }

  const postJson = (url, payload) => request(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ...payload, csrf: csrf() }),
  });

  function setMessage(inst, text, ok) {
    inst.msg.textContent = text || '';
    inst.msg.hidden = !text;
    inst.msg.classList.toggle('success', Boolean(ok));
  }

  function render(inst) {
    const m = inst.model;
    const remaining = m.mode === 'active' ? remainingFor(m.active.ends_at_ts, m.now, inst.loadedAt, nowSec()) : 0;
    inst.body.innerHTML = bodyHtml(m, remaining);
  }

  function updateTick(inst) {
    const m = inst.model;
    if (!m || m.mode !== 'active') return;
    const remaining = remainingFor(m.active.ends_at_ts, m.now, inst.loadedAt, nowSec());
    const el = inst.body.querySelector('[data-rerun-remaining]');
    if (el) el.textContent = `Đang phát lại · còn ${formatRemaining(remaining)}`;
    if (remaining <= 0 && !inst.busy) load(inst); // hết giờ: tải lại danh sách
  }

  async function load(inst, { keepMessage = false } = {}) {
    if (inst.loading) {
      // Đang có một lần tải (có thể trả về trạng thái trước thao tác): tải lại đúng một lần khi nó xong.
      inst.reloadPending = true;
      inst.reloadKeepMessage = inst.reloadKeepMessage !== false && keepMessage;
      return;
    }
    inst.loading = true;
    const seq = inst.seq;
    try {
      const data = await request(LIST_URL);
      if (inst.destroyed || isStale(seq, inst.seq)) return;
      inst.model = panelModel(data);
      inst.loadedAt = nowSec();
      if (!keepMessage) setMessage(inst, '');
      render(inst);
    } catch (error) {
      if (inst.destroyed || isStale(seq, inst.seq)) return;
      if (!inst.model) inst.body.innerHTML = '';
      setMessage(inst, error.message, false);
    } finally {
      inst.loading = false;
      if (inst.reloadPending && !inst.destroyed) {
        const keep = inst.reloadKeepMessage !== false;
        inst.reloadPending = false;
        inst.reloadKeepMessage = true;
        load(inst, { keepMessage: keep });
      }
    }
  }

  async function start(inst, button) {
    const name = button.dataset.rerunName || '';
    if (!global.confirm(`Phát lại "${name}" trên trang Live ngay bây giờ?`)) return;
    inst.busy = true;
    inst.seq += 1;
    inst.body.querySelectorAll('[data-rerun-start]').forEach((b) => { b.disabled = true; });
    setMessage(inst, 'Đang bắt đầu…', true);
    try {
      await postJson(START_URL, { campaign_id: button.dataset.rerunStart });
      inst.busy = false;
      inst.seq += 1;
      setMessage(inst, 'Đã bắt đầu phát lại.', true);
      await load(inst, { keepMessage: true });
    } catch (error) {
      inst.busy = false;
      setMessage(inst, error.message, false);
      inst.body.querySelectorAll('[data-rerun-start]').forEach((b) => { b.disabled = false; });
      load(inst, { keepMessage: true });
    }
  }

  async function stop(inst, button) {
    if (!global.confirm('Kết thúc phiên phát lại này?')) return;
    inst.busy = true;
    inst.seq += 1;
    button.disabled = true;
    setMessage(inst, 'Đang kết thúc…', true);
    try {
      await postJson(STOP_URL, { rerun_id: button.dataset.rerunStop });
      inst.busy = false;
      inst.seq += 1;
      setMessage(inst, 'Đã kết thúc phiên phát lại.', true);
      await load(inst, { keepMessage: true });
    } catch (error) {
      inst.busy = false;
      button.disabled = false;
      setMessage(inst, error.message, false);
    }
  }

  function unmount() {
    if (!current) return;
    current.destroyed = true;
    clearInterval(current.timer);
    clearInterval(current.tick);
    current = null;
  }

  function mount(host) {
    if (!host || typeof global.fetch !== 'function') return null;
    unmount();
    host.innerHTML = `
      <div class="panel-heading"><div><span class="studio-eyebrow">KÊNH NỘI BỘ</span><h2>Phát lại livestream</h2></div></div>
      <div class="rerun-body" style="padding:0 26px 22px"><p class="empty compact" role="status">Đang tải…</p></div>
      <div class="studio-message" data-rerun-msg role="status" hidden style="margin:0 26px 22px"></div>`;
    const inst = {
      host, body: host.querySelector('.rerun-body'), msg: host.querySelector('[data-rerun-msg]'),
      model: null, loadedAt: nowSec(), timer: 0, tick: 0, busy: false, loading: false, destroyed: false,
      seq: 0, reloadPending: false, reloadKeepMessage: true,
    };
    current = inst;
    host.addEventListener('click', (event) => {
      const target = event.target.closest ? event.target : null;
      if (!target) return;
      const startBtn = target.closest('[data-rerun-start]');
      if (startBtn && !startBtn.disabled && !inst.busy) { start(inst, startBtn); return; }
      const stopBtn = target.closest('[data-rerun-stop]');
      if (stopBtn && !stopBtn.disabled && !inst.busy) stop(inst, stopBtn);
    });
    load(inst);
    inst.timer = setInterval(() => { if (!inst.busy) load(inst, { keepMessage: true }); }, REFRESH_MS);
    inst.tick = setInterval(() => updateTick(inst), TICK_MS);
    return inst;
  }

  if (typeof document !== 'undefined') {
    const init = () => mount(document.getElementById('synaRerunPanel'));
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
  }

  return { _test, mount, unmount };
}));
