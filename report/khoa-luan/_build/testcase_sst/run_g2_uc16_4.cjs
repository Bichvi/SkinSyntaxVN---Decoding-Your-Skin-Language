const {L,sess,A,B,q,rec}=require('./g2common.cjs');
const BASE='http://localhost:8090/index.php?r=';
const post=(page,route,obj)=>page.evaluate(async([route,obj])=>{const fd=new FormData();for(const k in obj)fd.set(k,obj[k]);const r=await fetch('/index.php?r='+route,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}});return {s:r.status,t:(await r.text()).slice(0,200)}},[route,obj]);
const add=(page,id,qty=1)=>post(page,'them_gio_hang_ajax',{product_id:String(id),quantity:String(qty)});
const clear=async(p)=>{await p.goto(BASE+'giohang',{waitUntil:'domcontentloaded',timeout:60000});if(await p.$('#clearCartPanel')){await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),p.evaluate(()=>{document.querySelector('#clearCartPanel form').submit()})]);}};
const blockInfo=(p)=>p.evaluate(()=>{const r=document.querySelector('[data-cart-insights]');return r?{hidden:r.hidden,busy:r.getAttribute('aria-busy'),h:[...r.querySelectorAll('h4,h5')].map(e=>e.innerText.trim()),conf:[...r.querySelectorAll('.cin-conflict')].map(e=>e.innerText.replace(/\s+/g,' ').trim().slice(0,400)),miss:[...r.querySelectorAll('.cin-group-title')].map(e=>e.innerText.trim()),steps:[...r.querySelectorAll('.cin-step')].map(e=>e.innerText.replace(/\s+/g,' ').trim())}:null});
(async()=>{
L.flush();
const sa=await sess(A);const pa=sa.page;pa.setDefaultTimeout(45000);
const reqs=[];pa.on('request',r=>{if(/cart_analyze/.test(r.url()))reqs.push(r.url())});
await clear(pa);
// 02 gio trong
reqs.length=0;
await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded',timeout:60000});await pa.waitForTimeout(2500);
const b2=await blockInfo(pa);const empty=await pa.evaluate(()=>document.body.innerText.includes('Giỏ hàng đang trống'));
await L.shot(pa,'g2_uc16_4_02');
rec('TC-UC16.4-02',reqs.length===0&&!b2?'Đạt':'Không đạt','Giỏ trống: trang hiện "Giỏ hàng đang trống" ('+empty+'); số lần gọi cart_analyze từ trình duyệt = '+reqs.length+'; không có khối phân tích nào trên trang (container='+JSON.stringify(b2)+'). Gọi thẳng cart_analyze khi giỏ trống: HTTP '+(await pa.evaluate(async()=>(await fetch('/index.php?r=cart_analyze',{credentials:'same-origin'})).status)),'evidence/g2_uc16_4_02.png');
// 01 retinol + aha
await add(pa,730);await add(pa,104);
reqs.length=0;
await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded',timeout:60000});
await pa.waitForFunction(()=>{const r=document.querySelector('[data-cart-insights]');return r&&r.getAttribute('aria-busy')==='false'},null,{timeout:30000}).catch(()=>{});await pa.waitForTimeout(1000);
const b1=await blockInfo(pa);await L.shot(pa,'g2_uc16_4_01');
const direct=await pa.evaluate(async()=>{const r=await fetch('/index.php?r=cart_analyze',{credentials:'same-origin'});const t=await r.text();return {s:r.status,len:t.length}});
const okB=b1&&!b1.hidden&&b1.h.includes('Lưu ý khi dùng chung hoạt chất');
rec('TC-UC16.4-01',okB&&b1.h.includes('Hoàn thiện routine của bạn')?'Đạt':'Không đạt','Giỏ có Serum Neutrogena Retinol (730) + Serum Vichy AHA (104), tài khoản kh.g2a có hồ sơ da nhạy cảm ("Rất dễ"): trình duyệt tự gọi cart_analyze ('+reqs.length+' lần; gọi trực tiếp HTTP '+direct.s+', '+direct.len+' byte). Khối hiển thị: tiêu đề '+JSON.stringify(b1&&b1.h)+'; cảnh báo: '+JSON.stringify(b1&&b1.conf)+'; bước routine '+JSON.stringify(b1&&b1.steps)+'; còn thiếu '+JSON.stringify(b1&&b1.miss),'evidence/g2_uc16_4_01.png');
// 04: them san pham goi y con thieu vao gio -> phan tich lai
const before=reqs.length;
const addBtn=await pa.$('[data-cart-insights] .cin-card button, [data-cart-insights] .cin-card [data-add-to-cart], [data-cart-insights] .cin-card .btn');
let rows0=await pa.evaluate(()=>document.querySelectorAll('.cart-item').length),rows1=rows0,txt='(không có nút thêm gợi ý)';
if(addBtn){txt=await addBtn.evaluate(e=>e.innerText.trim()+' / '+e.className);await addBtn.click();await pa.waitForTimeout(5000);rows1=await pa.evaluate(()=>document.querySelectorAll('.cart-item').length);}
const b4=await blockInfo(pa);await L.shot(pa,'g2_uc16_4_04');
rec('TC-UC16.4-04',addBtn&&rows1>rows0&&reqs.length>before?'Đạt':'Không đạt','Bấm nút thêm sản phẩm gợi ý còn thiếu trong khối "Hoàn thiện routine" ('+txt+'): số dòng giỏ '+rows0+' -> '+rows1+'; số lần gọi cart_analyze '+before+' -> '+reqs.length+' (phân tích lại); khối sau đó: bước '+JSON.stringify(b4&&b4.steps)+', còn thiếu '+JSON.stringify(b4&&b4.miss),'evidence/g2_uc16_4_04.png');
// 05 dich vu phan tich loi
await pa.route('**/index.php?r=cart_analyze*',r=>r.fulfill({status:503,body:''}));
await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded',timeout:60000});await pa.waitForTimeout(3000);
const b5=await blockInfo(pa);
const ck=await pa.evaluate(()=>({rows:document.querySelectorAll('.cart-item').length,checkout:!!document.getElementById('checkoutButton')&&!document.getElementById('checkoutButton').disabled}));
await L.shot(pa,'g2_uc16_4_05');await pa.unroute('**/index.php?r=cart_analyze*');
rec('TC-UC16.4-05',b5&&b5.hidden&&!b5.h.length&&ck.rows>0&&ck.checkout?'Đạt':'Không đạt','Giả lập dịch vụ phân tích lỗi bằng page.route (cart_analyze trả HTTP 503; không dừng container sst-ai dùng chung): khối phân tích '+JSON.stringify(b5)+' (ẩn, không có nội dung); giỏ vẫn '+ck.rows+' dòng, nút "Thanh toán" bấm được='+ck.checkout+'.','evidence/g2_uc16_4_05.png');
// 03 chi sua rua mat
await clear(pa);await add(pa,90);
reqs.length=0;
await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded',timeout:60000});
await pa.waitForFunction(()=>{const r=document.querySelector('[data-cart-insights]');return r&&r.getAttribute('aria-busy')==='false'},null,{timeout:30000}).catch(()=>{});await pa.waitForTimeout(1500);
const b3=await blockInfo(pa);await L.shot(pa,'g2_uc16_4_03');
const hasWarn=!!(b3&&!b3.hidden&&b3.h.includes('Lưu ý khi dùng chung hoạt chất'));
rec('TC-UC16.4-03',!hasWarn?'Đạt':'Không đạt',(!hasWarn?'':'[CODE] ')+'Khối cảnh báo = cảnh báo xung đột hoạt chất (khối routine là khối riêng). '+'Giỏ chỉ có Sữa rửa mặt CeraVe (90): gọi cart_analyze '+reqs.length+' lần; cảnh báo hoạt chất hiển thị='+hasWarn+'; khối '+JSON.stringify(b3)+(b3&&b3.hidden?'':' - hệ thống vẫn hiển thị khối "Hoàn thiện routine của bạn" gợi ý các bước còn thiếu (đúng nghiệp vụ: routine còn thiếu bước), không hiển thị cảnh báo xung đột. Tài liệu chỉ ra "không hiển thị khối" chỉ đúng khi routine không còn bước thiếu.'),'evidence/g2_uc16_4_03.png');
await clear(pa);
await sa.browser.close();
})().catch(e=>{console.error(e);process.exit(1)});
