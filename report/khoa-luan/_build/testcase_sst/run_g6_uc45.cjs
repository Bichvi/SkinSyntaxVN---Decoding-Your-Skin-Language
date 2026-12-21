// UC45 - Xem va xuat bao cao phan hoi (trang Khao sat & danh gia)
const G = require('./g6lib.cjs');
const { mongo, record, shot, go } = G;
const fs = require('fs');
const Q = [['SYNA_EASE', 'ease_of_use'], ['SYNA_USEFUL', 'usefulness'], ['SYNA_RELEVANCE', 'relevance'], ['SYNA_SPEED', 'response_time'], ['SYNA_SATISFACTION', 'overall_satisfaction']];
function seedDoc(tag, date, ratings, comment) {
  const ans = Q.map(([id, c], i) => ({ question_id: id, criterion: c, criterion_label: c, question_text: id, rating: ratings[i] }));
  mongo(`db.feature_feedback.insertOne({_id:'g6fb_${tag}',g6:true,schema_version:2,template_id:'syna-chat-v2',template_version:2,question_version:2,participant:'g6p_${tag}',role:'khach_hang',feature:'syna_chat',answers:${JSON.stringify(ans)},rating:${ratings[0]},comment:${JSON.stringify(comment)},submitted_at:new Date('${date}')})`);
}
const url = (q) => `/index.php?r=admin_feature_feedback${q}`;
(async () => {
  const { browser, ctx, page } = await G.adminPage({ acceptDownloads: true });
  try {
    mongo(`db.feature_feedback.deleteMany({g6:true})`);
    seedDoc('a1', '2026-11-05T03:00:00Z', [5, 4, 4, 3, 5], '');
    seedDoc('a2', '2026-11-08T03:00:00Z', [4, 4, 5, 4, 4], '');
    seedDoc('b1', '2026-11-20T03:00:00Z', [3, 4, 2, 4, 3], 'G6 Syna tra loi cham nhung huu ich');
    // 01
    await go(page, 'admin_feature_feedback');
    await page.locator('[name=from]').fill('2026-11-01'); await page.locator('[name=to]').fill('2026-11-30');
    await page.locator('[name=feature]').selectOption('syna_chat'); await page.locator('[name=role]').selectOption('khach_hang'); await page.locator('[name=version]').selectOption('2');
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.getByRole('button', { name: 'Áp dụng' }).click()]);
    const body = await G.txt(page); await shot(page, 'g6_uc45_01');
    const [dl] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'CSV tổng hợp' }).click()]);
    const p = G.BASE && (__dirname + '/evidence/g6_uc45_summary.csv'); fs.mkdirSync(__dirname + '/evidence', { recursive: true }); await dl.saveAs(p);
    const csv = fs.readFileSync(p, 'utf8'); const lines = csv.split(/\r?\n/).filter(Boolean);
    const [dl2] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'CSV phản hồi' }).click()]); const p2 = __dirname + '/evidence/g6_uc45_responses.csv'; await dl2.saveAs(p2);
    const lines2 = fs.readFileSync(p2, 'utf8').split(/\r?\n/).filter(Boolean);
    const sample = (body.match(/Likert[^]{0,200}/) || [''])[0];
    const ok1 = /SYNA_|Tính dễ|Mức độ|Hài lòng|ease|Dễ/i.test(body) && lines.length >= 6 && /g6|syna_chat/i.test(csv) && dl.suggestedFilename().endsWith('.csv');
    record('g6', 'TC-UC45-01', ok1 ? 'Đạt' : 'Không đạt', `Bộ lọc 01/11 đến 30/11, chức năng syna_chat (Chatbot), vai trò Khách hàng, phiên bản 2, nhấn Áp dụng; trang: "${body.replace(/.*Áp dụng/, '').slice(0, 420)}"; tệp CSV tổng hợp "${dl.suggestedFilename()}" ${lines.length} dòng (tiêu đề + ${lines.length - 1} tiêu chí); CSV phản hồi "${dl2.suggestedFilename()}" ${lines2.length} dòng`, 'evidence/g6_uc45_01.png');
    // 02
    await go(page, 'admin_feature_feedback', '&version=99&from=2026-11-01&to=2026-11-30&feature=syna_chat');
    const b2 = await G.txt(page); const sel = await page.locator('[name=version]').inputValue();
    record('g6', 'TC-UC45-02', sel === 'all' && /phản hồi/i.test(b2) && !/Chưa có phản hồi trong phạm vi/.test(b2) ? 'Đạt' : 'Không đạt', `version=99 trên URL: ô Phiên bản trở về "${sel}" (mặc định Tất cả); trang vẫn tổng hợp: "${b2.replace(/.*Áp dụng/, '').slice(0, 250)}"`);
    // 03
    await go(page, 'admin_feature_feedback', '&from=2026-01-01&to=2026-01-05');
    const b3 = await G.txt(page); await shot(page, 'g6_uc45_03');
    record('g6', 'TC-UC45-03', /Chưa có phản hồi trong phạm vi đang lọc/.test(b3) ? 'Đạt' : 'Không đạt', `Khoảng 01/01-05/01 không có phản hồi: "${b3.replace(/.*Áp dụng/, '').slice(0, 300)}"`, 'evidence/g6_uc45_03.png');
    // 04
    await go(page, 'admin_feature_feedback', '&from=2026-11-01&to=2026-11-15&feature=syna_chat&role=khach_hang');
    const b4 = await G.txt(page); await shot(page, 'g6_uc45_04');
    record('g6', 'TC-UC45-04', /Chưa có góp ý tự do trong phạm vi này\./.test(b4) && !/Chưa có phản hồi trong phạm vi/.test(b4) ? 'Đạt' : 'Không đạt', `Khoảng 01-15/11 chỉ có điểm Likert, không có góp ý: "${(b4.match(/Chưa có góp ý tự do[^.]*\./) || ['(không thấy)'])[0]}"; thống kê điểm vẫn hiển thị: "${b4.replace(/.*Áp dụng/, '').slice(0, 250)}"`, 'evidence/g6_uc45_04.png');
    // 05: thay bo suu tap bang view loi khi doc
    const swap = () => mongo(`(function(){db.feature_feedback.renameCollection('feature_feedback_g6bak');db.createView('feature_feedback','feature_feedback_g6bak',[{$project:{x:{$toInt:'abc'}}}]);return 1})()`);
    const unswap = () => mongo(`(function(){db.feature_feedback.drop();db.feature_feedback_g6bak.renameCollection('feature_feedback');return db.feature_feedback.countDocuments()})()`);
    swap();
    try {
      const resp = await page.evaluate(async () => { const r = await fetch('/index.php?r=admin_feature_feedback', { credentials: 'same-origin' }); return r.status + ' ' + (await r.text()).slice(0, 200); });
      await go(page, 'admin_feature_feedback'); const b5 = await G.txt(page); await shot(page, 'g6_uc45_05');
      record('g6', 'TC-UC45-05', /Chưa tải được số liệu\./.test(resp) ? 'Đạt' : 'Không đạt', `Giả lập đọc CSDL phản hồi lỗi (tạm thay collection bằng view lỗi, đã khôi phục): máy chủ trả ${resp}; trang hiển thị "${b5.slice(0, 120)}" (thông báo là JSON thô, không nằm trong giao diện quản trị)`, 'evidence/g6_uc45_05.png');
    } finally { console.log('restored count', unswap()); }
    record('g6', 'TC-UC45-06', 'Không chạy được', 'Cần lỗi ghi tệp khi xuất CSV: exportSurveyCsv ghi thẳng ra php://output (TaiKhoanController.php ~dòng 1010) nên không thể làm hỏng việc ghi từ phía thử nghiệm mà không sửa mã nguồn; không có cách can thiệp cục bộ an toàn. Xuất CSV bình thường đã chạy ở TC-UC45-01.');
  } catch (e) { console.log('ERR', e.stack.slice(0, 600)); try { mongo(`(function(){ if(db.getCollectionNames().includes('feature_feedback_g6bak')){db.feature_feedback.drop();db.feature_feedback_g6bak.renameCollection('feature_feedback')} return 1})()`); } catch (x) {} }
  await browser.close();
})();
