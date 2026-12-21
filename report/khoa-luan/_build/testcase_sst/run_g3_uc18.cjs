const G = require('./g3lib.cjs');
const only = process.argv[2] ? process.argv[2].split(',') : null;
const want = (c) => !only || only.includes(c);
let uidSeq = 900300;
function mkUser(sfx) {
  const em = `kh.g3${sfx}@example.com`;
  return G.mongo(`(function(){const H='$2y$10$HocXaOaRzCerKafLyPrIdezHUtxBWsNR8VrS9a4AF60tp6k66XMtK';const now=new Date();const em='${em}';
   db.nguoidung.deleteMany({email:em});db.khach_hang.deleteMany({email:em});
   const id=(db.nguoidung.find({id:{$type:'int'}}).sort({id:-1}).limit(1).toArray()[0]||{id:1000}).id+1;
   const kh=db.khach_hang.find({ma_kh:{$type:'int'}}).sort({ma_kh:-1}).limit(1).toArray()[0].ma_kh+1;
   db.nguoidung.insertOne({ho_ten:'Khach Test g3${sfx}',email:em,mat_khau:H,terms_agree:true,privacy_consent:true,recommendation_consent:true,created_at:now,ngay_tao:now,id:NumberInt(id),vai_tro:'khach_hang'});
   db.khach_hang.insertOne({ma_kh:NumberInt(kh),ho_ten:'Khach Test g3${sfx}',email:em,so_dien_thoai:'0900001234',dia_chi:'12 Nguyen Van Bao, Phuong 4, Quan Go Vap, TP. Ho Chi Minh',diemtl:NumberInt(50),loaikh:'Thuong',created_at:now,updated_at:now});
   return {email:em,ma_kh:kh}})()`);
}
const ordersUrl = (q = '') => `tab=orders${q}`;
const openOrders = async (page, don = 'all', q = '') => { await G.go(page, 'hoso', `&tab=orders&don=${don}${q}`); await G.dismissPopups(page); await page.waitForTimeout(500); };
const cancelPost = (page, data) => G.postForm(page, 'huydonhang', data);
const flashOf = async (page) => G.flashText(page);
const resp = (r) => G.strip(r.text).slice(0, 0);
async function flashAfterPost(page, route, data) {
  const r = await G.postForm(page, route, data);
  // postForm follows redirect; render result page text into the page to read alerts
  await page.setContent(r.text.replace(/<script[\s\S]*?<\/script>/g, ''), { waitUntil: 'domcontentloaded' });
  const al = await G.alerts(page);
  return { url: r.url, al: al.join(' | ') };
}

