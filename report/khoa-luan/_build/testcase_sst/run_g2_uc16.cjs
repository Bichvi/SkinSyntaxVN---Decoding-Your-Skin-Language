const {L,sess,A,B,q,rec}=require('./g2common.cjs');
const BASE='http://localhost:8090/index.php?r=';
const post=(page,route,obj)=>page.evaluate(async([route,obj])=>{const fd=new FormData();for(const k in obj)fd.set(k,obj[k]);const r=await fetch('/index.php?r='+route,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}});return {s:r.status,t:(await r.text()).slice(0,300)}},[route,obj]);
const add=(page,id,qty)=>post(page,'them_gio_hang_ajax',{product_id:String(id),quantity:String(qty)});
const toast=async(p)=>{await p.waitForFunction(()=>{const t=document.querySelector('[data-cart-toast]');return t&&t.textContent.trim()&&t.style.opacity==='1'},null,{timeout:10000});return p.textContent('[data-cart-toast]');};
const clear=async(p)=>{await p.goto(BASE+'giohang',{waitUntil:'domcontentloaded'});const has=await p.$('#clearCartPanel');if(has){await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),p.evaluate(()=>{document.querySelector('#clearCartPanel form').submit()})]);}};
const count=(p)=>p.evaluate(()=>(document.getElementById('headerCartCount')||{}).textContent||'');
const detail=async(p,id)=>{await p.goto(BASE+'chitiet&id='+id,{waitUntil:'domcontentloaded'});await p.waitForSelector('.detail-buy__button--add');await p.waitForTimeout(700);};
const rows=(p)=>p.evaluate(()=>[...document.querySelectorAll('.cart-item')].map(r=>r.dataset.productId+' qty='+r.querySelector('.qty-input').value+' dong='+r.querySelector('.line-total').textContent.trim()));
const sum=(p)=>p.evaluate(()=>({sub:document.getElementById('subtotalValue')?.textContent,tot:document.getElementById('totalValue')?.textContent,pill:document.getElementById('cartCountPill')?.textContent}));
(async()=>{
L.flush();
const sa=await sess(A);const pa=sa.page;let dialogs=[];pa.on('dialog',async d=>{dialogs.push(d.message());await d.accept();});
await clear(pa);
// ===== 16.1-01 (khach hang)
await detail(pa,920001);
const ev0=L.mongo('db.tuong_tac_nguoi_dung.countDocuments({loai_tuong_tac:"add_to_cart",ma_san_pham:920001})');
await pa.fill('#detailQuantity','2');
await pa.click('.detail-buy__button--add');
const t1=await toast(pa);const c1=await count(pa);
await pa.waitForTimeout(500);
const ev1=L.mongo('db.tuong_tac_nguoi_dung.countDocuments({loai_tuong_tac:"add_to_cart",ma_san_pham:920001})');
const ti=L.mongo('db.tuong_tac_nguoi_dung.find({}).sort({_id:-1}).limit(3).toArray().map(x=>[x.loai_tuong_tac||x.type,x.ma_san_pham||x.product_id])');
await L.shot(pa,'g2_uc16_1_01');
await pa.goto(BASE+'giohang');const r1=await rows(pa);
// khach vang lai
const g=await L.open();const gp=g.page;await detail(gp,920001);await gp.fill('#detailQuantity','2');await gp.click('.detail-buy__button--add');const tg=await toast(gp);const cg=await count(gp);
rec('TC-UC16.1-01',t1==='Đã thêm sản phẩm vào giỏ hàng'&&ev1>ev0&&r1.length&&/qty=2/.test(r1[0])?'Đạt':'Không đạt','Khách hàng kh.g2a: trang chi tiết 920001 (tồn 20), số lượng 2, bấm "Thêm vào giỏ hàng": toast "'+t1+'", biểu tượng giỏ hiện '+c1+'; giỏ trang giohang: '+JSON.stringify(r1)+'. Sự kiện thêm giỏ (tuong_tac_nguoi_dung loai_tuong_tac=add_to_cart, sản phẩm 920001): '+ev0+' -> '+ev1+'. Khách vãng lai cũng thêm được: toast "'+tg+'", giỏ hiện '+cg+'.','evidence/g2_uc16_1_01.png');
await g.browser.close();
// 02
const r2=await add(pa,'khong-ton-tai-999',1);
rec('TC-UC16.1-02',JSON.parse(r2.t).message==='Không tìm thấy sản phẩm.'?'Đạt':'Không đạt','Mã không tồn tại (gọi route them_gio_hang_ajax như nút thêm giỏ): HTTP '+r2.s+' '+r2.t);
// 03
await detail(pa,920002);
const btn3=await pa.evaluate(()=>({txt:document.querySelector('.detail-buy__button--add').innerText.trim(),dis:document.querySelector('.detail-buy__button--add').disabled,all:[...document.querySelectorAll('.detail-buy__button')].map(b=>b.innerText.trim()+':'+b.disabled)}));
const r3=await add(pa,920002,1);await L.shot(pa,'g2_uc16_1_03');
rec('TC-UC16.1-03',JSON.parse(r3.t).message==='Sản phẩm hiện đã tạm hết hàng.'?'Đạt':'Không đạt','Sản phẩm 920002 tồn kho 0: trên trang chi tiết nút hiển thị '+JSON.stringify(btn3)+'; gửi thẳng yêu cầu thêm giỏ: HTTP '+r3.s+' '+r3.t,'evidence/g2_uc16_1_03.png');
// 04
await detail(pa,920003);
await pa.fill('#detailQuantity','3');await pa.click('.detail-buy__button--add');const t4a=await toast(pa);
await pa.waitForTimeout(3200);
await pa.fill('#detailQuantity','4');await pa.click('.detail-buy__button--add');
await pa.waitForFunction(()=>/vượt|Số lượng|thêm/i.test(document.querySelector('[data-cart-toast]').textContent)&&document.querySelector('[data-cart-toast]').textContent!=='Đã thêm sản phẩm vào giỏ hàng',null,{timeout:10000}).catch(()=>{});
const t4=await pa.textContent('[data-cart-toast]');await L.shot(pa,'g2_uc16_1_04');
await pa.goto(BASE+'giohang');const r4=await rows(pa);
rec('TC-UC16.1-04',t4==='Số lượng vượt quá tồn kho hiện có.'?'Đạt':'Không đạt','Sản phẩm 920003 tồn 5: thêm 3 -> toast "'+t4a+'"; thêm tiếp 4 -> toast "'+t4+'"; giỏ sau đó: '+JSON.stringify(r4),'evidence/g2_uc16_1_04.png');
// 05 gia lap loi server
await detail(pa,920001);
await pa.route('**/index.php?r=them_gio_hang*',r=>r.fulfill({status:500,contentType:'text/html',body:'<b>Fatal error</b>: Uncaught Exception: Không ghi được giỏ hàng'}));
await pa.click('.detail-buy__button--add');
const t5=await toast(pa);await L.shot(pa,'g2_uc16_1_05');await pa.unroute('**/index.php?r=them_gio_hang*');
rec('TC-UC16.1-05',/Không thể|Lỗi/.test(t5)?'Đạt':'Không đạt','Giả lập lỗi bằng page.route trả HTTP 500 cho lời gọi thêm giỏ (server thật không có đường lỗi khả thi vì mọi ghi phụ đều bị bắt lỗi): toast "'+t5+'" - báo không thể thêm kèm mã/lý do lỗi; nút bấm được lại: '+(await pa.evaluate(()=>!document.querySelector('.detail-buy__button--add').disabled)),'evidence/g2_uc16_1_05.png');

// ===== 16.2 chuan bi gio: 920001 x1, 920003 x2 , 920005 x1
await clear(pa);
await add(pa,920001,1);await add(pa,920005,1);
await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded'});
const row1="tr.cart-item[data-product-id='920001']";
const s0=await sum(pa);
await pa.fill(row1+' .qty-input','3');await pa.press(row1+' .qty-input','Tab');await pa.waitForTimeout(1200);
const after1=await pa.evaluate((s)=>({line:document.querySelector(s+' .line-total').textContent.trim(),val:document.querySelector(s+' .qty-input').value}),row1);
const s1=await sum(pa);
await pa.reload();await pa.waitForTimeout(600);const rl=await rows(pa);await L.shot(pa,'g2_uc16_2_01');
const cc=L.mongo('db.customer_carts.find({}).toArray().filter(c=>JSON.stringify(c).includes("920001")).map(c=>JSON.stringify(c).slice(0,200))');
rec('TC-UC16.2-01',after1.val==='3'&&/300\.000/.test(after1.line)&&/920001 qty=3/.test(rl.join('|'))?'Đạt':'Không đạt','Đổi số lượng 920001 từ 1 lên 3: thành tiền dòng "'+after1.line+'" (đơn giá 100.000đ), tạm tính '+JSON.stringify(s0)+' -> '+JSON.stringify(s1)+' không tải lại trang; tải lại trang giỏ: '+JSON.stringify(rl)+'. customer_carts: '+JSON.stringify(cc).slice(0,300),'evidence/g2_uc16_2_01.png');
// 02: nhap 0
await pa.fill(row1+' .qty-input','0');await pa.press(row1+' .qty-input','Tab');await pa.waitForTimeout(1200);
const a2=await pa.evaluate((s)=>({line:document.querySelector(s+' .line-total').textContent.trim(),val:document.querySelector(s+' .qty-input').value}),row1);
await pa.reload();const rl2=await rows(pa);
rec('TC-UC16.2-02',a2.val==='1'&&/920001 qty=1/.test(rl2.join('|'))?'Đạt':'Không đạt','Nhập số lượng 0 rồi rời ô: ô nhập về '+a2.val+', thành tiền "'+a2.line+'"; tải lại trang giỏ: '+JSON.stringify(rl2));
// 03: ton 5 nhap 9
await add(pa,920003,1);await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded'});
const row3="tr.cart-item[data-product-id='920003']";
await pa.fill(row3+' .qty-input','9');await pa.press(row3+' .qty-input','Tab');await pa.waitForTimeout(1500);
const a3=await pa.evaluate((s)=>({line:document.querySelector(s+' .line-total').textContent.trim(),val:document.querySelector(s+' .qty-input').value}),row3);
const s3=await sum(pa);await L.shot(pa,'g2_uc16_2_03');
await pa.reload();await pa.waitForTimeout(600);const rl3=await rows(pa);
const okImm=a3.val==='5';
rec('TC-UC16.2-03',okImm?'Đạt':'Không đạt',(okImm?'':'[CODE] ')+'Tồn kho 920003 = 5, nhập số lượng 9: ngay trên giao diện ô nhập='+a3.val+', thành tiền "'+a3.line+'", tạm tính '+JSON.stringify(s3)+(okImm?'':' (chưa đưa về mức tồn, người dùng thấy 9 sản phẩm / tiền theo 9)')+'; sau khi tải lại trang giỏ: '+JSON.stringify(rl3)+'. Máy chủ lưu 9 vào phiên (capnhat_sl_giohang không kiểm tra tồn, HomeController.php:1409-1413) và chỉ cắt về tồn khi dựng lại trang (HomeController.php:1437-1440).','evidence/g2_uc16_2_03.png');
// 04: mat ket noi khi luu
dialogs=[];
await pa.route('**/index.php?r=giohang',r=>r.request().method()==='POST'?r.abort('connectionreset'):r.continue());
const before4=await pa.evaluate((s)=>document.querySelector(s+' .qty-input').value,row1);
await pa.fill(row1+' .qty-input','4');await pa.press(row1+' .qty-input','Tab');await pa.waitForTimeout(1500);
const a4=await pa.evaluate((s)=>({val:document.querySelector(s+' .qty-input').value,line:document.querySelector(s+' .line-total').textContent.trim()}),row1);
await L.shot(pa,'g2_uc16_2_04');await pa.unroute('**/index.php?r=giohang');
rec('TC-UC16.2-04',dialogs.includes('Không thể cập nhật số lượng lúc này. Vui lòng thử lại.')?'Đạt':'Không đạt','Giả lập mất kết nối (page.route abort) khi đổi số lượng 920001 từ '+before4+' lên 4: hộp thoại cảnh báo '+JSON.stringify(dialogs)+'; ô nhập trở lại '+a4.val+' (thành tiền '+a4.line+').','evidence/g2_uc16_2_04.png');

// ===== 16.3
await clear(pa);await add(pa,920001,1);await add(pa,920005,1);
await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded'});
const sb0=await sum(pa);
await pa.click("tr.cart-item[data-product-id='920001'] .btn-delete");await pa.waitForTimeout(900);
const sb1=await sum(pa);const rd=await rows(pa);const h1=await count(pa);
await pa.click("tr.cart-item[data-product-id='920005'] .btn-delete");await pa.waitForTimeout(900);
const empty=await pa.evaluate(()=>({txt:document.body.innerText.includes('Giỏ hàng đang trống'),clearPanel:!!document.getElementById('clearCartPanel')}));await L.shot(pa,'g2_uc16_3_01');
await pa.reload();const emptyReload=await pa.evaluate(()=>document.body.innerText.includes('Giỏ hàng đang trống'));
rec('TC-UC16.3-01',/200\.000/.test(sb0.sub||'')&&rd.length===1&&empty.txt&&emptyReload?'Đạt':'Không đạt','Giỏ 2 sản phẩm (tạm tính '+JSON.stringify(sb0)+'): xóa dòng 920001 -> còn '+JSON.stringify(rd)+', tạm tính '+JSON.stringify(sb1)+', biểu tượng giỏ '+h1+'. Xóa nốt dòng còn lại -> hiện "Giỏ hàng đang trống": '+empty.txt+' (nút Xóa tất cả còn: '+empty.clearPanel+'); tải lại vẫn trống: '+emptyReload,'evidence/g2_uc16_3_01.png');
// 02 xoa tat ca
await add(pa,920001,1);await add(pa,920005,1);
await pa.evaluate(()=>{});
await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded'});
const openBefore=await pa.evaluate(()=>document.getElementById('clearCartPanel').open);
await pa.click('#clearCartPanel summary');await pa.waitForTimeout(300);
const openAfter=await pa.evaluate(()=>({open:document.getElementById('clearCartPanel').open,txt:document.querySelector('#clearCartPanel form p').innerText}));
// 03 truoc: dong khung
await pa.click('#clearCartPanel summary');await pa.waitForTimeout(300);
const closed=await pa.evaluate(()=>document.getElementById('clearCartPanel').open);const rk=await rows(pa);
await pa.reload();const rk2=await rows(pa);
rec('TC-UC16.3-03',!closed&&rk2.length===2?'Đạt':'Không đạt','Giỏ 2 sản phẩm: bấm "Xóa tất cả" mở khung (open='+openAfter.open+', nội dung "'+openAfter.txt+'"), bấm lại để đóng khung (open='+closed+'): giỏ giữ nguyên '+JSON.stringify(rk2)+'. Ghi chú DOC: khung xác nhận là thẻ details không có nút Hủy riêng, đóng bằng cách bấm lại "Xóa tất cả".');
await pa.click('#clearCartPanel summary');await pa.waitForTimeout(200);
await pa.click('#clearCartPanel button:has-text("Xác nhận xóa tất cả")');await pa.waitForLoadState('domcontentloaded');await pa.waitForTimeout(800);
const e2=await pa.evaluate(()=>document.body.innerText.includes('Giỏ hàng đang trống'));await L.shot(pa,'g2_uc16_3_02');
rec('TC-UC16.3-02',e2?'Đạt':'Không đạt','Bấm "Xóa tất cả" (khung xác nhận "'+openAfter.txt+'") rồi "Xác nhận xóa tất cả": trang chuyển về giỏ với "Giỏ hàng đang trống" = '+e2+'; biểu tượng giỏ '+(await count(pa))+'. Ưu đãi live trong phiên cũng bị xóa cùng (unset live_cart_offers, không có ưu đãi live trong dữ liệu thử).','evidence/g2_uc16_3_02.png');
// 04 loi xoa dong
await add(pa,920001,1);await add(pa,920005,1);await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded'});
dialogs=[];
await pa.route('**/index.php?r=giohang',r=>r.request().method()==='POST'?r.abort('connectionreset'):r.continue());
await pa.click("tr.cart-item[data-product-id='920001'] .btn-delete");await pa.waitForTimeout(1500);
const rs=await rows(pa);await L.shot(pa,'g2_uc16_3_04');await pa.unroute('**/index.php?r=giohang');
await pa.reload();const rs2=await rows(pa);
rec('TC-UC16.3-04',dialogs.includes('Không thể xóa sản phẩm lúc này. Vui lòng thử lại.')&&rs2.length===2?'Đạt':'Không đạt','Giả lập mất kết nối (page.route abort) khi xóa dòng 920001: hộp thoại '+JSON.stringify(dialogs)+'; giỏ trên giao diện '+JSON.stringify(rs)+'; sau tải lại '+JSON.stringify(rs2),'evidence/g2_uc16_3_04.png');
// 05 csrf
await pa.evaluate(()=>{document.querySelector('#clearCartPanel input[name=csrf]').value='het-han'});
const resp=await pa.evaluate(async()=>{const f=document.querySelector('#clearCartPanel form');const r=await fetch(f.action,{method:'POST',body:new FormData(f),credentials:'same-origin'});return {s:r.status,t:(await r.text()).slice(0,200)}});
await pa.evaluate(()=>{document.querySelector('#clearCartPanel').open=true});
await pa.click('#clearCartPanel button:has-text("Xác nhận xóa tất cả")');await pa.waitForLoadState('domcontentloaded');await pa.waitForTimeout(600);
const body5=await pa.evaluate(()=>document.body.innerText.trim().slice(0,120));await L.shot(pa,'g2_uc16_3_05');
await pa.goto(BASE+'giohang');const rs5=await rows(pa);
rec('TC-UC16.3-05',resp.s===403&&resp.t==='Vui lòng tải lại trang giỏ hàng rồi thử lại.'?'Đạt':'Không đạt','Đổi mã csrf của biểu mẫu thành giá trị cũ rồi xác nhận xóa tất cả: HTTP '+resp.s+' "'+resp.t+'"; trình duyệt hiển thị trang chỉ có chữ "'+body5+'" (không có giao diện); giỏ vẫn giữ '+JSON.stringify(rs5),'evidence/g2_uc16_3_05.png');
await clear(pa);
await sa.browser.close();
})().catch(e=>{console.error(e);process.exit(1)});
