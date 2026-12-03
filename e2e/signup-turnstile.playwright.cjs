const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { randomUUID } = require('node:crypto');
const { mkdir } = require('node:fs/promises');
const { existsSync } = require('node:fs');
const { chromium } = require('playwright');

const base = 'http://127.0.0.1:18092';
const container = 'skinsyntax-signup-ux-web';
const output = 'output/playwright/signup-turnstile';
const email = `signup-${randomUUID()}@skinsyntax.test`;
const password = 'FixturePass!42';

function deliveredCodes() {
  return JSON.parse(execFileSync('docker', ['exec', container, 'php', '-r',
    `$codes=[]; foreach(glob('/tmp/skinsyntax-mail/*.eml')?:[] as $file) {
      $parts=preg_split('/\\r?\\n\\r?\\n/',file_get_contents($file),2);
      if(count($parts)!==2 || !preg_match('/^To:\\s*'.preg_quote($argv[1],'/').'\\s*$/mi',$parts[0])) continue;
      $html=base64_decode($parts[1],true);
      if($html && preg_match('/>([0-9]{6})<\\/div>/',$html,$match)) $codes[$file]=$match[1];
    } echo json_encode((object)$codes);`, email], { encoding: 'utf8' }));
}
async function text(page, selector, value) {
  await page.waitForFunction(({ selector, value }) => document.querySelector(selector)?.textContent.includes(value), { selector, value });
}
async function verified(page) {
  await page.waitForFunction(() => document.querySelector('[name="cf-turnstile-response"]')?.value, null, { timeout: 45000 });
}
async function open(page) {
  await page.addLocatorHandler(page.locator('[data-welcome-close]'), button => button.click());
  assert.equal((await page.goto(base + '/index.php?auth=register', { waitUntil: 'domcontentloaded' })).status(), 200);
  await page.locator('#authModal.show').waitFor();
}
async function main() {
  // Never run against the user's Atlas connection or an unrelated container.
  const mode = execFileSync('docker', ['exec', container, 'printenv', 'DB_MODE', 'MONGO_DB_NAME', 'APP_URL'], { encoding: 'utf8' });
  assert.equal(mode.trim(), 'local\nskinsyntax_signup_turnstile_fixture\n' + base);
  await mkdir(output, { recursive: true });
  const browser = await chromium.launch({ headless: true, ...(existsSync(chromium.executablePath()) ? {} : { channel: 'chrome' }) });
  try {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, serviceWorkers: 'block' });
    const page = await context.newPage();
    page.setDefaultTimeout(20000);
    const jsErrors = [];
    page.on('pageerror', error => jsErrors.push(error.message));
    await open(page);
    const form = page.locator('#authRegisterForm');
    const field = name => form.locator(`[name="${name}"]`);
    const submit = form.getByRole('button', { name: 'Đăng ký', exact: true });
    const send = form.locator('#authRegisterOtpButton');
    assert.equal(await form.locator('[name="captcha"]').count(), 0);
    await submit.click();
    await text(page, '#authRegisterEmailError', 'Nhập email');
    const csrf = await field('signup_token').inputValue();
    const endpoint = base + '/index.php?r=gui_otp_dang_ky';
    assert.equal((await context.request.post(endpoint, { data: { email } })).status(), 403);
    const noProof = await context.request.post(endpoint, { data: { email, signup_token: csrf } });
    assert.equal(noProof.status(), 422);
    assert.equal((await noProof.json()).field, 'captcha');
    const invalidProof = await context.request.post(endpoint, { data: { email, signup_token: csrf, 'cf-turnstile-response': ['malformed'] } });
    assert.equal(invalidProof.status(), 422);
    assert.equal(Object.keys(deliveredCodes()).length, 0);
    assert.equal((await context.request.get(base + '/index.php?r=gui_captcha_dang_ky')).status(), 410);
    console.log('PASS CSRF, missing/malformed verification rejected, no OTP delivered, old CAPTCHA retired');

    await field('email').fill(email);
    await field('mat_khau').fill(password);
    await field('mat_khau2').fill('mismatch');
    await text(page, '#authRegisterPasswordConfirmError', 'không khớp');
    await field('mat_khau2').fill(password);
    await field('ho_ten').fill('Khách Kiểm Thử Turnstile');
    await field('terms_agree').check();
    await field('privacy_consent').check();
    await form.getByRole('button', { name: 'Hiện mật khẩu', exact: true }).click();
    assert.equal(await field('mat_khau').getAttribute('type'), 'text');
    await form.getByRole('button', { name: 'Ẩn mật khẩu', exact: true }).click();
    assert.ok(!(await page.evaluate(() => sessionStorage.getItem('skinsyntaxRegisterDraft'))).includes(password));
    await verified(page);
    await send.click();
    await text(page, '#authRegisterOtpHint', '10 phút');
    const first = deliveredCodes();
    assert.equal(Object.keys(first).length, 1);
    assert.ok(await send.isDisabled());
    await verified(page);
    const token = await field('cf-turnstile-response').inputValue();
    assert.equal((await context.request.post(endpoint, { data: { email, signup_token: csrf, 'cf-turnstile-response': token } })).status(), 429);
    await field('otp').fill('000000');
    await submit.click();
    await text(page, '#authRegisterOtpError', 'OTP không đúng');
    assert.equal(await field('mat_khau').inputValue(), password);
    await field('email').fill('changed@skinsyntax.test');
    assert.equal(await field('otp').inputValue(), '');
    await field('email').fill(email);
    await field('otp').fill(Object.values(first)[0]);
    await context.request.get(base + '/__fixture/expire');
    await submit.click();
    await text(page, '#authRegisterOtpError', 'OTP đã hết hạn');
    await context.request.get(base + '/__fixture/resend');
    await page.reload();
    await page.locator('#authModal.show').waitFor();
    await field('mat_khau').fill(password);
    await field('mat_khau2').fill(password);
    await verified(page);
    await send.click();
    await text(page, '#authRegisterOtpHint', '10 phút');
    const second = Object.entries(deliveredCodes()).filter(([name]) => !(name in first));
    assert.equal(second.length, 1);
    console.log('PASS real dummy Siteverify, OTP mail capture, cooldown, wrong/expired OTP, email change and resend');
    await verified(page);
    await form.locator('#authRegisterTurnstile').scrollIntoViewIfNeeded();
    await page.screenshot({ path: output + '/desktop.png' });
    await field('otp').fill(second[0][1]);
    await submit.click();
    await page.waitForURL('**/index.php?r=khaosat');
    await page.locator('#surveyWizardForm').waitFor();
    await text(page, '.flash-stack', 'Đăng ký thành công');
    assert.equal(await page.evaluate(() => sessionStorage.getItem('skinsyntaxRegisterDraft')), null);
    assert.equal(jsErrors.length, 0, JSON.stringify(jsErrors));
    console.log('PASS registration completes through actual PHP route and redirects to survey');
    const replay = await context.request.post(base + '/index.php?r=xulydangky', { form: {
      signup_token: csrf, email, mat_khau: password, mat_khau2: password,
      ho_ten: 'Khách Kiểm Thử Turnstile', otp: second[0][1], terms_agree: '1', privacy_consent: '1',
    } });
    assert.ok(replay.url().includes('auth=register'));
    assert.ok((await replay.text()).includes('Phiên đăng ký đã hết hạn'));

    for (const width of [390, 320]) {
      const mobile = await browser.newContext({ viewport: { width, height: 844 }, isMobile: true, hasTouch: true, serviceWorkers: 'block' });
      const mobilePage = await mobile.newPage();
      await open(mobilePage);
      await verified(mobilePage);
      await mobilePage.locator('#authRegisterTurnstile').scrollIntoViewIfNeeded();
      const overflow = await mobilePage.locator('#authRegisterForm').evaluate(form => {
        const bounds = form.getBoundingClientRect();
        return [...form.querySelectorAll('input:not([type=hidden]), select, button, iframe')]
          .filter(el => el.getClientRects().length && (el.getBoundingClientRect().left < bounds.left - 1 || el.getBoundingClientRect().right > bounds.right + 1))
          .map(el => el.name || el.id || el.tagName);
      });
      assert.deepEqual(overflow, []);
      await mobilePage.screenshot({ path: `${output}/mobile-${width}.png` });
      await mobile.close();
    }
    const blocked = await browser.newContext({ serviceWorkers: 'block' });
    await blocked.route('https://challenges.cloudflare.com/**', route => route.abort());
    const blockedPage = await blocked.newPage();
    await open(blockedPage);
    await text(blockedPage, '#authRegisterSecurityStatus', 'Không tải được');
    assert.ok(await blockedPage.locator('#authRegisterSecurityRetry').isVisible());
    await blocked.unroute('https://challenges.cloudflare.com/**');
    await blockedPage.locator('#authRegisterSecurityRetry').click();
    await verified(blockedPage);
    await blocked.close();
    console.log('PASS real widget fits 390px/320px and script failure can be retried');
    const stalled = await browser.newContext({ serviceWorkers: 'block' });
    const held = [];
    await stalled.route('https://challenges.cloudflare.com/turnstile/v0/api.js*', route => { held.push(route); });
    const stalledPage = await stalled.newPage();
    stalledPage.setDefaultTimeout(25000);
    await open(stalledPage);
    await text(stalledPage, '#authRegisterSecurityStatus', 'Tải xác minh quá lâu');
    await stalled.unroute('https://challenges.cloudflare.com/turnstile/v0/api.js*');
    for (const route of held) await route.abort().catch(() => {});
    await stalledPage.locator('#authRegisterSecurityRetry').click();
    await verified(stalledPage);
    await stalled.close();
    console.log('PASS stalled script can be retried; successful registration cannot be replayed');
  } catch (error) {
    const page = browser.contexts()[0]?.pages()[0];
    if (page) {
      await page.screenshot({ path: output + '/failure.png' });
      console.error(await page.locator('#authRegisterSecurityStatus').textContent().catch(() => ''));
    }
    throw error;
  } finally { await browser.close(); }
}
main().catch(error => { console.error(error); process.exitCode = 1; });
