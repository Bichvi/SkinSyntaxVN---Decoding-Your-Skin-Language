const X = require('./g5uc35lib.cjs');
const { L, rec, mongo, session, flashMsg, stripPopups } = X;
const fs = require('fs');
const ID = 950101, CANC = 950102, PEND = 950103, BAD = 950104;
function mk(id, status, norm, extra = '') {
  return `db.hoa_don.insertOne({ma_hoa_don:NumberInt(${id}),ma_kh:NumberInt(900279),ten_nguoi_nhan:'G5 Nguoi Nhan',sdt_nguoi_nhan:'0900000005',dia_chi_giao_hang:'12 Nguyen Van Bao, Go Vap, TP.HCM',phi_van_chuyen:30000,tam_tinh:500000,so_tien_giam:0,tong_tien:530000,hinh_thuc_thanh_toan:'cod',status_thanh_toan:'Chưa thanh toán',trang_thai:'${status}',trang_thai_normalized:'${norm}',ngay_dat:new Date()${extra}})`;
}
(async () => {
  mongo(`(db.hoa_don.deleteMany({ma_hoa_don:{$in:[${ID},${CANC},${PEND},${BAD}]}}), db.chi_tiet_hoa_don.deleteMany({ma_hoa_don:{$in:[${ID},${CANC},${PEND},${BAD}]}}), 1)`);
  mongo(`(${mk(ID, 'Đã xác nhận', 'confirmed')}, ${mk(CANC, 'Đã hủy', 'cancelled')}, ${mk(PEND, 'Chờ xử lý', 'pending')}, db.chi_tiet_hoa_don.insertMany([{id:NumberInt(950201),ma_hoa_don:NumberInt(${ID}),ma_san_pham:'109',so_luong:1,don_gia:298000},{id:NumberInt(950202),ma_hoa_don:NumberInt(${ID}),ma_san_pham:'4',so_luong:1,don_gia:201000}]), 1)`);
  const { browser, ctx, page } = await session('nv.g5@example.com');
  await ctx.addInitScript(() => { window.__printed = 0; window.print = () => { window.__printed++; }; });
  const status = (id) => mongo(`db.hoa_don.findOne({ma_hoa_don:${id}},{trang_thai:1}).trang_thai`);
  try {
    // ===== 01
    await L.go(page, 'staff_orders', `&detail=${ID}`); await stripPopups(page);
    const btnInv = page.getByRole('link', { name: /In hóa đơn/ }); const btnDel = page.getByRole('link', { name: /In phiếu giao hàng/ });
    const hasBtns = (await btnInv.count()) > 0 && (await btnDel.count()) > 0;
    await L.shot(page, 'g5_UC39-01_detail');
    const [pop] = await Promise.all([ctx.waitForEvent('page'), btnInv.click()]);
    await pop.waitForLoadState('domcontentloaded');
    const t1 = await pop.evaluate(() => ({ title: document.title, rows: document.querySelectorAll('tbody tr').length, doc: document.querySelector('.doc-title')?.innerText, printBtn: document.querySelector('.toolbar button')?.innerText, text: document.body.innerText.slice(0, 400).replace(/\s+/g, ' ') }));
    await L.shot(pop, 'g5_UC39-01_invoice');
    const pdfPath = `${__dirname}/evidence/g5_UC39-01_invoice.pdf`;
    await pop.pdf({ path: pdfPath, format: 'A4', printBackground: true });
    await pop.waitForTimeout(1500);
    const autoPrinted = await pop.evaluate(() => window.__printed);
    await pop.locator('.toolbar button').click();
    const printed = await pop.evaluate(() => window.__printed);
    const pdfSize = fs.statSync(pdfPath).size;
    const [pop2] = await Promise.all([ctx.waitForEvent('page'), btnDel.click()]);
    await pop2.waitForLoadState('domcontentloaded');
    const t2 = await pop2.evaluate(() => ({ title: document.title, doc: document.querySelector('.doc-title')?.innerText }));
    await pop.close(); await pop2.close();
    rec('TC-UC39-01', hasBtns && /Hóa đơn bán hàng #950101/.test(t1.title) && t1.rows === 2 && t1.printBtn === 'In' && printed === autoPrinted + 1 && autoPrinted >= 1 && pdfSize > 1000 && /phiếu giao hàng/i.test(t2.doc || '') ? 'Đạt' : 'Không đạt', `Don #${ID} (Da xac nhan, 2 SP) o chi tiet don trang Xu ly don hang: co nut "In hoa don" va "In phieu giao hang". Bam "In hoa don" mo TAB MOI tieu de "${t1.title}", tieu de chung tu "${t1.doc}", ${t1.rows} dong san pham, nut "${t1.printBtn}" (trang tu goi window.print ${autoPrinted} lan ngay khi mo (setTimeout 350ms), bam nut In goi them 1 lan, tong ${printed}; hop thoai in cua trinh duyet khong dieu khien duoc nen xuat PDF bang page.pdf, ${pdfSize} byte). "In phieu giao hang" mo tab moi "${t2.doc}". Trang thai don van "${status(ID)}".`, 'evidence/g5_UC39-01_invoice.png');

    // ===== 02
    const miss = await page.evaluate(async () => { const x = await fetch('index.php?r=staff_orders&print_invoice=99999999', { credentials: 'same-origin' }); const t = await x.text(); const d = new DOMParser().parseFromString(t, 'text/html'); const e = d.querySelector('.alert-success,.alert-danger'); return { url: x.url, flash: e ? e.textContent.trim() : null }; });
    await L.go(page, 'staff_orders', '&print_delivery=99999999'); const f2 = await flashMsg(page);
    await L.shot(page, 'g5_UC39-02');
    rec('TC-UC39-02', f2?.text === 'Không tìm thấy đơn hàng cần in.' ? 'Đạt' : 'Không đạt', `Mo ban in voi ma don khong ton tai (99999999): ${f2 ? `"${f2.text}" (${f2.type})` : 'khong co thong bao'}; chuyen ve ${page.url().split('?r=')[1]}. (Qua fetch: "${miss.flash}")`, 'evidence/g5_UC39-02.png');

    // ===== 03
    await L.go(page, 'staff_orders', `&print_invoice=${CANC}`); const f3 = await flashMsg(page); const u3 = page.url();
    await L.shot(page, 'g5_UC39-03');
    await L.go(page, 'staff_orders', `&print_delivery=${PEND}`); const f3b = await flashMsg(page);
    rec('TC-UC39-03', f3?.text === 'Không thể xuất hóa đơn cho đơn hàng chưa xác nhận hoặc đã bị hủy.' && f3b?.text === f3?.text ? 'Đạt' : 'Không đạt', `Don Da huy #${CANC}: "${f3?.text}" (${f3?.type}), chuyen ve ${u3.split('?r=')[1]}. Don Cho xu ly #${PEND} (in phieu giao): "${f3b?.text}". Khong mo ban in.`, 'evidence/g5_UC39-03.png');

    // ===== 04
    const before = status(ID);
    await L.go(page, 'staff_orders', `&detail=${ID}`);
    const [pop3] = await Promise.all([ctx.waitForEvent('page'), page.getByRole('link', { name: /In hóa đơn/ }).click()]);
    await pop3.waitForLoadState('domcontentloaded');
    await pop3.locator('.toolbar button').click(); // hop thoai in bi huy: khong co gi xay ra phia may chu
    await pop3.close();
    const stay = page.url().includes('staff_orders') && page.url().includes(`detail=${ID}`);
    rec('TC-UC39-04', status(ID) === before && stay ? 'Đạt' : 'Không đạt', `Mo ban in roi huy hop thoai in (hop thoai in goc cua Chrome khong dieu khien duoc trong che do headless; gia lap bang window.print tra ve ngay) va dong tab: trang thai don van "${status(ID)}" (truoc: "${before}"); trang chi tiet don van mo (${page.url().split('?r=')[1]}). Ban in chi la GET doc-only nen khong co thay doi du lieu.`);

    // ===== 05
    mongo(`(${mk(BAD, 'Đã xác nhận', 'confirmed', ",ten_nguoi_nhan_x:1").replace("hinh_thuc_thanh_toan:'cod'", "hinh_thuc_thanh_toan:['x','y']")}, db.chi_tiet_hoa_don.insertOne({id:NumberInt(950203),ma_hoa_don:NumberInt(${BAD}),ma_san_pham:'109',so_luong:1,don_gia:298000}), 1)`);
    const resp = await page.evaluate(async (id) => { const x = await fetch(`index.php?r=staff_orders&print_invoice=${id}`, { credentials: 'same-origin' }); const t = await x.text(); return { status: x.status, url: x.url, len: t.length, head: t.replace(/\s+/g, ' ').slice(0, 200), hasBack: /staff_orders/.test(t) }; }, BAD);
    await L.go(page, 'staff_orders', `&print_invoice=${BAD}`);
    const body = await page.evaluate(() => document.body.innerText.trim().slice(0, 200));
    await L.shot(page, 'g5_UC39-05');
    mongo(`(db.hoa_don.deleteMany({ma_hoa_don:${BAD}}), db.chi_tiet_hoa_don.deleteMany({ma_hoa_don:${BAD}}), 1)`);
    const okErr = resp.status !== 200 || /lỗi|không thể/i.test(body);
    rec('TC-UC39-05', okErr && /lỗi|không/i.test(body) ? 'Đạt' : 'Không đạt', `${okErr && /lỗi|không/i.test(body) ? '' : '[CODE] '}Gia lap loi du lieu (don #${BAD} co hinh_thuc_thanh_toan sai kieu mang, do chinh nhom tao): GET in hoa don -> HTTP ${resp.status}, noi dung trang: "${body}" (do dai ${resp.len}); khong co thong bao loi than thien va khong co nut quay lai chi tiet don. Nguyen nhan: order_print.php::h() nhan mang gay loi xu ly, handleOrderPrintRequest (QuanTriController.php) khong bat ngoai le.`, 'evidence/g5_UC39-05.png');
  } finally {
    mongo(`(db.hoa_don.deleteMany({ma_hoa_don:{$in:[${ID},${CANC},${PEND},${BAD}]}}), db.chi_tiet_hoa_don.deleteMany({ma_hoa_don:{$in:[${ID},${CANC},${PEND},${BAD}]}}), 1)`);
    await browser.close();
  }
})().catch((e) => { console.error('LOI SCRIPT', e); process.exit(1); });
