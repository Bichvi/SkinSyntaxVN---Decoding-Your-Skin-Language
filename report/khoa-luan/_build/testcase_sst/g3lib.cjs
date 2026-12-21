const L = require('./lib.cjs');
const { mongo, flush, open, go, login, shot, record: rec, sh } = L;
const record = (code, st, actual, ev = '') => rec('g3', code, st, String(actual).slice(0, 1500), ev);
const KA = 'kh.g3a@example.com', KB = 'kh.g3b@example.com', MA = 900275, MB = 900276;
function seedProducts() {
  mongo(`(function(){
   const base=db.san_pham.findOne({ma_san_pham:112}); delete base._id;
   const defs=[[960001,'G3 Serum B5',100000,300],[960002,'G3 Kem chống nắng',150000,300],[960003,'G3 Serum vitamin C',200000,300],[960004,'G3 Sản phẩm tồn ít',120000,1],[960005,'G3 Sản phẩm hết hàng',90000,0]];
   for(const [id,n,p,s] of defs){ const d=Object.assign({},base,{ma_san_pham:id,ten_san_pham:n,gia_ban:p,gia_thi_truong:p,tien_tiet_kiem:0,phan_tram_giam:0,so_luong_ton_kho:s,trang_thai_kho:s>0?'con_hang':'het_hang',trang_thai:'active',so_luong_danh_gia:0,diem_danh_gia:0});
      db.san_pham.replaceOne({ma_san_pham:id},d,{upsert:true}); }
   return 1})()`);
}
const stock = (id) => mongo(`db.san_pham.findOne({ma_san_pham:${id}}).so_luong_ton_kho`);
const setStock = (id, s) => mongo(`(db.san_pham.updateOne({ma_san_pham:${id}},{$set:{so_luong_ton_kho:${s},trang_thai_kho:${s > 0 ? "'con_hang'" : "'het_hang'"}}}),1)`);
let ses = null;
async function sess(email) { const s = await open({ serviceWorkers: 'block' }); await login(s.page, email); return s; }
const txt = (page) => page.evaluate(() => document.body.innerText);
/** Lay noi dung flash/alert hien tren trang */
const alerts = (page) => page.evaluate(() => [...document.querySelectorAll('.alert,.flash,[role=alert],.toast,.swal2-popup,.notice,.message')].map(e => e.innerText.trim()).filter(Boolean));
async function dismissPopups(page) { await page.evaluate(() => { document.querySelectorAll('[class*=welcome],[id*=welcome],[class*=survey-popup],.modal-backdrop').forEach(e => e.remove()); }).catch(() => {}); }
async function postForm(page, route, data, opts = {}) {
  return page.evaluate(async ([route, data, opts]) => {
    const fd = new FormData(); for (const [k, v] of Object.entries(data)) { if (Array.isArray(v)) v.forEach(x => fd.append(k, x)); else fd.append(k, v); }
    const r = await fetch('/index.php?r=' + route + (opts.q || ''), { method: 'POST', body: fd, credentials: 'same-origin', redirect: opts.manual ? 'manual' : 'follow', headers: opts.headers || {} });
    const t = await r.text(); return { url: r.url, status: r.status, text: t, redirected: r.redirected };
  }, [route, data, opts]);
}
const strip = (html) => html.replace(/<script[\s\S]*?<\/script>/g, '').replace(/<style[\s\S]*?<\/style>/g, '').replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
module.exports = { ...L, record, KA, KB, MA, MB, seedProducts, stock, setStock, sess, txt, alerts, dismissPopups, postForm, strip };
Object.assign(module.exports, {
  async addCart(page, id, qty = 1) { return module.exports.postForm(page, 'them_gio_hang_ajax', { id: String(id), so_luong: String(qty) }); },
  async clearCart(page) {
    await module.exports.go(page, 'giohang');
    const csrf = await page.evaluate(() => (document.querySelector('input[name=csrf]') || {}).value);
    await module.exports.postForm(page, 'giohang', { action: 'clear_cart', csrf });
  },
  async goCheckout(page) {
    await module.exports.go(page, 'giohang'); await module.exports.dismissPopups(page);
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 30000 }), page.evaluate(() => { const b = [...document.querySelectorAll('button,a')].find(x => /^Thanh toán$/.test(x.innerText.trim()) && x.offsetParent); b.click(); })]);
    await page.waitForLoadState('domcontentloaded'); await page.waitForTimeout(800);
    await module.exports.dismissPopups(page);
  },
  async flashText(page) { await page.waitForTimeout(700); return (await module.exports.alerts(page)).join(' | '); },
  newestOrder(ma) { return module.exports.mongo(`db.hoa_don.find({ma_kh:${ma}}).sort({ma_hoa_don:-1}).limit(1).toArray()[0]||null`); },
  seedVouchers() {
    module.exports.mongo(`(function(){const now=new Date();const mk=(id,code,extra)=>db.voucher.replaceOne({ma_code:code},Object.assign({ma_voucher:id,ma_code:code,ten_voucher:code,mo_ta:code,loai_giam:'percent',gia_tri_giam:10,gia_tri_don_toi_thieu:0,giam_toi_da:50000,so_luong:null,so_luong_da_dung:0,ngay_bat_dau:null,ngay_ket_thuc:null,trang_thai:'active',created_at:now,updated_at:now},extra),{upsert:true});
     mk(960101,'G3SALE10',{});mk(960102,'G3HETHAN',{ngay_ket_thuc:new Date(Date.now()-86400000*5)});mk(960103,'G3HETLUOT',{so_luong:1,so_luong_da_dung:1});mk(960104,'G3TAT',{});return 1})()`);
  },
});
/** Chen don hang vao Mongo test. o: {ma_kh, trang_thai:'Chờ xử lý', norm:'pending', method:'cod', pay:'Chưa thanh toán', hoursAgo:0, items:[[pid,qty,price]], extra:{}} */
module.exports.seedOrder = function (o) {
  const items = o.items || [[960001, 1, 100000]];
  const sub = items.reduce((s, i) => s + i[1] * i[2], 0);
  const total = o.total || sub + 30000;
  return module.exports.mongo(`(function(){
   const id=(db.hoa_don.find().sort({ma_hoa_don:-1}).limit(1).toArray()[0].ma_hoa_don)+1;
   const t=new Date(Date.now()-${(o.hoursAgo || 0)}*3600000);
   const method=${JSON.stringify(o.method || 'cod')};
   db.hoa_don.insertOne(Object.assign({ma_hoa_don:id,ma_kh:${o.ma_kh},ten_nguoi_nhan:'G3 Nguoi Nhan',sdt_nguoi_nhan:'0900000001',dia_chi_giao_hang:'12 Nguyen Van Bao, Go Vap, TPHCM',phi_van_chuyen:30000,tam_tinh:${sub},so_tien_giam:0,ma_giam_gia:null,ma_voucher:null,tong_tien:${total},hinh_thuc_thanh_toan:method,payment_method:method.toUpperCase(),payment_status:'pending',transaction_id:null,payment_time:null,status_thanh_toan:${JSON.stringify(o.pay || 'Chưa thanh toán')},diem_cong:0,da_tich_diem:false,diem_su_dung:0,tien_giam_diem:0,da_hoan_diem:false,trang_thai:${JSON.stringify(o.trang_thai || 'Chờ xử lý')},trang_thai_normalized:${JSON.stringify(o.norm || 'pending')},payment_expires_at:null,da_tru_ton_kho:true,da_hoan_ton_kho:false,da_hoan_kho:false,ngay_dat:t,created_at:t,updated_at:t},${JSON.stringify(o.extra || {})}));
   let cid=(db.chi_tiet_hoa_don.find({id:{$type:'number'}}).sort({id:-1}).limit(1).toArray()[0]||{id:0}).id;
   for(const [p,q,pr] of ${JSON.stringify(items)}) db.chi_tiet_hoa_don.insertOne({id:++cid,ma_hoa_don:id,ma_san_pham:String(p),so_luong:q,don_gia:pr,status_thanh_toan:${JSON.stringify(o.pay || 'Chưa thanh toán')},hinh_thuc_thanh_toan:method});
   return id})()`);
};
module.exports.order = (id) => module.exports.mongo(`db.hoa_don.findOne({ma_hoa_don:${id}})`);
module.exports.mkUser = function (sfx) {
  const em = 'kh.g3' + sfx + '@example.com';
  return module.exports.mongo(`(function(){const H='$2y$10$HocXaOaRzCerKafLyPrIdezHUtxBWsNR8VrS9a4AF60tp6k66XMtK';const now=new Date();const em='${em}';db.nguoidung.deleteMany({email:em});db.khach_hang.deleteMany({email:em});const id=(db.nguoidung.find({id:{$type:'int'}}).sort({id:-1}).limit(1).toArray()[0]||{id:1000}).id+1;const kh=db.khach_hang.find({ma_kh:{$type:'int'}}).sort({ma_kh:-1}).limit(1).toArray()[0].ma_kh+1;db.nguoidung.insertOne({ho_ten:'Khach Test g3'+'${sfx}',email:em,mat_khau:H,terms_agree:true,privacy_consent:true,recommendation_consent:true,created_at:now,ngay_tao:now,id:NumberInt(id),vai_tro:'khach_hang'});db.khach_hang.insertOne({ma_kh:NumberInt(kh),ho_ten:'Khach Test g3'+'${sfx}',email:em,so_dien_thoai:'0900001234',dia_chi:'12 Nguyen Van Bao, Phuong 4, Quan Go Vap, TP. Ho Chi Minh',diemtl:NumberInt(50),loaikh:'Thuong',created_at:now,updated_at:now});return {email:em,ma_kh:kh}})()`);
};
module.exports.itemId = (oid, pid) => module.exports.mongo(`db.chi_tiet_hoa_don.findOne({ma_hoa_don:${oid},ma_san_pham:'${pid}'}).id`);
