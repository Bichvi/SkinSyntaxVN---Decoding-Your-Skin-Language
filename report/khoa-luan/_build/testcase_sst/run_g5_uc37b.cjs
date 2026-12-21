const X = require('./g5uc35lib.cjs');
const { L, rec, mongo, session, flashMsg, fill, q, stripPopups } = X;
const CODE = 'G5GIAM10';
const form = (p) => p.locator('#voucherForm');
const vdoc = (code) => mongo(`db.voucher.findOne({ma_code:${q(code)}})`);
async function open(p, edit) {
  await L.go(p, 'admin_vouchers'); await stripPopups(p);
  if (edit) { await p.locator(`a[href*="admin_vouchers&edit=${edit}"]`).first().click(); await p.waitForLoadState('domcontentloaded'); }
}
// mode ui: bam nut; neu JS client chan thi doc loi client. mode server: bo qua JS client (form.submit())
async function vsave(p, vals, { edit = null, server = false } = {}) {
  await open(p, edit);
  const f = form(p);
  await fill(f, vals);
  const nav = p.waitForNavigation({ timeout: server ? 20000 : 4000, waitUntil: 'domcontentloaded' }).then(() => true).catch(() => false);
  if (server) await f.evaluate((x) => HTMLFormElement.prototype.submit.call(x)); else await f.locator('button[type=submit]').click();
  const navigated = await nav;
  if (navigated) { await stripPopups(p); return { navigated, flash: await flashMsg(p), client: [] }; }
  const client = await p.evaluate(() => [...document.querySelectorAll('#voucherForm [data-field-error]:not(.d-none)')].map((e) => e.textContent.trim()));
  return { navigated, flash: null, client };
}
const sh = (r) => r.flash ? `"${r.flash.text}" (${r.flash.type})` : `JS client chan, hien: ${JSON.stringify(r.client)}`;
const base = { ma_code: CODE, ten_voucher: 'G5 Giảm 10 phần trăm', loai_giam: 'percent', gia_tri_giam: '10', gia_tri_don_toi_thieu: '200000', so_luong: '100', trang_thai: 'active', ngay_bat_dau: '2026-12-01T00:00', ngay_ket_thuc: '2026-12-31T23:59' };
async function vdel(p, id, mode = 'accept') {
  await open(p); p.dialogs.length = 0; p.dialogMode = mode;
  const f = p.locator(`form[action*="admin_voucher_delete"]:has(input[value="${id}"])`).first();
  const nav = p.waitForNavigation({ timeout: 8000, waitUntil: 'domcontentloaded' }).then(() => true).catch(() => false);
  await f.locator('button[type=submit]').click();
  const navigated = await nav;
  return { navigated, flash: navigated ? await flashMsg(p) : null, dialogs: [...p.dialogs] };
}

(async () => {
  mongo(`(db.voucher.deleteMany({ma_code:/^G5/}), 1)`);
  const { browser, page } = await session();
  try {
    let r = await vsave(page, base);
    await page.waitForTimeout(500);
    r = await vsave(page, base); await L.shot(page, 'g5_UC37.1-06');
    rec('TC-UC37.1-06', r.flash?.text === 'Mã voucher đã tồn tại.' && mongo(`db.voucher.countDocuments({ma_code:${q(CODE)}})`) === 1 ? 'Đạt' : 'Không đạt', `Them lai ma ${CODE}: ${sh(r)}; so ban ghi cung ma=${mongo(`db.voucher.countDocuments({ma_code:${q(CODE)}})`)}.`, 'evidence/g5_UC37.1-06.png');
  } finally { mongo(`(db.voucher.deleteMany({ma_code:/^G5/}), 1)`); await browser.close(); }
})().catch((e) => { console.error('LOI SCRIPT', e); process.exit(1); });
