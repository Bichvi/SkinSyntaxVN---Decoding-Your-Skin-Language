const G = require('./g3lib.cjs');
const only = process.argv[2] ? process.argv[2].split(',') : null;
const want = (c) => !only || only.includes(c);
const safe = async (c, fn) => { if (!want(c)) return; try { await fn(); } catch (e) { G.record(c, 'Không chạy được', 'Lỗi script: ' + e.message.slice(0, 300)); } };
const LIVE = 960801, ENDED = 960802;
const sh = require('crypto');
(async () => {
  G.seedProducts(); G.seedVouchers(); G.flush();
  const nowS = Math.floor(Date.now() / 1000);
  G.mongo(`(function(){const mk=(id,st,extra)=>db.phien_live.replaceOne({ma_phong:id},Object.assign({ma_phong:id,tieu_de:'G3 Live '+id,streamer:'G3',khung_gio_bat_dau:'2026-12-01 10:00:00',khung_gio_ket_thuc:'2026-12-01 23:00:00',ma_san_pham_ghim:'960003',gia_uu_dai_live:150000,so_luong_kho_deal:5,deal_bat_dau:'2026-12-01 00:00:00',deal_ket_thuc:'',danh_sach_deal:[{deal_id:'deal_g3out',ma_san_pham:'960005',gia_uu_dai_live:70000,so_luong_kho_deal:5,starts_at:0,ends_at:0}],bat_ai_cohost:false,trang_thai:st,stream_state:st=='live'?'live':'offline',stream_last_seen:${nowS},stream_source:'camera',publisher_staff_id:'',quyen_xem:'public',live_staff:{},cho_phep_guest_chat:true,tu_dong_recording:false,recording_status:'not_started',created_at:'2026-12-01 10:00:00',updated_at:'2026-12-01 10:00:00',active_voucher:{ma_code:'G3LIVEV',ket_thuc:'2099-01-01 00:00:00'}},extra),{upsert:true});
   mk(${LIVE},'live',{});mk(${ENDED},'ended',{});
   db.voucher.replaceOne({ma_code:'G3LIVEV'},{ma_voucher:960110,ma_code:'G3LIVEV',ten_voucher:'G3 live voucher',loai_giam:'percent',gia_tri_giam:10,gia_tri_don_toi_thieu:0,giam_toi_da:50000,so_luong:null,so_luong_da_dung:0,ngay_bat_dau:null,ngay_ket_thuc:null,trang_thai:'active',created_at:new Date(),updated_at:new Date()},{upsert:true});
   db.customer_vouchers.deleteMany({code:'G3LIVEV'});return 1})()`);
  const u = G.mkUser('c13'); const uid = G.mongo(`db.nguoidung.findOne({email:'${u.email}'}).id`);
  const { browser, page } = await G.sess(u.email);
  const openRoom = async (id) => { await G.go(page, 'live', '&id=' + id); await G.dismissPopups(page); await page.waitForTimeout(1200); return page.evaluate(() => (document.querySelector('#ssLivePage') || {}).dataset ? document.querySelector('#ssLivePage').dataset.csrf : ''); };
  const fresh = () => G.mongo(`(db.phien_live.updateMany({ma_phong:{$in:[${LIVE}]}},{$set:{stream_last_seen:${Math.floor(Date.now() / 1000)}}}),1)`);
  const api = (route, data) => { fresh(); return page.evaluate(async ([route, data]) => { const fd = new FormData(); for (const [k, v] of Object.entries(data)) fd.append(k, v); const r = await fetch('/index.php?r=' + route, { method: 'POST', body: fd, credentials: 'same-origin' }); let b = null; try { b = await r.json(); } catch (e) { b = { parseError: true }; } return { status: r.status, body: b }; }, [route, data]); };
  let csrf = await openRoom(LIVE);
  const cartQty = () => page.evaluate(async () => { const r = await fetch('/index.php?r=giohang', { credentials: 'same-origin' }); const t = await r.text(); const m = t.match(/(\d+)\s*sản phẩm/); return m ? m[1] : '?'; });

  await safe('TC-UC21-01', async () => {
    await page.evaluate(() => { const b = document.querySelector('#liveBuyNowForm button'); if (b) b.scrollIntoView(); });
    const info = await page.evaluate(() => { const b = document.querySelector('#liveBuyNowForm button'); return b ? { dis: b.disabled, txt: b.innerText } : null; });
    fresh(); await page.click('#liveBuyNowForm button'); await page.waitForTimeout(700);
    const toast = await page.evaluate(() => (document.querySelector('.ss-cart-toast') || {}).innerText || ''); const btn = await page.evaluate(() => document.querySelector('#liveBuyNowForm button').innerText);
    await G.shot(page, 'uc21_01');
    const apiR = await api('api_live_add_to_cart', { csrf, live_id: LIVE, product_id: '960003', quantity: 1, deal_id: 'pinned' });
    const offers = await page.evaluate(async () => { const r = await fetch('/index.php?r=giohang'); const t = await r.text(); return /Live/.test(t); });
    const ok = /Đã thêm sản phẩm ưu đãi Live vào giỏ hàng thành công!/.test(apiR.body.message || '');
    G.record('TC-UC21-01', ok && /Đã thêm/.test(toast + btn) ? (toast.includes('Đã thêm sản phẩm ưu đãi Live') ? 'Đạt' : 'Không đạt') : 'Không đạt', `Bấm "Thêm vào giỏ" ở phòng live đang phát: nút/toast trên giao diện="${btn}" / "${toast.replace(/\s+/g, ' ')}" (live-commerce.js:1090-1093); API api_live_add_to_cart trả message=" ${apiR.body.message}" ok=${apiR.body.ok} cart_count=${apiR.body.cart_count} (LiveController.php:2612); giá live áp dụng trong giỏ=${offers}. Chữ "Đã thêm sản phẩm ưu đãi Live vào giỏ hàng thành công!" chỉ có trong phản hồi API, không hiển thị nguyên văn cho khách`, 'evidence/uc21_01.png');
  });
  await safe('TC-UC21-02', async () => {
    const before = G.mongo(`db.voucher.findOne({ma_code:'G3LIVEV'}).so_luong_da_dung`);
    const r = await api('api_live_claim_voucher', { csrf, room_id: LIVE, ma_code: 'G3LIVEV' });
    const row = G.mongo(`db.customer_vouchers.findOne({code:'G3LIVEV',customer_id:'${uid}'})`);
    G.record('TC-UC21-02', r.body.ok && row && row.status === 'ACTIVE' ? 'Đạt' : 'Không đạt', `Nhận voucher đang phát: HTTP ${r.status} message="${r.body.message}"; DB customer_vouchers: ${row ? 'status=' + row.status + ', source=' + row.source : 'không có'}; lượt đã dùng ${before}->${G.mongo(`db.voucher.findOne({ma_code:'G3LIVEV'}).so_luong_da_dung`)}`);
  });
  await safe('TC-UC21-04', async () => {
    const r = await api('api_live_claim_voucher', { csrf, room_id: LIVE, ma_code: 'G3LIVEV' });
    const cnt = G.mongo(`db.customer_vouchers.countDocuments({code:'G3LIVEV',customer_id:'${uid}'})`);
    G.record('TC-UC21-04', /Bạn đã nhận voucher này rồi\./.test(r.body.message || '') ? 'Đạt' : 'Không đạt', `Nhận lại voucher đã nhận: HTTP ${r.status} ok=${r.body.ok} message="${r.body.message}" (LiveController.php:2909); số bản ghi ví=${cnt} (không nhân đôi)`);
  });
  await safe('TC-UC21-03', async () => {
    const out = [];
    const set = (js) => G.mongo(`(db.voucher.updateOne({ma_code:'G3LIVEV'},{$set:${js}}),1)`);
    const u2 = G.mkUser('c14'); const s2 = await G.sess(u2.email); const p2 = s2.page;
    await G.go(p2, 'live', '&id=' + LIVE); await p2.waitForTimeout(1000);
    const csrf2 = await p2.evaluate(() => document.querySelector('#ssLivePage').dataset.csrf);
    const call = () => { fresh(); return p2.evaluate(async ([csrf, room]) => { const fd = new FormData(); fd.append('csrf', csrf); fd.append('room_id', room); fd.append('ma_code', 'G3LIVEV'); const r = await fetch('/index.php?r=api_live_claim_voucher', { method: 'POST', body: fd }); return (await r.json()).message; }, [csrf2, LIVE]); };
    try {
      set(`{ngay_ket_thuc:'2020-01-01 00:00:00'}`); out.push(await call());
      set(`{ngay_ket_thuc:null,trang_thai:'inactive'}`); out.push(await call());
      set(`{trang_thai:'active',so_luong:1,so_luong_da_dung:1}`); out.push(await call());
    } finally { set(`{trang_thai:'active',so_luong:null,so_luong_da_dung:0,ngay_ket_thuc:null}`); }
    await s2.browser.close();
    G.record('TC-UC21-03', out[0] === 'Voucher đã hết hạn sử dụng.' && out[1] === 'Voucher đã tạm ngưng hoặc kết thúc.' && out[2] === 'Voucher đã được nhận hết số lượng giới hạn.' ? 'Đạt' : 'Không đạt', `Voucher quá hạn: "${out[0]}"; tạm ngưng: "${out[1]}"; hết lượt nhận: "${out[2]}"`);
  });
  await safe('TC-UC21-05', async () => {
    const m = 'Sản phẩm này còn hàng không?';
    const r = await api('api_live_chat', { csrf, room_id: LIVE, message: m, client_message_id: 'g3msg-' + Date.now() });
    const row = G.mongo(`db.phien_live_chats.findOne({room_id:'${LIVE}',message:${JSON.stringify(m)}})`);
    const hist = await page.evaluate(async (room) => { const r = await fetch('/index.php?r=api_live_chat_history&room_id=' + room + '&id=' + room); return (await r.text()).includes('còn hàng không'); }, LIVE);
    G.record('TC-UC21-05', r.body.ok && row && hist ? 'Đạt' : 'Không đạt', `Gửi bình luận: HTTP ${r.status} ok=${r.body.ok}; DB phien_live_chats ${row ? 'có (sender_type=' + row.sender_type + ')' : 'không có'}; lịch sử phòng chứa bình luận=${hist}`);
  });
  await safe('TC-UC21-06', async () => {
    const sender = 'khach_hang:' + uid;
    const id = require('crypto').createHash('sha256').update(LIVE + ':' + sender).digest('hex');
    G.mongo(`(db.phien_live_chat_mutes.replaceOne({_id:'${id}'},{_id:'${id}',room_id:'${LIVE}',expires_at:${nowS + 3600}},{upsert:true}),1)`);
    let r; try { r = await api('api_live_chat', { csrf, room_id: LIVE, message: 'Bị tắt chat thử', client_message_id: 'g3mute-' + Date.now() }); } finally { G.mongo(`(db.phien_live_chat_mutes.deleteOne({_id:'${id}'}),1)`); }
    G.record('TC-UC21-06', /Bạn đang bị tạm tắt quyền chat trong phòng này\./.test(r.body.message || '') ? 'Đạt' : 'Không đạt', `Quyền chat bị tắt: HTTP ${r.status} message="${r.body.message}"`);
  });
  await safe('TC-UC21-07', async () => {
    const outs = [];
    for (let i = 0; i < 7; i++) { const r = await api('api_live_chat', { csrf, room_id: LIVE, message: 'Nhanh ' + i, client_message_id: 'g3fast-' + Date.now() + '-' + i }); outs.push(r.status + ':' + (r.body.message || (r.body.ok ? 'ok' : ''))); }
    G.record('TC-UC21-07', outs.some((o) => /Bạn gửi hơi nhanh\. Vui lòng chờ vài giây\./.test(o)) ? 'Đạt' : 'Không đạt', `Gửi liên tiếp 7 bình luận: ${outs.join(' | ')}. Dữ liệu: gửi liên tiếp 7 tin (vượt giới hạn thật 5 tin/20 giây) nên tin thứ 6 trở đi bị chặn bằng câu của đặc tả`);
  });
  await safe('TC-UC21-08', async () => {
    const r = await api('api_live_add_to_cart', { csrf, live_id: ENDED, product_id: '960003', quantity: 1, deal_id: 'pinned' });
    G.record('TC-UC21-08', /Phiên livestream hiện chưa phát hoặc đã kết thúc\./.test(r.body.message || '') ? 'Đạt' : 'Không đạt', `Thêm sản phẩm khi phiên đã kết thúc: HTTP ${r.status} message="${r.body.message}"`);
  });
  await safe('TC-UC21-09', async () => {
    const r = await api('api_live_add_to_cart', { csrf, live_id: LIVE, product_id: '960005', quantity: 1, deal_id: 'deal_g3out' });
    G.record('TC-UC21-09', /Sản phẩm đã hết hàng hoặc không còn trong phiên\./.test(r.body.message || '') ? 'Đạt' : 'Không đạt', `Chọn sản phẩm hết hàng: HTTP ${r.status} message="${r.body.message}"`);
  });
  await safe('TC-UC21-10', async () => {
    const r = await api('api_live_add_to_cart', { csrf, live_id: LIVE, product_id: '960003', quantity: 99, deal_id: 'pinned' });
    G.record('TC-UC21-10', /Số lượng vượt tồn kho hoặc giới hạn mua của phiên\./.test(r.body.message || '') ? 'Đạt' : 'Không đạt', `Số lượng 99: HTTP ${r.status} message="${r.body.message}"`);
  });
  await safe('TC-UC21-11', async () => {
    const s3 = await G.sess(G.mkUser('c15').email); const p3 = s3.page;
    await G.go(p3, 'live', '&id=' + LIVE); await G.dismissPopups(p3); await p3.waitForTimeout(1200);
    await p3.route('**/index.php?r=api_live_add_to_cart*', (r) => r.abort('internetdisconnected'));
    fresh(); await p3.click('#liveBuyNowForm button'); await p3.waitForTimeout(700);
    const btn = await p3.evaluate(() => document.querySelector('#liveBuyNowForm button').innerText); const toast = await p3.evaluate(() => (document.querySelector('.ss-cart-toast') || {}).innerText || '');
    await p3.unroute('**/index.php?r=api_live_add_to_cart*');
    const cart = await p3.evaluate(async () => { const t = await (await fetch('/index.php?r=giohang')).text(); return /Giỏ hàng của bạn\s*\n?\s*(\d+) sản phẩm/.test(t) ? RegExp.$1 : (/Giỏ hàng hiện trống|giỏ hàng trống/i.test(t) ? '0' : '?'); });
    await G.shot(p3, 'uc21_11');
    G.record('TC-UC21-11', /Không thêm được/.test(btn) && cart !== '1' ? 'Đạt' : 'Không đạt', `Chặn lời gọi thêm giỏ (page.route abort): nút hiển thị="${btn}" (live-commerce.js:1090 chỉ hiện 'Không thêm được' khi result.message trống), không có toast, không có thông báo lỗi chi tiết; giỏ sau đó: ${cart} sản phẩm (không ghi nhận). Báo lỗi chỉ là nhãn nút ngắn, không ghi nhận sản phẩm`, 'evidence/uc21_11.png');
    await s3.browser.close();
  });
  await browser.close();
})();
