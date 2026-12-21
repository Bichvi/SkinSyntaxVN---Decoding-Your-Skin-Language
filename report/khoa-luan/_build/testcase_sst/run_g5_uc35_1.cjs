const X = require('./g5uc35lib.cjs');
const { L, rec, mongo, session, fill, q, stripPopups, EM, NAME, SEM, SNAME, custForm, staffForm, openUsers, saveCustomer, saveStaff, show, failOn, failOff } = X;

(async () => {
  mongo(`(db.khach_hang.deleteMany({email:/^g5\\.(lan|orphan|roibm|kh)/}), db.nguoidung.deleteMany({email:/^g5\\.(lan|orphan|roibm|kh)/}), db.nhan_vien.deleteMany({email:/^g5\\.nv/}), 1)`);
  const { browser, page } = await session();
  try {
    // ===== 01 luong chinh
    let r = await saveCustomer(page, { ho_ten: NAME, email: EM, so_dien_thoai: '0901234567', gioi_tinh: 'Nữ', nam_sinh: '1995', dia_chi: '12 Nguyen Van Bao, Go Vap', mat_khau: 'Abcd@1234' });
    const khDoc = mongo(`db.khach_hang.findOne({email:${q(EM)}},{ma_kh:1,ho_ten:1,so_dien_thoai:1})`);
    const ndDoc = mongo(`db.nguoidung.findOne({email:${q(EM)}},{id:1,ho_ten:1})`);
    const listHas = (await page.evaluate(() => document.body.innerText)).includes(NAME);
    await L.shot(page, 'g5_UC35.1-01_customer');
    const r2 = await saveStaff(page, { ho_ten: SNAME, email: SEM, so_dien_thoai: '0907654321', mat_khau: 'Abcd@1234', ma_vai_tro: '2', trang_thai: 'active' });
    const nvDoc = mongo(`db.nhan_vien.findOne({email:${q(SEM)}},{ma_nv:1,ho_ten:1,ma_vai_tro:1,trang_thai:1})`);
    const listHas2 = (await page.evaluate(() => document.body.innerText)).includes(SNAME);
    await L.shot(page, 'g5_UC35.1-01_staff');
    const s2 = await session(EM); const loginUrl = s2.loginRes.url; const loginOk = !/dangnhap/.test(loginUrl); await s2.browser.close();
    const ok1 = r.flash?.text === 'Đã lưu khách hàng.' && khDoc && ndDoc && listHas && r2.flash?.text === 'Đã lưu thông tin nhân viên.' && nvDoc && listHas2 && loginOk;
    rec('TC-UC35.1-01', ok1 ? 'Đạt' : 'Không đạt', `Khach hang (G5 Nguyen Lan): ${show(r)}; CSDL khach_hang ma_kh=${khDoc?.ma_kh}, nguoidung id=${ndDoc?.id}; danh sach hien thi ten=${listHas}; dang nhap bang tai khoan moi -> ${loginUrl}. Nhan vien: ${show(r2)}; CSDL nhan_vien ma_nv=${nvDoc?.ma_nv}, ma_vai_tro=${nvDoc?.ma_vai_tro}, trang_thai=${nvDoc?.trang_thai}; danh sach hien thi=${listHas2}. (Dung email g5.lan.nguyen@example.com thay lan.nguyen@example.com de tranh dung do nhom khac.)`, 'evidence/g5_UC35.1-01_customer.png');

    // ===== 02
    await openUsers(page);
    await fill(custForm(page), { ho_ten: 'G5 Rời Biểu Mẫu', email: 'g5.roibm@example.com', mat_khau: 'Abcd@1234' });
    await L.go(page, 'admin_dashboard');
    const stay = mongo(`({kh:db.khach_hang.countDocuments({email:'g5.roibm@example.com'}), nd:db.nguoidung.countDocuments({email:'g5.roibm@example.com'})})`);
    await L.go(page, 'admin_users'); const formEmpty = await custForm(page).locator('[name=ho_ten]').inputValue();
    rec('TC-UC35.1-02', stay.kh === 0 && stay.nd === 0 && formEmpty === '' ? 'Đạt' : 'Không đạt', `Nhap ho ten/email/mat khau vao form khach hang roi chuyen sang trang admin_dashboard, khong bam Luu: khach_hang voi email g5.roibm=${stay.kh}, nguoidung=${stay.nd}; quay lai trang Khach hang & nhan vien thi o Ho ten rong=${formEmpty === ''}.`);

    // ===== 03
    let a = await saveStaff(page, { ho_ten: '', email: 'g5.nv.trong@example.com', mat_khau: 'Abcd@1234', ma_vai_tro: '2' });
    let b = await saveStaff(page, { ho_ten: '', email: 'g5.nv.trong@example.com', mat_khau: 'Abcd@1234', ma_vai_tro: '2' }, { bypass: true });
    let c = await saveCustomer(page, { ho_ten: '', email: 'g5.kh.trong@example.com', mat_khau: 'Abcd@1234' }, { bypass: true });
    const created = mongo(`db.nhan_vien.countDocuments({email:'g5.nv.trong@example.com'})+db.khach_hang.countDocuments({email:'g5.kh.trong@example.com'})`);
    await L.shot(page, 'g5_UC35.1-03');
    const ok3 = b.flash?.text === 'Vui lòng nhập đầy đủ họ tên, email và vai trò.' && c.flash?.text === 'Vui lòng nhập họ tên khách hàng.' && created === 0;
    rec('TC-UC35.1-03', ok3 ? 'Đạt' : 'Không đạt', `Bieu mau nhan vien, Ho ten rong: bam Luu tren giao dien bi trinh duyet chan (HTML5 ${JSON.stringify(a.native)}); vuot kiem tra client thi may chu tra ${show(b)}. Bieu mau khach hang, Ho ten rong (vuot client): ${show(c)}. So tai khoan bi tao nham=${created}.`, 'evidence/g5_UC35.1-03.png');

    // ===== 04
    a = await saveCustomer(page, { ho_ten: 'G5 Sai Email', email: 'lan.com', mat_khau: 'Abcd@1234' });
    b = await saveCustomer(page, { ho_ten: 'G5 Sai Email', email: 'lan.com', mat_khau: 'Abcd@1234' }, { bypass: true });
    await L.shot(page, 'g5_UC35.1-04');
    rec('TC-UC35.1-04', b.flash?.text === 'Email khách hàng không hợp lệ.' && mongo(`db.khach_hang.countDocuments({ho_ten:'G5 Sai Email'})`) === 0 ? 'Đạt' : 'Không đạt', `Email "lan.com": giao dien bi trinh duyet chan (HTML5 type=email: ${JSON.stringify(a.native)}); vuot kiem tra client: ${show(b)}; khong tao ban ghi.`, 'evidence/g5_UC35.1-04.png');

    // ===== 05
    a = await saveCustomer(page, { ho_ten: 'G5 Mat Khau Ngan', email: 'g5.kh.mkngan@example.com', mat_khau: '12345' });
    b = await saveCustomer(page, { ho_ten: 'G5 Mat Khau Ngan', email: 'g5.kh.mkngan@example.com', mat_khau: '12345' }, { bypass: true });
    c = await saveStaff(page, { ho_ten: 'G5 NV Khong MK', email: 'g5.nv.khongmk@example.com', mat_khau: '', ma_vai_tro: '2' }, { bypass: true });
    const d5 = mongo(`db.khach_hang.countDocuments({email:'g5.kh.mkngan@example.com'})+db.nhan_vien.countDocuments({email:'g5.nv.khongmk@example.com'})`);
    await L.shot(page, 'g5_UC35.1-05');
    rec('TC-UC35.1-05', b.flash?.text === 'Mật khẩu phải có ít nhất 8 ký tự.' && c.flash?.text === 'Vui lòng nhập mật khẩu khi tạo nhân viên mới.' && d5 === 0 ? 'Đạt' : 'Không đạt', `Mat khau khach hang "12345": giao dien bi chan boi minlength=8 (${JSON.stringify(a.native)}); vuot client: ${show(b)}. Nhan vien khong nhap mat khau (vuot client): ${show(c)}. So ban ghi tao nham=${d5}.`, 'evidence/g5_UC35.1-05.png');

    // ===== 06
    mongo(`db.nguoidung.insertOne({id:NumberInt(990901),ho_ten:'G5 Orphan',email:'g5.orphan@example.com',mat_khau:'x',created_at:new Date()})`);
    a = await saveCustomer(page, { ho_ten: 'G5 Trung Email', email: 'kh.g5a@example.com', mat_khau: 'Abcd@1234' });
    b = await saveCustomer(page, { ho_ten: 'G5 Trung Email', email: 'g5.orphan@example.com', mat_khau: 'Abcd@1234' });
    c = await saveCustomer(page, { ho_ten: 'G5 Trung Email', email: 'nv.g5@example.com', mat_khau: 'Abcd@1234' });
    await L.shot(page, 'g5_UC35.1-06');
    const okk = a.flash?.type === 'error' && /Email này đã thuộc khách hàng #\d+/.test(a.flash.text) && b.flash?.text === 'Email này đã có tài khoản đăng nhập.' && c.flash?.text === 'Email này đang được dùng cho tài khoản nhân viên.';
    rec('TC-UC35.1-06', okk ? 'Đạt' : 'Không đạt', `Email da co ho so khach hang (kh.g5a): ${show(a)}. Email chi co trong nguoidung: ${show(b)}. Email cua nhan vien: ${show(c)}.`, 'evidence/g5_UC35.1-06.png');

    // ===== 07
    a = await saveStaff(page, { ho_ten: 'G5 NV Trung', email: SEM, mat_khau: 'Abcd@1234', ma_vai_tro: '2' });
    await L.shot(page, 'g5_UC35.1-07');
    rec('TC-UC35.1-07', a.flash?.text === 'Email nhân viên đã tồn tại. Vui lòng dùng email khác.' ? 'Đạt' : 'Không đạt', `Them nhan vien voi email da co (${SEM}): ${show(a)}.`, 'evidence/g5_UC35.1-07.png');

    // ===== 08 / 09
    failOn('nhan_vien');
    try { a = await saveStaff(page, { ho_ten: 'G5-FAIL', email: 'g5.nv.fail@example.com', mat_khau: 'Abcd@1234', ma_vai_tro: '2' }); } finally { failOff('nhan_vien'); }
    await L.shot(page, 'g5_UC35.1-08');
    const left8 = mongo(`db.nhan_vien.countDocuments({email:'g5.nv.fail@example.com'})`);
    rec('TC-UC35.1-08', a.flash?.text === 'Không thể lưu nhân viên lúc này.' && left8 === 0 ? 'Đạt' : 'Không đạt', `Gia lap loi ghi (validator tam tren nhan_vien, da go ngay sau do): ${show(a)}; ban ghi duoc tao=${left8}.`, 'evidence/g5_UC35.1-08.png');
    failOn('khach_hang');
    try { a = await saveCustomer(page, { ho_ten: 'G5-FAIL', email: 'g5.kh.fail@example.com', mat_khau: 'Abcd@1234' }); } finally { failOff('khach_hang'); }
    await L.shot(page, 'g5_UC35.1-09');
    const left9 = mongo(`db.khach_hang.countDocuments({email:'g5.kh.fail@example.com'})`);
    rec('TC-UC35.1-09', a.flash?.type === 'error' && left9 === 0 && a.flash.text ? 'Đạt' : 'Không đạt', `Gia lap loi ghi (validator tam tren khach_hang, da go): ${show(a)}; ban ghi duoc tao=${left9}. Noi dung la ly do loi do he thong tra ve (spec cho phep).`, 'evidence/g5_UC35.1-09.png');
  } finally {
    for (const c of ['nhan_vien', 'khach_hang']) { try { failOff(c); } catch (e) {} }
    await browser.close();
  }
})().catch((e) => { console.error('LOI SCRIPT', e); process.exit(1); });
