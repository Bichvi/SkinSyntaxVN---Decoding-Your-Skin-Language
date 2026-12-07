const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const test = require('node:test');

const source = fs.readFileSync('frontend/public/assets/js/ai-chat-label-scan.js', 'utf8');

function load() {
  const sandbox = {};
  sandbox.window = sandbox;
  vm.createContext(sandbox);
  vm.runInContext(source, sandbox);
  return sandbox.SkinSyntaxLabelScan;
}

const LS = load();
const T = LS._test;
const plain = (x) => JSON.parse(JSON.stringify(x));

function fullResult(over) {
  return Object.assign({
    status: 'ok',
    product: { name: 'Serum Retinol 0.5%', brand: 'Acme', product_type: 'serum', matched_product_id: 'SP1', match_score: 0.9, url: '/index.php?r=chitiet&id=SP1' },
    ingredients: {
      source: 'photo', total: 20, recognized: 18, raw_text: 'Aqua, Retinol, Glycerin, Niacinamide, Panthenol',
      items: [1, 2, 3, 4, 5, 6, 7, 8].map((n) => ({ key: 'k' + n, name: 'Ing' + n, name_vi: null, role: null, rank: n, highlight: true }))
    },
    conflicts: [{ cart_product_id: 'SP2', cart_product: { id: 'SP2', name: 'Toner AHA', url: '/index.php?r=chitiet&id=SP2' }, severity: 'high', timing: 'same_session', ingredients: ['retinol', 'aha'], advice_vi: 'Không dùng cùng buổi.', rule_id: 'r1', evidence: '' }],
    schedule: [{ cart_product_id: 'SP2', scan_slot: 'pm', cart_slot: 'am', kind: 'split_session', reason_vi: 'Tách buổi.' }],
    skin_fit: { verdict: 'caution', profile: { skin_type: 'dau', sensitive: true, concerns: [] }, good: [{ rule_id: 'g', reason_vi: 'Có niacinamide', ingredients: [] }], caution: [{ rule_id: 'c', reason_vi: 'Retinol mạnh', ingredients: [] }], avoid: [{ rule_id: 'a', reason_vi: 'Cồn khô', ingredients: [] }] },
    alternatives: [{ id: 'SP3', name: 'Serum dịu', price: 100000, image_url: '', url: '/index.php?r=chitiet&id=SP3', reason_code: 'gentler_fits_skin', reason_params: [] }],
    warnings: [], summary_vi: 'Tóm tắt', sunscreen_note: true, took_ms: 10
  }, over || {});
}

test('computeTargetSize: landscape, portrait, small not upscaled', () => {
  assert.deepEqual(plain(T.computeTargetSize(3200, 1600)), { width: 1600, height: 800 });
  assert.deepEqual(plain(T.computeTargetSize(1200, 4800)), { width: 400, height: 1600 });
  assert.deepEqual(plain(T.computeTargetSize(800, 600)), { width: 800, height: 600 });
  assert.deepEqual(plain(T.computeTargetSize(1600, 1600)), { width: 1600, height: 1600 });
});

test('mime whitelist', () => {
  assert.equal(T.isAllowedMime('image/jpeg'), true);
  assert.equal(T.isAllowedMime('image/png'), true);
  assert.equal(T.isAllowedMime('image/webp'), true);
  assert.equal(T.isAllowedMime('image/gif'), false);
  assert.equal(T.isAllowedMime('application/pdf'), false);
  assert.equal(T.isAllowedMime(''), false);
});

test('outside cosmetics does not open INCI input; partial text is shown escaped', () => {
  const outside = LS.renderCard(fullResult({status:'out_of_scope'}), 'outside');
  assert.equal(outside.includes('data-ls-text'), false);
  const partial = LS.renderCard(fullResult({status:'unreadable',ingredients:{raw_text:'Water, <unknown>'}}), 'partial');
  assert.match(partial, /Phần chữ đọc được/);
  assert.match(partial, /Water, &lt;unknown&gt;/);
  assert.match(partial, /data-ls-text/);
});

