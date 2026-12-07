/* Chụp bảng thành phần trong widget chat Syna: nén ảnh, gửi lên chat_label_scan, vẽ thẻ kết quả.
 * Module độc lập (IIFE). Mọi chuỗi từ server đều được escape trước khi chèn vào HTML. */
(function (global) {
  'use strict';

  var ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp'];
  var PRODUCT_TYPES = ['cleanser', 'toner', 'serum', 'moisturizer', 'sunscreen', 'mask', 'other'];
  var SKIN_LABELS = { dau: 'Da dầu', kho: 'Da khô', hon_hop: 'Da hỗn hợp', thuong: 'Da thường' };
  var VERDICT_EMOJI = { good: '🟢', caution: '🟡', avoid: '🔴', neutral: '⚪', unknown: '⚪' };
  var VERDICT_LABEL = { good: 'Phù hợp', caution: 'Cần lưu ý', avoid: 'Nên tránh', neutral: 'Trung tính', unknown: 'Chưa đủ thông tin' };
  var SEVERITY_EMOJI = { high: '🔴', medium: '🟡', low: '⚪' };
  var ALT_REASON = { gentler_fits_skin: 'Dịu nhẹ hơn và hợp da bạn', no_cart_conflict: 'Không xung đột với giỏ hàng' };
  var ERROR_TEXT = {
    disabled: 'Tính năng chụp bảng thành phần hiện chưa được bật.',
    csrf: 'Phiên làm việc đã hết hạn. Bạn tải lại trang rồi thử lại nhé.',
    rate_limited: 'Bạn gửi hơi nhanh. Vui lòng đợi vài phút rồi thử lại nhé.',
    too_large: 'Ảnh quá lớn (tối đa 4 MB). Bạn chụp lại hoặc chọn ảnh nhỏ hơn nhé.',
    bad_type: 'Chỉ nhận ảnh JPG, PNG hoặc WEBP.',
    bad_text: 'Danh sách thành phần cần từ 20 đến 6000 ký tự.',
    unavailable: 'Syna tạm thời chưa đọc được ảnh. Bạn có thể dán danh sách thành phần vào đây.'
  };
  var TIPS = [
    'Chụp mặt sau sản phẩm, nơi in bảng thành phần (Ingredients).',
    'Chụp đủ sáng, tránh chói và tránh bị mờ.',
    'Giữ máy thẳng, chụp sát phần chữ để đọc rõ từng dòng.'
  ];
  var DISCLAIMER = 'Kết quả tham khảo, không thay thế tư vấn da liễu. Ảnh chỉ dùng để đọc chữ, không lưu lại.';
  var TEXT_MIN = 20;
  var TEXT_MAX = 6000;

  var TYPE_LABELS = { cleanser: 'sữa rửa mặt', toner: 'toner', serum: 'serum', moisturizer: 'kem dưỡng', sunscreen: 'kem chống nắng', mask: 'mặt nạ', other: 'sản phẩm' };
  var MAX_CANDIDATES = 3;
  var LOGIN_NOTE = 'Bạn cần đăng nhập để đặt hàng ngay trong chat.';
  var STAFF_NOTE = 'Tài khoản nhân viên không đặt hàng được';

  var deps = { escapeHtml: null, renderProductCards: null, baseUrl: '', role: 'guest', loginUrl: 'index.php?auth=login' };
  var currentId = '';
  var states = {};  // msgId -> {skin_type, sensitive} (đã chọn tay)
  var drafts = {};  // msgId -> chữ đang sửa dở
  var editOpen = {}; // msgId -> hộp sửa đang mở/đóng
  var results = {}; // msgId -> result (để nút sửa / chọn loại da biết dữ liệu gốc)
  var thumbs = {};  // msgId -> object URL (chỉ trong bộ nhớ, không lưu sessionStorage)
  var thumbOrder = [];

  // ------------------------------------------------------------------ pure helpers

  function fallbackEscape(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function esc(value) {
    var fn = typeof deps.escapeHtml === 'function' ? deps.escapeHtml : fallbackEscape;
    return fn(value == null ? '' : String(value));
  }

  function computeTargetSize(width, height, maxEdge) {
    var limit = maxEdge || 1600;
    var w = Math.max(1, Math.round(Number(width) || 0));
    var h = Math.max(1, Math.round(Number(height) || 0));
    var longEdge = Math.max(w, h);
    if (longEdge <= limit) {
      return { width: w, height: h };
    }
    var scale = limit / longEdge;
    return { width: Math.max(1, Math.round(w * scale)), height: Math.max(1, Math.round(h * scale)) };
  }

  function isAllowedMime(mime) {
    return ALLOWED_MIMES.indexOf(String(mime || '').toLowerCase()) !== -1;
  }

  function safeUrl(url, baseUrl) {
    var u = String(url == null ? '' : url).trim();
    if (u === '' || /[\u0000-\u001f\s\\]/.test(u)) {
      return '';
    }
    if (u.charAt(0) === '/') {
      return u.charAt(1) === '/' ? '' : u;
    }
    if (u.indexOf('index.php') === 0 || u.indexOf('./index.php') === 0) {
      return u;
    }
    var base = baseUrl == null ? deps.baseUrl : baseUrl;
    if (base && /^https?:\/\//i.test(base) && u.indexOf(base) === 0) {
      return u;
    }
    return '';
  }

  function verdictEmoji(verdict) {
    return VERDICT_EMOJI[verdict] || VERDICT_EMOJI.unknown;
  }

  function slotLabel(slot) {
    return slot === 'am' ? 'buổi sáng' : (slot === 'pm' ? 'buổi tối' : '');
  }

  function scheduleText(item, scanName, cartName) {
    var kind = item && item.kind;
    var scan = scanName || 'Sản phẩm này';
    var cart = cartName || 'sản phẩm trong giỏ';
    if (kind === 'split_session') {
      var a = slotLabel(item.scan_slot);
      var b = slotLabel(item.cart_slot);
      if (a && b) {
        return scan + ' ' + a + ' · ' + cart + ' ' + b;
      }
      return scan + ' và ' + cart + ' nên dùng tách buổi';
    }
    if (kind === 'alternate_nights') {
      return scan + ' và ' + cart + ': xen kẽ các tối';
    }
    if (kind === 'alternate_days') {
      return scan + ' và ' + cart + ': dùng xen kẽ ngày';
    }
    return '';
  }

  function validProductType(value) {
    return PRODUCT_TYPES.indexOf(value) !== -1 ? value : '';
  }

  function baseFields(result, csrf, conversationId) {
    var product = (result && result.product) || {};
    var out = {};
    if (product.name) { out.product_name = String(product.name); }
    if (product.brand) { out.brand = String(product.brand); }
    var type = validProductType(product.product_type);
    if (type) { out.product_type = type; }
    if (product.net_size) { out.net_size = String(product.net_size); }
    out.csrf = csrf || '';
    if (conversationId) { out.conversation_id = String(conversationId); }
    return out;
  }

  function ingredientsTextFor(result) {
    var ing = (result && result.ingredients) || {};
    var raw = String(ing.raw_text || '').trim();
    if (raw.length >= TEXT_MIN) { return raw; }
    var items = Array.isArray(ing.items) ? ing.items : [];
    return items.map(function (it) { return String((it && it.name) || '').trim(); }).filter(Boolean).join(', ');
  }

  function truncateName(name) {
    var n = String(name || '').replace(/\s+/g, ' ').trim();
    if (n.length > 60) { n = n.slice(0, 60).replace(/\s+\S*$/, '').trim() || n.slice(0, 60); n += '…'; }
    return n;
  }

  function typeLabel(type) {
    return TYPE_LABELS[type] || TYPE_LABELS.other;
  }

  // Trạng thái khớp shop của một kết quả: matched (một món, có thể nhiều dung tích), ambiguous, none.
  function shopState(result) {
    var product = (result && result.product) || {};
    var status = product.match_status;
    var variants = Array.isArray(product.variants) ? product.variants.filter(function (v) { return v && v.product_id != null; }) : [];
    var selected = String(product.selected_variant_id || product.matched_product_id || '').trim();
    if (!status) { status = selected ? 'matched' : 'none'; }
    if (status === 'ambiguous') {
      var cands = Array.isArray(product.candidates) ? product.candidates.filter(function (c) { return c && typeof c === 'object'; }) : [];
      return { mode: 'ambiguous', candidates: cands.slice(0, MAX_CANDIDATES), variants: [], id: '', name: String(product.name || '') };
    }
    if (status !== 'matched' || !selected) {
      return { mode: 'none', variants: [], id: '', name: String(product.name || '') };
    }
    var chosen = null;
    variants.forEach(function (v) { if (String(v.product_id) === selected) { chosen = v; } });
    // chưa có đường dẫn an toàn thì coi như shop không bán (không đủ cơ sở để cho đặt hàng)
    if (!safeUrl(product.url) && !(chosen && safeUrl(chosen.url))) {
      return { mode: 'none', variants: [], id: '', name: String(product.name || '') };
    }
    var allOut = variants.length > 0 && variants.every(function (v) { return v.in_stock === false; });
    // biến thể đang chọn hết hàng mà còn biến thể khác còn hàng thì ưu tiên biến thể còn hàng đầu tiên
    if (chosen && chosen.in_stock === false) {
      var alt = null;
      variants.forEach(function (v) { if (!alt && v && v.in_stock !== false && v.product_id) { alt = v; } });
      if (alt) { chosen = alt; selected = String(alt.product_id); }
    }
    var chosenOut = !!chosen && chosen.in_stock === false;
    return { mode: 'matched', variants: variants, id: selected, name: String((chosen && chosen.name) || product.name || ''), allOut: allOut, chosenOut: chosenOut };
  }

  function sentenceFor(kind, name, id, type) {
    var ref = id ? ' (mã SP ' + id + ')' : '';
    if (kind === 'buy') { return 'Mình muốn đặt mua 1 ' + name + ref; }
    if (kind === 'routine') { return 'Xếp routine sáng/tối có ' + name + ref + ' cho da của mình'; }
    if (kind === 'details') { return 'Cho mình biết chi tiết ' + name + ref + ': công dụng, cách dùng, ai nên dùng'; }
    return 'Gợi ý thêm ' + type + ' cùng công dụng với ' + name + ', hợp da của mình';
  }

  // Các nút hành động dưới thẻ. Chưa chọn dòng (ambiguous) thì chưa có nút nào.
  function actionButtons(result) {
    var st = shopState(result);
    if (st.mode === 'ambiguous') { return []; }
    var product = (result && result.product) || {};
    var name = truncateName(st.name || product.name) || 'sản phẩm vừa quét';
    var type = typeLabel(product.product_type);
    var id = st.mode === 'matched' ? st.id : '';
    var out = [{ label: 'Nhận routine với sản phẩm này', action: 'routine', text: sentenceFor('routine', name, id, type) }];
    if (id) { out.push({ label: 'Mua ngay', action: 'buy', text: sentenceFor('buy', name, id, type), disabled: !!(st.allOut || st.chosenOut) }); }
    out.push({ label: 'Hỏi chi tiết sản phẩm', action: 'details', text: sentenceFor('details', name, id, type) });
    if (id) { out.push({ label: 'Thêm vào giỏ', action: 'cart', productId: id, disabled: !!(st.allOut || st.chosenOut) }); }
    out.push({ label: 'Gợi ý sản phẩm cùng loại', action: 'similar', text: sentenceFor('similar', name, id, type) });
    return out;
  }

  function buyDecision(role) {
    if (role === 'khach_hang') { return 'send'; }
    if (role === 'guest' || !role) { return 'login'; }
    return 'staff';
  }

  function cloneResult(result, productPatch) {
    var next = {};
    Object.keys(result).forEach(function (k) { next[k] = result[k]; });
    var product = {};
    Object.keys(result.product || {}).forEach(function (k) { product[k] = result.product[k]; });
    Object.keys(productPatch).forEach(function (k) { product[k] = productPatch[k]; });
    next.product = product;
    return next;
  }

  function applyVariant(result, variantId) {
    var vars = (result && result.product && Array.isArray(result.product.variants)) ? result.product.variants : [];
    var found = null;
    vars.forEach(function (v) { if (v && String(v.product_id) === String(variantId)) { found = v; } });
    if (!found) { return result; }
    var patch = { selected_variant_id: String(found.product_id), matched_product_id: String(found.product_id) };
    if (found.url) { patch.url = found.url; }
    if (found.name) { patch.name = found.name; }
    return cloneResult(result, patch);
  }

  function applyCandidate(result, index) {
    var cands = shopState(result).candidates || [];
    var cand = cands[Number(index)];
    if (!cand) { return result; }
    var vars = Array.isArray(cand.variants) ? cand.variants : [];
    var sel = String(cand.selected_variant_id || (vars[0] && vars[0].product_id) || '');
    var chosen = null;
    vars.forEach(function (v) { if (v && String(v.product_id) === sel) { chosen = v; } });
    if (chosen && chosen.in_stock === false) {
      var inStock = null;
      vars.forEach(function (v) { if (!inStock && v && v.in_stock !== false && v.product_id) { inStock = v; } });
      if (inStock) { chosen = inStock; sel = String(inStock.product_id); }
    }
    if (!chosen) { return result; }
    var patch = {
      match_status: 'matched', variants: vars, selected_variant_id: sel, matched_product_id: sel,
      candidates: [], name: String(chosen.name || cand.name || (result.product && result.product.name) || '')
    };
    if (chosen.url) { patch.url = chosen.url; }
    return cloneResult(result, patch);
  }

  // Chip câu hỏi xung đột (nếu có), đặt trước các nút hành động.
  function followUpTexts(result) {
    var conflicts = Array.isArray(result && result.conflicts) ? result.conflicts : [];
    var first = conflicts[0] ? String((conflicts[0].cart_product && conflicts[0].cart_product.name) || conflicts[0].cart_product_name || '') : '';
    if (!first) { return []; }
    var name = truncateName(shopState(result).name || (result && result.product && result.product.name)) || 'sản phẩm vừa quét';
    return ['Dùng ' + name + ' chung với ' + truncateName(first) + ' được không?'];
  }

  function buildEditPayload(result, text, csrf, conversationId) {
    var out = baseFields(result, csrf, conversationId);
    out.ingredients_text = String(text || '').trim();
    return out;
  }

  function buildQuickPickPayload(result, skinKey, sensitive, csrf, conversationId) {
    var out = baseFields(result, csrf, conversationId);
    out.ingredients_text = ingredientsTextFor(result);
    out.skin_type_override = JSON.stringify({ skin_type: skinKey || null, sensitive: !!sensitive });
    return out;
  }

  function buildImagePayload(blob, csrf, conversationId) {
    var out = { csrf: csrf || '' };
    if (conversationId) { out.conversation_id = String(conversationId); }
    return out;
  }

  function errorText(code, messageVi) {
    if (messageVi && typeof messageVi === 'string') { return messageVi; }
    return ERROR_TEXT[code] || ERROR_TEXT.unavailable;
  }

  // ------------------------------------------------------------------ rendering

  function link(url, label, cls) {
    var safe = safeUrl(url);
    if (!safe) {
      return '<span' + (cls ? ' class="' + cls + '"' : '') + '>' + esc(label) + '</span>';
    }
    return '<a' + (cls ? ' class="' + cls + '"' : '') + ' href="' + esc(safe) + '">' + esc(label) + '</a>';
  }

  function renderPasteBox(result, hidden, withTitle) {
    var id = currentId;
    if (id && Object.prototype.hasOwnProperty.call(editOpen, id)) { hidden = !editOpen[id]; }
    var draft = id && typeof drafts[id] === 'string' ? drafts[id] : ((result && result.ingredients && result.ingredients.raw_text) || '');
    return '<div class="ai-label-card__edit" data-ls-edit' + (hidden ? ' hidden' : '') + '>'
      + (withTitle ? '<div class="ai-label-card__edit-title">Dán danh sách thành phần của sản phẩm</div>' : '')
      + '<textarea class="ai-label-card__textarea" rows="5" data-ls-text maxlength="' + TEXT_MAX + '" placeholder="Water, Glycerin, Niacinamide, ...">'
      + esc(draft) + '</textarea>'
      + '<button type="button" class="ai-label-card__btn ai-label-card__btn--primary" data-ls-action="reanalyze">Phân tích lại</button>'
      + '</div>';
  }

  function renderTips() {
    return '<ul class="ai-label-card__tips">' + TIPS.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + '</ul>';
  }

  function renderVariantRow(result, st) {
    if (!st.variants.length) { return ''; }
    var net = String((result.product && result.product.net_size) || '').trim();
    var chips = st.variants.map(function (v) {
      var id = String(v.product_id);
      var out = v.in_stock === false;
      var label = String(v.size_label || '').trim() || truncateName(v.name) || id;
      if (v.is_combo) { label += ' (combo)'; }
      return '<button type="button" class="ai-label-card__chip ai-label-card__chip--variant" data-ls-action="variant" data-ls-variant-id="' + esc(id)
        + '" aria-pressed="' + (id === st.id ? 'true' : 'false') + '"' + (out ? ' disabled' : '') + '>'
        + esc(label) + (out ? ' · Hết hàng' : '') + '</button>';
    }).join('');
    return '<div class="ai-label-card__variants"><div class="ai-label-card__muted">'
      + (net ? 'Bạn quét bản ' + esc(net) + ', shop có:' : 'Shop có:') + '</div><div class="ai-label-card__chips">' + chips + '</div>'
      + (st.allOut ? '<div class="ai-label-card__note" role="note">Tạm hết hàng</div>' : '') + '</div>';
  }

  function renderPicker(st) {
    return '<div class="ai-label-card__picker"><div class="ai-label-card__title">Bạn đang cầm sản phẩm nào?</div>'
      + st.candidates.map(function (c, i) {
        return '<button type="button" class="ai-label-card__btn" data-ls-action="pick-line" data-ls-index="' + i + '">'
          + esc(truncateName(c.name) || 'Sản phẩm ' + (i + 1)) + '</button>';
      }).join('') + '</div>';
  }

  function renderHeader(result) {
    var product = result.product || {};
    var st = shopState(result);
    var name = String(product.name || '').trim();
    var brand = String(product.brand || '').trim();
    var shop = st.mode === 'matched' ? safeUrl(product.url) : '';
    if (!name && !brand && !shop) { return ''; }
    return '<div class="ai-label-card__head">'
      + '<div class="ai-label-card__name">' + esc(name || 'Sản phẩm trong ảnh') + '</div>'
      + (brand ? '<div class="ai-label-card__brand">' + esc(brand) + '</div>' : '')
      + (shop ? '<div class="ai-label-card__shoprow"><a class="ai-label-card__shop" href="' + esc(shop) + '">Có bán tại shop</a></div>' : '')
      + (st.mode === 'matched' && shop ? renderVariantRow(result, st) : '')
      + (st.mode === 'ambiguous' ? renderPicker(st) : '')
      + '</div>';
  }

  function renderIngredients(result, editOpen) {
    var ing = result.ingredients || {};
    var items = Array.isArray(ing.items) ? ing.items : [];
    var total = Number(ing.total) || items.length;
    if (!total && !items.length) { return ''; }
    var label = function (it) { return String((it && (it.name_vi || it.name)) || '').trim(); };
    var chips = items.filter(function (it) { return it && it.highlight && label(it); }).slice(0, 6);
    var html = '<div class="ai-label-card__block ai-label-card__ing">'
      + '<div class="ai-label-card__title">Đã đọc ' + esc(total) + ' thành phần'
      + (ing.recognized != null && Number(ing.recognized) !== total ? ' (nhận diện được ' + esc(ing.recognized) + ')' : '') + '</div>';
    if (chips.length) {
      html += '<div class="ai-label-card__chips">' + chips.map(function (it) {
        return '<span class="ai-label-card__chip">' + esc(label(it)) + '</span>';
      }).join('') + '</div>';
    }
    var names = items.map(label).filter(Boolean);
    if (names.length) {
      html += '<details class="ai-label-card__all"><summary>Xem đầy đủ thành phần</summary><div>' + esc(names.join(', ')) + '</div></details>';
    }
    if (ing.source !== 'catalog') {
      html += '<button type="button" class="ai-label-card__btn" data-ls-action="edit-toggle">✏️ Sửa nếu đọc sai</button>'
        + renderPasteBox(result, !editOpen, false);
    }
    return html + '</div>';
  }

  function cartName(result, id) {
    var list = Array.isArray(result.conflicts) ? result.conflicts : [];
    for (var i = 0; i < list.length; i++) {
      if (list[i] && list[i].cart_product_id === id) {
        return String((list[i].cart_product && list[i].cart_product.name) || list[i].cart_product_name || '');
      }
    }
    return '';
  }

  function renderConflicts(result) {
    var conflicts = Array.isArray(result.conflicts) ? result.conflicts : [];
    var schedule = Array.isArray(result.schedule) ? result.schedule : [];
    var scanName = String((result.product && result.product.name) || '').trim();
    var lines = schedule.map(function (s) {
      var text = scheduleText(s, scanName, cartName(result, s && s.cart_product_id));
      if (!text) { return ''; }
      return '<div class="ai-label-card__schedule">🗓 ' + esc(text)
        + (s.reason_vi ? ' <span class="ai-label-card__muted">' + esc(s.reason_vi) + '</span>' : '') + '</div>';
    }).join('');
    var sun = result.sunscreen_note === true
      ? '<div class="ai-label-card__sun">☀️ Dùng hoạt chất này thì ban ngày nhớ thoa kem chống nắng nhé.</div>' : '';
    if (!conflicts.length && !lines && !sun) { return ''; }
    var html = '<div class="ai-label-card__block ai-label-card__conflicts">';
    if (conflicts.length) {
      html += '<div class="ai-label-card__title">Đối chiếu với giỏ hàng</div>' + conflicts.map(function (c) {
        var sev = SEVERITY_EMOJI[c && c.severity] ? c.severity : 'low';
        var name = String((c.cart_product && c.cart_product.name) || c.cart_product_name || 'Sản phẩm trong giỏ');
        return '<div class="ai-label-card__conflict ai-label-card__conflict--' + sev + '">'
          + SEVERITY_EMOJI[sev] + ' ' + link(c.cart_product && c.cart_product.url, name, 'ai-label-card__cartlink')
          + '<div class="ai-label-card__advice">' + esc(c.advice_vi || '') + '</div></div>';
      }).join('');
    }
    return html + lines + sun + '</div>';
  }

  function renderSkinFit(result) {
    var fit = result.skin_fit || {};
    var warnings = Array.isArray(result.warnings) ? result.warnings : [];
    var missing = warnings.indexOf('profile_missing') !== -1;
    var groups = [['good', '✅'], ['caution', '⚠️'], ['avoid', '⛔']];
    var count = 0;
    groups.forEach(function (g) { count += Array.isArray(fit[g[0]]) ? fit[g[0]].length : 0; });
    var verdict = fit.verdict || 'unknown';
    if (verdict === 'unknown' && !count && !missing) { return ''; }
    var profile = fit.profile || {};
    var parts = [];
    if (SKIN_LABELS[profile.skin_type]) { parts.push(SKIN_LABELS[profile.skin_type]); }
    if (profile.sensitive) { parts.push('nhạy cảm'); }
    var html = '<div class="ai-label-card__block ai-label-card__fit">'
      + '<div class="ai-label-card__title">' + verdictEmoji(verdict) + ' ' + esc(VERDICT_LABEL[verdict] || VERDICT_LABEL.unknown)
      + (parts.length ? ' <span class="ai-label-card__muted">· ' + esc(parts.join(', ')) + '</span>' : '') + '</div>';
    groups.forEach(function (g) {
      (Array.isArray(fit[g[0]]) ? fit[g[0]] : []).forEach(function (f) {
        var names = (f && Array.isArray(f.ingredients) ? f.ingredients : []).filter(function (n) { return typeof n === 'string' && n.trim(); });
        var lead = names.length ? '<b>' + names.slice(0, 4).map(esc).join(', ') + (names.length > 4 ? '…' : '') + '</b>: ' : '';
        html += '<div class="ai-label-card__finding">' + g[1] + ' ' + lead + esc((f && f.reason_vi) || '') + '</div>';
      });
    });
    var st = states[currentId] || null;
    if (missing || st) {
      var pressed = st ? !!st.sensitive : !!profile.sensitive;
      html += '<div class="ai-label-card__muted">Bạn chọn loại da để Syna đánh giá chính xác hơn:</div>'
        + '<div class="ai-label-card__quick">'
        + [['dau', 'Da dầu'], ['kho', 'Da khô'], ['hon_hop', 'Hỗn hợp'], ['thuong', 'Thường']].map(function (p) {
          return '<button type="button" class="ai-label-card__btn" data-ls-action="skin" data-ls-skin="' + p[0] + '" aria-pressed="' + (st && st.skin_type === p[0] ? 'true' : 'false') + '">' + esc(p[1]) + '</button>';
        }).join('')
        + '<button type="button" class="ai-label-card__btn ai-label-card__btn--toggle" data-ls-sensitive aria-pressed="'
        + (pressed ? 'true' : 'false') + '">Nhạy cảm</button></div>';
    }
    return html + '</div>';
  }

  function overlapBanner(a) {
    var list = Array.isArray(a && a.overlaps) ? a.overlaps.filter(function (o) { return o && typeof o === 'object'; }) : [];
    if (!list.length) { return ''; }
    var groups = [];
    var names = [];
    var info = true;
    list.forEach(function (o) {
      if (o.level !== 'info') { info = false; }
      var g = String(o.label_vi || '');
      if (g && groups.indexOf(g) === -1) { groups.push(g); }
      var n = String(o.cart_product_name || '') || 'sản phẩm trong giỏ';
      if (names.indexOf(n) === -1) { names.push(n); }
    });
    if (info) {
      return '<div class="ai-label-card__overlap ai-label-card__overlap--info" role="note">ℹ️ Cũng có <b>'
        + groups.map(esc).join('</b>, <b>') + '</b> như <b>' + names.map(esc).join('</b>, <b>')
        + '</b> trong giỏ. Sản phẩm rửa trôi nên ít kích ứng hơn; nếu da khô rát, hãy dùng xen kẽ.</div>';
    }
    return '<div class="ai-label-card__overlap" role="note">⚠️ Trùng hoạt chất <b>'
      + groups.map(esc).join('</b>, <b>') + '</b> với <b>' + names.map(esc).join('</b>, <b>')
      + '</b> trong giỏ. Dùng cả hai dễ khô, kích ứng: nếu mua, đừng dùng chung một buổi.</div>';
  }

  function renderAlternatives(result) {
    var alts = Array.isArray(result.alternatives) ? result.alternatives : [];
    var warnings = Array.isArray(result.warnings) ? result.warnings : [];
    if (!alts.length || warnings.indexOf('graph_degraded') !== -1) { return ''; }
    var kind = result.alternatives_kind;
    var mapped = alts.map(function (a) {
      var params = Array.isArray(a.reason_params) ? a.reason_params.filter(function (x) { return typeof x === 'string' && x.trim(); }) : [];
      var summary = kind === 'similar_formula' && params.length ? 'Cùng hoạt chất: ' + params.join(', ') : (ALT_REASON[a.reason_code] || '');
      return {
        id: a.id, name: a.name, brand: a.brand || '', price: a.price, image_url: a.image_url, detail_url: safeUrl(a.url),
        summary: summary
      };
    });
    var title = 'Gợi ý thay thế dịu nhẹ hơn';
    if (kind === 'same_use') {
      var skin = SKIN_LABELS[(result.skin_fit && result.skin_fit.profile && result.skin_fit.profile.skin_type) || ''];
      title = skin ? 'Cùng công dụng, hợp ' + skin.toLowerCase() : 'Cùng công dụng';
    } else if (kind === 'similar_formula') {
      title = 'Shop chưa bán món này, đây là các món có thành phần gần giống nhất';
    }
    var cards = '';
    if (typeof deps.renderProductCards === 'function') {
      var rendered = deps.renderProductCards(mapped) || [];
      cards = '<div class="ai-chat-widget__product-group">' + rendered.map(function (html, i) {
        var banner = overlapBanner(alts[i]);
        // bọc chung một khối để dải cảnh báo dính liền thẻ của nó (lưới cha có gap 10px)
        return banner ? '<div class="ai-label-card__altwrap">' + banner + html + '</div>' : html;
      }).join('') + '</div>';
    } else {
      cards = mapped.map(function (p, i) {
        return '<div class="ai-label-card__alt">' + overlapBanner(alts[i]) + link(p.detail_url, p.name || 'Sản phẩm', 'ai-label-card__cartlink')
          + (p.summary ? '<div class="ai-label-card__muted">' + esc(p.summary) + '</div>' : '') + '</div>';
      }).join('');
    }
    return '<div class="ai-label-card__block ai-label-card__alts"><div class="ai-label-card__title">' + esc(title) + '</div>' + cards + '</div>';
  }

  function renderFollowUps(result) {
    var chips = followUpTexts(result).map(function (t) {
      return '<button type="button" class="ai-label-card__chipbtn" data-ls-action="followup" data-ls-text-value="' + esc(t) + '">' + esc(t) + '</button>';
    }).join('');
    var buttons = actionButtons(result).map(function (b) {
      var dis = b.disabled ? ' disabled' : '';
      if (b.action === 'cart') {
        // không có data-ls-action: trình xử lý [data-ai-add-cart] của widget nhận click
        return '<button type="button" class="ai-label-card__chipbtn" data-ai-add-cart="' + esc(b.productId) + '"' + dis + '>' + esc(b.label) + '</button>';
      }
      return '<button type="button" class="ai-label-card__chipbtn" data-ls-action="' + b.action + '"' + dis + '>' + esc(b.label) + '</button>';
    }).join('');
    if (!chips && !buttons) { return ''; }
    return '<div class="ai-label-card__followups ai-label-card__actions">' + chips + buttons + '</div>';
  }

  function renderCard(result, msgId, state) {
    if (!result || typeof result !== 'object') { return ''; }
    var id = msgId == null ? '' : String(msgId);
    currentId = id;
    if (id) { results[id] = result; if (state && typeof state === 'object') { states[id] = state; } }
    var status = result.status || 'ok';
    var root = function (inner, extra) {
      return '<div class="ai-label-card' + (extra ? ' ' + extra : '') + '" data-ls-card data-ls-msg="' + esc(id) + '">' + inner + '</div>';
    };
    if (status === 'not_label') {
      return root('<div class="ai-label-card__title">Mẹo chụp để Syna đọc được</div>' + renderTips() + renderPasteBox(result, false, true), 'ai-label-card--note');
    }
    if (status === 'out_of_scope') {
      return root(renderHeader(result), 'ai-label-card--note');
    }
    if (status === 'vision_unavailable' || status === 'unreadable') {
      var partialText = status === 'unreadable' && result.ingredients && result.ingredients.raw_text;
      return root((partialText ? '<p>Phần chữ đọc được: ' + esc(partialText) + '</p>' : '') + renderPasteBox(result, false, true), 'ai-label-card--note');
    }
    if (status !== 'ok') { return ''; }

    var warnings = Array.isArray(result.warnings) ? result.warnings : [];
    var low = warnings.indexOf('low_recognition') !== -1;
    var html = '';
    if (low) {
      html += '<div class="ai-label-card__warn">⚠️ Kết quả có thể thiếu. Bạn kiểm tra và sửa danh sách bên dưới nếu cần.</div>';
    }
    html += renderHeader(result) + renderIngredients(result, low) + renderConflicts(result);
    if (warnings.indexOf('cart_empty') !== -1) {
      html += '<div class="ai-label-card__muted">Giỏ hàng đang trống nên Syna chưa kiểm tra xung đột.</div>';
    }
    html += renderSkinFit(result) + renderAlternatives(result) + renderFollowUps(result)
      + '<div class="ai-label-card__disclaimer">' + esc(DISCLAIMER) + '</div>';
    return root(html);
  }

  function thumbHtml(msgId) {
    var url = thumbs[String(msgId)];
    if (!url) {
      // Ảnh không bao giờ được lưu: tải lại trang/hội thoại thì chỉ còn ghi chú này
      return '<div class="ai-label-card__thumb ai-label-card__thumb--gone" role="img" aria-label="Ảnh nhãn không được lưu">📷 Ảnh không được lưu để bảo vệ riêng tư</div>';
    }
    return '<img class="ai-label-card__thumb" src="' + esc(url) + '" alt="Ảnh nhãn sản phẩm">';
  }

  // ------------------------------------------------------------------ browser wiring

  function compressImage(file, maxBytes) {
    return new Promise(function (resolve, reject) {
      var objectUrl = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        try {
          var size = computeTargetSize(img.naturalWidth || img.width, img.naturalHeight || img.height, 1600);
          var canvas = document.createElement('canvas');
          canvas.width = size.width;
          canvas.height = size.height;
          var ctx = canvas.getContext('2d');
          ctx.fillStyle = '#fff';
          ctx.fillRect(0, 0, size.width, size.height);
          ctx.drawImage(img, 0, 0, size.width, size.height);
          var qualities = [0.85, 0.7, 0.55];
          var attempt = function (i) {
            if (i >= qualities.length) { reject({ code: 'too_large' }); return; }
            canvas.toBlob(function (blob) {
              if (!blob) { reject({ code: 'unavailable' }); return; }
              if (blob.size <= maxBytes) { resolve(blob); return; }
              attempt(i + 1);
            }, 'image/jpeg', qualities[i]);
          };
          attempt(0);
        } catch (e) {
          reject({ code: 'unavailable' });
        } finally {
          URL.revokeObjectURL(objectUrl);
        }
      };
      img.onerror = function () { URL.revokeObjectURL(objectUrl); reject({ code: 'unavailable' }); };
      img.src = objectUrl;
    });
  }

  function toFormData(fields, blob) {
    var fd = new FormData();
    Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
    if (blob) { fd.append('image', blob, 'label.jpg'); }
    return fd;
  }

  function init(opts) {
    opts = opts || {};
    var widget = opts.widget;
    if (!widget || !opts.endpoint || typeof opts.addMessage !== 'function') { return; }
    deps.escapeHtml = opts.escapeHtml || null;
    deps.renderProductCards = opts.renderProductCards || null;
    deps.role = opts.role || 'guest';
    deps.loginUrl = opts.loginUrl || 'index.php?auth=login';
    var m = String(opts.endpoint).match(/^(https?:\/\/.*?\/)index\.php/i);
    deps.baseUrl = m ? m[1] : '';

    var form = opts.form || widget;
    var btn = form.querySelector('[data-ai-label-btn]');
    var input = form.querySelector('[data-ai-label-input]');
    var busy = false;

    var setBusy = function (value) {
      busy = value;
      if (btn) { btn.disabled = value; }
    };
    var convId = function () {
      return opts.isLoggedIn && typeof opts.getConversationId === 'function' ? (opts.getConversationId() || '') : '';
    };
    var say = function (text) { opts.addMessage({ role: 'assistant', content: text }); };
    var uid = function (p) { return p + Date.now() + '-' + Math.floor(Math.random() * 1e6); };

    var post = function (fields, blob, messageId) {
      if (messageId) { fields.scan_message_id = messageId; }
      var ctl = typeof AbortController !== 'undefined' ? new AbortController() : null;
      var timer = setTimeout(function () { if (ctl) { ctl.abort(); } }, 30000);
      return fetch(opts.endpoint, {
        method: 'POST', body: toFormData(fields, blob), credentials: 'same-origin', signal: ctl ? ctl.signal : undefined
      }).then(function (res) {
        return res.json().catch(function () {
          // nginx trả 413 không phải JSON khi ảnh vượt giới hạn dung lượng
          return res.status === 413 ? { ok: false, code: 'too_large' } : null;
        });
      })
        .catch(function () { return null; })
        .then(function (json) { clearTimeout(timer); return json; });
    };

    var toMessage = function (json, id, state) {
      if (json && json.ok === true && json.result && typeof json.result === 'object') {
        var msg = { role: 'assistant', content: String(json.result.summary_vi || 'Syna đã đọc xong bảng thành phần.'), labelScan: json.result, id: id };
        if (state) { msg.labelScanState = state; }
        return msg;
      }
      var failed = { role: 'assistant', content: errorText(json && json.code, json && json.message_vi), id: id };
      if (!json || json.code === 'unavailable') {
        // lời nhắn nhắc dán thành phần -> hiện luôn ô dán
        failed.labelScan = { status: 'vision_unavailable', product: {}, ingredients: {} };
      }
      return failed;
    };

    var rerunOverride = function (card, msgId, result, skin, sensitive) {
      var text = ingredientsTextFor(result);
      if (text.length < TEXT_MIN) {
        say('Để đổi loại da, bạn gửi lại ảnh bảng thành phần giúp Syna nhé.');
        return;
      }
      var payload = buildQuickPickPayload(result, skin, sensitive, opts.csrf, convId());
      setBusy(true);
      card.classList.add('is-busy');
      post(payload, null, msgId).then(function (json) {
        if (json && json.ok === true && json.result) {
          states[msgId] = { skin_type: skin || null, sensitive: !!sensitive };
          opts.replaceMessage(msgId, toMessage(json, msgId, states[msgId]));
        } else {
          say(errorText(json && json.code, json && json.message_vi)); // giữ nguyên thẻ cũ
        }
      }).catch(function () { say(ERROR_TEXT.unavailable); })
        .then(function () { card.classList.remove('is-busy'); setBusy(false); });
    };

    var withTyping = function (run) {
      var typingId = uid('ls-t-');
      var resultId = uid('ls-a-');
      opts.addMessage({ role: 'assistant', content: '...', typing: true, typingText: 'Syna đang đọc nhãn…', id: typingId });
      return run(resultId).then(function (json) {
        opts.replaceMessage(typingId, toMessage(json, resultId));
      });
    };

    var rememberThumb = function (id, blob) {
      thumbs[id] = URL.createObjectURL(blob);
      thumbOrder.push(id);
      while (thumbOrder.length > 3) {
        var old = thumbOrder.shift();
        try { URL.revokeObjectURL(thumbs[old]); } catch (e) { /* ignore */ }
        delete thumbs[old];
      }
    };

    var scanFile = function (file) {
      if (busy || !file) { return; }
      if (!isAllowedMime(file.type)) { say(ERROR_TEXT.bad_type); return; }
      setBusy(true);
      compressImage(file, 4 * 1024 * 1024).then(function (blob) {
        var userId = uid('ls-u-');
        rememberThumb(userId, blob);
        opts.addMessage({ role: 'user', content: '📷 Ảnh nhãn sản phẩm', id: userId, labelThumb: true });
        return withTyping(function (id) { return post(buildImagePayload(blob, opts.csrf, convId()), blob, id); });
      }).catch(function (err) {
        say(err && err.code === 'too_large' ? ERROR_TEXT.too_large : ERROR_TEXT.unavailable);
      }).then(function () { setBusy(false); });
    };

    if (btn && input) {
      btn.addEventListener('click', function () { if (!busy) { input.click(); } });
      input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        input.value = '';
        scanFile(file);
      });
    }

    widget.addEventListener('click', function (event) {
      var target = event.target && event.target.closest ? event.target.closest('[data-ls-action],[data-ls-sensitive]') : null;
      if (!target) { return; }
      var card = target.closest('[data-ls-card]');
      if (!card) { return; }
      var msgId = card.getAttribute('data-ls-msg') || '';
      var result = results[msgId];
      var action = target.getAttribute('data-ls-action');

      if (action === 'followup') {
        if (typeof opts.sendMessage === 'function') { opts.sendMessage(target.getAttribute('data-ls-text-value') || ''); }
        return;
      }
      if (result && (action === 'variant' || action === 'pick-line')) {
        var next = action === 'variant'
          ? applyVariant(result, target.getAttribute('data-ls-variant-id'))
          : applyCandidate(result, target.getAttribute('data-ls-index'));
        if (next === result) { return; }
        results[msgId] = next;
        if (typeof opts.patchMessage === 'function') {
          opts.patchMessage(msgId, { labelScan: next });
        } else if (typeof opts.replaceMessage === 'function') {
          var msg = { role: 'assistant', content: String(next.summary_vi || 'Syna đã đọc xong bảng thành phần.'), labelScan: next, id: msgId };
          if (states[msgId]) { msg.labelScanState = states[msgId]; }
          opts.replaceMessage(msgId, msg);
        }
        return;
      }
      if (result && (action === 'buy' || action === 'routine' || action === 'details' || action === 'similar')) {
        var btn = null;
        actionButtons(result).forEach(function (b) { if (b.action === action) { btn = b; } });
        if (!btn || btn.disabled) { return; }
        var decision = action === 'buy' ? buyDecision(deps.role) : 'send';
        if (decision === 'send') {
          if (typeof opts.sendMessage === 'function') { opts.sendMessage(btn.text); }
        } else if (!card.querySelector('[data-ls-login-note]')) {
          var note = decision === 'login'
            ? esc(LOGIN_NOTE) + ' <a href="' + esc(safeUrl(deps.loginUrl) || 'index.php?auth=login') + '">Đăng nhập</a>'
            : esc(STAFF_NOTE);
          var actionsEl = card.querySelector('.ai-label-card__actions');
          var noteHtml = '<div class="ai-label-card__note" role="note" data-ls-login-note>' + note + '</div>';
          if (actionsEl && actionsEl.insertAdjacentHTML) { actionsEl.insertAdjacentHTML('afterend', noteHtml); }
          else { card.insertAdjacentHTML('beforeend', noteHtml); }
        }
        return;
      }
      if (action === 'edit-toggle') {
        var box = card.querySelector('[data-ls-edit]');
        if (box) { box.hidden = !box.hidden; editOpen[msgId] = !box.hidden; }
        return;
      }
      if (!result || busy) { return; }
      var profile = (result.skin_fit && result.skin_fit.profile) || {};
      var cur = states[msgId] || { skin_type: null, sensitive: !!profile.sensitive };

      if (target.hasAttribute('data-ls-sensitive')) {
        rerunOverride(card, msgId, result, cur.skin_type, !cur.sensitive);
        return;
      }
      if (action === 'reanalyze') {
        var ta = card.querySelector('[data-ls-text]');
        var text = ta ? String(ta.value || '').trim() : '';
        if (text.length < TEXT_MIN || text.length > TEXT_MAX) { say(ERROR_TEXT.bad_text); return; }
        setBusy(true);
        withTyping(function (id) { return post(buildEditPayload(result, text, opts.csrf, convId()), null, id); })
          .then(function () { delete drafts[msgId]; delete editOpen[msgId]; })
          .catch(function () { say(ERROR_TEXT.unavailable); })
          .then(function () { setBusy(false); });
        return;
      }
      if (action === 'skin') {
        rerunOverride(card, msgId, result, target.getAttribute('data-ls-skin'), cur.sensitive);
      }
    });

    widget.addEventListener('input', function (event) {
      var ta = event.target && event.target.closest ? event.target.closest('[data-ls-text]') : null;
      var card = ta && ta.closest('[data-ls-card]');
      if (card) { drafts[card.getAttribute('data-ls-msg') || ''] = String(ta.value || ''); }
    });

    global.addEventListener && global.addEventListener('pagehide', function () {
      Object.keys(thumbs).forEach(function (k) { try { URL.revokeObjectURL(thumbs[k]); } catch (e) { /* ignore */ } });
    });
  }

  global.SkinSyntaxLabelScan = {
    init: init,
    renderCard: renderCard,
    thumbHtml: thumbHtml,
    _test: {
      computeTargetSize: computeTargetSize,
      isAllowedMime: isAllowedMime,
      safeUrl: safeUrl,
      verdictEmoji: verdictEmoji,
      scheduleText: scheduleText,
      buildEditPayload: buildEditPayload,
      buildQuickPickPayload: buildQuickPickPayload,
      followUpTexts: followUpTexts,
      actionButtons: actionButtons,
      buyDecision: buyDecision,
      applyVariant: applyVariant,
      applyCandidate: applyCandidate,
      typeLabel: typeLabel,
      ingredientsTextFor: ingredientsTextFor,
      errorText: errorText,
      renderCard: renderCard
    }
  };
})(typeof window !== 'undefined' ? window : this);
