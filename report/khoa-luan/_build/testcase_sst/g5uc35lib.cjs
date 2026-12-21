const { L, rec, mongo, session, flashMsg, clickWait, fill, q, stripPopups } = require('./g5lib.cjs');
const EM = 'g5.lan.nguyen@example.com', NAME = 'G5 Nguyễn Lan', SEM = 'g5.nv.moi@example.com', SNAME = 'G5 Nhân viên Mới';
const custForm = (p) => p.locator('form[action*="admin_customer_save"]');
const staffForm = (p) => p.locator('form[action*="admin_staff_save"]');
const openAll = (p) => p.evaluate(() => document.querySelectorAll('details.user-form-disclosure').forEach((d) => (d.open = true)));
async function openUsers(p) { await L.go(p, 'admin_users'); await stripPopups(p); await openAll(p); }
async function openEdit(p, kind, id) {
  await L.go(p, 'admin_users'); await stripPopups(p);
  await p.locator(`a[href*="${kind}_edit=${id}"]`).first().click();
  await p.waitForLoadState('domcontentloaded'); await openAll(p);
}
async function submitForm(p, f, vals, bypass) {
  await fill(f, vals);
  if (bypass) await f.evaluate((x) => (x.noValidate = true));
  const r = await clickWait(p, f.locator('button[type=submit]'), f);
  return { ...r, flash: r.navigated ? await flashMsg(p) : null };
}
// edit = null -> them moi; edit = id -> bam Sua o dong do roi luu
async function saveCustomer(p, vals, { bypass = false, edit = null } = {}) {
  if (edit) await openEdit(p, 'customer', edit); else await openUsers(p);
  return submitForm(p, custForm(p), vals, bypass);
}
async function saveStaff(p, vals, { bypass = false, edit = null } = {}) {
  if (edit) await openEdit(p, 'staff', edit); else await openUsers(p);
  return submitForm(p, staffForm(p), vals, bypass);
}
const show = (r) => (r.flash ? `"${r.flash.text}" (${r.flash.type})` : `khong chuyen trang; HTML5: ${JSON.stringify(r.native)}`);
const failOn = (coll) => mongo(`db.runCommand({collMod:'${coll}',validator:{ho_ten:{$ne:'G5-FAIL'}},validationLevel:'strict',validationAction:'error'})`);
const failOff = (coll) => mongo(`db.runCommand({collMod:'${coll}',validator:{},validationLevel:'off'})`);
module.exports = { L, rec, mongo, session, flashMsg, clickWait, fill, q, stripPopups, EM, NAME, SEM, SNAME, custForm, staffForm, openAll, openUsers, openEdit, saveCustomer, saveStaff, show, failOn, failOff };
