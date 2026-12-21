const G = require('./g3lib.cjs');
const only = process.argv[2] ? process.argv[2].split(',') : null;
const want = (c) => !only || only.includes(c);
const safe = async (c, fn) => { if (!want(c)) return; try { await fn(); } catch (e) { G.record(c, 'Không chạy được', 'Lỗi script: ' + e.message.slice(0, 300)); } };
(async () => {
  G.flush();
  const u = G.mkUser('c16');
  const { browser, page } = await G.sess(u.email);
  const cnt = () => G.mongo(`db.feature_feedback.countDocuments({})`);
  const openSurvey = async () => {
    await G.go(page, 'hoso'); await G.dismissPopups(page); await page.waitForTimeout(1500);
    const info = await page.evaluate(() => { const inv = document.querySelector('[data-survey-invitation]'); if (!inv) return null; inv.hidden = false; inv.querySelector('[data-survey-open]').click(); return { q: inv.querySelectorAll('[data-survey-question]').length, open: inv.querySelector('dialog').open }; });
    await page.waitForTimeout(500); return info;
  };
  const answer = (skip = -1, val = 4) => page.evaluate(([skip, val]) => { const qs = [...document.querySelectorAll('dialog[open] [data-survey-question]')]; qs.forEach((q, i) => { if (i !== skip) q.querySelector(`input[value="${val}"]`).click(); }); }, [skip, val]);
  const errTxt = () => page.evaluate(() => { const e = document.querySelector('dialog[open] [data-survey-error]'); return e && !e.hidden ? e.innerText.trim() : ''; });
  const submit = async () => { await page.evaluate(() => document.querySelector('dialog[open] [data-survey-submit]').click()); await page.waitForTimeout(2000); };

  await safe('TC-UC23-01', async () => {
    const info = await openSurvey(); const before = cnt();
    await answer(-1, 4); await page.fill('dialog[open] textarea[name=comment]', 'Trợ lý trả lời nhanh và dễ hiểu');
    const fd = await page.evaluate(() => ({ id: document.querySelector('dialog[open] input[name=interaction_id]').value, csrf: document.querySelector('dialog[open] input[name=csrf]').value }));
    await submit();
    const ok = await page.evaluate(() => { const s = document.querySelector('dialog[open] [data-survey-success]'); return { success: s && !s.hidden ? s.innerText.replace(/\s+/g, ' ') : '', open: !!document.querySelector('dialog[open]') }; });
    await G.shot(page, 'uc23_01');
    const row = G.mongo(`db.feature_feedback.findOne({interaction_id:${JSON.stringify(fd.id)}})`);
    G.record('TC-UC23-01', /Cảm ơn bạn đã phản hồi/.test(ok.success) && row && row.answers.every((a) => a.rating === 4) ? 'Đạt' : 'Không đạt', `Khảo sát ${info && info.q} câu, chọn mức 4 + góp ý: hiển thị="${ok.success}"; hộp thoại còn mở để đóng=${ok.open}; DB feature_feedback: ${row ? 'feature=' + row.feature + ', answers=' + JSON.stringify(row.answers.map((a) => a.question_id + ':' + a.rating)) + ', comment="' + row.comment + '"' : 'không có'}; số phản hồi ${before}->${cnt()}`, 'evidence/uc23_01.png');
    // 07: gửi lại cùng lượt
    const before2 = cnt();
    const again = await page.evaluate(async (fd) => { const f = new FormData(document.querySelector('dialog[open] form')); f.set('comment', 'Gửi lại'); const r = await fetch('/index.php?r=feature_feedback', { method: 'POST', body: f, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }); return { status: r.status, body: await r.json() }; }, fd);
    const n = G.mongo(`db.feature_feedback.countDocuments({interaction_id:${JSON.stringify(fd.id)}})`);
    G.record('TC-UC23-07', again.body.ok && again.body.duplicate && n === 1 && cnt() === before2 ? 'Đạt' : 'Không đạt', `Gửi lại cùng lượt: HTTP ${again.status} ${JSON.stringify(again.body)}; số bản ghi của lượt=${n}; tổng ${before2}->${cnt()}; giao diện sẽ hiện lại "Cảm ơn bạn đã phản hồi" (survey-feedback.js:104-107 xử lý ok=true)`);
  });
  await safe('TC-UC23-02', async () => {
    await openSurvey(); const before = cnt();
    await page.click('dialog[open] [data-survey-skip]'); await page.waitForTimeout(500);
    const open = await page.evaluate(() => !!document.querySelector('dialog[open]'));
    G.record('TC-UC23-02', !open && cnt() === before ? 'Đạt' : 'Không đạt', `Nhấn Bỏ qua: hộp thoại còn mở=${open}; số phản hồi ${before}->${cnt()}`);
  });
  await safe('TC-UC23-03', async () => {
    await openSurvey(); const before = cnt();
    await answer(2, 4); await submit(); const e = await errTxt(); await G.shot(page, 'uc23_03');
    G.record('TC-UC23-03', /Vui lòng trả lời tất cả câu hỏi trước khi gửi\./.test(e) && cnt() === before ? 'Đạt' : 'Không đạt', `Bỏ trống câu 3: "${e}"; số phản hồi ${before}->${cnt()}`, 'evidence/uc23_03.png');
  });
  await safe('TC-UC23-04', async () => {
    await openSurvey(); const before = cnt();
    await answer(-1, 4);
    await page.evaluate(() => { const t = document.querySelector('dialog[open] textarea[name=comment]'); t.removeAttribute('maxlength'); t.value = 'a'.repeat(1001); });
    await submit(); const e = await errTxt(); await G.shot(page, 'uc23_04');
    G.record('TC-UC23-04', /Góp ý không được dài quá 1\.000 ký tự\./.test(e) && cnt() === before ? 'Đạt' : 'Không đạt', `Góp ý 1.001 ký tự (gỡ maxlength): "${e}"; số phản hồi ${before}->${cnt()}`, 'evidence/uc23_04.png');
  });
  await safe('TC-UC23-05', async () => {
    await openSurvey(); const before = cnt();
    await answer(-1, 4);
    await page.evaluate(() => { document.querySelector('dialog[open] input[name=interaction_id]').value = 'a'.repeat(32); });
    await submit(); const e = await errTxt(); await G.shot(page, 'uc23_05');
    G.record('TC-UC23-05', /Lượt khảo sát đã hết hạn\. Hãy tải lại trang để tiếp tục\./.test(e) && cnt() === before ? 'Đạt' : 'Không đạt', `Mã lượt khảo sát không hợp lệ/hết hạn: "${e}"; số phản hồi ${before}->${cnt()}`, 'evidence/uc23_05.png');
  });
  await safe('TC-UC23-06', async () => {
    await openSurvey(); const before = cnt();
    await answer(-1, 4);
    await page.evaluate(() => { const r = document.querySelector('dialog[open] [data-survey-question] input[type=radio]'); r.value = '7'; r.checked = true; });
    await submit(); const e = await errTxt(); await G.shot(page, 'uc23_06');
    G.record('TC-UC23-06', /Vui lòng chọn một mức từ 1 đến 5 cho mỗi câu hỏi\./.test(e) && cnt() === before ? 'Đạt' : 'Không đạt', `Mức trả lời 7: "${e}"; số phản hồi ${before}->${cnt()}`, 'evidence/uc23_06.png');
  });
  await safe('TC-UC23-08', async () => {
    await openSurvey(); const before = cnt();
    await answer(-1, 4); await page.fill('dialog[open] textarea[name=comment]', 'G3FAIL');
    G.mongo(`db.runCommand({collMod:'feature_feedback',validator:{comment:{$ne:'G3FAIL'}},validationAction:'error',validationLevel:'strict'})`);
    try { await submit(); } finally { G.mongo(`db.runCommand({collMod:'feature_feedback',validator:{},validationLevel:'off'})`); }
    const e = await errTxt(); const kept = await page.evaluate(() => document.querySelector('dialog[open] textarea[name=comment]').value); await G.shot(page, 'uc23_08');
    G.record('TC-UC23-08', /Chưa lưu được đánh giá\. Dữ liệu của bạn vẫn còn trên biểu mẫu để thử lại\./.test(e) && kept === 'G3FAIL' && cnt() === before ? 'Đạt' : 'Không đạt', `Validator tạm chặn ghi (đã gỡ): "${e}"; góp ý vẫn còn trên biểu mẫu="${kept}"; số phản hồi ${before}->${cnt()}`, 'evidence/uc23_08.png');
  });
  await browser.close();
})();
