const assert = require('node:assert/strict');
const { mkdir } = require('node:fs/promises');
const { chromium } = require('playwright');

const base = process.env.E2E_BASE_URL || 'http://localhost:8080';
const output = 'output/playwright';
const formPanel = '.auth-forms-panel';
const modalBody = '#authModal .modal-body';
const loginLink = '.toggle-panel--register .auth-panel-switch';

async function openAuth(page, mode) {
  const response = await page.goto(`${base}/index.php?auth=${mode}`, { waitUntil: 'domcontentloaded' });
  assert.equal(response.status(), 200);
  await page.locator('#authModal.show').waitFor();
  await page.waitForFunction(() => {
    const dialog = document.querySelector('#authModal .modal-dialog');
    const modal = dialog.parentElement;
    return [modal, dialog].every(element => element.getAnimations().every(animation => animation.playState === 'finished'));
  });
}

async function layout(page) {
  return page.evaluate(({ formPanel, modalBody, loginLink }) => {
    const bounds = selector => document.querySelector(selector).getBoundingClientRect().toJSON();
    const form = document.querySelector(formPanel);
    const body = document.querySelector(modalBody);
    return {
      viewport: [innerWidth, innerHeight],
      shell: bounds('.auth-modal-shell'),
      visual: bounds('.auth-visual-panel'),
      brand: bounds('.toggle-panel--register .auth-visual-panel__header'),
      action: bounds(loginLink),
      footer: bounds('.toggle-panel--register .auth-visual-panel__footer'),
      formScroll: form.scrollTop,
      bodyScroll: body.scrollTop,
      bodyMaxScroll: body.scrollHeight - body.clientHeight,
    };
  }, { formPanel, modalBody, loginLink });
}

async function checkDesktop(browser, viewport, scale, name, loginHeight) {
  const page = await browser.newPage({ viewport, deviceScaleFactor: scale, serviceWorkers: 'block' });
  try {
    await openAuth(page, 'register');
    const before = await layout(page);
    assert.deepEqual(before.viewport, [viewport.width, viewport.height]);
    assert.ok(before.shell.top > 0 && before.shell.bottom < viewport.height);
    assert.ok(before.brand.top >= before.visual.top);
    assert.ok(before.action.top >= before.brand.bottom && before.action.bottom <= before.footer.top);
    assert.ok(before.footer.bottom < before.visual.bottom);
    assert.equal(before.bodyMaxScroll, 0);
    if (name !== 'short') assert.ok(Math.abs(before.shell.height - loginHeight) <= 3);

    const email = page.locator('#authRegisterEmail');
    const submit = page.locator('#authRegisterForm button[type=submit]');
    await email.fill('layout-test@example.test');
    await page.screenshot({ path: `${output}/signup-scroll-${name}.png`, animations: 'disabled' });
    await email.hover();
    await page.mouse.wheel(0, 1800);
    await page.waitForFunction(() => document.querySelector('.auth-forms-panel').scrollTop > 300);

    const after = await layout(page);
    assert.equal(after.bodyScroll, 0);
    assert.deepEqual(after.visual, before.visual);
    assert.deepEqual(after.action, before.action);
    assert.deepEqual(after.footer, before.footer);
    const submitBox = await submit.boundingBox();
    assert.ok(submitBox.y >= after.shell.top && submitBox.y + submitBox.height <= after.shell.bottom);
    if (name === '100') {
      await page.screenshot({ path: `${output}/signup-scroll-100-bottom.png`, animations: 'disabled' });
    }

    await submit.click();
    await page.waitForFunction(() => document.activeElement?.id === 'authRegisterPassword');
    assert.equal(await email.inputValue(), 'layout-test@example.test');
    assert.equal(await page.locator('#authRegisterPassword').getAttribute('aria-invalid'), 'true');
    await page.locator(loginLink).click();
    await page.locator('[data-auth-panel=login]').waitFor();
    console.log(`PASS ${name}: only the form scrolls, the green panel stays visible, and validation and login switching work`);
  } finally {
    await page.close();
  }
}

async function main() {
  assert.ok(['localhost', '127.0.0.1'].includes(new URL(base).hostname));
  await mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome' });
  try {
    const desktop = { width: 1536, height: 696 };
    const login = await browser.newPage({ viewport: desktop, serviceWorkers: 'block' });
    await openAuth(login, 'login');
    const loginHeight = (await layout(login)).shell.height;
    await login.locator('.toggle-panel--login .auth-panel-switch').click();
    await login.locator('#authRegisterForm').waitFor();
    await login.close();

    await checkDesktop(browser, desktop, 1, '100', loginHeight);
    // Reproduce the CSS viewport and pixel scale of the same window at 67% zoom.
    await checkDesktop(browser, { width: 2293, height: 1039 }, .67, '67-equivalent', loginHeight);
    await checkDesktop(browser, { width: 820, height: 500 }, 1, 'short', loginHeight);

    const mobile = await browser.newPage({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, serviceWorkers: 'block' });
    await openAuth(mobile, 'register');
    await mobile.locator('#authRegisterForm button[type=submit]').scrollIntoViewIfNeeded();
    assert.equal(await mobile.locator('.auth-visual-panel').isVisible(), false);
    assert.ok(await mobile.locator(modalBody).evaluate(body => body.scrollTop > 0 && body.scrollWidth === body.clientWidth));
    console.log('PASS mobile 390px: submit remains reachable and there is no horizontal overflow');
  } finally {
    await browser.close();
  }
}

main().catch(error => {
  console.error(error);
  process.exitCode = 1;
});
