const G = require('./g3lib.cjs');
(async () => {
  const u = G.mkUser('c19');
  G.mongo(`(db.khach_hang.updateOne({ma_kh:${u.ma_kh}},{$set:{so_dien_thoai:'0900001234'}}),1)`);
  const { browser, page } = await G.sess(u.email);
  await G.go(page, 'home'); await G.dismissPopups(page); await page.waitForTimeout(1500);
  await page.evaluate(() => document.querySelector('[data-ai-chat-toggle]').click()); await page.waitForTimeout(800);
  await page.evaluate(() => { const i = document.querySelector('[data-ai-chat-input]'); i.value = 'Đặt giúp mình một serum vitamin C'; i.dispatchEvent(new Event('input', { bubbles: true })); document.querySelector('.ai-chat-widget__submit').click(); });
  const follow = ['Nồng độ nào cũng được, bạn chọn giúp mình sản phẩm đầu tiên còn hàng, số lượng 1, giao về địa chỉ mặc định, thanh toán khi nhận hàng (COD), tạo đơn nháp luôn nhé.', 'Đồng ý, mình xác nhận lấy sản phẩm đó, hãy tạo đơn nháp cho mình.'];
  let turn = 0;
  for (let i = 0; i < 80; i++) {
    await page.waitForTimeout(3000);
    const st = await page.evaluate(() => ({ card: !!document.querySelector('.ai-chat-agent-draft-card'), busy: !!document.querySelector('[data-ai-chat-widget] [class*=typing],[data-ai-chat-widget] .is-loading') }));
    if (st.card) break;
    if (!st.busy && i > 6 && i % 8 === 0 && turn < follow.length) {
      await page.evaluate((t) => { const x = document.querySelector('[data-ai-chat-input]'); x.value = t; x.dispatchEvent(new Event('input', { bubbles: true })); document.querySelector('.ai-chat-widget__submit').click(); }, follow[turn++]);
    }
  }
  await page.waitForTimeout(1500);
  const hasCard = await page.evaluate(() => !!document.querySelector('.ai-chat-agent-draft-card'));
  const cardTxt = await page.evaluate(() => (document.querySelector('.ai-chat-agent-draft-card') || {}).innerText || '');
  await G.shot(page, 'uc25_03a');
  if (!hasCard) {
    G.record('TC-UC25-03', 'Không đạt', 'Gửi "Đặt giúp mình một serum vitamin C" (đã đăng nhập, thêm 2 lượt trả lời bổ sung): trợ lý không tạo thẻ đơn nháp. Cuối khung chat: ' + (await page.evaluate(() => document.querySelector('[data-ai-chat-widget]').innerText.slice(-300))).replace(/\s+/g, ' '), 'evidence/uc25_03a.png');
    G.record('TC-UC25-05', 'Không chạy được', 'Không có thẻ đơn nháp để nhập OTP (xem TC-UC25-03)');
    await browser.close(); return;
  }
  const mailsBefore = G.mails(u.email).length;
  const send = async () => { await page.evaluate(() => document.querySelector('.ai-chat-agent-draft-card__btn--primary, .ai-chat-agent-draft-card button').click()); };
  await page.evaluate(() => { const b = [...document.querySelectorAll('.ai-chat-agent-draft-card button')].find((x) => /Xác nhận đặt hàng/.test(x.innerText)); b.click(); });
  await page.waitForSelector('.ai-chat-agent-draft-card__otp-input', { timeout: 40000 });
  await page.waitForTimeout(3000);
  const mailsAfter = G.mails(u.email).length; const code = G.otp(u.email);
  const hint = await page.evaluate(() => (document.querySelector('.ai-chat-agent-draft-card__otp-hint') || {}).innerText);
  // 25-05: OTP sai
  await page.fill('.ai-chat-agent-draft-card__otp-input', '000000');
  await page.evaluate(() => document.querySelector('.ai-chat-agent-draft-card__otp-submit').click()); await page.waitForTimeout(3000);
  const err = await page.evaluate(() => (document.querySelector('.ai-chat-agent-draft-card__error') || {}).innerText || '');
  await G.shot(page, 'uc25_05');
  G.record('TC-UC25-05', /Mã xác nhận không đúng\. Bạn còn \d+ lần thử\./.test(err) ? 'Đạt' : 'Không đạt', `Nhập OTP 000000 trên thẻ đơn nháp: "${err}"; ${hint}; email OTP mới=${mailsAfter > mailsBefore}`, 'evidence/uc25_05.png');
  // 25-03: OTP đúng
  const before = G.mongo(`db.hoa_don.countDocuments({ma_kh:${u.ma_kh}})`);
  await page.fill('.ai-chat-agent-draft-card__otp-input', code || '');
  await page.evaluate(() => document.querySelector('.ai-chat-agent-draft-card__otp-submit').click()); await page.waitForTimeout(6000);
  const after = G.mongo(`db.hoa_don.countDocuments({ma_kh:${u.ma_kh}})`); const o = G.newestOrder(u.ma_kh);
  const tail = await page.evaluate(() => (document.querySelector('.ai-chat-agent-draft-card') || {}).innerText || '');
  await G.shot(page, 'uc25_03');
  G.record('TC-UC25-03', after === before + 1 && o && o.tong_tien === 326000 ? 'Đạt' : 'Không đạt', `Đăng nhập, hỏi mua serum vitamin C: thẻ đơn nháp (${cardTxt.replace(/\s+/g, ' ').slice(0, 260)}); gửi OTP về email (${hint}), nhập mã đúng: số đơn ${before}->${after}${o ? '; đơn #' + o.ma_hoa_don + ' tổng=' + o.tong_tien + ' COD ' + o.trang_thai : ''}; thẻ sau xác nhận: "${tail.replace(/\s+/g, ' ').slice(0, 200)}"`, 'evidence/uc25_03.png');
  await browser.close();
})();
