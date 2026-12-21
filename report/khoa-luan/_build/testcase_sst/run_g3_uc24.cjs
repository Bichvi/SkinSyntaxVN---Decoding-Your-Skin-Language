const G = require('./g3lib.cjs');
const only = process.argv[2] ? process.argv[2].split(',') : null;
const want = (c) => !only || only.includes(c);
const safe = async (c, fn) => { if (!want(c)) return; try { await fn(); } catch (e) { G.record(c, 'Không chạy được', 'Lỗi script: ' + e.message.slice(0, 300)); } };
(async () => {
  G.flush();
  const u = G.mkUser('c17');
  const { browser, page } = await G.sess(u.email);
  const cnt = () => G.mongo(`db.lich_su_chat.countDocuments({ma_kh:${u.ma_kh}})`);
  const send = async (pg, text) => {
    await G.go(pg, 'lichsuchat'); await G.dismissPopups(pg); await pg.waitForTimeout(800);
    await Promise.all([pg.waitForNavigation({ waitUntil: 'load' }), pg.evaluate((t) => { const f = document.querySelector('form.support-chat-widget__form'); f.noValidate = true; f.querySelector('textarea').value = t; f.requestSubmit(); }, text)]);
    await G.dismissPopups(pg); return G.flashText(pg);
  };
  await safe('TC-UC24-01', async () => {
    const m = 'Cho mình hỏi đơn hàng khi nào được giao?'; const before = cnt();
    const f = await send(page, m); const t = await G.txt(page); const row = G.mongo(`db.lich_su_chat.findOne({ma_kh:${u.ma_kh},noi_dung:${JSON.stringify(m)}})`);
    await G.shot(page, 'uc24_01');
    // phía nhân viên
    const st = await G.sess('nv.g3@example.com');
    await G.go(st.page, 'staff_chats', '&ma_kh=' + u.ma_kh); await st.page.waitForTimeout(1200); const tt = await G.txt(st.page);
    await st.browser.close();
    G.record('TC-UC24-01', row && row.ma_nv === null && t.includes(m) && tt.includes(m) ? 'Đạt' : 'Không đạt', `Gửi tin: thông báo="${f}"; url=${page.url()}; tin hiển thị phía khách=${t.includes(m)}; DB lich_su_chat có (ma_kh=${row && row.ma_kh}, ma_nv=${row && row.ma_nv}); số tin ${before}->${cnt()}; trang chat nhân viên (staff_chats&ma_kh) hiển thị tin=${tt.includes(m)}`, 'evidence/uc24_01.png');
  });
  await safe('TC-UC24-02', async () => {
    const before = cnt(); const f = await send(page, '  ');
    G.record('TC-UC24-02', /Tin nhắn không được để trống\./.test(f) && cnt() === before ? 'Đạt' : 'Không đạt', `Tin nhắn 2 dấu cách: "${f}"; số tin ${before}->${cnt()}`);
  });
  await safe('TC-UC24-03', async () => {
    await G.go(page, 'lichsuchat'); const t0 = await G.txt(page); const n0 = cnt();
    await page.reload({ waitUntil: 'load' }); const t1 = await G.txt(page);
    const st = await G.sess('nv.g3@example.com');
    const reply = 'Nhân viên G3 trả lời: đơn sẽ giao trong 2 ngày';
    const mk = G.mongo(`db.nhan_vien.findOne({email:'nv.g3@example.com'}).ma_nv`);
    const r = await G.postForm(st.page, 'staff_chat_send', { ma_kh: String(u.ma_kh), noi_dung: reply });
    await st.browser.close();
    await page.reload({ waitUntil: 'load' }); await page.waitForTimeout(800); const t2 = await G.txt(page);
    const same = t0.includes('Cho mình hỏi') && t1.includes('Cho mình hỏi') && !/Nhân viên G3 trả lời/.test(t1);
    await G.shot(page, 'uc24_03');
    G.record('TC-UC24-03', same && t2.includes(reply) ? 'Đạt' : 'Không đạt', `Chưa có phản hồi: tải lại vẫn giữ tin cũ và không thêm tin mới=${same} (số tin ${n0}); sau khi nhân viên (ma_nv=${mk}) trả lời, khách tải lại thấy phản hồi=${t2.includes(reply)}`, 'evidence/uc24_03.png');
  });
  await safe('TC-UC24-04', async () => {
    const em = 'kh.g3c18@example.com';
    G.mongo(`(function(){const H='$2y$10$HocXaOaRzCerKafLyPrIdezHUtxBWsNR8VrS9a4AF60tp6k66XMtK';db.nguoidung.deleteMany({email:'${em}'});db.khach_hang.deleteMany({email:'${em}'});const id=(db.nguoidung.find({id:{$type:'int'}}).sort({id:-1}).limit(1).toArray()[0]).id+1;db.nguoidung.insertOne({ho_ten:'Khach Test g3c18',email:'${em}',mat_khau:H,terms_agree:true,privacy_consent:true,created_at:new Date(),ngay_tao:new Date(),id:NumberInt(id),vai_tro:'khach_hang'});return 1})()`);
    const s = await G.sess(em);
    await G.go(s.page, 'lichsuchat'); await G.dismissPopups(s.page);
    // (b) tai khoan co that nhung thieu ho so: tu tao ho so
    const fb = await send(s.page, 'Tin cua tai khoan thieu ho so');
    const khb = G.mongo(`db.khach_hang.findOne({email:'${em}'})`);
    // (a) tai khoan bi xoa khoi CSDL, phien van mo
    await G.go(s.page, 'lichsuchat'); await G.dismissPopups(s.page); await s.page.waitForTimeout(500);
    G.mongo(`(function(){db.nguoidung.deleteMany({email:'${em}'});db.khach_hang.deleteMany({email:'${em}'});return 1})()`);
    await Promise.all([s.page.waitForNavigation({ waitUntil: 'load' }), s.page.evaluate((t) => { const f = document.querySelector('form.support-chat-widget__form'); f.noValidate = true; f.querySelector('textarea').value = t; f.requestSubmit(); }, 'Tin sau khi tai khoan bi xoa')]);
    const fa = await G.flashText(s.page);
    const khs = G.mongo(`db.khach_hang.countDocuments({email:'${em}'})`); await G.shot(s.page, 'uc24_04');
    const ok = /Không xác định được khách hàng để gửi tin nhắn\./.test(fa) && !!khb;
    G.record('TC-UC24-04', ok ? 'Đạt' : 'Không đạt', `${ok ? '' : '[CODE] '}Dữ liệu: tài khoản kh.g3c18 trong nguoidung nhưng chưa có hồ sơ khach_hang: gửi tin -> "${fb}", hồ sơ được tự tạo=${!!khb} (giữ hành vi cũ). Sau đó xóa tài khoản khỏi CSDL (phiên vẫn mở) và gửi tin: "${fa}"; không có tin nào được lưu cho tài khoản đã xóa (trang chat tải lại sau chuyển hướng có thể tự tạo hồ sơ rỗng, số hồ sơ=${khs})`, 'evidence/uc24_04.png');
    await s.browser.close();
  });
  await safe('TC-UC24-05', async () => {
    const before = cnt();
    G.mongo(`db.runCommand({collMod:'lich_su_chat',validator:{noi_dung:{$ne:'G3FAIL'}},validationAction:'error',validationLevel:'strict'})`);
    let f; try { f = await send(page, 'G3FAIL'); } finally { G.mongo(`db.runCommand({collMod:'lich_su_chat',validator:{},validationLevel:'off'})`); }
    const kept = await page.evaluate(() => (document.querySelector('form.support-chat-widget__form textarea') || {}).value || '');
    await G.shot(page, 'uc24_05');
    G.record('TC-UC24-05', /Không thể gửi tin nhắn lúc này\./.test(f) && cnt() === before ? (kept === 'G3FAIL' ? 'Đạt' : 'Không đạt') : 'Không đạt', `${kept === 'G3FAIL' ? '' : '[CODE] '}Validator tạm chặn ghi (đã gỡ): thông báo="${f}"; số tin ${before}->${cnt()}; nội dung đã nhập còn trong ô chat sau khi lỗi="${kept}" (QuanTriController.php:1692-1693 chuyển hướng sang lichsuchat không giữ lại nội dung)`, 'evidence/uc24_05.png');
  });
  await browser.close();
})();
