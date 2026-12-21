// Chay lai UC12.1-02/04/05/06/09 voi Twilio Verify gia lap cuc bo (sst-mock).
const R = require('./rtlib.cjs');
const { mongo, rec, sms, q, sleep } = R;
const A = 'kh.rta@example.com';
const TAG = '(dịch vụ ngoài giả lập cục bộ: Twilio Verify, sst-mock) ';
const kh = () => mongo('db.khach_hang.findOne({email:' + q(A) + '},{phone_e164:1,phone_verified_at:1,so_dien_thoai:1,phone_verification_provider:1,_id:0})');
const resetKh = () => mongo('db.khach_hang.updateOne({email:' + q(A) + '},{$set:{so_dien_thoai:"0900001111"},$unset:{phone_e164:"",phone_verified_at:"",phone_verification_provider:""}})');
async function session() {
  R.flush(); await sms('/reset');
  const s = await R.openX(); const { page } = s;
  await R.login(page, A);
  await R.go(page, 'hoso'); await R.dropPopups(page);
  await page.locator('#btn-tab-settings').click();
  await page.waitForTimeout(800);
  await page.locator('[data-bs-target="#phoneVerificationModal"]').first().click();
  await page.locator('#phoneOtpNumber').waitFor({ state: 'visible' });
  return s;
}
const msg = (page) => page.evaluate(() => document.getElementById('phoneOtpMessage').textContent.trim());
async function send(page, phone) {
  await page.locator('#phoneOtpNumber').fill(phone);
  await page.locator('#phoneOtpSendForm button[type=submit]').click();
  await page.waitForFunction(() => { const t = document.getElementById('phoneOtpMessage').textContent; return t && !/Đang gửi mã/.test(t); }, null, { timeout: 20000 });
  await page.waitForTimeout(300);
  return msg(page);
}
async function verify(page, code) {
  await page.locator('#phoneOtpCode').fill(code);
  await page.locator('#phoneOtpVerifyForm button[type=submit]').click();
  await page.waitForFunction(() => { const t = document.getElementById('phoneOtpMessage').textContent; return t && !/Đang xác minh/.test(t); }, null, { timeout: 20000 });
  await page.waitForTimeout(300);
  return msg(page);
}
const e164 = (p) => '+84' + p.slice(1);
(async () => {
  // ---- 02
  resetKh();
  let { browser, page } = await session();
  const btnDisabled = await page.evaluate(() => document.querySelector('#phoneOtpSendForm button[type=submit]').disabled);
  const m1 = await send(page, '0912345678');
  const stepVerify = await page.evaluate(() => !document.getElementById('phoneOtpVerifyForm').hidden);
  const code = (await sms('/sms/last?to=' + encodeURIComponent(e164('0912345678')))).code;
  const m2 = await verify(page, code);
  await R.shot(page, 'retest_uc12_1_02');
  const d = kh(); const summary = await page.evaluate(() => document.getElementById('accountPhoneSummary').textContent.trim());
  rec('TC-UC12.1-02', m1 === 'Mã OTP đã được gửi qua SMS.' && m2 === 'Đã xác minh và cập nhật số điện thoại.' && d.phone_e164 === '+84912345678' && d.phone_verified_at ? 'Đạt' : 'Không đạt',
    TAG + `Nút "Gửi mã qua SMS" bật (disabled=${btnDisabled}); nhập 0912345678; thông báo sau gửi="${m1}" (hộp nhập mã mở=${stepVerify}); mock SMS sinh mã 6 số, nhập mã đúng; thông báo="${m2}"; CSDL khach_hang: phone_e164=${d.phone_e164}, phone_verified_at=${JSON.stringify(d.phone_verified_at)}, provider=${d.phone_verification_provider}; dòng tóm tắt trên giao diện="${summary}"`, 'evidence/retest_uc12_1_02.png');
  await browser.close();

  // ---- 04
  resetKh();
  ({ browser, page } = await session());
  const n4 = await send(page, '0912345678');
  const resendDisabled = await page.evaluate(() => { const b = document.getElementById('phoneOtpResend'); return { disabled: b.disabled, text: b.textContent.trim() }; });
  await page.locator('#phoneOtpEditNumber').click();
  const m4 = await send(page, '0912345678');
  await R.shot(page, 'retest_uc12_1_04');
  const log4 = await sms('/sms/log');
  rec('TC-UC12.1-04', m4 === 'Vui lòng chờ trước khi yêu cầu mã mới.' ? 'Đạt' : 'Không đạt',
    TAG + `Gửi mã lần 1: "${n4}"; nút "Gửi lại mã" ngay sau đó: disabled=${resendDisabled.disabled}, chữ="${resendDisabled.text}"; bấm "Nhập lại số" rồi gửi lại cùng số ngay: thông báo="${m4}"; số lời gọi Verifications tới mock=${log4.filter(x => /Verifications$/.test(x.path)).length} (lần 2 bị chặn trước khi gọi dịch vụ SMS)`, 'evidence/retest_uc12_1_04.png');
  await browser.close();

  // ---- 05
  resetKh();
  ({ browser, page } = await session());
  await send(page, '0912345678');
  let real = (await sms('/sms/last?to=' + encodeURIComponent(e164('0912345678')))).code; let bad = real === '000000' ? '000001' : '000000';
  const m5 = await verify(page, bad);
  await R.shot(page, 'retest_uc12_1_05');
  const d5 = kh();
  rec('TC-UC12.1-05', m5 === 'Mã OTP chưa đúng. Vui lòng kiểm tra và thử lại.' && !d5.phone_e164 ? 'Đạt' : 'Không đạt',
    TAG + `Nhập mã sai ${bad} (mã thật do mock sinh khác mã này); thông báo="${m5}"; CSDL: phone_e164=${d5.phone_e164 || 'chưa đặt'}, so_dien_thoai=${d5.so_dien_thoai} (chưa đổi); hộp nhập mã vẫn mở=${await page.evaluate(() => !document.getElementById('phoneOtpVerifyForm').hidden)}`, 'evidence/retest_uc12_1_05.png');
  await browser.close();

  // ---- 06a het han
  resetKh();
  ({ browser, page } = await session());
  await send(page, '0912345678');
  real = (await sms('/sms/last?to=' + encodeURIComponent(e164('0912345678')))).code;
  await sms('/sms/expire?to=' + encodeURIComponent(e164('0912345678')));
  const m6a = await verify(page, real);
  await R.shot(page, 'retest_uc12_1_06a');
  const d6a = kh();
  await browser.close();
  // ---- 06b sai 5 lan
  resetKh();
  ({ browser, page } = await session());
  await send(page, '0912345678');
  real = (await sms('/sms/last?to=' + encodeURIComponent(e164('0912345678')))).code; bad = real === '000000' ? '000001' : '000000';
  const seq = [];
  for (let i = 1; i <= 5; i++) { seq.push(i + ': ' + await verify(page, bad)); }
  const six = await verify(page, real);
  await R.shot(page, 'retest_uc12_1_06b');
  const d6b = kh(); const lastv = await sms('/sms/last?to=' + encodeURIComponent(e164('0912345678')));
  const okA = m6a === 'Mã OTP đã hết hạn. Vui lòng yêu cầu mã mới.' && !d6a.phone_e164;
  const okB = /Bạn đã nhập sai quá nhiều lần\. Vui lòng yêu cầu mã mới\./.test(seq[4]) && !d6b.phone_e164;
  rec('TC-UC12.1-06', okA && okB ? 'Đạt' : 'Không đạt',
    TAG + `Nhánh hết hạn (mock trả 404 mã 20404 cho mã đã hết hạn): thông báo="${m6a}", CSDL phone_e164=${d6a.phone_e164 || 'chưa đặt'}. Nhánh sai 5 lần liên tiếp: ${seq.join(' | ')}; sau đó nhập mã ĐÚNG lần 6: "${six}" (mock đã nhận ${lastv.attempts} lần kiểm tra); CSDL phone_e164=${d6b.phone_e164 || 'chưa đặt'}`, 'evidence/retest_uc12_1_06b.png');
  await browser.close();

  // ---- 09 dich vu SMS ngung hoat dong
  resetKh();
  await sms('/reset');
  ({ browser, page } = await session());
  await sms('/sms/mode?value=down');
  const m9 = await send(page, '0912345678');
  const stillSend = await page.evaluate(() => !document.getElementById('phoneOtpSendForm').hidden);
  await R.shot(page, 'retest_uc12_1_09');
  const d9 = kh();
  await sms('/sms/mode?value=normal');
  rec('TC-UC12.1-09', m9 === 'Chưa thể gửi SMS đến số này. Vui lòng kiểm tra số điện thoại hoặc thử lại sau.' && stillSend && !d9.phone_e164 ? 'Đạt' : 'Không đạt',
    TAG + `Mock Verify ở chế độ ngừng hoạt động (trả 503 cho Verifications); thông báo="${m9}"; vẫn ở bước nhập số (form gửi mã hiển thị=${stillSend}); CSDL phone_e164=${d9.phone_e164 || 'chưa đặt'}`, 'evidence/retest_uc12_1_09.png');
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
