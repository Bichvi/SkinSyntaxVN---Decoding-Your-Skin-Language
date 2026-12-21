const { L, as, rec, clean } = require('./g4h.cjs');
const valid = (js) => L.mongo(`db.runCommand({collMod:'phien_live',validator:${js}})`);
const live = (id) => L.mongo(`db.phien_live.findOne({ma_phong:${id}},{ma_san_pham_ghim:1,pin_duration_minutes:1,deal_ket_thuc:1,so_luong_kho_deal:1,danh_sach_deal:1,trang_thai:1})`);
const mk = (id, extra) => L.mongo(`(function(){db.phien_live.deleteMany({ma_phong:${id}});db.phien_live.insertOne(Object.assign({ma_phong:${id},tieu_de:"G4 Live ${id}",streamer:"G4",khung_gio_bat_dau:"2026-12-01 10:00:00",khung_gio_ket_thuc:"2026-12-01 12:00:00",ma_san_pham_ghim:"",gia_uu_dai_live:0,so_luong_kho_deal:0,danh_sach_deal:[],bat_ai_cohost:false,trang_thai:"live",stream_state:"live",stream_last_seen:Math.floor(Date.now()/1000),stream_source:"camera",publisher_staff_id:"",quyen_xem:"public",live_staff:{"108":{pin:true}},cho_phep_guest_chat:true,tu_dong_recording:false,recording_status:"not_started",created_at:"2026-12-01 10:00:00",updated_at:"2026-12-01 10:00:00"},${extra}));return 1})()`);
const alertTxt = async (p) => clean(await p.locator('#studioAlertText').innerText().catch(() => ''));
const addUI = async (p, q, price, qty, dur) => {
  await p.fill('#catalogSearchInput', q); await p.waitForTimeout(2500);
  await p.locator('#catalogSearchResults .catalog-product-check').first().check();
  const ins = p.locator('#catalogSearchResults .catalog-result__fields input'); await ins.nth(0).fill(String(price)); await ins.nth(1).fill(String(qty));
  if (dur !== undefined) await p.locator('#catalogSearchResults .catalog-deal-duration').first().selectOption(String(dur));
  await p.click('[data-add-catalog-batch]'); await p.waitForTimeout(3000);
};
(async () => {
  L.mongo(`(function(){db.san_pham.deleteMany({ma_san_pham:{$in:[940102,940103]}});const d=db.san_pham.findOne({ma_san_pham:112});delete d._id;const a=Object.assign({},d,{ma_san_pham:940102,ten_san_pham:"G4 Serum B5",so_luong_ton_kho:300,gia_ban:250000,trang_thai:"active",status:"active"});const b=Object.assign({},d,{ma_san_pham:940103,ten_san_pham:"G4 Serum kho thap",so_luong_ton_kho:5,gia_ban:250000,trang_thai:"active",status:"active"});db.san_pham.insertMany([a,b]);return 1})()`);
  mk(940401, '{}'); mk(940402, '{trang_thai:"ended",stream_state:"ended"}'); mk(940403, '{live_staff:{}}'); mk(940404, '{g4_fail:"G4-FAIL",danh_sach_deal:[{deal_id:"deal_g4fail",ma_san_pham:"940102",gia_uu_dai_live:199000,so_luong_kho_deal:3,starts_at:0,ends_at:0,trang_thai:"scheduled"}]}');
  mk(940405, '{danh_sach_deal:[{deal_id:"deal_g4zero",ma_san_pham:"940102",gia_uu_dai_live:199000,so_luong_kho_deal:0,starts_at:0,ends_at:0,trang_thai:"scheduled"}]}');
  const s = await as('nv.g4@example.com'); const p = s.page; p.setDefaultTimeout(15000);
  const studio = async (id) => { const r = await p.goto(`http://localhost:8090/index.php?r=live_studio&id=${id}`, { waitUntil: 'domcontentloaded', timeout: 60000 }); await p.waitForTimeout(2500); return r.status(); };
  const csrf = async () => p.evaluate(() => (typeof CSRF_TOKEN !== 'undefined' ? CSRF_TOKEN : ''));
  const api = (route, fields) => p.evaluate(async ([route, fields]) => { const b = new URLSearchParams(fields); const r = await fetch('/index.php?r=' + route, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: b, credentials: 'same-origin' }); const t = await r.text(); let j = null; try { j = JSON.parse(t); } catch (e) {} return { s: r.status, j, t: t.slice(0, 200) }; }, [route, fields]);
  // ===== 33.2-01
  const st = await studio(940401); console.log('studio status', st, p.url());
  await L.shot(p, 'g4_uc33_studio');
  const tabs = await p.locator('#studioDockTabs button').allInnerTexts();
  const lbls = clean(await p.locator('#formAddDeal').innerText());
  await p.fill('#catalogSearchInput', 'G4 Serum B5'); await p.waitForTimeout(2500); const resTxt = clean(await p.locator('#catalogSearchResults').innerText());
  await addUI(p, 'G4 Serum B5', 199000, 20, 15);
  const msg = await alertTxt(p); const l1 = live(940401); const rows = await p.$$eval('#studioDealsTableBody tr', t => t.map(x => x.innerText.replace(/\s+/g, ' ').trim()));
  const cleared = /Chọn sản phẩm cần thêm/.test(await p.locator('[data-catalog-selected-count]').innerText().catch(()=>'Chọn sản phẩm cần thêm')); await L.shot(p, 'g4_uc332_01');
  const d0 = l1.danh_sach_deal[0];
  rec('TC-UC33.2-01', d0 && d0.so_luong_kho_deal === 20 && Number(d0.gia_uu_dai_live) === 199000 && msg === 'Đã thêm sản phẩm vào phiên. Nguồn video hiện tại được giữ nguyên.' ? 'Đạt' : 'Không đạt', `${msg === 'Đã thêm 1 sản phẩm vào phiên. Nguồn video hiện tại được giữ nguyên.' ? '[DOC] Hệ thống thêm deal đúng (CSDL ghi đủ) nhưng thông báo thật có số lượng "Đã thêm 1 sản phẩm vào phiên. Nguồn video hiện tại được giữ nguyên." thay vì "Đã thêm sản phẩm vào phiên. ..."; luồng thật là tick chọn sản phẩm trong kết quả tìm, nhập Giá Live/Số lượng/Thời gian mở bán ngay trên dòng kết quả rồi bấm nút "Thêm 1 sản phẩm vào phiên" (nút "Thêm vào Live" của biểu mẫu bị vô hiệu), không có bước "chọn một sản phẩm rồi nhập vào biểu mẫu". ' : ''}Form có các nhãn: ${lbls.slice(0, 250)}; tìm "G4 Serum B5" ra "${resTxt.slice(0, 120)}"; thêm giá 199000, SL 20, 15 phút: thông báo Studio "${msg}"; CSDL danh_sach_deal=${JSON.stringify(l1.danh_sach_deal.map(d => [d.ma_san_pham, d.gia_uu_dai_live, d.so_luong_kho_deal, d.ends_at > 0]))}; danh sách trên giao diện: ${rows[0]}; ô chọn sản phẩm đã xóa=${cleared}`, 'evidence/g4_uc332_01.png');
  // ===== 33.1-01
  const durOpts = await p.$$eval('#pinDurationSelect option', o => o.map(x => x.innerText.trim() + (x.selected ? '*' : '')));
  await p.selectOption('#pinDurationSelect', '10'); await p.locator('#studioDealsTableBody button:has-text("Ghim")').first().click(); await p.waitForTimeout(2500);
  const m11 = await alertTxt(p); const l2 = live(940401); const pinned = clean(await p.locator('#currentPinnedTxt').innerText()); await L.shot(p, 'g4_uc331_01');
  const unpinVisible = await p.locator('#btnUnpinProduct').isVisible();
  rec('TC-UC33.1-01', /^Đã ghim sản phẩm #940102 trong 10 phút\.$/.test(m11) && l2.ma_san_pham_ghim === '940102' && l2.deal_ket_thuc ? 'Đạt' : 'Không đạt', `Lựa chọn thời lượng: ${durOpts.join(' | ')}; bấm Ghim trên dòng sản phẩm 940102: thông báo "${m11}"; CSDL ma_san_pham_ghim="${l2.ma_san_pham_ghim}", pin_duration_minutes=${l2.pin_duration_minutes}, deal_ket_thuc="${l2.deal_ket_thuc}"; khối "Đang giới thiệu": "${pinned}", nút Bỏ ghim hiện=${unpinVisible}`, 'evidence/g4_uc331_01.png');
  // ===== 33.1-02 bo ghim
  await p.click('#btnUnpinProduct'); await p.waitForTimeout(2500); const m12 = await alertTxt(p); const l3 = live(940401); const stillRow = await p.locator('#studioDealsTableBody tr').count();
  rec('TC-UC33.1-02', m12 === 'Đã bỏ ghim. Sản phẩm vẫn được giữ trong danh sách của phiên.' && !l3.ma_san_pham_ghim && l3.danh_sach_deal.length === 1 ? 'Đạt' : 'Không đạt', `Bấm Bỏ ghim: thông báo "${m12}"; CSDL ma_san_pham_ghim="${l3.ma_san_pham_ghim}", số deal còn trong phiên=${l3.danh_sach_deal.length}, dòng trên giao diện=${stillRow}`, '');
  // ===== 33.1-03 so luong 0 (phien 940405)
  await studio(940405); await p.locator('#studioDealsTableBody button:has-text("Ghim")').first().click(); await p.waitForTimeout(2000);
  const m13 = await alertTxt(p); await L.shot(p, 'g4_uc331_03');
  rec('TC-UC33.1-03', m13 === 'Vui lòng chọn phiên, sản phẩm và nhập số lượng bán tối đa.' && !live(940405).ma_san_pham_ghim ? 'Đạt' : 'Không đạt', `Dòng deal có số lượng giới hạn 0, bấm Ghim: thông báo "${m13}"; CSDL ma_san_pham_ghim="${live(940405).ma_san_pham_ghim}"`, 'evidence/g4_uc331_03.png');
  // ===== 33.1-04 chua phan cong (940403)
  const r403 = await p.goto('http://localhost:8090/index.php?r=live_studio&id=940403', { waitUntil: 'domcontentloaded' }); const t403 = clean(await p.innerText('body'));
  await studio(940401); const tok = await csrf();
  const a4 = await api('admin_live_pin_product', { csrf: tok, live_id: '940403', product_id: '940102', gia_uu_dai_live: '199000', so_luong_kho_deal: '5', duration_minutes: '10', ajax: '1' });
  rec('TC-UC33.1-04', a4.j && a4.j.message === 'Bạn chưa được phân công quản lý sản phẩm của phiên này.' && !live(940403).ma_san_pham_ghim ? 'Đạt' : 'Không đạt', `Nhân viên chưa được gán quyền pin của phiên 940403: mở Studio phiên này trả HTTP ${r403.status()} với nội dung "${t403.slice(0, 80)}" (không vào được tab Sản phẩm); gọi thẳng admin_live_pin_product: HTTP ${a4.s}, thông báo "${a4.j && a4.j.message}"; CSDL ma_san_pham_ghim="${live(940403).ma_san_pham_ghim}"`, '');
  // ===== 33.1-05 phien ket thuc (940402)
  const r402 = await studio(940402); const ended = clean(await p.innerText('body')).slice(0, 120); await L.shot(p, 'g4_uc331_05');
  let a5; if (/live_studio/.test(p.url()) && (await p.locator('#studioDealsTableBody').count())) { await studio(940402); }
  const tok2 = await csrf();
  a5 = await p.evaluate(async (tok) => { const r = await fetch('/index.php?r=admin_live_pin_product', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ csrf: tok, live_id: '940402', product_id: '940102', gia_uu_dai_live: '199000', so_luong_kho_deal: '5', duration_minutes: '10', ajax: '1' }), credentials: 'same-origin' }); return { s: r.status, t: (await r.text()).slice(0, 300) }; }, tok2);
  rec('TC-UC33.1-05', /Phiên LiveStream này đã KẾT THÚC\. Không thể ghim sản phẩm mới!/.test(a5.t) && !live(940402).ma_san_pham_ghim ? 'Đạt' : 'Không đạt', `Phiên 940402 trạng thái ended: Studio phản hồi HTTP ${r402}, nội dung "${ended}"; gửi ghim: HTTP ${a5.s}, phản hồi ${a5.t}; CSDL ma_san_pham_ghim="${live(940402).ma_san_pham_ghim}"`, 'evidence/g4_uc331_05.png');
  // ===== 33.1-06 loi luu + 33.2-05 + 33.3-04 (940404 co marker)
  await studio(940404); valid(`{g4_fail:{$ne:'G4-FAIL'}}`); let m16, m25, m34, l16, l25, l34;
  try {
    await p.locator('#studioDealsTableBody button:has-text("Ghim")').first().click(); await p.waitForTimeout(2200); m16 = await alertTxt(p); l16 = live(940404);
    await addUI(p, 'G4 Serum B5', 199000, 20, 15); m25 = await alertTxt(p); l25 = live(940404);
    s.dialogAction = 'accept'; await p.locator('#studioDealsTableBody button[aria-label]').first().click(); await p.waitForTimeout(2200); m34 = await alertTxt(p); l34 = live(940404);
  } finally { valid('{}'); }
  await L.shot(p, 'g4_uc33_fail');
  rec('TC-UC33.1-06', m16 === 'Không thể chọn sản phẩm' && !l16.ma_san_pham_ghim ? 'Đạt' : 'Không đạt', `Validator tạm trên phien_live (chặn bản ghi g4_fail, đã gỡ), bấm Ghim: thông báo Studio "${m16}"; CSDL ma_san_pham_ghim="${l16 && l16.ma_san_pham_ghim}"`, 'evidence/g4_uc33_fail.png');
  rec('TC-UC33.2-05', /Không thể thêm sản phẩm./.test(m25) && l25.danh_sach_deal.length === 1 ? 'Đạt' : 'Không đạt', `Cùng validator tạm, bấm "Thêm vào Live": thông báo Studio "${m25}"; số deal trong CSDL=${l25 && l25.danh_sach_deal.length} (không thêm)`, '');
  rec('TC-UC33.3-04', m34 === 'Không thể xóa deal.' && l34.danh_sach_deal.length === 1 ? 'Đạt' : 'Không đạt', `Cùng validator tạm, bấm biểu tượng gỡ deal, xác nhận (hộp thoại "${s.lastDialog && s.lastDialog.message}"): thông báo Studio "${m34}"; số deal trong CSDL=${l34 && l34.danh_sach_deal.length} (giữ nguyên)`, '');
  // ===== 33.2-02
  await studio(940401); const tok3 = await csrf(); const btnDis = await p.$eval('#btnAddDeal', e => e.disabled);
  const a22 = await api('admin_live_add_deal', { csrf: tok3, live_id: '940401', product_id: '', gia_uu_dai_live: '0', so_luong_kho_deal: '0', ajax: '1' });
  rec('TC-UC33.2-02', a22.j && a22.j.message === 'Hãy chọn sản phẩm, nhập giá Live và số lượng bán hợp lệ.' ? 'Đạt' : 'Không đạt', `Chưa chọn sản phẩm, SL 0: trên giao diện nút "Thêm vào Live" bị vô hiệu (disabled=${btnDis}); gửi thẳng máy chủ: HTTP ${a22.s}, thông báo "${a22.j && a22.j.message}"`, '');
  // 33.2-03
  const a23 = await api('admin_live_add_deal', { csrf: tok3, live_id: '940403', product_id: '940102', gia_uu_dai_live: '199000', so_luong_kho_deal: '5', ajax: '1' });
  rec('TC-UC33.2-03', a23.j && a23.j.message === 'Bạn chưa được phân công quản lý sản phẩm của phiên này.' && live(940403).danh_sach_deal.length === 0 ? 'Đạt' : 'Không đạt', `Thêm deal vào phiên 940403 chưa được phân công: HTTP ${a23.s}, thông báo "${a23.j && a23.j.message}"; số deal trong CSDL=${live(940403).danh_sach_deal.length}`, '');
  // 33.2-04 ton kho 5, nhap 20 qua UI
  await addUI(p, 'G4 Serum kho thap', 199000, 20, 15); const m24 = await alertTxt(p); const n24 = live(940401).danh_sach_deal.length;
  const a24 = await api('admin_live_add_deal', { csrf: tok3, live_id: '940401', product_id: '940103', gia_uu_dai_live: '199000', so_luong_kho_deal: '20', ajax: '1' }); const maxAttr = 5, nat = ''; await L.shot(p, 'g4_uc332_04');
  rec('TC-UC33.2-04', m24 === 'Sản phẩm không còn bán hoặc số lượng Live vượt tồn kho hiện tại.' && n24 === 1 && live(940401).danh_sach_deal.length === 1 ? 'Đạt' : 'Không đạt', `Dữ liệu: sản phẩm tồn kho 5, nhập SL 20 trên giao diện Studio: thông báo "${m24}"; gọi trực tiếp máy chủ: "${a24.j && a24.j.message}" (HTTP ${a24.s}); số deal CSDL=${live(940401).danh_sach_deal.length} (không thêm)`, 'evidence/g4_uc332_04.png');
  // ===== 33.3
  await studio(940401); s.dialogAction = 'dismiss'; s.lastDialog = null; await p.locator('#studioDealsTableBody button[aria-label]').first().click(); await p.waitForTimeout(1200);
  const dlg = s.lastDialog; const n2 = live(940401).danh_sach_deal.length;
  rec('TC-UC33.3-02', dlg && dlg.message === 'Xóa deal này khỏi phiên?' && n2 === 1 ? 'Đạt' : 'Không đạt', `Bấm biểu tượng gỡ: hộp xác nhận "${dlg && dlg.message}", chọn Hủy: số deal CSDL=${n2}`, '');
  const a33 = await api('admin_live_delete_deal', { csrf: tok3, live_id: '940403', deal_id: 'x', ajax: '1' });
  rec('TC-UC33.3-03', a33.j && a33.j.message === 'Bạn chưa được phân công quản lý sản phẩm của phiên này.' ? 'Đạt' : 'Không đạt', `Xóa deal ở phiên 940403 chưa được phân công: HTTP ${a33.s}, thông báo "${a33.j && a33.j.message}"; deal ở phiên của mình giữ nguyên=${live(940401).danh_sach_deal.length}`, '');
  s.dialogAction = 'accept'; await p.locator('#studioDealsTableBody button[aria-label]').first().click(); await p.waitForTimeout(2500);
  const left = await p.locator('#studioDealsTableBody tr').allInnerTexts(); const n3 = live(940401).danh_sach_deal.length; await L.shot(p, 'g4_uc333_01');
  rec('TC-UC33.3-01', n3 === 0 && /Chưa có sản phẩm trong phiên/.test(left.join(' ')) ? 'Đạt' : 'Không đạt', `Bấm biểu tượng gỡ, xác nhận "Xóa deal này khỏi phiên?" và đồng ý: số deal CSDL=${n3}; bảng sản phẩm hiển thị "${clean(left.join(' ')).slice(0, 100)}"; Studio không hiện thông báo thành công (alert="${await alertTxt(p)}")`, 'evidence/g4_uc333_01.png');
  console.log('validator', JSON.stringify(L.mongo(`db.getCollectionInfos({name:'phien_live'})[0].options`)));
  await s.browser.close();
})().catch(e => { console.error(e); try { valid('{}'); } catch (_) {} process.exit(1); });
