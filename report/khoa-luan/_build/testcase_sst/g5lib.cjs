// Ham dung chung cho nhom g5 (khong sua lib.cjs)
const L = require('./lib.cjs');
const G = 'g5';
const rec = (code, status, actual, evidence = '') => L.record(G, code, status, actual, evidence);
const mongo = L.mongo;
async function session(email = 'admin.g5@example.com') {
  const { browser, ctx, page } = await L.open();
  page.dialogs = []; page.dialogMode = 'accept';
  page.on('dialog', async (d) => { page.dialogs.push(d.message()); if (page.dialogMode === 'accept') await d.accept(); else await d.dismiss(); });
  const r = await L.login(page, email);
  return { browser, ctx, page, loginRes: r };
}
const flashMsg = (page) => page.evaluate(() => {
  const e = document.querySelector('.alert-success, .alert-danger');
  return e ? { type: e.className.includes('success') ? 'success' : 'error', text: e.innerText.trim() } : null;
});
async function stripPopups(page) {
  await page.evaluate(() => { document.querySelectorAll('.modal-backdrop,[id*=survey i],[class*=welcome-popup i]').forEach((e) => e.remove()); }).catch(() => {});
}
/** Click nut va cho dieu huong; tra ve {navigated, native}. native = thong bao HTML5 neu form bi chan. */
async function clickWait(page, btn, form) {
  let native = null;
  if (form) native = await form.evaluate((f) => { if (f.noValidate || f.checkValidity()) return null; const el = [...f.elements].find((x) => x.willValidate && !x.checkValidity()); return el ? { name: el.name, msg: el.validationMessage } : { name: '?', msg: '?' }; });
  const nav = page.waitForNavigation({ timeout: native ? 2500 : 25000, waitUntil: 'domcontentloaded' }).then(() => true).catch(() => false);
  await btn.click();
  const navigated = await nav;
  if (navigated) await stripPopups(page);
  return { navigated, native };
}
async function fill(form, map) {
  for (const [k, v] of Object.entries(map)) {
    const el = form.locator(`[name="${k}"]`).first();
    const tag = await el.evaluate((e) => e.tagName.toLowerCase());
    if (tag === 'select') await el.selectOption(String(v));
    else await el.fill(String(v));
  }
}
const q = (s) => JSON.stringify(s);
module.exports = { L, rec, mongo, session, flashMsg, clickWait, fill, q, stripPopups };
