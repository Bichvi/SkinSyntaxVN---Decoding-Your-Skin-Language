// UC41.4 (cap nhat trang thai) va UC41.5 (phat voucher trong live studio)
const G = require('./g6lib.cjs');
const { mongo, record, go, txt, shot } = G;
const VON = `db.runCommand({collMod:'phien_live',validator:{'active_voucher.ma_code':{$ne:'G6FAILV'}},validationLevel:'strict'}).ok`;
const VOFF = `db.runCommand({collMod:'phien_live',validator:{},validationLevel:'strict'}).ok`;
const live = (id) => mongo(`db.phien_live.findOne({ma_phong:${id}})`);
async function studio(page, id, tab) {
  await go(page, 'live_studio', `&id=${id}`); await page.waitForTimeout(2500); await G.dropPopups(page);
  if (tab) { await page.locator(`[data-bs-target="${tab}"]`).click(); await page.waitForTimeout(600); }
}
const alertTxt = (page) => page.evaluate(() => (document.getElementById('studioAlertText') || {}).textContent || '');
(async () => {
  const { browser, ctx, page } = await G.adminPage();
  const dlgs = []; page.on('dialog', async (d) => { dlgs.push(d.message()); await d.accept(); });
  try {
    mongo(`db.voucher.deleteMany({ma_code:/^G6/})`);
    mongo(`db.phien_live.deleteMany({tieu_de:/^G6 LV (ended|voucher|status)/})`);
    const mkLive = (title, status, extra = '') => mongo(`(function(){const b=db.phien_live.findOne({tieu_de:'G6 San deal da kho'});delete b._id;b.ma_phong=db.phien_live.find().sort({ma_phong:-1}).limit(1).toArray()[0].ma_phong+1;b.tieu_de=${JSON.stringify(title)};b.trang_thai='${status}';b.active_voucher=null;b.publisher_staff_id='';${extra}db.phien_live.insertOne(b);return b.ma_phong})()`);
    // ---------- UC41.4 ----------
    const wid = mkLive('G6 LV status cho', 'scheduled');
    await studio(page, wid);
    const txtStudio = await txt(page);
    const btns = await page.evaluate(() => ['btnGoLive', 'btnPauseLive', 'btnEndLive'].map(i => { const e = document.getElementById(i); return i + '=' + (e ? (getComputedStyle(e).display !== 'none' ? 'hiện' : 'ẩn') : 'không có'); }));
    const lbl = await page.evaluate(() => [...document.querySelectorAll('[id*=tatus],[id*=State],.live-status')].slice(0, 5).map(e => e.id + ':' + e.textContent.trim().slice(0, 40)));
    await shot(page, 'g6_uc41_4_01');
    record('g6', 'TC-UC41.4-01', 'Không chạy được', `Cần camera/micro thật và LiveKit Cloud xác nhận luồng hình (api_live_stream_state gọi LiveKit GetParticipant; sst-php dùng cấu hình LiveKit của dự án nên không gọi dịch vụ ngoài thật). Đã mở Live Studio phiên #${wid}: trạng thái CSDL=${live(wid).trang_thai}; nút: ${btns.join(', ')}; trạng thái hiển thị: ${lbl.join(' / ')}`, 'evidence/g6_uc41_4_01.png');
    // 02: dong studio khong doi trang thai
    await go(page, 'admin_lives'); await page.waitForTimeout(500);
    const l2 = live(wid);
    record('g6', 'TC-UC41.4-02', l2.trang_thai === 'scheduled' ? 'Đạt' : 'Không đạt', `Mở Live Studio phiên #${wid} rồi rời đi không bấm nút nào; trạng thái CSDL=${l2.trang_thai}, stream_state=${l2.stream_state}`);
    // 03: phien da ket thuc
    const eid = mkLive('G6 LV ended', 'ended');
    await studio(page, eid);
    const endBtns = await page.evaluate(() => ['btnGoLive', 'btnPauseLive', 'btnEndLive'].map(i => { const e = document.getElementById(i); return i + '=' + (e ? (getComputedStyle(e).display !== 'none' ? 'hiện' : 'ẩn') + (e.disabled ? '/vô hiệu' : '') : 'không có'); }));
    const uiMsg = await alertTxt(page);
    await shot(page, 'g6_uc41_4_03');
    const api3 = await page.evaluate(async ({ eid }) => {
      const out = {};
      for (const state of ['interrupted', 'ended']) {
        const r = await fetch('/index.php?r=api_live_stream_state', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ csrf: CSRF_TOKEN, live_id: String(eid), state }) });
        out[state] = r.status + ' ' + (await r.text()).slice(0, 200);
      }
      return out;
    }, { eid });
    const l3 = live(eid);
    const okMsg3 = /Phiên đã kết thúc và không thể phát lại\./.test(uiMsg + JSON.stringify(api3));
    record('g6', 'TC-UC41.4-03', okMsg3 && l3.trang_thai === 'ended' ? 'Đạt' : 'Không đạt', `Phiên đã kết thúc, nút: ${endBtns.join(', ')}; không bấm Bắt đầu phát trên giao diện để tránh kết nối LiveKit thật; thông báo studio="${uiMsg}"; gọi trực tiếp api_live_stream_state state=interrupted -> ${api3.interrupted}; state=ended -> ${api3.ended}; trạng thái CSDL=${l3.trang_thai}${okMsg3 ? '' : '. [CODE] thông báo khi bấm Bắt đầu phát không phải “Phiên đã kết thúc và không thể phát lại.” (LiveController::apiLiveStreamState kiểm tra token/luồng hình LiveKit trước, kiểm tra phiên đã kết thúc ở sau)'}`, 'evidence/g6_uc41_4_03.png');
    // 04: nhan vien chua phan cong
    const ctx2 = await page.context().browser().newContext(); const p2 = await ctx2.newPage(); p2.setDefaultTimeout(20000);
    await G.login(p2, 'nv.g6@example.com');
    await go(p2, 'live_studio', `&id=${wid}`);
    const studioNv = (await p2.evaluate(() => document.body.innerText)).replace(/\s+/g, ' ').slice(0, 200);
    const csrf = await p2.evaluate(async () => { for (const r of ['admin_lives', 'staff_dashboard']) { const h = await (await fetch('/index.php?r=' + r, { credentials: 'same-origin' })).text(); const m = h.match(/name="csrf" value="([a-f0-9]+)"/); if (m) return m[1]; } return ''; });
    const api4 = await p2.evaluate(async ({ wid, csrf }) => {
      const r = await fetch('/index.php?r=api_live_stream_state', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ csrf, live_id: String(wid), state: 'offline' }) });
      return r.status + ' ' + (await r.text()).slice(0, 200);
    }, { wid, csrf });
    const l4 = live(wid);
    record('g6', 'TC-UC41.4-04', /Bạn chưa được phân công phát phiên này\./.test(api4) && l4.trang_thai === 'scheduled' ? 'Đạt' : 'Không đạt', `Nhân viên nv.g6 không được phân công: mở Studio hiện "${studioNv}"; gọi api_live_stream_state -> ${api4}; trạng thái CSDL=${l4.trang_thai}`);
    await ctx2.close();
    record('g6', 'TC-UC41.4-05', 'Không chạy được', 'Cần giả lập dịch vụ LiveKit chưa nhận luồng hình: hàm hasLiveVideoTrack gọi LiveKit Cloud thật bằng khóa của dự án (sst-php nạp .env dự án). Không gọi dịch vụ ngoài thật và không có cách giả lập cục bộ an toàn; mã nguồn trả “LiveKit chưa xác nhận luồng hình ảnh đang phát.” (HTTP 409) và giữ nguyên trạng thái (đọc mã, chưa chạy).');

    // ---------- UC41.5 ----------
    const vid = mkLive('G6 LV voucher', 'scheduled');
    mongo(`db.voucher.insertOne({ma_voucher:db.voucher.find({ma_voucher:{$type:'number'}}).sort({ma_voucher:-1}).limit(1).toArray()[0].ma_voucher+1,ma_code:'G6SALE10',ten_voucher:'G6 Giam 10',loai_giam:'percent',gia_tri_giam:10,gia_tri_don_toi_thieu:0,so_luong:100,trang_thai:'active',ngay_bat_dau:'2026-01-01 00:00:00',ngay_ket_thuc:'2027-12-31 00:00:00',created_at:new Date()})`);
    await studio(page, vid, '#tabDockVouchers');
    const opts = await page.locator('#selectExistingVoucher option').allTextContents();
    const hasOpt = opts.some(o => /G6SALE10/.test(o));
    dlgs.length = 0;
    await page.locator('#selectExistingVoucher').selectOption('G6SALE10');
    await page.getByRole('button', { name: 'Phát ngay' }).click(); await page.waitForTimeout(2000);
    let lv = live(vid); const box = await page.locator('#activeVoucherBox').innerText();
    await shot(page, 'g6_uc41_5_01');
    const t0 = lv.active_voucher && (new Date(lv.active_voucher.ket_thuc.replace(' ', 'T')) - new Date(lv.active_voucher.bat_dau.replace(' ', 'T'))) / 60000;
    record('g6', 'TC-UC41.5-01', hasOpt && lv.active_voucher && lv.active_voucher.ma_code === 'G6SALE10' && t0 === 15 && /Đã phát voucher/.test(dlgs.join()) ? 'Đạt' : 'Không đạt', `Voucher có trong danh sách=${hasOpt}; thông báo alert="${dlgs.join(' | ')}"; CSDL active_voucher.ma_code=${lv.active_voucher && lv.active_voucher.ma_code}, thời lượng=${t0} phút; hiển thị trên màn live: "${box.replace(/\s+/g, ' ').slice(0, 120)}"`, 'evidence/g6_uc41_5_01.png');
    // 03 ket thuc voucher
    dlgs.length = 0;
    await page.getByRole('button', { name: /Kết thúc phát voucher này/ }).click(); await page.waitForTimeout(1500);
    lv = live(vid); const box3 = await page.locator('#activeVoucherBox').innerText(); const st3 = await alertTxt(page);
    const api3b = await page.evaluate(async ({ vid }) => { const r = await fetch('/index.php?r=api_live_end_voucher', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ csrf: CSRF_TOKEN, room_id: String(vid) }) }); return (await r.json()).message; }, { vid });
    const shown3 = /Đã kết thúc phát voucher trên màn hình\./.test(dlgs.join() + box3 + st3);
    await shot(page, 'g6_uc41_5_03');
    record('g6', 'TC-UC41.5-03', lv.active_voucher === null && shown3 ? 'Đạt' : 'Không đạt', `${shown3 ? '' : '[CODE] '}Sau khi bấm “Kết thúc phát voucher này”: active_voucher trong CSDL=${JSON.stringify(lv.active_voucher)}; giao diện: hộp voucher="${box3.replace(/\s+/g, ' ')}", alert="${dlgs.join(' | ')}", thanh cảnh báo studio="${st3}"; API trả message="${api3b}" nhưng giao diện endVoucherDrop() không hiển thị thông báo này (live_studio.php ~dòng 2227)`, 'evidence/g6_uc41_5_03.png');
    // 04 thieu ma
    dlgs.length = 0;
    await page.locator('#selectExistingVoucher').selectOption(''); await page.getByRole('button', { name: 'Phát ngay' }).click(); await page.waitForTimeout(1200);
    const st4 = await alertTxt(page);
    const api4b = await page.evaluate(async ({ vid }) => { const r = await fetch('/index.php?r=api_live_drop_voucher', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ csrf: CSRF_TOKEN, room_id: String(vid), ma_code: '', thoi_luong_phut: '15' }) }); return r.status + ' ' + (await r.json()).message; }, { vid });
    const shown4 = /Thiếu mã voucher\./.test(st4 + dlgs.join());
    record('g6', 'TC-UC41.5-04', shown4 ? 'Đạt' : 'Không đạt', `${shown4 ? '' : '[CODE] '}Nhấn Phát ngay khi chưa chọn voucher: giao diện không hiện thông báo (alert="${dlgs.join('')}", thanh cảnh báo="${st4}"; dropExistingVoucher() thoát sớm khi mã rỗng, live_studio.php ~dòng 2211); gọi thẳng API ma_code rỗng -> ${api4b}`);
    // 05 khong ton tai
    dlgs.length = 0;
    const api5 = await page.evaluate(async ({ vid }) => { const r = await fetch('/index.php?r=api_live_drop_voucher', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ csrf: CSRF_TOKEN, room_id: String(vid), ma_code: 'KHONGCO99', thoi_luong_phut: '15' }) }); return r.status + ' ' + (await r.json()).message; }, { vid });
    // qua giao dien: them option gia roi bam Phat ngay
    await page.evaluate(() => { const s = document.getElementById('selectExistingVoucher'); const o = document.createElement('option'); o.value = 'KHONGCO99'; o.textContent = 'KHONGCO99'; s.appendChild(o); s.value = 'KHONGCO99'; });
    await page.getByRole('button', { name: 'Phát ngay' }).click(); await page.waitForTimeout(1500);
    const st5 = await alertTxt(page); lv = live(vid);
    const shown5 = /Voucher không tồn tại trên hệ thống\./.test(st5 + dlgs.join());
    await shot(page, 'g6_uc41_5_05');
    record('g6', 'TC-UC41.5-05', /Voucher không tồn tại trên hệ thống\./.test(api5) && shown5 ? 'Đạt' : 'Không đạt', `${shown5 ? '' : '[CODE] '}API trả: ${api5}; trên giao diện (chọn KHONGCO99 rồi Phát ngay) thông báo hiển thị="${st5}${dlgs.join('')}" (dropExistingVoucher() không có nhánh báo lỗi khi data.ok=false); active_voucher CSDL=${JSON.stringify(lv.active_voucher)}`, 'evidence/g6_uc41_5_05.png');
    // 06 loi luu
    mongo(`db.phien_live.updateOne({ma_phong:${vid}},{$set:{active_voucher:{ma_code:'G6SALE10',ten_voucher:'G6 Giam 10',old:true}}})`);
    mongo(`db.voucher.insertOne({ma_voucher:db.voucher.find({ma_voucher:{$type:'number'}}).sort({ma_voucher:-1}).limit(1).toArray()[0].ma_voucher+1,ma_code:'G6FAILV',ten_voucher:'G6 FAIL',loai_giam:'fixed',gia_tri_giam:1000,so_luong:10,trang_thai:'active',ngay_bat_dau:'2026-01-01 00:00:00',ngay_ket_thuc:'2027-12-31 00:00:00',created_at:new Date()})`);
    mongo(VON);
    try {
      dlgs.length = 0;
      await studio(page, vid, '#tabDockVouchers');
      const has = await page.evaluate(() => [...document.querySelectorAll('#selectExistingVoucher option')].some(o => o.value === 'G6FAILV'));
      await page.locator('#selectExistingVoucher').selectOption('G6FAILV'); await page.getByRole('button', { name: 'Phát ngay' }).click(); await page.waitForTimeout(1500);
      const st6 = await alertTxt(page); lv = live(vid);
      const api6 = await page.evaluate(async ({ vid }) => { const r = await fetch('/index.php?r=api_live_drop_voucher', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ csrf: CSRF_TOKEN, room_id: String(vid), ma_code: 'G6FAILV', thoi_luong_phut: '15' }) }); return r.status + ' ' + (await r.json()).message; }, { vid });
      const shown6 = /Không lưu được voucher cho phiên này\./.test(st6 + dlgs.join());
      await shot(page, 'g6_uc41_5_06');
      record('g6', 'TC-UC41.5-06', /Không lưu được voucher cho phiên này\./.test(api6) && shown6 && lv.active_voucher && lv.active_voucher.old ? 'Đạt' : 'Không đạt', `${shown6 ? '' : '[CODE] '}Lỗi ghi bằng validator tạm; API trả: ${api6}; giao diện hiển thị="${st6}${dlgs.join('')}"; active_voucher CSDL vẫn là bản cũ=${!!(lv.active_voucher && lv.active_voucher.old)}`, 'evidence/g6_uc41_5_06.png');
    } finally { mongo(VOFF); }
    // 02 tao voucher chop nhoang (sau cung de khong anh huong)
    await studio(page, vid, '#tabDockVouchers'); dlgs.length = 0;
    const f = page.locator('#formQuickVoucher');
    await f.locator('[name=ten_voucher]').fill('G6 Flash 20'); await f.locator('[name=ma_code]').fill('G6FLASH20');
    await f.locator('[name=loai_giam]').selectOption('percent'); await f.locator('[name=gia_tri_giam]').fill('20');
    await f.locator('[name=thoi_luong_phut]').selectOption('5'); await f.locator('[name=gia_tri_don_toi_thieu]').fill('200000'); await f.locator('[name=so_luong]').fill('50');
    await f.locator('button[type=submit]').click(); await page.waitForTimeout(2000);
    lv = live(vid); const vdoc = mongo(`db.voucher.findOne({ma_code:'G6FLASH20'})`);
    const dur = lv.active_voucher && (new Date(lv.active_voucher.ket_thuc.replace(' ', 'T')) - new Date(lv.active_voucher.bat_dau.replace(' ', 'T'))) / 60000;
    await shot(page, 'g6_uc41_5_02');
    const okAlert2 = /Đã tạo và phát voucher/.test(dlgs.join());
    record('g6', 'TC-UC41.5-02', vdoc && lv.active_voucher && lv.active_voucher.ma_code === 'G6FLASH20' && okAlert2 && dur === 5 ? 'Đạt' : 'Không đạt', `alert="${dlgs.join(' | ')}"; voucher mới trong CSDL: loai_giam=${vdoc && vdoc.loai_giam}, gia_tri_giam=${vdoc && vdoc.gia_tri_giam}, so_luong=${vdoc && vdoc.so_luong}, don_toi_thieu=${vdoc && vdoc.gia_tri_don_toi_thieu}; active_voucher=${lv.active_voucher && lv.active_voucher.ma_code}, thời lượng=${dur} phút`, 'evidence/g6_uc41_5_02.png');
  } catch (e) { console.log('ERR', e.stack); try { mongo(VOFF); } catch (x) {} }
  await browser.close();
})();
