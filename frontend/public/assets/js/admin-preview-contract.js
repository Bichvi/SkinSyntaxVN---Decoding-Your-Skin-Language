/* Shared contract: only display pages, never actions, exports, or API responses. */
globalThis.skinSyntaxAdminPreviewContract = (() => {
  const routes = {
    admin:'Tổng quan', admin_dashboard:'Tổng quan', staff_dashboard:'Công việc', admin_reports:'Báo cáo',
    admin_sp:'Sản phẩm', admin_orders:'Đơn hàng', staff_orders:'Đơn hàng', admin_lives:'Livestream',
    staff_reviews:'Đánh giá sản phẩm', admin_categories:'Danh mục', admin_ai_idol:'Syna Studio',
    admin_ai_product_videos:'Video trang sản phẩm',
  };
  const filters = new Set(['q','keyword','status','page','start_date','end_date','so_sao','trang_thai_phan_hoi',
    'ma_kh','review_sku','review_status','trang_thai_don','khoang_ngay','ma_van_don','sdt_khach_hang',
    'cap1','cap2','stock_status','sort','__ss_home_fresh']);
  function page(raw,scope) {
    try {
      const u=new URL(raw,scope),base=new URL(scope);
      if(u.origin!==base.origin || ![base.pathname,new URL('index.php',base).pathname].includes(u.pathname) || u.username || u.password) return null;
      const p=new URLSearchParams(u.search),route=p.get('r');
      if(!Object.hasOwn(routes,route) || p.getAll('r').length!==1 || p.size>25) return null;
      const fresh=p.has('__ss_admin_fresh');p.delete('__ss_admin_fresh');
      for(const [k,v] of p) if(k!=='r' && (!filters.has(k) || v.length>150)) return null;
      p.delete('__ss_home_fresh');p.sort();u.search=p.toString();u.hash='';
      return {route,key:p.toString(),url:u.href,label:routes[route],fresh};
    } catch {return null;}
  }
  return {page,routes,maxAge:24*60*60*1000,maxEntries:16,maxBody:2000000,maxBytes:12000000};
})();
