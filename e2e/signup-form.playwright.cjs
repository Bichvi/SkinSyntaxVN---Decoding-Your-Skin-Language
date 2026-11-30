const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { randomUUID } = require('node:crypto');
const { mkdir } = require('node:fs/promises');
const { chromium } = require('playwright');

// Run against the disposable signup stack with local MongoDB and the repo's
// docker/php/local-sendmail.php transport. The test sends no external mail.
const base = 'http://127.0.0.1:18092';
const webContainer = 'skinsyntax-signup-ux-web';
const email = `signup-${randomUUID()}@skinsyntax.test`;
const password = 'FixturePass!42';
const output = 'output/playwright';
const formSelector = '#authRegisterForm';

function readDeliveredCodes() {
  const codes = execFileSync('docker', [
    'exec', webContainer, 'php', '-r',
    `$codes = [];
    foreach (glob('/tmp/skinsyntax-mail/*.eml') ?: [] as $file) {
        $parts = preg_split('/\\r?\\n\\r?\\n/', file_get_contents($file), 2);
        if (count($parts) !== 2 || !preg_match('/^To:\\s*' . preg_quote($argv[1], '/') . '\\s*$/mi', $parts[0])) continue;
        $html = base64_decode($parts[1], true);
        if ($html && preg_match('/>([0-9]{6})<\\/div>/', $html, $match)) $codes[$file] = $match[1];
    }
    echo json_encode((object)$codes);`,
    email,
  ], { encoding: 'utf8' });
  return JSON.parse(codes);
}

async function waitForText(page, selector, pattern) {
  await page.waitForFunction(({ selector, source }) => (
    new RegExp(source, 'u').test(document.querySelector(selector)?.textContent || '')
  ), { selector, source: pattern.source });
}

async function measuredLayout(page) {
  return page.locator(formSelector).evaluate(form => {
    const formBox = form.getBoundingClientRect();
    const controls = [...form.querySelectorAll('input, select, button')];
    const overflowing = controls.filter(control => {
      const box = control.getBoundingClientRect();
      return box.left < formBox.left - 1 || box.right > formBox.right + 1;
    }).map(control => control.name || control.id);
    return { viewport: window.innerWidth, formLeft: formBox.left, formRight: formBox.right, overflowing };
  });
}

async function showRegister(page, path) {
  const response = await page.goto(base + path, { waitUntil: 'domcontentloaded' });
  assert.equal(response.status(), 200);
  await page.locator('#authModal.show ' + formSelector).waitFor();
}

