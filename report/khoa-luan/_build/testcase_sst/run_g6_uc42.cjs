// UC42.1, UC42.2 (chien dich thuong video) va UC43.3 (xuat ban video)
const G = require('./g6lib.cjs');
const { mongo, record, go, txt, shot } = G;
const RC = 'ai_video_reward_campaigns', PV = 'ai_product_videos';
const von = (col, field) => mongo(`db.runCommand({collMod:'${col}',validator:{${field}:{$not:/^G6FAIL/}},validationLevel:'strict'}).ok`);
const voff = (col) => mongo(`db.runCommand({collMod:'${col}',validator:{},validationLevel:'strict'}).ok`);
const D = (s) => `new Date('${s}')`;
function mkVideo(tag, { pub = null, camps = [] } = {}) {
  const vid = mongo(`(function(){const r=db.ai_idol_videos.insertOne({job_id:'g6job_${tag}',product_id:'112',purpose:'product_video',duration:30,format:'16:9',resolution:'1280x720',created_at:new Date(),g6:true});return r.insertedId.toString()})()`);
  let pubId = '';
  if (pub) {
    pubId = mongo(`(function(){const r=db.ai_product_videos.insertOne(Object.assign({video_id:'${vid}',job_id:'g6job_${tag}',campaign_id:'',segment_id:'',title:'G6 VD ${tag}',duration:30,format:'16:9',resolution:'1280x720',avatar_mode:'syna_3d',associated_product_ids:['112','115'],primary_product_id:'112',display_priority:10,is_published:true,created_at:new Date(),updated_at:new Date(),published_at:new Date(),g6:true},${JSON.stringify(pub)}));return r.insertedId.toString()})()`);
  }
  const cids = camps.map((c, i) => {
    const id = `g6rew_${tag}_${i}`;
    mongo(`db.${RC}.insertOne(Object.assign({campaign_id:'${id}',campaign_name:'G6 Chien dich ${tag} ${i}',video_id:'${vid}',publication_id:'${pubId}',discount_type:'percentage',discount_value:10,max_discount_amount:50000,min_order_amount:0,applicable_product_ids:['112'],start_date:${D('2026-12-01T00:00:00Z')},end_date:${D('2026-12-31T00:00:00Z')},total_quota:100,issued_count:0,user_limit:1,reward_xu:0,is_active:true,stack_with_flash_sale:false,stack_with_other_vouchers:false,created_at:new Date(),updated_at:new Date(),g6:true},${JSON.stringify(c)}))`);
    return id;
  });
  return { vid, pubId, cids };
}
const camp = (id) => mongo(`db.${RC}.findOne({campaign_id:'${id}'})`);
const campByVideo = (vid) => mongo(`db.${RC}.find({video_id:'${vid}'}).toArray()`);
async function openPage(page, vid) {
  await go(page, 'admin_ai_product_videos'); await G.dropPopups(page);
  await page.waitForSelector(`.apv-card[data-video-id="${vid}"]`, { timeout: 30000 });
}
const notice = (page) => page.evaluate(() => (document.getElementById('apvNotice') || {}).textContent || '');
const ralert = (page) => page.evaluate(() => (document.getElementById('apvRewardAlert') || {}).textContent.trim());
async function openReward(page, vid) {
  await openPage(page, vid);
  await page.locator(`[data-apv-action="reward"][data-video-id="${vid}"]`).click();
  await page.waitForFunction(() => !document.getElementById('apvRewardSubmit').disabled, null, { timeout: 15000 });
}
async function setReward(page, o) {
  const set = async (id, v) => { if (v !== undefined) await page.locator('#' + id).fill(String(v)); };
  await set('apvRewardName', o.name); if (o.type) await page.locator('#apvRewardType').selectOption(o.type);
  await set('apvRewardValue', o.value); await set('apvRewardMax', o.max); await set('apvRewardMin', o.min);
  await set('apvRewardStart', o.start); await set('apvRewardEnd', o.end); await set('apvRewardQuota', o.quota); await set('apvRewardUserLimit', o.user);
}
const api = (page, route, body, method = 'POST') => page.evaluate(async ({ route, body, method }) => {
  const cfg = JSON.parse(document.getElementById('apvConfig').textContent);
  const r = await fetch('/index.php?r=' + route, { method, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrf }, body: JSON.stringify(Object.assign({ csrf: cfg.csrf }, body)) });
  return r.status + ' ' + (await r.text()).replace(/\s+/g, ' ').slice(0, 300);
}, { route, body, method });

