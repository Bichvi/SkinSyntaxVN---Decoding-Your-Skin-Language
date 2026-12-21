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
    // ===== 37.1-01
    let r = await vsave(page, base);
    const v = vdoc(CODE);
    const inList = (await page.evaluate(() => document.body.innerText)).includes(CODE);
    await L.shot(page, 'g5_UC37.1-01');
    rec('TC-UC37.1-01', r.flash?.text === 'Đã lưu voucher.' && v && v.loai_giam === 'percent' && v.gia_tri_giam === 10 && v.gia_tri_don_toi_thieu === 200000 && v.so_luong === 100 && inList ? 'Đạt' : 'Không đạt', `Them ${CODE} (percent 10, don toi thieu 200000, 100 luot, 01/12-31/12/2026): ${sh(r)}; CSDL ma_voucher=${v?.ma_voucher}, loai=${v?.loai_giam}, gia_tri=${v?.gia_tri_giam}, min=${v?.gia_tri_don_toi_thieu}, so_luong=${v?.so_luong}; hien trong danh sach=${inList}. (Dung ma G5GIAM10 de tranh trung nhom khac.)`, 'evidence/g5_UC37.1-01.png');
    const idV = v.ma_voucher;
    // 02
    await open(page); await fill(form(page), { ma_code: 'G5ROI', ten_voucher: 'G5 roi' });
    await L.go(page, 'admin_dashboard');
    rec('TC-UC37.1-02', mongo(`db.voucher.countDocuments({ma_code:'G5ROI'})`) === 0 ? 'Đạt' : 'Không đạt', `Nhap ma G5ROI roi chuyen trang khong bam Them voucher: so voucher G5ROI=${mongo(`db.voucher.countDocuments({ma_code:'G5ROI'})`)}.`);
    // 03
    const badName = { ...base, ma_code: 'sale 10%', ten_voucher: '' };
    let ui = await vsave(page, badName); await L.shot(page, 'g5_UC37.1-03');
    let sv = await vsave(page, badName, { server: true });
    const none = mongo(`db.voucher.countDocuments({ten_voucher:''})`);
    const ui2 = await vsave(page, { ...base, ma_code: 'sale 10%', ten_voucher: 'G5 Ten Co' });
    let sv2 = await vsave(page, { ...base, ma_code: 'sale 10%', ten_voucher: 'G5 Ten Co' }, { server: true });
    const okS = sv.flash?.text === 'Mã voucher và tên voucher là bắt buộc.' && sv2.flash?.text === 'Mã voucher chỉ được chứa chữ in hoa, số, dấu gạch ngang hoặc gạch dưới.';
    const okUi = ui.client.some((t) => t === 'Mã voucher và tên voucher là bắt buộc.' || t === 'Mã voucher chỉ được chứa chữ in hoa, số, dấu gạch ngang hoặc gạch dưới.');
    rec('TC-UC37.1-03', okUi ? 'Đạt' : 'Không đạt', `${okUi ? '' : '[CODE] '}Ma "sale 10%" + ten rong: tren giao dien JS client chan, hien duoi o: ${JSON.stringify(ui.client)}. Khi vuot JS client (gui thang len may chu): ${sh(sv)}. Ma "sale 10%" + ten hop le: giao dien hien ${JSON.stringify(ui2.client)}; may chu: ${sh(sv2)}. Khong tao ban ghi (${none}).`, 'evidence/g5_UC37.1-03.png');
    // 04
    ui = await vsave(page, { ...base, ma_code: 'G5PT150', gia_tri_giam: '150' }); await L.shot(page, 'g5_UC37.1-04');
    sv = await vsave(page, { ...base, ma_code: 'G5PT150', gia_tri_giam: '150' }, { server: true });
    const ui0 = await vsave(page, { ...base, ma_code: 'G5PT0', gia_tri_giam: '0' });
    sv2 = await vsave(page, { ...base, ma_code: 'G5PT0', gia_tri_giam: '0' }, { server: true });
    rec('TC-UC37.1-04', ui.client.includes('Voucher theo phần trăm chỉ được từ 1 đến 100.') && sv.flash?.text === 'Voucher theo phần trăm chỉ được từ 1 đến 100.' && sv2.flash?.text === 'Giá trị giảm phải lớn hơn 0.' ? 'Đạt' : 'Không đạt', `Percent 150: giao dien ${JSON.stringify(ui.client)}; may chu ${sh(sv)}. Gia tri 0: giao dien ${JSON.stringify(ui0.client)}; may chu ${sh(sv2)}.`, 'evidence/g5_UC37.1-04.png');
    // 05
    const dr = { ...base, ma_code: 'G5NGAY', ngay_bat_dau: '2026-12-30T00:00', ngay_ket_thuc: '2026-12-01T00:00' };
    ui = await vsave(page, dr); await L.shot(page, 'g5_UC37.1-05'); sv = await vsave(page, dr, { server: true });
    rec('TC-UC37.1-05', ui.client.includes('Thời gian bắt đầu phải sớm hơn hoặc bằng thời gian kết thúc.') && sv.flash?.text === 'Thời gian bắt đầu phải sớm hơn hoặc bằng thời gian kết thúc.' ? 'Đạt' : 'Không đạt', `Bat dau 30/12/2026 > ket thuc 01/12/2026: giao dien ${JSON.stringify(ui.client)}; may chu ${sh(sv)}.`, 'evidence/g5_UC37.1-05.png');
    // 06
    r = await vsave(page, base); await L.shot(page, 'g5_UC37.1-06');
    rec('TC-UC37.1-06', r.flash?.text === 'Mã voucher đã tồn tại.' && mongo(`db.voucher.countDocuments({ma_code:${q(CODE)}})`) === 1 ? 'Đạt' : 'Không đạt', `Them lai ma ${CODE}: ${sh(r)}; so ban ghi cung ma=${mongo(`db.voucher.countDocuments({ma_code:${q(CODE)}})`)}.`, 'evidence/g5_UC37.1-06.png');
    // 07
    mongo(`db.runCommand({collMod:'voucher',validator:{ten_voucher:{$ne:'G5-FAIL'}},validationLevel:'strict',validationAction:'error'})`);
    try { r = await vsave(page, { ...base, ma_code: 'G5FAIL', ten_voucher: 'G5-FAIL' }); } finally { mongo(`db.runCommand({collMod:'voucher',validator:{},validationLevel:'off'})`); }
    await L.shot(page, 'g5_UC37.1-07');
    const t7 = r.flash?.text || '';
    rec('TC-UC37.1-07', t7 === 'Không thể lưu voucher.' ? 'Đạt' : 'Không đạt', `${t7 === 'Không thể lưu voucher.' ? '' : '[DOC] '}Gia lap loi ghi (validator tam tren voucher, da go): ${sh(r)}; khong tao ban ghi (${mongo(`db.voucher.countDocuments({ma_code:'G5FAIL'})`)}). He thong them ly do loi sau "Không thể lưu voucher:" (Voucher.php:234) nen tai lieu can ghi "Không thể lưu voucher: <ly do>".`, 'evidence/g5_UC37.1-07.png');

    // ===== 37.2
    await open(page, idV);
    const pre = await form(page).evaluate((f) => ({ code: f.ma_code.value, ten: f.ten_voucher.value, gt: f.gia_tri_giam.value, sl: f.so_luong.value, btn: f.querySelector('button[type=submit]').innerText.trim() }));
    r = await vsave(page, { gia_tri_giam: '15', so_luong: '200' }, { edit: idV });
    const v2 = vdoc(CODE); await L.shot(page, 'g5_UC37.2-01');
    rec('TC-UC37.2-01', r.flash?.text === 'Đã lưu voucher.' && v2.gia_tri_giam === 15 && v2.so_luong === 200 && pre.code === CODE && pre.btn === 'Lưu cập nhật' ? 'Đạt' : 'Không đạt', `Bam Sua: form dien san ma=${pre.code}, ten="${pre.ten}", gia tri=${pre.gt}, so luong=${pre.sl}, nut "${pre.btn}". Doi gia tri 10->15, so luong 200: ${sh(r)}; CSDL gia_tri_giam=${v2.gia_tri_giam}, so_luong=${v2.so_luong}.`, 'evidence/g5_UC37.2-01.png');
    await open(page, idV); await form(page).locator('[name=gia_tri_giam]').fill('99');
    await L.go(page, 'admin_dashboard');
    rec('TC-UC37.2-02', vdoc(CODE).gia_tri_giam === 15 ? 'Đạt' : 'Không đạt', `Sua gia tri thanh 99 roi chuyen trang khong Luu: CSDL gia_tri_giam van = ${vdoc(CODE).gia_tri_giam}.`);
    ui = await vsave(page, { ten_voucher: '' }, { edit: idV }); await L.shot(page, 'g5_UC37.2-03');
    sv = await vsave(page, { ten_voucher: '' }, { edit: idV, server: true });
    const okU = ui.client.some((t) => t === 'Mã voucher và tên voucher là bắt buộc.');
    rec('TC-UC37.2-03', okU ? 'Đạt' : 'Không đạt', `${okU ? '' : '[CODE] '}Xoa trong ten voucher: giao dien JS client chan, hien ${JSON.stringify(ui.client)}; vuot client (gui thang): ${sh(sv)}; ten CSDL van = "${vdoc(CODE).ten_voucher}".`, 'evidence/g5_UC37.2-03.png');
    ui = await vsave(page, { gia_tri_giam: '0' }, { edit: idV }); sv = await vsave(page, { gia_tri_giam: '0' }, { edit: idV, server: true });
    rec('TC-UC37.2-04', ui.client.includes('Giá trị giảm phải lớn hơn 0.') && sv.flash?.text === 'Giá trị giảm phải lớn hơn 0.' ? 'Đạt' : 'Không đạt', `Gia tri giam 0: giao dien ${JSON.stringify(ui.client)}; may chu ${sh(sv)}.`);
    ui = await vsave(page, { ngay_bat_dau: '2026-12-30T00:00', ngay_ket_thuc: '2026-12-01T00:00' }, { edit: idV }); sv = await vsave(page, { ngay_bat_dau: '2026-12-30T00:00', ngay_ket_thuc: '2026-12-01T00:00' }, { edit: idV, server: true });
    rec('TC-UC37.2-05', ui.client.includes('Thời gian bắt đầu phải sớm hơn hoặc bằng thời gian kết thúc.') && sv.flash?.text === 'Thời gian bắt đầu phải sớm hơn hoặc bằng thời gian kết thúc.' ? 'Đạt' : 'Không đạt', `Bat dau sau ket thuc: giao dien ${JSON.stringify(ui.client)}; may chu ${sh(sv)}.`);
    r = await vsave(page, { ma_code: 'FREESHIP' }, { edit: idV }); await L.shot(page, 'g5_UC37.2-06');
    rec('TC-UC37.2-06', r.flash?.text === 'Mã voucher đã tồn tại.' && vdoc(CODE) ? 'Đạt' : 'Không đạt', `Doi ma sang FREESHIP (cua voucher khac): ${sh(r)}; ma CSDL van la ${CODE}.`, 'evidence/g5_UC37.2-06.png');
    mongo(`db.voucher.updateOne({ma_voucher:${idV}},{$set:{so_luong_da_dung:30}})`);
    ui = await vsave(page, { so_luong: '10' }, { edit: idV }); await L.shot(page, 'g5_UC37.2-07');
    sv = await vsave(page, { so_luong: '10' }, { edit: idV, server: true });
    rec('TC-UC37.2-07', sv.flash?.text === 'Số lượng không được nhỏ hơn số lượt đã dùng.' && ui.client.some((t) => t.startsWith('Số lượng không được nhỏ hơn số lượt đã dùng')) && vdoc(CODE).so_luong === 200 ? 'Đạt' : 'Không đạt', `Da dung 30 luot, doi so luong 10: giao dien ${JSON.stringify(ui.client)} (them "(30)" cuoi cau); may chu ${sh(sv)}; so_luong CSDL van=${vdoc(CODE).so_luong}.`, 'evidence/g5_UC37.2-07.png');
    mongo(`db.voucher.updateOne({ma_voucher:${idV}},{$set:{so_luong_da_dung:0}})`);
    mongo(`db.runCommand({collMod:'voucher',validator:{ten_voucher:{$ne:'G5-FAIL'}},validationLevel:'strict',validationAction:'error'})`);
    try { r = await vsave(page, { ten_voucher: 'G5-FAIL' }, { edit: idV }); } finally { mongo(`db.runCommand({collMod:'voucher',validator:{},validationLevel:'off'})`); }
    await L.shot(page, 'g5_UC37.2-08');
    const t8 = r.flash?.text || '';
    rec('TC-UC37.2-08', t8 === 'Không thể lưu voucher.' ? 'Đạt' : 'Không đạt', `${t8 === 'Không thể lưu voucher.' ? '' : '[DOC] '}Gia lap loi ghi (validator tam, da go) khi sua: ${sh(r)}; ten CSDL van = "${vdoc(CODE).ten_voucher}". Tai lieu nen ghi "Không thể lưu voucher: <ly do>".`, 'evidence/g5_UC37.2-08.png');

    // ===== 37.3
    let d = await vdel(page, idV, 'dismiss');
    rec('TC-UC37.3-02', vdoc(CODE) && !d.flash ? 'Đạt' : 'Không đạt', `Bam Xoa ${CODE}, chon Huy: hop thoai="${d.dialogs.join('|')}"; khong chuyen trang; voucher con trong CSDL.`);
    d = await vdel(page, idV);
    await L.shot(page, 'g5_UC37.3-01');
    rec('TC-UC37.3-01', d.flash?.text === 'Đã xóa voucher.' && !vdoc(CODE) && d.dialogs[0] === 'Bạn có chắc muốn xóa voucher này không?' ? 'Đạt' : 'Không đạt', `Xoa ${CODE}: hop thoai="${d.dialogs.join('|')}"; ${d.flash ? `"${d.flash.text}"` : 'khong co thong bao'}; con trong CSDL=${vdoc(CODE) ? 'co' : 'khong'}.`, 'evidence/g5_UC37.3-01.png');
    await open(page);
    const res = await page.evaluate(async () => { const fd = new FormData(); fd.set('ma_voucher', '0'); const x = await fetch('index.php?r=admin_voucher_delete', { method: 'POST', body: fd, credentials: 'same-origin' }); const t = await x.text(); const m = t.match(/class="alert alert-(success|danger)[^>]*>([^<]*)</); return { url: x.url, status: x.status, flash: m ? m[2].trim() : null }; });
    const cnt = mongo(`db.voucher.countDocuments()`);
    rec('TC-UC37.3-03', res.flash === 'Voucher không hợp lệ.' ? 'Đạt' : 'Không đạt', `${res.flash === 'Voucher không hợp lệ.' ? '' : '[CODE] '}POST admin_voucher_delete voi ma_voucher=0: thong bao "${res.flash}" (HTTP ${res.status}); khong ban ghi nao bi xoa (tong voucher=${cnt}). Nguyen nhan: QuanTriController.php::adminVoucherDelete (dong ~458) chi goi deleteVoucher khi id>0 nen khong bao gio phat sinh "Voucher không hợp lệ." tu Voucher.php::deleteVoucher; roi vao thong bao mac dinh "Không thể xóa voucher.".`);
    rec('TC-UC37.3-04', 'Không chạy được', 'Khong gia lap an toan loi ghi khi XOA: validator Mongo chi chan them/sua, khong chan xoa; khong tat Mongo dung chung, failCommand khong duoc phep. (Xoa voucher khong ton tai cung ra "Không thể xóa voucher." nhung do la nhanh khac, khong phai loi ghi CSDL.)');
  } finally { try { mongo(`db.runCommand({collMod:'voucher',validator:{},validationLevel:'off'})`); } catch (e) {} mongo(`(db.voucher.deleteMany({ma_code:/^G5/}), 1)`); await browser.close(); }
})().catch((e) => { console.error('LOI SCRIPT', e); process.exit(1); });
