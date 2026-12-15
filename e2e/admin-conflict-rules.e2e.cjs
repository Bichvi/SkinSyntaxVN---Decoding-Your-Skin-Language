/* Real-browser acceptance test: admin conflict rules (plan 2026-12-12-admin-conflict-rules, Task 5).
 *
 * Run:  node e2e/admin-conflict-rules.e2e.cjs
 *
 * Needs: Docker stack up (nginx on 8080, skinsyntax-ai, Neo4j, Mongo), seeded e2e accounts
 * (`php scripts/e2e/seed_test_accounts.php`) with E2E_ADMIN_EMAIL/PASSWORD and E2E_CUSTOMER_EMAIL/PASSWORD in .env
 * (read, never printed). Optional env: E2E_BASE_URL (default http://127.0.0.1:8080).
 *
 * Flow: admin creates `custom_e2e_<timestamp>` (niacinamide x ascorbic_acid, no base rule covers that pair) through the
 * UI -> customer puts product 100 (La Roche-Posay cream, niacinamide) and 191 (Klairs Vitamin C serum, ascorbic acid)
 * in the cart -> the cart shows the conflict (the merged rule set is cached 60 s per Python process, so it polls
 * with reloads for up to 70 s) -> admin disables the rule -> the warning disappears (<= 70 s) -> the rule is always
 * deleted and the cart emptied in `finally`. Only the two e2e accounts and the one temporary rule are touched.
 */
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('playwright');

const ROOT = path.resolve(__dirname, '..');
const BASE = (process.env.E2E_BASE_URL || 'http://127.0.0.1:8080').replace(/\/$/, '');
const OUT = path.join(ROOT, 'output', 'playwright', 'admin-conflict-rules');
const PRODUCTS = ['100', '191'];
const SIDE_A = 'niacinamide';
const SIDE_B = 'ascorbic_acid';
const POLL_MS = 70000;
const url = (r) => `${BASE}/index.php?r=${r}`;

function envValue(name) {
  if (process.env[name]) return process.env[name];
  const file = path.join(ROOT, '.env');
  if (!fs.existsSync(file)) return '';
  const line = fs.readFileSync(file, 'utf8').split(/\r?\n/).find((l) => l.startsWith(name + '='));
  return line ? line.slice(name.length + 1).trim().replace(/^['"]|['"]$/g, '') : '';
}

const results = [];
function record(step, ok, note = '') {
  results.push({ step, ok, note });
  console.log(`${ok ? 'PASS' : 'FAIL'} ${step}${note ? ' - ' + note : ''}`);
  if (!ok) process.exitCode = 1;
}

async function login(context, email, password) {
  const page = await context.newPage();
  await page.goto(url('dangnhap'), { waitUntil: 'domcontentloaded' });
  const form = page.locator('form[action*="xulydangnhap"]').first();
  await form.locator('input[name="email"]').fill(email);
  await form.locator('input[name="mat_khau"]').fill(password);
  await Promise.all([page.waitForLoadState('domcontentloaded'), form.evaluate((f) => f.requestSubmit())]);
  await page.waitForTimeout(1000);
  const ok = !/r=dangnhap/.test(page.url()) || (await page.locator('a[href*="r=dangxuat"]').count()) > 0;
  return { page, ok };
}

// Polls the cart page (reloading) until the conflict card is / is not shown, at most POLL_MS.
async function waitCart(page, expectConflict) {
  const t0 = Date.now();
  for (;;) {
    await page.goto(url('giohang'), { waitUntil: 'domcontentloaded' });
    await page.waitForFunction(() => document.querySelector('[data-cart-insights]')?.getAttribute('aria-busy') === 'false', null, { timeout: 30000 });
    const card = page.locator('.cin-conflicts');
    const shown = (await card.count()) > 0 && (await card.first().isVisible());
    if (shown === expectConflict) return { ok: true, seconds: Math.round((Date.now() - t0) / 1000), text: shown ? await card.first().innerText() : '' };
    if (Date.now() - t0 > POLL_MS) return { ok: false, seconds: Math.round((Date.now() - t0) / 1000), text: '' };
    await page.waitForTimeout(5000);
  }
}

async function adminApi(page, payload) {
  return page.evaluate(async (p) => {
    const app = document.getElementById('conflictRulesApp');
    const csrf = app.dataset.csrf;
    const r = await fetch(app.dataset.api, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ ...p, csrf }),
    });
    return { status: r.status, body: await r.json().catch(() => ({})) };
  }, payload);
}

