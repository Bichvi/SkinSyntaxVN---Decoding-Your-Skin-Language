// TC-UC09-05: trang he_thong_cua_hang khi nguon noi dung (support.json) ngung hoat dong.
// Dung: node run_retest_uc09.cjs bad   (khi sst-php dang che support.json bang tep hong)
//       node run_retest_uc09.cjs good  (sau khi khoi phuc; ghi ket qua)
const R = require('./rtlib.cjs');
const fs = require('node:fs');
const mode = process.argv[2];
const F = R.ROOT + '/evidence/_uc09_' + mode + '.json';
(async () => {
  const { browser, page } = await R.openX();
  const resp = await R.go(page, 'he_thong_cua_hang'); await R.dropPopups(page);
  const status = resp.status(); const text = await R.txt(page);
  const stats = await page.evaluate(() => [...document.querySelectorAll('main *')].filter((e) => /Hotline tiếp nhận/.test(e.textContent) && e.children.length < 3).slice(-1).map((e) => e.parentElement.innerText.replace(/\s+/g, ' ')));
  const err = /chưa thể tải|không thể tải|thử lại|lỗi/i.exec(text.replace(/Hệ thống cửa hàng/gi, ''));
  await R.shot(page, 'retest_uc09_05_' + mode);
  const out = { status, stats, errNotice: err ? err[0] : null, hasRetryButton: await page.locator('button:has-text("Thử lại"), a:has-text("Thử lại")').count(), len: text.length };
  fs.writeFileSync(F, JSON.stringify(out));
  console.log(mode, JSON.stringify(out));
  if (mode === 'bad') {
    // loi tai trang phia trinh duyet: chan tai lieu bang page.route
    const b = await R.openX(); const p2 = b.page;
    await p2.route('**/index.php?r=he_thong_cua_hang*', (r) => r.abort('connectionfailed'));
    let navErr = null; try { await R.go(p2, 'he_thong_cua_hang'); } catch (e) { navErr = e.message.split('\n')[0]; }
    await R.shot(p2, 'retest_uc09_05_route').catch(() => {});
    fs.writeFileSync(R.ROOT + '/evidence/_uc09_route.json', JSON.stringify({ navErr }));
    await b.browser.close();
  }
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
