const G = require('./g3lib.cjs');
const sel = (page, s) => page.locator(s);
async function applyVoucher(page, code) {
  await page.fill('#checkoutVoucherCode', code);
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('button[formaction*="apdung_voucher"]')]);
  await G.dismissPopups(page);
}
async function applyPoints(page, n) {
  await page.fill('#checkoutPointsToUse', String(n));
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('button[formaction*="apdung_diem"]')]);
  await G.dismissPopups(page);
}
async function order(page) {
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('button.btn-order')]);
  await G.dismissPopups(page);
}
(async () => {
  const only = process.argv[2];
  G.seedProducts(); G.seedVouchers();
  G.mongo(`(db.khach_hang.updateOne({ma_kh:${G.MA}},{$set:{diemtl:800}}),1)`);
  G.flush();
  const { browser, page } = await G.sess(G.KA);
  const prep = async (items) => { await G.clearCart(page); for (const [id, q] of items) await G.addCart(page, id, q); await G.goCheckout(page); };
  const run = async (code, fn) => { if (only && only !== code) return; try { await fn(); } catch (e) { G.record(code, 'Không chạy được', 'Lỗi script: ' + e.message.slice(0, 300)); } };

  await run('TC-UC17-01', async () => {
    const s1 = G.stock(960001), s2 = G.stock(960002);
    const vBefore = G.mongo(`db.voucher.findOne({ma_code:'G3SALE10'}).so_luong_da_dung`);
    await prep([[960001, 1], [960002, 1]]);
    const url1 = page.url();
    await applyVoucher(page, 'G3SALE10'); const f1 = await G.flashText(page);
    await applyPoints(page, 100); const f2 = await G.flashText(page);
    const total = await G.txt(page);
    await page.check('#paymentMethodCod');
    await order(page);
    const f3 = await G.flashText(page); const url = page.url();
    const o = G.newestOrder(G.MA);
    const items = G.mongo(`db.chi_tiet_hoa_don.find({ma_hoa_don:${o.ma_hoa_don}}).toArray().map(x=>[x.ma_san_pham,x.so_luong,x.don_gia])`);
    const vAfter = G.mongo(`db.voucher.findOne({ma_code:'G3SALE10'}).so_luong_da_dung`);
    const kh = G.mongo(`db.khach_hang.findOne({ma_kh:${G.MA}}).diemtl`);
    await G.shot(page, 'uc17_01_camon');
    const ok = /Đặt hàng thành công\. Cảm ơn bạn đã mua sắm tại SkinSyntax\./.test(f3) && /camon/.test(url) && G.stock(960001) == s1 - 1 && G.stock(960002) == s2 - 1 && vAfter == vBefore + 1 && o.diem_su_dung == 100 && o.so_tien_giam == 25000;
    G.record('TC-UC17-01', ok ? 'Đạt' : 'Không đạt', `Voucher: "${f1}"; điểm: "${f2}"; đặt xong url=${url} thông báo="${f3}"; đơn #${o.ma_hoa_don} tam_tinh=${o.tam_tinh} giảm voucher=${o.so_tien_giam} (${o.ma_giam_gia}) điểm dùng=${o.diem_su_dung} giảm điểm=${o.tien_giam_diem} tổng=${o.tong_tien} trạng thái=${o.trang_thai}/${o.status_thanh_toan}; dòng=${JSON.stringify(items)}; tồn kho ${s1}->${G.stock(960001)}, ${s2}->${G.stock(960002)}; voucher đã dùng ${vBefore}->${vAfter}; điểm KH sau=${kh}`, 'evidence/uc17_01_camon.png');
  });

  await run('TC-UC17-02', async () => {
    await prep([[960001, 1]]);
    await applyVoucher(page, 'G3HETHAN'); const a = await G.flashText(page);
    await G.shot(page, 'uc17_02');
    const u = page.url();
    await applyVoucher(page, 'G3HETLUOT'); const b = await G.flashText(page);
    const ok = /Mã giảm giá đã hết hạn\./.test(a) && /Mã giảm giá đã hết lượt sử dụng\./.test(b) && /thanhtoan/.test(u);
    G.record('TC-UC17-02', ok ? 'Đạt' : 'Không đạt', `Mã hết hạn: "${a}"; mã hết lượt: "${b}"; vẫn ở trang ${u}`, 'evidence/uc17_02.png');
  });

  await run('TC-UC17-03', async () => {
    G.mongo(`(db.khach_hang.updateOne({ma_kh:${G.MA}},{$set:{diemtl:800}}),1)`); await prep([[960001, 1]]);
    await applyPoints(page, 0); const a = await G.flashText(page); await G.shot(page, 'uc17_03');
    const ok = /Vui lòng nhập số điểm hợp lệ để áp dụng\./.test(a);
    G.record('TC-UC17-03', ok ? 'Đạt' : 'Không đạt', `Nhập 0 điểm: "${a}"; url=${page.url()}`, 'evidence/uc17_03.png');
  });

  await run('TC-UC17-04', async () => {
    G.mongo(`(db.khach_hang.updateOne({ma_kh:${G.MA}},{$set:{diemtl:800}}),1)`); await prep([[960003, 5]]);
    await applyPoints(page, 5000); const a = await G.flashText(page); await G.shot(page, 'uc17_04');
    const ok = /Đã áp dụng 800 điểm thành viên cho đơn hàng\./.test(a);
    G.record('TC-UC17-04', ok ? 'Đạt' : 'Không đạt', `Nhập 5000 điểm (tài khoản 800 điểm, đơn 1.000.000đ): "${a}"`, 'evidence/uc17_04.png');
  });
  await browser.close();
})();
