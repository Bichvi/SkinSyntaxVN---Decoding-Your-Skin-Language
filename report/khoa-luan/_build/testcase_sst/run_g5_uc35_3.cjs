const X = require('./g5uc35lib.cjs');
const { L, rec, mongo, session, flashMsg, clickWait, q, stripPopups, EM, SEM, show } = X;

async function clickRowForm(page, action, id, mode = 'accept') {
  await L.go(page, 'admin_users'); await stripPopups(page);
  page.dialogs.length = 0; page.dialogMode = mode;
  const f = page.locator(`form[action*="${action}"]:has(input[value="${id}"])`).first();
  const n = await f.count();
  if (!n) return { missing: true, dialogs: [] };
  const nav = page.waitForNavigation({ timeout: 8000, waitUntil: 'domcontentloaded' }).then(() => true).catch(() => false);
  await f.locator('button[type=submit]').click();
  const navigated = await nav;
  if (navigated) await stripPopups(page);
  return { navigated, flash: navigated ? await flashMsg(page) : null, dialogs: [...page.dialogs] };
}
const sh = (r) => r.missing ? 'khong co nut tren giao dien' : `hop thoai="${r.dialogs.join('|')}"; ${r.flash ? `"${r.flash.text}" (${r.flash.type})` : 'khong chuyen trang'}`;

(async () => {
  const { browser, page } = await session();
  try {
    const lan = mongo(`db.khach_hang.findOne({email:${q(EM)}},{ma_kh:1}).ma_kh`);
    const nv = mongo(`db.nhan_vien.findOne({email:${q(SEM)}},{ma_nv:1}).ma_nv`);
    // spare customer for cancel test
    mongo(`(db.khach_hang.deleteMany({ho_ten:'G5 KH Huy Xoa'}), db.khach_hang.insertOne({ma_kh:NumberInt(900390),ho_ten:'G5 KH Huy Xoa',email:null,created_at:new Date()}), 1)`);
    // ===== 02
    let r = await clickRowForm(page, 'admin_customer_delete', 900390, 'dismiss');
    const still = mongo(`db.khach_hang.countDocuments({ma_kh:900390})`);
    rec('TC-UC35.3-02', still === 1 && !r.flash ? 'Đạt' : 'Không đạt', `Bam Xoa khach hang G5 KH Huy Xoa, chon Huy: ${sh(r)}; ban ghi con trong CSDL=${still}; van o trang danh sach.`);
    mongo(`db.khach_hang.deleteMany({ma_kh:900390})`);

    // ===== 01
    const r1 = await clickRowForm(page, 'admin_customer_delete', lan);
    const gone = mongo(`({kh:db.khach_hang.countDocuments({ma_kh:${lan}}), nd:db.nguoidung.countDocuments({email:${q(EM)}})})`);
    await L.shot(page, 'g5_UC35.3-01_customer');
    const r2 = await clickRowForm(page, 'admin_staff_delete', nv);
    const st1 = mongo(`db.nhan_vien.findOne({ma_nv:${nv}},{trang_thai:1}).trang_thai`);
    const r2b = await clickRowForm(page, 'admin_staff_delete', nv);
    const st2 = mongo(`db.nhan_vien.findOne({ma_nv:${nv}},{trang_thai:1}).trang_thai`);
    const r3 = await clickRowForm(page, 'admin_staff_hard_delete', nv);
    const nvLeft = mongo(`db.nhan_vien.countDocuments({ma_nv:${nv}})`);
    await L.shot(page, 'g5_UC35.3-01_staffdel');
    const ok = r1.flash?.text === 'Đã xóa khách hàng.' && gone.kh === 0 && gone.nd === 0 && r2.flash?.text === 'Đã cập nhật trạng thái hoạt động của nhân viên.' && st1 === 'inactive' && r2b.flash?.text === 'Đã cập nhật trạng thái hoạt động của nhân viên.' && st2 === 'active' && r3.flash?.text === 'Đã xóa nhân viên khỏi hệ thống.' && nvLeft === 0;
    rec('TC-UC35.3-01', ok ? 'Đạt' : 'Không đạt', `Xoa khach hang G5 (ma ${lan}): ${sh(r1)}; CSDL khach_hang=${gone.kh}, nguoidung=${gone.nd}. Khoa nhan vien ${nv}: ${sh(r2)}, trang_thai=${st1}; Mo khoa: ${sh(r2b)}, trang_thai=${st2}. Xoa han nhan vien: ${sh(r3)}; ban ghi con=${nvLeft}.`, 'evidence/g5_UC35.3-01_customer.png');

    // ===== 03 tu xoa admin dang dang nhap (sao luu truoc)
    const adm = mongo(`db.nhan_vien.findOne({email:'admin.g5@example.com'})`);
    const id = adm.ma_nv;
    const r4 = await clickRowForm(page, 'admin_staff_hard_delete', id);
    const admLeft = mongo(`db.nhan_vien.countDocuments({ma_nv:${id}})`);
    await L.shot(page, 'g5_UC35.3-03');
    if (admLeft === 0) { const doc = { ...adm }; delete doc._id; mongo(`db.nhan_vien.insertOne(${JSON.stringify(doc).replace(/"\$date":"([^"]+)"/g, '"$date":"$1"')})`); }
    // khoa chinh minh (xoa mem)
    const r5 = await clickRowForm(page, 'admin_staff_delete', id);
    const st = mongo(`db.nhan_vien.findOne({ma_nv:${id}},{trang_thai:1}).trang_thai`);
    mongo(`db.nhan_vien.updateOne({ma_nv:${id}},{$set:{trang_thai:'active'}})`);
    rec('TC-UC35.3-03', r4.flash?.text === 'Không thể tự xóa chính tài khoản admin đang đăng nhập.' && admLeft === 1 ? 'Đạt' : 'Không đạt',
      `Xoa (xoa han) chinh tai khoan admin.g5 (ma ${id}): ${sh(r4)}; ban ghi admin con=${admLeft}. Doi chieu: bam Khoa chinh dong admin dang dang nhap: ${sh(r5)}, trang_thai sau do=${st} (da khoi phuc ve active bang CSDL).${st === 'inactive' ? ' Loi: chuc nang Khoa khong chan tu khoa admin dang dang nhap (QuanTriController::adminStaffDelete khong kiem tra tu thao tac).' : ''}`, 'evidence/g5_UC35.3-03.png');

    // ===== 04
    rec('TC-UC35.3-04', 'Không chạy được', 'Loi xoa o phia may chu khong gia lap duoc an toan: validator Mongo (collMod) chi chan ghi/sua, khong chan xoa; khong duoc dung/tat Mongo dung chung va failCommand khong duoc phep. Doi chieu: thong bao du phong trong ma la "Không thể xóa khách hàng." (QuanTriController.php::adminCustomerDelete) chua duoc quan sat that.');
  } finally { await browser.close(); }
})().catch((e) => { console.error('LOI SCRIPT', e); process.exit(1); });
