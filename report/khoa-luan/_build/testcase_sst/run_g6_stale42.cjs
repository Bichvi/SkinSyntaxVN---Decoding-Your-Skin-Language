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
    mongo(`(function(){db.ai_idol_videos.deleteMany({g6:true});db.${PV}.deleteMany({g6:true});db.${RC}.deleteMany({g6:true});return 1})()`);
    const saveFill = { name: 'G6 stale', type: 'percentage', value: 10, start: '2026-12-02T00:00', end: '2026-12-30T00:00', quota: 10 };
    // 42.1-07a nhap, doi sang nhap (is_published=false) roi bam luu; 07b dang ket xuat
    const S1 = mkVideo('s1', { pub: {} }); const S2 = mkVideo('s2', { pub: {} });
    await openReward(page, S1.vid);
    mongo(`db.${PV}.updateOne({video_id:'${S1.vid}'},{$set:{is_published:false}}).modifiedCount`);
    await setReward(page, saveFill); await page.locator('#apvRewardSubmit').click(); await page.waitForTimeout(2000); const a1 = await ralert(page);
    await openReward(page, S2.vid);
    mongo(`db.${PV}.updateOne({video_id:'${S2.vid}'},{$set:{render_status:'RENDERING'}}).modifiedCount`);
    await setReward(page, saveFill); await page.locator('#apvRewardSubmit').click(); await page.waitForTimeout(2000); const a2 = await ralert(page); await shot(page, 'g6_stale_42_1_07');
    const n = campByVideo(S1.vid).length + campByVideo(S2.vid).length;
    const e1 = 'Video chưa được xuất bản lên sản phẩm.', e2 = 'Chỉ video có trạng thái kết xuất READY mới được tạo voucher xem video.';
    record('g6', 'TC-UC42.1-07', a1.includes(e1) && a2.includes(e2) && n === 0 ? 'Đạt' : 'Không đạt', `Dữ liệu: mở biểu mẫu voucher của video đã xuất bản, đổi CSDL sang nháp (is_published=false) rồi bấm Lưu: "${a1}"; video khác đổi sang RENDERING: "${a2}"; số chiến dịch được lưu=${n}`, 'evidence/g6_stale_42_1_07.png');
    // 42.2-04: chien dich co san, mo hop thoai, video chuyen nhap, bam Kich hoat
    const S3 = mkVideo('s3', { pub: {}, camps: [{ is_active: false }] });
    await openReward(page, S3.vid);
    mongo(`db.${PV}.updateOne({video_id:'${S3.vid}'},{$set:{is_published:false}}).modifiedCount`);
    await page.locator('#apvRewardToggle').click(); await page.waitForTimeout(2000); const a3 = await ralert(page); await shot(page, 'g6_stale_42_2_04');
    const e3 = 'Không thể kích hoạt: Video liên kết chưa xuất bản hoặc chưa ở trạng thái READY.';
    record('g6', 'TC-UC42.2-04', a3.includes(e3) && camp(S3.cids[0]).is_active === false ? 'Đạt' : 'Không đạt', `Dữ liệu: mở cấu hình của video có chiến dịch tắt, đổi CSDL sang nháp rồi bấm Kích hoạt chiến dịch: thông báo "${a3}"; is_active=${camp(S3.cids[0]).is_active}`, 'evidence/g6_stale_42_2_04.png');
    // 42.2-03: video chua co chien dich, nut bat/tat duoc hien (ep hien bang DOM) roi bam
    const S4 = mkVideo('s4', { pub: {} });
    await openReward(page, S4.vid);
    await page.evaluate(() => { document.getElementById('apvRewardToggle').hidden = false; });
    await page.locator('#apvRewardToggle').click(); await page.waitForTimeout(1000); const a4 = await ralert(page); await shot(page, 'g6_stale_42_2_03');
    record('g6', 'TC-UC42.2-03', /Thiếu mã chiến dịch/.test(a4) && campByVideo(S4.vid).length === 0 ? 'Đạt' : 'Không đạt', `Dữ liệu: video đã xuất bản chưa có chiến dịch, mở cấu hình, hiện nút bật/tắt bằng DOM rồi bấm: thông báo "${a4}"; số chiến dịch=${campByVideo(S4.vid).length}`, 'evidence/g6_stale_42_2_03.png');
  } finally { mongo(`(function(){db.ai_idol_videos.deleteMany({g6:true});db.${PV}.deleteMany({g6:true});db.${RC}.deleteMany({g6:true});return 1})()`); await browser.close(); }
})().catch(e => { console.error(e); process.exit(1); });
