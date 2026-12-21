const G = require('./g3lib.cjs');
const only = process.argv[2] ? process.argv[2].split(',') : null;
const want = (c) => !only || only.includes(c);
const safe = async (c, fn) => { if (!want(c)) return; try { await fn(); } catch (e) { G.record(c, 'Không chạy được', 'Lỗi script: ' + e.message.slice(0, 300)); } };
const today = () => new Date(Date.now() + 7 * 3600e3).toISOString().slice(0, 10);

(async () => {
  G.seedProducts(); G.flush();
  // ---------------- UC20 ----------------
  const qa = async (page, text) => {
    await G.go(page, 'chitiet', '&id=960002&tab=hoi-dap'); await G.dismissPopups(page); await page.waitForTimeout(500);
    await page.fill('textarea[name=cau_hoi]', text);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.evaluate(() => { const f = document.querySelector('form.qa-form'); f.noValidate = true; f.querySelector('button[type=submit]').click(); })]);
    await G.dismissPopups(page); await page.waitForTimeout(500);
  };
  if (['TC-UC20-01', 'TC-UC20-02', 'TC-UC20-03', 'TC-UC20-04'].some(want)) {
    const u = G.mkUser('c9'); const { browser, page } = await G.sess(u.email);
    await safe('TC-UC20-01', async () => {
      const q = 'Sản phẩm này có dùng được cho da nhạy cảm không?';
      await qa(page, q);
      const f = await G.flashText(page); const t = await G.txt(page); const url = page.url();
      const row = G.mongo(`db.hoi_dap_san_pham.findOne({ma_khach_hang:${u.ma_kh},cau_hoi:${JSON.stringify(q)}})`);
      const nt = G.mongo(`db.thong_bao.countDocuments({loai:'hoi_dap_moi',ma_khach_hang:${u.ma_kh}})`);
      await G.shot(page, 'uc20_01');
      const paneOpen = await page.evaluate(() => { const p = document.querySelector('#pane-hoi-dap'); return p && !p.classList.contains('d-none'); });
      const ok = /Đã gửi câu hỏi\. SkinSyntax sẽ phản hồi sớm\./.test(f) && row && row.trang_thai === 'hien_thi' && row.ma_san_pham === '960002' && nt >= 1 && t.includes(q) && /tab=hoi-dap/.test(url);
      G.record('TC-UC20-01', ok ? 'Đạt' : 'Không đạt', `Gửi câu hỏi: thông báo="${f}"; url=${url}; tab Hỏi đáp mở=${paneOpen}; câu hỏi hiển thị trong trang=${t.includes(q)}; DB: trang_thai=${row && row.trang_thai}, ma_khach_hang=${row && row.ma_khach_hang}, ma_san_pham=${row && row.ma_san_pham}; thông báo hỏi đáp mới cho cửa hàng=${nt}`, 'evidence/uc20_01.png');
    });
    await safe('TC-UC20-03', async () => {
      const before = G.mongo(`db.hoi_dap_san_pham.countDocuments({ma_khach_hang:${u.ma_kh}})`);
      await qa(page, '   ');
      const f = await G.flashText(page); const url = page.url(); const after = G.mongo(`db.hoi_dap_san_pham.countDocuments({ma_khach_hang:${u.ma_kh}})`);
      await G.shot(page, 'uc20_03');
      G.record('TC-UC20-03', /Vui lòng nhập câu hỏi cho sản phẩm\./.test(f) && /tab=hoi-dap/.test(url) && before === after ? 'Đạt' : 'Không đạt', `Câu hỏi 3 dấu cách: thông báo="${f}"; url=${url}; số câu hỏi ${before}->${after}`, 'evidence/uc20_03.png');
    });
    await safe('TC-UC20-04', async () => {
      const before = G.mongo(`db.hoi_dap_san_pham.countDocuments({ma_khach_hang:${u.ma_kh}})`);
      G.mongo(`db.runCommand({collMod:'hoi_dap_san_pham',validator:{cau_hoi:{$ne:'G3-FAIL'}},validationAction:'error',validationLevel:'strict'})`);
      try { await qa(page, 'G3-FAIL'); } finally { G.mongo(`db.runCommand({collMod:'hoi_dap_san_pham',validator:{},validationLevel:'off'})`); }
      const f = await G.flashText(page); const url = page.url(); const after = G.mongo(`db.hoi_dap_san_pham.countDocuments({ma_khach_hang:${u.ma_kh}})`);
      await G.shot(page, 'uc20_04');
      G.record('TC-UC20-04', /Hiện chưa thể gửi câu hỏi\. Vui lòng thử lại sau\./.test(f) && /tab=hoi-dap/.test(url) && before === after ? 'Đạt' : 'Không đạt', `Validator tạm chặn ghi (đã gỡ): thông báo="${f}"; url=${url}; số câu hỏi ${before}->${after}`, 'evidence/uc20_04.png');
    });
    await browser.close();
  }
  await safe('TC-UC20-02', async () => {
    const { browser, page } = await G.open({ serviceWorkers: 'block' });
    await G.go(page, 'chitiet', '&id=960002&tab=hoi-dap'); await G.dismissPopups(page); await page.waitForTimeout(500);
    const t = await G.txt(page); const al = await G.alerts(page); const hasForm = await page.evaluate(() => !!document.querySelector('form.qa-form'));
    const list = await page.evaluate(() => (document.querySelector('#pane-hoi-dap') || {}).innerText || '');
    await G.shot(page, 'uc20_02');
    G.record('TC-UC20-02', /Vui lòng đăng nhập để gửi câu hỏi về sản phẩm\./.test(al.join(' ')) && !hasForm && /Chưa có câu hỏi|Hỏi đáp/.test(list) ? 'Đạt' : 'Không đạt', `Khách chưa đăng nhập mở tab Hỏi đáp: thông báo="${al.join(' | ')}"; có ô nhập câu hỏi=${hasForm}; danh sách công khai hiển thị: "${list.replace(/\s+/g, ' ').slice(0, 200)}"`, 'evidence/uc20_02.png');
    await browser.close();
  });

  // ---------------- UC22 ----------------
  const prep = async (sfx, seconds, opt = {}) => {
    const u = G.mkUser(sfx);
    const uid = G.mongo(`db.nguoidung.findOne({email:'${u.email}'}).id`);
    if (seconds > 0) G.mongo(`(db.video_watch_daily.replaceOne({customer_id:'${uid}',date_vn:'${today()}'},{customer_id:'${uid}',date_vn:'${today()}',seconds:${seconds},last_credit_at:${Date.now() / 1000}},{upsert:true}),1)`);
    if (opt.capXu) G.mongo(`(db.reward_xu_ledger.insertOne({customer_id:'${uid}',ma_kh:${u.ma_kh},source:'video',source_key:'g3cap:${uid}:${today()}',amount_xu:${opt.capXu},date_vn:'${today()}',meta:{},created_at:new Date()}),1)`);
    const s = await G.sess(u.email);
    await G.go(s.page, 'phan_thuong'); await G.dismissPopups(s.page); await s.page.waitForTimeout(1500);
    return { ...s, u, uid };
  };
  const toast = (page) => page.evaluate(() => { const t = document.querySelector('#ptToast'); return t && !t.hidden ? t.innerText.trim() : ''; });
  const api = (page, route, body) => page.evaluate(async ([route, body]) => {
    const csrf = document.getElementById('phanThuong').getAttribute('data-reward-csrf');
    const r = await fetch('/index.php?r=' + route, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(body || {}) });
    return { status: r.status, body: await r.json() };
  }, [route, body]);

  await safe('TC-UC22-01', async () => {
    const { browser, page, u, uid } = await prep('d1', 70);
    const btnTxt = await page.evaluate(() => document.querySelector('#ptCheckinBtn').innerText);
    await page.click('#ptCheckinBtn'); await page.waitForTimeout(2500);
    const tt = await toast(page); const btn2 = await page.evaluate(() => document.querySelector('#ptCheckinBtn').innerText); const hist = await page.evaluate(() => document.querySelector('#ptHistory').innerText.replace(/\s+/g, ' '));
    await G.shot(page, 'uc22_01');
    const row = G.mongo(`db.reward_checkins.findOne({ma_kh:${u.ma_kh}})`);
    const ok = /Đã điểm danh ngày 1 \(\+10 xu\)/.test(tt) && /Đã điểm danh hôm nay/.test(btn2) && /\+10 xu/.test(hist);
    G.record('TC-UC22-01', ok ? 'Đạt' : 'Không đạt', `Xem 70 giây, chưa điểm danh, nút trước khi bấm="${btnTxt}"; sau khi bấm: thông báo="${tt}"; nút="${btn2}"; lịch sử xu="${hist}"; DB reward_checkins: ngày chuỗi=${row && row.streak_day}, xu=${row && row.xu_awarded}`, 'evidence/uc22_01.png');
    await browser.close();
  });
  await safe('TC-UC22-02', async () => {
    const { browser, page, u } = await prep('d2', 400);
    const btn = await page.$('#ptMilestones button.pt-btn--ready');
    if (!btn) { G.record('TC-UC22-02', 'Không đạt', 'Xem 400 giây nhưng không có nút nhận mốc; ' + await page.evaluate(() => document.querySelector('#ptMilestones').innerText)); await browser.close(); return; }
    await btn.click(); await page.waitForTimeout(2500);
    const tt = await toast(page); const hist = await page.evaluate(() => document.querySelector('#ptHistory').innerText.replace(/\s+/g, ' ')); const ms = await page.evaluate(() => document.querySelector('#ptMilestones').innerText.replace(/\s+/g, ' '));
    await G.shot(page, 'uc22_02');
    const sum = G.mongo(`db.reward_xu_ledger.find({ma_kh:${u.ma_kh},source:'watch_milestone'}).toArray().map(x=>x.amount_xu)`);
    G.record('TC-UC22-02', /Đã cộng xu mốc xem\./.test(tt) ? 'Đạt' : 'Không đạt', `Hệ thống chỉ có các mốc 5/15/30 phút (không có mốc 60 giây trong đặc tả); xem 400 giây rồi nhận mốc 5 phút: thông báo="${tt}"; mốc hiển thị="${ms}"; lịch sử="${hist}"; sổ xu=${JSON.stringify(sum)}. Ghi chú đặc tả: mốc 60 giây gọi API trả "Mốc xem không hợp lệ."`, 'evidence/uc22_02.png');
    await browser.close();
  });
  await safe('TC-UC22-03', async () => {
    const { browser, page } = await prep('d3', 70);
    const r = await api(page, 'reward_milestone_claim', { minutes: 15 });
    const r60 = await api(page, 'reward_milestone_claim', { minutes: 60 });
    const ms = await page.evaluate(() => document.querySelector('#ptMilestones').innerText.replace(/\s+/g, ' '));
    await G.shot(page, 'uc22_03');
    G.record('TC-UC22-03', /Bạn chưa xem đủ thời gian cho mốc này\./.test(r.body.message || '') ? 'Đạt' : 'Không đạt', `Mới xem 70 giây, nhận mốc 15 phút (mốc 180 giây không tồn tại, mốc hợp lệ là 5/15/30 phút): HTTP ${r.status} message="${r.body.message}" code=${r.body.code}; giao diện mốc khóa: "${ms}"; gọi minutes=60: "${r60.body.message}"`, 'evidence/uc22_03.png');
    await browser.close();
  });
  await safe('TC-UC22-04', async () => {
    const { browser, page } = await prep('d4', 400);
    const a = await api(page, 'reward_milestone_claim', { minutes: 5 }); const b = await api(page, 'reward_milestone_claim', { minutes: 5 });
    G.record('TC-UC22-04', /Bạn đã nhận mốc này hôm nay rồi\./.test(b.body.message || '') ? 'Đạt' : 'Không đạt', `Nhận mốc 5 phút lần 1: "${a.body.message}" (+${a.body.xu_awarded}); nhận lại: HTTP ${b.status} "${b.body.message}" code=${b.body.code} xu_awarded=${b.body.xu_awarded}`);
    await browser.close();
  });
  await safe('TC-UC22-05', async () => {
    const { browser, page } = await prep('d5', 30);
    const info = await page.evaluate(() => ({ btn: document.querySelector('#ptCheckinBtn').innerText, dis: document.querySelector('#ptCheckinBtn').disabled, link: (() => { const a = document.querySelector('#ptCheckinWatch'); return a ? { hidden: a.hidden, text: a.innerText, href: a.getAttribute('href') } : null; })() }));
    await G.shot(page, 'uc22_05');
    G.record('TC-UC22-05', info.dis && info.link && !info.link.hidden && /Xem ngay/.test(info.link.text) && /Xem thêm/.test(info.btn) ? 'Đạt' : 'Không đạt', `Mới xem 30 giây: nút="${info.btn}" disabled=${info.dis}; liên kết=${JSON.stringify(info.link)}`, 'evidence/uc22_05.png');
    await browser.close();
  });
  await safe('TC-UC22-06', async () => {
    const { browser, page, u } = await prep('d6', 70);
    const a = await api(page, 'reward_checkin', {}); const b = await api(page, 'reward_checkin', {});
    const total = G.mongo(`db.reward_xu_ledger.find({ma_kh:${u.ma_kh},source:'checkin'}).toArray().length`);
    G.record('TC-UC22-06', /Hôm nay bạn đã điểm danh rồi\./.test(b.body.message || '') && total === 1 ? 'Đạt' : 'Không đạt', `Điểm danh lần 1: "${a.body.message}" (+${a.body.xu_awarded}); lần 2: HTTP ${b.status} "${b.body.message}" xu_awarded=${b.body.xu_awarded}; số dòng xu điểm danh trong sổ=${total}`);
    await browser.close();
  });
  await safe('TC-UC22-07', async () => {
    const { browser, page, u } = await prep('d7', 70, { capXu: 300 });
    const btnTxt = await page.evaluate(() => document.querySelector('#ptCheckinBtn').innerText);
    const dis = await page.evaluate(() => document.querySelector('#ptCheckinBtn').disabled);
    await page.click('#ptCheckinBtn'); await page.waitForTimeout(2500);
    const tt = await toast(page); const row = G.mongo(`db.reward_checkins.findOne({ma_kh:${u.ma_kh}})`); const today300 = G.mongo(`db.reward_xu_ledger.find({ma_kh:${u.ma_kh},date_vn:'${today()}'}).toArray().reduce((s,x)=>s+x.amount_xu,0)`);
    await G.shot(page, 'uc22_07');
    G.record('TC-UC22-07', btnTxt === 'Điểm danh giữ chuỗi' && row && today300 === 300 ? 'Đạt' : 'Không đạt', `Đã đủ 300 xu trong ngày: nút="${btnTxt}" disabled=${dis}; sau khi bấm: thông báo="${tt}"; DB điểm danh ghi ngày chuỗi=${row && row.streak_day}, xu=${row && row.xu_awarded}; tổng xu trong ngày=${today300}`, 'evidence/uc22_07.png');
    await browser.close();
  });
  await safe('TC-UC22-08', async () => {
    const { browser, page, u } = await prep('d8', 70);
    G.mongo(`db.runCommand({collMod:'reward_xu_ledger',validator:{ma_kh:{$ne:${u.ma_kh}}},validationAction:'error',validationLevel:'strict'})`);
    let tt = '', r = null;
    try { await page.click('#ptCheckinBtn'); await page.waitForTimeout(3000); tt = await toast(page); } finally { G.mongo(`db.runCommand({collMod:'reward_xu_ledger',validator:{},validationLevel:'off'})`); }
    const row = G.mongo(`db.reward_checkins.findOne({ma_kh:${u.ma_kh}})`); await G.shot(page, 'uc22_08');
    G.record('TC-UC22-08', /Có lỗi tạm thời, vui lòng thử lại\./.test(tt) ? 'Đạt' : 'Không đạt', `Validator tạm chặn ghi sổ xu (đã gỡ): thông báo="${tt}"; DB điểm danh còn lại=${row ? 'có' : 'không (đã hoàn tác)'}`, 'evidence/uc22_08.png');
    await browser.close();
  });
  await safe('TC-UC22-09', async () => {
    const { browser, page, u } = await prep('d9', 70);
    await page.route('**/index.php?r=reward_checkin*', (r) => r.abort('internetdisconnected'));
    await page.click('#ptCheckinBtn'); await page.waitForTimeout(2500); const tt = await toast(page); await page.unroute('**/index.php?r=reward_checkin*'); await G.shot(page, 'uc22_09');
    G.record('TC-UC22-09', /Có lỗi kết nối, vui lòng thử lại\./.test(tt) ? 'Đạt' : 'Không đạt', `Ngắt mạng khi bấm điểm danh: thông báo="${tt}"; DB điểm danh=${G.mongo(`db.reward_checkins.countDocuments({ma_kh:${u.ma_kh}})`)}`, 'evidence/uc22_09.png');
    await browser.close();
  });
})();
