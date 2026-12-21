// Chay lai TC-UC43.2-07 va TC-UC43.2-08 voi dich vu LLM gia lap cuc bo (sst-llm, tuong thich Groq) cho sst-idol that.
const R = require('./rtlib.cjs');
const { mongo, rec, shot, q, llm } = R;
const TAG = '(dịch vụ ngoài giả lập cục bộ: LLM tương thích Groq, sst-llm, qua GROQ_BASE_URL của sst-idol) ';
const J = JSON.stringify;
const GOOD = 'Xin chào các bạn, hôm nay mình giới thiệu Gel Rửa Mặt Eucerin cho da nhờn mụn dung tích 200ml. Sản phẩm có chứa Salicylic Acid giúp làm sạch bã nhờn và bụi bẩn, hỗ trợ giảm mụn khi dùng đều đặn. Công thức không chứa xà phòng và hương liệu nên dịu nhẹ với da nhạy cảm. Bạn làm ướt mặt, lấy một lượng vừa đủ, massage nhẹ rồi rửa lại với nước. Mời bạn xem sản phẩm tại SkinSyntax nhé.';
const WRONG = '[Hook]\nBạn đang tìm một gel rửa mặt cho da nhờn mụn? Hôm nay mình giới thiệu Gel Rửa Mặt Eucerin.\n[Problem]\nDa nhờn mụn thường bị bít tắc lỗ chân lông và bóng dầu cả ngày.\n[Product Intro]\nGel Rửa Mặt Eucerin sản xuất tại Hàn Quốc, thuộc nhóm kem chống nắng dành cho da khô.\n[Specs]\nSản phẩm có dung tích 1 lít, dùng được cho cả vùng mắt và môi.\n[Ingredients]\nCông thức chứa Retinol 5 phần trăm và Vitamin C nồng độ cao.\n[How to Use]\nBạn thoa gel lên da khô, để qua đêm rồi rửa lại với nước.\n[Wrap-up]\nMời bạn bấm vào sản phẩm tại SkinSyntax để xem giá mới nhất và đặt hàng.';
function seed(tag, script) {
  return mongo(`(function(){const src=db.ai_idol_jobs.findOne({status:"AWAITING_APPROVAL",product_id:"728"});const now=new Date();
   const cfg={format:'16:9',length_mode:'Long (90-150s)',avatar_mode:'syna_3d',avatar_asset:'',approval_mode:'MANUAL',script_approval_mode:'human',narration_styles:[]};
   const cid=db.ai_idol_campaigns.insertOne({name:'RT ${tag} '+now.getTime(),product_ids:['728'],platforms:[],pending_external_platforms:[],scheduled_at:null,timezone:'Asia/Ho_Chi_Minh',duration_minutes:60,interaction_enabled:false,content_mode:'Product Intro',purpose:'product_video',configuration:cfg,idempotency_key:'rt-${tag}-'+now.getTime(),status:'GENERATING',progress:{total:1,ready:0,failed:0,skipped:0},master_video_path:null,error_message:null,created_by:'admin.rt@example.com',created_at:now,updated_at:now}).insertedId.toString();
   const sid=db.ai_idol_segments.insertOne({campaign_id:cid,product_id:'728',position:0,status:'AWAITING_APPROVAL',job_id:null,error_message:null,created_at:now,updated_at:now,video_id:null,video_path:null}).insertedId;
   const jid=db.ai_idol_jobs.insertOne({product_id:'728',campaign_id:cid,segment_id:sid.toString(),content_mode:'Product Intro',configuration:cfg,purpose:'product_video',status:'AWAITING_APPROVAL',current_stage:'AWAITING_SCRIPT_APPROVAL',retry_count:0,error_message:null,failed_stage:null,product_snapshot:src.product_snapshot,artifacts:{script_text:${q(script)}},script_status:'PENDING_APPROVAL',created_at:now,updated_at:now}).insertedId.toString();
   db.ai_idol_segments.updateOne({_id:sid},{$set:{job_id:jid}});return {cid:cid,jid:jid}})()`);
}
const job = (jid) => mongo(`(function(){const j=db.ai_idol_jobs.findOne({_id:ObjectId('${jid}')});const a=j.artifacts||{};return {status:j.status,stage:j.current_stage,script_status:j.script_status||null,error_message:j.error_message||null,repair_attempt:a.repair_attempt===undefined?null:a.repair_attempt,script_version:a.script_version===undefined?null:a.script_version,feedback:a.validation_feedback||null,hasScript:!!(a.script_text),rejected:(a.rejected_script_text||'').slice(0,80),video_id:j.video_id||null,final_video_path:j.final_video_path||null,history:(a.validation_history||[]).map(h=>({v:h.version,passed:h.passed,codes:(h.issues||[]).map(i=>i.code)}))}})()`);
const seg = (cid) => mongo(`db.ai_idol_segments.find({campaign_id:'${cid}'},{status:1,error_message:1,_id:0}).toArray()`);
const nVideos = (jid, cid) => mongo(`db.ai_idol_videos.countDocuments({$or:[{job_id:'${jid}'},{campaign_id:'${cid}'}]})`);
async function prep(page, s) {
  await R.go(page, 'admin_ai_idol'); await page.waitForTimeout(3000); await R.dropPopups(page);
  const card = page.locator(`#activityList .act-card[data-act-id="${s.cid}"]`);
  await card.waitFor({ state: 'attached', timeout: 40000 });
  await card.click(); await page.waitForTimeout(1500);
  const ed = page.locator('#script-' + s.jid); await ed.waitFor({ state: 'attached', timeout: 40000 });
  if (!(await ed.isVisible())) {
    const t = page.locator('[data-script-toggle=ed][data-job="' + s.jid + '"]');
    if (await t.count()) await t.click(); else await page.locator('#activityDetailBody details.script-review summary').first().click();
    await page.waitForTimeout(500);
  }
}
const detailMsg = (page) => page.evaluate(() => { const m = document.getElementById('activityDetailMessage'); return m && !m.hidden ? m.textContent.trim() : ''; });
async function waitMsg(page, ms = 150000) {
  await page.waitForFunction(() => { const m = document.getElementById('activityDetailMessage'); return m && !m.hidden && m.textContent.trim(); }, null, { timeout: ms }).catch(() => {});
  await page.waitForTimeout(1500); return detailMsg(page);
}
const body = (page) => page.evaluate(() => (document.getElementById('activityDetailBody') || {}).innerText.replace(/\s+/g, ' ').slice(0, 700));
(async () => {
  R.flush();
  const { browser, page } = await R.openX();
  page.on('dialog', (d) => d.accept());
  await R.login(page, 'admin.rt@example.com');
  // ---------- 43.2-07 ----------
  await llm('/reset'); await llm('/mode?value=wrong');
  let s = seed('duyet7', WRONG); await prep(page, s);
  await page.locator(`[data-approve-script="${s.jid}"]:has-text("Chấp nhận")`).click();
  let m = await waitMsg(page); let j = job(s.jid); const logs = await llm('/log'); const detail = await body(page);
  await shot(page, 'retest_uc43_2_07');
  const cnt = (k) => logs.filter((x) => x.kind === k).length;
  const ok7 = j.status === 'AUTO_REPAIR_EXHAUSTED' && !j.video_id && nVideos(s.jid, s.cid) === 0 && /AUTO_REPAIR|3 lần/.test(J(j));
  rec('TC-UC43.2-07', ok7 ? 'Đạt' : 'Không đạt', TAG + `Kịch bản gửi duyệt nêu thông tin sai lệch dữ liệu gốc (đủ 7 phần có tiêu đề; sai dung tích 1 lít, Retinol 5 phần trăm, xuất xứ Hàn Quốc, nhóm kem chống nắng, trong khi sản phẩm gốc là gel rửa mặt 200ml); mock LLM: kiểm duyệt phát hiện sai, bước tự sửa luôn trả lại kịch bản sai (${cnt('audit')} lần kiểm duyệt, ${cnt('repair')} lần sửa). Bấm “Chấp nhận & tạo video”: thông báo trên giao diện="${m}"; chi tiết công việc="${detail.slice(0, 300)}"; CSDL job: status=${j.status}, current_stage=${j.stage}, repair_attempt=${j.repair_attempt}, error_message="${j.error_message}", lịch sử kiểm duyệt=${J(j.history)}; không tạo video: video_id=${j.video_id}, final_video_path=${j.final_video_path}, số bản ghi ai_idol_videos=${nVideos(s.jid, s.cid)}; phân đoạn=${J(seg(s.cid))}.`, 'evidence/retest_uc43_2_07.png');
  // ---------- 43.2-08 ----------
  await llm('/reset'); await llm('/mode?value=ratelimit');
  s = seed('duyet8', GOOD); await prep(page, s);
  await page.locator(`[data-approve-script="${s.jid}"]:has-text("Chấp nhận")`).click();
  m = await waitMsg(page); j = job(s.jid); const logs8 = await llm('/log'); const detail8 = await body(page);
  const btnBack = await page.locator(`[data-approve-script="${s.jid}"]:has-text("Chấp nhận")`).count();
  await shot(page, 'retest_uc43_2_08');
  await llm('/mode?value=normal');
  const ok8 = /hết hạn mức/.test(m) && /thử lại sau/i.test(m) && j.status === 'AWAITING_APPROVAL';
  rec('TC-UC43.2-08', ok8 ? 'Đạt' : 'Không đạt', TAG + `Mock LLM trả HTTP 429 kiểu Groq (code rate_limit_exceeded, "tokens per day", "try again in 7m5.08s", header retry-after 425) cho mọi lời gọi (${logs8.length} lời gọi tới mock). Bấm “Chấp nhận & tạo video” với kịch bản hợp lệ: thông báo trên giao diện="${m}"; CSDL job sau đó: status=${j.status}, current_stage=${j.stage}, script_status=${j.script_status}, kịch bản vẫn giữ=${j.hasScript}, error_message=${j.error_message}; nút “Chấp nhận & tạo video” hiện lại=${btnBack > 0} (quản trị viên quay lại bước chọn/duyệt); không tạo video (video_id=${j.video_id}). Phân đoạn=${J(seg(s.cid))}.`, 'evidence/retest_uc43_2_08.png');
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
