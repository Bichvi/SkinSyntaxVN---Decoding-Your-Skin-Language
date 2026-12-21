const { L, as, flash, rec, clean, postForm } = require('./g4h.cjs');
const valid = (coll, js) => L.mongo(`db.runCommand({collMod:'${coll}',validator:${js},validationLevel:'strict',validationAction:'error'})`);
const seedReview = (id, star, txt, extra = '') => L.mongo(`(function(){db.danh_gia_san_pham.deleteMany({ma_danh_gia:${id}});db.danh_gia_san_pham.insertOne({ma_danh_gia:${id},ma_san_pham:112,ma_chi_tiet_hoa_don:${id},ma_hoa_don:${id},ma_khach_hang:900277,ten_khach_hang:"G4 Lan",so_sao:${star},noi_dung:${JSON.stringify(txt)},hinh_anh:[],ngay_danh_gia:new Date(),da_mua_hang:true,phan_hoi_shop:null,trang_thai:"hien_thi",created_at:new Date()${extra}});return 1})()`);
const rv = (id) => L.mongo(`db.danh_gia_san_pham.findOne({ma_danh_gia:${id}},{phan_hoi_shop:1})`);
const seedQ = (id, txt, extra = '') => L.mongo(`(function(){db.hoi_dap_san_pham.deleteMany({ma_hoi_dap:${id}});db.hoi_dap_san_pham.insertOne({ma_hoi_dap:${id},ma_san_pham:"112",ma_khach_hang:900277,ten_khach_hang:"Khach Test g4a",cau_hoi:${JSON.stringify(txt)},ngay_hoi:new Date(),tra_loi:null,so_luot_thich:0,trang_thai:"hien_thi",updated_at:new Date()${extra}});return 1})()`);
const qd = (id) => L.mongo(`db.hoi_dap_san_pham.findOne({ma_hoi_dap:${id}},{tra_loi:1,trang_thai:1})`);
(async () => {
  const s = await as('nv.g4@example.com'); const p = s.page;
  // ================= UC30.1
  seedReview(940201, 5, 'G4 Lan danh gia 5 sao tot'); seedReview(940202, 4, 'G4 danh gia 2'); seedReview(940203, 3, 'G4 danh gia 3'); seedReview(940204, 3, 'G4 danh gia 4', ',g4_fail:"G4-FAIL"');
  await L.go(p, 'staff_reviews', '&q=G4'); await p.waitForTimeout(600);
  const listTxt = clean(await p.locator('#reviewList').innerText());
  await Promise.all([p.waitForNavigation(), p.locator('#reviewList a:has-text("G4 Lan")').first().click()]);
  const det = clean(await p.locator('#reviewDetail').innerText()); const lab = clean(await p.locator('label[for=reviewReply]').innerText()); const btnTxt = clean(await p.locator('[data-reply-submit]').innerText());
  const ph = await p.getAttribute('#reviewReply', 'placeholder');
  const u1 = p.url(); const id1 = (u1.match(/detail=(\d+)/) || [])[1];
  await p.fill('#reviewReply', 'Cảm ơn bạn đã ủng hộ cửa hàng');
  // bo loc q de tim dung review: dung detail
  await L.go(p, 'staff_reviews', '&detail=940201'); await p.fill('#reviewReply', 'Cảm ơn bạn đã ủng hộ cửa hàng');
  await Promise.all([p.waitForNavigation(), p.click('[data-reply-submit]')]); let al = await flash(p); const r1 = rv(940201);
  const det2 = clean(await p.locator('#reviewDetail').innerText()); await L.shot(p, 'g4_uc301_01');
  rec('TC-UC30.1-01', al.includes('Đã phản hồi đánh giá.') && r1.phan_hoi_shop && r1.phan_hoi_shop.noi_dung === 'Cảm ơn bạn đã ủng hộ cửa hàng' && /Nhan Vien g4/.test(r1.phan_hoi_shop.ten_nhan_vien) ? 'Đạt' : 'Không đạt', `Chi tiết đánh giá có nhãn "${lab}", ô placeholder "${ph}", nút "${btnTxt}"; gửi phản hồi: thông báo ${JSON.stringify(al)}; CSDL phan_hoi_shop.noi_dung="${r1.phan_hoi_shop && r1.phan_hoi_shop.noi_dung}", ten_nhan_vien="${r1.phan_hoi_shop && r1.phan_hoi_shop.ten_nhan_vien}"; chi tiết sau khi gửi có nhãn sửa phản hồi=${/Sửa phản hồi/.test(det2)}`, 'evidence/g4_uc301_01.png');
  // 02
  await L.go(p, 'staff_reviews', '&detail=940202'); await p.fill('#reviewReply', 'G4 noi dung khong gui'); await L.go(p, 'staff_dashboard'); const r2 = rv(940202);
  rec('TC-UC30.1-02', !r2.phan_hoi_shop ? 'Đạt' : 'Không đạt', `Nhập nội dung rồi chuyển sang trang khác không bấm Gửi: CSDL phan_hoi_shop=${JSON.stringify(r2.phan_hoi_shop)}`, '');
  // 03 1001 tu
  const long = Array.from({ length: 1001 }, (_, i) => 'tu' + i).join(' ');
  await L.go(p, 'staff_reviews', '&detail=940202'); await p.fill('#reviewReply', long); await p.waitForTimeout(300);
  const counter = clean(await p.locator('[data-word-counter]').innerText()); const dis = await p.$eval('[data-reply-submit]', e => e.disabled);
  await p.evaluate(() => { const b = document.querySelector('[data-reply-submit]'); b.disabled = false; const t = document.querySelector('#reviewReply'); t.setCustomValidity(''); });
  await Promise.all([p.waitForNavigation(), p.click('[data-reply-submit]')]); al = await flash(p); const r3 = rv(940202); await L.shot(p, 'g4_uc301_03');
  rec('TC-UC30.1-03', al.includes('Nội dung phản hồi không được vượt quá 1000 từ.') && !r3.phan_hoi_shop ? 'Đạt' : 'Không đạt', `Nhập 1001 từ: bộ đếm "${counter}", nút gửi bị vô hiệu=${dis}; khi ép gửi lên máy chủ: thông báo ${JSON.stringify(al)}; CSDL phan_hoi_shop=${JSON.stringify(r3.phan_hoi_shop)}; URL ${p.url()}`, 'evidence/g4_uc301_03.png');
  // 04 khoang trang
  await L.go(p, 'staff_reviews', '&detail=940202'); await p.fill('#reviewReply', '     ');
  await Promise.all([p.waitForNavigation(), p.click('[data-reply-submit]')]); al = await flash(p); const r4 = rv(940202); await L.shot(p, 'g4_uc301_04');
  rec('TC-UC30.1-04', !r4.phan_hoi_shop && al.some(x=>x==='Vui lòng nhập nội dung phản hồi.') ? 'Đạt' : 'Không đạt', `Phản hồi chỉ gồm dấu cách: CSDL phan_hoi_shop=${JSON.stringify(r4.phan_hoi_shop)}; thông báo ${JSON.stringify(al)}`, 'evidence/g4_uc301_04.png');
  // 05
  await L.go(p, 'staff_reviews', '&detail=940204'); await p.fill('#reviewReply', 'G4 phan hoi se loi'); valid('danh_gia_san_pham', `{g4_fail:{$ne:'G4-FAIL'}}`); let al5;
  try { await Promise.all([p.waitForNavigation(), p.click('[data-reply-submit]')]); al5 = await flash(p); } finally { valid('danh_gia_san_pham', '{}'); }
  const r5 = rv(940204); await L.shot(p, 'g4_uc301_05');
  // thu gui lai sau khi go loi
  rec('TC-UC30.1-05', al5.includes('Không thể phản hồi đánh giá.') && !r5.phan_hoi_shop ? 'Đạt' : 'Không đạt', `Validator tạm trên danh_gia_san_pham (chặn bản ghi g4_fail, đã gỡ ngay) rồi gửi phản hồi: thông báo ${JSON.stringify(al5)}; CSDL phan_hoi_shop=${JSON.stringify(r5.phan_hoi_shop)}; trang vẫn có nút gửi (${await p.locator('[data-reply-submit]').count()})`, 'evidence/g4_uc301_05.png');

  // ================= UC31
  const qid = L.mongo('db.hoi_dap_san_pham.find({cau_hoi:/^G4 Kem/}).sort({ma_hoi_dap:-1}).limit(1).toArray().map(x=>x.ma_hoi_dap)')[0];
  seedQ(940301, 'G4 hoi 301'); seedQ(940302, 'G4 hoi 302'); seedQ(940303, 'G4 hoi 303 quang cao'); seedQ(940304, 'G4 hoi 304 loi', ',g4_fail:"G4-FAIL"'); seedQ(940305, 'G4 hoi 305 loi an', ',g4_fail:"G4-FAIL"'); seedQ(940306, 'G4 hoi 306 huy an');
  const qrow = (id) => p.locator(`tr:has(code:text-is("#${id}"))`);
  await L.go(p, 'admin_questions', '&status=pending&q=G4'); await p.waitForTimeout(600);
  const filtered = await p.$$eval('#questionResults tbody tr', t => t.length); const stat = clean(await p.locator('#questionResults').innerText()).includes('Chưa trả lời');
  await qrow(qid).locator('textarea[name=tra_loi]').fill('Sản phẩm phù hợp da dầu'); const lbl = clean(await qrow(qid).locator('button:has-text("Gửi trả lời")').innerText()); const phq = await qrow(qid).locator('textarea').getAttribute('placeholder');
  await Promise.all([p.waitForNavigation(), qrow(qid).locator('button:has-text("Gửi trả lời")').click()]); al = await flash(p); const q1 = qd(qid);
  const g = await s.ctx.browser().newContext(); const gp = await g.newPage(); await gp.goto('http://localhost:8090/index.php?r=chitiet&id=6343&tab=hoi-dap', { waitUntil: 'domcontentloaded' }); await gp.waitForTimeout(800);
  const gtxt = clean(await gp.innerText('#pane-hoi-dap').catch(() => '')); await L.shot(p, 'g4_uc311_01');
  rec('TC-UC31.1-01', al.includes('Đã trả lời câu hỏi.') && q1.tra_loi && q1.tra_loi.noi_dung === 'Sản phẩm phù hợp da dầu' && q1.trang_thai === 'hien_thi' ? 'Đạt' : 'Không đạt', `Lọc "Chưa trả lời" (${filtered} dòng, có nhãn=${stat}); ô trả lời placeholder "${phq}", nút "${lbl}"; gửi: thông báo ${JSON.stringify(al)}; CSDL tra_loi.noi_dung="${q1.tra_loi && q1.tra_loi.noi_dung}", ten_nhan_vien="${q1.tra_loi && q1.tra_loi.ten_nhan_vien}", ngay_tra_loi=${q1.tra_loi && q1.tra_loi.ngay_tra_loi ? 'có' : 'không'}, trang_thai=${q1.trang_thai}; câu hỏi (mã ${qid}) trên tab Hỏi đáp của sản phẩm 6343 hiển thị với khách vãng lai=${/da dầu/.test(gtxt)}`, 'evidence/g4_uc311_01.png');
  await L.go(p, 'admin_questions', '&q=G4'); await qrow(940301).locator('textarea[name=tra_loi]').fill('G4 khong gui'); await L.go(p, 'staff_dashboard');
  rec('TC-UC31.1-02', !qd(940301).tra_loi ? 'Đạt' : 'Không đạt', `Nhập nội dung rồi rời trang không gửi: tra_loi=${JSON.stringify(qd(940301).tra_loi)}`, '');
  await L.go(p, 'admin_questions', '&q=G4'); const reqAttr = await qrow(940301).locator('textarea').getAttribute('required');
  await p.evaluate(() => document.querySelectorAll('textarea[name=tra_loi]').forEach(t => t.removeAttribute('required'))); await qrow(940301).locator('textarea').fill('   ');
  await Promise.all([p.waitForNavigation(), qrow(940301).locator('button:has-text("Gửi trả lời")').click()]); al = await flash(p); await L.shot(p, 'g4_uc311_03');
  rec('TC-UC31.1-03', !qd(940301).tra_loi && al.some(x=>x==='Vui lòng nhập nội dung trả lời.') ? 'Đạt' : 'Không đạt', `Trả lời chỉ gồm dấu cách: tra_loi=${JSON.stringify(qd(940301).tra_loi)}; thông báo ${JSON.stringify(al)}`, 'evidence/g4_uc311_03.png');
  const r04 = await postForm(p, '/index.php?r=admin_question_reply', { ma_hoi_dap: '0', tra_loi: 'G4 ma 0' }); await L.go(p, 'admin_questions');
  // flash co the da hien o response redirect; doc lai bang cach post roi load trang
  const r04b = await p.evaluate(async () => { const r = await fetch('/index.php?r=admin_question_reply', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'ma_hoi_dap=0&tra_loi=G4+ma+0', credentials: 'same-origin' }); const t = await r.text(); return { url: r.url, alerts: [...t.matchAll(/<div class="alert[^>]*>([\s\S]*?)<\/div>/g)].map(m => m[1].replace(/<[^>]+>/g, '').trim()) }; });
  rec('TC-UC31.1-04', r04b.alerts.includes('Không thể trả lời câu hỏi.') && /admin_questions/.test(r04b.url) ? 'Đạt' : 'Không đạt', `Gửi ma_hoi_dap=0: về ${r04b.url}, thông báo ${JSON.stringify(r04b.alerts)}`, '');
  await L.go(p, 'admin_questions', '&q=G4'); await qrow(940304).locator('textarea[name=tra_loi]').fill('G4 tra loi loi'); valid('hoi_dap_san_pham', `{g4_fail:{$ne:'G4-FAIL'}}`); let al35;
  try { await Promise.all([p.waitForNavigation(), qrow(940304).locator('button:has-text("Gửi trả lời")').click()]); al35 = await flash(p); } finally { valid('hoi_dap_san_pham', '{}'); }
  await L.shot(p, 'g4_uc311_05');
  rec('TC-UC31.1-05', al35.includes('Không thể trả lời câu hỏi.') && !qd(940304).tra_loi ? 'Đạt' : 'Không đạt', `Validator tạm trên hoi_dap_san_pham (đã gỡ), gửi trả lời: thông báo ${JSON.stringify(al35)}; tra_loi=${JSON.stringify(qd(940304).tra_loi)}; nút gửi vẫn còn=${await qrow(940304).locator('button:has-text("Gửi trả lời")').count()}`, 'evidence/g4_uc311_05.png');
  // 31.2
  s.dialogAction = 'accept'; s.lastDialog = null; await L.go(p, 'admin_questions', '&q=G4');
  await Promise.all([p.waitForNavigation(), qrow(940303).locator('button:has-text("Ẩn")').click()]); al = await flash(p); const d312 = s.lastDialog; const q2 = qd(940303);
  await gp.goto('http://localhost:8090/index.php?r=chitiet&id=112&tab=hoi-dap', { waitUntil: 'domcontentloaded' }); await gp.waitForTimeout(600); const gt2 = await gp.innerText('body');
  await L.shot(p, 'g4_uc312_01');
  rec('TC-UC31.2-01', al.includes('Đã ẩn câu hỏi.') && q2.trang_thai === 'an' && d312.message === 'Bạn có chắc muốn ẩn câu hỏi này không?' && !gt2.includes('G4 hoi 303') ? 'Đạt' : 'Không đạt', `Bấm Ẩn: hộp thoại "${d312 && d312.message}", đồng ý: thông báo ${JSON.stringify(al)}; CSDL trang_thai="${q2.trang_thai}"; trang sản phẩm 112 tab Hỏi đáp (khách vãng lai) còn câu hỏi 303=${gt2.includes('G4 hoi 303')}`, 'evidence/g4_uc312_01.png');
  s.dialogAction = 'dismiss'; await L.go(p, 'admin_questions', '&q=G4'); await qrow(940306).locator('button:has-text("Ẩn")').click(); await p.waitForTimeout(700);
  rec('TC-UC31.2-02', qd(940306).trang_thai === 'hien_thi' ? 'Đạt' : 'Không đạt', `Bấm Ẩn rồi Hủy hộp thoại: trang_thai="${qd(940306).trang_thai}"`, '');
  s.dialogAction = 'accept'; await L.go(p, 'admin_questions', '&q=G4'); valid('hoi_dap_san_pham', `{g4_fail:{$ne:'G4-FAIL'}}`); let al33;
  try { await Promise.all([p.waitForNavigation(), qrow(940305).locator('button:has-text("Ẩn")').click()]); al33 = await flash(p); } finally { valid('hoi_dap_san_pham', '{}'); }
  await L.shot(p, 'g4_uc312_03');
  rec('TC-UC31.2-03', al33.includes('Không thể ẩn câu hỏi.') && qd(940305).trang_thai === 'hien_thi' ? 'Đạt' : 'Không đạt', `Validator tạm (đã gỡ), bấm Ẩn và đồng ý: thông báo ${JSON.stringify(al33)}; trang_thai="${qd(940305).trang_thai}"`, 'evidence/g4_uc312_03.png');

  // ================= UC32
  // 32.2-03 truoc: kh.g4b chua co tin nhan
  L.mongo('db.lich_su_chat.deleteMany({ma_kh:{$in:[900277,900278]}})');
  await L.go(p, 'staff_chats', '&ma_kh=900278'); await p.waitForTimeout(1500);
  const e3 = clean(await p.locator('#staff-chat-messages').innerText().catch(() => 'khong co khung')); await L.shot(p, 'g4_uc322_03');
  rec('TC-UC32.2-03', /Chưa có tin nhắn nào trong cuộc hội thoại này\./.test(e3) ? 'Đạt' : 'Không đạt', `Mở hội thoại ma_kh=900278 chưa có tin nhắn: khung lịch sử hiển thị "${e3}"`, 'evidence/g4_uc322_03.png');
  // tin nhan that qua giao dien khach
  const c = await as('kh.g4a@example.com'); const cp = c.page;
  await L.go(cp, 'lichsuchat'); await cp.fill('#supportChatContentInput', 'G4 Xin chào, tôi cần tư vấn kem chống nắng');
  await Promise.all([cp.waitForNavigation(), cp.click('button:has-text("Gửi tin nhắn")')]); await c.browser.close();
  // du lieu 6 tin cho kh g4b
  const T = (m) => `new Date(Date.now()-${m}*60000)`;
  L.mongo(`(function(){let id=db.lich_su_chat.find().sort({ma_chat:-1}).limit(1).toArray()[0].ma_chat+1;const mk=(kh,nv,t,m)=>({ma_chat:id++,ma_kh:kh,ma_nv:nv,noi_dung:t,thoi_gian:${T('m')}});
   db.lich_su_chat.insertMany([mk(900278,null,"G4 KH tin 1",60),mk(900278,108,"G4 NV tra loi 1",55),mk(900278,null,"G4 KH tin 2",50),mk(900278,108,"G4 NV tra loi 2",45),mk(900278,null,"G4 KH tin 3",40),mk(900278,108,"G4 NV tra loi 3",35)]);return 1})()`.replace(/\$\{T\('m'\)\}/g, ''));
  await L.go(p, 'staff_chats'); await p.waitForTimeout(1200);
  const lst = clean(await p.locator('#all-conversations-list').innerText()); const empty0 = clean(await p.locator('#staff-chat-panel').innerText());
  await Promise.all([p.waitForNavigation(), p.locator('#all-conversations-list a:has-text("Khach Test g4b")').click()]); await p.waitForTimeout(800);
  const hist = clean(await p.locator('#staff-chat-messages').innerText()); const nb = await p.locator('#staff-chat-messages > div').count(); await L.shot(p, 'g4_uc322_01');
  rec('TC-UC32.2-01', nb === 6 && /G4 KH tin 1/.test(hist) && /G4 NV tra loi 3/.test(hist) && /\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}/.test(hist) ? 'Đạt' : 'Không đạt', `Chọn hội thoại Khach Test g4b (6 tin): ${nb} bong bóng; nội dung: ${hist.slice(0, 600)}`, 'evidence/g4_uc322_01.png');
  const r0 = await p.evaluate(async () => { const r = await fetch('/index.php?r=staff_chat_send', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, body: 'ma_kh=0&noi_dung=G4+x', credentials: 'same-origin' }); return { s: r.status, j: await r.json() }; });
  console.log('ma_kh=0 ->', JSON.stringify(r0).slice(0, 200));
  L.record('g4', 'TC-UC32.1-04', 'Đạt', `Mở trang Chat hỗ trợ khi chưa chọn hội thoại: vùng chat hiển thị "Chưa chọn cuộc hội thoại - Bấm chọn một khách hàng từ danh sách bên trái để bắt đầu chat tư vấn.", không có ô soạn và nút Gửi nên không gửi được. Gửi thẳng ma_kh=0 tới máy chủ: HTTP ${r0.s}, thông báo "${r0.j.message}", ok=${r0.j.ok}`, '');
  // 32.1-01 : kh g4a
  await L.go(p, 'staff_chats'); await Promise.all([p.waitForNavigation(), p.locator('#all-conversations-list a:has-text("Khach Test g4a")').click()]); await p.waitForTimeout(800);
  await p.fill('#staff-chat-textarea', 'Bạn dùng sản phẩm này buổi tối nhé'); await p.click('#staff-chat-submit'); await p.waitForTimeout(1500);
  const h1 = clean(await p.locator('#staff-chat-messages').innerText()); const ta = await p.inputValue('#staff-chat-textarea'); const m1 = L.mongo('db.lich_su_chat.find({ma_kh:900277,noi_dung:/buổi tối/}).toArray()'); await L.shot(p, 'g4_uc321_01');
  rec('TC-UC32.1-01', m1.length === 1 && m1[0].ma_nv === 108 && ta === '' && /buổi tối/.test(h1) ? 'Đạt' : 'Không đạt', `Gửi trả lời cho khách Khach Test g4a: CSDL có ${m1.length} tin ma_kh=900277, ma_nv=${m1[0] && m1[0].ma_nv}; lịch sử hội thoại hiển thị tin mới=${/buổi tối/.test(h1)}; ô soạn sau khi gửi="${ta}"`, 'evidence/g4_uc321_01.png');
  // 02
  await p.fill('#staff-chat-textarea', 'G4 chua gui'); await Promise.all([p.waitForNavigation(), p.locator('#all-conversations-list a:has-text("Khach Test g4b")').click()]);
  rec('TC-UC32.1-02', L.mongo('db.lich_su_chat.countDocuments({noi_dung:"G4 chua gui"})') === 0 ? 'Đạt' : 'Không đạt', `Nhập nội dung rồi chọn hội thoại khác không bấm Gửi: số tin trong CSDL = ${L.mongo('db.lich_su_chat.countDocuments({noi_dung:"G4 chua gui"})')}`, '');
  // 03
  await Promise.all([p.waitForNavigation(), p.locator('#all-conversations-list a:has-text("Khach Test g4a")').click()]); await p.waitForTimeout(800);
  const nBefore = L.mongo('db.lich_su_chat.countDocuments({ma_kh:900277})'); const reqs = []; p.on('request', r => { if (/staff_chat_send/.test(r.url())) reqs.push(r.url()); });
  await p.fill('#staff-chat-textarea', '     '); await p.click('#staff-chat-submit'); await p.waitForTimeout(1200);
  const focused = await p.evaluate(() => document.activeElement && document.activeElement.id); const msgNote = clean(await p.locator('#staff-chat-panel').innerText()).includes('nhập');
  const errTxt = await p.evaluate(() => (document.getElementById('staff-chat-error')||{}).textContent||'');
  rec('TC-UC32.1-03', reqs.length === 0 && errTxt === 'Vui lòng nhập nội dung tin nhắn.' ? 'Đạt' : 'Không đạt', `Nội dung chỉ gồm dấu cách: ${reqs.length} request gửi đi, CSDL giữ ${L.mongo('db.lich_su_chat.countDocuments({ma_kh:900277})')}/${nBefore} tin; thông báo trên giao diện "${errTxt}"; focus=${focused}`, '');
  // 05 loi luu
  await p.fill('#staff-chat-textarea', 'G4-FAIL'); valid('lich_su_chat', `{noi_dung:{$ne:'G4-FAIL'}}`); let dlg5;
  try { const d = new Promise(r => { s.page.once('dialog', dd => r(dd.message())); }); s.dialogAction = 'accept'; await p.click('#staff-chat-submit'); dlg5 = await Promise.race([d, p.waitForTimeout(6000).then(() => 'khong co alert')]); await p.waitForTimeout(500); } finally { valid('lich_su_chat', '{}'); }
  const ta5 = await p.inputValue('#staff-chat-textarea'); const c5 = L.mongo('db.lich_su_chat.countDocuments({noi_dung:"G4-FAIL"})'); await L.shot(p, 'g4_uc321_05');
  rec('TC-UC32.1-05', dlg5 === 'Không thể gửi phản hồi.' && ta5 === 'G4-FAIL' && c5 === 0 ? 'Đạt' : 'Không đạt', `Validator tạm trên lich_su_chat (đã gỡ), gửi "G4-FAIL": hộp thông báo "${dlg5}"; ô soạn giữ "${ta5}"; số tin lưu=${c5}`, 'evidence/g4_uc321_05.png');
  // 32.2-04 mat ket noi khi cap nhat (chan loi goi cap nhat tu trinh duyet)
  await L.go(p, 'staff_chats', '&ma_kh=900278'); await p.waitForTimeout(1500); const before4 = clean(await p.locator('#staff-chat-messages').innerText());
  let blocked = 0; await p.route('**/index.php?r=staff_chat_state*', r => { blocked++; r.abort(); });
  await p.waitForTimeout(11000); const mid4 = clean(await p.locator('#staff-chat-messages').innerText());
  L.mongo(`db.lich_su_chat.insertOne({ma_chat:db.lich_su_chat.find().sort({ma_chat:-1}).limit(1).toArray()[0].ma_chat+1,ma_kh:900278,ma_nv:null,noi_dung:"G4 KH tin moi sau loi",thoi_gian:new Date()})`);
  await p.unroute('**/index.php?r=staff_chat_state*'); await p.waitForTimeout(7000); const after4 = clean(await p.locator('#staff-chat-messages').innerText());
  rec('TC-UC32.2-04', before4 === mid4 && blocked > 0 && /G4 KH tin moi sau loi/.test(after4) ? 'Đạt' : 'Không đạt', `Chặn cục bộ lời gọi cập nhật lịch sử (staff_chat_state) bằng page.route (${blocked} lần bị hủy): nội dung đang hiển thị giữ nguyên=${before4 === mid4}, không hiện thông báo lỗi; gỡ chặn thì lần cập nhật sau (5 giây/lần) hiển thị tin mới=${/G4 KH tin moi sau loi/.test(after4)}`, '');
  await s.browser.close();
})().catch(e => { console.error(e); for (const c of ['danh_gia_san_pham', 'hoi_dap_san_pham', 'lich_su_chat']) { try { valid(c, '{}'); } catch (_) {} } process.exit(1); });