(async () => {
  G.seedProducts(); G.flush();
  const rec = G.record;
  const safe = async (codes, fn) => { if (only && !codes.some(want)) return; try { await fn(); } catch (e) { rec(codes[0], 'Không chạy được', 'Lỗi script: ' + e.message.slice(0, 300)); } };

  // ---------- UC18.1 ----------
  await safe(['TC-UC18.1-01'], async () => {
    const u = mkUser('c1'); const { browser, page } = await G.sess(u.email);
    const idShip = G.seedOrder({ ma_kh: u.ma_kh, trang_thai: 'Đang giao', norm: 'shipping', items: [[960001, 1, 100000]] });
    const idPend = G.seedOrder({ ma_kh: u.ma_kh, items: [[960002, 1, 150000]] });
    const idDone = G.seedOrder({ ma_kh: u.ma_kh, trang_thai: 'Hoàn thành', norm: 'completed', items: [[960003, 1, 200000]] });
    const s0 = G.stock(960001);
    const idQr = G.seedOrder({ ma_kh: u.ma_kh, method: 'bank_transfer_qr', pay: 'Chờ chuyển khoản', hoursAgo: 30, items: [[960001, 2, 100000]], extra: { payment_expires_at: new Date(Date.now() - 6 * 3600e3) } });
    await openOrders(page, 'dang_giao');
    const t = await G.txt(page); const qr = G.order(idQr); const s1 = G.stock(960001);
    await G.shot(page, 'uc18_1_01');
    const hasShip = t.includes('#' + idShip) && /Đang giao/.test(t) && t.includes('G3 Serum B5') && t.includes('130.000');
    const hidden = !t.includes('#' + idPend) && !t.includes('#' + idDone);
    const autoCancel = qr.trang_thai === 'Đã hủy' && s1 === s0 + 2;
    rec('TC-UC18.1-01', hasShip && hidden && autoCancel ? 'Đạt' : 'Không đạt', `Nhóm Đang giao: thấy đơn #${idShip} (mã, sản phẩm G3 Serum B5, thành tiền 130.000 đ, trạng thái Đang giao)=${hasShip}; đơn chờ xử lý/hoàn thành bị ẩn=${hidden}; đơn QR 30 giờ chưa thanh toán #${idQr}: trang_thai=${qr.trang_thai}, status_thanh_toan=${qr.status_thanh_toan}, tồn kho G3 Serum B5 ${s0}->${s1}; dòng điểm: ${/Tích điểm khi đơn hoàn thành/.test(t) ? 'có' : 'không'}`, 'evidence/uc18_1_01.png');
    await browser.close();
  });
  await safe(['TC-UC18.1-02'], async () => {
    const u = mkUser('c2'); const { browser, page } = await G.sess(u.email);
    await openOrders(page); const t = await G.txt(page); await G.shot(page, 'uc18_1_02');
    rec('TC-UC18.1-02', /Bạn chưa có đơn hàng nào\./.test(t) ? 'Đạt' : 'Không đạt', `Tài khoản mới chưa có đơn: ${(t.match(/Bạn chưa có đơn hàng nào\./) || ['không thấy câu thông báo'])[0]}`, 'evidence/uc18_1_02.png');
    await browser.close();
  });
  await safe(['TC-UC18.1-03'], async () => {
    const { browser, page } = await G.sess(G.KB);
    if (!G.mongo(`db.hoa_don.countDocuments({ma_kh:${G.MB}})`)) G.seedOrder({ ma_kh: G.MB });
    await openOrders(page, 'all', '&q_don=abcxyz'); const t = await G.txt(page);
    const link = await page.evaluate(() => [...document.querySelectorAll('a')].filter(a => a.innerText.trim() === 'Xem tất cả đơn').map(a => a.getAttribute('href')));
    await G.shot(page, 'uc18_1_03');
    const m = t.match(/Không tìm thấy đơn nào khớp "abcxyz" ở mục này\./);
    rec('TC-UC18.1-03', m && link.length ? 'Đạt' : 'Không đạt', `Tìm abcxyz: "${m ? m[0] : 'không thấy'}"; liên kết "Xem tất cả đơn" -> ${JSON.stringify(link)}`, 'evidence/uc18_1_03.png');
    await browser.close();
  });
  await safe(['TC-UC18.1-04'], async () => {
    const u = mkUser('c3'); const { browser, page } = await G.sess(u.email);
    G.mongo(`(db.nguoidung.deleteMany({email:'${u.email}'}),db.khach_hang.deleteMany({email:'${u.email}'}),1)`);
    await openOrders(page); const f = await G.flashText(page); const url = page.url(); await G.shot(page, 'uc18_1_04');
    rec('TC-UC18.1-04', /Không tìm thấy thông tin tài khoản\./.test(f) && /r=home|index\.php$|index\.php\?$/.test(url) ? 'Đạt' : 'Không đạt', `Xóa tài khoản khi đang đăng nhập rồi mở lịch sử: url=${url}; thông báo="${f}"`, 'evidence/uc18_1_04.png');
    await browser.close();
  });

  // ---------- UC18.2 ----------
  await safe(['TC-UC18.2-01', 'TC-UC18.2-02', 'TC-UC18.2-03', 'TC-UC18.2-04', 'TC-UC18.2-05', 'TC-UC18.2-06', 'TC-UC18.2-07'], async () => {
    const u = mkUser('c4'); const { browser, page } = await G.sess(u.email);
    page.on('dialog', (d) => d.accept());
    // 01
    if (want('TC-UC18.2-01')) {
      const s0 = G.stock(960001);
      const id = G.seedOrder({ ma_kh: u.ma_kh, items: [[960001, 1, 100000]] });
      G.setStock(960001, s0 - 1); // mô phỏng đơn đã trừ kho
      await openOrders(page, 'cho_xac_nhan');
      await page.evaluate((id) => { const d = document.querySelector('#cancel-reason-' + id).closest('details'); d.open = true; }, id);
      await page.selectOption('#cancel-reason-' + id, 'Khach_doi_y');
      await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click(`#cancel-reason-${id} ~ button.btn-danger`)]);
      await G.dismissPopups(page);
      const f = await G.flashText(page); const o = G.order(id); const url = page.url(); await G.shot(page, 'uc18_2_01');
      rec('TC-UC18.2-01', /Đã hủy đơn hàng\./.test(f) && o.trang_thai === 'Đã hủy' && /don=da_huy/.test(url) && G.stock(960001) === s0 ? 'Đạt' : 'Không đạt', `Hủy đơn #${id} lý do "Khách đổi ý": thông báo="${f}"; url=${url}; trang_thai=${o.trang_thai}; ly_do_huy=${o.ly_do_huy || o.cancel_reason}; tồn kho ${s0 - 1}->${G.stock(960001)}`, 'evidence/uc18_2_01.png');
    }
    // 02
    if (want('TC-UC18.2-02')) {
      const id = G.seedOrder({ ma_kh: u.ma_kh });
      await openOrders(page, 'cho_xac_nhan');
      page.removeAllListeners('dialog'); page.on('dialog', (d) => d.dismiss());
      await page.evaluate((id) => { document.querySelector('#cancel-reason-' + id).closest('details').open = true; }, id);
      await page.selectOption('#cancel-reason-' + id, 'Khach_doi_y');
      await page.click(`#cancel-reason-${id} ~ button.btn-danger`); await page.waitForTimeout(1500);
      const o = G.order(id);
      rec('TC-UC18.2-02', o.trang_thai === 'Chờ xử lý' ? 'Đạt' : 'Không đạt', `Nhấn Hủy bỏ ở hộp thoại xác nhận: đơn #${id} vẫn ${o.trang_thai}; url=${page.url()}`);
      page.removeAllListeners('dialog'); page.on('dialog', (d) => d.accept());
    }
    // 03
    if (want('TC-UC18.2-03')) {
      const id = G.seedOrder({ ma_kh: u.ma_kh, trang_thai: 'Đang giao', norm: 'shipping' });
      const r = await flashAfterPost(page, 'huydonhang', { ma_hoa_don: id, ly_do_huy: 'Khach_doi_y' }); const o = G.order(id);
      rec('TC-UC18.2-03', /Đơn hàng đã ở trạng thái không thể hủy\./.test(r.al) && o.trang_thai === 'Đang giao' ? 'Đạt' : 'Không đạt', `Hủy đơn Đang giao #${id} (gửi thẳng biểu mẫu vì giao diện ẩn nút Hủy): thông báo="${r.al}"; trạng thái vẫn ${o.trang_thai}`);
    }
    // 04
    if (want('TC-UC18.2-04')) {
      const id = G.seedOrder({ ma_kh: u.ma_kh });
      const r = await flashAfterPost(page, 'huydonhang', { ma_hoa_don: id, ly_do_huy: '' }); const o = G.order(id);
      rec('TC-UC18.2-04', /Vui lòng chọn lý do hủy đơn hàng\./.test(r.al) && o.trang_thai === 'Chờ xử lý' ? 'Đạt' : 'Không đạt', `Không chọn lý do: thông báo="${r.al}"; đơn #${id} vẫn ${o.trang_thai}`);
    }
    // 05
    if (want('TC-UC18.2-05')) {
      const id = G.seedOrder({ ma_kh: u.ma_kh });
      const r = await flashAfterPost(page, 'huydonhang', { ma_hoa_don: id, ly_do_huy: 'Khac', ly_do_huy_bo_sung: '' }); const o = G.order(id);
      rec('TC-UC18.2-05', /lý do/i.test(r.al) && o.trang_thai === 'Chờ xử lý' ? 'Đạt' : 'Không đạt', `Chọn "Lý do khác" để trống ghi chú: thông báo="${r.al}"; đơn #${id} vẫn ${o.trang_thai}`);
    }
    // 06
    if (want('TC-UC18.2-06')) {
      const other = G.seedOrder({ ma_kh: G.MA });
      const r = await flashAfterPost(page, 'huydonhang', { ma_hoa_don: other, ly_do_huy: 'Khach_doi_y' }); const o = G.order(other);
      rec('TC-UC18.2-06', /Không thể hủy đơn hàng này\./.test(r.al) && o.trang_thai === 'Chờ xử lý' ? 'Đạt' : 'Không đạt', `Hủy đơn #${other} của tài khoản khác: thông báo="${r.al}"; đơn vẫn ${o.trang_thai}`);
    }
    // 07
    if (want('TC-UC18.2-07')) {
      const id = G.seedOrder({ ma_kh: u.ma_kh, extra: { ten_nguoi_nhan: 'G3-FAIL' } });
      G.mongo(`db.runCommand({collMod:'hoa_don',validator:{$or:[{ten_nguoi_nhan:{$ne:'G3-FAIL'}},{trang_thai_normalized:{$ne:'cancelled'}}]},validationAction:'error',validationLevel:'strict'})`);
      let r; try { r = await flashAfterPost(page, 'huydonhang', { ma_hoa_don: id, ly_do_huy: 'Khach_doi_y' }); } finally { G.mongo(`db.runCommand({collMod:'hoa_don',validator:{},validationLevel:'off'})`); }
      const o = G.order(id);
      rec('TC-UC18.2-07', /Không thể hủy đơn hàng\./.test(r.al) && o.trang_thai === 'Chờ xử lý' ? 'Đạt' : 'Không đạt', `Validator tạm chặn cập nhật hủy (đã gỡ): thông báo="${r.al}"; đơn #${id} vẫn ${o.trang_thai}/${o.trang_thai_normalized}`);
    }
    await browser.close();
  });

  // ---------- UC18.3 ----------
  await safe(['TC-UC18.3-01', 'TC-UC18.3-02', 'TC-UC18.3-03', 'TC-UC18.3-04', 'TC-UC18.3-05'], async () => {
    const u = mkUser('c5'); const { browser, page } = await G.sess(u.email);
    G.setStock(960004, 1);
    const reorderUi = async (id) => {
      await openOrders(page, 'hoan_thanh');
      await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.evaluate((id) => { [...document.querySelectorAll(`input[name=reorder][value="${id}"]`)].map(i=>i.form).find(f=>/Thêm tất cả/.test(f.innerText)).querySelector('button').click(); }, id)]);
      await G.dismissPopups(page); return G.flashText(page);
    };
    if (want('TC-UC18.3-01')) {
      const id = G.seedOrder({ ma_kh: u.ma_kh, trang_thai: 'Hoàn thành', norm: 'completed', items: [[960001, 1, 100000]] });
      const f = await reorderUi(id); await G.shot(page, 'uc18_3_01');
      rec('TC-UC18.3-01', /Đã thêm 1 sản phẩm vào giỏ hàng\./.test(f) ? 'Đạt' : 'Không đạt', `Mua lại đơn #${id} (Serum B5 x1): "${f}"; url=${page.url()}`, 'evidence/uc18_3_01.png');
    }
    const token = async () => { await openOrders(page, 'hoan_thanh'); return page.evaluate(() => (document.querySelector('input[name=security_token]') || {}).value); };
    if (want('TC-UC18.3-02')) {
      const other = G.seedOrder({ ma_kh: G.MA, trang_thai: 'Hoàn thành', norm: 'completed' });
      const tk = await token();
      const r = await flashAfterPost(page, 'hoso', { reorder: other, security_token: tk }).catch(() => null);
      // route cần query tab=orders; gọi qua fetch với đường dẫn đầy đủ
      const rr = await page.evaluate(async ([other, tk]) => { const fd = new FormData(); fd.append('reorder', other); fd.append('security_token', tk); const x = await fetch('/index.php?r=hoso&tab=orders&don=all', { method: 'POST', body: fd, credentials: 'same-origin' }); return x.text(); }, [other, tk]);
      await page.setContent(rr.replace(/<script[\s\S]*?<\/script>/g, ''));
      const al = (await G.alerts(page)).join(' | ');
      rec('TC-UC18.3-02', /Không thể thêm sản phẩm từ đơn hàng này\./.test(al) ? 'Đạt' : 'Không đạt', `Mua lại đơn #${other} của tài khoản khác: "${al}"`);
    }
    const postReorder = async (id, tk) => {
      const rr = await page.evaluate(async ([id, tk]) => { const fd = new FormData(); fd.append('reorder', id); fd.append('security_token', tk); const x = await fetch('/index.php?r=hoso&tab=orders&don=all', { method: 'POST', body: fd, credentials: 'same-origin' }); return x.text(); }, [id, tk]);
      await page.setContent(rr.replace(/<script[\s\S]*?<\/script>/g, ''));
      return (await G.alerts(page)).join(' | ');
    };
    if (want('TC-UC18.3-03')) {
      const id = G.seedOrder({ ma_kh: u.ma_kh, trang_thai: 'Hoàn thành', norm: 'completed', items: [[960004, 3, 120000]] });
      const f = await reorderUi(id); await G.shot(page, 'uc18_3_03');
      rec('TC-UC18.3-03', /Đã thêm 1 sản phẩm vào giỏ hàng\. Một số món không còn đủ số lượng để thêm\./.test(f) ? 'Đạt' : 'Không đạt', `Mua lại đơn mua 3, tồn 1: "${f}"`, 'evidence/uc18_3_03.png');
    }
    if (want('TC-UC18.3-04')) {
      const id = G.seedOrder({ ma_kh: u.ma_kh, trang_thai: 'Hoàn thành', norm: 'completed', items: [[960005, 1, 90000]] });
      const f = await reorderUi(id); await G.shot(page, 'uc18_3_04');
      rec('TC-UC18.3-04', /Không thêm được sản phẩm đã chọn\. Sản phẩm có thể đã hết hàng hoặc giỏ đã đạt giới hạn tồn kho\./.test(f) ? 'Đạt' : 'Không đạt', `Mua lại sản phẩm hết hàng: "${f}"`, 'evidence/uc18_3_04.png');
    }
    if (want('TC-UC18.3-05')) {
      const id = G.seedOrder({ ma_kh: u.ma_kh, trang_thai: 'Hoàn thành', norm: 'completed' });
      const al = await postReorder(id, 'token-het-han-g3');
      rec('TC-UC18.3-05', /Không thể thêm sản phẩm\. Hãy tải lại lịch sử đơn hàng rồi thử lại\./.test(al) ? 'Đạt' : 'Không đạt', `Gửi mua lại với security_token cũ/sai (mô phỏng trang mở quá lâu): "${al}"`);
    }
    await browser.close();
  });

  // ---------- UC18.4 ----------
  await safe(['TC-UC18.4-01', 'TC-UC18.4-02', 'TC-UC18.4-03', 'TC-UC18.4-04'], async () => {
    const u = mkUser('c6'); const { browser, page } = await G.sess(u.email);
    const wh = (body) => G.sh(['exec', 'sst-php', 'sh', '-c', `curl -s -X POST -H 'Content-Type: application/json' -H "X-Webhook-Secret: $BANK_TRANSFER_WEBHOOK_SECRET" -d '${JSON.stringify(body)}' 'http://sst-nginx/index.php?r=admin_sepay_webhook' -w ' HTTP%{http_code}'`]);
    const qrOrder = (h, total) => G.seedOrder({ ma_kh: u.ma_kh, method: 'bank_transfer_qr', pay: 'Chờ chuyển khoản', hoursAgo: h, total, items: [[960001, 1, total - 30000]], extra: { payment_expires_at: new Date(Date.now() + 22 * 3600e3) } });
    if (want('TC-UC18.4-01')) {
      const id = qrOrder(2, 500000);
      await openOrders(page, 'cho_thanh_toan'); const t0 = await G.txt(page);
      const btn = await page.evaluate(() => [...document.querySelectorAll('a')].filter(a => /Mở QR chuyển khoản/.test(a.innerText)).map(a => a.getAttribute('href')));
      const w = wh({ transferType: 'in', amount: 500000, content: 'SKIN HD' + id, referenceCode: 'G3REF' + id });
      const o = G.order(id);
      await G.go(page, 'camon', '&ma_hoa_don=' + id); await G.dismissPopups(page); await page.waitForTimeout(1500); await page.reload({ waitUntil: 'load' }); await page.waitForTimeout(1500); const t1 = await G.txt(page); await G.shot(page, 'uc18_4_01');
      const m = (t1.match(/Đã nhận tiền[^\n]*!/) || ['(không thấy câu nhận tiền)'])[0];
      const dbOk = o.status_thanh_toan === 'Đã thanh toán' && o.payment_status === 'paid';
      const exact = /Đã nhận tiền chuyển khoản thành công!/.test(t1);
      rec('TC-UC18.4-01', dbOk && exact ? 'Đạt' : 'Không đạt', `${dbOk ? '' : ''}Đơn QR #${id} 500000: nút "Mở QR chuyển khoản" trong tab Chờ thanh toán=${JSON.stringify(btn)}; webhook SePay=${w}; DB status_thanh_toan=${o.status_thanh_toan}, payment_status=${o.payment_status}, trang_thai=${o.trang_thai}; trang camon sau thanh toán hiển thị: "${m}"${dbOk && !exact ? ' => ' + '[DOC] DB đúng; chữ thật khác mong muốn "Đã nhận tiền chuyển khoản thành công!" (câu này chỉ hiện khi trang tự thăm dò SePay; tải lại trang hiện "Đã nhận tiền thanh toán thành công!", frontend/views/camon.php:61 và :645)' : ''}`, 'evidence/uc18_4_01.png');
    }
    if (want('TC-UC18.4-02')) {
      const idOld = qrOrder(30, 500000); G.mongo(`(db.hoa_don.updateOne({ma_hoa_don:${idOld}},{$set:{ngay_dat:new Date(Date.now()-30*3600000)}}),1)`);
      const s0 = G.stock(960001);
      await openOrders(page, 'cho_thanh_toan'); const t = await G.txt(page);
      const o = G.order(idOld); const s1 = G.stock(960001);
      const hasBtn = await page.evaluate((id) => [...document.querySelectorAll('article,.order-card')].some(a => a.innerText.includes('#' + id) && /Mở QR chuyển khoản/.test(a.innerText)), idOld);
      await G.shot(page, 'uc18_4_02');
      rec('TC-UC18.4-02', !hasBtn && o.trang_thai === 'Đã hủy' && s1 === s0 + 1 ? 'Đạt' : 'Không đạt', `Đơn QR tạo cách đây 30 giờ #${idOld}: nút Mở QR hiển thị=${hasBtn}; trang_thai=${o.trang_thai}, status_thanh_toan=${o.status_thanh_toan}, ly_do=${o.ly_do_huy}; tồn kho ${s0}->${s1}`, 'evidence/uc18_4_02.png');
    }
    if (want('TC-UC18.4-03')) {
      const id = qrOrder(2, 500000);
      const w = wh({ transferType: 'in', amount: 300000, content: 'SKIN HD' + id, referenceCode: 'G3REFB' + id });
      const o = G.order(id);
      rec('TC-UC18.4-03', o.status_thanh_toan === 'Chờ chuyển khoản' && /thiếu/.test(w) ? 'Đạt' : 'Không đạt', `Đơn 500000, chuyển 300000: webhook trả ${w}; DB status_thanh_toan=${o.status_thanh_toan}, trang_thai=${o.trang_thai}`);
    }
    if (want('TC-UC18.4-04')) {
      const id = qrOrder(2, 500000);
      await G.go(page, 'camon', '&ma_hoa_don=' + id); await G.dismissPopups(page);
      const info = await page.evaluate(() => ({ hasQr: !!document.querySelector('#qrImageDisplay'), manual: !!document.querySelector('[id*=manualCheck],button[data-manual-check]'), txt: document.body.innerText.slice(document.body.innerText.indexOf('Mã đơn hàng'), document.body.innerText.indexOf('Mã đơn hàng') + 250) }));
      await G.shot(page, 'uc18_4_04');
      rec('TC-UC18.4-04', 'Không chạy được', `Trang camon có khung QR nhưng SePay polling chưa cấu hình (SEPAY_API_TOKEN trống) nên không có nút Kiểm tra ngay/bộ tự kiểm tra gọi SePay: ${JSON.stringify(info)}; không thể mô phỏng SePay ngừng hoạt động`, 'evidence/uc18_4_04.png');
    }
    await browser.close();
  });
})();
