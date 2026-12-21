const G = require('./g3lib.cjs');
(async () => {
  G.seedProducts(); G.flush();
  const u = G.mkUser('c9'); const { browser, page } = await G.sess(u.email);
  let dialogs = []; page.on('dialog', async (d) => { dialogs.push(d.message()); await d.dismiss(); });
  const xss = '<script>alert(1)</script><img src=x onerror=alert(2)>';
  await G.go(page, 'chitiet', '&id=960002&tab=hoi-dap'); await G.dismissPopups(page);
  await page.fill('textarea[name=cau_hoi]', xss);
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.evaluate(() => { const f = document.querySelector('form.qa-form'); f.noValidate = true; f.querySelector('button[type=submit]').click(); })]);
  await G.dismissPopups(page); await page.waitForTimeout(2500);
  const r = await page.evaluate(() => { const p = document.querySelector('#pane-hoi-dap') || document.body; return { text: p.innerText.includes('<script>alert(1)</script>'), imgs: [...document.querySelectorAll('#pane-hoi-dap img[src="x"], #pane-hoi-dap img[onerror]')].length, scripts: [...document.querySelectorAll('#pane-hoi-dap script')].length }; });
  const row = G.mongo(`db.hoi_dap_san_pham.findOne({ma_khach_hang:${u.ma_kh},cau_hoi:{$regex:'alert\\(1\\)'}},{cau_hoi:1,trang_thai:1,_id:0})`);
  await G.shot(page, 'sec06');
  console.log(JSON.stringify({ dialogs, r, row, url: page.url() }));
  await browser.close();
})();
