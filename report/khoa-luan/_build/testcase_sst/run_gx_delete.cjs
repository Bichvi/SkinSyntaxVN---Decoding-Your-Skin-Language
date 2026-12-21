// UC35.3-04, 36.3-05, 37.3-04, 38.4-04: xoa that bai (view chi doc, deleteOne loi) tren g4x
const X=require('./g4x.cjs');const L=require('./lib.cjs');
const strip=(p)=>p.evaluate(()=>document.querySelectorAll('.modal-backdrop,[id*=survey i]').forEach(e=>e.remove())).catch(()=>{});
async function del(p,route,sel){
  await p.goto(`${X.B}/index.php?r=${route}`,{waitUntil:'domcontentloaded'});await strip(p);
  const el=p.locator(sel).first();if(!(await el.count()))return {missing:true};
  p.dialogs=[];
  const nav=p.waitForNavigation({timeout:10000,waitUntil:'domcontentloaded'}).then(()=>true).catch(()=>false);
  await el.click();const n=await nav;await strip(p);
  const flash=n?await p.evaluate(()=>{const e=document.querySelector('.alert-success,.alert-danger');return e?e.innerText.trim():null}):null;
  return {n,flash,dialogs:[...p.dialogs]};
}
async function viaView(c,fn){
  X.run(`db.${c}.aggregate([{$out:'${c}_src'}]).toArray()`);X.mg(`db.${c}.drop()`);X.mg(`db.createView('${c}','${c}_src',[])`);
  try{return await fn();}finally{X.mg(`db.${c}.drop()`);X.run(`db.${c}_src.aggregate([{$out:'${c}'}]).toArray()`);X.mg(`db.${c}_src.drop()`);}
}
(async()=>{
 const s=await X.open('admin.g5@example.com');const p=s.p;p.dialogs=[];p.on('dialog',async d=>{p.dialogs.push(d.message());await d.accept();});
 const now='new Date()';
 X.mg(`(function(){db.khach_hang.deleteMany({ma_kh:990901});db.khach_hang.insertOne({ma_kh:990901,ho_ten:'GX KH Xoa Loi',email:null,created_at:new Date()});
  db.danh_muc.deleteMany({ma_danh_muc:990902});db.danh_muc.insertOne({ma_danh_muc:990902,ten_danh_muc:'GX Danh muc Xoa Loi',danh_muc_day_du:'GX Danh muc Xoa Loi',full_path:'GX Danh muc Xoa Loi',is_leaf:true,level:1,parent_id:null,slug:'gx-xoa-loi',status:'active',trang_thai:'active',thu_tu_hien_thi:99,updated_at:new Date()});
  db.voucher.deleteMany({ma_voucher:990903});db.voucher.insertOne({ma_voucher:990903,ma_code:'GXXOALOI',ten_voucher:'GX Voucher Xoa Loi',loai_giam:'fixed',gia_tri_giam:1000,gia_tri_don_toi_thieu:0,so_luong:10,so_luong_da_dung:0,ngay_bat_dau:new Date(Date.now()-864e5*30),ngay_ket_thuc:new Date(Date.now()+864e5*30),trang_thai:'active',created_at:new Date(),updated_at:new Date()});
  db.flash_sale_campaigns.deleteMany({ma_campaign:990904});db.flash_sale_campaigns.insertOne({ma_campaign:990904,ten_campaign:'GX Chien dich Xoa Loi',mo_ta:'',start_at:new Date(Date.now()-864e5*30),end_at:new Date(Date.now()-864e5*29),is_active:false,items:[{ma_san_pham:'1',regular_price:100000,flash_price:80000,phan_tram_giam:20}],created_at:new Date(),updated_at:new Date()});return 1})()`);
 const has=(js)=>X.mg(js);
 // 35.3-04
 let r=await viaView('khach_hang',()=>del(p,'admin_users','form[action*="admin_customer_delete"]:has(input[value="990901"]) button[type=submit]'));
 let kept=has(`db.khach_hang.countDocuments({ma_kh:990901})`);
 L.record('g5','TC-UC35.3-04',r.flash==='Không thể xóa khách hàng.'&&kept===1?'Đạt':'Không đạt',`CSDL riêng g4x, khach_hang là view chỉ đọc (xóa ném lỗi, đã gỡ): bấm Xóa khách hàng "GX KH Xoa Loi": hộp thoại=${JSON.stringify(r.dialogs)}, thông báo="${r.flash}"; bản ghi còn trong CSDL=${kept}`);
 // 36.3-05
 r=await viaView('danh_muc',()=>del(p,'admin_categories','form[action*="admin_category_delete"]:has(input[value="990902"]) button[type=submit]'));
 kept=has(`db.danh_muc.countDocuments({ma_danh_muc:990902})`);
 L.record('g5','TC-UC36.3-05',r.flash==='Không thể xóa danh mục lúc này.'&&kept===1?'Đạt':'Không đạt',`CSDL riêng g4x, danh_muc là view chỉ đọc (đã gỡ): bấm Xóa danh mục "GX Danh muc Xoa Loi": hộp thoại=${JSON.stringify(r.dialogs)}, thông báo="${r.flash}"; bản ghi còn=${kept}`);
 // 37.3-04
 r=await viaView('voucher',()=>del(p,'admin_vouchers','form[action*="admin_voucher_delete"]:has(input[value="990903"]) button[type=submit]'));
 kept=has(`db.voucher.countDocuments({ma_voucher:990903})`);
 L.record('g5','TC-UC37.3-04',r.flash==='Không thể xóa voucher.'&&kept===1?'Đạt':'Không đạt',`CSDL riêng g4x, voucher là view chỉ đọc (đã gỡ): bấm Xóa voucher GXXOALOI: hộp thoại=${JSON.stringify(r.dialogs)}, thông báo="${r.flash}"; bản ghi còn=${kept}`);
 // 38.4-04
 r=await viaView('flash_sale_campaigns',()=>del(p,'admin_flash_sales','a[href*="admin_flash_sale_delete&id=990904"]'));
 kept=has(`db.flash_sale_campaigns.countDocuments({ma_campaign:990904})`);
 L.record('g5','TC-UC38.4-04',/^Không thể xóa chiến dịch/.test(r.flash||'')&&kept===1?'Đạt':'Không đạt',`CSDL riêng g4x, flash_sale_campaigns là view chỉ đọc (đã gỡ): bấm Xóa chiến dịch "GX Chien dich Xoa Loi": hộp thoại=${JSON.stringify(r.dialogs)}, thông báo="${r.flash}"; bản ghi còn=${kept}`);
 await s.browser.close();
})();