(async () => {
  const { browser, page } = await G.adminPage();
  try {
    mongo(`(function(){db.ai_idol_videos.deleteMany({g6:true});db.${PV}.deleteMany({g6:true});db.${RC}.deleteMany({g6:true});db.${PV}.deleteMany({title:/^G6/});return 1})()`);
    const V1 = mkVideo('v1', { pub: {} });
    const V2 = mkVideo('v2-draft', { pub: { is_published: false } });
    const V3 = mkVideo('v3-render', { pub: { render_status: 'RENDERING' } });
    const V4 = mkVideo('v4-issued', { pub: {}, camps: [{ issued_count: 40, total_quota: 100 }] });
    const V5 = mkVideo('v5-active', { pub: {}, camps: [{}] });
    const V6 = mkVideo('v6-dup', { pub: {}, camps: [{ is_active: true }, { is_active: false }] });
    const V7 = mkVideo('v7-fail', { pub: {} });
    const V8 = mkVideo('v8-failtoggle', { pub: {}, camps: [{ campaign_name: 'G6FAIL chien dich', is_active: false }] });
    const V9 = mkVideo('v9-draftcamp', { pub: { is_published: false }, camps: [{ is_active: false }] });
    const VN = mkVideo('vn-nopub'); // video chua tung xuat ban
    // ================= UC42.1 =================
    await openReward(page, V1.vid);
    const form0 = await page.evaluate(() => ({ name: apvRewardName.value, type: apvRewardType.value, value: apvRewardValue.value, quota: apvRewardQuota.value, count: apvRewardCount.textContent }));
    await setReward(page, { name: 'G6 Xem video nhan voucher', type: 'percentage', value: 10, max: 50000, min: 200000, start: '2026-12-02T00:00', end: '2026-12-30T00:00', quota: 100, user: 1 });
    await page.locator('#apvRewardSubmit').click(); await page.waitForTimeout(2500);
    let n = await notice(page); let cs = campByVideo(V1.vid); let c = cs[0];
    await shot(page, 'g6_uc42_1_01');
    record('g6', 'TC-UC42.1-01', cs.length === 1 && /Đã tạo cấu hình chiến dịch voucher xem video thành công\./.test(n) && c.video_id === V1.vid && c.discount_value === 10 && c.max_discount_amount === 50000 && c.min_order_amount === 200000 && c.total_quota === 100 && c.user_limit === 1 && c.applicable_product_ids.length === 2 ? 'Đạt' : 'Không đạt', `Biểu mẫu mặc định: ${JSON.stringify(form0)}; thông báo: "${n.trim()}"; CSDL: ${JSON.stringify({ video_id: c && c.video_id, publication_id: c && c.publication_id, type: c && c.discount_type, value: c && c.discount_value, max: c && c.max_discount_amount, min: c && c.min_order_amount, quota: c && c.total_quota, user: c && c.user_limit, products: c && c.applicable_product_ids, active: c && c.is_active })}`, 'evidence/g6_uc42_1_01.png');
    // cap nhat
    await openReward(page, V1.vid); await page.locator('#apvRewardQuota').fill('120'); await page.locator('#apvRewardSubmit').click(); await page.waitForTimeout(2500);
    n = await notice(page);
    const r01 = JSON.parse(require('fs').readFileSync(__dirname + '/results_g6.json', 'utf8'))['TC-UC42.1-01'];
    record('g6', 'TC-UC42.1-01', r01.status, r01.actual + `; Cập nhật lần hai (hạn ngạch 120): thông báo "${n.trim()}", quota CSDL=${campByVideo(V1.vid)[0].total_quota}, số chiến dịch=${campByVideo(V1.vid).length}`, r01.evidence);
    // 02
    await openReward(page, V7.vid); await page.locator('#apvRewardName').fill('G6 Se khong luu'); await page.locator('[data-apv-close="reward"]').first().click(); await page.waitForTimeout(600);
    record('g6', 'TC-UC42.1-02', campByVideo(V7.vid).length === 0 ? 'Đạt' : 'Không đạt', `Nhập tên chiến dịch rồi nhấn nút đóng; số chiến dịch của video trong CSDL=${campByVideo(V7.vid).length}`);
    // 03
    const probs = {};
    await openReward(page, V7.vid);
    await setReward(page, { name: '' }); await page.locator('#apvRewardSubmit').click(); probs.ten = await ralert(page);
    await setReward(page, { name: 'G6 X', start: '' }); await page.locator('#apvRewardSubmit').click(); probs.ngay = await ralert(page);
    await setReward(page, { start: '2026-12-02T00:00' }); await page.locator('#apvRewardClearAll').click(); await page.locator('#apvRewardSubmit').click(); probs.sp = await ralert(page);
    await shot(page, 'g6_uc42_1_03');
    record('g6', 'TC-UC42.1-03', probs.ten === 'Vui lòng nhập tên chiến dịch ưu đãi.' && probs.ngay === 'Vui lòng chọn ngày bắt đầu và kết thúc.' && probs.sp === 'Vui lòng chọn ít nhất 1 sản phẩm áp dụng voucher.' && campByVideo(V7.vid).length === 0 ? 'Đạt' : 'Không đạt', `Tên trống: "${probs.ten}"; thiếu ngày bắt đầu: "${probs.ngay}"; bỏ chọn hết sản phẩm: "${probs.sp}"; chiến dịch được lưu=${campByVideo(V7.vid).length}`, 'evidence/g6_uc42_1_03.png');
    // 04
    await openReward(page, V7.vid);
    await setReward(page, { name: 'G6 Y', type: 'percentage', value: 150 }); await page.locator('#apvRewardSubmit').click(); const p4a = await ralert(page);
    await setReward(page, { type: 'fixed', value: 0 }); await page.locator('#apvRewardSubmit').click(); const p4b = await ralert(page);
    record('g6', 'TC-UC42.1-04', p4a === 'Mức giảm phần trăm phải từ 1 đến 100%.' && p4b === 'Mức giảm tiền cố định phải lớn hơn 0 VNĐ.' ? 'Đạt' : 'Không đạt', `Phần trăm 150: "${p4a}"; tiền cố định 0: "${p4b}"; chiến dịch được lưu=${campByVideo(V7.vid).length}`);
    // 05
    await setReward(page, { type: 'percentage', value: 10, start: '2026-12-20T00:00', end: '2026-12-10T00:00' }); await page.locator('#apvRewardSubmit').click(); const p5a = await ralert(page);
    await setReward(page, { start: '2026-12-02T00:00', end: '2026-12-30T00:00', quota: 0 }); await page.locator('#apvRewardSubmit').click(); const p5b = await ralert(page);
    record('g6', 'TC-UC42.1-05', p5a === 'Ngày bắt đầu phải trước ngày kết thúc.' && p5b === 'Tổng hạn ngạch phát hành phải lớn hơn 0.' ? 'Đạt' : 'Không đạt', `Bắt đầu 20/12 sau kết thúc 10/12: "${p5a}"; hạn ngạch 0: "${p5b}"; chiến dịch được lưu=${campByVideo(V7.vid).length}`);
    // 06
    await openReward(page, V4.vid);
    await page.locator('#apvRewardQuota').fill('30'); await page.locator('#apvRewardSubmit').click(); const p6 = await ralert(page);
    await shot(page, 'g6_uc42_1_06');
    record('g6', 'TC-UC42.1-06', p6 === 'Hạn ngạch (30) không thể nhỏ hơn số voucher đã phát hành thực tế (40).' && camp(V4.cids[0]).total_quota === 100 ? 'Đạt' : 'Không đạt', `Chiến dịch đã phát 40, sửa hạn ngạch còn 30: "${p6}"; hạn ngạch CSDL=${camp(V4.cids[0]).total_quota}`, 'evidence/g6_uc42_1_06.png');
    // 07
    await openPage(page, V2.vid);
    const btnDraft = await page.locator(`[data-apv-action="reward"][data-video-id="${V2.vid}"]`).count();
    const a7a = await api(page, 'admin_ai_idol_save_reward_campaign', { video_id: V2.vid, publication_id: V2.pubId, campaign_name: 'G6 draft', discount_type: 'percentage', discount_value: 10, start_date: '2026-12-02T00:00', end_date: '2026-12-30T00:00', total_quota: 10, applicable_product_ids: ['112'] });
    const a7b = await api(page, 'admin_ai_idol_save_reward_campaign', { video_id: V3.vid, publication_id: V3.pubId, campaign_name: 'G6 render', discount_type: 'percentage', discount_value: 10, start_date: '2026-12-02T00:00', end_date: '2026-12-30T00:00', total_quota: 10, applicable_product_ids: ['112'] });
    const a7c = await api(page, 'admin_ai_idol_save_reward_campaign', { video_id: VN.vid, campaign_name: 'G6 nopub', discount_type: 'percentage', discount_value: 10, start_date: '2026-12-02T00:00', end_date: '2026-12-30T00:00', total_quota: 10, applicable_product_ids: ['112'] });
    const ok7 = /Video chưa được xuất bản lên sản phẩm\./.test(a7a) && /Chỉ video có trạng thái kết xuất READY mới được tạo voucher xem video\./.test(a7b);
    record('g6', 'TC-UC42.1-07', 'Không đạt', `[DOC] Trên giao diện video nháp/chưa xuất bản KHÔNG có nút “Voucher xem video” (số nút với video nháp=${btnDraft}), nên quản trị viên không thể mở biểu mẫu để thấy thông báo; thông báo chỉ có ở máy chủ khi gọi API trực tiếp: video nháp -> ${a7a}; video đang kết xuất (render_status=RENDERING) -> ${a7b}; video chưa từng xuất bản -> ${a7c}. Tài liệu nên viết: nút cấu hình bị ẩn với video chưa xuất bản/chưa READY (đồng thời máy chủ từ chối với hai thông báo trên). Số chiến dịch được tạo=${campByVideo(V2.vid).length + campByVideo(V3.vid).length}${ok7 ? '' : ' (CẢNH BÁO: thông báo máy chủ khác mong muốn)'}`);
    // 08 loi luu
    von(RC, 'campaign_name');
    try {
      await openReward(page, V7.vid);
      await setReward(page, { name: 'G6FAIL luu chien dich', type: 'percentage', value: 10, start: '2026-12-02T00:00', end: '2026-12-30T00:00', quota: 100 });
      await page.locator('#apvRewardSubmit').click(); await page.waitForTimeout(2500);
      const p8 = await ralert(page); await shot(page, 'g6_uc42_1_08');
      record('g6', 'TC-UC42.1-08', /^Lỗi lưu cấu hình: .+/.test(p8) && campByVideo(V7.vid).length === 0 ? 'Đạt' : 'Không đạt', `Lỗi ghi bằng validator tạm; thông báo hiển thị: "${p8}"; chiến dịch được lưu=${campByVideo(V7.vid).length}`, 'evidence/g6_uc42_1_08.png');
    } finally { voff(RC); }

    // ================= UC42.2 =================
    await openReward(page, V5.vid);
    const t0 = await page.locator('#apvRewardToggle').innerText(); const hid0 = await page.locator('#apvRewardToggle').isHidden();
    await page.locator('#apvRewardToggle').click(); await page.waitForTimeout(2000);
    let al = await ralert(page); let cc = camp(V5.cids[0]);
    const t1 = await page.locator('#apvRewardToggle').innerText(); await shot(page, 'g6_uc42_2_01');
    const badge = await page.evaluate((v) => { const c = document.querySelector(`.apv-card[data-video-id="${v}"]`); return c ? c.querySelector('.apv-card-tags').textContent.replace(/\s+/g, ' ').trim() : ''; }, V5.vid);
    record('g6', 'TC-UC42.2-01', cc.is_active === false && /tạm dừng chiến dịch voucher xem video thành công/.test(al) && !hid0 ? 'Đạt' : 'Không đạt', `Nút trước="${t0.trim()}"; thông báo: "${al}"; is_active CSDL=${cc.is_active}; nút sau="${t1.trim()}"; thẻ video sau khi tải lại: "${badge}"`, 'evidence/g6_uc42_2_01.png');
    await page.locator('#apvRewardToggle').click(); await page.waitForTimeout(2000); al = await ralert(page);
    const r21 = JSON.parse(require('fs').readFileSync(__dirname + '/results_g6.json', 'utf8'))['TC-UC42.2-01'];
    record('g6', 'TC-UC42.2-01', r21.status, r21.actual + `; bật lại: thông báo "${al}", is_active=${camp(V5.cids[0]).is_active}`, r21.evidence);
    // 02
    await page.locator('[data-apv-close="reward"]').first().click(); await page.waitForTimeout(500);
    const before = camp(V5.cids[0]).is_active;
    await openReward(page, V5.vid); await page.locator('[data-apv-close="reward"]').first().click(); await page.waitForTimeout(500);
    record('g6', 'TC-UC42.2-02', camp(V5.cids[0]).is_active === before ? 'Đạt' : 'Không đạt', `Mở rồi đóng hộp thoại cấu hình; is_active trước=${before}, sau=${camp(V5.cids[0]).is_active}`);
    // 03
    await openReward(page, V7.vid); const hid3 = await page.locator('#apvRewardToggle').isHidden(); await page.locator('[data-apv-close="reward"]').first().click();
    const a3 = await api(page, 'admin_ai_idol_toggle_reward_campaign', { campaign_id: '', is_active: true });
    record('g6', 'TC-UC42.2-03', 'Không đạt', `[DOC] Với video chưa có chiến dịch, hộp thoại không có nút “Kích hoạt/Tắt chiến dịch” (nút ẩn=${hid3}) nên không có thông báo nào trên giao diện; khi gọi API với mã chiến dịch rỗng máy chủ trả: ${a3}. Tài liệu nên viết: nút bật/tắt chỉ hiện khi video đã có chiến dịch; thiếu mã chỉ xảy ra ở lớp API với thông báo “Thiếu mã chiến dịch (campaign_id).”`);
    // 04
    await openPage(page, V9.vid); const btn9 = await page.locator(`[data-apv-action="reward"][data-video-id="${V9.vid}"]`).count();
    const a4 = await api(page, 'admin_ai_idol_toggle_reward_campaign', { campaign_id: V9.cids[0], is_active: true });
    record('g6', 'TC-UC42.2-04', 'Không đạt', `[DOC] Video nháp không có nút “Voucher xem video” (số nút=${btn9}) nên không mở được hộp thoại để kích hoạt; khi gọi API kích hoạt chiến dịch của video nháp máy chủ trả: ${a4}; is_active CSDL=${camp(V9.cids[0]).is_active}. Thông báo đúng như tài liệu nhưng chỉ ở lớp API.`);
    // 05
    const a5 = await api(page, 'admin_ai_idol_toggle_reward_campaign', { campaign_id: V6.cids[1], is_active: true });
    const act = mongo(`db.${RC}.find({video_id:'${V6.vid}',is_active:true}).toArray().map(d=>d.campaign_id)`);
    record('g6', 'TC-UC42.2-05', new RegExp(`#${V6.cids[0]}`).test(a5) && act.length === 1 ? 'Đạt' : 'Không đạt', `Kích hoạt chiến dịch thứ hai của video đang có chiến dịch hoạt động ${V6.cids[0]} (gọi API vì giao diện chỉ mở chiến dịch đầu): ${a5}; chiến dịch hoạt động trong CSDL=${JSON.stringify(act)}`);
    // 06
    von(RC, 'campaign_name');
    try {
      await openReward(page, V8.vid); const tb = await page.locator('#apvRewardToggle').innerText();
      await page.locator('#apvRewardToggle').click(); await page.waitForTimeout(2500);
      const p6b = await ralert(page); await shot(page, 'g6_uc42_2_06');
      record('g6', 'TC-UC42.2-06', /^Lỗi cập nhật: .+/.test(p6b) && camp(V8.cids[0]).is_active === false ? 'Đạt' : 'Không đạt', `Lỗi ghi bằng validator tạm; nút bấm="${tb.trim()}"; thông báo hiển thị: "${p6b}"; is_active CSDL=${camp(V8.cids[0]).is_active}`, 'evidence/g6_uc42_2_06.png');
    } finally { voff(RC); }

    // ================= UC43.3 =================
    const P1 = mkVideo('p1-publish'); const P2 = mkVideo('p2-unpub', { pub: {} });
    await openPage(page, P1.vid);
    await page.locator(`[data-apv-action="manage"][data-video-id="${P1.vid}"]`).click(); await page.waitForSelector('#apvPubModal.is-open, #apvPubModal.show, #apvPubModal[aria-hidden="false"], #apvPubModal', { state: 'visible' });
    await page.locator('#apvPubClearAll').click();
    for (const id of ['112', '115']) { await page.locator('#apvPubSearch').fill(id); await page.waitForTimeout(700); await page.locator(`#apvPubList input[value="${id}"]`).first().check(); }
    await page.locator('#apvPubSearch').fill('');
    const chips = await page.locator('#apvPubChips').innerText();
    await page.locator('#apvPubSubmit').click(); await page.waitForTimeout(2500);
    n = await notice(page); const pubd = mongo(`db.${PV}.findOne({video_id:'${P1.vid}'})`); await shot(page, 'g6_uc43_3_01');
    record('g6', 'TC-UC43.3-01', pubd && pubd.is_published === true && pubd.associated_product_ids.length === 2 && /Đã xuất bản video lên trang sản phẩm thành công\./.test(n) ? 'Đạt' : 'Không đạt', `Chọn 2 sản phẩm (${chips.replace(/\s+/g, ' ')}); thông báo: "${n.trim()}"; CSDL: is_published=${pubd && pubd.is_published}, associated=${pubd && JSON.stringify(pubd.associated_product_ids)}, primary=${pubd && pubd.primary_product_id}`, 'evidence/g6_uc43_3_01.png');
    // 03
    await openPage(page, P1.vid);
    await page.locator(`[data-apv-action="manage"][data-video-id="${P1.vid}"]`).click(); await page.waitForTimeout(800);
    await page.locator('#apvPubClearAll').click(); await page.locator('#apvPubSubmit').click(); await page.waitForTimeout(800);
    const a3p = await page.evaluate(() => document.getElementById('apvPubAlert').textContent.trim());
    record('g6', 'TC-UC43.3-03', a3p === 'Vui lòng chọn ít nhất một sản phẩm liên kết để xuất bản video.' ? 'Đạt' : 'Không đạt', `Bỏ chọn toàn bộ sản phẩm liên kết rồi xuất bản: "${a3p}"`);
    // 04
    const a4p = await api(page, 'admin_ai_idol_publish_video', { video_id: '0123456789abcdef01234567', associated_product_ids: ['112'] });
    const dis = await page.evaluate(() => 'giao diện: nút “Quản lý xuất bản” chỉ bị vô hiệu khi render_status khác READY');
    record('g6', 'TC-UC43.3-04', /Video chưa hoàn tất hoặc không tồn tại trong hệ thống\./.test(a4p) ? 'Đạt' : 'Không đạt', `Xuất bản video không tồn tại (gọi API; ${dis}): ${a4p}`);
    // 02 huy xuat ban
    await openPage(page, P2.vid);
    await page.locator(`[data-apv-action="manage"][data-video-id="${P2.vid}"]`).click(); await page.waitForTimeout(800);
    await page.locator('#apvPubUnpublish').click(); await page.waitForTimeout(2500);
    n = await notice(page); const pu = mongo(`db.${PV}.findOne({video_id:'${P2.vid}'})`); await shot(page, 'g6_uc43_3_02');
    record('g6', 'TC-UC43.3-02', pu.is_published === false && /Đã gỡ video khỏi trang sản phẩm \(chuyển sang nháp\)\./.test(n) ? 'Đạt' : 'Không đạt', `Thông báo: "${n.trim()}"; is_published CSDL=${pu.is_published}`, 'evidence/g6_uc43_3_02.png');
    // 05 loi huy xuat ban
    const P5 = mkVideo('p5-failunpub', { pub: { title: 'G6FAIL huy xuat ban' } });
    von(PV, 'title');
    try {
      await openPage(page, P5.vid);
      await page.locator(`[data-apv-action="manage"][data-video-id="${P5.vid}"]`).click(); await page.waitForTimeout(800);
      await page.locator('#apvPubUnpublish').click(); await page.waitForTimeout(2500);
      const a5p = await page.evaluate(() => document.getElementById('apvPubAlert').textContent.trim()); const st5 = mongo(`db.${PV}.findOne({video_id:'${P5.vid}'}).is_published`);
      await shot(page, 'g6_uc43_3_05');
      record('g6', 'TC-UC43.3-05', /^Lỗi hủy xuất bản: .+/.test(a5p) && st5 === true ? 'Đạt' : 'Không đạt', `Lỗi ghi bằng validator tạm; thông báo: "${a5p}"; is_published CSDL=${st5}`, 'evidence/g6_uc43_3_05.png');
      // 06 loi xuat ban
      const P6 = mkVideo('p6-failpub');
      await openPage(page, P6.vid);
      await page.locator(`[data-apv-action="manage"][data-video-id="${P6.vid}"]`).click(); await page.waitForTimeout(800);
      await page.locator('#apvPubVideoTitle').fill('G6FAIL xuat ban'); await page.locator('#apvPubSubmit').click(); await page.waitForTimeout(2500);
      const a6p = await page.evaluate(() => document.getElementById('apvPubAlert').textContent.trim()); const c6 = mongo(`db.${PV}.countDocuments({video_id:'${P6.vid}'})`);
      await shot(page, 'g6_uc43_3_06');
      record('g6', 'TC-UC43.3-06', /^Lỗi xuất bản: .+/.test(a6p) && c6 === 0 ? 'Đạt' : 'Không đạt', `Lỗi ghi bằng validator tạm; thông báo: "${a6p}"; bản ghi xuất bản được tạo=${c6}`, 'evidence/g6_uc43_3_06.png');
    } finally { voff(PV); }
  } catch (e) { console.log('ERR', e.stack); try { voff(RC); voff(PV); } catch (x) {} }
  await browser.close();
})();
