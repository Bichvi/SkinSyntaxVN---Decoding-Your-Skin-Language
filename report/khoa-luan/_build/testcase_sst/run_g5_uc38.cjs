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
  mongo(`(db.flash_sale_campaigns.deleteMany({ten_campaign:/^G5/}), db.san_pham.deleteMany({ma_san_pham:{$in:[${P1},${P2}]}}), db.san_pham.insertMany([{ma_san_pham:${P1},ten_san_pham:'G5 Toner Test',gia_ban:350000,thuong_hieu:'G5',danh_muc_day_du:'G5 test',trang_thai:'active',so_luong_ton_kho:10},{ma_san_pham:${P2},ten_san_pham:'G5 Toner Ngung',gia_ban:350000,thuong_hieu:'G5',danh_muc_day_du:'G5 test',trang_thai:'inactive',so_luong_ton_kho:10}]), 1)`);
  const { browser, page } = await session();
  try {
    // ===== 38.1-01
    await openForm(page);
    await setForm(page, full);
    await L.shot(page, 'g5_UC38.1-01_form');
    let r = await submit(page);
    const c = camp('G5 12.12');
    const inList = (await page.evaluate(() => document.body.innerText)).includes('G5 12.12');
    await L.shot(page, 'g5_UC38.1-01');
    rec('TC-UC38.1-01', r.flash?.text === 'Tạo mới chiến dịch Flash Sale thành công.' && c && c.is_active === true && c.items.length === 1 && c.items[0].flash_price === 280000 && inList ? 'Đạt' : 'Không đạt', `Tao "G5 12.12" 12/12/2026 10:00-22:00, kich hoat, SP "G5 Toner Test" gia niem yet 350000, gia Flash Sale 280000: ${sh(r)}; CSDL ma_campaign=${c?.ma_campaign}, is_active=${c?.is_active}, items=${JSON.stringify(c?.items?.map((i) => [i.ma_san_pham, i.regular_price, i.flash_price]))}; hien trong danh sach=${inList}. (Dung san pham thu nghiem G5 Toner Test gia 350000 tu tao.)`, 'evidence/g5_UC38.1-01.png');
    const idC = c.ma_campaign;
    // 02
    await openForm(page); await setForm(page, { ...full, name: 'G5 Roi Form' });
    await L.go(page, 'admin_dashboard');
    rec('TC-UC38.1-02', !camp('G5 Roi Form') ? 'Đạt' : 'Không đạt', `Nhap thong tin chien dich "G5 Roi Form" roi chuyen trang khong luu: ban ghi trong CSDL=${camp('G5 Roi Form') ? 'co' : 'khong'}.`);
    // 03
    await openForm(page); await setForm(page, { ...full, name: '' });
    let ui = await submit(page);
    let sv = await submit(page, { server: true });
    rec('TC-UC38.1-03', sv.flash?.text === 'Tên chiến dịch Flash Sale không được để trống.' && ui.dialogs[0] === 'Tên chiến dịch Flash Sale không được để trống.' ? 'Đạt' : 'Không đạt', `Ten chien dich rong: tren giao dien JS client hien alert ${JSON.stringify(ui.dialogs)} va chan gui; vuot JS client (gui thang): ${sh(sv)}.`, 'evidence/g5_UC38.1-03.png');
    // ten 1 ky tu
    await openForm(page); await setForm(page, { ...full, name: 'A' }); const sv1 = await submit(page, { server: true });
    // 04
    await openForm(page); await setForm(page, { ...full, name: 'G5 Sai Gio', start: '2026-12-12T20:00', end: '2026-12-12T10:00' });
    ui = await submit(page); sv = await submit(page, { server: true });
    rec('TC-UC38.1-04', ui.dialogs[0] === 'Thời gian kết thúc phải lớn hơn thời gian bắt đầu.' && sv.flash?.text === 'Thời gian kết thúc phải lớn hơn thời gian bắt đầu.' ? 'Đạt' : 'Không đạt', `Bat dau 20:00 > ket thuc 10:00: giao dien ${JSON.stringify(ui.dialogs)}; vuot client: ${sh(sv)}. (Ten 1 ky tu "A": ${sh(sv1)}.)`);
    // 05
    await openForm(page); await setForm(page, { name: 'G5 Khong SP', start: '2026-12-12T10:00', end: '2026-12-12T22:00', active: true });
    ui = await submit(page); // confirm duoc chap nhan tu dong
    await L.shot(page, 'g5_UC38.1-05');
    rec('TC-UC38.1-05', ui.flash?.text === 'Chiến dịch Flash Sale phải có ít nhất một sản phẩm tham gia.' && !camp('G5 Khong SP') ? 'Đạt' : 'Không đạt', `Khong chon SP: ${sh(ui)}; ban ghi tao ra=${camp('G5 Khong SP') ? 'co' : 'khong'}.`, 'evidence/g5_UC38.1-05.png');
    // 06
    await L.go(page, 'admin_flash_sales');
    const dup = await getFlash(page, 'index.php?r=admin_flash_sale_save', basePairs('G5 Trung SP', [[P1, 280000], [P1, 270000]]));
    const nf = await getFlash(page, 'index.php?r=admin_flash_sale_save', basePairs('G5 Khong Co SP', [['G5-NOPE', 280000]]));
    const ina = await getFlash(page, 'index.php?r=admin_flash_sale_save', basePairs('G5 SP Ngung', [[P2, 280000]]));
    rec('TC-UC38.1-06', dup === `Sản phẩm #${P1} bị trùng lặp bên trong cùng một chiến dịch.` && nf === 'Sản phẩm #G5-NOPE không tồn tại trong danh mục.' && /ngưng hoạt động/.test(ina || '') ? 'Đạt' : 'Không đạt', `Giao dien khong cho chon trung (dong da them bi vo hieu); gui thang tu form: SP trung -> "${dup}"; SP khong ton tai -> "${nf}"; SP ngung hoat dong -> "${ina}". Khong tao ban ghi: ${mongo(`db.flash_sale_campaigns.countDocuments({ten_campaign:/^G5 (Trung|Khong Co|SP Ngung)/})`)}.`);
    // 07
    await openForm(page); await setForm(page, { ...full, name: 'G5 Gia Cao', products: [{ pid: P1, price: 400000 }] });
    await L.shot(page, 'g5_UC38.1-07');
    const rowMsg = await page.locator(`tr[data-product-id="${P1}"] .price-validation-msg`).innerText().catch(() => '');
    ui = await submit(page);
    const z = await getFlash(page, 'index.php?r=admin_flash_sale_save', basePairs('G5 Gia Khong', [[P1, 0]]));
    rec('TC-UC38.1-07', ui.flash?.text === `Giá Flash Sale (400.000 đ) phải nhỏ hơn giá niêm yết (350.000 đ) của sản phẩm #${P1}.` && z === `Giá Flash Sale của sản phẩm #${P1} phải lớn hơn 0.` && !camp('G5 Gia Cao') ? 'Đạt' : 'Không đạt', `Gia FS 400000 > niem yet 350000: canh bao tren dong="${rowMsg.trim()}"; bam Tao moi: ${sh(ui)}. Gia FS 0: "${z}". Khong tao ban ghi.`, 'evidence/g5_UC38.1-07.png');
    // 08
    mongo(`db.runCommand({collMod:'flash_sale_campaigns',validator:{ten_campaign:{$ne:'G5-FAIL'}},validationLevel:'strict',validationAction:'error'})`);
    try { await openForm(page); await setForm(page, { ...full, name: 'G5-FAIL' }); r = await submit(page); } finally { mongo(`db.runCommand({collMod:'flash_sale_campaigns',validator:{},validationLevel:'off'})`); }
    await L.shot(page, 'g5_UC38.1-08');
    const t8 = r.flash?.text || '';
    rec('TC-UC38.1-08', t8 === 'Lỗi lưu chiến dịch Flash Sale.' ? 'Đạt' : 'Không đạt', `${t8 === 'Lỗi lưu chiến dịch Flash Sale.' ? '' : '[DOC] '}Gia lap loi ghi (validator tam, da go): ${sh(r)}; khong tao ban ghi (${camp('G5-FAIL') ? 'co' : 'khong'}); quay lai trang tao chien dich (${page.url().split('?r=')[1]}). Tai lieu nen ghi "Lỗi lưu chiến dịch: <ly do>" (FlashSaleCampaign.php:570).`, 'evidence/g5_UC38.1-08.png');

    // ===== 38.2
    await openForm(page, idC);
    const pre = await page.evaluate(() => ({ ten: document.querySelector('#inputTenCampaign').value, gia: document.querySelector('.flash-price-input')?.value, btn: document.querySelector('#flashSaleForm button[type=submit]').innerText.trim(), h: document.querySelector('h1,h2,h3,.fw-bold')?.innerText }));
    await page.locator('.flash-price-input').first().fill('270000');
    r = await submit(page);
    const c2 = campById(idC);
    await L.shot(page, 'g5_UC38.2-01');
    rec('TC-UC38.2-01', r.flash?.text === 'Cập nhật chiến dịch Flash Sale thành công.' && c2.items[0].flash_price === 270000 && /Lưu cập nhật chiến dịch/.test(pre.btn) ? 'Đạt' : 'Không đạt', `Bam Chinh sua: form dien san ten="${pre.ten}", gia FS=${pre.gia}, nut "${pre.btn}". Doi gia 280000 -> 270000: ${sh(r)}; CSDL flash_price=${c2.items[0].flash_price}.`, 'evidence/g5_UC38.2-01.png');
    await openForm(page, idC); await page.locator('.flash-price-input').first().fill('250000');
    await L.go(page, 'admin_dashboard');
    rec('TC-UC38.2-02', campById(idC).items[0].flash_price === 270000 ? 'Đạt' : 'Không đạt', `Sua gia thanh 250000 roi chuyen trang khong luu: CSDL flash_price van = ${campById(idC).items[0].flash_price}.`);
    await openForm(page, idC); await page.locator('#inputTenCampaign').fill(''); ui = await submit(page); sv = await submit(page, { server: true });
    rec('TC-UC38.2-03', ui.dialogs[0] === 'Tên chiến dịch Flash Sale không được để trống.' && sv.flash?.text === 'Tên chiến dịch Flash Sale không được để trống.' ? 'Đạt' : 'Không đạt', `Xoa trong ten: giao dien alert ${JSON.stringify(ui.dialogs)}; vuot client: ${sh(sv)}.`);
    await openForm(page, idC); await page.locator('#inputStartAt').fill('2026-12-12T20:00'); await page.locator('#inputEndAt').fill('2026-12-12T10:00'); ui = await submit(page); sv = await submit(page, { server: true });
    rec('TC-UC38.2-04', ui.dialogs[0] === 'Thời gian kết thúc phải lớn hơn thời gian bắt đầu.' && sv.flash?.text === 'Thời gian kết thúc phải lớn hơn thời gian bắt đầu.' ? 'Đạt' : 'Không đạt', `Bat dau 20:00 > ket thuc 10:00: giao dien ${JSON.stringify(ui.dialogs)}; vuot client: ${sh(sv)}.`);
    await openForm(page, idC); await page.locator('.remove-product-btn').first().click(); r = await submit(page);
    rec('TC-UC38.2-05', r.flash?.text === 'Chiến dịch Flash Sale phải có ít nhất một sản phẩm tham gia.' && campById(idC).items.length === 1 ? 'Đạt' : 'Không đạt', `Go het SP khoi chien dich: ${sh(r)}; CSDL con ${campById(idC).items.length} SP.`);
    const cd = await getFlash(page, 'index.php?r=admin_flash_sale_save', [['ma_campaign', String(idC)], ...basePairs('G5 12.12', [[P1, 270000], [P1, 260000]])]);
    const cn = await getFlash(page, 'index.php?r=admin_flash_sale_save', [['ma_campaign', String(idC)], ...basePairs('G5 12.12', [['G5-NOPE', 270000]])]);
    const ci = await getFlash(page, 'index.php?r=admin_flash_sale_save', [['ma_campaign', String(idC)], ...basePairs('G5 12.12', [[P2, 270000]])]);
    rec('TC-UC38.2-06', cd === `Sản phẩm #${P1} bị trùng lặp bên trong cùng một chiến dịch.` && cn === 'Sản phẩm #G5-NOPE không tồn tại trong danh mục.' && /ngưng hoạt động/.test(ci || '') ? 'Đạt' : 'Không đạt', `Gui thang form sua: trung -> "${cd}"; khong ton tai -> "${cn}"; ngung hoat dong -> "${ci}".`);
    await openForm(page, idC); await page.locator('.flash-price-input').first().fill('400000'); r = await submit(page);
    const z2 = await getFlash(page, 'index.php?r=admin_flash_sale_save', [['ma_campaign', String(idC)], ...basePairs('G5 12.12', [[P1, 0]])]);
    rec('TC-UC38.2-07', r.flash?.text === `Giá Flash Sale (400.000 đ) phải nhỏ hơn giá niêm yết (350.000 đ) của sản phẩm #${P1}.` && z2 === `Giá Flash Sale của sản phẩm #${P1} phải lớn hơn 0.` && campById(idC).items[0].flash_price === 270000 ? 'Đạt' : 'Không đạt', `Gia FS 400000: ${sh(r)}. Gia FS 0: "${z2}". CSDL flash_price van=${campById(idC).items[0].flash_price}.`);
    mongo(`db.runCommand({collMod:'flash_sale_campaigns',validator:{ten_campaign:{$ne:'G5-FAIL'}},validationLevel:'strict',validationAction:'error'})`);
    try { await openForm(page, idC); await page.locator('#inputTenCampaign').fill('G5-FAIL'); r = await submit(page); } finally { mongo(`db.runCommand({collMod:'flash_sale_campaigns',validator:{},validationLevel:'off'})`); }
    const t82 = r.flash?.text || '';
    rec('TC-UC38.2-08', t82 === 'Lỗi lưu chiến dịch Flash Sale.' ? 'Đạt' : 'Không đạt', `${t82 === 'Lỗi lưu chiến dịch Flash Sale.' ? '' : '[DOC] '}Gia lap loi ghi khi sua: ${sh(r)}; ten CSDL van="${campById(idC).ten_campaign}"; quay lai trang chinh sua (${page.url().split('?r=')[1]}).`);

    // ===== 38.3
    await L.go(page, 'admin_flash_sales'); await stripPopups(page);
    const tog = async (id, mode = 'accept') => { await L.go(page, 'admin_flash_sales'); await stripPopups(page); page.dialogs.length = 0; page.dialogMode = mode; const a = page.locator(`a[href*="admin_flash_sale_toggle&id=${id}"]`).first(); const nav = page.waitForNavigation({ timeout: 8000, waitUntil: 'domcontentloaded' }).then(() => true).catch(() => false); const title = await a.getAttribute('title'); await a.click(); const n = await nav; return { navigated: n, title, flash: n ? await flashMsg(page) : null, dialogs: [...page.dialogs] }; };
    const off = await tog(idC); const stOff = campById(idC).is_active;
    const on = await tog(idC); const stOn = campById(idC).is_active;
    await L.shot(page, 'g5_UC38.3-01');
    rec('TC-UC38.3-01', off.flash?.text === 'Đã tắt chiến dịch Flash Sale thành công.' && stOff === false && on.flash?.text === 'Đã bật kích hoạt chiến dịch Flash Sale.' && stOn === true ? 'Đạt' : 'Không đạt', `Tat: nut "${off.title}", hop thoai=${JSON.stringify(off.dialogs)}, ${off.flash ? `"${off.flash.text}"` : 'khong thong bao'}, is_active=${stOff}. Bat lai: nut "${on.title}", hop thoai=${JSON.stringify(on.dialogs)}, ${on.flash ? `"${on.flash.text}"` : 'khong thong bao'}, is_active=${stOn}.`, 'evidence/g5_UC38.3-01.png');
    const cx = await tog(idC, 'dismiss');
    rec('TC-UC38.3-02', !cx.flash && campById(idC).is_active === true ? 'Đạt' : 'Không đạt', `Bam nut, chon Huy: hop thoai=${JSON.stringify(cx.dialogs)}; khong chuyen trang; is_active van=${campById(idC).is_active}.`);
    const nf1 = await getGet(page, 'index.php?r=admin_flash_sale_toggle&id=999999');
    const nf0 = await getGet(page, 'index.php?r=admin_flash_sale_toggle&id=0');
    rec('TC-UC38.3-03', nf1 === 'Không tìm thấy chiến dịch để thay đổi trạng thái.' && nf0 === 'Mã chiến dịch không hợp lệ.' ? 'Đạt' : 'Không đạt', `Chien dich khong ton tai (id 999999): "${nf1}"; ma khong hop le (id 0): "${nf0}"; khong doi trang thai.`);
    await insertCamp('G5-FAIL', true, 86400000 * 20, 86400000 * 21, 970002); const idF = 970002;
    mongo(`db.runCommand({collMod:'flash_sale_campaigns',validator:{ten_campaign:{$ne:'G5-FAIL'}},validationLevel:'strict',validationAction:'error'})`);
    let t4;
    try { t4 = await tog(idF); } finally { mongo(`db.runCommand({collMod:'flash_sale_campaigns',validator:{},validationLevel:'off'})`); }
    const stF = campById(idF).is_active;
    await L.shot(page, 'g5_UC38.3-04');
    rec('TC-UC38.3-04', t4.flash?.type === 'error' && stF === true && /không đổi được|Không thể/.test(t4.flash?.text || '') ? 'Đạt' : 'Không đạt', `${/không đổi được|Không thể/.test(t4.flash?.text || '') ? '' : '[CODE] '}Gia lap loi ghi (validator tam, da go) khi bat/tat: thong bao "${t4.flash?.text}"; is_active giu nguyen=${stF}. He thong bao nham la "khong tim thay chien dich" thay vi bao khong doi duoc trang thai (FlashSaleCampaign.php::toggleCampaign nuot ngoai le va tra null, controller adminFlashSaleToggle coi null la khong tim thay).`, 'evidence/g5_UC38.3-04.png');
    mongo(`db.flash_sale_campaigns.deleteMany({ma_campaign:${idF}})`);

    // ===== 38.4
    await insertCamp('G5 11.11', false, -86400000 * 30, -86400000 * 29, 970003);
    await insertCamp('G5 Dang Dien Ra', true, -3600000, 3 * 3600000, 970004);
    const del = async (id, mode = 'accept') => { await L.go(page, 'admin_flash_sales'); await stripPopups(page); page.dialogs.length = 0; page.dialogMode = mode; const a = page.locator(`a[href*="admin_flash_sale_delete&id=${id}"]`).first(); const nav = page.waitForNavigation({ timeout: 8000, waitUntil: 'domcontentloaded' }).then(() => true).catch(() => false); await a.click(); const n = await nav; return { navigated: n, flash: n ? await flashMsg(page) : null, dialogs: [...page.dialogs] }; };
    let d = await del(970003, 'dismiss');
    rec('TC-UC38.4-02', !d.flash && campById(970003) ? 'Đạt' : 'Không đạt', `Bam Xoa, chon Huy: hop thoai=${JSON.stringify(d.dialogs)}; khong chuyen trang; chien dich con trong CSDL.`);
    d = await del(970003);
    await L.shot(page, 'g5_UC38.4-01');
    rec('TC-UC38.4-01', d.flash?.text === 'Đã xóa chiến dịch Flash Sale #970003 thành công.' && !campById(970003) && d.dialogs[0] === 'Bạn có chắc chắn muốn xóa chiến dịch này? Hành động này không thể hoàn tác.' ? 'Đạt' : 'Không đạt', `Xoa "G5 11.11" (da tat, da ket thuc): hop thoai=${JSON.stringify(d.dialogs)}; ${sh(d)}; con trong CSDL=${campById(970003) ? 'co' : 'khong'}.`, 'evidence/g5_UC38.4-01.png');
    d = await del(970004);
    await L.shot(page, 'g5_UC38.4-03');
    rec('TC-UC38.4-03', d.flash?.text === 'Không thể xóa chiến dịch đang diễn ra. Vui lòng tắt chiến dịch trước khi xóa.' && campById(970004) ? 'Đạt' : 'Không đạt', `Xoa chien dich dang bat va trong khung gio dien ra: ${sh(d)}; chien dich con nguyen.`, 'evidence/g5_UC38.4-03.png');
    rec('TC-UC38.4-04', 'Không chạy được', 'Khong gia lap an toan loi ghi khi XOA: validator Mongo chi chan them/sua, khong chan xoa; khong tat Mongo dung chung, failCommand khong duoc phep. Thong bao du phong trong ma: "Không thể xóa chiến dịch: <ly do>" (QuanTriController.php::adminFlashSaleDelete) chua quan sat that.');
  } finally {
    try { mongo(`db.runCommand({collMod:'flash_sale_campaigns',validator:{},validationLevel:'off'})`); } catch (e) {}
    mongo(`(db.flash_sale_campaigns.deleteMany({ten_campaign:/^G5/}), db.san_pham.deleteMany({ma_san_pham:{$in:[${P1},${P2}]}}), 1)`);
    await browser.close();
  }
})().catch((e) => { console.error('LOI SCRIPT', e); process.exit(1); });
