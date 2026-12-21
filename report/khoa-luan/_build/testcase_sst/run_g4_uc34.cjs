const { L, as, rec, clean } = require('./g4h.cjs');
const fs = require('node:fs'); const cp = require('node:child_process');
(async () => {
  const s = await as('admin.g4@example.com'); const p = s.page;
  const iso = (d) => new Date(d.getTime() + 7 * 36e5).toISOString().slice(0, 10);
  const def = [iso(new Date(Date.now() - 6 * 864e5)), iso(new Date())];
  const go = async (q = '') => { await L.go(p, 'admin_dashboard', q); await p.waitForTimeout(800); };
  const filter = async (a, b) => { await p.fill('#dashboardStartDate', a); await p.fill('#dashboardEndDate', b); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Xem dữ liệu")')]); await p.waitForTimeout(600); };
  const warn = async () => p.$$eval('.alert', a => a.map(x => x.innerText.trim()));
  const vals = async () => [await p.inputValue('#dashboardStartDate'), await p.inputValue('#dashboardEndDate')];
  // ---- 01
  await go(); await filter('2026-11-01', '2026-11-30');
  const rows = await p.$$eval('table.table-sm tbody tr', t => t.length); const canv = await p.$$eval('canvas', c => c.map(x => x.id)); const w1 = await warn();
  const topTxt = clean(await p.locator('body').innerText()); await L.shot(p, 'g4_uc34_01');
  const kpi = topTxt.match(/Doanh thu[^.]{0,80}/);
  const detail = p.locator('a:has-text("Chi tiết")').first(); const href = await detail.getAttribute('href');
  await Promise.all([p.waitForNavigation(), detail.click()]); const rs = [await p.inputValue('#reportStartDate'), await p.inputValue('#reportEndDate')];
  await p.fill('#reportStartDate', '2026-11-01'); await p.fill('#reportEndDate', '2026-11-30'); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Lọc Báo Cáo")')]);
  const rep = clean(await p.locator('body').innerText()).slice(0, 0);
  const [dl] = await Promise.all([p.waitForEvent('download', { timeout: 30000 }), p.click('button:has-text("Xuất Excel")')]);
  const fp = require('path').join(__dirname, 'evidence', 'g4_bao_cao.xlsx'); fs.mkdirSync(require('path').dirname(fp), { recursive: true }); await dl.saveAs(fp);
  const sz = fs.statSync(fp).size; const lst = cp.spawnSync('python', ['-I', '-c', 'import zipfile,sys;z=zipfile.ZipFile(sys.argv[1]);print(",".join(z.namelist()));import re;x=z.read("xl/worksheets/sheet1.xml").decode();print(re.sub("<[^>]+>"," ",x)[:300])', fp], { encoding: 'utf8' }).stdout;
  rec('TC-UC34-01', rows > 0 && canv.includes('adminSalesChart') && w1.length === 0 && sz > 1000 && /xl\/workbook\.xml/.test(lst) ? 'Đạt' : 'Không đạt', `Lọc 01/11/2026-30/11/2026 bấm "Xem dữ liệu": bảng ${rows} dòng, biểu đồ ${canv.join(',')}, không có cảnh báo (${JSON.stringify(w1)}); liên kết "Chi tiết" (${href}) mở trang báo cáo giữ khoảng ngày ${rs.join(' đến ')}; lọc báo cáo rồi bấm "Xuất Excel": tải về "${dl.suggestedFilename()}" ${sz} byte, các phần trong tệp: ${lst.split('\n')[0]}; nội dung trang tính 1: ${lst.split('\n')[1]}`, 'evidence/g4_uc34_01.png');
  // ---- 02..04
  await go('&start_date=2026-02-31'); let w = await warn(); let v = await vals(); await L.shot(p, 'g4_uc34_02');
  rec('TC-UC34-02', w.includes('Ngày lọc không hợp lệ. Đang hiển thị lại 7 ngày gần nhất.') && v.join() === def.join() ? 'Đạt' : 'Không đạt', `start_date=2026-02-31 (ô date của trình duyệt không nhập được 31/02): ${JSON.stringify(w)}; bộ lọc về ${v.join(' đến ')}`, 'evidence/g4_uc34_02.png');
  await filter('2026-11-20', '2026-11-10'); w = await warn(); v = await vals(); await L.shot(p, 'g4_uc34_03');
  rec('TC-UC34-03', w.includes('Khoảng thời gian không hợp lệ. Đang hiển thị lại 7 ngày gần nhất.') && v.join() === def.join() ? 'Đạt' : 'Không đạt', `Từ 20/11/2026 đến 10/11/2026: ${JSON.stringify(w)}; bộ lọc về ${v.join(' đến ')}`, 'evidence/g4_uc34_03.png');
  await filter('2025-01-01', '2026-11-30'); w = await warn(); v = await vals(); await L.shot(p, 'g4_uc34_04');
  rec('TC-UC34-04', w.includes('Dashboard chỉ cho phép xem tối đa 366 ngày mỗi lần.') && v.join() === def.join() ? 'Đạt' : 'Không đạt', `Từ 01/01/2025 đến 30/11/2026: ${JSON.stringify(w)}; bộ lọc về ${v.join(' đến ')}`, 'evidence/g4_uc34_04.png');
  // ---- 05 khong co giao dich
  await filter('2027-03-01', '2027-03-07'); const t5 = clean(await p.locator('body').innerText()); const r5 = await p.$$eval('table.table-sm tbody tr', t => t.map(x => x.innerText.replace(/\s+/g, ' ').trim())); const w5 = await warn(); await L.shot(p, 'g4_uc34_05');
  const kp = await p.$$eval('.rounded-3.border.p-2', e => e.map(x => x.innerText.replace(/\s+/g, ' ').trim()));
  const allZero = r5.every(x => /^[\d\/]+ 0 0 ?đ 0 ?đ$/.test(x));
  const spec5 = r5.length === 1 && /Không có giao dịch/.test(r5[0]) && kp.slice(0,4).join('|').includes('Doanh thu kỳ 0 đ') && kp.slice(0,4).join('|').includes('Đơn hoàn tất 0');
  rec('TC-UC34-05', spec5 ? 'Đạt' : 'Không đạt', `${spec5 ? '' : '[CODE] '}Khoảng 01/03/2027-07/03/2027 (không có đơn): cảnh báo ${JSON.stringify(w5)}; ô tổng hợp ${JSON.stringify(kp.slice(0, 4))}; bảng theo ngày có ${r5.length} dòng: ${JSON.stringify(r5)} (không còn dòng dữ liệu theo ngày, chỉ dòng trạng thái trống)`, 'evidence/g4_uc34_05.png');
  // ---- 06 bao cao khoang ngay sai
  await L.go(p, 'admin_reports'); await p.fill('#reportStartDate', '2026-11-20'); await p.fill('#reportEndDate', '2026-11-10');
  await Promise.all([p.waitForNavigation(), p.click('button:has-text("Lọc Báo Cáo")')]); const w6 = await warn(); await L.shot(p, 'g4_uc34_06');
  // xuat voi khoang sai
  await p.fill('#reportStartDate', '2026-11-20'); await p.fill('#reportEndDate', '2026-11-10');
  let downloaded = false; p.once('download', () => { downloaded = true; });
  await Promise.all([p.waitForNavigation(), p.click('button:has-text("Xuất Excel")')]); await p.waitForTimeout(1500); const w6b = await warn();
  rec('TC-UC34-06', w6.includes('Khoảng thời gian chọn không hợp lệ.') && !downloaded ? 'Đạt' : 'Không đạt', `Trang báo cáo, Từ ngày 20/11/2026 sau Đến ngày 10/11/2026: bấm "Lọc Báo Cáo" báo ${JSON.stringify(w6)}; bấm "Xuất Excel" với khoảng sai: không tải tệp (downloaded=${downloaded}), trang ${p.url()} báo ${JSON.stringify(w6b)}`, 'evidence/g4_uc34_06.png');
  rec('TC-UC34-07', 'Không chạy được', 'Cần làm cho việc tạo tệp Excel phía máy chủ thất bại (ZipArchive/thư mục tạm của PHP). Không có cách can thiệp cục bộ an toàn: sửa mã nguồn bị cấm, còn chặn thư mục tạm hoặc tắt tiện ích zip trong container sst-php sẽ làm hỏng các nhóm khác đang chạy song song (phiên, tải ảnh). page.route chỉ chặn được phía trình duyệt, không phản ánh lỗi tạo tệp của máy chủ.', '');
  await s.browser.close();
})().catch(e => { console.error(e); process.exit(1); });