test('renderCard: full result has every block', () => {
  const html = LS.renderCard(fullResult(), 'm1');
  assert.match(html, /data-ls-msg="m1"/);
  assert.match(html, /Serum Retinol 0\.5%/);
  assert.match(html, /Có bán tại shop/);
  assert.match(html, /Đã đọc 20 thành phần/);
  assert.equal((html.match(/ai-label-card__chip"/g) || []).length, 6);
  assert.match(html, /<details class="ai-label-card__all">/);
  assert.match(html, /Sửa nếu đọc sai/);
  assert.match(html, /data-ls-edit hidden/);
  assert.match(html, /🔴/);
  assert.match(html, /Toner AHA/);
  assert.match(html, /Không dùng cùng buổi\./);
  assert.match(html, /Serum Retinol 0\.5% buổi tối · Toner AHA buổi sáng/);
  assert.match(html, /kem chống nắng/);
  assert.match(html, /🟡 Cần lưu ý/);
  assert.match(html, /Da dầu, nhạy cảm/);
  assert.match(html, /✅ Có niacinamide/);
  assert.match(html, /⚠️ Retinol mạnh/);
  assert.match(html, /⛔ Cồn khô/);
  assert.match(html, /Serum dịu/);
  assert.match(html, /Dùng Serum Retinol 0\.5% chung với Toner AHA được không\?/);
  assert.match(T.actionButtons(fullResult())[0].text, /Xếp routine sáng\/tối có Serum Retinol 0\.5% \(mã SP SP1\) cho da của mình/);
  assert.match(html, /Kết quả tham khảo, không thay thế tư vấn da liễu/);
  assert.doesNotMatch(html, /data-ls-action="skin"/);
});

test('renderCard: matched shop product gets one add-to-cart button handled by the widget', () => {
  const html = LS.renderCard(fullResult(), 'm1b');
  assert.match(html, /<button type="button"[^>]*data-ai-add-cart="SP1"/);
  assert.equal((html.match(/data-ai-add-cart=/g) || []).length, 1);
  assert.doesNotMatch(html, /ai-label-card__addcart/);
  assert.doesNotMatch(html, /<button[^>]*data-ai-add-cart[^>]*data-ls-action/);
  assert.doesNotMatch(html, /<button[^>]*data-ls-action[^>]*data-ai-add-cart/);
  assert.match(html, /Thêm vào giỏ/);
});

test('renderCard: no add-to-cart button without a matched id or a safe url', () => {
  const noId = fullResult();
  noId.product = Object.assign({}, noId.product, { matched_product_id: null });
  assert.doesNotMatch(LS.renderCard(noId, 'm1c'), /data-ai-add-cart="/);
  const badUrl = fullResult();
  badUrl.product = Object.assign({}, badUrl.product, { url: 'javascript:alert(1)' });
  assert.doesNotMatch(LS.renderCard(badUrl, 'm1d'), /data-ai-add-cart="/);
  const evilId = fullResult();
  evilId.product = Object.assign({}, evilId.product, { matched_product_id: '"><img src=x onerror=alert(1)>' });
  const html = LS.renderCard(evilId, 'm1e');
  assert.equal(html.includes('<img src=x'), false);
});

test('renderCard: minimal result hides empty blocks', () => {
  const html = LS.renderCard({
    status: 'ok', product: { name: '', brand: '', product_type: 'other', matched_product_id: null, match_score: null },
    ingredients: { source: 'photo', total: 0, recognized: 0, items: [], raw_text: '' },
    conflicts: [], schedule: [], skin_fit: { verdict: 'unknown', profile: { skin_type: null, sensitive: false, concerns: [] }, good: [], caution: [], avoid: [] },
    alternatives: [], warnings: [], summary_vi: 'x', sunscreen_note: false, took_ms: 1
  }, 'm2');
  assert.doesNotMatch(html, /ai-label-card__head/);
  assert.doesNotMatch(html, /ai-label-card__ing/);
  assert.doesNotMatch(html, /ai-label-card__conflicts/);
  assert.doesNotMatch(html, /ai-label-card__fit/);
  assert.doesNotMatch(html, /ai-label-card__alts/);
  assert.match(html, /Kết quả tham khảo/);
});

test('renderCard escapes <script> in name, advice and reason', () => {
  const evil = '<script>alert(1)</script>';
  const r = fullResult();
  r.product.name = evil;
  r.conflicts[0].advice_vi = evil;
  r.conflicts[0].cart_product.name = evil;
  r.skin_fit.caution[0].reason_vi = evil;
  r.ingredients.items[0].name = evil;
  r.ingredients.raw_text = evil;
  const html = LS.renderCard(r, 'm3');
  assert.equal(html.includes('<script>'), false);
  assert.match(html, /&lt;script&gt;/);
});

test('javascript: and protocol-relative urls are not linked', () => {
  const r = fullResult();
  r.product.url = 'javascript:alert(1)';
  r.conflicts[0].cart_product.url = '//evil.example/x';
  const html = LS.renderCard(r, 'm4');
  assert.equal(html.includes('javascript:'), false);
  assert.equal(html.includes('//evil.example'), false);
  assert.doesNotMatch(html, /Có bán tại shop/);
  assert.equal(T.safeUrl('/index.php?r=chitiet&id=1'), '/index.php?r=chitiet&id=1');
  assert.equal(T.safeUrl('index.php?r=chitiet'), 'index.php?r=chitiet');
  assert.equal(T.safeUrl('data:text/html,x'), '');
  assert.equal(T.safeUrl('http://shop.test/p/index.php?r=a', 'http://shop.test/p/'), 'http://shop.test/p/index.php?r=a');
  assert.equal(T.safeUrl('http://evil.test/', 'http://shop.test/p/'), '');
});

test('verdict emoji map', () => {
  assert.equal(T.verdictEmoji('good'), '🟢');
  assert.equal(T.verdictEmoji('caution'), '🟡');
  assert.equal(T.verdictEmoji('avoid'), '🔴');
  assert.equal(T.verdictEmoji('neutral'), '⚪');
  assert.equal(T.verdictEmoji('unknown'), '⚪');
  assert.equal(T.verdictEmoji('bogus'), '⚪');
});

test('schedule kinds wording', () => {
  assert.equal(T.scheduleText({ kind: 'split_session', scan_slot: 'am', cart_slot: 'pm' }, 'A', 'B'), 'A buổi sáng · B buổi tối');
  assert.match(T.scheduleText({ kind: 'alternate_nights' }, 'A', 'B'), /xen kẽ các tối/);
  assert.match(T.scheduleText({ kind: 'alternate_days' }, 'A', 'B'), /dùng xen kẽ ngày/);
  assert.equal(T.scheduleText({ kind: 'nope' }, 'A', 'B'), '');
});

test('not_label shows tips only, no result blocks', () => {
  const html = LS.renderCard({ status: 'not_label', summary_vi: 's', warnings: [] }, 'm5');
  assert.match(html, /ai-label-card__tips/);
  assert.match(html, /<li>/);
  assert.doesNotMatch(html, /ai-label-card__disclaimer/);
  assert.doesNotMatch(html, /ai-label-card__ing/);
  assert.match(LS.renderCard({ status: 'unreadable' }, 'm6'), /<textarea/);
});

test('vision_unavailable shows a paste textarea', () => {
  const html = LS.renderCard({ status: 'vision_unavailable', product: {}, ingredients: {} }, 'm7');
  assert.match(html, /<textarea/);
  assert.match(html, /data-ls-action="reanalyze"/);
  assert.doesNotMatch(html, /data-ls-edit hidden/);
});

test('low_recognition: warning strip and edit box open', () => {
  const html = LS.renderCard(fullResult({ warnings: ['low_recognition'] }), 'm8');
  assert.match(html, /Kết quả có thể thiếu/);
  assert.match(html, /<div class="ai-label-card__edit" data-ls-edit>/);
  assert.match(html, /<textarea[^>]*data-ls-text/);
});

test('catalog source hides the edit button and box', () => {
  const r = fullResult();
  r.ingredients.source = 'catalog';
  const html = LS.renderCard(r, 'm9');
  assert.doesNotMatch(html, /Sửa nếu đọc sai/);
  assert.doesNotMatch(html, /data-ls-edit/);
});

test('profile_missing shows quick-pick and sensitive toggle; cart_empty line', () => {
  const html = LS.renderCard(fullResult({ warnings: ['profile_missing', 'cart_empty'], conflicts: [], schedule: [] }), 'm10');
  ['dau', 'kho', 'hon_hop', 'thuong'].forEach((k) => assert.match(html, new RegExp('data-ls-skin="' + k + '"')));
  assert.match(html, /data-ls-sensitive/);
  assert.match(html, /Giỏ hàng đang trống/);
  assert.match(html, /data-ls-action="routine"/);
});

test('graph_degraded hides alternatives', () => {
  const html = LS.renderCard(fullResult({ warnings: ['graph_degraded'] }), 'm11');
  assert.doesNotMatch(html, /ai-label-card__alts/);
});

test('request builders: edit and quick-pick payloads', () => {
  const r = fullResult();
  const edit = T.buildEditPayload(r, '  Aqua, Retinol, Glycerin, Panthenol  ', 'tok', 'c1');
  assert.equal(edit.ingredients_text, 'Aqua, Retinol, Glycerin, Panthenol');
  assert.equal(edit.product_type, 'serum');
  assert.equal(edit.csrf, 'tok');
  assert.equal(edit.conversation_id, 'c1');
  assert.equal(edit.product_name, 'Serum Retinol 0.5%');
  assert.equal(T.buildEditPayload(r, 'x', 'tok', '').conversation_id, undefined);

  const quick = T.buildQuickPickPayload(r, 'kho', true, 'tok', '');
  assert.equal(quick.ingredients_text, r.ingredients.raw_text);
  assert.deepEqual(JSON.parse(quick.skin_type_override), { skin_type: 'kho', sensitive: true });
  assert.equal(quick.csrf, 'tok');
  assert.deepEqual(JSON.parse(T.buildQuickPickPayload(r, null, false, 't', '').skin_type_override), { skin_type: null, sensitive: false });
});

test('errorText prefers server message, falls back per code', () => {
  assert.equal(T.errorText('csrf', 'Hết phiên'), 'Hết phiên');
  assert.match(T.errorText('too_large', ''), /quá lớn/);
  assert.match(T.errorText('weird', ''), /tạm thời chưa đọc được ảnh/);
});

test('I2: catalog result re-run sends item names + product fields', () => {
  const r = fullResult();
  r.ingredients.source = 'catalog';
  r.ingredients.raw_text = '';
  r.ingredients.items = [{ name: 'Aqua' }, { name: 'Glycerin' }, { name: 'Niacinamide' }, { name: 'Panthenol' }];
  const p = T.buildQuickPickPayload(r, 'dau', false, 'tok', '');
  assert.equal(p.ingredients_text, 'Aqua, Glycerin, Niacinamide, Panthenol');
  assert.equal(p.product_name, 'Serum Retinol 0.5%');
  assert.equal(p.brand, 'Acme');
  assert.equal(p.product_type, 'serum');
  assert.deepEqual(JSON.parse(p.skin_type_override), { skin_type: 'dau', sensitive: false });
});

test('I3: sensitive-only payload and persisted selection render', () => {
  const r = fullResult({ warnings: ['profile_missing'] });
  const p = T.buildQuickPickPayload(r, null, true, 'tok', '');
  assert.deepEqual(JSON.parse(p.skin_type_override), { skin_type: null, sensitive: true });
  // đã chọn tay: hàng chọn vẫn hiện dù không còn profile_missing, nút đã chọn aria-pressed=true
  const html = LS.renderCard(fullResult(), 'm20', { skin_type: 'kho', sensitive: true });
  assert.match(html, /data-ls-skin="kho" aria-pressed="true"/);
  assert.match(html, /data-ls-skin="dau" aria-pressed="false"/);
  assert.match(html, /data-ls-sensitive aria-pressed="true"/);
});

test('I4: only the conflict chip remains as a follow-up text', () => {
  const texts = T.followUpTexts(fullResult());
  assert.deepEqual(plain(texts), ['Dùng Serum Retinol 0.5% chung với Toner AHA được không?']);
  assert.deepEqual(plain(T.followUpTexts(fullResult({ conflicts: [] }))), []);
  const long = fullResult();
  long.product.name = 'A'.repeat(100);
  assert.ok(T.followUpTexts(long)[0].length < 130);
});

test('M1: zero is rendered with a widget-style escaper', () => {
  const sandbox = {};
  sandbox.window = sandbox;
  vm.createContext(sandbox);
  vm.runInContext(source, sandbox);
  const ls = sandbox.SkinSyntaxLabelScan;
  // escaper kiểu widget: String(value || '')
  ls.init({ widget: { querySelector() { return null; }, addEventListener() {} }, endpoint: 'x', addMessage() {}, escapeHtml: (v) => String(v || '') });
  const r = fullResult();
  r.ingredients.recognized = 0;
  assert.match(ls.renderCard(r, 'm30'), /nhận diện được 0\)/);
});

test('M2: edit draft and open state survive re-render (state maps)', () => {
  const html = LS.renderCard(fullResult({ warnings: ['low_recognition'] }), 'm31');
  assert.match(html, /<textarea[^>]*data-ls-text/);
});

test('M6: alternative cards pass an empty brand', () => {
  const sandbox = {};
  sandbox.window = sandbox;
  vm.createContext(sandbox);
  vm.runInContext(source, sandbox);
  let seen = null;
  sandbox.SkinSyntaxLabelScan.init({ widget: { querySelector() { return null; }, addEventListener() {} }, endpoint: 'x', addMessage() {}, renderProductCards: (items) => { seen = items; return []; } });
  sandbox.SkinSyntaxLabelScan.renderCard(fullResult(), 'm32');
  assert.equal(seen[0].brand, '');
});

test('M4: widget renders labelScan content as escaped plain text', () => {
  const widget = fs.readFileSync('frontend/views/components/ai_chat_widget.php', 'utf8');
  assert.ok(widget.includes("message.labelScan ? '<p>' + escapeHtml(message.content) + '</p>' : formatMarkdown(supportContent)"));
  // và tên có markdown link chỉ là chữ trong thẻ (thẻ kết quả đã escape)
  const r = fullResult();
  r.product.name = '[x](javascript:alert(1))';
  const html = LS.renderCard(r, 'm33');
  assert.equal(/href="javascript:/.test(html), false);
  assert.equal(/<a [^>]*\[x\]/.test(html), false);
});

test('skin fit findings lead with the matched ingredient names, escaped', () => {
  const r = fullResult();
  r.skin_fit.good = [{ rule_id: 'g', reason_vi: 'Giữ ẩm tốt', ingredients: ['Glycerin'] }];
  r.skin_fit.caution = [{ rule_id: 'c', reason_vi: 'Có thể kích ứng', ingredients: ['A', 'B', 'C', 'D', 'E', '<i>x</i>'] }];
  r.skin_fit.avoid = [{ rule_id: 'a', reason_vi: 'Cồn khô', ingredients: [] }];
  const html = LS.renderCard(r, 'mfit');
  assert.match(html, /✅ <b>Glycerin<\/b>: Giữ ẩm tốt/);
  assert.match(html, /⚠️ <b>A, B, C, D…<\/b>: Có thể kích ứng/);
  assert.match(html, /⛔ Cồn khô/);
  r.skin_fit.good = [{ rule_id: 'g', reason_vi: 'ok', ingredients: ['<script>alert(1)</script>'] }];
  const evil = LS.renderCard(r, 'mfit2');
  assert.equal(evil.includes('<script>'), false);
  assert.match(evil, /<b>&lt;script&gt;/);
});

function renderWithAlts(alts, withCards) {
  const sandbox = {};
  sandbox.window = sandbox;
  vm.createContext(sandbox);
  vm.runInContext(source, sandbox);
  const deps = { widget: { querySelector() { return null; }, addEventListener() {} }, endpoint: 'x', addMessage() {} };
  if (withCards) { deps.renderProductCards = (items) => items.map((p) => '<div class="card">' + p.name + '</div>'); }
  sandbox.SkinSyntaxLabelScan.init(deps);
  return sandbox.SkinSyntaxLabelScan.renderCard(fullResult({ alternatives: alts }), 'm40');
}

const altBase = { id: 'SP3', name: 'Serum dịu', price: 1, image_url: '', url: '/index.php?r=chitiet&id=SP3', reason_code: 'no_cart_conflict', reason_params: [] };

for (const withCards of [true, false]) {
  test('overlap banner rendered with group label and cart name (cards=' + withCards + ')', () => {
    const html = renderWithAlts([{ ...altBase, overlaps: [{ group: 'retinoids', label_vi: 'retinoid', cart_product_id: '5', cart_product_name: 'Obagi Retinol' }] }], withCards);
    assert.match(html, /class="ai-label-card__overlap" role="note"/);
    assert.match(html, /Trùng hoạt chất <b>retinoid<\/b> với <b>Obagi Retinol<\/b> trong giỏ/);
    assert.ok(html.indexOf('ai-label-card__overlap') < html.indexOf('Serum dịu'));
  });

  test('info-level overlaps render the yellow wash-off notice (cards=' + withCards + ')', () => {
    const html = renderWithAlts([{ ...altBase, overlaps: [{ group: 'retinoids', label_vi: 'retinoid', cart_product_id: '5', cart_product_name: 'Sữa rửa mặt <b>x</b>', level: 'info' }] }], withCards);
    assert.match(html, /class="ai-label-card__overlap ai-label-card__overlap--info" role="note"/);
    assert.match(html, /Cũng có <b>retinoid<\/b> như <b>Sữa rửa mặt &lt;b&gt;x&lt;\/b&gt;<\/b> trong giỏ\. Sản phẩm rửa trôi nên ít kích ứng hơn/);
    assert.equal(html.includes('Trùng hoạt chất'), false);
  });

  test('a single warn overlap keeps the red banner (cards=' + withCards + ')', () => {
    const html = renderWithAlts([{ ...altBase, overlaps: [
      { group: 'retinoids', label_vi: 'retinoid', cart_product_id: '5', cart_product_name: 'A', level: 'info' },
      { group: 'vitamin_c', label_vi: 'vitamin C', cart_product_id: '6', cart_product_name: 'B', level: 'warn' }] }], withCards);
    assert.match(html, /class="ai-label-card__overlap" role="note"/);
    assert.equal(html.includes('overlap--info'), false);
    assert.match(html, /Trùng hoạt chất/);
  });

  test('no overlap banner when overlaps empty or missing (cards=' + withCards + ')', () => {
    assert.equal(renderWithAlts([{ ...altBase, overlaps: [] }], withCards).includes('ai-label-card__overlap'), false);
    assert.equal(renderWithAlts([{ ...altBase }], withCards).includes('ai-label-card__overlap'), false);
  });

  test('overlap banner escapes XSS and falls back for empty name (cards=' + withCards + ')', () => {
    const html = renderWithAlts([{ ...altBase, overlaps: [
      { group: 'retinoids', label_vi: '<img src=x>', cart_product_id: '5', cart_product_name: '<script>alert(1)</script>' },
      { group: 'vitamin_c', label_vi: 'vitamin C', cart_product_id: '6', cart_product_name: '' }] }], withCards);
    assert.equal(html.includes('<script>alert(1)'), false);
    assert.equal(html.includes('<img src=x>'), false);
    assert.match(html, /&lt;script&gt;/);
    assert.match(html, /sản phẩm trong giỏ/);
    assert.match(html, /<\/b>, <b>vitamin C/);
  });
}

test('thumbHtml: no in-memory image -> privacy placeholder instead of empty string', () => {
  const html = LS.thumbHtml('unknown');
  assert.match(html, /ai-label-card__thumb--gone/);
  assert.match(html, /Ảnh không được lưu để bảo vệ riêng tư/);
  assert.match(html, /role="img"/);
  assert.equal(html.includes('<img'), false);
});

// ------------------------------------------------------------------ Task 5: dung tích, khung chọn, năm nút

const EMOJI = /[\u{1F300}-\u{1FAFF}☀-➿]/u;
const LABELS = ['Nhận routine với sản phẩm này', 'Mua ngay', 'Hỏi chi tiết sản phẩm', 'Thêm vào giỏ', 'Gợi ý sản phẩm cùng loại'];

function variant(id, size, over) {
  return Object.assign({ product_id: id, size_label: size, is_combo: false, in_stock: true, name: 'CeraVe Foaming ' + size, price: 300000, image_url: '', url: '/index.php?r=chitiet&id=' + id }, over || {});
}

function matchedResult(over) {
  const variants = [variant('1', '236ml'), variant('11', '473ml'), variant('228', '88ml', { in_stock: false })];
  const r = fullResult({ conflicts: [], schedule: [], alternatives: [] });
  r.product = { name: 'CeraVe Foaming 473ml', brand: 'CeraVe', product_type: 'cleanser', match_status: 'matched', matched_product_id: '11', selected_variant_id: '11', net_size: '473ml', url: '/index.php?r=chitiet&id=11', variants };
  r.alternatives_kind = 'gentler';
  return Object.assign(r, over || {});
}

function notSoldResult() {
  const r = fullResult({ conflicts: [], schedule: [], alternatives: [] });
  r.product = { name: 'Kem Lạ', brand: 'Lạ', product_type: 'moisturizer', match_status: 'none', matched_product_id: null };
  return r;
}

function ambiguousResult() {
  const r = fullResult({ conflicts: [], schedule: [], alternatives: [] });
  const mk = (n, id) => ({ name: n, brand: 'CeraVe', variants: [variant(id, '236ml', { name: n })], selected_variant_id: id });
  r.product = { name: 'CeraVe Cleanser', brand: 'CeraVe', product_type: 'cleanser', match_status: 'ambiguous', matched_product_id: null, variants: [], candidates: [mk('Sạch Sâu', '1'), mk('Thường Đến Khô', '90'), mk('Dịu Nhẹ', '5'), mk('Thứ Tư', '6')] };
  return r;
}

test('five text buttons without emoji', () => {
  const buttons = T.actionButtons(matchedResult());
  assert.deepEqual(plain(buttons.map((b) => b.label)), LABELS);
  buttons.forEach((b) => assert.doesNotMatch(b.label, EMOJI));
  assert.deepEqual(plain(buttons.map((b) => b.action)), ['routine', 'buy', 'details', 'cart', 'similar']);
  const html = LS.renderCard(matchedResult(), 'n1');
  LABELS.forEach((l) => assert.ok(html.includes('>' + l + '<'), l));
});

test('buy sentence carries selected id', () => {
  const b = T.actionButtons(matchedResult());
  assert.equal(b[1].text, 'Mình muốn đặt mua 1 CeraVe Foaming 473ml (mã SP 11)');
  assert.equal(b[0].text, 'Xếp routine sáng/tối có CeraVe Foaming 473ml (mã SP 11) cho da của mình');
  assert.equal(b[2].text, 'Cho mình biết chi tiết CeraVe Foaming 473ml (mã SP 11): công dụng, cách dùng, ai nên dùng');
  assert.equal(b[4].text, 'Gợi ý thêm sữa rửa mặt cùng công dụng với CeraVe Foaming 473ml, hợp da của mình');
  assert.equal(b[3].productId, '11');
});

test('variant click updates buy and cart ids', () => {
  const next = T.applyVariant(matchedResult(), '1');
  assert.equal(next.product.selected_variant_id, '1');
  assert.equal(next.product.matched_product_id, '1');
  assert.equal(next.product.url, '/index.php?r=chitiet&id=1');
  assert.equal(next.product.name, 'CeraVe Foaming 236ml');
  const b = T.actionButtons(next);
  assert.match(b[1].text, /\(mã SP 1\)$/);
  assert.equal(b[3].productId, '1');
  assert.equal(matchedResult().product.selected_variant_id, '11');
  const html = LS.renderCard(next, 'n2');
  assert.match(html, /data-ai-add-cart="1"/);
});

test('matched header: size row, chips with aria-pressed, no emoji on shop line', () => {
  const html = LS.renderCard(matchedResult(), 'n3');
  assert.match(html, /Bạn quét bản 473ml, shop có:/);
  assert.match(html, /data-ls-action="variant" data-ls-variant-id="11"[^>]*aria-pressed="true"/);
  assert.match(html, /data-ls-variant-id="1"[^>]*aria-pressed="false"/);
  assert.match(html, />Có bán tại shop</);
  assert.doesNotMatch(html, /✓ Có bán/);
  const noSize = matchedResult();
  delete noSize.product.net_size;
  assert.match(LS.renderCard(noSize, 'n3b'), /Shop có:/);
});

test('not sold shows three buttons without ma SP', () => {
  const b = T.actionButtons(notSoldResult());
  assert.deepEqual(plain(b.map((x) => x.action)), ['routine', 'details', 'similar']);
  b.forEach((x) => assert.equal(x.text.includes('mã SP'), false));
  assert.equal(b[2].text, 'Gợi ý thêm kem dưỡng cùng công dụng với Kem Lạ, hợp da của mình');
  const html = LS.renderCard(notSoldResult(), 'n4');
  assert.doesNotMatch(html, /data-ai-add-cart/);
  assert.doesNotMatch(html, /Có bán tại shop/);
});

test('ambiguous renders picker and no buttons', () => {
  assert.deepEqual(plain(T.actionButtons(ambiguousResult())), []);
  const html = LS.renderCard(ambiguousResult(), 'n5');
  assert.match(html, /Bạn đang cầm sản phẩm nào\?/);
  assert.equal((html.match(/data-ls-action="pick-line"/g) || []).length, 3);
  assert.match(html, /data-ls-index="2"/);
  assert.equal(html.includes('Thứ Tư'), false);
  LABELS.forEach((l) => assert.equal(html.includes('>' + l + '<'), false));
});

test('applyCandidate turns matched', () => {
  const next = T.applyCandidate(ambiguousResult(), 1);
  assert.equal(next.product.match_status, 'matched');
  assert.equal(next.product.matched_product_id, '90');
  assert.equal(next.product.selected_variant_id, '90');
  assert.equal(next.product.name, 'Thường Đến Khô');
  assert.equal(next.product.variants.length, 1);
  assert.equal(T.actionButtons(next).length, 5);
  assert.equal(T.applyCandidate(ambiguousResult(), 9).product.match_status, 'ambiguous');
});

test('buyDecision maps roles', () => {
  assert.equal(T.buyDecision('guest'), 'login');
  assert.equal(T.buyDecision('nhanvien'), 'staff');
  assert.equal(T.buyDecision('admin'), 'staff');
  assert.equal(T.buyDecision('khach_hang'), 'send');
  assert.equal(T.buyDecision('lạ'), 'staff');
  assert.equal(T.buyDecision(''), 'login');
  assert.equal(T.buyDecision(undefined), 'login');
});

test('out-of-stock selected variant falls back to first in-stock variant', () => {
  const r = matchedResult();
  r.product.selected_variant_id = '228';
  r.product.matched_product_id = '228';
  const b = T.actionButtons(r);
  assert.match(b[1].text, /\(mã SP 1\)$/);
  assert.equal(b[1].disabled, false);
  assert.equal(b[3].productId, '1');
  assert.equal(b[3].disabled, false);
  const c = ambiguousResult();
  c.product.candidates[1].variants = [variant('91', '88ml', { in_stock: false }), variant('90', '236ml')];
  c.product.candidates[1].selected_variant_id = '91';
  const next = T.applyCandidate(c, 1);
  assert.equal(next.product.selected_variant_id, '90');
  assert.equal(next.product.matched_product_id, '90');
  assert.equal(T.actionButtons(next).filter((x) => x.disabled).length, 0);
});

test('typeLabel maps product types', () => {
  assert.equal(T.typeLabel('cleanser'), 'sữa rửa mặt');
  assert.equal(T.typeLabel('moisturizer'), 'kem dưỡng');
  assert.equal(T.typeLabel('sunscreen'), 'kem chống nắng');
  assert.equal(T.typeLabel('mask'), 'mặt nạ');
  assert.equal(T.typeLabel('xyz'), 'sản phẩm');
});

test('out of stock chip disabled and buy disabled when all out', () => {
  const html = LS.renderCard(matchedResult(), 'n6');
  assert.match(html, /<button[^>]*data-ls-variant-id="228"[^>]*disabled[^>]*>[^<]*Hết hàng/);
  assert.doesNotMatch(html, /Tạm hết hàng/);
  const all = matchedResult();
  all.product.variants = all.product.variants.map((v) => Object.assign({}, v, { in_stock: false }));
  const h2 = LS.renderCard(all, 'n7');
  assert.match(h2, /Tạm hết hàng/);
  assert.match(h2, /<button[^>]*data-ls-action="buy"[^>]*disabled/);
  assert.match(h2, /<button[^>]*data-ai-add-cart="11"[^>]*disabled/);
  assert.equal(T.actionButtons(all).filter((b) => b.disabled).length, 2);
});

test('same_use title uses skin label', () => {
  const alt = [{ id: 'SP3', name: 'Serum dịu', price: 1, image_url: '', url: '/index.php?r=chitiet&id=SP3', reason_code: 'no_cart_conflict', reason_params: [] }];
  const html = LS.renderCard(fullResult({ alternatives: alt, alternatives_kind: 'same_use' }), 'n8');
  assert.match(html, /Cùng công dụng, hợp da dầu/);
  const r = fullResult({ alternatives: alt, alternatives_kind: 'same_use' });
  r.skin_fit.profile.skin_type = null;
  const h2 = LS.renderCard(r, 'n8b');
  assert.match(h2, />Cùng công dụng</);
  assert.doesNotMatch(h2, /hợp da/);
  assert.match(LS.renderCard(fullResult({ alternatives: alt }), 'n8c'), /Gợi ý thay thế dịu nhẹ hơn/);
});

test('similar_formula title and reason line', () => {
  const alt = [{ id: 'SP3', name: 'Serum gần giống', price: 1, image_url: '', url: '/index.php?r=chitiet&id=SP3', reason_code: 'similar_formula', reason_params: ['Niacinamide', 'Glycerin'] }];
  const html = LS.renderCard(fullResult({ alternatives: alt, alternatives_kind: 'similar_formula' }), 'n9');
  assert.match(html, /Shop chưa bán món này, đây là các món có thành phần gần giống nhất/);
  assert.match(html, /Cùng hoạt chất: Niacinamide, Glycerin/);
});

test('legacy result renders without variants', () => {
  const html = LS.renderCard(fullResult(), 'n10');
  assert.doesNotMatch(html, /data-ls-action="variant"/);
  assert.doesNotMatch(html, /Shop có:/);
  assert.match(html, /Có bán tại shop/);
  const b = T.actionButtons(fullResult());
  assert.equal(b.length, 5);
  assert.equal(b[3].productId, 'SP1');
  assert.deepEqual(plain(T.actionButtons(fullResult({ product: { name: 'X', product_type: 'serum', matched_product_id: null } })).map((x) => x.action)), ['routine', 'details', 'similar']);
});

test('baseFields sends net_size', () => {
  const p = T.buildEditPayload(matchedResult(), 'Aqua, Glycerin, Niacinamide', 'tok', '');
  assert.equal(p.net_size, '473ml');
  assert.equal(T.buildEditPayload(fullResult(), 'Aqua, Glycerin, Niacinamide', 'tok', '').net_size, undefined);
});

function wire(opts) {
  const sandbox = {};
  sandbox.window = sandbox;
  vm.createContext(sandbox);
  vm.runInContext(source, sandbox);
  let click = null;
  const widget = { querySelector() { return null; }, addEventListener(type, fn) { if (type === 'click') { click = fn; } } };
  sandbox.SkinSyntaxLabelScan.init(Object.assign({ widget, endpoint: 'x', addMessage() {} }, opts));
  const ls = sandbox.SkinSyntaxLabelScan;
  const press = (attrs, cardAttrs) => {
    const cardEl = { getAttribute: (k) => (k === 'data-ls-msg' ? cardAttrs : null), querySelector: () => null, insertAdjacentHTML() {}, classList: { add() {}, remove() {} } };
    const target = { getAttribute: (k) => (attrs[k] == null ? null : attrs[k]), hasAttribute: (k) => attrs[k] != null, closest: (sel) => (sel === '[data-ls-card]' ? cardEl : target) };
    click({ target: { closest: () => target } });
  };
  return { ls, press };
}

test('patchMessage is used when provided', () => {
  const patches = [];
  const replaced = [];
  const w = wire({ patchMessage: (id, patch) => patches.push([id, patch]), replaceMessage: (id, m) => replaced.push([id, m]) });
  w.ls.renderCard(matchedResult(), 'p1');
  w.press({ 'data-ls-action': 'variant', 'data-ls-variant-id': '1' }, 'p1');
  assert.equal(patches.length, 1);
  assert.equal(replaced.length, 0);
  assert.equal(patches[0][0], 'p1');
  assert.equal(patches[0][1].labelScan.product.selected_variant_id, '1');
  // lần vẽ lại sau đó dùng lựa chọn mới
  assert.match(w.ls.renderCard(patches[0][1].labelScan, 'p1'), /data-ai-add-cart="1"/);
});

test('replaceMessage fallback when patchMessage is missing', () => {
  const replaced = [];
  const w = wire({ replaceMessage: (id, m) => replaced.push([id, m]) });
  w.ls.renderCard(ambiguousResult(), 'p2');
  w.press({ 'data-ls-action': 'pick-line', 'data-ls-index': '1' }, 'p2');
  assert.equal(replaced.length, 1);
  assert.equal(replaced[0][1].labelScan.product.matched_product_id, '90');
  assert.equal(replaced[0][1].id, 'p2');
});

test('buy click sends text for customers and not for guests', () => {
  const sent = [];
  const customer = wire({ role: 'khach_hang', sendMessage: (t) => sent.push(t) });
  customer.ls.renderCard(matchedResult(), 'p3');
  customer.press({ 'data-ls-action': 'buy' }, 'p3');
  assert.deepEqual(sent, ['Mình muốn đặt mua 1 CeraVe Foaming 473ml (mã SP 11)']);
  const guest = wire({ sendMessage: (t) => sent.push(t) });
  guest.ls.renderCard(matchedResult(), 'p4');
  guest.press({ 'data-ls-action': 'buy' }, 'p4');
  assert.equal(sent.length, 1);
});
