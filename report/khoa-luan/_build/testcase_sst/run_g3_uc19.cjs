const G = require('./g3lib.cjs');
const only = process.argv[2] ? process.argv[2].split(',') : null;
const want = (c) => !only || only.includes(c);
const F = (n) => require('path').resolve(__dirname, 'files', n);
(async () => {
  G.seedProducts(); G.flush();
  const u = G.mkUser('c7');
  const O1 = G.seedOrder({ ma_kh: u.ma_kh, trang_thai: 'Hoàn thành', norm: 'completed', items: [[960001, 1, 100000], [960002, 1, 150000], [960003, 1, 200000]] });
  const OS = G.seedOrder({ ma_kh: u.ma_kh, trang_thai: 'Đang giao', norm: 'shipping', items: [[960004, 1, 120000]] });
  const OA = G.seedOrder({ ma_kh: G.MA, trang_thai: 'Hoàn thành', norm: 'completed', items: [[960001, 1, 100000]] });
  const { browser, page } = await G.sess(u.email);
  const open = async (pid, oid, iid) => { await G.go(page, 'chitiet', `&id=${pid}&tab=danh-gia&review_order=${oid}&review_item=${iid}`); await G.dismissPopups(page); await page.waitForTimeout(600); };
  const safe = async (c, fn) => { if (!want(c)) return; try { await fn(); } catch (e) { G.record(c, 'Không chạy được', 'Lỗi script: ' + e.message.slice(0, 300)); } };
  const submit = async () => { await page.click('.review-form-shell button[type=submit]'); await page.waitForTimeout(3500); await page.waitForLoadState('load').catch(() => {}); await page.waitForTimeout(800); };
  const errBox = async () => page.evaluate(() => { const e = document.querySelector('#reviewSubmitError'); return e && !e.hidden ? e.innerText.trim() : ''; });
  const reviews = (pid) => G.mongo(`db.danh_gia_san_pham.find({ma_san_pham:'${pid}',ma_khach_hang:${u.ma_kh}}).toArray()`);
  const I1 = G.itemId(O1, 960001), I2 = G.itemId(O1, 960002), I3 = G.itemId(O1, 960003), IS = G.itemId(OS, 960004), IA = G.itemId(OA, 960001);

  await safe('TC-UC19-01', async () => {
    await open(960001, O1, I1);
    await page.click('label[for=reviewStar5]');
    await page.fill('#reviewBody', 'Dùng rất êm da');
    await page.setInputFiles('#reviewImages', F('g3_2mb.jpg'));
    await submit();
    const flash = (await G.alerts(page)).join(' | '); const url = page.url();
    await G.shot(page, 'uc19_01');
    const r = reviews(960001);
    await open(960003, O1, I3);
    await page.click('label[for=reviewStar4]'); await page.fill('#reviewBody', 'Ẩn danh thử'); await page.check('input[name=an_danh]'); await submit();
    const f2 = (await G.alerts(page)).join(' | '); const r3 = reviews(960003);
    const ok = /Đã gửi đánh giá sản phẩm\./.test(flash) && r.length === 1 && r[0].trang_thai === 'hien_thi' && r[0].so_sao === 5 && (r[0].hinh_anh || []).length === 1 && r3.length === 1 && r3[0].ten_khach_hang === 'Khách hàng ẩn danh' && r3[0].ma_khach_hang === u.ma_kh;
    G.record('TC-UC19-01', ok ? 'Đạt' : 'Không đạt', `Gửi 5 sao + "Dùng rất êm da" + 1 ảnh JPG ~1,7 MB: thông báo="${flash}"; url=${url}; DB: trang_thai=${r[0] && r[0].trang_thai}, ảnh=${r[0] && (r[0].hinh_anh || []).length}, ma_khach_hang=${r[0] && r[0].ma_khach_hang}, xu_reward_status=${r[0] && r[0].xu_reward_status}. Biến thể ẩn danh (dòng khác): thông báo="${f2}", ten_khach_hang="${r3[0] && r3[0].ten_khach_hang}", ma_khach_hang=${r3[0] && r3[0].ma_khach_hang}`, 'evidence/uc19_01.png');
  });
  await safe('TC-UC19-02', async () => {
    await open(960004, OS, IS); const t = await G.txt(page);
    const link = await page.evaluate(() => [...document.querySelectorAll('a')].filter(a => a.innerText.trim() === 'Sản phẩm chờ đánh giá').map(a => a.getAttribute('href')));
    const hasForm = await page.evaluate(() => !!document.querySelector('.review-form-shell'));
    await G.shot(page, 'uc19_02');
    const ok = /Chỉ đơn Hoàn thành mới được đánh giá\./.test(t) && link.length && !hasForm;
    G.record('TC-UC19-02', ok ? 'Đạt' : 'Không đạt', `Sản phẩm trong đơn Đang giao: ${(t.match(/Chỉ đơn Hoàn thành[^\n]*/) || ['không thấy câu thông báo'])[0]}; liên kết "Sản phẩm chờ đánh giá"=${JSON.stringify(link)}; có biểu mẫu=${hasForm}`, 'evidence/uc19_02.png');
  });
  await safe('TC-UC19-03', async () => {
    await open(960001, O1, I1); await page.waitForLoadState('load'); await page.waitForTimeout(1500); const t = await G.txt(page); const hasForm = await page.evaluate(() => !!document.querySelector('.review-form-shell'));
    await G.shot(page, 'uc19_03');
    G.record('TC-UC19-03', /Bạn đã đánh giá lần mua này\./.test(t) && !hasForm ? 'Đạt' : 'Không đạt', `Mở lại sản phẩm đã đánh giá: ${(t.match(/Bạn đã đánh giá[^\n]*/) || ['không thấy câu thông báo'])[0]}; có biểu mẫu=${hasForm}`, 'evidence/uc19_03.png');
  });
  await safe('TC-UC19-04', async () => {
    await open(960002, O1, I2);
    await submit(); const e1 = await errBox();
    await page.click('label[for=reviewStar5]'); await submit(); const e2 = await errBox(); await G.shot(page, 'uc19_04');
    G.record('TC-UC19-04', /Bạn chưa chọn số sao\./.test(e1) && /Bạn chưa viết nhận xét\./.test(e2) ? 'Đạt' : 'Không đạt', `Không chọn sao, không nhận xét: đầu biểu mẫu="${e1}"; sau khi chọn sao vẫn để trống nhận xét: "${e2}"; số đánh giá mới=${reviews(960002).length}`, 'evidence/uc19_04.png');
  });
  await safe('TC-UC19-05', async () => {
    await open(960002, O1, I2);
    await page.click('label[for=reviewStar5]');
    await page.evaluate(() => { const t = document.querySelector('#reviewBody'); t.removeAttribute('maxlength'); t.value = 'a'.repeat(2001); t.dispatchEvent(new Event('input', { bubbles: true })); });
    await submit(); const e = await errBox(); const f = (await G.alerts(page)).join(' | '); await G.shot(page, 'uc19_05');
    const msg = e || f;
    G.record('TC-UC19-05', /1.{1,3}5 sao/.test(msg) && /2\.000/.test(msg) && reviews(960002).length === 0 ? 'Đạt' : 'Không đạt', `Nhận xét 2.001 ký tự (gỡ maxlength của ô nhập): hiển thị="${msg}"; số đánh giá mới=${reviews(960002).length}`, 'evidence/uc19_05.png');
  });
  await safe('TC-UC19-06', async () => {
    await open(960002, O1, I2);
    await page.click('label[for=reviewStar5]'); await page.fill('#reviewBody', 'Thử 6 ảnh');
    await page.setInputFiles('#reviewImages', Array(6).fill(F('g3_small.jpg')));
    const inline = await page.evaluate(() => document.querySelector('#reviewImageError').innerText.trim());
    await submit(); const e = await errBox(); await G.shot(page, 'uc19_06');
    G.record('TC-UC19-06', /tối đa 5 ảnh\./.test(inline + e) && reviews(960002).length === 0 ? 'Đạt' : 'Không đạt', `Chọn 6 ảnh JPG: thông báo dưới ô chọn ảnh="${inline}"; đầu biểu mẫu sau khi bấm Gửi="${e}"; số đánh giá mới=${reviews(960002).length}`, 'evidence/uc19_06.png');
  });
  await safe('TC-UC19-07', async () => {
    await open(960002, O1, I2);
    await page.click('label[for=reviewStar5]'); await page.fill('#reviewBody', 'Thử PDF');
    await page.setInputFiles('#reviewImages', F('g3_doc.pdf'));
    const inline = await page.evaluate(() => document.querySelector('#reviewImageError').innerText.trim());
    await submit(); const e = await errBox(); await G.shot(page, 'uc19_07');
    await page.setInputFiles('#reviewImages', F('g3_fake.png')); await submit();
    const e2 = await errBox(); const fl = (await G.alerts(page)).join(' | ');
    const srvMsg = e2 || fl;
    const okCli = /Chỉ nhận ảnh JPG, PNG hoặc WebP hợp lệ, tối đa 5 MB và 16 triệu pixel mỗi ảnh\./.test(inline + e);
    G.record('TC-UC19-07', okCli ? 'Đạt' : 'Không đạt', `${okCli ? '' : '[DOC] '}Chọn tệp PDF: thông báo dưới ô chọn ảnh="${inline}"; đầu biểu mẫu khi bấm Gửi="${e}". Với tệp giả đuôi .png qua máy chủ: "${srvMsg}" (ProductReviewMedia.php:35); số đánh giá mới=${reviews(960002).length}. Kiểm tra phía trình duyệt (frontend/public/assets/js/product-review-filters.js:162-164) chặn PDF trước bằng câu ngắn hơn`, 'evidence/uc19_07.png');
  });
  await safe('TC-UC19-08', async () => {
    await open(960002, O1, I2);
    await page.click('label[for=reviewStar5]'); await page.fill('#reviewBody', 'Phiên hết hạn');
    await page.evaluate(() => { document.querySelector('input[name=review_csrf]').value = 'het-han-g3'; });
    await submit(); const e = await errBox(); await G.shot(page, 'uc19_08');
    G.record('TC-UC19-08', /Phiên gửi đánh giá đã hết hạn\. Hãy mở lại trang đánh giá\. Nếu có ảnh, hãy kiểm tra dung lượng ảnh\./.test(e) ? 'Đạt' : 'Không đạt', `Gửi với mã phiên review_csrf cũ/sai: "${e}"; số đánh giá mới=${reviews(960002).length}`, 'evidence/uc19_08.png');
  });
  await safe('TC-UC19-09', async () => {
    await open(960002, O1, I2);
    await page.click('label[for=reviewStar5]'); await page.fill('#reviewBody', 'Dòng của người khác');
    await page.evaluate(([oa, ia]) => { document.querySelector('input[name=ma_hoa_don]').value = oa; document.querySelector('input[name=ma_chi_tiet_hoa_don]').value = ia; document.querySelector('input[name=ma_san_pham]').value = '960001'; }, [String(OA), String(IA)]);
    await submit(); const e = await errBox(); await G.shot(page, 'uc19_09');
    G.record('TC-UC19-09', /Không tìm thấy dòng sản phẩm trong đơn đã hoàn tất của bạn\./.test(e) ? 'Đạt' : 'Không đạt', `Gửi đánh giá cho dòng hàng đơn #${OA} của người khác: "${e}"`, 'evidence/uc19_09.png');
  });
  await safe('TC-UC19-10', async () => {
    await open(960002, O1, I2);
    await page.click('label[for=reviewStar5]'); await page.fill('#reviewBody', 'G3-FAIL nội dung');
    G.mongo(`db.runCommand({collMod:'danh_gia_san_pham',validator:{noi_dung:{$ne:'G3-FAIL nội dung'}},validationAction:'error',validationLevel:'strict'})`);
    try { await submit(); } finally { G.mongo(`db.runCommand({collMod:'danh_gia_san_pham',validator:{},validationLevel:'off'})`); }
    const e = await errBox(); await G.shot(page, 'uc19_10');
    G.record('TC-UC19-10', /Hiện chưa thể gửi đánh giá\. Vui lòng thử lại sau\./.test(e) ? 'Đạt' : 'Không đạt', `Validator tạm chặn ghi đánh giá (đã gỡ): "${e}"; số đánh giá mới=${reviews(960002).length}`, 'evidence/uc19_10.png');
  });
  await safe('TC-UC19-11', async () => {
    await open(960002, O1, I2);
    await page.click('label[for=reviewStar5]'); await page.fill('#reviewBody', 'Mất mạng');
    await page.route('**/index.php?r=guidanhgia*', (r) => r.abort('internetdisconnected'));
    await submit(); const e = await errBox(); await page.unroute('**/index.php?r=guidanhgia*'); await G.shot(page, 'uc19_11');
    G.record('TC-UC19-11', /Mất kết nối khi gửi\. Hãy kiểm tra danh sách đánh giá trước khi thử lại\./.test(e) ? 'Đạt' : 'Không đạt', `Ngắt mạng (page.route abort) khi gửi: "${e}"; số đánh giá mới=${reviews(960002).length}`, 'evidence/uc19_11.png');
  });
  await browser.close();
})();
