const X = require('./g5uc35lib.cjs');
const { L, rec, mongo, session, stripPopups } = X;
const BAD = 950104;
(async () => {
  mongo(`(db.hoa_don.deleteMany({ma_hoa_don:${BAD}}), db.chi_tiet_hoa_don.deleteMany({ma_hoa_don:${BAD}}), 1)`);
  mongo(`(db.hoa_don.insertOne({ma_hoa_don:NumberInt(${BAD}),ma_kh:NumberInt(900279),ten_nguoi_nhan:'G5 Nguoi Nhan',sdt_nguoi_nhan:'0900000005',dia_chi_giao_hang:'12 Nguyen Van Bao',tong_tien:100000,hinh_thuc_thanh_toan:['x','y'],trang_thai:'Đã xác nhận',trang_thai_normalized:'confirmed',ngay_dat:new Date()}), db.chi_tiet_hoa_don.insertOne({id:NumberInt(950203),ma_hoa_don:NumberInt(${BAD}),ma_san_pham:'109',so_luong:1,don_gia:298000}), 1)`);
  const { browser, page } = await session('nv.g5@example.com');
  try {
    await L.go(page, 'staff_orders', `&print_invoice=${BAD}`); await stripPopups(page);
    const url = page.url();
    const body = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' '));
    const msg = (body.match(/Không thể tải dữ liệu bản in[^.]*\./) || [''])[0];
    const detail = await page.locator('#orderDetailPanel').innerText().catch(() => '');
    const ok = !!msg && url.includes('detail=' + BAD) && /Đơn #950104/.test(detail) && !/Fatal error/i.test(body);
    L.record('g5', 'TC-UC39-05', ok ? 'Đạt' : 'Không đạt', `Don #${BAD} co hinh_thuc_thanh_toan sai kieu mang: in hoa don -> chuyen ve ${url}; thong bao "${msg}"; panel chi tiet don hien "Đơn #950104"=${/Đơn #950104/.test(detail)}; khong co "Fatal error"=${!/Fatal error/i.test(body)}`, '');
  } finally { mongo(`(db.hoa_don.deleteMany({ma_hoa_don:${BAD}}), db.chi_tiet_hoa_don.deleteMany({ma_hoa_don:${BAD}}), 1)`); await browser.close(); }
})();
