const H='$2y$10$HocXaOaRzCerKafLyPrIdezHUtxBWsNR8VrS9a4AF60tp6k66XMtK';const now=new Date();let id=(db.nguoidung.find({id:{$type:'int'}}).sort({id:-1}).limit(1).toArray()[0]||{id:1000}).id+100;let kh=db.khach_hang.find({ma_kh:{$type:'int'}}).sort({ma_kh:-1}).limit(1).toArray()[0].ma_kh+100;let nv=200;
for(const g of ['rt']){
 for(const s of ['a','b']){const em='kh.'+g+s+'@example.com';db.nguoidung.deleteMany({email:em});db.khach_hang.deleteMany({email:em});
  db.nguoidung.insertOne({ho_ten:'Khach Test '+g+s,email:em,mat_khau:H,terms_agree:true,privacy_consent:true,recommendation_consent:true,created_at:now,ngay_tao:now,id:NumberInt(++id),vai_tro:'khach_hang'});
  db.khach_hang.insertOne({ma_kh:NumberInt(++kh),ho_ten:'Khach Test '+g+s,email:em,so_dien_thoai:'090000'+(1000+kh%9000),dia_chi:'12 Nguyen Van Bao, Phuong 4, Quan Go Vap, TP. Ho Chi Minh',diemtl:NumberInt(50),loaikh:'Thuong',created_at:now,updated_at:now});}
 for(const [r,n] of [['admin',1],['nv',2]]){const em=r+'.'+g+'@example.com';db.nhan_vien.deleteMany({email:em});db.nhan_vien.insertOne({ho_ten:(r=='admin'?'Admin':'Nhan Vien')+' '+g,email:em,mat_khau:H,ma_vai_tro:NumberInt(n),ten_vai_tro:n==1?'admin':'nhanvien',trang_thai:'active',ma_nv:NumberInt(++nv),created_at:now,updated_at:now});}
}
print(db.nhan_vien.countDocuments(),db.khach_hang.countDocuments());
