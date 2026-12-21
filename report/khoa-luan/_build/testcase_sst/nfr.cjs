const L = require('./lib.cjs');
const fs = require('node:fs');
const { chromium } = require('C:/Users/GIGABYTE/AppData/Local/npm-cache/_npx/9833c18b2d85bc59/node_modules/playwright');
const R = {};
const rec = (k, ok, v) => { R[k] = { ok, v }; console.log(k, ok, JSON.stringify(v)); };
(async () => {
  const only = process.argv.slice(2);
  const want = (k) => !only.length || only.includes(k);
  if (want('SEC-03')) {
    const { browser, page } = await L.open();
    const probe = async (who, pw, routes) => {
      const c = await browser.newContext(); const p = await c.newPage();
      if (who) await L.login(p, who);
      const out = {};
      for (const r of routes) { await L.go(p, r).catch(() => {}); out[r] = new URL(p.url()).searchParams.get('r') + ' | ' + (await p.evaluate(() => document.body.innerText.slice(0, 5000))).match(/Quản trị SkinSyntaxVN|không có quyền|Đăng nhập/i)?.[0]; }
      await c.close(); return out;
    };
    const g = await probe('', '', ['admin_dashboard', 'staff_dashboard', 'admin_users']);
    const k = await probe('kh.g1b@example.com', '', ['admin_dashboard', 'staff_dashboard', 'admin_users']);
    const n = await probe('nv.g1@example.com', '', ['admin_users', 'admin_vouchers', 'admin_reports', 'staff_dashboard']);
    rec('SEC-03', null, { khach_vang_lai: g, khach_hang: k, nhan_vien: n });
    await browser.close();
  }
  if (want('USA-01')) {
    const b = await chromium.launch({ channel: 'chrome' });
    const c = await b.newContext({ viewport: { width: 375, height: 812 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
    const p = await c.newPage(); const out = {};
    const id = L.mongo('db.san_pham.findOne({trang_thai:"active",so_luong_ton_kho:{$gt:5}}).ma_san_pham.toString()');
    for (const [n, q] of [['home', ''], ['danhsach', ''], ['chitiet', `&id=${id}`], ['giohang', ''], ['goiy', ''], ['dangnhap', ''], ['flash_sale', '']]) {
      await L.go(p, n, q); await p.waitForTimeout(1500);
      out[n] = await p.evaluate(() => [document.documentElement.scrollWidth, innerWidth, getComputedStyle(document.documentElement).overflowX + '/' + getComputedStyle(document.body).overflowX]);
    }
    rec('USA-01', Object.values(out).every((x) => x[0] <= x[1] + 1), out); await b.close();
  }
  if (want('COM-01')) {
    const out = {};
    for (const ch of ['chrome', 'msedge']) {
      const b = await chromium.launch({ channel: ch }); const p = await b.newPage(); const err = [];
      p.on('pageerror', (e) => err.push(e.message.slice(0, 120)));
      await L.go(p, 'home'); const t = await p.title(); await L.login(p, 'kh.g1b@example.com'); await L.go(p, 'hoso');
      out[ch] = { v: b.version(), t, hoso: new URL(p.url()).searchParams.get('r'), err }; await b.close();
    }
    rec('COM-01', Object.values(out).every((x) => x.hoso === 'hoso'), out);
  }
  if (want('SEC-02')) {
    const { browser, page } = await L.open(); const out = [];
    const em = 'nfr.' + Date.now() + '@example.com';
    for (let i = 1; i <= 12; i++) { await L.login(page, em, 'Sai@12345'); const t = await page.evaluate(() => fetch('/index.php?r=dangnhap', { credentials: 'same-origin' }).then((r) => r.text()).then((h) => (h.match(/Bạn thao tác quá nhiều lần[^<]*|Email hoặc mật khẩu[^<]*|không đúng[^<]*/i) || [''])[0])); out.push(t); }
    rec('SEC-02', /quá nhiều lần/.test(out.slice(9).join('')), out.map((x, i) => `${i + 1}:${x}`)); await browser.close();
  }
  if (want('SEC-06')) {
    const { browser, page } = await L.open(); let fired = 0;
    page.on('dialog', (d) => { fired++; d.dismiss(); });
    await L.login(page, 'kh.g1b@example.com');
    const id = L.mongo('db.san_pham.findOne({trang_thai:"active",so_luong_ton_kho:{$gt:5}}).ma_san_pham.toString()');
    await page.evaluate(() => { window.__x = 0; });
    const payload = '<script>alert(1)</script><img src=x onerror=alert(2)> NFR';
    await L.go(page, 'chitiet', `&id=${id}`);
    const r = await page.evaluate(async ([payload, id]) => { const f = [...document.querySelectorAll('form')].find((x) => /guicauhoi|hoidap/.test(x.action)); if (!f) return 'no form'; const fd = new FormData(f); const ta = f.querySelector('textarea'); fd.set(ta.name, payload); const x = await fetch(f.action, { method: 'POST', body: fd, credentials: 'same-origin' }); return x.status + ' ' + x.url; }, [payload, id]);
    const inDb = L.mongo('db.hoi_dap_san_pham.find({cau_hoi:/NFR/}).sort({_id:-1}).limit(1).toArray()[0]');
    await L.go(page, 'chitiet', `&id=${id}`); await page.waitForTimeout(2500);
    const shown = await page.evaluate(() => document.body.innerText.includes('<script>alert(1)</script>'));
    const tag = await page.evaluate(() => [...document.querySelectorAll('img')].some((i) => i.getAttribute('onerror') === 'alert(2)'));
    await L.login(page, 'x@x'); rec('SEC-06', fired === 0 && !tag, { r, luu: inDb && inDb.cau_hoi, hien_chu: shown, the_img: tag, dialog: fired });
    await browser.close();
  }
  fs.writeFileSync('nfr.json', JSON.stringify({ ...(fs.existsSync('nfr.json') ? JSON.parse(fs.readFileSync('nfr.json')) : {}), ...R }, null, 1));
})();
