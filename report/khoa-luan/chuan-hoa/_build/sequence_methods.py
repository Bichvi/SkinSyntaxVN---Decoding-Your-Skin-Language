"""Design operations for backend-facing sequence messages.

C = internal controller operation; V = operation on the boundary/view.
Actor-to-boundary messages remain Vietnamese user actions.
"""

METHODS = {
1: ('yeuCauOtp(email,captcha)|dangKyTaiKhoan(thongTin,otp)', 'C kiemTraVaGuiOtp(email,captcha)|C kiemTraDangKy(otp,matKhau)|V hienThiDangKyThanhCong(taiKhoan)'),
2: ('batDauKhaoSat()|guiKhaoSat(cauTraLoi,xacNhan)', 'V hienThiCauHoi(dsCauHoi)|C kiemTraCauTraLoi(cauTraLoi)|V hienThiKetQuaKhaoSat(hoSoDa)'),
3: ('layGoiYTuKhoa(tuKhoa)|timKiemSanPham(tuKhoa,boLoc)', 'V hienThiGoiY(dsGoiY)|C kiemTraVaTimKiem(tuKhoa,boLoc)|V hienThiKetQua(dsSanPham,phanTrang)'),
4: ('xemDanhMuc(maDM)|locSanPham(boLoc,sapXep)', 'C xuLyDuLieuDanhMuc(danhMuc,dsSP)|V hienThiDanhMuc(danhMuc,dsSP)|V capNhatDanhSach(dsSP)'),
5: ('xemFlashSale(maCT)|xemSanPhamSale(maSP)', 'C kiemTraHieuLuc(maCT,thoiGian)|V hienThiFlashSale(chuongTrinh,dsSP)|V hienThiChiTietSanPham(sanPham)'),
6: ('xemChiTietSanPham(maSP)|xuLyLuaChon(thaoTac,maSP)', 'C ghiNhanLuotXem(maSP)|V hienThiChiTietSanPham(sanPham)|V hienThiNoiDungLienQuan(dsNoiDung)|V chuyenNoiDung(thaoTac,ketQua)'),
7: ('phanTichNhan(anh)', 'C kiemTraTep(anh,dinhDang,dungLuong)|C docVaChuanHoaThanhPhan(anh)|C danhGiaThanhPhan(thanhPhan,hoSo)|V hienThiPhanTich(ketQua)'),
8: ('xemLivestream(maPhien)', 'C kiemTraTrangThaiPhien(maPhien)|V moPhongXem(phien)|V hienThiSanPhamVaBinhLuan(duLieu)'),
9: ('xemThongTinCuaHang(maMuc)', 'C layNoiDungCongBo(maMuc)|V hienThiThongTinCuaHang(noiDung)'),
10: ('dangNhap(email,matKhau)', 'C kiemTraGioiHanVaTaiKhoan(email)|C xacThucMatKhau(taiKhoan,matKhau)|V chuyenTrangTheoVaiTro(vaiTro)'),
11: ('dangXuat()|truyCapTrangBaoVe(url)', 'C huyXacThucPhien()|V chuyenTrangCongKhai(url)|V hienThiYeuCauDangNhap()'),
12: ('moSuaTaiKhoan()|capNhatTaiKhoan(duLieu)', 'V hienThiFormTaiKhoan(thongTin)|C kiemTraDuLieuTaiKhoan(duLieu)|C luuThongTinTaiKhoan(duLieu)|V hienThiThongTinMoi(thongTin)'),
13: ('xemGoiY(hoSoDa,nhuCau)|xemLyDoGoiY(maSP)', 'C docHoSoVaPhien(hoSoDa)|C xepHangSanPham(hoSoDa,nhuCau)|V hienThiGoiYTheoBuoc(dsGoiY)|V hienThiLyDoGoiY(lyDo)'),
14: ('chonBuoiChamSoc(buoi)|doiSanPham(maBuoc,maSP)|themRoutineVaoGio(luaChon)', 'V hienThiRoutine(routine)|V capNhatRoutine(luaChon,tongGia)|V hienThiKetQuaThemGio(ketQua)'),
15: ('doiTrangThaiYeuThich(maSP)', 'C kiemTraSanPhamVaTaiKhoan(maSP)|C capNhatYeuThich(taiKhoan,maSP)|V hienThiTrangThaiYeuThich(trangThai)'),
16: ('capNhatGioHang(maSP,soLuong)', 'C kiemTraSoLuongVaTon(maSP,soLuong)|C tinhLaiGioHang(gioHang)|C phanTichXungDot(gioHang,hoSoDa)|V hienThiGioHang(gioHang,canhBao)'),
17: ('tinhTongThanhToan(diaChi,uuDai)|datHang(thongTin,phuongThuc)', 'V hienThiTongThanhToan(tongTien)|C kiemTraDuLieuDatHang(thongTin)|C taoDonVaCapNhatKho(thongTin)|V hienThiBuocThanhToan(donHang)'),
18: ('xemDonHangCuaToi(maDon)|huyDonHang(maDon,lyDo)', 'C kiemTraQuyenSoHuu(maDon)|V hienThiChiTietDon(donHang)|C kiemTraDieuKienHuy(donHang)|V hienThiKetQuaHuy(ketQua)'),
19: ('guiDanhGia(maSP,duLieu)', 'C kiemTraDanhGia(duLieu,lanMua)|C ghiNhanDanhGiaVaThuong(duLieu)|V hienThiDanhGiaMoi(danhGia)'),
20: ('guiCauHoi(maSP,noiDung)', 'C kiemTraCauHoi(maSP,noiDung)|C ghiNhanCauHoi(taiKhoan,maSP)|V hienThiCauHoiMoi(cauHoi)'),
21: ('kiemTraUuDaiLive(maSP,soLuong)|themSanPhamLive(maSP,soLuong)', 'C kiemTraTonVaHanMuc(maSP,soLuong)|C themGioTheoGiaLive(maSP,soLuong)|V hienThiKetQuaThemGio(ketQua)'),
22: ('diemDanh()|xemLichSuDiemThuong()', 'C kiemTraDieuKienDiemDanh()|C congXuVaGhiLichSu(taiKhoan)|V hienThiKetQuaDiemDanh(soDu)|V hienThiLichSuDiemThuong(lichSu)'),
23: ('guiDanhGiaTinhNang(cauTraLoi)', 'C kiemTraKhaoSat(cauTraLoi,luotTN)|C ghiNhanPhanHoiTinhNang(duLieu)|V hienThiLoiCamOn()'),
24: ('guiTinNhanHoTro(noiDung)', 'C kiemTraTinNhan(noiDung,taiKhoan)|C ghiNhanTinNhan(maHT,noiDung)|V hienThiTinNhanMoi(tinNhan)'),
25: ('guiTinNhanAI(noiDung)|xuLyTuongTacHoiThoai(thaoTac)', 'C kiemTraVaPhanLoaiYDinh(noiDung)|C xuLyYeuCauAI(yDinh,noiDung)|V hienThiTraLoiTungDoan(traLoi)|C capNhatLichSuHoiThoai(duLieu)'),
26: ('xemDashboardNhanVien(khoangNgay)|moCongViec(loai,maCV)', 'C kiemTraKhoangNgay(khoangNgay)|C tongHopCongViec(khoangNgay)|V hienThiDashboard(duLieu)|V moGiaoDienXuLy(loai,maCV)'),
27: ('xemThongBao()|moThongBao(maTB)', 'C docThongBaoChuaXem(taiKhoan)|V hienThiThongBao(dsThongBao)|V moNoiDungThongBao(noiDung)'),
28: ('layChiTietDon(maDon)|capNhatTrangThaiDon(maDon,trangThai)', 'V hienThiChiTietDon(chiTietDon)|C kiemTraDieuKienChuyenTrangThai(maDon,trangThai)|C xuLyCapNhatTrangThai(maDon,trangThai)|V hienThiKetQuaCapNhat(ketQua)'),
29: ('moThemSanPham()|luuSanPham(duLieu)', 'V hienThiFormSanPham()|C kiemTraDuLieuSanPham(duLieu)|C ghiNhanSanPham(duLieu)|V hienThiKetQuaLuuSanPham(ketQua)'),
30: ('xemDanhGia(maDG)|phanHoiDanhGia(maDG,noiDung)', 'V hienThiDanhGiaVaForm(danhGia)|C kiemTraPhanHoiDanhGia(noiDung)|C ghiNhanPhanHoiDanhGia(noiDung)|V hienThiPhanHoiDanhGia(phanHoi)'),
31: ('xemCauHoi(maCH)|traLoiCauHoi(maCH,noiDung)', 'V hienThiCauHoiVaForm(cauHoi)|C kiemTraNoiDungTraLoi(noiDung)|C ghiNhanTraLoiCauHoi(noiDung)|V hienThiTraLoiCauHoi(traLoi)'),
32: ('xemHoiThoai(maHT)|traLoiHoiThoai(maHT,noiDung)', 'V hienThiLichSuHoiThoai(lichSu)|C kiemTraTinNhanPhanHoi(noiDung)|C ghiNhanPhanHoiChat(noiDung)|V hienThiTinNhanPhanHoi(tinNhan)'),
33: ('ghimSanPhamLive(maPhien,maSP)|themDealLive(duLieu)', 'C kiemTraQuyenVaSanPham(maPhien,maSP)|V capNhatSanPhamGhim(sanPham)|C kiemTraVaLuuDeal(duLieu)|V capNhatUuDaiLive(dsDeal)'),
34: ('xemBaoCao(khoangNgay)|xuatBaoCao(boLoc)', 'C kiemTraBoLocBaoCao(khoangNgay)|C tongHopSoLieuKinhDoanh(boLoc)|V hienThiBaoCao(duLieu)|V taiTepBaoCao(tep)'),
35: ('moThemNguoiDung()|luuNguoiDung(duLieu)', 'V hienThiFormNguoiDung()|C kiemTraDuLieuNguoiDung(duLieu)|C ghiNhanTaiKhoanVaQuyen(duLieu)|V hienThiKetQuaLuuNguoiDung(ketQua)'),
36: ('moThemDanhMuc()|luuDanhMuc(duLieu)', 'V hienThiFormDanhMuc(dsDanhMuc)|C kiemTraTenVaPhanCap(duLieu)|C ghiNhanDanhMuc(duLieu)|V hienThiCayDanhMuc(dsDanhMuc)'),
37: ('moThemVoucher()|luuVoucher(duLieu)', 'V hienThiFormVoucher()|C kiemTraDuLieuVoucher(duLieu)|C ghiNhanVoucher(duLieu)|V hienThiDanhSachVoucher(dsVoucher)'),
38: ('moTaoFlashSale()|luuFlashSale(duLieu)', 'V hienThiFormFlashSale(dsSanPham)|C kiemTraChuongTrinhVaSanPham(duLieu)|C ghiNhanFlashSale(duLieu)|V hienThiChiTietFlashSale(chuongTrinh)'),
39: ('xuatBanIn(maDon,loai)|inChungTu(cauHinhIn)', 'C kiemTraDieuKienIn(maDon)|C docDuLieuChungTu(maDon)|V hienThiBanIn(chungTu)|V moHopThoaiIn(cauHinhIn)'),
40: ('xemDanhGiaKiemDuyet(maDG)|anDanhGia(maDG)', 'V hienThiDanhGiaKiemDuyet(danhGia)|C kiemTraQuyenKiemDuyet(maDG)|C doiTrangThaiDanhGia(maDG,trangThai)|V hienThiKetQuaKiemDuyet(ketQua)'),
41: ('xemDeXuatTag(maDX)|duyetDeXuatTag(maDX)', 'V hienThiDeXuatVaCanCu(deXuat)|C kiemTraDeXuatChoDuyet(maDX)|C apDungTagDuocDuyet(maDX)|V hienThiKetQuaDuyetTag(ketQua)'),
42: ('moTaoLivestream()|luuLivestream(duLieu)|batDauPhat(maPhien)', 'V hienThiFormLivestream()|C kiemTraVaTaoPhien(duLieu)|V capNhatTrangThaiPhat(phien)'),
43: ('moTaoChienDichThuong()|luuChienDichThuong(duLieu)', 'V hienThiFormChienDichThuong()|C kiemTraPhanThuongVaThoiGian(duLieu)|C ghiNhanChienDichThuong(duLieu)|V hienThiChienDichThuong(chienDich)'),
44: ('xemTruocChienDich(cauHinh)|taoChienDichVideo(cauHinh)|duyetKichBan(maJob,kichBan)|xuatBanVideo(maVideo)', 'V hienThiBanXemTruoc(cauHinh)|C taoCongViecVaSinhKichBan(cauHinh)|C dungVideoVaCapNhatTienDo(maJob)|V capNhatTrangThaiXuatBan(video)'),
45: ('taiTrangThaiTimKiem()', 'C yeuCauTongHopTrangThai()|C docSoLieuVaCanhBao(duLieu)|V hienThiTrangThaiTimKiem(duLieu)'),
46: ('locPhanHoiTinhNang(boLoc)|xuatPhanHoiCsv(boLoc)', 'C kiemTraBoLocPhanHoi(boLoc)|C tongHopPhanHoiTinhNang(boLoc)|V hienThiDanhSachPhanHoi(ketQua)|V taiTepCsv(tep)'),
}


def operations(spec):
    requests, systems=spec.get('backend_operations') or METHODS[spec['n']]
    requests=requests.split('|')
    systems=[(v[0],v[2:]) for v in systems.split('|')]
    count=sum(who=='A' and i+1<len(spec['flow']) and spec['flow'][i+1][0]=='S' for i,(who,_) in enumerate(spec['flow']))
    assert len(requests)==count,(spec['code'],'requests',len(requests),count)
    assert len(systems)==sum(who=='S' for who,_ in spec['flow']),(spec['code'],'system count')
    for op in requests+[op for _,op in systems]:
        assert '(' in op and op.endswith(')'),(spec['code'],op)
    return iter(requests),iter(systems)
