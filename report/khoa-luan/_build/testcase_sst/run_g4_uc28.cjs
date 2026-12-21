const { L, as, flash, rec, clean, seedOrder } = require('./g4h.cjs');
const st = (id) => L.mongo(`db.hoa_don.findOne({ma_hoa_don:${id}},{trang_thai:1,ly_do_huy:1,status_thanh_toan:1,ngay_hoan_thanh:1})`);
const upd = async (p) => { await Promise.all([p.waitForNavigation(), p.click('button:has-text("Cập Nhật Đơn Hàng")')]); };
(async () => {
  L.mongo(`(function(){db.san_pham.deleteMany({ma_san_pham:940101});const d=db.san_pham.findOne({ma_san_pham:112});delete d._id;d.ma_san_pham=940101;d.ten_san_pham="G4 SP ton kho";d.so_luong_ton_kho=50;d.trang_thai="active";d.status="active";db.san_pham.insertOne(d);return 1})()`);
  seedOrder(940003, 900277); seedOrder(940004, 900277);
  seedOrder(940005, 900277, { pay: 'vnpay', ps: 'Chưa thanh toán' });
  seedOrder(940006, 900277); seedOrder(940007, 900277, { st: 'Đã hủy', norm: 'cancelled' }); seedOrder(940009, 900277, { sp: 940101 });
  seedOrder(940010, 900277);
  const s = await as('nv.g4@example.com'); const p = s.page;
  const open = async (id) => { await L.go(p, 'staff_orders', '&detail=' + id); await p.waitForTimeout(500); };
  const panel = async () => clean(await p.locator('#orderDetailPanel').innerText());
  // 28.1-01
  await L.go(p, 'staff_orders', '&q=940003'); await p.waitForTimeout(600);
  const btn = p.locator('#orderListPanel a:has-text("Xử lý ngay"), #orderListPanel a:has-text("Xem")').first();
  const btnTxt = clean(await btn.innerText());
  await Promise.all([p.waitForNavigation(), btn.click()]); await p.waitForTimeout(500);
  const d1 = await panel(); await L.shot(p, 'g4_uc281_01');
  const ok1 = /Chi tiết đơn hàng/.test(d1) && /Đơn #940003/.test(d1) && /G4/.test(d1) && /230\.000/.test(d1) && /Chờ xử lý|Chờ duyệt/.test(d1);
  rec('TC-UC28.1-01', ok1 ? 'Đạt' : 'Không đạt', `Bấm "${btnTxt}" ở đơn 940003: panel "Chi tiết đơn hàng" hiển thị: ${d1.slice(0, 700)}`, 'evidence/g4_uc281_01.png');
  // 28.1-02
  await L.go(p, 'staff_orders'); await p.waitForTimeout(500);
  const opts = await p.$$eval('select[name=status] option', o => o.map(x => [x.value, x.innerText.trim()]));
  await p.selectOption('select[name=status]', { label: 'Đang giao' });
  await p.click('button:has-text("Lọc đơn hàng")'); await p.waitForTimeout(2000);
  const rowsTxt = await p.$$eval('#orderListPanel tbody tr', t => t.map(x => x.innerText.replace(/\s+/g, ' ').trim()));
  await L.shot(p, 'g4_uc281_02');
  rec('TC-UC28.1-02', rowsTxt.length > 0 && rowsTxt.every(r => /Đang giao/.test(r)) ? 'Đạt' : 'Không đạt', `Chọn trạng thái "Đang giao" và bấm "Lọc đơn hàng": URL ${p.url()}, ${rowsTxt.length} dòng, tất cả đều "Đang giao"=${rowsTxt.every(r => /Đang giao/.test(r))}; dòng đầu: ${rowsTxt[0]}; các lựa chọn: ${JSON.stringify(opts)}`, 'evidence/g4_uc281_02.png');
  // 28.1-03
  await open(999999990); const d3 = await panel(); const rows3 = await p.$$eval('#orderListPanel tbody tr', t => t.length); const fl3 = await flash(p);
  await L.shot(p, 'g4_uc281_03');
  rec('TC-UC28.1-03', /Chưa chọn đơn hàng nào/.test(d3) && rows3 > 0 ? 'Đạt' : 'Không đạt', `Mở detail=999999990 (đơn không tồn tại): panel hiển thị "${d3.slice(0, 120)}", không có chi tiết; danh sách vẫn còn ${rows3} dòng; thông báo: ${JSON.stringify(fl3)}`, 'evidence/g4_uc281_03.png');
  // 28.2-01
  await open(940004);
  const hasBtn = await p.locator('#orderDetailPanel button:has-text("Xác Nhận Duyệt Đơn")').count();
  await Promise.all([p.waitForNavigation(), p.click('#orderDetailPanel button:has-text("Xác Nhận Duyệt Đơn")')]);
  const f1 = await flash(p); const a1 = st(940004); await L.shot(p, 'g4_uc282_01');
  await open(940010); await p.selectOption('#orderStatusSelect', { label: 'Hoàn thành' }); await upd(p);
  const f1b = await flash(p); const a1b = st(940010);
  const stock0 = L.mongo('db.san_pham.findOne({ma_san_pham:940101}).so_luong_ton_kho');
  await open(940009); await p.selectOption('#orderStatusSelect', { label: 'Đã hủy' }); await p.selectOption('select[name=ly_do_huy]', 'Het_hang'); await upd(p);
  const f1c = await flash(p); const a1c = st(940009); const stock1 = L.mongo('db.san_pham.findOne({ma_san_pham:940101}).so_luong_ton_kho');
  const ok = f1.includes('Đã cập nhật trạng thái đơn hàng.') && /Đã xác nhận/.test(a1.trang_thai);
  rec('TC-UC28.2-01', ok && f1b.includes('Đã cập nhật trạng thái đơn hàng.') && a1b.status_thanh_toan === 'Đã thanh toán' && a1b.ngay_hoan_thanh ? 'Đạt' : 'Không đạt',
    `Duyệt đơn COD 940004 (nút "Xác Nhận Duyệt Đơn" có=${hasBtn}): thông báo ${JSON.stringify(f1)}, CSDL trang_thai="${a1.trang_thai}". Hoàn thành đơn COD 940010: thông báo ${JSON.stringify(f1b)}, trang_thai="${a1b.trang_thai}", status_thanh_toan="${a1b.status_thanh_toan}", ngay_hoan_thanh=${a1b.ngay_hoan_thanh ? 'có' : 'không'}. Hủy đơn 940009 lý do "Hết hàng": thông báo ${JSON.stringify(f1c)}, trang_thai="${a1c.trang_thai}", ly_do_huy="${a1c.ly_do_huy}", tồn kho SP 940101 từ ${stock0} thành ${stock1}`, 'evidence/g4_uc282_01.png');
  // 02
  const before = st(940003); await open(940003); await p.selectOption('#orderStatusSelect', { label: 'Đang giao' }); await L.go(p, 'staff_orders'); const after = st(940003);
  rec('TC-UC28.2-02', JSON.stringify(before) === JSON.stringify(after) ? 'Đạt' : 'Không đạt', `Mở chi tiết 940003, chọn "Đang giao" nhưng không bấm cập nhật, quay về danh sách: trang_thai trước="${before.trang_thai}", sau="${after.trang_thai}"`, '');
  // 03
  await open(940005); await p.selectOption('#orderStatusSelect', { label: 'Đang giao' }); await upd(p);
  const f3 = await flash(p); const a3 = st(940005); await L.shot(p, 'g4_uc282_03');
  rec('TC-UC28.2-03', f3.includes('Đơn thanh toán online chưa được đối soát. Chỉ có thể xử lý sau khi hệ thống ghi nhận đã thanh toán.') && a3.trang_thai === 'Chờ xử lý' ? 'Đạt' : 'Không đạt', `Đơn VNPay chưa thanh toán 940005 chọn Đang giao: thông báo ${JSON.stringify(f3)}, trang_thai vẫn "${a3.trang_thai}"; URL sau đó ${p.url()}`, 'evidence/g4_uc282_03.png');
  // 04
  await open(940006); await p.selectOption('#orderStatusSelect', { label: 'Đã hủy' }); await upd(p);
  const f4 = await flash(p); const a4 = st(940006); await L.shot(p, 'g4_uc282_04');
  rec('TC-UC28.2-04', f4.includes('Vui lòng chọn lý do hủy đơn hàng.') && a4.trang_thai === 'Chờ xử lý' ? 'Đạt' : 'Không đạt', `Chọn Đã hủy, không chọn lý do: thông báo ${JSON.stringify(f4)}, trang_thai="${a4.trang_thai}", URL sau lỗi ${p.url()}`, 'evidence/g4_uc282_04.png');
  // 05
  await open(940006); await p.selectOption('#orderStatusSelect', { label: 'Đã hủy' }); await p.selectOption('select[name=ly_do_huy]', 'Khac');
  const extraField = await p.locator('#cancelReasonWrapper input, #cancelReasonWrapper textarea').count();
  await upd(p);
  const f5 = await flash(p); const a5 = st(940006); await L.shot(p, 'g4_uc282_05');
  rec('TC-UC28.2-05', /nhập lý do cụ thể/.test(f5.join(' ')) && a5.trang_thai === 'Chờ xử lý' ? 'Đạt' : 'Không đạt', `Chọn "Lý do khác" (giao diện có ${extraField} ô nhập lý do bổ sung), gửi: thông báo ${JSON.stringify(f5)}, trang_thai="${a5.trang_thai}"`, 'evidence/g4_uc282_05.png');
  // 06
  await open(940007); await p.selectOption('#orderStatusSelect', { label: 'Đang giao' }); await upd(p);
  const f6 = await flash(p); const a6 = st(940007); await L.shot(p, 'g4_uc282_06');
  rec('TC-UC28.2-06', f6.includes('Đơn hàng đã hủy không thể chuyển sang trạng thái khác.') && /hủy/i.test(a6.trang_thai) ? 'Đạt' : 'Không đạt', `Đơn đã hủy 940007 chọn Đang giao: thông báo ${JSON.stringify(f6)}, trang_thai="${a6.trang_thai}"`, 'evidence/g4_uc282_06.png');
  // 07
  seedOrder(940011, 900277); await open(940011); await p.selectOption('#orderStatusSelect', { label: 'Đang giao' });
  L.mongo('db.hoa_don.deleteOne({ma_hoa_don:940011})');
  await upd(p);
  const f7 = await flash(p); await L.shot(p, 'g4_uc282_07');
  rec('TC-UC28.2-07', f7.includes('Không tìm thấy đơn hàng cần cập nhật.') ? 'Đạt' : 'Không đạt', `Đơn 940011 bị xóa khỏi CSDL sau khi mở chi tiết rồi bấm cập nhật: thông báo ${JSON.stringify(f7)}, URL ${p.url()}`, 'evidence/g4_uc282_07.png');
  // 08
  seedOrder(940012, 900277, { extra: 'g4_fail:"G4-FAIL"' }); await open(940012); await p.selectOption('#orderStatusSelect', { label: 'Đã xác nhận' });
  L.mongo(`db.runCommand({collMod:'hoa_don',validator:{g4_fail:{$ne:'G4-FAIL'}},validationLevel:'strict'})`);
  let f8, a8;
  try { await upd(p); f8 = await flash(p); a8 = st(940012); } finally { L.mongo(`db.runCommand({collMod:'hoa_don',validator:{},validationLevel:'strict'})`); }
  await L.shot(p, 'g4_uc282_08');
  rec('TC-UC28.2-08', f8.includes('Không thể cập nhật trạng thái đơn hàng.') && a8.trang_thai === 'Chờ xử lý' ? 'Đạt' : 'Không đạt', `Gắn validator tạm trên hoa_don (chặn đơn có g4_fail=G4-FAIL, đã gỡ ngay sau đó) rồi cập nhật đơn 940012 sang Đã xác nhận: thông báo ${JSON.stringify(f8)}, trang_thai="${a8.trang_thai}"`, 'evidence/g4_uc282_08.png');
  console.log('validator now', JSON.stringify(L.mongo(`db.getCollectionInfos({name:'hoa_don'})[0].options`)));
  await s.browser.close();
})().catch(e => { console.error(e); try { L.mongo(`db.runCommand({collMod:'hoa_don',validator:{},validationLevel:'strict'})`); } catch (_) {} process.exit(1); });
