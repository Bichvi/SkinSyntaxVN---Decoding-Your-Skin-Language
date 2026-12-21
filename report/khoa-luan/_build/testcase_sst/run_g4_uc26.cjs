const { L, as, flash, rec, clean, alertsFromHtml } = require('./g4h.cjs');
(async () => {
  const s = await as('nv.g4@example.com'); const p = s.page;
  const gotoDash = async (q = '') => { await L.go(p, 'staff_dashboard', q); await p.waitForTimeout(800); };
  const body = async () => clean(await p.innerText('body'));
  // 01
  await gotoDash();
  await p.fill('#staffDashboardStartDate', '2026-11-24'); await p.fill('#staffDashboardEndDate', '2026-11-30');
  await Promise.all([p.waitForNavigation(), p.click('button:has-text("Lọc ngày")')]);
  const t1 = await body();
  const rows = await p.$$eval('table.table-sm tbody tr', trs => trs.map(t => t.innerText.replace(/\s+/g, ' ').trim()));
  const canv = await p.$$eval('canvas', c => c.map(x => x.id));
  const ls = await p.$$eval('.staff-task-item', a => a.length);
  const kpi = t1.match(/Hoạt động trong kỳ \d+ Đơn hoàn tất \d+ Phản hồi chat \d+ Hỏi đáp & đánh giá \d+/);
  await L.shot(p, 'g4_uc26_01_filter');
  const startVal = await p.inputValue('#staffDashboardStartDate'); const endVal = await p.inputValue('#staffDashboardEndDate');
  // xem tat ca don
  const lnk = p.locator('a:has-text("Xem tất cả")').first();
  await Promise.all([p.waitForNavigation(), lnk.click()]);
  const afterUrl = p.url(); const h1 = clean(await p.locator('h1').first().innerText().catch(() => ''));
  const ok01 = rows.length === 7 && canv.includes('staffWorkloadChart') && ls > 0 && /staff_orders/.test(afterUrl) && startVal === '2026-11-24' && endVal === '2026-11-30';
  rec('TC-UC26-01', ok01 ? 'Đạt' : 'Không đạt', `Lọc 24/11/2026-30/11/2026: bảng ${rows.length} dòng ngày (${rows[0]} ... ${rows[6]}), thẻ tổng ${kpi ? kpi[0] : 'n/a'}, biểu đồ ${canv.join(',')}, ${ls} mục công việc; bấm "Xem tất cả" mở ${afterUrl} (tiêu đề "${h1}")`, 'evidence/g4_uc26_01_filter.png');
  // 02
  await gotoDash('&start_date=2026-02-31');
  let al = await flash(p); const f2 = await p.$$eval('.alert', a => a.map(x => x.innerText.trim()));
  let s2 = await p.inputValue('#staffDashboardStartDate'), e2 = await p.inputValue('#staffDashboardEndDate');
  const today = new Date(); const d7 = new Date(Date.now() - 6 * 864e5); const iso = (d) => { const o = new Date(d.getTime() + 7 * 36e5); return o.toISOString().slice(0, 10); };
  await L.shot(p, 'g4_uc26_02');
  rec('TC-UC26-02', (f2.some(x => x === 'Ngày lọc không hợp lệ. Đang hiển thị lại 7 ngày gần nhất.') && s2 === iso(d7) && e2 === iso(today)) ? 'Đạt' : 'Không đạt', `Nhập start_date=2026-02-31 (ngày 31/02/2026 không nhập được vào ô date nên gửi qua tham số lọc): thông báo "${f2.join(' | ')}"; ô Từ ngày=${s2}, Đến ngày=${e2} (7 ngày gần nhất)`, 'evidence/g4_uc26_02.png');
  // 03
  await p.fill('#staffDashboardStartDate', '2026-11-20'); await p.fill('#staffDashboardEndDate', '2026-11-10');
  await Promise.all([p.waitForNavigation(), p.click('button:has-text("Lọc ngày")')]);
  const f3 = await p.$$eval('.alert', a => a.map(x => x.innerText.trim())); const top3 = await p.evaluate(() => { const a = [...document.querySelectorAll('.alert')].find(x => /Khoảng thời gian/.test(x.innerText)); if (!a) return -1; return Math.round(a.getBoundingClientRect().top); });
  s2 = await p.inputValue('#staffDashboardStartDate'); e2 = await p.inputValue('#staffDashboardEndDate');
  await L.shot(p, 'g4_uc26_03');
  rec('TC-UC26-03', (f3.includes('Khoảng thời gian không hợp lệ. Đang hiển thị lại 7 ngày gần nhất.') && s2 === iso(d7) && top3 >= 0 && top3 < 200) ? 'Đạt' : 'Không đạt', `Từ 20/11/2026 đến 10/11/2026: thông báo "${f3.join(' | ')}" (vị trí top=${top3}px, ở đầu trang dashboard); bộ lọc đưa về ${s2} đến ${e2}`, 'evidence/g4_uc26_03.png');
  // 04
  await p.fill('#staffDashboardStartDate', '2025-01-01'); await p.fill('#staffDashboardEndDate', '2026-11-30');
  await Promise.all([p.waitForNavigation(), p.click('button:has-text("Lọc ngày")')]);
  const f4 = await p.$$eval('.alert', a => a.map(x => x.innerText.trim())); s2 = await p.inputValue('#staffDashboardStartDate'); e2 = await p.inputValue('#staffDashboardEndDate');
  await L.shot(p, 'g4_uc26_04');
  rec('TC-UC26-04', (f4.includes('Dashboard chỉ cho phép xem tối đa 366 ngày mỗi lần.') && s2 === iso(d7) && e2 === iso(today)) ? 'Đạt' : 'Không đạt', `Từ 01/01/2025 đến 30/11/2026: thông báo "${f4.join(' | ')}"; bộ lọc về mặc định ${s2} đến ${e2}`, 'evidence/g4_uc26_04.png');
  await s.browser.close();
})().catch(e => { console.error(e); process.exit(1); });
