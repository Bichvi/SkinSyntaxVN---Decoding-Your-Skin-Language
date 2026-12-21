// UC43.2 - Duyet kich ban video (Syna). Dung sst-idol, khong worker: cong viec chi toi trang thai QUEUED.
const G = require('./g6idol.cjs');
const { mongo, record, shot } = G;
const GOOD = 'Xin chào các bạn, hôm nay mình giới thiệu Gel Rửa Mặt Eucerin cho da nhờn mụn dung tích 200ml. Sản phẩm có chứa Salicylic Acid giúp làm sạch bã nhờn và bụi bẩn, hỗ trợ giảm mụn khi dùng đều đặn. Công thức không chứa xà phòng và hương liệu nên dịu nhẹ với da nhạy cảm. Bạn làm ướt mặt, lấy một lượng vừa đủ, massage nhẹ rồi rửa lại với nước. Mời bạn xem sản phẩm tại SkinSyntax nhé.';
const OVER = 'Xin chào các bạn, Gel Rửa Mặt Eucerin cho da nhờn mụn 200ml là thần dược trị khỏi hoàn toàn mụn chỉ sau một đêm, cam kết 100% hết mụn vĩnh viễn và không bao giờ tái phát cho mọi làn da. Dùng một lần là da hoàn hảo. Mời bạn mua ngay tại SkinSyntax nhé.';
const WRONG = 'Xin chào các bạn, Gel Rửa Mặt Eucerin có dung tích 1 lít, chứa Retinol 5 phần trăm và Vitamin C nồng độ cao, sản xuất tại Hàn Quốc, thuộc nhóm kem chống nắng. Sản phẩm chứa cồn và xà phòng mạnh, thích hợp để tẩy trang mắt môi. Mời bạn mua tại SkinSyntax nhé.';
const api = (page, route, q, body) => page.evaluate(async ({ route, q, body }) => {
  const r = await fetch('/index.php?r=' + route + q, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.AI_IDOL_CSRF }, body: JSON.stringify(body || {}) });
  return r.status + ' ' + JSON.stringify(await r.json()).slice(0, 400);
}, { route, q, body });
const editor = (jid) => `#script-${jid}`;
async function prep(page, tag, script, st = {}) {
  const A = G.seed({ tag, segments: [{ status: 'AWAITING_APPROVAL', job: { status: st.status || 'AWAITING_APPROVAL', stage: 'AWAITING_SCRIPT_APPROVAL', script } }] });
  await G.openStudio(page); await G.openItem(page, A.cid);
  const ed=page.locator("#script-"+A.items[0].job); await ed.waitFor({state:"attached",timeout:40000});
  if(!(await ed.isVisible())){const t=page.locator("[data-script-toggle=ed][data-job=\""+A.items[0].job+"\"]");if(await t.count())await t.click();else await page.locator("#activityDetailBody details.script-review summary").first().click();await page.waitForTimeout(500);}
  return A;
}
async function waitMsg(page, ms = 150000) {
  await page.waitForFunction(() => { const m = document.getElementById('activityDetailMessage'); return m && !m.hidden && m.textContent.trim(); }, null, { timeout: ms }).catch(() => {});
  await page.waitForTimeout(800);
  return G.detailMsg(page);
}
(async () => {
  const { browser, page } = await G.adminPage();
  page.on('dialog', d => d.accept());
  const scriptOf = (jid) => G.job(jid);
  try {
    // 01 luong chinh
    let A = await prep(page, 'duyet1', GOOD); let jid = A.items[0].job;
    const heading = (await page.locator('#activityDetailBody details.script-review summary').first().innerText().catch(() => '')).trim();
    const had = await page.locator(editor(jid)).inputValue();
    const edited = had.replace('Xin chào các bạn', 'Chào bạn');
    await page.locator(editor(jid)).fill(edited);
    await page.locator(`[data-approve-script="${jid}"]:has-text("Chấp nhận")`).click();
    let m = await waitMsg(page); let j = scriptOf(jid); await shot(page, 'g6_uc43_2_01');
    const pass1 = m === 'Đang tạo giọng & video…' && j.status === 'QUEUED' && j.script_status === 'APPROVED';
    record('g6', 'TC-UC43.2-01', pass1 ? 'Đạt' : 'Không đạt', `Mục “${heading}”, kịch bản ${had.length} ký tự, sửa câu mở đầu; thông báo="${m}"; CSDL công việc: status=${j.status}, script_status=${j.script_status}, script_version=${j.script_version}, kịch bản lưu ${(j.artifacts.script_text || '').length} ký tự${(j.artifacts.script_text || '').startsWith('Chào bạn') ? ' (giữ nguyên bản đã sửa)' : ' (KHÁC bản đã sửa: ' + (j.artifacts.script_text || '').slice(0, 60) + ')'}`, 'evidence/g6_uc43_2_01.png');
    // 02 dong khong duyet
    A = await prep(page, 'duyet2', GOOD); jid = A.items[0].job;
    await page.locator(editor(jid)).fill('G6 sua nhung khong duyet ' + GOOD);
    await page.locator('#activityDetail summary, #activityDetailBody summary').first().click().catch(() => {}); await page.waitForTimeout(600);
    j = scriptOf(jid);
    record('g6', 'TC-UC43.2-02', j.status === 'AWAITING_APPROVAL' ? 'Đạt' : 'Không đạt', `Sửa kịch bản rồi đóng mục “Chỉnh sửa & duyệt kịch bản” (nhấn tiêu đề mục để thu gọn), không bấm Chấp nhận; CSDL status=${j.status}, script_status=${j.script_status}, kịch bản vẫn là bản gốc=${(j.artifacts.script_text || '') === GOOD}`);
    // 03 xoa het noi dung
    A = await prep(page, 'duyet3', GOOD); jid = A.items[0].job;
    await page.locator(editor(jid)).fill(''); await page.locator(`[data-approve-script="${jid}"]:has-text("Chấp nhận")`).click(); await page.waitForTimeout(1500);
    m = await G.detailMsg(page); j = scriptOf(jid); await shot(page, 'g6_uc43_2_03');
    const api3 = await api(page, 'admin_ai_idol_approve_script', '&job_id=' + jid, { csrf: await page.evaluate(() => window.AI_IDOL_CSRF), script_text: '' });
    record('g6', 'TC-UC43.2-03', j.status === 'AWAITING_APPROVAL' && /thiếu nội dung kịch bản/i.test(m) ? 'Đạt' : 'Không đạt', `${/thiếu nội dung kịch bản/i.test(m) ? '' : '[DOC] '}Xóa toàn bộ nội dung rồi nhấn Chấp nhận: thông báo="${m}"; công việc vẫn status=${j.status} (không duyệt). Gọi thẳng API với script_text rỗng -> ${api3.slice(0, 200)} (máy chủ dùng lại bản đã lưu khi nội dung rỗng)`, 'evidence/g6_uc43_2_03.png');
    // 04 da duoc duyet truoc do
    const jobAfter = scriptOf(A.items[0].job);
    A = await prep(page, 'duyet4', GOOD); jid = A.items[0].job;
    mongo(`db.ai_idol_jobs.updateOne({_id:ObjectId('${jid}')},{$set:{status:'QUEUED',script_status:'APPROVED'}})`);
    const csrf = await page.evaluate(() => window.AI_IDOL_CSRF);
    const api4 = await api(page, 'admin_ai_idol_approve_script', '&job_id=' + jid, { csrf, script_text: GOOD });
    // giao dien
    await G.openStudio(page); await G.openItem(page, A.cid);
    const btn4t = await page.locator(`[data-approve-script="${jid}"]`).allInnerTexts(); const btn4 = await page.locator(`[data-approve-script="${jid}"]:has-text("Chấp nhận")`).count();
    record('g6', 'TC-UC43.2-04', /Kịch bản không ở trạng thái chờ duyệt\./.test(api4) ? 'Đạt' : 'Không đạt', `Công việc đã được duyệt (status QUEUED): giao diện không còn nút “Chấp nhận & tạo video” (số nút=${btn4}: ${JSON.stringify(btn4t)}); gọi API duyệt lại -> ${api4}; status CSDL=${scriptOf(jid).status}`);
    // 05 do dai
    A = await prep(page, 'duyet5', GOOD); jid = A.items[0].job;
    await page.locator(editor(jid)).fill('Kich ban 20 ky tu ne'); await page.locator(`[data-approve-script="${jid}"]:has-text("Chấp nhận")`).click(); await page.waitForTimeout(1200);
    const m5a = await G.detailMsg(page);
    const long = 'a'.repeat(20001);
    const api5 = await api(page, 'admin_ai_idol_approve_script', '&job_id=' + jid, { csrf, script_text: long });
    await shot(page, 'g6_uc43_2_05');
    record('g6', 'TC-UC43.2-05', m5a === 'Kịch bản cần ít nhất 40 ký tự.' && /Kịch bản không được vượt quá 20\.000 ký tự\./.test(api5) && scriptOf(jid).status === 'AWAITING_APPROVAL' ? 'Đạt' : 'Không đạt', `Kịch bản 20 ký tự trên giao diện: "${m5a}"; kịch bản 20.001 ký tự gọi API: ${api5.slice(0, 160)}; status CSDL=${scriptOf(jid).status}`, 'evidence/g6_uc43_2_05.png');
    // 06 he thong tu sua noi dung
    A = await prep(page, 'duyet6', OVER); jid = A.items[0].job;
    await page.locator(`[data-approve-script="${jid}"]:has-text("Chấp nhận")`).click();
    m = await waitMsg(page); j = scriptOf(jid); await shot(page, 'g6_uc43_2_06');
    const changed = (j.artifacts.script_text || '') !== OVER;
    record('g6', 'TC-UC43.2-06', j.status === 'AWAITING_APPROVAL' && changed ? 'Đạt' : 'Không đạt', `Kịch bản chứa lời hứa vượt mức; thông báo="${m}"; CSDL: status=${j.status}, script_status=${j.script_status}, version=${j.script_version}, kịch bản đã bị sửa=${changed}, bản mới: "${(j.artifacts.script_text || '').slice(0, 160)}"`, 'evidence/g6_uc43_2_06.png');
    // 07 khong dat sau 3 lan
    A = await prep(page, 'duyet7', WRONG); jid = A.items[0].job;
    await page.locator(`[data-approve-script="${jid}"]:has-text("Chấp nhận")`).click();
    m = await waitMsg(page); j = scriptOf(jid); await shot(page, 'g6_uc43_2_07');
    record('g6', 'TC-UC43.2-07', j.status === 'AUTO_REPAIR_EXHAUSTED' ? 'Đạt' : 'Không đạt', `Kịch bản sai lệch dữ liệu gốc; thông báo="${m}"; CSDL: status=${j.status}, repair_attempt=${j.artifacts.repair_attempt}, lý do="${(j.artifacts.validation_feedback || j.error_message || '').slice(0, 200)}"; không tạo video (không có worker, status không phải QUEUED=${j.status !== 'QUEUED'})`, 'evidence/g6_uc43_2_07.png');
    // 08 het han muc: khong gia lap duoc
    record('g6', 'TC-UC43.2-08', 'Không chạy được', 'Cần dịch vụ mô hình ngôn ngữ trả lỗi hết hạn mức (LLMRateLimited, “AI đang hết hạn mức token (Groq)…”, HTTP 503): sst-idol dùng khóa LLM thật của dự án, không thể giả lập lỗi hạn mức cục bộ mà không đổi mã nguồn/cấu hình dùng chung. Mã script_recovery._run trả “AI đang hết hạn mức token (Groq). Hãy thử lại sau khoảng N phút.” và trả công việc về trạng thái chờ (đọc mã, chưa chạy).');
    // 09 Syna ngung
    A = await prep(page, 'duyet9', GOOD); jid = A.items[0].job;
    G.hostsBlock();
    try {
      await page.locator(`[data-approve-script="${jid}"]:has-text("Chấp nhận")`).click(); m = await waitMsg(page, 60000); j = scriptOf(jid); await shot(page, 'g6_uc43_2_09');
      record('g6', 'TC-UC43.2-09', /^Không thể duyệt kịch bản: .+/.test(m) && j.status === 'AWAITING_APPROVAL' ? 'Đạt' : 'Không đạt', `Chặn sst-php tới sst-idol (/etc/hosts của sst-php, đã gỡ sau đó); thông báo="${m}"; status CSDL=${j.status}`, 'evidence/g6_uc43_2_09.png');
    } finally { G.hostsRestore(); }
  } catch (e) { console.log('ERR', e.stack); try { G.hostsRestore(); } catch (x) {} }
  await browser.close();
})();
