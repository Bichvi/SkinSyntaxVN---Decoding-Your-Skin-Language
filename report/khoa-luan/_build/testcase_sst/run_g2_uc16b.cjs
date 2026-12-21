const {L,sess,A,B,q,rec}=require('./g2common.cjs');
const BASE='http://localhost:8090/index.php?r=';
const post=(page,route,obj)=>page.evaluate(async([route,obj])=>{const fd=new FormData();for(const k in obj)fd.set(k,obj[k]);const r=await fetch('/index.php?r='+route,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}});return {s:r.status,t:(await r.text()).slice(0,300)}},[route,obj]);
const add=(page,id,qty)=>post(page,'them_gio_hang_ajax',{product_id:String(id),quantity:String(qty)});
const toast=async(p)=>{await p.waitForFunction(()=>{const t=document.querySelector('[data-cart-toast]');return t&&t.textContent.trim()&&t.style.opacity==='1'},null,{timeout:10000});return p.textContent('[data-cart-toast]');};
const clear=async(p)=>{await p.goto(BASE+'giohang',{waitUntil:"domcontentloaded",timeout:60000});const has=await p.$('#clearCartPanel');if(has){await Promise.all([p.waitForNavigation({waitUntil:"domcontentloaded",timeout:60000}),p.evaluate(()=>{document.querySelector('#clearCartPanel form').submit()})]);}};
const count=(p)=>p.evaluate(()=>(document.getElementById('headerCartCount')||{}).textContent||'');
const detail=async(p,id)=>{await p.goto(BASE+'chitiet&id='+id,{waitUntil:"domcontentloaded",timeout:60000});await p.waitForSelector('.detail-buy__button--add');await p.waitForTimeout(700);};
const rows=(p)=>p.evaluate(()=>[...document.querySelectorAll('.cart-item')].map(r=>r.dataset.productId+' qty='+r.querySelector('.qty-input').value+' dong='+r.querySelector('.line-total').textContent.trim()));
const sum=(p)=>p.evaluate(()=>({sub:document.getElementById('subtotalValue')?.textContent,tot:document.getElementById('totalValue')?.textContent,pill:document.getElementById('cartCountPill')?.textContent}));
(async()=>{
L.flush();
const sa=await sess(A);const pa=sa.page;let dialogs=[];pa.on('dialog',async d=>{dialogs.push(d.message());await d.accept();});pa.setDefaultTimeout(45000);
await clear(pa);
await clear(pa);
await add(pa,920001,1);await add(pa,920005,1);await pa.goto(BASE+'giohang',{waitUntil:"domcontentloaded",timeout:60000});const row1="tr.cart-item[data-product-id='920001']";
// 02: nhap 0
await pa.fill(row1+' .qty-input','0');await pa.press(row1+' .qty-input','Tab');await pa.waitForTimeout(3500);
const a2=await pa.evaluate((s)=>({line:document.querySelector(s+' .line-total').textContent.trim(),val:document.querySelector(s+' .qty-input').value}),row1);
await pa.reload();const rl2=await rows(pa);
rec('TC-UC16.2-02',a2.val==='1'&&/920001 qty=1/.test(rl2.join('|'))?'Đạt':'Không đạt','Nhập số lượng 0 rồi rời ô: ô nhập về '+a2.val+', thành tiền "'+a2.line+'"; tải lại trang giỏ: '+JSON.stringify(rl2));
// ===== 16.3
await clear(pa);await add(pa,920001,1);await add(pa,920005,1);
await pa.goto(BASE+'giohang',{waitUntil:"domcontentloaded",timeout:60000});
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
await pa.goto(BASE+'giohang',{waitUntil:"domcontentloaded",timeout:60000});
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
await add(pa,920001,1);await add(pa,920005,1);await pa.goto(BASE+'giohang',{waitUntil:"domcontentloaded",timeout:60000});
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
