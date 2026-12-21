const L = require('./lib.cjs');
const fs = require('node:fs');
const G = 'g4';
async function as(email) {
  const s = await L.open();
  s.login = await L.login(s.page, email);
  // popup khao sat: go khoi DOM
  s.page.on('dialog', async d => { s.lastDialog = { type: d.type(), message: d.message() }; if (s.dialogAction === 'dismiss') await d.dismiss(); else await d.accept(); });
  return s;
}
const clean = (t) => (t || '').replace(/\s+/g, ' ').trim();
async function flash(page) {
  return page.evaluate(() => [...document.querySelectorAll('.alert')].map(e => e.innerText.replace(/\s+/g, ' ').trim()).filter(Boolean));
}
async function dropPopups(page) {
  await page.evaluate(() => { document.querySelectorAll('.modal.show, .modal-backdrop, [id*=survey i], [class*=survey i]').forEach(e => { if (e.closest('.admin-main')) return; }); }).catch(() => {});
}
function rec(code, status, actual, ev = '') { L.record(G, code, status, actual, ev); }
async function postForm(page, url, fields, headers = {}) {
  return page.evaluate(async ([url, fields, headers]) => {
    const fd = new URLSearchParams(); for (const [k, v] of Object.entries(fields)) fd.append(k, v);
    const r = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', redirect: 'follow', headers: { 'Content-Type': 'application/x-www-form-urlencoded', ...headers } });
    const t = await r.text();
    return { status: r.status, url: r.url, text: t };
  }, [url, fields, headers]);
}
const strip = (html) => html.replace(/<script[\s\S]*?<\/script>/g, ' ').replace(/<style[\s\S]*?<\/style>/g, ' ').replace(/<[^>]+>/g, ' ').replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/\s+/g, ' ');
function alertsFromHtml(html) { return [...html.matchAll(/<div class="alert[^"]*"[^>]*>([\s\S]*?)<\/div>/g)].map(m => strip(m[1]).trim()).filter(Boolean); }
module.exports = { L, G, as, flash, rec, clean, postForm, strip, alertsFromHtml };
const ex = module.exports;
ex.seedOrder = (id, ma_kh, o = {}) => {
  const pay = o.pay || 'cod', st = o.st || 'Chờ xử lý', norm = o.norm || 'pending', ps = o.ps || 'Chưa thanh toán';
  return L.mongo(`(function(){db.hoa_don.deleteMany({ma_hoa_don:${id}});db.chi_tiet_hoa_don.deleteMany({ma_hoa_don:${id}});db.thong_bao.deleteMany({ma_hoa_don:${id}});
  const now=new Date();
  db.hoa_don.insertOne({ma_hoa_don:${id},ma_kh:${ma_kh},ten_nguoi_nhan:"G4 Nguoi nhan ${id}",sdt_nguoi_nhan:"0900000004",dia_chi_giao_hang:"12 Nguyen Van Bao, Go Vap, TP.HCM",phi_van_chuyen:30000,tam_tinh:200000,so_tien_giam:0,tong_tien:230000,hinh_thuc_thanh_toan:${JSON.stringify(pay)},payment_method:${JSON.stringify(pay.toUpperCase())},payment_status:${JSON.stringify(o.ps2 || 'pending')},status_thanh_toan:${JSON.stringify(ps)},trang_thai:${JSON.stringify(st)},trang_thai_normalized:${JSON.stringify(norm)},da_tru_ton_kho:true,da_hoan_ton_kho:false,ngay_dat:now,ma_g4:true${o.extra ? ',' + o.extra : ''}});
  db.chi_tiet_hoa_don.insertOne({id:NumberInt(${id}),ma_hoa_don:${id},ma_san_pham:${JSON.stringify(o.sp || '6343')},so_luong:2,don_gia:100000,thanh_tien:200000,status_thanh_toan:${JSON.stringify(ps)},hinh_thuc_thanh_toan:${JSON.stringify(pay)}});
  ${o.notify === false ? '' : `db.thong_bao.insertOne({ma_thong_bao:${id},loai:"new_cod",tieu_de:"Đơn hàng mới COD",noi_dung:"Đơn hàng mới COD #${id}",ma_hoa_don:${id},tong_tien:230000,trang_thai:"Chờ xử lý",hinh_thuc_thanh_toan:"cod",da_doc:false,created_at:now,updated_at:now});`}
  return 1})()`);
};
