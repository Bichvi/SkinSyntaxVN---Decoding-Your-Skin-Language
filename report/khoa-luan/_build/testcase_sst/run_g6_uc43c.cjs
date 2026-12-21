// UC43.4 - Huy chien dich video (Syna)
const G = require('./g6idol.cjs');
const { mongo, record, shot } = G;
const VON = `db.runCommand({collMod:'ai_idol_campaigns',validator:{name:{$not:/^G6FAIL/}},validationLevel:'strict'}).ok`;
const VOFF = `db.runCommand({collMod:'ai_idol_campaigns',validator:{},validationLevel:'strict'}).ok`;
const cancelBtn = (page) => page.locator('#actCancelCampaign');
(async () => {
  const { browser, page } = await G.adminPage();
  let dlg = null, accept = true;
  page.on('dialog', async (d) => { dlg = d.message(); await (accept ? d.accept() : d.dismiss()); });
  try {
    G.cleanup();
    // 01 dang tao video, co 1 video da xong + 1 phan chua xong
    const A = G.seed({ tag: 'cancel', campaignStatus: 'GENERATING', segments: [{ status: 'READY', video: true, job: { status: 'READY', stage: 'DONE' } }, { status: 'GENERATING', job: { status: 'QUEUED', stage: 'QUEUED' } }] });
    await G.openStudio(page); await G.openItem(page, A.cid);
    const visible = await cancelBtn(page).count();
    dlg = null; await cancelBtn(page).click(); await page.waitForTimeout(2500);
    const msg = await G.detailMsg(page); const c = G.camp(A.cid); const ss = G.segs(A.cid); const jb = G.job(A.items[1].job); const jb0 = G.job(A.items[0].job);
    await shot(page, 'g6_uc43_4_01');
    record('g6', 'TC-UC43.4-01', dlg === 'Hủy chương trình này? Các phần chưa tạo xong sẽ dừng lại và không thể khôi phục.' && msg === 'Đã hủy chương trình.' && c.status === 'CANCELLED' && ss.find(s => s.status === 'READY') && ss.find(s => s.status === 'CANCELLED') ? 'Đạt' : 'Không đạt', `Hộp thoại xác nhận="${dlg}"; thông báo="${msg}"; CSDL: chương trình=${c.status}, phần=${ss.map(s => s.status).join('/')}, công việc phần chưa xong=${jb.status}, công việc phần xong=${jb0.status}`, 'evidence/g6_uc43_4_01.png');
    // 02 khong dong y
    const B = G.seed({ tag: 'cancel2', campaignStatus: 'GENERATING', segments: [{ status: 'GENERATING', job: { status: 'QUEUED', stage: 'QUEUED' } }] });
    await G.openStudio(page); await G.openItem(page, B.cid);
    accept = false; dlg = null; await cancelBtn(page).click(); await page.waitForTimeout(1500); accept = true;
    record('g6', 'TC-UC43.4-02', G.camp(B.cid).status === 'GENERATING' ? 'Đạt' : 'Không đạt', `Hộp thoại="${dlg}"; chọn Hủy bỏ; trạng thái chương trình CSDL=${G.camp(B.cid).status}`);
    // 03 dang len song
    const C = G.seed({ tag: 'live', campaignStatus: 'LIVE', segments: [{ status: 'READY', video: true, job: { status: 'READY' } }] });
    await G.openStudio(page); await G.openItem(page, C.cid);
    const n3 = await cancelBtn(page).count(); let m3 = '';
    if (n3) { dlg = null; await cancelBtn(page).click(); await page.waitForTimeout(2000); m3 = await G.detailMsg(page); }
    const api3 = await page.evaluate(async ({ cid }) => { const r = await fetch('/index.php?r=admin_ai_idol_cancel_campaign&campaign_id=' + cid, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.AI_IDOL_CSRF }, body: '{}' }); return r.status + ' ' + (await r.text()).slice(0, 250); }, { cid: C.cid });
    await shot(page, 'g6_uc43_4_03');
    const body3 = (await page.evaluate(() => document.getElementById('activityDetailBody').innerText)).replace(/\s+/g, ' ').slice(0, 250);
    const okm = 'Chương trình đang lên sóng nên không thể hủy. Hãy dừng phiên live ở nơi phát.';
    const via = m3 === okm ? 'Đạt' : (n3 === 0 && api3.includes(okm) ? 'Không đạt' : 'Không đạt');
    record('g6', 'TC-UC43.4-03', m3 === okm && G.camp(C.cid).status === 'LIVE' ? 'Đạt' : 'Không đạt', `${m3 === okm ? '' : '[DOC] '}Chương trình LIVE: số nút “Hủy chương trình” trên giao diện=${n3}, thông báo giao diện="${m3}", chi tiết hiển thị="${body3}"; gọi API hủy -> ${api3}; trạng thái CSDL=${G.camp(C.cid).status}`, 'evidence/g6_uc43_4_03.png');
    // 04 trang thai khong cho huy
    const D = G.seed({ tag: 'done', campaignStatus: 'COMPLETED', segments: [{ status: 'READY', video: true, job: { status: 'READY' } }] });
    await G.openStudio(page); await G.openItem(page, D.cid);
    const n4 = await cancelBtn(page).count(); let m4 = '';
    if (n4) { dlg = null; await cancelBtn(page).click(); await page.waitForTimeout(2000); m4 = await G.detailMsg(page); }
    const api4 = await page.evaluate(async ({ cid }) => { const r = await fetch('/index.php?r=admin_ai_idol_cancel_campaign&campaign_id=' + cid, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.AI_IDOL_CSRF }, body: '{}' }); return r.status + ' ' + (await r.text()).slice(0, 250); }, { cid: D.cid });
    const body4 = (await page.evaluate(() => document.getElementById('activityDetailBody').innerText)).replace(/\s+/g, ' ').slice(0, 250);
    await shot(page, 'g6_uc43_4_04');
    record('g6', 'TC-UC43.4-04', /đang ở trạng thái COMPLETED/.test(m4) && G.camp(D.cid).status === 'COMPLETED' ? 'Đạt' : 'Không đạt', `${/đang ở trạng thái/.test(m4) ? '' : '[DOC] '}Chương trình COMPLETED: số nút “Hủy chương trình” trên giao diện=${n4}, thông báo giao diện="${m4}", chi tiết hiển thị="${body4}"; gọi API hủy -> ${api4}; trạng thái CSDL=${G.camp(D.cid).status}`, 'evidence/g6_uc43_4_04.png');
    // 05 loi cap nhat
    const E = G.seed({ tag: 'fail', name: 'G6FAIL huy chuong trinh', campaignStatus: 'GENERATING', segments: [{ status: 'GENERATING', job: { status: 'QUEUED' } }] });
    mongo(VON);
    try {
      await G.openStudio(page); await G.openItem(page, E.cid);
      dlg = null; await cancelBtn(page).click(); await page.waitForTimeout(3000);
      const m5 = await G.detailMsg(page); const st5 = G.camp(E.cid).status;
      await shot(page, 'g6_uc43_4_05');
      record('g6', 'TC-UC43.4-05', /^Không thể cập nhật chương trình: .+/.test(m5) && st5 === 'GENERATING' ? 'Đạt' : 'Không đạt', `Lỗi ghi bằng validator tạm; thông báo="${m5}"; trạng thái CSDL=${st5}`, 'evidence/g6_uc43_4_05.png');
    } finally { mongo(VOFF); }
  } catch (e) { console.log('ERR', e.stack); try { mongo(VOFF); } catch (x) {} }
  await browser.close();
})();
