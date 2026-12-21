const X = require('./g5uc35lib.cjs');
const { L, rec, mongo, session, fill, q, stripPopups, EM, NAME, SEM, SNAME, custForm, staffForm, openUsers, openEdit, saveCustomer, saveStaff, show, failOn, failOff } = X;

(async () => {
  const { browser, page } = await session();
  try {
    const lan = mongo(`db.khach_hang.findOne({email:${q(EM)}},{ma_kh:1}).ma_kh`);
    const nv = mongo(`db.nhan_vien.findOne({email:${q(SEM)}},{ma_nv:1}).ma_nv`);
    const hash0 = mongo(`db.nguoidung.findOne({email:${q(EM)}},{mat_khau:1}).mat_khau`);
    // ===== UC35.2-01
    await openEdit(page, 'customer', lan);
    const pre = await custForm(page).evaluate((f) => ({ ten: f.ho_ten.value, em: f.email.value, mk: f.mat_khau.value }));
    await L.shot(page, 'g5_UC35.2-01_form');
    let r = await X.saveCustomer(page, { so_dien_thoai: '0912345678', mat_khau: '' }, { edit: lan });
    const kh = mongo(`db.khach_hang.findOne({ma_kh:${lan}},{so_dien_thoai:1})`);
    const hash1 = mongo(`db.nguoidung.findOne({email:${q(EM)}},{mat_khau:1}).mat_khau`);
    const listTxt = await page.evaluate(() => document.body.innerText);
    let rs = await saveStaff(page, { so_dien_thoai: '0911111111', mat_khau: '' }, { edit: nv });
    const nvd = mongo(`db.nhan_vien.findOne({ma_nv:${nv}},{so_dien_thoai:1,mat_khau:1})`);
    const nvHashOk = !!nvd.mat_khau;
    await L.shot(page, 'g5_UC35.2-01');
    rec('TC-UC35.2-01', r.flash?.text === 'Đã lưu khách hàng.' && kh.so_dien_thoai === '0912345678' && hash0 === hash1 && rs.flash?.text === 'Đã lưu thông tin nhân viên.' && nvd.so_dien_thoai === '0911111111' && nvHashOk && pre.ten === NAME && pre.em === EM && pre.mk === '' ? 'Đạt' : 'Không đạt',
      `Bam Sua khach hang ma ${lan}: form dien san ten="${pre.ten}", email="${pre.em}", mat khau de trong=${pre.mk === ''}. Doi SDT 0912345678, de trong mat khau: ${show(r)}; CSDL so_dien_thoai=${kh.so_dien_thoai}; hash mat khau khong doi=${hash0 === hash1}; SDT hien tren danh sach=${listTxt.includes('0912345678')}. Sua nhan vien ma ${nv} doi SDT 0911111111: ${show(rs)}; CSDL=${nvd.so_dien_thoai}, mat khau con nguyen=${nvHashOk}. (Dung khach hang G5 tu tao thay cho ma 21.)`, 'evidence/g5_UC35.2-01.png');

    // ===== 02
    await openEdit(page, 'customer', lan);
    await custForm(page).locator('[name=so_dien_thoai]').fill('0999999999');
    await L.go(page, 'admin_dashboard');
    const k2 = mongo(`db.khach_hang.findOne({ma_kh:${lan}},{so_dien_thoai:1}).so_dien_thoai`);
    rec('TC-UC35.2-02', k2 === '0912345678' ? 'Đạt' : 'Không đạt', `Sua SDT thanh 0999999999 roi chuyen trang khong Luu: CSDL so_dien_thoai van = ${k2}.`);

    // ===== 03..07
    let a = await saveCustomer(page, { ho_ten: '' }, { edit: lan });
    let b = await saveCustomer(page, { ho_ten: '' }, { edit: lan, bypass: true });
    await L.shot(page, 'g5_UC35.2-03');
    rec('TC-UC35.2-03', b.flash?.text === 'Vui lòng nhập họ tên khách hàng.' && mongo(`db.khach_hang.findOne({ma_kh:${lan}},{ho_ten:1}).ho_ten`) === NAME ? 'Đạt' : 'Không đạt', `Xoa trong Ho ten khach hang: giao dien bi chan (HTML5 ${JSON.stringify(a.native)}); vuot client: ${show(b)}; ho_ten trong CSDL giu nguyen.`, 'evidence/g5_UC35.2-03.png');

    a = await saveCustomer(page, { email: 'lan.com' }, { edit: lan });
    b = await saveCustomer(page, { email: 'lan.com' }, { edit: lan, bypass: true });
    rec('TC-UC35.2-04', b.flash?.text === 'Email khách hàng không hợp lệ.' && mongo(`db.khach_hang.findOne({ma_kh:${lan}},{email:1}).email`) === EM ? 'Đạt' : 'Không đạt', `Doi email thanh "lan.com": giao dien bi chan (HTML5 ${JSON.stringify(a.native)}); vuot client: ${show(b)}; email trong CSDL giu nguyen.`);

    a = await saveCustomer(page, { mat_khau: '12345' }, { edit: lan });
    b = await saveCustomer(page, { mat_khau: '12345' }, { edit: lan, bypass: true });
    const h2 = mongo(`db.nguoidung.findOne({email:${q(EM)}},{mat_khau:1}).mat_khau`);
    rec('TC-UC35.2-05', b.flash?.text === 'Mật khẩu phải có ít nhất 8 ký tự.' && h2 === hash0 ? 'Đạt' : 'Không đạt', `Mat khau moi "12345": giao dien bi chan boi minlength (${JSON.stringify(a.native)}); vuot client: ${show(b)}; hash mat khau khong doi=${h2 === hash0}.`);

    a = await saveCustomer(page, { email: 'kh.g5a@example.com' }, { edit: lan });
    b = await saveCustomer(page, { email: 'nv.g5@example.com' }, { edit: lan });
    await L.shot(page, 'g5_UC35.2-06');
    rec('TC-UC35.2-06', /Email này đã thuộc khách hàng #\d+/.test(a.flash?.text || '') && b.flash?.text === 'Email này đang được dùng cho tài khoản nhân viên.' && mongo(`db.khach_hang.findOne({ma_kh:${lan}},{email:1}).email`) === EM ? 'Đạt' : 'Không đạt', `Doi email thanh email khach khac: ${show(a)}. Doi thanh email nhan vien: ${show(b)}. Email CSDL giu nguyen.`, 'evidence/g5_UC35.2-06.png');

    a = await saveStaff(page, { email: 'nv.g5@example.com' }, { edit: nv });
    await L.shot(page, 'g5_UC35.2-07');
    rec('TC-UC35.2-07', a.flash?.text === 'Email nhân viên đã tồn tại. Vui lòng dùng email khác.' ? 'Đạt' : 'Không đạt', `Sua nhan vien G5 sang email nhan vien khac (nv.g5@example.com): ${show(a)}.`, 'evidence/g5_UC35.2-07.png');

    // ===== 08 / 09
    failOn('nhan_vien');
    try { a = await saveStaff(page, { ho_ten: 'G5-FAIL' }, { edit: nv }); } finally { failOff('nhan_vien'); }
    rec('TC-UC35.2-08', a.flash?.text === 'Không thể lưu nhân viên lúc này.' && mongo(`db.nhan_vien.findOne({ma_nv:${nv}},{ho_ten:1}).ho_ten`) === SNAME ? 'Đạt' : 'Không đạt', `Gia lap loi ghi (validator tam tren nhan_vien, da go) khi sua nhan vien: ${show(a)}; ho_ten CSDL giu nguyen.`);
    failOn('khach_hang');
    try { a = await saveCustomer(page, { ho_ten: 'G5-FAIL' }, { edit: lan }); } finally { failOff('khach_hang'); }
    rec('TC-UC35.2-09', a.flash?.type === 'error' && a.flash.text && mongo(`db.khach_hang.findOne({ma_kh:${lan}},{ho_ten:1}).ho_ten`) === NAME ? 'Đạt' : 'Không đạt', `Gia lap loi ghi (validator tam tren khach_hang, da go) khi sua khach hang: ${show(a)}; ho_ten CSDL giu nguyen. (Ly do cu the do he thong tra ve, spec cho phep.)`);
  } finally {
    for (const c of ['nhan_vien', 'khach_hang']) { try { failOff(c); } catch (e) {} }
    await browser.close();
  }
})().catch((e) => { console.error('LOI SCRIPT', e); process.exit(1); });
