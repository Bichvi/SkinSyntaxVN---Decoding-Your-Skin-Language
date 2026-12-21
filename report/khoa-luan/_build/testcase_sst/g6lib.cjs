const L = require('./lib.cjs');
async function adminPage(opts = {}) {
  const { browser, ctx, page } = await L.open(opts);
  const r = await L.login(page, 'admin.g6@example.com');
  return { browser, ctx, page, r };
}
const txt = async (page) => (await page.evaluate(() => document.body.innerText)).replace(/\s+/g, ' ');
const dropPopups = (page) => page.evaluate(() => { document.querySelectorAll('[class*=survey],[id*=survey],[class*=welcome-popup],.modal-backdrop').forEach(e => { if (!e.closest('.modal.show')) e.remove(); }); document.body.classList.remove('modal-open'); }).catch(() => {});
module.exports = { ...L, adminPage, txt, dropPopups };
