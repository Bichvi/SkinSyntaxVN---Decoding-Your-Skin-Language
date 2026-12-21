// Chay lai TC-UC10-03: dang nhap Google voi nha cung cap gia lap cuc bo (sst-mock).
const R = require('./rtlib.cjs');
const { mongo, rec, sms, q, otp } = R;
const TAG = '(dịch vụ ngoài giả lập cục bộ: Google OAuth/OpenID, sst-mock) ';
const ARGS = ['--host-resolver-rules=MAP accounts.google.com 127.0.0.1:8443'];
const alert = (page) => page.evaluate(() => [...document.querySelectorAll('.alert')].map((a) => a.textContent.replace(/\s+/g, ' ').trim()).join(' | '));
async function clickGoogle(page) {
  await R.go(page, 'dangnhap'); await R.dropPopups(page);
  const link = page.locator('a[href*="auth_social&provider=google"]:visible').first();
  await Promise.all([page.waitForURL(/localhost:8090/, { timeout: 30000 }), link.click()]);
  await page.waitForLoadState('domcontentloaded');
  await page.waitForSelector('[data-auth-panel=login]', { state: 'visible', timeout: 15000 }).catch(() => {});
  await page.waitForTimeout(1200);
}
(async () => {
  const em = 'kh.rtb@example.com';
  mongo('(function(){const u=db.nguoidung.findOne({email:' + q(em) + '});db.customer_social_identities.deleteMany({customer_id:u._id});return 1})()');
  R.flush(); await sms('/reset');
  await sms('/google/email?value=' + encodeURIComponent(em));
  let { browser, page } = await R.openX({ args: ARGS });
  const urls = [];
  page.on('framenavigated', (f) => { if (f === page.mainFrame()) urls.push(f.url().replace(/(code|state)=[^&]+/g, '$1=***').slice(0, 130)); });
  await clickGoogle(page);
  const afterRedirect = page.url().replace(/(code|state)=[^&]+/g, '$1=***');
  const body1 = await R.txt(page);
  const pi = body1.indexOf('Xác nhận liên kết Google'); const prompt = pi >= 0 ? body1.slice(pi, pi + 230) : '';
  const hasPrompt = /Xác nhận liên kết Google/.test(body1);
  await R.shot(page, 'retest_uc10_03_a');
  // gui ma
  await page.locator('form:has(input[value=send_code]) button[type=submit]').first().click();
  await page.waitForLoadState('domcontentloaded'); await page.waitForTimeout(1500);
  const flash2 = await alert(page);
  const code = otp(em);
  await page.locator('#socialLinkCode').fill(code || '000000');
  await R.shot(page, 'retest_uc10_03_b');
  await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator('form:has(input[value=verify_code]) button[type=submit]').click()]);
  await page.waitForTimeout(1500); await R.dropPopups(page);
  const flash3 = await alert(page);
  const logged = await page.evaluate(async () => { const r = await fetch('/index.php?r=hoso', { credentials: 'same-origin' }); return r.url; });
  const link = mongo('(function(){const u=db.nguoidung.findOne({email:' + q(em) + '});return db.customer_social_identities.find({customer_id:u._id},{provider:1,created_at:1}).toArray()})()');
  await R.shot(page, 'retest_uc10_03_c');
  const plog = await sms('/google/log');
  const okLink = link.length === 1 && link[0].provider === 'google' && /hoso/.test(logged);
  await browser.close();

  // luot nhan vien
  const linksBefore = mongo('db.customer_social_identities.countDocuments({provider:"google"})');
  await sms('/google/email?value=' + encodeURIComponent('nv.rt@example.com'));
  R.flush();
  ({ browser, page } = await R.openX({ args: ARGS }));
  await clickGoogle(page);
  const staffMsg = await alert(page); const staffPrompt = /Xác nhận liên kết Google/.test(await R.txt(page));
  await R.shot(page, 'retest_uc10_03_nv');
  const staffLink = mongo('db.customer_social_identities.countDocuments({provider:"google"})');
  const staffBefore = linksBefore;
  await browser.close();
  await sms('/google/email?value=' + encodeURIComponent(em));
  rec('TC-UC10-03', okLink && hasPrompt && code ? 'Đạt' : 'Không đạt',
    TAG + `Bấm nút Google trên trang đăng nhập: trình duyệt đi qua trang uỷ quyền giả lập (accounts.google.com→127.0.0.1) rồi quay về callback ${afterRedirect.slice(0, 110)}…; nhà cung cấp trả email ${em} (đã có tài khoản, chưa liên kết). Giao diện hiện khung "Xác nhận liên kết Google" (${hasPrompt}): "${prompt}". Bấm "Gửi mã xác nhận qua email": thông báo="${flash2}"; mã 6 số đọc từ email=${code ? 'có' : 'không có'}; nhập mã rồi bấm "Xác nhận và đăng nhập": thông báo="${flash3}"; truy cập trang hồ sơ sau đó -> ${logged.replace(/.*r=/, 'r=')}; CSDL customer_social_identities của tài khoản: ${JSON.stringify(link)}. Lượt bổ sung với email nhân viên nv.rt@example.com: thông báo="${staffMsg}", không có khung xác nhận liên kết (${!staffPrompt}), không tạo liên kết mới (số liên kết google toàn CSDL trước=${staffBefore}, sau=${staffLink}). Nhật ký mock: ${JSON.stringify(plog.map((x) => x.token_ok !== undefined ? 'token_ok=' + x.token_ok : 'auth'))}`,
    'evidence/retest_uc10_03_c.png');
})().catch((e) => { console.error(e); process.exit(1); });
