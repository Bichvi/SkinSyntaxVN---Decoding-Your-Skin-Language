const X = require('./g5uc35lib.cjs');
const { L, rec, mongo, session, flashMsg, q, stripPopups } = X;
const P1 = '950001', P2 = '950002';
const camp = (name) => mongo(`db.flash_sale_campaigns.findOne({ten_campaign:${q(name)}})`);
const campById = (id) => mongo(`db.flash_sale_campaigns.findOne({ma_campaign:${id}})`);
const FORM = 'form#flashSaleForm';
async function openForm(p, editId) {
  await L.go(p, 'admin_flash_sales'); await stripPopups(p);
  if (editId) await p.locator(`a[href*="admin_flash_sale_edit&id=${editId}"]`).first().click();
  else await p.locator('a[href*="admin_flash_sale_create"]').first().click();
  await p.waitForLoadState('domcontentloaded'); await stripPopups(p);
}
async function addProduct(p, pid, query, price) {
  const inp = p.locator('#productSearchInput');
  await inp.click(); await inp.fill(query);
  const b = p.locator(`[data-dropdown-pid="${pid}"]`);
  await b.waitFor({ timeout: 15000 }); await b.click();
  await p.locator('#btnCloseDropdown').click().catch(() => {});
  if (price !== undefined) await p.locator(`tr[data-product-id="${pid}"] .flash-price-input`).fill(String(price));
}
async function setForm(p, o) {
  if (o.name !== undefined) await p.locator('#inputTenCampaign').fill(o.name);
  if (o.start) await p.locator('#inputStartAt').fill(o.start);
  if (o.end) await p.locator('#inputEndAt').fill(o.end);
  if (o.active !== undefined) await p.locator('#checkIsActive').setChecked(o.active);
  for (const pr of o.products || []) await addProduct(p, pr.pid, pr.q || 'G5 Toner', pr.price);
}
async function submit(p, { server = false } = {}) {
  p.dialogs.length = 0;
  const nav = p.waitForNavigation({ timeout: server ? 20000 : 6000, waitUntil: 'domcontentloaded' }).then(() => true).catch(() => false);
  if (server) await p.locator(FORM).evaluate((x) => HTMLFormElement.prototype.submit.call(x)); else await p.locator(`${FORM} button[type=submit]`).first().click();
  const navigated = await nav;
  if (navigated) await stripPopups(p);
  return { navigated, flash: navigated ? await flashMsg(p) : null, dialogs: [...p.dialogs] };
}
const sh = (r) => `${r.dialogs.length ? `hop thoai/alert=${JSON.stringify(r.dialogs)}; ` : ''}${r.flash ? `"${r.flash.text}" (${r.flash.type})` : 'khong gui duoc len may chu (JS client chan)'}`;
const full = { name: 'G5 12.12', start: '2026-12-12T10:00', end: '2026-12-12T22:00', active: true, products: [{ pid: P1, price: 280000 }] };
const getFlash = (p, url, pairs) => p.evaluate(async ([url, pairs]) => { const fd = new FormData(); pairs.forEach(([k, v]) => fd.append(k, v)); const x = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' }); const t = await x.text(); const d = new DOMParser().parseFromString(t, 'text/html'); const e = d.querySelector('.alert-success,.alert-danger'); return e ? e.textContent.trim() : null; }, [url, pairs]);
const getGet = (p, url) => p.evaluate(async (url) => { const x = await fetch(url, { credentials: 'same-origin' }); const t = await x.text(); const d = new DOMParser().parseFromString(t, 'text/html'); const e = d.querySelector('.alert-success,.alert-danger'); return e ? e.textContent.trim() : null; }, url);
const basePairs = (name, items, extra = []) => [['ten_campaign', name], ['mo_ta', ''], ['start_at', '2026-12-12T10:00'], ['end_at', '2026-12-12T22:00'], ['is_active', '1'], ...items.flatMap((it, i) => [[`items[${i}][ma_san_pham]`, it[0]], [`items[${i}][flash_price]`, String(it[1])]]), ...extra];
const now = Date.now();
async function insertCamp(name, active, startOff, endOff, id) {
  mongo(`db.flash_sale_campaigns.insertOne({ma_campaign:NumberInt(${id}),ten_campaign:${q(name)},mo_ta:'',start_at:new Date(${now + startOff}),end_at:new Date(${now + endOff}),is_active:${active},items:[{ma_san_pham:'${P1}',regular_price:350000,flash_price:280000,phan_tram_giam:20}],created_at:new Date(),updated_at:new Date()})`);
}

(async () => {
  mongo(`(db.flash_sale_campaigns.deleteMany({ten_campaign:/^G5/}), db.san_pham.deleteMany({ma_san_pham:{$in:[${P1},${P2}]}}), db.san_pham.insertOne({ma_san_pham:${P1},ten_san_pham:'G5 Toner Test',gia_ban:350000,thuong_hieu:'G5',danh_muc_day_du:'G5 test',trang_thai:'active',so_luong_ton_kho:10}), 1)`);
  const { browser, page } = await session();
  let r;
  try {
    mongo(`db.runCommand({collMod:'flash_sale_campaigns',validator:{ten_campaign:{$ne:'G5-FAIL'}},validationLevel:'strict',validationAction:'error'})`);
    try { await openForm(page); await setForm(page, { ...full, name: 'G5-FAIL' }); r = await submit(page); } finally { mongo(`db.runCommand({collMod:'flash_sale_campaigns',validator:{},validationLevel:'off'})`); }
    await L.shot(page, 'g5_UC38.1-08');
    const t8 = r.flash?.text || '';
    rec('TC-UC38.1-08', t8 === 'Lỗi lưu chiến dịch Flash Sale.' ? 'Đạt' : 'Không đạt', `${t8 === 'Lỗi lưu chiến dịch Flash Sale.' ? '' : '[DOC] '}Gia lap loi ghi (validator tam, da go): ${sh(r)}; khong tao ban ghi (${camp('G5-FAIL') ? 'co' : 'khong'}); quay lai trang tao chien dich (${page.url().split('?r=')[1]}). Tai lieu nen ghi "Lỗi lưu chiến dịch: <ly do he thong>" (FlashSaleCampaign.php:570).`, 'evidence/g5_UC38.1-08.png');
  } finally {
    try { mongo(`db.runCommand({collMod:'flash_sale_campaigns',validator:{},validationLevel:'off'})`); } catch (e) {}
    mongo(`(db.flash_sale_campaigns.deleteMany({ten_campaign:/^G5/}), db.san_pham.deleteMany({ma_san_pham:{$in:[${P1},${P2}]}}), 1)`);
    await browser.close();
  }
})().catch((e) => { console.error('LOI SCRIPT', e); process.exit(1); });
