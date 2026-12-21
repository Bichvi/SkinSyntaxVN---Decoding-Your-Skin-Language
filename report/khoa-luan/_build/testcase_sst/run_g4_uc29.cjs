const { L, as, flash, rec, clean } = require('./g4h.cjs');
const NAME = 'G4 Sữa rửa mặt dịu nhẹ CeraV';
const prod = (n) => L.mongo(`db.san_pham.findOne({ten_san_pham:${JSON.stringify(n)}},{ma_san_pham:1,gia_ban:1,gia_thi_truong:1,loai_da:1,trang_thai:1,ma_danh_muc:1,thuong_hieu:1,link_hinh_anh:1})`);
const cnt = (n) => L.mongo(`db.san_pham.countDocuments({ten_san_pham:${JSON.stringify(n)}})`);
const valid = (js) => L.mongo(`db.runCommand({collMod:'san_pham',validator:${js}})`);
(async () => {
  L.mongo(`db.san_pham.deleteMany({ten_san_pham:/^G4 S/})`); L.mongo(`db.san_pham.deleteMany({ten_san_pham:"G4-FAIL"})`);
  const s = await as('nv.g4@example.com'); const p = s.page;
  const fillNew = async (o) => {
    await L.go(p, 'staff_product_create'); await p.waitForTimeout(500);
    if (o.ten !== undefined) await p.fill('input[name=ten_san_pham]', o.ten);
    await p.fill('input[name=ten_thuong_hieu_input]', 'CeraV');
    await p.fill('input[name=ten_danh_muc_input]', 'Xịt Khoáng (#30)'); await p.evaluate(() => { document.querySelector('input[name=ma_danh_muc]').value = '30'; });
    await p.fill('input[name=gia_ban]', o.gia_ban ?? '250000'); await p.fill('input[name=gia_thi_truong]', o.gtt ?? '300000');
    await p.fill('input[name=loai_da]', 'Da nhạy cảm');
  };
  const submitNew = async () => { await p.evaluate(() => { document.querySelector('form[method=post], form[method=POST]').noValidate = true; }); await Promise.all([p.waitForNavigation(), p.click('button:has-text("Lưu sản phẩm")')]); };
  // form hien thi
  await L.go(p, 'staff_products'); const addBtn = await p.locator('a:has-text("Thêm sản phẩm mới")').count();
  await Promise.all([p.waitForNavigation(), p.click('a:has-text("Thêm sản phẩm mới")')]);
  const labels = clean(await p.locator('form').first().innerText()); const code0 = await p.inputValue('input[name=ma_san_pham]'); const ro = await p.$eval('input[name=ma_san_pham]', e => e.readOnly);
  // 29.1-01
  await fillNew({ ten: NAME });
  await p.fill('textarea[name=mo_ta]', 'G4 mo ta'); await p.fill('textarea[name=thanh_phan_chinh]', 'Ceramide');
  await submitNew(); const f = await flash(p); const d = prod(NAME); await L.shot(p, 'g4_uc291_01');
  const inList = (await p.locator('table').innerText()).includes(NAME) ;
  await L.go(p, 'staff_products', '&q=G4'); const inList2 = (await p.locator('table').innerText()).includes('G4 Sữa');
  rec('TC-UC29.1-01', f.includes('Đã thêm sản phẩm thành công.') && d && Number(d.gia_ban) === 250000 && inList2 ? 'Đạt' : 'Không đạt', `Nút "Thêm sản phẩm mới" có=${addBtn}; form có mã tự sinh "${code0}" (readonly=${ro}); lưu tên "${NAME}", giá 250000, thị trường 300000, loại da Da nhạy cảm: thông báo ${JSON.stringify(f)}, CSDL ma_san_pham=${d && d.ma_san_pham}, gia_ban=${d && d.gia_ban}, gia_thi_truong=${d && d.gia_thi_truong}, loai_da="${d && d.loai_da}", trạng thái=${d && d.trang_thai}; sản phẩm xuất hiện ở danh sách=${inList2}`, 'evidence/g4_uc291_01.png');
  const PID = d && d.ma_san_pham;
  // 02
  await fillNew({ ten: 'G4 Sua khong luu' }); await L.go(p, 'staff_products');
  rec('TC-UC29.1-02', cnt('G4 Sua khong luu') === 0 ? 'Đạt' : 'Không đạt', `Điền biểu mẫu "G4 Sua khong luu" rồi quay lại danh sách không bấm lưu: số sản phẩm trùng tên trong CSDL = ${cnt('G4 Sua khong luu')}`, '');
  // 03
  await fillNew({ ten: '' }); await submitNew(); let al = await flash(p); await L.shot(p, 'g4_uc291_03');
  rec('TC-UC29.1-03', al.includes('Mã sản phẩm và tên sản phẩm là bắt buộc.') ? 'Đạt' : 'Không đạt', `Tên để trống (bỏ kiểm tra required của trình duyệt để gửi lên máy chủ; trình duyệt cũng chặn khi để trống): ${JSON.stringify(al)}; mã tự sinh vẫn "${await p.inputValue('input[name=ma_san_pham]')}"`, 'evidence/g4_uc291_03.png');
  // 04
  await fillNew({ ten: 'G4 Sua gia 0', gia_ban: '0' }); const nativeMsg = await p.$eval('input[name=gia_ban]', e => (e.checkValidity() ? '' : e.validationMessage)); await submitNew(); al = await flash(p); await L.shot(p, 'g4_uc291_04');
  rec('TC-UC29.1-04', al.includes('Giá bán phải lớn hơn 0.') && cnt('G4 Sua gia 0') === 0 ? 'Đạt' : 'Không đạt', `Giá bán 0: trình duyệt chặn trước ("${nativeMsg}"); khi gửi lên máy chủ: ${JSON.stringify(al)}; số bản ghi tạo=${cnt('G4 Sua gia 0')}`, 'evidence/g4_uc291_04.png');
  // 05
  await fillNew({ ten: 'G4 Sua gtt am', gtt: '-5000' }); await submitNew(); al = await flash(p); await L.shot(p, 'g4_uc291_05');
  rec('TC-UC29.1-05', al.includes('Giá thị trường phải lớn hơn 0 nếu được nhập.') && cnt('G4 Sua gtt am') === 0 ? 'Đạt' : 'Không đạt', `Giá thị trường -5000: ${JSON.stringify(al)}; số bản ghi tạo=${cnt('G4 Sua gtt am')}`, 'evidence/g4_uc291_05.png');
  // 06
  await fillNew({ ten: NAME }); await submitNew(); al = await flash(p); await L.shot(p, 'g4_uc291_06');
  rec('TC-UC29.1-06', al.includes('Tên sản phẩm đã tồn tại. Vui lòng nhập tên khác.') && cnt(NAME) === 1 ? 'Đạt' : 'Không đạt', `Nhập lại tên đã có: ${JSON.stringify(al)}; số bản ghi cùng tên=${cnt(NAME)}`, 'evidence/g4_uc291_06.png');
  // 07 validator
  await fillNew({ ten: 'G4-FAIL' }); valid(`{ten_san_pham:{$ne:'G4-FAIL'}}`); let al7;
  try { await submitNew(); al7 = await flash(p); } finally { valid('{}'); }
  await L.shot(p, 'g4_uc291_07');
  rec('TC-UC29.1-07', al7.includes('Không thể thêm sản phẩm. Vui lòng thử lại.') && cnt('G4-FAIL') === 0 ? 'Đạt' : 'Không đạt', `${al7.some(x => /Loi them san pham/.test(x)) ? '[CODE] ' : ''}Gắn validator tạm trên san_pham (chặn tên G4-FAIL, đã gỡ ngay) rồi lưu: thông báo thật ${JSON.stringify(al7)}; số bản ghi tạo=${cnt('G4-FAIL')}. Mong muốn "Không thể thêm sản phẩm. Vui lòng thử lại." nhưng hệ thống hiển thị thông báo lỗi kỹ thuật không dấu kèm chi tiết lỗi CSDL. Nguyên nhân: backend/app/models/SanPham.php adminInsert() setError('Loi them san pham: ' . $e->getMessage()) và QuanTriController::staffProductCreate dùng getLastErrorMessage() thay cho câu mặc định`, 'evidence/g4_uc291_07.png');
  // ===== 29.2
  const edit = async (id) => { await L.go(p, 'staff_product_edit', '&id=' + id); await p.waitForTimeout(400); };
  await L.go(p, 'staff_products', '&q=G4'); await Promise.all([p.waitForNavigation(), p.click(`tr:has-text("${NAME}") a:has-text("Sửa")`)]);
  const ef = clean(await p.locator('form').first().innerText()); const pre = await p.inputValue('input[name=gia_ban]');
  await p.fill('input[name=gia_ban]', '230000');
  await Promise.all([p.waitForNavigation(), p.click('button:has-text("Lưu thay đổi")')]); al = await flash(p); const d2 = prod(NAME);
  rec('TC-UC29.2-01', al.includes('Đã cập nhật thông tin sản phẩm.') && Number(d2.gia_ban) === 230000 ? 'Đạt' : 'Không đạt', `Mở "Sửa" (giá hiện có ${pre}), đổi giá 250000 thành 230000, danh mục lá Xịt Khoáng: thông báo ${JSON.stringify(al)}, CSDL gia_ban=${d2.gia_ban}, ma_danh_muc=${d2.ma_danh_muc}; quay về ${p.url()}`, '');
  await L.go(p, 'staff_product_edit', '&id=99999999'); al = await flash(p);
  rec('TC-UC29.2-02', al.includes('Không tìm thấy sản phẩm.') && /staff_products/.test(p.url()) ? 'Đạt' : 'Không đạt', `Mở sửa sản phẩm id=99999999 (không tồn tại): thông báo ${JSON.stringify(al)}, chuyển về ${p.url()}`, '');
  await edit(PID); await p.fill('input[name=gia_ban]', '111111'); await L.go(p, 'staff_products'); const d3 = prod(NAME);
  rec('TC-UC29.2-03', Number(d3.gia_ban) === 230000 ? 'Đạt' : 'Không đạt', `Sửa giá thành 111111 nhưng quay lại danh sách không lưu: CSDL gia_ban=${d3.gia_ban} (giữ 230000)`, '');
  await edit(PID); await p.evaluate(() => { document.querySelector('input[name=ma_danh_muc]').value = '1001'; document.querySelector('form[method=post], form[method=POST]').noValidate = true; });
  await Promise.all([p.waitForNavigation().catch(() => {}), p.click('button:has-text("Lưu thay đổi")')]); al = await flash(p); const d4 = prod(NAME); await L.shot(p, 'g4_uc292_04');
  rec('TC-UC29.2-04', al.some(x => /danh mục lá|leaf/i.test(x)) && Number(d4.ma_danh_muc) !== 1001 ? 'Đạt' : 'Không đạt', `Chọn danh mục cha 1001 (Chăm Sóc Da Mặt): thông báo ${JSON.stringify(al)}; CSDL ma_danh_muc=${d4.ma_danh_muc} (không đổi); biểu mẫu hiển thị lại (${p.url()}). Mong muốn thông báo "chỉ được gắn vào danh mục lá" bằng tiếng Việt có dấu`, 'evidence/g4_uc292_04.png');
  // 05 validator marker
  L.mongo(`db.san_pham.updateOne({ma_san_pham:${JSON.stringify(PID)}},{$set:{g4_fail:'G4-FAIL'}})`); L.mongo(`db.san_pham.updateOne({ma_san_pham:${PID}},{$set:{g4_fail:'G4-FAIL'}})`);
  await edit(PID); await p.fill('input[name=gia_ban]', '220000'); valid(`{g4_fail:{$ne:'G4-FAIL'}}`); let al5;
  try { await Promise.all([p.waitForNavigation(), p.click('button:has-text("Lưu thay đổi")')]); al5 = await flash(p); } finally { valid('{}'); }
  const d5 = prod(NAME); await L.shot(p, 'g4_uc292_05');
  rec('TC-UC29.2-05', al5.includes('Không thể cập nhật sản phẩm.') && Number(d5.gia_ban) === 230000 ? 'Đạt' : 'Không đạt', `${al5.some(x => /Loi cap nhat/.test(x)) ? '[CODE] ' : ''}Validator tạm trên san_pham (chặn bản ghi có g4_fail, đã gỡ) rồi sửa giá 220000: thông báo thật ${JSON.stringify(al5)}; CSDL gia_ban=${d5.gia_ban}. Mong muốn "Không thể cập nhật sản phẩm." nhưng hệ thống hiện chuỗi lỗi kỹ thuật. Nguyên nhân: SanPham.php adminUpdate() setError('Loi cap nhat san pham: ' . $e->getMessage()) được controller hiển thị`, 'evidence/g4_uc292_05.png');
  // ===== 29.3 xoa
  const row = async () => { await L.go(p, 'staff_products', '&q=G4'); await p.waitForTimeout(400); };
  const delBtn = () => p.locator(`tr:has-text("${NAME}") button:has-text("Xóa")`);
  await row(); s.dialogAction = 'dismiss'; s.lastDialog = null; await delBtn().click(); await p.waitForTimeout(800);
  const dl2 = s.lastDialog; const d6 = prod(NAME);
  rec('TC-UC29.3-02', dl2 && dl2.message === 'Bạn có chắc muốn xóa sản phẩm này không?' && d6.trang_thai === 'active' ? 'Đạt' : 'Không đạt', `Bấm Xóa: hộp thoại "${dl2 && dl2.message}", chọn Hủy: trang_thai CSDL vẫn "${d6.trang_thai}", vẫn ở ${p.url()}`, '');
  // 03 validator (truoc khi xoa that)
  s.dialogAction = 'accept'; await row(); valid(`{g4_fail:{$ne:'G4-FAIL'}}`); let al3;
  try { await Promise.all([p.waitForNavigation(), delBtn().click()]); al3 = await flash(p); } finally { valid('{}'); }
  const d7 = prod(NAME); await L.shot(p, 'g4_uc293_03');
  rec('TC-UC29.3-03', al3.includes('Không thể xóa sản phẩm.') && d7.trang_thai === 'active' ? 'Đạt' : 'Không đạt', `${al3.some(x => /Loi cap nhat/.test(x)) ? '[CODE] ' : ''}Validator tạm chặn ghi bản ghi sản phẩm (đã gỡ), bấm Xóa và đồng ý: thông báo thật ${JSON.stringify(al3)}; trang_thai CSDL="${d7.trang_thai}". Mong muốn "Không thể xóa sản phẩm."; nguyên nhân: SanPham.php updateProductVisibility() setError('Loi cap nhat trang thai san pham: ' . $e->getMessage())`, 'evidence/g4_uc293_03.png');
  // 29.4-03 (cung validator, nut An)
  await row(); valid(`{g4_fail:{$ne:'G4-FAIL'}}`); let al43;
  try { await Promise.all([p.waitForNavigation(), p.click(`tr:has-text("${NAME}") button:has-text("Ẩn")`)]); al43 = await flash(p); } finally { valid('{}'); }
  const d8 = prod(NAME); await L.shot(p, 'g4_uc294_03');
  rec('TC-UC29.4-03', al43.includes('Không thể cập nhật trạng thái sản phẩm.') && d8.trang_thai === 'active' ? 'Đạt' : 'Không đạt', `${al43.some(x => /Loi cap nhat/.test(x)) ? '[CODE] ' : ''}Validator tạm chặn ghi (đã gỡ), bấm Ẩn: thông báo thật ${JSON.stringify(al43)}; trang_thai CSDL="${d8.trang_thai}". Mong muốn "Không thể cập nhật trạng thái sản phẩm."; nguyên nhân: SanPham.php updateProductVisibility() setError('Loi cap nhat trang thai san pham: ' . $e->getMessage())`, 'evidence/g4_uc294_03.png');
  L.mongo(`db.san_pham.updateMany({ten_san_pham:${JSON.stringify(NAME)}},{$unset:{g4_fail:1}})`);
  // 29.4-01 An (voi bo loc q=G4)
  await row(); await Promise.all([p.waitForNavigation(), p.click(`tr:has-text("${NAME}") button:has-text("Ẩn")`)]); al = await flash(p); const d9 = prod(NAME); const urlAfter = p.url();
  const g = await s.ctx.browser().newContext(); const gp = await g.newPage(); await gp.goto(`http://localhost:8090/index.php?r=chitiet&id=${PID}`, { waitUntil: 'domcontentloaded' }); const gt = clean(await gp.innerText('body')).slice(0, 150); const gstatus = gp.url();
  await gp.goto(`http://localhost:8090/index.php?r=timkiem&q=${encodeURIComponent('G4 Sữa rửa mặt dịu nhẹ CeraV')}`, { waitUntil: 'domcontentloaded' }); const st2 = (await gp.innerText('body')).includes('G4 Sữa rửa mặt');
  const keep = prod(NAME); await L.shot(p, 'g4_uc294_01');
  rec('TC-UC29.4-01', al.includes('Đã cập nhật trạng thái hiển thị sản phẩm.') && d9.trang_thai === 'inactive' && /q=G4/.test(urlAfter) && !st2 ? 'Đạt' : 'Không đạt', `Bấm Ẩn: thông báo ${JSON.stringify(al)}; CSDL trang_thai="${d9.trang_thai}", giá giữ ${keep.gia_ban}; quay lại ${urlAfter} (giữ bộ lọc q=G4); khách xem trang sản phẩm: "${gt}"; trang tìm kiếm của khách có sản phẩm=${st2}`, 'evidence/g4_uc294_01.png');
  // 29.4-02 Hien
  await Promise.all([p.waitForNavigation(), p.click(`tr:has-text("${NAME}") button:has-text("Hiện")`)]); al = await flash(p); const d10 = prod(NAME);
  rec('TC-UC29.4-02', al.includes('Đã cập nhật trạng thái hiển thị sản phẩm.') && d10.trang_thai === 'active' ? 'Đạt' : 'Không đạt', `Sản phẩm đang ẩn, bấm Hiện: thông báo ${JSON.stringify(al)}; CSDL trang_thai="${d10.trang_thai}"`, '');
  // 29.3-01 xoa that
  await row(); s.dialogAction = 'accept'; s.lastDialog = null; await Promise.all([p.waitForNavigation(), delBtn().click()]); al = await flash(p); const d11 = prod(NAME); const dlg = s.lastDialog; await L.shot(p, 'g4_uc293_01');
  const orderKept = L.mongo('db.hoa_don.countDocuments({ma_g4:true})');
  rec('TC-UC29.3-01', al.includes('Đã xóa sản phẩm.') && d11 && d11.trang_thai === 'inactive' && dlg.message === 'Bạn có chắc muốn xóa sản phẩm này không?' ? 'Đạt' : 'Không đạt', `Bấm Xóa: hộp thoại "${dlg && dlg.message}", đồng ý: thông báo ${JSON.stringify(al)}; CSDL vẫn còn bản ghi, trang_thai="${d11 && d11.trang_thai}" (xóa mềm); dữ liệu đơn hàng g4 vẫn còn ${orderKept}`, 'evidence/g4_uc293_01.png');
  console.log('validator', JSON.stringify(L.mongo(`db.getCollectionInfos({name:'san_pham'})[0].options`)));
  await s.browser.close();
})().catch(e => { console.error(e); try { valid('{}'); } catch (_) {} process.exit(1); });
