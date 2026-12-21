// Thu vien rieng cho dot chay lai (retest). Khong sua lib.cjs.
const L = require('./lib.cjs');
const path = 'C:/Users/GIGABYTE/AppData/Local/npm-cache/_npx/9833c18b2d85bc59/node_modules/playwright';
const { chromium } = require(path);
const http = require('node:http');
const ROOT = __dirname.split(String.fromCharCode(92)).join('/');
const GROUP = 'retest';
const rec = (code, status, actual, evidence = '') => L.record(GROUP, code, status, actual, evidence);
/** Mo trinh duyet voi tham so rieng (host-resolver-rules, camera gia...). */
async function openX({ args = [], ctxOpts = {} } = {}) {
  const browser = await chromium.launch({ channel: 'chrome', headless: true, args });
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 }, locale: 'vi-VN', ignoreHTTPSErrors: true, ...ctxOpts });
  const page = await ctx.newPage();
  page.setDefaultTimeout(20000);
  page.errors = []; page.on('pageerror', (e) => page.errors.push(e.message));
  await page.addInitScript(() => { try { for (const k of ['ss_welcome_popup_seen', 'skinsyntax_welcome_closed']) { localStorage.setItem(k, '1'); sessionStorage.setItem(k, '1'); } } catch (e) {} });
  return { browser, ctx, page };
}
const dropPopups = (page) => page.evaluate(() => { document.querySelectorAll('[class*=survey],[id*=survey],[class*=welcome-popup],.modal-backdrop').forEach(e => { if (!e.closest('.modal.show')) e.remove(); }); document.body.classList.remove('modal-open'); }).catch(() => {});
const txt = async (page) => (await page.evaluate(() => document.body.innerText)).replace(/\s+/g, ' ');
/** Goi cong quan tri cua mock (127.0.0.1:port). */
function admin(port, p) {
  return new Promise((res, rej) => http.get({ host: '127.0.0.1', port, path: p }, (r) => { let d = ''; r.on('data', (c) => d += c); r.on('end', () => { try { res(JSON.parse(d)); } catch (e) { res(d); } }); }).on('error', rej));
}
const sms = (p) => admin(9000, p);
const llm = (p) => admin(9001, p);
const q = (s) => JSON.stringify(s);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
module.exports = { ...L, openX, dropPopups, txt, rec, sms, llm, admin, q, sleep, ROOT, chromium };
