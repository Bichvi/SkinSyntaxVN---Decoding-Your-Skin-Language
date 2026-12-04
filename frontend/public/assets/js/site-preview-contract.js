/* Display routes only. Unknown parameters, APIs and transaction callbacks bypass snapshots. */
globalThis.skinSyntaxSitePreviewContract = (() => {
  const routes={home:'Trang chủ',tatca:'Sản phẩm',danhmuc:'Danh mục và thương hiệu',danhsach:'Sản phẩm',timkiem:'Tìm kiếm',
    product_collection:'Bộ sưu tập',chitiet:'Chi tiết sản phẩm',flash_sale:'Flash Sale',
    cam_nang:'Cẩm nang',cam_nang_bai_viet:'Bài viết',he_thong_cua_hang:'Hệ thống cửa hàng',
    yeu_thich:'Yêu thích',favorite_list:'Yêu thích',goiy:'Tư vấn Syna',beauty_swipe:'Khám phá sản phẩm',
    giohang:'Giỏ hàng',thanhtoan:'Thanh toán',hoso:'Tài khoản và đơn hàng',phan_thuong:'Xu và phần thưởng',
    khaosat:'Hồ sơ da',khaosatnhanh:'Khảo sát nhanh',lichsuchat:'Lịch sử hỗ trợ',live:'Livestream',
    home_concern:'Sản phẩm theo nhu cầu',home_routine:'Routine chăm sóc da',order_aftercare:'Chăm sóc sau mua',
    tro_giup:'Trợ giúp',faq:'Câu hỏi thường gặp',ho_tro_khach_hang:'Hỗ trợ khách hàng',
    huong_dan_nhan_otp:'Hướng dẫn nhận OTP',dieu_kien_giao_dich:'Điều kiện giao dịch',chinh_sach_bao_mat:'Bảo mật',
    xuly_du_lieu_ca_nhan:'Dữ liệu cá nhân',chinh_sach_xu_ly_du_lieu:'Dữ liệu cá nhân',chinh_sach_cookie:'Cookie',
    quy_che_hoat_dong:'Quy chế hoạt động',khieu_nai:'Khiếu nại',chinh_sach_van_chuyen:'Vận chuyển',
    doi_tra_hoan_tien:'Đổi trả và hoàn tiền',bao_hanh:'Bảo hành',lien_he:'Liên hệ'};
  const filters=new Set(['cap1','cap2','ma_danh_muc','loai','loai[]','loai_da','loai_da[]','thuong_hieu','thuong_hieu[]',
    'gia_tu','gia_den','danh_gia','giam_gia','con_hang','page','trang','sort','danh_muc','type','q','keyword',
    'view','category','slug','id','ma_live','tab','status','start_date','end_date','ma_don_hang',
    'bai','nhom','concern','routine','q_don','order_status','order_page','order_id']);
  function page(raw,scope){
    try{
      const u=new URL(raw,scope),base=new URL(scope);
      if(u.origin!==base.origin || ![base.pathname,new URL('index.php',base).pathname].includes(u.pathname) || u.username || u.password)return null;
      const p=new URLSearchParams(u.search),route=p.get('r')||'home';
      if(!Object.hasOwn(routes,route) || p.getAll('r').length>1 || p.size>40)return null;
      const fresh=p.has('__ss_site_fresh') || p.get('__ss_home_fresh')==='1';
      p.delete('__ss_site_fresh');p.delete('__ss_home_fresh');
      for(const [k,v] of p)if(k!=='r' && (!filters.has(k) || v.length>150))return null;
      if(route==='chitiet' && (p.getAll('id').length!==1 || !/^[\w-]{1,64}$/.test(p.get('id'))))return null;
      if(route==='cam_nang_bai_viet' && !p.get('slug'))return null;
      p.set('r',route);p.sort();u.search=p.toString();u.hash='';
      return {route,key:p.toString(),url:u.href,label:routes[route],fresh};
    }catch{return null;}
  }
  return {page,routes,maxAge:24*60*60*1000,maxEntries:40,maxBody:2000000,maxBytes:20000000};
})();
