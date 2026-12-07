/*
 * AI Idol live (trang /live): phát lại video master như một buổi live lặp vòng.
 * livePosition là hàm thuần (không DOM/đồng hồ) để test bằng Node.
 */
(function (root, factory) {
  const api = factory();
  if (typeof module === 'object' && module.exports) module.exports = api;
  else {
    root.AiIdolLive = api;
    if (typeof document !== 'undefined') {
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', api.init);
      else api.init();
    }
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  function livePosition(nowSec, startedSec, durationSec) {
    const dur = Number(durationSec);
    if (!(dur > 0) || !isFinite(dur)) return 0;
    const elapsed = Number(nowSec) - Number(startedSec);
    if (!isFinite(elapsed) || elapsed <= 0) return 0;
    const pos = elapsed % dur;
    return pos < 0 ? 0 : pos;
  }

  function fullscreenLabel(isFullscreen) {
    return isFullscreen ? 'Thu nhỏ' : 'Phóng to';
  }

  // ---- Deal giá live của KOC ảo (hàm thuần, test bằng Node) ----
  function pinnedDeal(state) {
    if (!state || !state.current_product || !Array.isArray(state.deals)) return null;
    return state.deals.find((d) => String(d.product_id) === String(state.current_product)) || null;
  }

  function soldLabel(deal) {
    return 'Đã bán ' + (Number(deal.sold) || 0) + '/' + (Number(deal.so_suat) || 0);
  }

  function remainingLabel(deal) {
    const n = Math.max(0, Number(deal.remaining) || 0);
    return n > 0 ? 'còn ' + n + ' suất' : 'Hết suất';
  }

  function formatCountdown(seconds) {
    let s = Math.ceil(Number(seconds));
    if (!isFinite(s) || s < 0) s = 0;
    return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
  }

  function maxQty(deal, myHeldQty) {
    const limit = Number(deal && deal.gioi_han_moi_khach) || 0;
    const remaining = Number(deal && deal.remaining) || 0;
    return Math.max(0, Math.min(limit - (Number(myHeldQty) || 0), remaining));
  }

  function dealMode(deal) {
    if (deal && deal.sold_out) return 'soldout';
    if (!deal || !deal.open) return 'normal';
    return (Number(deal.remaining) || 0) > 0 ? 'open' : 'soldout';
  }

  function clockOffset(serverNowSec, localNowMs) {
    const off = Number(serverNowSec) - Number(localNowMs) / 1000;
    return isFinite(off) ? off : 0;
  }

  function serverNow(localNowMs, offset) {
    return Number(localNowMs) / 1000 + (Number(offset) || 0);
  }

  function secondsLeft(base, syncedAt, now) {
    const left = Number(base) - (Number(now) - Number(syncedAt));
    return isFinite(left) && left > 0 ? left : 0;
  }

  function holdSecondsLeft(hold, syncedAt, now) {
    return hold ? secondsLeft(hold.expires_in, syncedAt, now) : 0;
  }

  function loginUrl(href) {
    let query = '';
    try { query = new URL(href, 'http://localhost/').search; } catch (e) { query = '?r=live'; }
    return 'index.php?r=dangnhap&return=' + encodeURIComponent('index.php' + (query || '?r=live'));
  }

  function holdOutcome(status, data, mode) {
    const body = data || {};
    if (status === 401 || body.code === 'unauthorized') return { action: 'login' };
    if (body.ok) {
      if (mode === 'buy_now' && body.checkout_url) return { action: 'checkout', url: body.checkout_url };
      return { action: 'notice', message: 'Đã giữ suất, còn ' + formatCountdown(body.expires_in) + ' để thanh toán' };
    }
    return { action: 'error', message: body.message || 'Không thể giữ suất lúc này.' };
  }

  function formatVnd(n) {
    return (Math.round(Number(n)) || 0).toLocaleString('vi-VN') + 'đ';
  }

  // ---- Vẽ deal giá live, thẻ ghim, giữ suất ----
  function el(tag, cls, text) {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text != null) node.textContent = text;
    return node;
  }

  function initMascotDeals(wrap, hooks) {
    const campaignId = wrap.dataset.campaignId || '';
    if (!campaignId) return;
    const notice = document.getElementById('aiIdolDealNotice');
    const pinnedBox = document.getElementById('aiIdolPinned');
    let offset = 0;
    let syncedAt = 0;
    let state = null;
    let noticeTimer = null;
    const views = new Map(); // `${surface}:${pid}` -> view

    function say(message, isError) {
      if (!notice) { if (isError) alert(message); return; }
      notice.textContent = message;
      notice.classList.toggle('is-error', !!isError);
      notice.hidden = false;
      clearTimeout(noticeTimer);
      noticeTimer = setTimeout(() => { notice.hidden = true; }, 6000);
    }

    function myHold(pid) {
      return ((state && state.my_holds) || []).find((h) => String(h.product_id) === String(pid)) || null;
    }

    function submitHold(pid, qty, mode, view) {
      const body = new URLSearchParams({ csrf: wrap.dataset.csrf, campaign_id: campaignId, product_id: pid, qty: String(qty), mode });
      view.primary.disabled = true;
      view.secondary.disabled = true;
      let status = 0;
      fetch('index.php?r=api_mascot_live_hold', { method: 'POST', body, credentials: 'same-origin' })
        .then((r) => { status = r.status; return r.json().catch(() => null); })
        .then((data) => {
          const out = holdOutcome(status, data, mode);
          if (out.action === 'login') { window.location.href = loginUrl(window.location.href); return; }
          if (out.action === 'checkout') { window.location.href = out.url; return; }
          if (out.action === 'notice') {
            say(out.message, false);
            if (data && data.cart_count != null) hooks.setCartCount(data.cart_count);
          } else {
            say(out.message, true);
          }
          poll();
        })
        .catch(() => { say('Không thể kết nối. Vui lòng thử lại.', true); })
        .finally(() => { view.primary.disabled = false; view.secondary.disabled = false; });
    }

    function buildView(surface, pid) {
      const root = el('div', 'ai-idol-live__deal');
      const priceRow = el('div', 'ai-idol-live__dealprice');
      const live = el('span', 'ai-idol-live__liveprice');
      const old = el('s', 'ai-idol-live__oldprice');
      const tag = el('span', 'ai-idol-live__livetag', 'Giá live áp dụng');
      priceRow.append(live, old, tag);
      const bar = el('div', 'ai-idol-live__bar');
      const fill = el('span');
      bar.appendChild(fill);
      const stats = el('div', 'ai-idol-live__stats');
      const closes = el('div', 'ai-idol-live__closes');
      const mine = el('div', 'ai-idol-live__mine');
      const qtyWrap = el('label', 'ai-idol-live__qty', 'Số lượng ');
      const qty = el('select');
      qty.setAttribute('aria-label', 'Số lượng giữ suất');
      qtyWrap.appendChild(qty);
      const primary = el('button', 'ai-idol-live__hold', 'Giữ suất và mua');
      primary.type = 'button';
      const secondary = el('button', 'ai-idol-live__holdcart', 'Thêm vào giỏ');
      secondary.type = 'button';
      const soldout = el('div', 'ai-idol-live__soldout', 'Hết suất');
      root.append(priceRow, bar, stats, closes, mine, qtyWrap, primary, secondary, soldout);
      const view = { surface, pid, root, priceRow, live, old, fill, stats, closes, mine, qtyWrap, qty, primary, secondary, soldout, max: -1 };
      const go = (mode) => () => {
        const n = Math.max(1, parseInt(qty.value, 10) || 1);
        submitHold(pid, n, mode, view);
      };
      primary.addEventListener('click', go('buy_now'));
      secondary.addEventListener('click', go('cart'));
      return view;
    }

    function updateView(view, deal, now) {
      const mode = dealMode(deal);
      const hold = myHold(view.pid);
      const heldQty = hold ? Number(hold.qty) || 0 : 0;
      const max = mode === 'open' ? maxQty(deal, heldQty) : 0;
      const isDeal = mode === 'open' || mode === 'soldout';
      view.root.hidden = !isDeal && !hold;
      view.priceRow.hidden = mode !== 'open';
      if (deal) {
        view.live.textContent = formatVnd(deal.gia_live);
        view.old.textContent = formatVnd(deal.gia_goc);
        const total = Number(deal.so_suat) || 0;
        view.fill.style.width = (total > 0 ? Math.min(100, Math.round(((Number(deal.sold) || 0) / total) * 100)) : 0) + '%';
        view.stats.textContent = soldLabel(deal) + ' · ' + remainingLabel(deal);
        view.closes.textContent = mode === 'open' ? 'Đóng deal sau ' + formatCountdown(secondsLeft(deal.closes_in, syncedAt, now)) : '';
      }
      view.fill.parentNode.hidden = !isDeal;
      view.stats.hidden = !isDeal;
      view.closes.hidden = mode !== 'open';
      view.soldout.hidden = mode !== 'soldout';
      view.mine.hidden = !hold;
      view.mine.textContent = hold ? 'Bạn đang giữ ' + heldQty + ' suất, còn ' + formatCountdown(holdSecondsLeft(hold, syncedAt, now)) : '';
      const canBuy = mode === 'open' && max > 0;
      view.qtyWrap.hidden = !canBuy;
      view.primary.hidden = mode !== 'open';
      view.secondary.hidden = mode !== 'open';
      view.primary.disabled = !canBuy;
      view.secondary.disabled = !canBuy;
      if (mode === 'open' && max <= 0 && heldQty > 0) view.primary.textContent = 'Đã giữ đủ suất';
      else view.primary.textContent = 'Giữ suất và mua';
      if (canBuy && view.max !== max) {
        const keep = Math.min(parseInt(view.qty.value, 10) || 1, max);
        view.qty.textContent = '';
        for (let i = 1; i <= max; i += 1) view.qty.appendChild(new Option(String(i), String(i)));
        view.qty.value = String(Math.max(1, keep));
        view.max = max;
      }
      return mode;
    }

    function cardFor(pid) {
      // Bỏ qua nút trong thẻ ghim (cũng là .ai-idol-live__add, cùng data-product-id) để luôn tìm đúng thẻ sản phẩm.
      const btn = Array.from(wrap.querySelectorAll('.ai-idol-live__card .ai-idol-live__add')).find((b) => b.getAttribute('data-product-id') === String(pid));
      return btn ? btn.closest('.ai-idol-live__card') : null;
    }

    function ensureView(surface, pid, mount) {
      const key = surface + ':' + pid;
      if (!views.has(key)) {
        const view = buildView(surface, pid);
        views.set(key, view);
        mount(view);
      }
      return views.get(key);
    }

    function render() {
      if (!state) return;
      const now = serverNow(Date.now(), offset);
      const deals = new Map((state.deals || []).map((d) => [String(d.product_id), d]));
      deals.forEach((deal, pid) => {
        const card = cardFor(pid);
        if (!card) return;
        const view = ensureView('card', pid, (v) => {
          const addBtn = card.querySelector('.ai-idol-live__add');
          card.insertBefore(v.root, addBtn);
        });
        const mode = updateView(view, deal, now);
        const price = card.querySelector('.ai-idol-live__price');
        const addBtn = card.querySelector('.ai-idol-live__add');
        // deal đang mở: ẩn giá thường và nút giá thường; deal đóng/hết suất: giữ nút cũ
        if (price) price.hidden = mode === 'open';
        if (addBtn) addBtn.hidden = mode === 'open';
      });
      views.forEach((view, key) => {
        if (view.surface === 'card' && !deals.has(view.pid)) { view.root.hidden = true; }
      });
      renderPinned(now);
    }

    function renderPinned(now) {
      if (!pinnedBox) return;
      const deal = pinnedDeal(state);
      const pid = state && state.current_product ? String(state.current_product) : '';
      const card = pid ? cardFor(pid) : null;
      if (!card || !pid) { pinnedBox.hidden = true; return; }
      if (pinnedBox.dataset.pid !== pid) {
        pinnedBox.textContent = '';
        views.forEach((v, k) => { if (v.surface === 'pinned') views.delete(k); });
        const head = el('div', 'ai-idol-live__pinhead', 'Đang giới thiệu');
        const body = el('div', 'ai-idol-live__pinbody');
        const img = card.querySelector('.ai-idol-live__img img');
        if (img) { const i = el('img'); i.src = img.src; i.alt = img.alt; body.appendChild(i); }
        const info = el('div', 'ai-idol-live__pininfo');
        const nameLink = card.querySelector('.ai-idol-live__pname');
        info.appendChild(el('div', 'ai-idol-live__pinname', nameLink ? nameLink.textContent : ''));
        const normalPrice = el('div', 'ai-idol-live__pinprice', (card.querySelector('.ai-idol-live__price') || {}).textContent || '');
        normalPrice.dataset.role = 'normal-price';
        info.appendChild(normalPrice);
        const view = ensureView('pinned', pid, (v) => info.appendChild(v.root));
        const normalBtn = el('button', 'ai-idol-live__add ai-idol-live__pinadd', 'Thêm vào giỏ');
        normalBtn.type = 'button';
        normalBtn.setAttribute('data-product-id', pid);
        normalBtn.addEventListener('click', () => hooks.normalAdd(normalBtn));
        info.appendChild(normalBtn);
        body.appendChild(info);
        pinnedBox.append(head, body);
        pinnedBox.dataset.pid = pid;
        pinnedBox._normalPrice = normalPrice;
        pinnedBox._normalBtn = normalBtn;
      }
      const view = views.get('pinned:' + pid);
      const mode = view ? updateView(view, deal, now) : 'normal';
      pinnedBox._normalPrice.hidden = mode === 'open';
      pinnedBox._normalBtn.hidden = mode === 'open';
      pinnedBox.hidden = false;
    }

    function poll() {
      if (document.visibilityState === 'hidden') return Promise.resolve();
      return fetch('index.php?r=api_mascot_live_state&campaign_id=' + encodeURIComponent(campaignId), { credentials: 'same-origin', cache: 'no-store' })
        .then((r) => r.json())
        .then((data) => {
          if (!data || !data.ok) return;
          state = data;
          offset = clockOffset(data.now, Date.now());
          syncedAt = Number(data.now);
          render();
        })
        .catch(() => { /* lần poll sau thử lại */ });
    }

    poll();
    setInterval(poll, 4000);
    setInterval(render, 1000);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') poll(); });
  }

  function init() {
    const wrap = document.getElementById('aiIdolLive');
    const video = document.getElementById('aiIdolLiveVideo');
    if (!wrap || !video) return;

    const startedAt = Number(wrap.dataset.startedAt) || 0;
    const endsAt = Number(wrap.dataset.endsAt) || 0;
    const duration = Number(wrap.dataset.duration) || 0;
    const nowSec = () => Date.now() / 1000;
    const playOverlay = document.getElementById('aiIdolPlayOverlay');
    const endedOverlay = document.getElementById('aiIdolEndedOverlay');
    const muteBtn = document.getElementById('aiIdolMuteBtn');
    let ended = false;

    function target() { return livePosition(nowSec(), startedAt, duration || video.duration); }

    function seekToLive() {
      if (ended || !(video.duration > 0)) return;
      try { video.currentTime = Math.min(target(), Math.max(0, video.duration - 0.05)); } catch (e) { /* ignore */ }
    }

    function tryPlay() {
      const p = video.play();
      if (p && typeof p.then === 'function') {
        p.then(() => { if (playOverlay) playOverlay.hidden = true; })
          .catch(() => { if (playOverlay && !ended) playOverlay.hidden = false; });
      }
    }

    function checkEnded() {
      if (ended || !endsAt || nowSec() < endsAt) return;
      ended = true;
      video.pause();
      if (playOverlay) playOverlay.hidden = true;
      if (endedOverlay) endedOverlay.hidden = false;
    }

    video.addEventListener('loadedmetadata', () => { seekToLive(); tryPlay(); });
    video.addEventListener('seeking', () => {
      if (ended || !(video.duration > 0)) return;
      if (Math.abs(video.currentTime - target()) > 2) seekToLive();
    });
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState !== 'visible') return;
      checkEnded();
      if (ended) return;
      seekToLive();
      if (video.paused) tryPlay();
    });

    if (playOverlay) {
      playOverlay.addEventListener('click', () => { seekToLive(); tryPlay(); });
    }
    if (muteBtn) {
      muteBtn.addEventListener('click', () => {
        video.muted = !video.muted;
        muteBtn.textContent = video.muted ? 'Bật tiếng' : 'Tắt tiếng';
        if (video.paused && !ended) tryPlay();
      });
    }

    const fsBtn = document.getElementById('aiIdolFullscreenBtn');
    if (fsBtn) {
      const stage = wrap.querySelector('.ai-idol-live__stage') || wrap;
      const fsEl = () => document.fullscreenElement || document.webkitFullscreenElement || null;
      const canStage = !!(stage.requestFullscreen || stage.webkitRequestFullscreen);
      const canIos = typeof video.webkitEnterFullscreen === 'function';
      if (canStage || canIos) {
        fsBtn.hidden = false;
        const sync = () => { fsBtn.textContent = fullscreenLabel(!!fsEl()); };
        fsBtn.addEventListener('click', () => {
          if (fsEl()) {
            (document.exitFullscreen || document.webkitExitFullscreen).call(document);
          } else if (stage.requestFullscreen) {
            stage.requestFullscreen().catch(() => {});
          } else if (stage.webkitRequestFullscreen) {
            stage.webkitRequestFullscreen();
          } else if (canIos) {
            video.webkitEnterFullscreen();
          }
        });
        document.addEventListener('fullscreenchange', sync);
        document.addEventListener('webkitfullscreenchange', sync);
        sync();
      }
    }

    function setCartCount(n) {
      document.querySelectorAll('.cart-count, #cartCount, .cart-badge').forEach((el) => { el.textContent = n; });
      window.updateSkinSyntaxCartCount?.(n);
    }

    // Thêm vào giỏ giá thường: dùng api_live_add_to_cart có sẵn.
    function normalAdd(btn) {
      const pid = btn.getAttribute('data-product-id');
      if (!pid || btn.disabled) return;
      const original = btn.textContent;
      btn.disabled = true;
      const body = new URLSearchParams({ product_id: pid, quantity: '1', campaign_id: wrap.dataset.campaignId, csrf: wrap.dataset.csrf });
      fetch('index.php?r=api_live_add_to_cart', { method: 'POST', body, credentials: 'same-origin' })
        .then((r) => r.json())
        .then((data) => {
          if (data && data.ok) {
            btn.textContent = 'Đã thêm';
            setCartCount(data.cart_count);
          } else {
            alert((data && data.message) || 'Không thể thêm sản phẩm');
          }
        })
        .catch(() => { /* giữ nguyên nút */ })
        .finally(() => { setTimeout(() => { btn.disabled = false; btn.textContent = original; }, 1500); });
    }
    wrap.querySelectorAll('.ai-idol-live__add').forEach((btn) => {
      btn.addEventListener('click', () => normalAdd(btn));
    });

    initMascotDeals(wrap, { normalAdd, setCartCount });

    setInterval(checkEnded, 1000);
    checkEnded();
    if (video.readyState >= 1) { seekToLive(); tryPlay(); }
  }

  return {
    livePosition, fullscreenLabel, init,
    _test: {
      pinnedDeal, soldLabel, remainingLabel, formatCountdown, maxQty, dealMode,
      clockOffset, serverNow, holdSecondsLeft, secondsLeft, loginUrl, holdOutcome, formatVnd,
    },
  };
});
