// Trang admin "Xung đột thành phần": bảng luật + modal thêm/sửa. Mọi chuỗi từ server đi qua textContent.
(function () {
  'use strict';
  var app = document.getElementById('conflictRulesApp');
  if (!app) return;

  var API = app.dataset.api;
  var CSRF = app.dataset.csrf;
  var data = null;
  try { data = JSON.parse(app.dataset.rules || 'null'); } catch (e) { data = null; }
  if (!data) return;

  var SEV = { high: 'Cao', medium: 'Trung bình', low: 'Thấp' };
  var TIM = { same_routine: 'Cùng ngày', same_session: 'Cùng buổi', ok_alternate_days: 'Ngày xen kẽ chấp nhận được' };
  var EVI = { strong: 'Mạnh', moderate: 'Vừa', limited: 'Hạn chế' };
  var MAX_SIDE = 20;   // khớp giới hạn của API: tối đa 20 mục mỗi vế
  var FIELDS = ['rule_id', 'a', 'b', 'severity', 'timing', 'evidence', 'advice_vi', 'source', 'pairs'];

  var $ = function (id) { return document.getElementById(id); };
  var tbody = app.querySelector('#crTable tbody');
  var form = $('crForm');
  var modalEl = $('crModal');
  var modal = null;
  var editingId = null;
  var picks = { a: new Set(), b: new Set() };

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined && text !== null) n.textContent = String(text);
    return n;
  }
  function badge(text, cls) { return el('span', 'badge ' + cls, text); }
  function sideText(v) { return (Array.isArray(v) ? v : []).join(', '); }

  function notice(msg, kind) {
    var box = $('crAlert');
    box.className = 'alert alert-' + kind;
    box.textContent = msg;
  }

  function applyMessage(res) {
    var ap = (res && res.apply) || {};
    var parts = [];
    if (typeof res.pairs === 'number') parts.push('Luật sinh ra ' + res.pairs + ' cặp xung đột.');
    if (ap.synced === false) {
      parts.push('Chưa đồng bộ được sang đồ thị' + (ap.warning ? ': ' + ap.warning : '') + '. Luật đã lưu nhưng chưa có hiệu lực đầy đủ.');
      return { text: parts.join(' '), kind: 'warning' };
    }
    return { text: (parts.concat(['Đã lưu và áp dụng.'])).join(' '), kind: 'success' };
  }

  function post(payload) {
    payload.csrf = CSRF;
    return fetch(API, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': CSRF },
      body: JSON.stringify(payload)
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (body) { return { status: r.status, body: body }; });
    });
  }

  function render() {
    tbody.textContent = '';
    var rows = [];
    (data.base_rules || []).forEach(function (r) { rows.push({ r: r, base: true }); });
    (data.custom_rules || []).forEach(function (r) { rows.push({ r: r, base: false }); });
    if (!rows.length) {
      var tr0 = el('tr');
      var td0 = el('td', 'text-center text-muted py-4', 'Chưa có luật nào.');
      td0.colSpan = 8;
      tr0.appendChild(td0);
      tbody.appendChild(tr0);
      return;
    }
    rows.forEach(function (x) {
      var r = x.r;
      var tr = el('tr');
      var idCell = el('td');
      idCell.appendChild(el('code', '', x.base ? r.id : r.rule_id));
      if (x.base) idCell.appendChild(document.createTextNode(' ')), idCell.appendChild(badge('Gốc', 'bg-secondary'));
      tr.appendChild(idCell);
      var ta = el('td', 'small', sideText(r.a)); ta.style.maxWidth = '220px'; tr.appendChild(ta);
      var tb = el('td', 'small', sideText(r.b)); tb.style.maxWidth = '220px'; tr.appendChild(tb);
      tr.appendChild(el('td', '', SEV[r.severity] || r.severity));
      tr.appendChild(el('td', '', TIM[r.timing] || r.timing));
      tr.appendChild(el('td', '', EVI[r.evidence] || r.evidence));
      var st = el('td');
      if (x.base) st.appendChild(badge('Luôn bật', 'bg-light text-dark border'));
      else st.appendChild(r.enabled ? badge('Đang bật', 'bg-success') : badge('Đã tắt', 'bg-secondary'));
      tr.appendChild(st);
      var act = el('td', 'text-end text-nowrap');
      if (!x.base) {
        var be = el('button', 'btn btn-sm btn-outline-primary me-1', 'Sửa'); be.type = 'button';
        be.addEventListener('click', function () { openForm(r); });
        var bt = el('button', 'btn btn-sm btn-outline-secondary me-1', r.enabled ? 'Tắt' : 'Bật'); bt.type = 'button';
        bt.addEventListener('click', function () { toggle(r); });
        var bd = el('button', 'btn btn-sm btn-outline-danger', 'Xóa'); bd.type = 'button';
        bd.addEventListener('click', function () { remove(r); });
        act.appendChild(be); act.appendChild(bt); act.appendChild(bd);
      } else {
        act.appendChild(el('span', 'text-muted small', 'Chỉ xem'));
      }
      tr.appendChild(act);
      tbody.appendChild(tr);
    });
  }

  function refresh(body) {
    // Sau mỗi thay đổi tải lại trang để lấy dữ liệu mới nhất từ AI service, giữ thông báo qua sessionStorage.
    try { sessionStorage.setItem('crNotice', JSON.stringify(body)); } catch (e) { /* bỏ qua */ }
    window.location.reload();
  }

  // Lỗi không do dữ liệu nhập (timeout, mạng, 5xx, 404): luật có thể đã được lưu, nên tải lại danh sách.
  function reloadAfterError(msg) {
    refresh({ text: msg + ' Có thể đã lưu, đã tải lại danh sách.', kind: 'warning' });
  }
  function isValidation(res) {
    return (res.status === 422 || res.status === 409) && res.body && res.body.errors;
  }

  function toggle(r) {
    post({ op: 'update', rule_id: r.rule_id, enabled: !r.enabled }).then(function (res) {
      if (res.status === 200) return refresh(applyMessage(res.body));
      if (res.status === 403) return notice(errorText(res), 'danger');
      reloadAfterError(errorText(res));
    }).catch(function () { reloadAfterError('Không kết nối được máy chủ.'); });
  }

  function remove(r) {
    if (!window.confirm('Xóa luật "' + r.rule_id + '"? Hành động này không thể hoàn tác.')) return;
    post({ op: 'delete', rule_id: r.rule_id }).then(function (res) {
      if (res.status === 200) return refresh(applyMessage(res.body));
      if (res.status === 403) return notice(errorText(res), 'danger');
      reloadAfterError(errorText(res));
    }).catch(function () { reloadAfterError('Không kết nối được máy chủ.'); });
  }

  function errorText(res) {
    var b = res.body || {};
    if (res.status === 403) return 'Phiên làm việc không hợp lệ hoặc không đủ quyền. Vui lòng tải lại trang.';
    if (res.status === 404) return 'Luật không còn tồn tại.';
    if (res.status === 503 || res.status === 0) return 'Cơ sở dữ liệu hoặc dịch vụ AI tạm thời không khả dụng.';
    if (b.errors) return 'Dữ liệu chưa hợp lệ, xem các trường được đánh dấu.';
    return 'Không lưu được (mã ' + res.status + ').';
  }

  // ---- bộ chọn A/B -------------------------------------------------------------------------------------
  function buildPicker(side) {
    var box = $(side === 'a' ? 'crPickA' : 'crPickB');
    box.textContent = '';
    function group(title) { var h = el('div', 'text-muted small fw-semibold mt-1', title); h.dataset.head = '1'; box.appendChild(h); }
    function item(value, label, sub, isGroup) {
      var lab = el('label', 'd-flex align-items-start gap-2 small py-1 cr-opt');
      var cb = document.createElement('input');
      cb.type = 'checkbox'; cb.className = 'form-check-input mt-1'; cb.value = value;
      cb.checked = picks[side].has(value);
      cb.addEventListener('change', function () {
        if (cb.checked && picks[side].size >= MAX_SIDE) {
          cb.checked = false;
          var fe = $('crFormError'); fe.textContent = 'Mỗi vế tối đa ' + MAX_SIDE + ' mục.'; fe.classList.remove('d-none');
          return;
        }
        cb.checked ? picks[side].add(value) : picks[side].delete(value);
      });
      var span = el('span');
      span.appendChild(el('span', isGroup ? 'fw-semibold' : '', label));
      if (sub) span.appendChild(el('span', 'text-muted ms-1', sub));
      lab.appendChild(cb); lab.appendChild(span);
      lab.dataset.q = (value + ' ' + label + ' ' + (sub || '')).toLowerCase();
      box.appendChild(lab);
    }
    group('Nhóm hoạt chất');
    (data.groups || []).forEach(function (g) { item(g.name, g.name, '(' + (g.keys || []).length + ' hoạt chất)', true); });
    group('Hoạt chất');
    (data.ingredients || []).forEach(function (i) { item(i.key, i.name_vi || i.key, i.inci && i.inci !== i.name_vi ? i.inci : '', false); });
  }

  function filterPicker(side) {
    var q = $(side === 'a' ? 'crSearchA' : 'crSearchB').value.trim().toLowerCase();
    $(side === 'a' ? 'crPickA' : 'crPickB').querySelectorAll('.cr-opt').forEach(function (n) {
      n.classList.toggle('d-none', q !== '' && n.dataset.q.indexOf(q) === -1);
    });
  }

  // ---- form ---------------------------------------------------------------------------------------------
  function slug(s) {
    return String(s).normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D')
      .toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 40).replace(/_+$/, '');   // khớp ^custom_[a-z0-9_]{1,64}$
  }
  function genId() {
    var s = slug($('crName').value);
    return 'custom_' + (s || Date.now());
  }
  function clearErrors() {
    form.querySelectorAll('[data-err]').forEach(function (n) {
      if (n.classList.contains('invalid-feedback')) { n.textContent = ''; } else { n.classList.add('d-none'); n.textContent = ''; }
    });
    $('crName').classList.remove('is-invalid');
    $('crFormError').classList.add('d-none');
  }
  function showErrors(errors) {
    var general = [];
    Object.keys(errors).forEach(function (f) {
      var node = form.querySelector('[data-err="' + f + '"]');
      if (!node || FIELDS.indexOf(f) === -1) { general.push(f + ': ' + errors[f]); return; }
      node.textContent = String(errors[f]);
      node.classList.remove('d-none');
      if (f === 'rule_id') { $('crName').classList.add('is-invalid'); node.style.display = 'block'; }
    });
    if (general.length) { var fe = $('crFormError'); fe.textContent = general.join('; '); fe.classList.remove('d-none'); }
  }

  function openForm(rule) {
    editingId = rule ? rule.rule_id : null;
    clearErrors();
    picks.a = new Set(rule ? rule.a : []);
    picks.b = new Set(rule ? rule.b : []);
    $('crSearchA').value = ''; $('crSearchB').value = '';
    buildPicker('a'); buildPicker('b');
    $('crModalTitle').textContent = rule ? 'Sửa luật' : 'Thêm luật';
    $('crNameWrap').classList.toggle('d-none', !!rule);
    $('crIdWrap').classList.toggle('d-none', !rule);
    $('crIdRead').value = rule ? rule.rule_id : '';
    $('crName').value = '';
    $('crIdPreview').textContent = 'custom_';
    $('crEnabled').checked = rule ? !!rule.enabled : true;
    $('crSeverity').value = rule ? rule.severity : 'medium';
    $('crTiming').value = rule ? rule.timing : 'same_session';
    $('crEvidence').value = rule ? rule.evidence : 'moderate';
    $('crAdvice').value = rule ? (rule.advice_vi || '') : '';
    $('crSource').value = rule ? (rule.source || '') : '';
    if (!modal) modal = new bootstrap.Modal(modalEl);
    modal.show();
  }

  function submit(ev) {
    ev.preventDefault();
    clearErrors();
    var payload = {
      op: editingId ? 'update' : 'create',
      rule_id: editingId || genId(),
      a: Array.from(picks.a), b: Array.from(picks.b),
      severity: $('crSeverity').value, timing: $('crTiming').value, evidence: $('crEvidence').value,
      advice_vi: $('crAdvice').value.trim(), source: $('crSource').value.trim(),
      enabled: $('crEnabled').checked
    };
    var btn = $('crSave'); btn.disabled = true;
    post(payload).then(function (res) {
      btn.disabled = false;
      if (res.status === 200 || res.status === 201) { if (modal) modal.hide(); return refresh(applyMessage(res.body)); }
      if (isValidation(res)) { showErrors(res.body.errors); return; }
      if (res.status === 403) { var fe = $('crFormError'); fe.textContent = errorText(res); fe.classList.remove('d-none'); return; }
      if (modal) modal.hide();
      reloadAfterError(errorText(res));
    }).catch(function () {
      btn.disabled = false;
      if (modal) modal.hide();
      reloadAfterError('Không kết nối được máy chủ.');
    });
  }

  $('crAddBtn').addEventListener('click', function () { openForm(null); });
  $('crName').addEventListener('input', function () { $('crIdPreview').textContent = genId(); });
  $('crSearchA').addEventListener('input', function () { filterPicker('a'); });
  $('crSearchB').addEventListener('input', function () { filterPicker('b'); });
  form.addEventListener('submit', submit);

  render();
  try {
    var saved = sessionStorage.getItem('crNotice');
    if (saved) {
      sessionStorage.removeItem('crNotice');
      var n = JSON.parse(saved);
      if (n && n.text) notice(n.text, n.kind === 'warning' ? 'warning' : 'success');
    }
  } catch (e) { /* bỏ qua */ }
})();
