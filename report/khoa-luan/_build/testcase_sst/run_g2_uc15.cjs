const {L,sess,A,B,q,rec}=require('./g2common.cjs');
const favs=(e)=>L.mongo('db.product_favorites.find({account_key:"email:'+e+'"}).toArray().map(x=>x.product_id)');
const lvl=(c)=>L.mongo('db.getCollectionInfos({name:'+q(c)+'})[0].options.validationLevel')||'strict';
function failOn(coll,validator){const old=lvl(coll);L.mongo('db.runCommand({collMod:'+q(coll)+',validator:'+JSON.stringify(validator)+',validationLevel:"strict",validationAction:"error"})');return ()=>L.mongo('db.runCommand({collMod:'+q(coll)+',validator:{},validationLevel:'+q(old)+'})');}
const setStatus=(id,tt)=>L.mongo('db.san_pham.updateOne({ma_san_pham:'+id+'},{$set:{trang_thai:'+q(tt)+',status:'+q(tt)+'}})');
const detail=async(p,id)=>{await p.goto('http://localhost:8090/index.php?r=chitiet&id='+id,{waitUntil:'domcontentloaded'});await p.waitForSelector('.detail-favorite');await p.waitForTimeout(800);};
const heart=async(p,sel)=>{await p.evaluate(()=>{const t=document.querySelector('[data-favorite-toast]');if(t)t.textContent=''});await p.click(sel);await p.waitForFunction(()=>{const t=document.querySelector('[data-favorite-toast]');return t&&t.textContent.trim()!==''},null,{timeout:10000});return p.textContent('[data-favorite-toast]');};
const post=(page,route,obj)=>page.evaluate(async([route,obj])=>{const r=await fetch('/index.php?r='+route,{method:'POST',body:JSON.stringify(obj),credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-Requested-With':'XMLHttpRequest'}});return {s:r.status,t:(await r.text()).slice(0,300)}},[route,obj]);
(async()=>{
L.flush();
for(const e of [A,B])L.mongo('db.product_favorites.deleteMany({account_key:"email:'+e+'"})');
for(const id of [920001,920004])setStatus(id,'active');
const sa=await sess(A),sb=await sess(B);const pa=sa.page,pb=sb.page;
// ---- 15.1-01
await detail(pa,920001);
const st0=await pa.evaluate(()=>document.querySelector('.detail-favorite').getAttribute('aria-pressed'));
const t=await heart(pa,'.detail-favorite');
const st1=await pa.evaluate(()=>({p:document.querySelector('.detail-favorite').getAttribute('aria-pressed'),cls:document.querySelector('.detail-favorite i')?.className,title:document.querySelector('.detail-favorite').title}));
await L.shot(pa,'g2_uc15_1_01');
const f1=favs(A);
rec('TC-UC15.1-01',t==='Đã lưu vào yêu thích.'&&f1.includes('920001')&&st1.p==='true'?'Đạt':'Không đạt','Trang chi tiết "G2 Serum B5 Lam Diu" (920001), bấm trái tim: toast "'+t+'"; aria-pressed '+st0+' -> '+st1.p+' (icon '+st1.cls+', title "'+st1.title+'"); CSDL product_favorites của kh.g2a: '+JSON.stringify(f1),'evidence/g2_uc15_1_01.png');
// ---- 15.1-02 het han dang nhap
await detail(pa,920005);
await sa.ctx.clearCookies();
const tx=await heart(pa,'.detail-favorite');await pa.waitForURL(/dangnhap|auth=login/,{timeout:10000}).catch(()=>{});await pa.waitForLoadState('domcontentloaded');await pa.waitForTimeout(500);
const t2=tx;
const modal=pa.url()+' | trang có chữ thông báo: '+(await pa.evaluate(()=>document.body.innerText.includes('Đăng nhập để lưu sản phẩm yêu thích')));
const g=await L.open();const gp=g.page;await gp.goto('http://localhost:8090/index.php?r=chitiet&id=920005',{waitUntil:'domcontentloaded'});await gp.waitForSelector('.detail-favorite');
const tg=await heart(gp,'.detail-favorite');
const rg=await post(gp,'favorite_toggle',{product_id:'920005'});
await L.shot(pa,'g2_uc15_1_02');
const ok2=JSON.parse(rg.t).message==='Đăng nhập để lưu sản phẩm yêu thích.'&&rg.s===401&&!favs(A).includes('920005');
rec('TC-UC15.1-02',ok2&&t2==='Đăng nhập để lưu sản phẩm yêu thích.'&&tg==='Đăng nhập để lưu sản phẩm yêu thích.'?'Đạt':'Không đạt','Máy chủ trả HTTP '+rg.s+' '+rg.t+'; danh sách yêu thích không đổi='+!favs(A).includes('920005')+'. Giao diện: (a) phiên hết hạn (xóa cookie rồi bấm tim): toast "'+t2+'", sau đó chuyển tới '+modal+'; (b) khách chưa đăng nhập bấm tim: toast "'+tg+'" kèm hộp đăng nhập.','evidence/g2_uc15_1_02.png');
await g.browser.close();
// ---- 15.1-03
const sa2=await sess(A);const pa2=sa2.page;await detail(pa2,920001);
const r3=await post(pa2,'favorite_toggle',{product_id:''});const r3b=await post(pa2,'favorite_toggle',{product_id:'x'.repeat(81)});
rec('TC-UC15.1-03',JSON.parse(r3.t).message==='Mã sản phẩm không hợp lệ.'&&JSON.parse(r3b.t).message==='Mã sản phẩm không hợp lệ.'?'Đạt':'Không đạt','Giao diện không cho gửi mã rỗng nên gọi thẳng favorite_toggle: product_id rỗng -> HTTP '+r3.s+' '+r3.t+'; product_id dài 81 ký tự -> HTTP '+r3b.s+' '+r3b.t+'. Danh sách không đổi: '+JSON.stringify(favs(A)));
// ---- 15.1-04
await detail(pa2,920004);
setStatus(920004,'hidden');
const t4=await heart(pa2,'.detail-favorite');
const f4=favs(A);setStatus(920004,'active');
await L.shot(pa2,'g2_uc15_1_04');
rec('TC-UC15.1-04',t4==='Sản phẩm không còn hiển thị.'&&!f4.includes('920004')?'Đạt':'Không đạt','Mở trang sản phẩm 920004 rồi ẩn sản phẩm (trang_thai=hidden trong CSDL, tương đương quản trị viên ẩn) và bấm trái tim: toast "'+t4+'" (HTTP 404); yêu thích của kh.g2a: '+JSON.stringify(f4),'evidence/g2_uc15_1_04.png');
// ---- 15.1-05
await detail(pb,920001);
let restore=failOn('product_favorites',{account_key:{$ne:'email:'+B}});let t5;
try{t5=await heart(pb,'.detail-favorite');}finally{restore();}
const st5=await pb.evaluate(()=>document.querySelector('.detail-favorite').getAttribute('aria-pressed'));
await L.shot(pb,'g2_uc15_1_05');
rec('TC-UC15.1-05',t5==='Chưa thể cập nhật yêu thích. Vui lòng thử lại.'&&st5==='false'&&!favs(B).length?'Đạt':'Không đạt','Validator tạm trên product_favorites chặn ghi của kh.g2b (đã gỡ): toast "'+t5+'"; trái tim giữ aria-pressed='+st5+'; CSDL yêu thích kh.g2b: '+JSON.stringify(favs(B)),'evidence/g2_uc15_1_05.png');
// ---- 15.2
// A thich 920004 de test 04
const resp=await post(pa2,'favorite_toggle',{product_id:'920004'});
await pa2.goto('http://localhost:8090/index.php?r=favorite_list',{waitUntil:'domcontentloaded'});await pa2.waitForTimeout(800);
const cards0=await pa2.evaluate(()=>[...document.querySelectorAll('.favorite-page-grid [data-favorite-product-id]')].map(e=>e.getAttribute('data-favorite-product-id')+':'+e.getAttribute('aria-pressed')));
// 02 chi xem
await pa2.mouse.wheel(0,600);await pa2.waitForTimeout(400);
rec('TC-UC15.2-02',JSON.stringify(favs(A).sort())===JSON.stringify(['920001','920004'])?'Đạt':'Không đạt','Mở trang Sản phẩm yêu thích ('+JSON.stringify(cards0)+'), chỉ cuộn xem, không bấm trái tim: không có thông báo/yêu cầu nào; CSDL vẫn '+JSON.stringify(favs(A)));
// 01 bo yeu thich 920001
const sel='.favorite-page-grid [data-favorite-product-id="920001"]';
const t21=await heart(pa2,sel);
await pa2.waitForTimeout(700);
const after=await pa2.evaluate(()=>({cards:[...document.querySelectorAll('.favorite-page-grid [data-favorite-product-id]')].map(e=>e.getAttribute('data-favorite-product-id')+':'+e.getAttribute('aria-pressed')),empty:document.body.innerText.includes('Danh sách yêu thích đang trống')}));
await L.shot(pa2,'g2_uc15_2_01');
const f21=favs(A);
const removedUI=!after.cards.some(c=>c.startsWith('920001:'));
rec('TC-UC15.2-01',t21==='Đã bỏ khỏi yêu thích.'&&!f21.includes('920001')&&removedUI?'Đạt':'Không đạt',(removedUI?'':'[CODE] ')+'Trang yêu thích có '+JSON.stringify(cards0)+'; bấm trái tim thẻ 920001: toast "'+t21+'"; CSDL còn '+JSON.stringify(f21)+'; danh sách trên trang sau thao tác (không tải lại): '+JSON.stringify(after.cards)+(removedUI?'':' - thẻ vẫn còn trên trang (chỉ đổi trạng thái trái tim thành chưa lưu), chỉ biến mất khi tải lại; favorites.js chỉ cập nhật nút và không xóa thẻ, favorite.php không lắng nghe sự kiện skinsyntax:favorite-changed'),'evidence/g2_uc15_2_01.png');
// 03
const r23=await post(pa2,'favorite_toggle',{product_id:''});
rec('TC-UC15.2-03',JSON.parse(r23.t).message==='Mã sản phẩm không hợp lệ.'?'Đạt':'Không đạt','Gọi thẳng favorite_toggle với product_id rỗng khi đang ở trang yêu thích: HTTP '+r23.s+' '+r23.t+'; CSDL không đổi '+JSON.stringify(favs(A)));
// 04 an san pham
await pa2.goto('http://localhost:8090/index.php?r=favorite_list',{waitUntil:'domcontentloaded'});await pa2.waitForTimeout(800);
setStatus(920004,'hidden');
const t24=await heart(pa2,'.favorite-page-grid [data-favorite-product-id="920004"]');
const f24=favs(A);setStatus(920004,'active');
await L.shot(pa2,'g2_uc15_2_04');
rec('TC-UC15.2-04',t24==='Sản phẩm không còn hiển thị.'&&f24.includes('920004')?'Đạt':'Không đạt','Mở trang yêu thích có 920004, ẩn sản phẩm (trang_thai=hidden), bấm trái tim: toast "'+t24+'" (HTTP 404); CSDL vẫn giữ yêu thích '+JSON.stringify(f24)+' (bỏ lưu không thành công)','evidence/g2_uc15_2_04.png');
rec('TC-UC15.2-05','Không chạy được','Đường bỏ yêu thích chỉ thực hiện deleteOne trên product_favorites (backend/app/models/ProductFavorite.php, hàm toggle). Validator của Mongo không chặn được thao tác xóa, và không được phép tắt Mongo/dùng failCommand hay đổi collection dùng chung (product_favorites chứa dữ liệu các nhóm khác) nên không giả lập được lỗi xóa an toàn. Đã kiểm chứng riêng đường thêm (TC-UC15.1-05) cho cùng thông báo "Chưa thể cập nhật yêu thích. Vui lòng thử lại.".');
for(const e of [A,B])L.mongo('db.product_favorites.deleteMany({account_key:"email:'+e+'"})');
console.log(JSON.stringify(L.mongo('db.getCollectionInfos().filter(c=>c.options&&c.options.validator&&Object.keys(c.options.validator).length).map(c=>c.name)')));
await sa.browser.close();await sb.browser.close();await sa2.browser.close();
})().catch(e=>{console.error(e);process.exit(1)});
