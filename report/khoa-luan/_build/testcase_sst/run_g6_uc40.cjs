const G = require('./g6lib.cjs');
const { mongo, record, go, txt, shot } = G;
function mk(id, noi, sao, st) {
  return mongo(`(function(){db.danh_gia_san_pham.deleteMany({ma_danh_gia:${id}});db.danh_gia_san_pham.insertOne({ma_danh_gia:${id},ma_san_pham:"112",ma_khach_hang:${id % 1000 + 1},ten_khach_hang:"G6 Nguyen An",so_sao:${sao},noi_dung:${JSON.stringify(noi)},hinh_anh:[],ngay_danh_gia:new Date(),da_mua_hang:true,phan_hoi_shop:null,trang_thai:"${st}",created_at:new Date()});return db.danh_gia_san_pham.findOne({ma_danh_gia:${id}})._id.toString()})()`);
}
const st = (id) => mongo(`(function(){const d=db.danh_gia_san_pham.findOne({ma_danh_gia:${id}});return d?d.trang_thai:null})()`);
const VON = `db.runCommand({collMod:'danh_gia_san_pham',validator:{noi_dung:{$not:/^G6FAIL/}},validationLevel:'strict'}).ok`;
const VOFF = `db.runCommand({collMod:'danh_gia_san_pham',validator:{},validationLevel:'strict'}).ok`;
async function openDetail(page, id, oid) { await go(page, 'admin_reviews', `&detail=${id}&review_ref=oid:${oid}`); await G.dropPopups(page); }
async function buttons(page) { return page.evaluate(() => [...document.querySelectorAll('form[action*="admin_review_"] button')].map(b => b.innerText.trim())); }
(async () => {
  const { browser, page, r } = await G.adminPage();
  console.log('login', r);
  page._accept = true;
  page.on('dialog', async (d) => { page._dlg = d.message(); await (page._accept ? d.accept() : d.dismiss()); });
  try {
    let id = 960001, oid = mk(id, 'G6 Danh gia 5 sao cua Nguyen An', 5, 'an');
    await openDetail(page, id, oid);
    let b = await buttons(page);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('form[action*="admin_review_duyet"] button')]); await G.dropPopups(page);
    let t = await txt(page); let s = st(id);
    const okMsg = t.includes('Đã duyệt đánh giá.');
    const okDetail = /detail=960001/.test(page.url());
    await shot(page, 'g6_uc40_1_01');
    record('g6', 'TC-UC40.1-01', s === 'hien_thi' && okMsg && okDetail ? 'Đạt' : 'Không đạt', `Nút trước: ${b.join('/')}; sau khi bấm Duyệt trạng thái CSDL=${s}; thông báo "Đã duyệt đánh giá." hiển thị=${okMsg}; URL=${page.url().replace(/.*r=/, 'r=')}`, 'evidence/g6_uc40_1_01.png');
    b = await buttons(page);
    record('g6', 'TC-UC40.1-02', b.includes('Ẩn') && b.includes('Xóa') && !b.includes('Duyệt') ? 'Đạt' : 'Không đạt', `Đánh giá đang hiển thị, các nút trong khối Kiểm duyệt: ${b.join(', ')}`);
    id = 960002; oid = mk(id, 'G6FAIL danh gia loi duyet', 5, 'an');
    mongo(VON);
    try {
      await openDetail(page, id, oid);
      await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('form[action*="admin_review_duyet"] button')]);
      t = await txt(page); s = st(id);
      const m = t.includes('Không thể duyệt đánh giá.');
      await shot(page, 'g6_uc40_1_03');
      record('g6', 'TC-UC40.1-03', m && s === 'an' ? 'Đạt' : 'Không đạt', `Giả lập lỗi ghi CSDL bằng validator tạm trên bản ghi G6; thông báo "Không thể duyệt đánh giá."=${m}; trạng thái sau=${s}`, 'evidence/g6_uc40_1_03.png');
    } finally { mongo(VOFF); }

    id = 960011; oid = mk(id, 'G6 Danh gia 1 sao khong phu hop', 1, 'hien_thi');
    await openDetail(page, id, oid); b = await buttons(page);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('form[action*="admin_review_an"] button')]); await G.dropPopups(page);
    t = await txt(page); s = st(id);
    await shot(page, 'g6_uc40_2_01');
    let m = t.includes('Đã ẩn đánh giá.');
    let listed = (await page.content()).includes('G6 Danh gia 1 sao');
    record('g6', 'TC-UC40.2-01', s === 'an' && m && /detail=960011/.test(page.url()) ? 'Đạt' : 'Không đạt', `Nút trước: ${b.join('/')}; trạng thái CSDL=${s}; thông báo "Đã ẩn đánh giá."=${m}; mở lại chi tiết=${/detail=960011/.test(page.url())}; vẫn thấy trong danh sách quản trị=${listed}`, 'evidence/g6_uc40_2_01.png');
    b = await buttons(page);
    record('g6', 'TC-UC40.2-02', b.includes('Duyệt') && b.includes('Xóa') && !b.includes('Ẩn') ? 'Đạt' : 'Không đạt', `Đánh giá đang ẩn, các nút: ${b.join(', ')}`);
    id = 960012; oid = mk(id, 'G6FAIL danh gia loi an', 1, 'hien_thi');
    mongo(VON);
    try {
      await openDetail(page, id, oid);
      await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('form[action*="admin_review_an"] button')]);
      t = await txt(page); s = st(id); m = t.includes('Không thể ẩn đánh giá.');
      await shot(page, 'g6_uc40_2_03');
      record('g6', 'TC-UC40.2-03', m && s === 'hien_thi' ? 'Đạt' : 'Không đạt', `Thông báo "Không thể ẩn đánh giá."=${m}; trạng thái sau=${s}`, 'evidence/g6_uc40_2_03.png');
    } finally { mongo(VOFF); }

    id = 960021; oid = mk(id, 'G6 Danh gia vi pham cua Tran Binh', 1, 'hien_thi');
    await openDetail(page, id, oid); page._dlg = null; page._accept = true;
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('form[action*="admin_review_xoa"] button')]); await G.dropPopups(page);
    t = await txt(page);
    const doc = mongo(`db.danh_gia_san_pham.findOne({ma_danh_gia:${id}},{trang_thai:1})`);
    m = t.includes('Đã xóa đánh giá.');
    const inList = (await page.content()).includes('G6 Danh gia vi pham');
    await shot(page, 'g6_uc40_3_01');
    record('g6', 'TC-UC40.3-01', doc ? 'Không đạt' : 'Đạt', `${doc ? "[DOC] " : ""}Hộp thoại xác nhận="${page._dlg}"; thông báo "Đã xóa đánh giá."=${m}; URL sau=${page.url().replace(/.*r=/, 'r=')}; bản ghi trong CSDL sau khi xóa: ${doc ? 'vẫn còn, trang_thai=' + doc.trang_thai + ' (chỉ xóa mềm, không xóa khỏi CSDL; QuanTriController.php adminReviewDelete ~dòng 1408, comment "Keep the purchase claim")' : 'không còn'}; còn hiện trong danh sách=${inList}`, 'evidence/g6_uc40_3_01.png');
    id = 960022; oid = mk(id, 'G6 Danh gia huy xoa', 2, 'hien_thi');
    await openDetail(page, id, oid); page._dlg = null; page._accept = false;
    await page.click('form[action*="admin_review_xoa"] button'); await page.waitForTimeout(1500);
    s = st(id);
    record('g6', 'TC-UC40.3-02', s === 'hien_thi' && /detail=960022/.test(page.url()) ? 'Đạt' : 'Không đạt', `Hộp thoại="${page._dlg}"; nhấn Hủy; trạng thái CSDL=${s}; vẫn ở trang chi tiết=${/detail=960022/.test(page.url())}`);
    page._accept = true;
    id = 960023; oid = mk(id, 'G6FAIL danh gia loi xoa', 2, 'hien_thi');
    mongo(VON);
    try {
      await openDetail(page, id, oid);
      await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('form[action*="admin_review_xoa"] button')]);
      t = await txt(page); s = st(id); m = t.includes('Không thể xóa đánh giá.');
      await shot(page, 'g6_uc40_3_03');
      record('g6', 'TC-UC40.3-03', m && s === 'hien_thi' ? 'Đạt' : 'Không đạt', `Thông báo "Không thể xóa đánh giá."=${m}; trạng thái sau=${s}`, 'evidence/g6_uc40_3_03.png');
    } finally { mongo(VOFF); }
  } catch (e) { console.log('ERR', e.stack); try { mongo(VOFF); } catch (x) {} }
  await browser.close();
})();
