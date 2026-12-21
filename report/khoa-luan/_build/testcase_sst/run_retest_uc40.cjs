// Chay lai TC-UC40.3-01: quan tri xoa danh gia 1 sao vi pham.
const R = require('./rtlib.cjs');
const { mongo, rec, go, txt, shot } = R;
(async () => {
  R.flush();
  const id = 970021;
  const oid = mongo(`(function(){db.danh_gia_san_pham.deleteMany({ma_danh_gia:${id}});db.danh_gia_san_pham.insertOne({ma_danh_gia:${id},ma_san_pham:"112",ma_khach_hang:${id % 1000 + 1},ten_khach_hang:"RT Tran Binh",so_sao:1,noi_dung:"RT Danh gia vi pham cua Tran Binh",hinh_anh:[],ngay_danh_gia:new Date(),da_mua_hang:true,phan_hoi_shop:null,trang_thai:"hien_thi",created_at:new Date()});return db.danh_gia_san_pham.findOne({ma_danh_gia:${id}})._id.toString()})()`);
  const { browser, page } = await R.openX();
  let dlg = null; page.on('dialog', async (d) => { dlg = d.message(); await d.accept(); });
  await R.login(page, 'admin.rt@example.com');
  await go(page, 'admin_reviews', `&detail=${id}&review_ref=oid:${oid}`); await R.dropPopups(page);
  const before = await page.evaluate(() => [...document.querySelectorAll('form[action*="admin_review_"] button')].map((b) => b.innerText.trim()));
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('form[action*="admin_review_xoa"] button')]);
  await R.dropPopups(page);
  const t = await txt(page);
  const doc = mongo(`db.danh_gia_san_pham.findOne({ma_danh_gia:${id}},{trang_thai:1,so_sao:1})`);
  const m = t.includes('Đã xóa đánh giá.');
  const inList = (await page.content()).includes('RT Danh gia vi pham');
  await shot(page, 'retest_uc40_3_01');
  const gone = !doc;
  rec('TC-UC40.3-01', gone && m ? 'Đạt' : 'Không đạt', `${gone ? '' : '[CODE] '}Các nút trước khi xóa: ${before.join('/')}; hộp thoại xác nhận="${dlg}"; thông báo "Đã xóa đánh giá."=${m}; URL sau=${page.url().replace(/.*r=/, 'r=')}; bản ghi trong CSDL (danh_gia_san_pham, ma_danh_gia=${id}) sau khi xóa: ${doc ? 'VẪN CÒN, trang_thai=' + doc.trang_thai + ' (chỉ xóa mềm, không xóa khỏi CSDL; QuanTriController::adminReviewDelete gọi updateReviewModerationStatus(...,"xoa"), comment "Keep the purchase claim")' : 'không còn'}; còn hiện trong danh sách quản trị=${inList}. Mong muốn của testcase: "Xóa đánh giá khỏi cơ sở dữ liệu".`, 'evidence/retest_uc40_3_01.png');
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
