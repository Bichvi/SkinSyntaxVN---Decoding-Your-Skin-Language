// UC43.1 - Tao chien dich video (Syna) qua wizard Thu cong va tab Tu dong
const G = require('./g6idol.cjs');
const { mongo, record, shot } = G;
const campCount = () => mongo(`db.ai_idol_campaigns.countDocuments()`);
const msg = (page, id) => page.evaluate((i) => (document.getElementById(i) || {}).textContent.trim(), id);
async function pickProduct(page, term) {
  await page.locator('#manualFlowTab').click(); await page.waitForTimeout(1500);
  await page.waitForFunction(() => /sản phẩm phù hợp/.test((document.getElementById('manualResultStatus') || {}).textContent || ''), null, { timeout: 60000 });
  await page.locator('#manualSearch').fill(term); await page.waitForTimeout(1200);
  await page.locator('#manualProductList li input[type=checkbox]').first().check(); await page.waitForTimeout(400);
}
async function toStep4(page) { for (let i = 0; i < 3; i++) { await page.locator('#manualNext').click(); await page.waitForTimeout(500); } }
(async () => {
  const { browser, page } = await G.adminPage();
  page.on('dialog', d => d.accept());
  try {
    // ---- 01: wizard thu cong, Tao & duyet kich ban
    await G.openStudio(page);
    const before = campCount();
    await pickProduct(page, 'chống nắng');
    const chosen = await page.locator('#manualSelectedCount').innerText();
    await page.locator('#manualNext').click(); await page.waitForTimeout(500);
    const purposes = await page.locator('.wz-purpose').allInnerTexts();
    const liveFieldsHidden = await page.locator('#manualLiveFields').isHidden();
    await page.locator('#manualNext').click(); await page.waitForTimeout(500);
    await page.locator('#manualNext').click(); await page.waitForTimeout(800);
    const review = (await page.locator('#manualReview').innerText()).replace(/\s+/g, ' ').slice(0, 300);
    await shot(page, 'g6_uc43_1_01_review');
    await page.locator('#manualCreateReview').click(); await page.waitForTimeout(6000);
    const m1 = await msg(page, 'manualMessage');
    const after = campCount();
    const newest = mongo(`db.ai_idol_campaigns.find({},{name:1,status:1,product_ids:1,platforms:1,'configuration.script_approval_mode':1,created_by:1,created_at:1}).sort({created_at:-1}).limit(1).toArray()[0]`);
    const jobs = mongo(`db.ai_idol_jobs.find({campaign_id:'${newest._id}'},{status:1}).toArray().map(j=>j.status)`);
    await shot(page, 'g6_uc43_1_01');
    const inBoard = await page.locator(`#activityList .act-card[data-act-id="${newest._id}"]`).count();
    record('g6', 'TC-UC43.1-01', m1 === 'Đã tạo chương trình. Theo dõi tiến độ ở bảng Hoạt động.' && after === before + 1 && jobs.length > 0 ? 'Đạt' : 'Không đạt', `Chọn sản phẩm chống nắng (${chosen}); bước 2 mục đích: ${purposes.map(p => p.split('\n')[0]).join(' / ')}, ô lịch phát/kênh phát chỉ hiện khi chọn Livestream (ẩn với Video sản phẩm=${liveFieldsHidden}); bước 4: "${review}"; bấm “Tạo & duyệt kịch bản”; thông báo="${m1}"; CSDL: số chương trình ${before}->${after}, chương trình mới name="${newest.name}", status=${newest.status}, platforms=${JSON.stringify(newest.platforms)}, approval=${newest.configuration && newest.configuration.script_approval_mode}, công việc=${JSON.stringify(jobs)}; hiện trong bảng Hoạt động=${inBoard}. Lưu ý: với mục đích Video sản phẩm không có lịch phát/kênh phát để nhập (tài liệu ghi lịch 08:00 ngày 06/12, kênh trang sản phẩm chỉ áp dụng cho Livestream)`, 'evidence/g6_uc43_1_01.png');

    // ---- 03: roi khoi wizard o buoc 2 khong tao
    await G.openStudio(page); const b3 = campCount();
    await pickProduct(page, 'chống nắng'); await page.locator('#manualNext').click(); await page.waitForTimeout(500);
    const stepTxt = await page.locator('#manualStepCounter').innerText();
    await G.openStudio(page); // roi trang
    record('g6', 'TC-UC43.1-03', campCount() === b3 ? 'Đạt' : 'Không đạt', `Đang ở "${stepTxt}" rồi rời trang (không có nút đóng riêng cho trình hướng dẫn); số chương trình ${b3} -> ${campCount()}`);

    // ---- 04: thieu lich phat / kenh phat (Livestream)
    await G.openStudio(page);
    await pickProduct(page, 'chống nắng'); await page.locator('#manualNext').click(); await page.waitForTimeout(500);
    await page.locator('input[name=manualPurpose][value=live_only]').check({ force: true }); await page.waitForTimeout(500);
    await page.locator('#manualScheduledAt').fill('');
    await page.locator('#manualNext').click(); await page.waitForTimeout(600);
    const m4a = await msg(page, 'manualMessage'); const step4a = await page.locator('#manualStepCounter').innerText();
    await page.locator('#manualScheduledAt').fill('2026-12-06T08:00');
    await page.locator('input[name=manualPlatform]').evaluateAll(els => els.forEach(e => { e.checked = false; e.dispatchEvent(new Event('change', { bubbles: true })); }));
    await page.locator('#manualNext').click(); await page.waitForTimeout(600);
    const m4b = await msg(page, 'manualMessage'); const step4b = await page.locator('#manualStepCounter').innerText();
    await shot(page, 'g6_uc43_1_04');
    record('g6', 'TC-UC43.1-04', m4a && m4b && /Bước 2/.test(step4a) ? 'Đạt' : 'Không đạt', `Livestream bỏ trống lịch phát: "${m4a}" (${step4a}); có lịch nhưng bỏ chọn mọi kênh phát: "${m4b}" (${step4b}); không tạo chương trình=${campCount() === after}. Thông báo là lỗi ở trình hướng dẫn (không có chuỗi “dữ liệu chương trình không hợp lệ” như tài liệu)`, 'evidence/g6_uc43_1_04.png');

    // ---- 05: Syna ngung hoat dong (chi chan sst-php toi sst-idol)
    await G.openStudio(page);
    await pickProduct(page, 'chống nắng'); await toStep4(page);
    G.hostsBlock();
    try {
      const b5 = campCount();
      await page.locator('#manualCreateReview').click(); await page.waitForTimeout(6000);
      const m5 = await msg(page, 'manualMessage'); await shot(page, 'g6_uc43_1_05');
      record('g6', 'TC-UC43.1-05', /Không thể kết nối đến dịch vụ Syna/.test(m5) && campCount() === b5 ? 'Đạt' : 'Không đạt', `Chặn sst-php tới sst-idol (ghi 127.0.0.1 sst-idol vào /etc/hosts của sst-php, đã gỡ sau đó); thông báo="${m5}"; số chương trình ${b5} -> ${campCount()}`, 'evidence/g6_uc43_1_05.png');
    } finally { G.hostsRestore(); }

    // ---- 02: tab Tu dong (dung dich vu Syna that, 1 lan goi LLM lap ke hoach)
    await G.openStudio(page);
    await page.locator('#autoBrief').fill('Làm video giới thiệu kem chống nắng cho da dầu');
    await page.locator('input[name=autoApprovalMode][value=MANUAL]').check({ force: true });
    const b2 = campCount();
    await page.locator('#autoSubmit').click();
    await page.waitForFunction(() => { const m = document.getElementById('autoMessage'); return m && !m.hidden && m.textContent.trim(); }, null, { timeout: 120000 }).catch(() => {});
    await page.waitForTimeout(1500);
    const m2 = await msg(page, 'autoMessage'); const card = (await page.evaluate(() => (document.getElementById('autoCard') || {}).innerText || '')).replace(/\s+/g, ' ').slice(0, 300);
    const a2 = campCount(); await shot(page, 'g6_uc43_1_02');
    const run = mongo(`db.ai_idol_agent_runs.find({},{status:1,current_stage:1,'autonomy_policy':1,brief:1,campaign_id:1}).sort({created_at:-1}).limit(1).toArray()[0]`);
    record('g6', 'TC-UC43.1-02', m2 === 'Đã giao cho Syna. Kết quả hiện ở thẻ bên dưới.' ? 'Đạt' : 'Không đạt', `Tab Tự động, yêu cầu "Làm video giới thiệu kem chống nắng cho da dầu", chọn “Duyệt kịch bản trước”; thông báo="${m2}"; thẻ kết quả="${card}"; agent run mới nhất: ${JSON.stringify(run).slice(0, 300)}; số chương trình ${b2} -> ${a2}`, 'evidence/g6_uc43_1_02.png');
  } catch (e) { console.log('ERR', e.stack); try { G.hostsRestore(); } catch (x) {} }
  await browser.close();
})();
