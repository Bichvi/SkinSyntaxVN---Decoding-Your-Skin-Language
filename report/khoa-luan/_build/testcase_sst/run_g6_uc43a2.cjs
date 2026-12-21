const G = require('./g6idol.cjs'); const { mongo, record, shot } = G;
(async () => { const { browser, page } = await G.adminPage(); page.on('dialog', d => d.accept());
try {
 await G.openStudio(page);
 const nm = mongo(`db.ai_idol_campaigns.find({name:'AI Idol 2026-12-01'},{status:1}).sort({created_at:-1}).limit(1).toArray()[0]`);
 const board = nm ? await page.locator(`#activityList .act-card[data-act-id="${nm._id}"]`).count() : -1;
 const r = JSON.parse(require('fs').readFileSync(__dirname + '/results_g6.json', 'utf8'))['TC-UC43.1-01'];
 record('g6','TC-UC43.1-01', /Đã tạo chương trình\. Theo dõi tiến độ ở bảng Hoạt động\./.test(r.actual) ? 'Đạt' : 'Không đạt', r.actual.replace(/hiện trong bảng Hoạt động=0/, `hiện trong bảng Hoạt động sau khi tải lại trang=${board}`) + '; công việc dựng video do worker tạo sau (sst không có worker) nên danh sách công việc rỗng', r.evidence);
 await page.locator('#autoFlowTab').click(); await page.waitForTimeout(500);
 await page.locator('#autoBrief').fill('Làm video giới thiệu kem chống nắng cho da dầu');
 await page.locator('input[name=autoApprovalMode][value=MANUAL]').check({ force: true });
 await page.locator('#autoSubmit').click();
 await page.waitForFunction(() => { const m = document.getElementById('autoMessage'); return m && !m.hidden && m.textContent.trim(); }, null, { timeout: 120000 }).catch(() => {});
 const m2 = await page.evaluate(() => document.getElementById('autoMessage').textContent.trim());
 const card = (await page.evaluate(() => document.getElementById('autoCard').innerText || '')).replace(/\s+/g,' ').slice(0,250);
 await shot(page,'g6_uc43_1_02');
 record('g6','TC-UC43.1-02', m2 === 'Đã giao cho Syna. Kết quả hiện ở thẻ bên dưới.' ? 'Đạt':'Không đạt', `Tab Tự động, chế độ Duyệt kịch bản trước; thông báo="${m2}"; thẻ kết quả="${card}"`, 'evidence/g6_uc43_1_02.png');
} catch(e){console.log('ERR',e.message.slice(0,300))}
await browser.close(); })();
