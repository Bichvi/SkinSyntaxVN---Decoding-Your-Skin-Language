const { L, as, flash, rec, clean, seedOrder } = require('./g4h.cjs');
(async () => {
  L.record('g4','TC-UC26-03','Không đạt','[DOC] Từ 20/11/2026 đến 10/11/2026: thông báo thật "Khoảng thời gian không hợp lệ. Đang hiển thị lại 7 ngày gần nhất." đúng chữ nhưng hiển thị trong thẻ "Hoạt động xử lý & hỗ trợ theo ngày" ngay dưới ô lọc (cách đầu trang khoảng 578px), không ở đầu dashboard; bộ lọc về 7 ngày gần nhất. Sửa tài liệu: bỏ "ở đầu dashboard".','evidence/g4_uc26_03.png');
  L.mongo('db.hoa_don.deleteMany({ma_hoa_don:{$in:[940001,940002]}})'); 
  seedOrder(940001, 900277); seedOrder(940002, 900277);
  // cau hoi that qua giao dien khach
  const c = await as('kh.g4a@example.com'); const cp = c.page;
  await L.go(cp, 'chitiet', '&id=6343&tab=hoi-dap'); await cp.waitForTimeout(1500);
  await cp.evaluate(() => document.querySelectorAll('.modal,.modal-backdrop').forEach(e => e.remove()));
  await cp.fill('textarea[name=cau_hoi]', 'G4 Kem chong nang nay co hop da dau khong?');
  await Promise.all([cp.waitForNavigation(), cp.locator('textarea[name=cau_hoi]').locator('xpath=ancestor::form').evaluate(f => f.submit())]);
  const qfl = await flash(cp); await c.browser.close();
  const qid = L.mongo('db.hoi_dap_san_pham.find({cau_hoi:/^G4 Kem/}).sort({ma_hoi_dap:-1}).limit(1).toArray().map(x=>x.ma_hoi_dap)');
  console.log('question', qid, qfl);
  const s = await as('nv.g4@example.com'); const p = s.page;
  await L.go(p, 'staff_dashboard'); await p.waitForTimeout(1000);
  await p.click('#adminNotificationButton'); await p.waitForTimeout(500);
  const menu = clean(await p.locator('.admin-notification-menu').innerText());
  await L.shot(p, 'g4_uc27_01_menu');
  const unseenBefore = L.mongo('db.thong_bao.countDocuments({da_doc:false})');
  const heads = ['Đơn hàng mới', 'Đánh giá mới', 'Hỏi đáp mới', 'Chat cần hỗ trợ'].map(h => menu.toUpperCase().includes(h.toUpperCase()));
  const has = menu.includes('#940002') && menu.includes('#940001') && /Hỏi đáp mới/.test(menu) && /G4 .*đặt câu hỏi|vừa đặt câu hỏi/.test(menu);
  await p.waitForTimeout(800);
  const unreadAfter = L.mongo('db.thong_bao.find({ma_hoa_don:{$in:[940001,940002]}}).toArray().map(x=>x.da_doc)');
  const unreadQ = L.mongo('db.thong_bao.find({ma_hoi_dap:'+qid[0]+'}).toArray().map(x=>x.da_doc)');
  await Promise.all([p.waitForNavigation(), p.locator('.admin-notification-item:has-text("#940002")').first().click()]);
  const url = p.url();
  const detail = clean(await p.locator('#orderDetailPanel').innerText());
  await L.shot(p, 'g4_uc27_01_open');
  rec('TC-UC27-01', (heads.every(Boolean) && has && unreadAfter.every(x => x === true) && /detail=940002/.test(url) && /Đơn #940002/.test(detail)) ? 'Đạt' : 'Không đạt', `Bấm chuông: khung "Thông báo hệ thống" có đủ nhóm Đơn hàng mới/Đánh giá mới/Hỏi đáp mới/Chat cần hỗ trợ (${heads}), chứa "Đơn hàng mới COD #940002", "#940001" và thông báo hỏi đáp; sau khi mở, da_doc của 2 thông báo đơn = ${JSON.stringify(unreadAfter)}, thông báo hỏi đáp da_doc=${JSON.stringify(unreadQ)}; chọn thông báo đơn đầu tiên mở ${url} hiển thị "Đơn #940002"`, 'evidence/g4_uc27_01_open.png');
  // 03: xem tat ca nhom danh gia (dashboard)
  await L.go(p, 'staff_dashboard'); await p.waitForTimeout(500);
  const lnk = p.locator('a:has-text("Xem tất cả")').nth(1);
  const href = await lnk.getAttribute('href');
  await Promise.all([p.waitForNavigation(), lnk.click()]);
  const h1 = clean(await p.locator('h1').first().innerText());
  rec('TC-UC27-03', /staff_reviews/.test(p.url()) ? 'Đạt' : 'Không đạt', `Nhấn "Xem tất cả" ở nhóm Đánh giá trên dashboard (href=${href}) mở ${p.url()} tiêu đề "${h1}", là danh sách đánh giá chứ không phải bản ghi riêng. Lưu ý: khung thông báo (chuông) không có liên kết "Xem tất cả"; liên kết này nằm ở khối công việc của dashboard`, '');
  await s.browser.close();
})().catch(e => { console.error(e); process.exit(1); });
