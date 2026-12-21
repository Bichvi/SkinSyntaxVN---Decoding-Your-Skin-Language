const G = require('./g3lib.cjs');
const nav = (page, sel) => Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click(sel)]).then(() => G.dismissPopups(page));
const resetPts = () => G.mongo(`(db.khach_hang.updateOne({ma_kh:${G.MA}},{$set:{diemtl:800}}),1)`);
const webhook = (body) => G.sh(['exec', 'sst-php', 'sh', '-c', `curl -s -X POST -H 'Content-Type: application/json' -H "X-Webhook-Secret: $BANK_TRANSFER_WEBHOOK_SECRET" -d '${JSON.stringify(body)}' 'http://sst-nginx/index.php?r=admin_sepay_webhook' -w ' HTTP%{http_code}'`]);
(async () => {
  const only = process.argv[2];
  G.seedProducts(); G.seedVouchers(); resetPts(); G.flush();
  const { browser, ctx, page } = await G.sess(G.KA);
  const prep = async (items) => { await G.clearCart(page); for (const [id, q] of items) await G.addCart(page, id, q); await G.goCheckout(page); };
  const run = async (code, fn) => { if (only && !only.split(',').includes(code)) return; try { await fn(); } catch (e) { G.record(code, 'Không chạy được', 'Lỗi script: ' + e.message.slice(0, 300)); } };
  const fillNew = (name, phone) => page.evaluate(([name, phone]) => { document.querySelector('#addressChoiceNew').checked = true; document.querySelector('#checkoutForm').noValidate = true; document.querySelector('#checkoutReceiverName').value = name; document.querySelector('#checkoutReceiverPhone').value = phone; document.querySelector('#checkoutReceiverProvince').value = 'TPHCM'; document.querySelector('#checkoutReceiverDistrict').value = 'Go Vap'; document.querySelector('#checkoutReceiverWard').value = 'Phuong 4'; document.querySelector('#checkoutReceiverAddressDetail').value = '12 Nguyen Van Bao'; }, [name, phone]);
  const cnt = () => G.mongo(`db.hoa_don.countDocuments({ma_kh:${G.MA}})`);

  await run('TC-UC17-05', async () => {
    await prep([[960001, 1]]);
    const dis = await page.evaluate(() => { const e = document.querySelector('#paymentMethodBankQr'); return e ? { disabled: e.disabled } : null; });
    if (!dis || dis.disabled) { G.record('TC-UC17-05', 'Không chạy được', `Tùy chọn chuyển khoản QR không dùng được trên trang thanh toán môi trường sst (${JSON.stringify(dis)}); cấu hình số tài khoản/tên tài khoản ngân hàng trống nên QR bị tắt`); return; }
    await page.check('#paymentMethodBankQr'); await nav(page, 'button.btn-order');
    const f = await G.flashText(page); const o = G.newestOrder(G.MA);
    const hasQr = await page.evaluate(() => !!document.querySelector('img[src*="vietqr"],img[alt*="QR"]'));
    const w = webhook({ transferType: 'in', amount: o.tong_tien, content: 'SKIN HD' + o.ma_hoa_don, referenceCode: 'G3REF' + o.ma_hoa_don });
    const o2 = G.mongo(`db.hoa_don.findOne({ma_hoa_don:${o.ma_hoa_don}})`);
    await G.shot(page, 'uc17_05');
    const ok = o.status_thanh_toan === 'Chờ chuyển khoản' && hasQr && o2.status_thanh_toan === 'Đã thanh toán';
    G.record('TC-UC17-05', ok ? 'Đạt' : 'Không đạt', `thông báo="${f}"; đơn #${o.ma_hoa_don} status=${o.status_thanh_toan}; hiện QR=${hasQr}; webhook=${w}; sau webhook status=${o2.status_thanh_toan}/${o2.trang_thai}`, 'evidence/uc17_05.png');
  });

  await run('TC-UC17-06', async () => {
    await prep([[960001, 1]]);
    await ctx.clearCookies();
    await nav(page, 'button.btn-order');
    const f = await G.flashText(page); await G.shot(page, 'uc17_06');
    const ok = /Vui lòng đăng nhập để đặt hàng\./.test(f) && /dangnhap|auth=login/.test(page.url());
    G.record('TC-UC17-06', ok ? 'Đạt' : 'Không đạt', `Xóa cookie phiên rồi bấm ĐẶT HÀNG: url=${page.url()} thông báo="${f}"`, 'evidence/uc17_06.png');
    await G.login(page, G.KA);
  });

  await run('TC-UC17-07', async () => {
    await prep([[960001, 1]]);
    await fillNew('G3 Nguoi Nhan', '');
    const before = cnt();
    await nav(page, 'button.btn-order');
    const f = await G.flashText(page); const after = cnt();
    await G.shot(page, 'uc17_07');
    const ok = /Vui lòng điền đầy đủ thông tin nhận hàng\./.test(f) && before === after;
    G.record('TC-UC17-07', ok ? 'Đạt' : 'Không đạt', `Để trống SĐT nhận hàng (địa chỉ mới): thông báo="${f}"; số đơn ${before}->${after}; url=${page.url()}`, 'evidence/uc17_07.png');
  });

  await run('TC-UC17-08', async () => {
    G.mongo(`(db.voucher.updateOne({ma_code:'G3TAT'},{$set:{trang_thai:'active'}}),1)`);
    await prep([[960001, 1]]);
    await page.fill('#checkoutVoucherCode', 'G3TAT'); await nav(page, 'button[formaction*="apdung_voucher"]');
    const f1 = await G.flashText(page);
    G.mongo(`(db.voucher.updateOne({ma_code:'G3TAT'},{$set:{trang_thai:'inactive'}}),1)`);
    const before = cnt();
    await nav(page, 'button.btn-order');
    const f = await G.flashText(page); const after = cnt();
    await G.shot(page, 'uc17_08');
    const ok = /Mã giảm giá không còn hợp lệ\. Vui lòng kiểm tra lại đơn hàng\./.test(f) && before === after;
    G.record('TC-UC17-08', ok ? 'Đạt' : 'Không đạt', `Áp dụng: "${f1}"; admin tắt mã rồi đặt hàng: "${f}"; số đơn ${before}->${after}`, 'evidence/uc17_08.png');
  });

  await run('TC-UC17-09', async () => {
    await prep([[960001, 1]]);
    G.mongo(`(db.san_pham.updateOne({ma_san_pham:960001},{$set:{gia_ban:90000}}),1)`);
    const before = cnt();
    try { await nav(page, 'button.btn-order'); } finally { G.mongo(`(db.san_pham.updateOne({ma_san_pham:960001},{$set:{gia_ban:100000}}),1)`); }
    const f = await G.flashText(page); const after = cnt();
    await G.shot(page, 'uc17_09');
    const ok = /Một số sản phẩm ưu đãi Flash Sale vừa cập nhật giá hoặc hết hạn\. Vui lòng xác nhận lại tổng tiền trước khi đặt hàng\./.test(f) && before === after;
    G.record('TC-UC17-09', ok ? 'Đạt' : 'Không đạt', `Giá đổi giữa lúc xem và lúc đặt (giả lập bằng đổi gia_ban 100000->90000): "${f}"; số đơn ${before}->${after}; url=${page.url()}`, 'evidence/uc17_09.png');
  });

  await run('TC-UC17-10', async () => {
    G.setStock(960004, 5);
    await prep([[960004, 2]]);
    G.setStock(960004, 1);
    const before = cnt();
    await nav(page, 'button.btn-order');
    const f = await G.flashText(page); const after = cnt();
    await G.shot(page, 'uc17_10');
    const ok = /giohang/.test(page.url()) && before === after && /tồn kho|chỉ còn|hết hàng/i.test(f);
    G.record('TC-UC17-10', ok ? 'Đạt' : 'Không đạt', `Tồn kho 1, đặt 2: url=${page.url()}; thông báo="${f}"; số đơn ${before}->${after}`, 'evidence/uc17_10.png');
    G.setStock(960004, 1);
  });

  await run('TC-UC17-11', async () => {
    resetPts();
    await prep([[960001, 1]]);
    await fillNew('G3-FAIL', '0900000001');
    const s = G.stock(960001); const before = cnt();
    G.mongo(`db.runCommand({collMod:'hoa_don',validator:{ten_nguoi_nhan:{$ne:'G3-FAIL'}},validationAction:'error',validationLevel:'strict'})`);
    try { await nav(page, 'button.btn-order'); } finally { G.mongo(`db.runCommand({collMod:'hoa_don',validator:{},validationLevel:'off'})`); }
    const f = await G.flashText(page); const after = cnt();
    await G.shot(page, 'uc17_11');
    const ok = /Không thể đặt hàng lúc này\. Vui lòng thử lại\./.test(f) && /lịch sử đơn hàng/.test(f);
    G.record('TC-UC17-11', ok ? 'Đạt' : 'Không đạt', `Validator tạm chặn ghi đơn "G3-FAIL" (đã gỡ): thông báo="${f}"; số đơn ${before}->${after}; tồn kho ${s}->${G.stock(960001)}; url=${page.url()}`, 'evidence/uc17_11.png');
  });
  await browser.close();
})();
