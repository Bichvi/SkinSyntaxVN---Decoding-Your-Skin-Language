/*
 * Khối "Deal livestream" trong chi tiết chiến dịch KOC ảo (trang admin_ai_idol).
 * Các hàm thuần nằm trong _test để test bằng Node; phần DOM chỉ chạy trong trình duyệt.
 */
(function (root, factory) {
  const api = factory(root);
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.AdminMascotDeals = api;
}(typeof self !== 'undefined' ? self : this, function (global) {
  'use strict';

  const DEALS_URL = (id) => `index.php?r=admin_ai_idol_live_deals&campaign_id=${encodeURIComponent(id)}`;
  const SAVE_URL = 'index.php?r=admin_ai_idol_save_live_deal';
  const POLL_MS = 5000;
  const DEFAULT_LIMIT = 2;

  const WARNING_TEXT = 'Syna có thể đọc giá khác với giá live, khách sẽ thấy hai giá';
  const NO_PRICE_TEXT = 'Video không nhắc giá';
  const NO_PROGRAM_TEXT = 'Chiến dịch này không có dòng thời gian, deal mở suốt phiên';

  // ------------------------------------------------------------------ pure helpers

  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => (
    { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function formatVnd(value) {
    const n = Math.round(Number(value) || 0);
    return `${String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.')} đ`;
  }

  function positiveInt(value) {
    const n = Number(value);
    return Number.isFinite(n) && n > 0 ? Math.round(n) : null;
  }

  /** Giá thấp nhất trong các giá Syna có thể nhắc; null khi không có giá hợp lệ. */
  function lowestSpoken(spoken) {
    if (!spoken || typeof spoken !== 'object') return null;
    const prices = Object.values(spoken).map(positiveInt).filter((n) => n !== null);
    return prices.length ? Math.min(...prices) : null;
  }

  /** level: 'none' (video không nhắc giá), 'info' (khớp hoặc chưa nhập giá live), 'warn' (khác giá live). */
  function spokenNote(giaLive, spoken) {
    const lowest = lowestSpoken(spoken);
    if (lowest === null) return { level: 'none', info: NO_PRICE_TEXT, warning: '' };
    const parts = [];
    if (positiveInt(spoken.regular) !== null) parts.push(`giá thường ${formatVnd(spoken.regular)}`);
    if (positiveInt(spoken.flash) !== null) parts.push(`giá flash ${formatVnd(spoken.flash)}`);
    const info = `Giá Syna có thể nhắc trong video: ${parts.join(', ')}`;
    const live = positiveInt(giaLive);
    if (live !== null && live !== lowest) return { level: 'warn', info, warning: WARNING_TEXT };
    return { level: 'info', info, warning: '' };
  }

  function programNote(hasProgram) {
    return hasProgram ? '' : NO_PROGRAM_TEXT;
  }

  function shouldPoll(status) {
    return String(status || '').toUpperCase() === 'LIVE';
  }

  /** Dữ liệu một dòng sản phẩm để vẽ; deal chưa có thì để trống ô, giới hạn mặc định 2, bật sẵn. */
  function rowModel(product) {
    const deal = product && product.deal;
    return {
      product_id: String(product.product_id),
      ten: String(product.ten || product.product_id),
      gia_ban: Number(product.gia_ban) || 0,
      ton_kho: product.ton_kho === null || product.ton_kho === undefined ? null : Number(product.ton_kho),
      spoken_prices: product.spoken_prices && typeof product.spoken_prices === 'object' ? product.spoken_prices : {},
      gia_live: deal ? deal.gia_live : '',
      so_suat: deal ? deal.so_suat : '',
      gioi_han_moi_khach: deal ? deal.gioi_han_moi_khach : DEFAULT_LIMIT,
      so_phut_mo: deal ? deal.so_phut_mo : '',
      active: deal ? Boolean(deal.active) : true,
      sold: Number(product.sold) || 0,
      held: Number(product.held) || 0,
    };
  }

  /** Chuỗi trong ô nhập -> payload POST. Ô bắt buộc để trống hoặc sai thì null để server báo lỗi tiếng Việt. */
  function readForm(raw) {
    const num = (v) => {
      const text = String(v ?? '').trim();
      if (text === '') return null;
      const n = Number(text);
      return Number.isFinite(n) ? Math.round(n) : null;
    };
    const limit = num(raw.gioi_han_moi_khach);
    return {
      gia_live: num(raw.gia_live),
      so_suat: num(raw.so_suat),
      gioi_han_moi_khach: limit === null ? DEFAULT_LIMIT : limit,
      so_phut_mo: num(raw.so_phut_mo),
      active: Boolean(raw.active),
    };
  }

  function rowHtml(model) {
    const id = esc(model.product_id);
    const note = spokenNote(model.gia_live, model.spoken_prices);
    const stock = model.ton_kho === null ? 'không rõ' : String(model.ton_kho);
    const field = (name, label, value, attrs = '') => `
      <label class="mascot-deal-field"><span>${label}</span>
        <input type="number" inputmode="numeric" min="0" data-field="${name}" value="${esc(value)}" ${attrs}></label>`;
    return `
    <div class="mascot-deal-row" data-product="${id}">
      <div class="mascot-deal-head">
        <strong>${esc(model.ten)}</strong>
        <span class="mascot-deal-meta">Giá bán ${esc(formatVnd(model.gia_ban))} · Tồn kho ${esc(stock)}</span>
      </div>
      <div class="mascot-deal-fields">
        ${field('gia_live', 'Giá live (đ)', model.gia_live)}
        ${field('so_suat', 'Số suất', model.so_suat)}
        ${field('gioi_han_moi_khach', 'Tối đa mỗi khách', model.gioi_han_moi_khach)}
        ${field('so_phut_mo', 'Số phút mở (1-240)', model.so_phut_mo)}
        <label class="mascot-deal-field mascot-deal-toggle"><span>Bật deal</span>
          <input type="checkbox" data-field="active" ${model.active ? 'checked' : ''}></label>
      </div>
      <p class="mascot-deal-spoken mascot-deal-spoken--${note.level}">${esc(note.info)}</p>
      ${note.warning ? `<p class="mascot-deal-warning" role="status" style="background:#fff3cd;color:#664d03;border:1px solid #ffe69c;border-radius:6px;padding:6px 10px;margin:6px 0">${esc(note.warning)}</p>` : ''}
      <div class="mascot-deal-foot">
        <span class="mascot-deal-counts">Đã bán <strong data-sold>${model.sold}</strong> · Đang giữ <strong data-held>${model.held}</strong></span>
        <button type="button" class="btn btn-sm btn-primary" data-save>Lưu deal</button>
        <span class="mascot-deal-msg" data-msg role="status"></span>
      </div>
    </div>`;
  }

  function panelHtml(data) {
    const campaign = data.campaign || {};
    const note = programNote(campaign.has_program);
    const rows = (data.products || []).map((p) => rowHtml(rowModel(p))).join('');
    return `
    <section class="mascot-deals" aria-label="Deal livestream">
      <h4>Deal livestream</h4>
      ${note ? `<p class="mascot-deal-programnote">${esc(note)}</p>` : ''}
      ${rows || '<p class="empty compact">Chiến dịch chưa có sản phẩm.</p>'}
    </section>`;
  }

  const _test = {
    lowestSpoken, spokenNote, programNote, formatVnd, rowModel, readForm, shouldPoll, rowHtml, panelHtml,
  };

  // ------------------------------------------------------------------ browser only

  let current = null; // { host, campaignId, status, timer, api, destroyed }

  function readRow(rowEl) {
    const get = (name) => rowEl.querySelector(`[data-field="${name}"]`);
    return readForm({
      gia_live: get('gia_live').value,
      so_suat: get('so_suat').value,
      gioi_han_moi_khach: get('gioi_han_moi_khach').value,
      so_phut_mo: get('so_phut_mo').value,
      active: get('active').checked,
    });
  }

  function setMessage(rowEl, text, ok) {
    const el = rowEl.querySelector('[data-msg]');
    if (!el) return;
    el.textContent = text;
    el.style.color = ok ? '#146c43' : '#b02a37';
  }

  async function save(inst, rowEl) {
    const button = rowEl.querySelector('[data-save]');
    button.disabled = true;
    setMessage(rowEl, 'Đang lưu…', true);
    try {
      const payload = { ...readRow(rowEl), campaign_id: inst.campaignId, product_id: rowEl.dataset.product };
      const body = await inst.api(SAVE_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ...payload, csrf: typeof global.AI_IDOL_CSRF === 'string' ? global.AI_IDOL_CSRF : '' }),
      });
      const warnings = (body.warnings || []).join(' ');
      setMessage(rowEl, warnings ? `Đã lưu. ${warnings}` : 'Đã lưu.', true);
      await load(inst, { full: true });
    } catch (error) {
      const errors = error && error.data && Array.isArray(error.data.errors) && error.data.errors.length
        ? error.data.errors.join(' ') : (error && error.message) || 'Không lưu được deal.';
      setMessage(rowEl, errors, false);
    } finally {
      button.disabled = false;
    }
  }

  /** Làm mới đã bán, đang giữ và ghi chú giá mà không động vào ô đang gõ. */
  function refreshCounts(inst, data) {
    (data.products || []).forEach((p) => {
      const rowEl = inst.host.querySelector(`.mascot-deal-row[data-product="${CSS.escape(String(p.product_id))}"]`);
      if (!rowEl) return;
      const sold = rowEl.querySelector('[data-sold]');
      const held = rowEl.querySelector('[data-held]');
      if (sold) sold.textContent = String(Number(p.sold) || 0);
      if (held) held.textContent = String(Number(p.held) || 0);
    });
  }

  // full=true vẽ lại cả khối (lần đầu, sau khi lưu); mặc định chỉ cập nhật số đã bán, đang giữ để không làm mất ô đang gõ.
  async function load(inst, { full = false } = {}) {
    try {
      const data = await inst.api(DEALS_URL(inst.campaignId));
      if (inst.destroyed) return;
      if (data.campaign && data.campaign.status) inst.status = data.campaign.status;
      if (full || !inst.rendered) {
        inst.host.innerHTML = panelHtml(data);
        inst.rendered = true;
      } else {
        refreshCounts(inst, data);
      }
    } catch (error) {
      if (inst.destroyed || inst.rendered) return;
      inst.host.innerHTML = `<p class="empty compact" role="alert">${esc(error.message || 'Không tải được deal livestream.')}</p>`;
    }
  }

  function schedule(inst) {
    clearInterval(inst.timer);
    inst.timer = 0;
    if (inst.destroyed || !shouldPoll(inst.status)) return;
    inst.timer = setInterval(async () => {
      await load(inst);
      if (!shouldPoll(inst.status)) schedule(inst);
    }, POLL_MS);
  }

  function unmount() {
    if (!current) return;
    current.destroyed = true;
    clearInterval(current.timer);
    current = null;
  }

  /** Gắn khối vào host. Cùng host và chiến dịch thì chỉ cập nhật trạng thái (không tải lại). */
  function mount(host, { campaignId, status, api }) {
    if (!host || !campaignId || typeof api !== 'function') return null;
    if (current && current.host === host && current.campaignId === campaignId) {
      current.status = status;
      schedule(current);
      return current;
    }
    unmount();
    const inst = { host, campaignId: String(campaignId), status: status || '', api, timer: 0, destroyed: false, rendered: false };
    current = inst;
    host.addEventListener('click', (event) => {
      const button = event.target.closest && event.target.closest('[data-save]');
      if (!button) return;
      const rowEl = button.closest('.mascot-deal-row');
      if (rowEl) save(inst, rowEl);
    });
    host.innerHTML = '<p class="empty compact" role="status">Đang tải deal livestream…</p>';
    load(inst, { full: true }).then(() => schedule(inst));
    return inst;
  }

  return { _test, mount, unmount };
}));
