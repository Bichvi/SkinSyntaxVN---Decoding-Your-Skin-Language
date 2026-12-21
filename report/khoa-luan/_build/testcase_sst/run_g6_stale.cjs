// UC43.4-03/04: trang mo tu truoc (chuong trinh con huy duoc), DB doi trang thai, roi bam Huy -> giao dien phai hien cau may chu tra
const G = require('./g6idol.cjs');
const { mongo, record, shot } = G;
const cancelBtn = (page) => page.locator('#actCancelCampaign');
(async () => {
  const { browser, page } = await G.adminPage();
  page.on('dialog', async (d) => { await d.accept(); });
  try {
    G.cleanup();
    for (const [code, tag, st, want] of [['TC-UC43.4-03', 'stale_live', 'LIVE', 'Chương trình đang lên sóng nên không thể hủy. Hãy dừng phiên live ở nơi phát.'], ['TC-UC43.4-04', 'stale_done', 'COMPLETED', 'Chương trình đang ở trạng thái COMPLETED, không thể hủy.']]) {
      const A = G.seed({ tag, campaignStatus: 'GENERATING', segments: [{ status: 'GENERATING', job: { status: 'QUEUED', stage: 'QUEUED' } }] });
      await G.openStudio(page); await G.openItem(page, A.cid);
      const before = await cancelBtn(page).count();
      mongo(`db.ai_idol_campaigns.updateOne({_id:ObjectId('${A.cid}')},{$set:{status:'${st}'}}).modifiedCount`);
      await cancelBtn(page).click(); await page.waitForTimeout(2500);
      const m = await G.detailMsg(page); const c = G.camp(A.cid); await shot(page, 'g6_' + tag);
      record('g6', code, m === want && c.status === st ? 'Đạt' : 'Không đạt', `Dữ liệu: chương trình GENERATING mở trên giao diện (nút Hủy có=${before}), đổi CSDL sang ${st}, rồi bấm Hủy chương trình và đồng ý: thông báo giao diện="${m}"; trạng thái CSDL=${c.status} (không đổi)`, `evidence/g6_${tag}.png`);
    }
  } finally { try { G.cleanup(); } catch (e) {} await browser.close(); }
})().catch(e => { console.error(e); process.exit(1); });
