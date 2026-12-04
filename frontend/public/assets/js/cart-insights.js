/* Cart insights are advisory. Loading and failures never block checkout.
   Invalidate pending analysis as soon as the cart changes, then analyze the saved cart. */
(function () {
  'use strict';

  var root = document.querySelector('[data-cart-insights]');
  if (!root) return;
  var url = root.getAttribute('data-url');
  if (!url || !window.fetch) return;

  var seq = 0;
  var timer = null;
  var activeController = null;
  var rowsSeq = 0;
  var rowsTimer = null;

  function invalidate() {
    seq++;
    clearTimeout(timer);
    if (activeController) activeController.abort();
    activeController = null;
  }

  function showLoading() {
    root.hidden = false;
    root.setAttribute('aria-busy', 'true');
    root.innerHTML = '<section class="cin-section cin-loading" role="status">' +
      '<div class="cin-loading-head"><span class="cin-spinner" aria-hidden="true"></span>' +
      '<h2 class="cin-title">Đang kiểm tra xung đột hoạt chất...</h2></div>' +
      '<p class="cin-status">Đang đối chiếu thành phần các sản phẩm trong giỏ hàng.</p>' +
      '<div class="cin-skeleton" aria-hidden="true"><span></span><span></span></div></section>';
  }

  function showError(rateLimited) {
    root.hidden = false;
    root.setAttribute('aria-busy', 'false');
    root.innerHTML = '<section class="cin-section cin-error" role="status">' +
      '<h2 class="cin-title">Chưa kiểm tra được hoạt chất</h2>' +
      '<p class="cin-status">' + (rateLimited
        ? 'Bạn đang kiểm tra quá nhanh. Vui lòng đợi một lát rồi thử lại.'
        : 'Kết nối đang gián đoạn. Hãy thử lại để xem lưu ý khi dùng chung các sản phẩm.') + '</p>' +
      '<button type="button" class="cin-retry" data-cin-retry>Thử lại</button></section>';
  }

  function hide() {
    root.innerHTML = '';
    root.hidden = true;
    root.setAttribute('aria-busy', 'false');
  }

  function setupCarousels() {
    var tracks = root.querySelectorAll('[data-cin-track]');
    for (var i = 0; i < tracks.length; i++) {
      tracks[i].setAttribute('tabindex', '0');
    }
  }

  function load(attempt) {
    attempt = attempt || 0;
    if (!root.isConnected || !document.querySelector('#cartItems .cart-item')) { hide(); return; }
    var mine = ++seq;
    var controller = 'AbortController' in window ? new AbortController() : null;
    activeController = controller;
    var abortTimer = setTimeout(function () { if (controller) controller.abort(); }, 8000);
    showLoading();
    fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'text/html' }, signal: controller ? controller.signal : undefined })
      .then(function (res) {
        if (res.status === 429) throw { rateLimited: true };
        if (res.headers.get('X-Cart-Insights-State') === 'unavailable') throw new Error('Analysis unavailable');
        if (res.status === 204) return '';
        if (res.status !== 200) throw new Error('Analysis failed');
        return res.text().then(function (html) {
          if (html.indexOf('data-ssf') === -1) throw new Error('Invalid analysis');
          return html;
        });
      })
      .then(function (html) {
        clearTimeout(abortTimer);
        if (mine !== seq) return; // có lần tải mới hơn
        activeController = null;
        if (!html) { hide(); return; }
        root.innerHTML = html;
        root.hidden = false;
        root.setAttribute('aria-busy', 'false');
        setupCarousels();
      })
      .catch(function (error) {
        clearTimeout(abortTimer);
        if (mine !== seq) return;
        activeController = null;
        if (attempt === 0 && !error.rateLimited) {
          timer = setTimeout(function () { if (mine === seq) load(1); }, 1200);
        } else {
          showError(!!error.rateLimited);
        }
      });
  }

  function schedule() {
    invalidate();
    rowsSeq++;
    clearTimeout(rowsTimer);
    showLoading();
    timer = setTimeout(load, 250);
  }

  // Làm mới bảng giỏ (hàng sản phẩm) sau khi thêm từ thẻ gợi ý, rồi phân tích lại.
  function refreshTable(mine) {
    return fetch(window.location.href, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'text/html' } })
      .then(function (res) {
        if (!res.ok) throw new Error('Cart refresh failed');
        return res.text();
      })
      .then(function (html) {
        if (mine !== rowsSeq) return false;
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var fresh = doc.getElementById('cartItems');
        var current = document.getElementById('cartItems');
        if (fresh && current) {
          var unchecked = {};
          current.querySelectorAll('.cart-item').forEach(function (row) {
            var checkbox = row.querySelector('.item-select');
            if (checkbox && !checkbox.checked) unchecked[row.dataset.productId] = true;
          });
          current.innerHTML = fresh.innerHTML;
          current.querySelectorAll('.cart-item').forEach(function (row) {
            var checkbox = row.querySelector('.item-select');
            if (checkbox && unchecked[row.dataset.productId]) checkbox.checked = false;
          });
          document.dispatchEvent(new CustomEvent('cart:rows-changed'));
          return true;
        }
        throw new Error('Cart rows unavailable');
      });
  }

  function scheduleTableRefresh() {
    invalidate();
    var mine = ++rowsSeq;
    showLoading();
    clearTimeout(rowsTimer);
    rowsTimer = setTimeout(function () {
      refreshTable(mine).then(function (updated) {
        if (updated) schedule();
      }).catch(function () { if (mine === rowsSeq) showError(false); });
    }, 100);
  }

  document.addEventListener('cart:changed', schedule);
  document.addEventListener('skinsyntax:cart-added', scheduleTableRefresh);
  window.addEventListener('pageshow', function (event) {
    if (event.persisted) scheduleTableRefresh();
  });
  root.addEventListener('click', function (event) {
    if (event.target.closest('[data-cin-retry]')) scheduleTableRefresh();
  });

  // Nhận biết "thêm giỏ" thành công từ bộ xử lý chung (fetch tới them_gio_hang*) mà không sửa footer.
  var nativeFetch = window.fetch;
  window.fetch = function (input) {
    var promise = nativeFetch.apply(this, arguments);
    try {
      var target = typeof input === 'string' ? input : (input && input.url) || '';
      if (target.indexOf('them_gio_hang') !== -1) {
        promise.then(function (res) { return res.clone().json(); })
          .then(function (json) {
            if (json && json.ok) scheduleTableRefresh();
          })
          .catch(function () { /* bỏ qua */ });
      }
    } catch (e) { /* bỏ qua */ }
    return promise;
  };

  load();
})();