async function main() {
  const mode = execFileSync('docker', ['exec', webContainer, 'printenv', 'DB_MODE', 'MONGO_DB_NAME', 'APP_URL'], { encoding: 'utf8' });
  assert.deepEqual(mode.trim().split(/\r?\n/), ['local', 'skinsyntax_signup_ux_test', base]);
  await mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome' });
  try {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1050 }, serviceWorkers: 'block' });
    const page = await context.newPage();
    const signupRequests = [];
    page.on('request', request => {
      const route = new URL(request.url()).searchParams.get('r');
      if (request.method() === 'POST' && (route === 'gui_otp_dang_ky' || route === 'xulydangky')) signupRequests.push(route);
    });

    await showRegister(page, '/index.php?r=dangky');
    const form = page.locator(formSelector);
    const field = name => form.locator(`[name="${name}"]`);
    const error = name => `${formSelector} [data-signup-error="${name}"]`;
    const send = form.locator('#authRegisterOtpButton');
    const register = form.getByRole('button', { name: 'Đăng ký', exact: true });
    const captchaCode = async () => (await form.locator('#authRegisterCaptchaCode').textContent()).trim();

    assert.deepEqual(await form.locator('.signup-section > legend').allTextContents(), [
      'Thông tin tài khoản', 'Thông tin cá nhân', 'Xác thực email', 'Điều khoản và bảo mật',
    ]);
    await page.screenshot({ path: output + '/signup-form-desktop.png', animations: 'disabled' });
    await field('email').fill(email);
    await field('email').press('Tab');
    await send.click();
    await waitForText(page, error('ho_ten'), /Nhập họ tên/);
    assert.deepEqual(signupRequests, []);

    await field('mat_khau').fill('weakpass');
    await field('mat_khau2').fill('different');
    await waitForText(page, error('mat_khau'), /chưa đáp ứng/);
    await waitForText(page, error('mat_khau2'), /không khớp/);
    await field('mat_khau').fill(password);
    await field('mat_khau2').fill(password);
    const toggle = form.getByRole('button', { name: 'Hiện mật khẩu', exact: true });
    await toggle.click();
    assert.equal(await field('mat_khau').getAttribute('type'), 'text');
    await form.getByRole('button', { name: 'Ẩn mật khẩu', exact: true }).click();
    assert.equal(await field('mat_khau').getAttribute('type'), 'password');
    const confirmToggle = form.getByRole('button', { name: 'Hiện mật khẩu xác nhận', exact: true });
    await confirmToggle.click();
    assert.equal(await field('mat_khau2').getAttribute('type'), 'text');
    await form.getByRole('button', { name: 'Ẩn mật khẩu xác nhận', exact: true }).click();
    assert.ok(!JSON.stringify(await page.evaluate(() => sessionStorage.getItem('skinsyntaxRegisterDraft'))).includes(password));

    const fullName = 'Khách Kiểm Thử Đăng Ký';
    await field('ho_ten').fill(fullName);
    await form.getByRole('radio', { name: 'Nữ', exact: true }).check();
    await field('ngay_sinh').selectOption('29');
    await field('thang_sinh').selectOption('2');
    await field('nam_sinh').selectOption('2000');
    await field('terms_agree').check();
    await field('privacy_consent').check();
    await field('email_opt_in').uncheck();
    for (const label of ['Email', 'Mật khẩu', 'Xác nhận mật khẩu', 'Họ tên', 'Ngày', 'Tháng', 'Năm', 'Mã captcha', 'Mã OTP (6 chữ số)']) {
      const text = form.locator('label').getByText(label, { exact: true });
      assert.equal(await text.isVisible(), true);
      assert.equal(await form.getByLabel(label, { exact: true }).count(), 1);
    }
    const assertRetained = async (captcha, otp) => {
      for (const [name, value] of Object.entries({
        email, mat_khau: password, mat_khau2: password, ho_ten: fullName,
        ngay_sinh: '29', thang_sinh: '2', nam_sinh: '2000', captcha, otp,
      })) assert.equal(await field(name).inputValue(), value, name);
      assert.ok(await form.getByRole('radio', { name: 'Nữ', exact: true }).isChecked());
      assert.ok(await field('terms_agree').isChecked());
      assert.ok(await field('privacy_consent').isChecked());
      assert.equal(await field('email_opt_in').isChecked(), false);
    };

    await field('captcha').fill('wrong');
    await send.click();
    await waitForText(page, error('captcha'), /Captcha chưa đúng/);
    await assertRetained('wrong', '');
    let captcha = await captchaCode();
    await field('captcha').fill(captcha);
    await form.getByRole('button', { name: 'Làm mới captcha' }).click();
    await waitForText(page, error('captcha'), /Captcha đã đổi/);
    await assertRetained(captcha, '');
    captcha = await captchaCode();
    await field('captcha').fill(captcha);
    await field('otp').fill('98x');
    await register.click();
    await waitForText(page, error('otp'), /đúng 6 chữ số/);
    assert.deepEqual(signupRequests, ['gui_otp_dang_ky']);
    await assertRetained(captcha, '98x');
    await field('otp').fill('');

    await send.click();
    await waitForText(page, '#authRegisterOtpHint', /hiệu lực trong 10 phút/);
    const firstMail = readDeliveredCodes();
    assert.equal(Object.keys(firstMail).length, 1);
    const wrongOtp = '000000';
    assert.notEqual(Object.values(firstMail)[0], wrongOtp);
    await field('otp').fill(wrongOtp);
    // Another tab has its own captcha display and supersedes this tab's challenge.
    const otherTab = await context.newPage();
    await showRegister(otherTab, '/index.php?auth=register');
    const otherCaptcha = (await otherTab.locator('#authRegisterCaptchaCode').textContent()).trim();
    if (otherCaptcha === captcha) {
      await otherTab.locator('#authRegisterCaptchaRefresh').click();
      await otherTab.waitForFunction(initial => document.getElementById('authRegisterCaptchaCode').textContent.trim() !== initial, captcha);
    }
    await otherTab.close();
    await register.click();
    await waitForText(page, error('captcha'), /Captcha không đúng/);
    await assertRetained(captcha, wrongOtp);
    captcha = await captchaCode();
    await field('captcha').fill(captcha);
    await register.click();
    await waitForText(page, error('otp'), /OTP không đúng/);
    await assertRetained(captcha, wrongOtp);
    assert.ok(await send.isDisabled());
    assert.deepEqual((await measuredLayout(page)).overflowing, []);
    await page.screenshot({ path: output + '/signup-form-otp-error.png' });
    console.log('PASS desktop, labels, client validation, captcha refresh/failure, OTP delivery and wrong OTP retention');

    const mobile = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, serviceWorkers: 'block' });
    const mobilePage = await mobile.newPage();
    await showRegister(mobilePage, '/index.php?auth=register');
    for (const width of [390, 320]) {
      await mobilePage.setViewportSize({ width, height: 844 });
      const layout = await measuredLayout(mobilePage);
      assert.deepEqual(layout.overflowing, []);
      assert.ok(layout.formLeft >= 0 && layout.formRight <= layout.viewport);
      assert.equal(await mobilePage.locator('#authRegisterEmail').evaluate(
        input => input.labels[0].offsetWidth > 0 && input.labels[0].offsetHeight > 0,
      ), true);
    }
    await mobilePage.setViewportSize({ width: 390, height: 844 });
    await mobilePage.screenshot({ path: output + '/signup-form-mobile.png' });
    await mobilePage.locator(formSelector).getByRole('button', { name: 'Đăng ký', exact: true }).scrollIntoViewIfNeeded();
    await mobilePage.screenshot({ path: output + '/signup-form-mobile-footer.png' });
    await mobile.close();
    console.log('PASS mobile layout at 390px and 320px and submit reachable by scrolling');

    await page.waitForFunction(() => !document.getElementById('authRegisterOtpButton').disabled, null, { timeout: 65000 });
    await send.click();
    await waitForText(page, '#authRegisterOtpHint', /hiệu lực trong 10 phút/);
    const secondMail = readDeliveredCodes();
    const deliveredAgain = Object.entries(secondMail).filter(([file]) => !(file in firstMail));
    assert.equal(deliveredAgain.length, 1);
    await assertRetained(captcha, wrongOtp);
    await field('otp').fill(deliveredAgain[0][1]);
    await register.click();
    await page.waitForURL('**/index.php?r=khaosat');
    await page.locator('#surveyWizardForm').waitFor();
    await waitForText(page, '.flash-stack', /Đăng ký thành công/);
    assert.equal(await page.evaluate(() => sessionStorage.getItem('skinsyntaxRegisterDraft')), null);
    assert.deepEqual(signupRequests, [
      'gui_otp_dang_ky', 'gui_otp_dang_ky', 'xulydangky', 'xulydangky', 'gui_otp_dang_ky', 'xulydangky',
    ]);
    console.log('PASS live resend cooldown, second email delivery, retained data, correct OTP and registration confirmation');
  } finally {
    await browser.close();
  }
}

main().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