(async () => {
  const adminEmail = envValue('E2E_ADMIN_EMAIL'), adminPass = envValue('E2E_ADMIN_PASSWORD');
  const custEmail = envValue('E2E_CUSTOMER_EMAIL'), custPass = envValue('E2E_CUSTOMER_PASSWORD');
  if (!adminEmail || !adminPass || !custEmail || !custPass) {
    console.log('NOT RUN: E2E_ADMIN_* / E2E_CUSTOMER_* credentials missing (seed with php scripts/e2e/seed_test_accounts.php)');
    process.exitCode = 2;
    return;
  }
  fs.mkdirSync(OUT, { recursive: true });
  const stamp = String(Date.now());
  const ruleId = `custom_e2e_${stamp}`;
  const browser = await chromium.launch({ channel: 'chrome' });
  const adminCtx = await browser.newContext({ viewport: { width: 1440, height: 1000 }, serviceWorkers: 'block' });
  const custCtx = await browser.newContext({ viewport: { width: 1440, height: 1000 }, serviceWorkers: 'block' });
  let adminPage = null, custPage = null, created = false;
  const errors = [];
  try {
    const a = await login(adminCtx, adminEmail, adminPass);
    adminPage = a.page;
    record('admin login', a.ok);
    if (!a.ok) throw new Error('admin login failed');
    adminPage.on('pageerror', (e) => errors.push('admin: ' + e.message));

    await adminPage.goto(url('admin_conflict_rules'), { waitUntil: 'domcontentloaded' });
    await adminPage.locator('#crTable').waitFor();
    const baseRows = await adminPage.locator('#crTable tbody tr').count();
    record('admin page lists base rules', baseRows >= 11, `rows=${baseRows}`);

    // Create the rule through the UI.
    await adminPage.locator('#crAddBtn').click();
    await adminPage.locator('#crName').fill(`e2e ${stamp}`);
    record('rule id preview', (await adminPage.locator('#crIdPreview').innerText()) === ruleId, ruleId);
    for (const [side, key] of [['A', SIDE_A], ['B', SIDE_B]]) {
      await adminPage.locator(`#crSearch${side}`).fill(key);
      await adminPage.locator(`#crPick${side} input[type=checkbox][value="${key}"]`).check();
    }
    await adminPage.locator('#crSource').fill('E2E automated test rule');
    await adminPage.locator('#crSeverity').selectOption('medium');
    await adminPage.locator('#crAdvice').fill('Quy tac kiem thu E2E tu dong, se bi xoa ngay sau khi chay.');
    created = true; // the rule may exist even when the UI reports an error, so cleanup always runs
    const nav = adminPage.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 20000 }).catch(() => null);
    await adminPage.locator('#crSave').click();
    if (!(await nav)) {
      await adminPage.screenshot({ path: path.join(OUT, '01-save-failed.png') });
      const msg = await adminPage.locator('#crFormError, #crAlert, .invalid-feedback:visible').allInnerTexts().catch(() => []);
      throw new Error('save did not reload the page: ' + msg.join(' / ').slice(0, 200));
    }
    const row = adminPage.locator('#crTable tbody tr').filter({ hasText: ruleId });
    await row.waitFor();
    record('rule created and listed as enabled', (await row.innerText()).includes('Đang bật'));
    await adminPage.screenshot({ path: path.join(OUT, '01-rule-created.png') });

    // Customer: cart with both products.
    const c = await login(custCtx, custEmail, custPass);
    custPage = c.page;
    record('customer login', c.ok);
    if (!c.ok) throw new Error('customer login failed');
    custPage.on('pageerror', (e) => errors.push('customer: ' + e.message));
    for (const id of PRODUCTS) {
      const res = await custCtx.request.post(url('them_gio_hang_ajax'), {
        form: { action: 'add_to_cart', product_id: id, quantity: '1' },
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      const ok = res.ok() && (await res.json().catch(() => ({}))).ok === true;
      record(`add product ${id} to cart`, ok);
      if (!ok) throw new Error('add to cart failed');
    }
    const on = await waitCart(custPage, true);
    record('conflict warning appears with the custom rule', on.ok, `after ${on.seconds}s`);
    if (on.ok) {
      record('warning names both ingredients', /niacinamide/i.test(on.text) && /ascorbic/i.test(on.text), on.text.replace(/\s+/g, ' ').slice(0, 160));
      await custPage.screenshot({ path: path.join(OUT, '02-warning-shown.png') });
    }

    // Admin disables the rule.
    await adminPage.goto(url('admin_conflict_rules'), { waitUntil: 'domcontentloaded' });
    const row2 = adminPage.locator('#crTable tbody tr').filter({ hasText: ruleId });
    await Promise.all([
      adminPage.waitForNavigation({ waitUntil: 'domcontentloaded' }),
      row2.getByRole('button', { name: 'Tắt' }).click(),
    ]);
    const row3 = adminPage.locator('#crTable tbody tr').filter({ hasText: ruleId });
    record('rule shown as disabled', (await row3.innerText()).includes('Đã tắt'));
    const off = await waitCart(custPage, false);
    record('warning disappears after disabling', off.ok, `after ${off.seconds}s`);
    await custPage.screenshot({ path: path.join(OUT, '03-warning-gone.png') });
    record('no page errors', errors.length === 0, errors.join(' | '));
  } catch (e) {
    record('unexpected error', false, String(e && e.message || e).split('\n')[0]);
  } finally {
    // Always: delete the rule and empty the test customer's cart.
    try {
      if (adminPage) {
        await adminPage.goto(url('admin_conflict_rules'), { waitUntil: 'domcontentloaded' });
        const del = await adminApi(adminPage, { op: 'delete', rule_id: ruleId });
        const gone = del.status === 200 || del.status === 404;
        if (created || del.status === 200) record('cleanup: rule deleted', gone, `status=${del.status}`);
        else record('cleanup: rule deleted', gone, `status=${del.status} (never created)`);
      }
    } catch (e) { record('cleanup: rule deleted', false, String(e.message).split('\n')[0]); }
    try {
      for (const id of PRODUCTS) {
        await custCtx.request.post(url('xoa_gio_hang'), {
          form: { product_id: id }, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        });
      }
      if (custPage) {
        await custPage.goto(url('giohang'), { waitUntil: 'domcontentloaded' });
        const left = await custPage.locator('#cartItems [data-product-id]').count();
        record('cleanup: cart emptied', left === 0, `items left=${left}`);
      }
    } catch (e) { record('cleanup: cart emptied', false, String(e.message).split('\n')[0]); }
    await browser.close();
    console.log(JSON.stringify({ ruleId, passed: results.filter((r) => r.ok).length, failed: results.filter((r) => !r.ok).length }));
  }
})().catch((e) => { console.error(e); process.exitCode = 1; });
