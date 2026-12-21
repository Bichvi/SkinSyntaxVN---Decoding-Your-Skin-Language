// Thu vien dung chung cho viec chay testcase tren moi truong sst (http://localhost:8090, Mongo/Redis rieng).
const path = 'C:/Users/GIGABYTE/AppData/Local/npm-cache/_npx/9833c18b2d85bc59/node_modules/playwright';
const { chromium } = require(path);
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const ROOT = __dirname.replace(/\\/g, '/');
const BASE = 'http://localhost:8090';
const env = { ...process.env, MSYS_NO_PATHCONV: '1' };
const sh = (args, input) => execFileSync('docker', args, { env, encoding: 'utf8', input, maxBuffer: 64e6, stdio: ['pipe', 'pipe', 'pipe'] });

/** Chay JS trong mongosh tren CSDL test, tra ve JSON. Vi du: mongo('db.voucher.countDocuments()') */
function mongo(js) {
  const out = sh(['exec', '-i', 'sst-mongo', 'mongosh', '--quiet', 'skinsyntax', '--file', '/dev/stdin'], `print("@@"+EJSON.stringify((function(){return (${js})})()))`);
  const i = out.lastIndexOf('@@');
  return JSON.parse(out.slice(i + 2).trim());
}
/** Xoa bo dem gioi han tan suat + cache. */
const flush = () => sh(['exec', 'sst-redis', 'redis-cli', 'FLUSHALL']);
/** Danh sach thu da gui (moi nhat truoc) toi dia chi `to`. */
function mails(to) {
  const out = sh(['exec', 'sst-php', 'sh', '-c', 'cd /tmp/skinsyntax-mail 2>/dev/null && for f in $(ls -t); do echo "@@FILE $f"; cat "$f"; echo; done']);
  return out.split('@@FILE ').slice(1).map((m) => m.replace(/=\r?\n/g, '').replace(/=([0-9A-F]{2})/g, (_, h) => String.fromCharCode(parseInt(h, 16)))).filter((m) => !to || m.toLowerCase().includes(to.toLowerCase()));
}
/** Ma 6 so trong thu moi nhat (giai ma base64 neu can). */
function otp(to) {
  for (const m of mails(to)) {
    let body = m;
    const b = m.match(/\r?\n\r?\n([A-Za-z0-9+/=\r\n]{80,})/);
    if (b) body += Buffer.from(b[1].replace(/\s/g, ''), 'base64').toString('utf8');
    const t = body.replace(/<style[\s\S]*?<\/style>/g, '').replace(/#[0-9a-fA-F]{6}/g, '').replace(/<[^>]+>/g, ' ');
    const x = t.match(/(?:^|[^\d])(\d{6})(?:[^\d]|$)/);
    if (x) return x[1];
  }
  return null;
}
async function open(opts = {}) {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 }, locale: 'vi-VN', ...opts });
  const page = await ctx.newPage();
  page.setDefaultTimeout(20000);
  page.errors = [];
  page.on('pageerror', (e) => page.errors.push(e.message));
  // popup khao sat chao mung che man hinh: tat bang localStorage/session neu co, va go khoi DOM
  await page.addInitScript(() => { try { for (const k of ['ss_welcome_popup_seen', 'skinsyntax_welcome_closed']) { localStorage.setItem(k, '1'); sessionStorage.setItem(k, '1'); } } catch (e) {} });
  return { browser, ctx, page };
}
const go = (page, r, q = '') => page.goto(`${BASE}/index.php?r=${r}${q}`, { waitUntil: 'domcontentloaded', timeout: 60000 });
/** Dang nhap bang form that qua trang dangnhap. Khach/nhan vien/admin dung chung xulydangnhap. */
async function login(page, email, password = 'Abcd@1234') {
  await go(page, 'dangnhap');
  const res = await page.evaluate(async ([email, password]) => {
    const f = [...document.querySelectorAll('form')].find((x) => /xulydangnhap/.test(x.getAttribute('action') || x.outerHTML));
    const fd = f ? new FormData(f) : new FormData();
    const em = f ? [...f.querySelectorAll('input')].find((i) => /email|login|tai|user/i.test(i.name)) : null;
    const pw = f ? f.querySelector('input[type=password]') : null;
    fd.set(em ? em.name : 'email', email); fd.set(pw ? pw.name : 'matkhau', password);
    const r = await fetch('/index.php?r=xulydangnhap', { method: 'POST', body: fd, credentials: 'same-origin' });
    return { url: r.url, status: r.status };
  }, [email, password]);
  return res;
}
const shot = async (page, name) => { const p = `${ROOT}/evidence/${name}.png`; fs.mkdirSync(`${ROOT}/evidence`, { recursive: true }); await page.screenshot({ path: p }); return p; };
/** Ghi ket qua 1 testcase. status: 'Đạt' | 'Không đạt' | 'Không chạy được'. actual: ket qua that quan sat duoc (tieng Viet, cu the). */
function record(group, code, status, actual, evidence = '') {
  const f = `${ROOT}/results_${group}.json`;
  const d = fs.existsSync(f) ? JSON.parse(fs.readFileSync(f, 'utf8')) : {};
  d[code] = { status, actual, evidence, at: new Date().toISOString() };
  fs.writeFileSync(f, JSON.stringify(d, null, 1));
  console.log(`${status === 'Đạt' ? 'PASS' : status === 'Không đạt' ? 'FAIL' : 'SKIP'} ${code} ${actual}`);
}
module.exports = { BASE, mongo, flush, mails, otp, open, go, login, shot, record, sh };
