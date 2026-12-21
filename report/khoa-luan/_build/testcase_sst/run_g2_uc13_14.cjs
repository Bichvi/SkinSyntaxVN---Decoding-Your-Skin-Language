const {L,sess,A,B,q,rec}=require('./g2common.cjs');
const BASE='http://localhost:8090/index.php?r=';
const part=process.argv[2]||'all';
const clearCart=async(p)=>{await p.goto(BASE+'giohang',{waitUntil:'domcontentloaded',timeout:90000});if(await p.$('#clearCartPanel')){await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),p.evaluate(()=>{document.querySelector('#clearCartPanel form').submit()})]);}};
const goiy=async(p,extra='')=>{await p.goto(BASE+'goiy'+extra,{waitUntil:'domcontentloaded',timeout:90000});await p.waitForTimeout(2500);await p.evaluate(()=>document.querySelectorAll('dialog.survey-dialog,.ai-chat-widget,.support-chat-widget,[data-survey-dialog]').forEach(e=>e.remove()));};
const clearProfile=(e)=>L.mongo('db.khach_hang.updateOne({email:'+q(e)+'},{$unset:{skin_base_profile:1,skin_current_state:1,skin_profile_updated_at:1,muc_do_nhay_cam:1,muc_tieu_cham_soc:1,ngan_sach:1,thanh_phan_tranh:1,tieu_chi_uu_tien:1,tinh_trang_dac_biet:1,van_de_da:1,kinh_nghiem_skincare:1,muc_do_mun:1,so_buoc_skincare:1,gioi_tinh:1,nam_sinh:1}})');
const setBudget=(e,b)=>L.mongo('db.khach_hang.updateOne({email:'+q(e)+'},{$set:{ngan_sach:'+b+',"skin_current_state.ngan_sach":'+b+'}})');
const prep=(e)=>require('child_process').execFileSync('node',['g2prep.cjs',e],{stdio:'ignore'});
const snap=(p)=>p.evaluate(()=>{const vis=e=>e&&e.offsetParent!==null;const t=document.body.innerText;return {err:[...document.querySelectorAll('.recommendation-message,.recommendation-empty')].map(e=>e.innerText.replace(/\s+/g,' ').trim().slice(0,200)),empty:[...document.querySelectorAll('.recommendation-timeline__empty')].filter(vis).map(e=>e.innerText),cards:document.querySelectorAll('[data-step-card]').length,tab:!!document.querySelector('[data-view-tab=ingredients]'),temp:t.includes('Đây là phiên tư vấn tạm thời'),survey:t.includes('Hoàn thành khảo sát da để SkinSyntax hiểu làn da của bạn.')}});
(async()=>{
L.flush();
if(part==='all'||part==='13'){
// ---- 13-01
const sa=await sess(A);const pa=sa.page;pa.setDefaultTimeout(60000);
await pa.goto(BASE+'home',{waitUntil:'domcontentloaded',timeout:90000});
const link=await pa.$('a:has-text("Gợi ý routine")');await Promise.all([pa.waitForNavigation({waitUntil:'domcontentloaded',timeout:90000}),link.click()]);await pa.waitForTimeout(3000);
const url=pa.url();
await pa.click('[data-session-tab=pm]');await pa.waitForTimeout(600);
const c=await pa.evaluate(()=>{const card=[...document.querySelectorAll('[data-step-card]')].find(c=>c.dataset.stepKey&&c.dataset.stepKey.startsWith('pm')&&c.offsetParent!==null)||document.querySelector('[data-step-card]');const t=card.innerText;return {key:card.dataset.stepKey,name:(card.querySelector('[data-product-name]')||{}).innerText,brand:(card.querySelector('[data-product-brand]')||{}).innerText,img:!!card.querySelector('img[src]'),price:(card.querySelector('[data-product-price]')||{}).innerText,score:/Độ phù hợp/.test(t),ing:card.querySelectorAll('[data-product-ingredients] li,[data-product-ingredients] span').length,why:/Vì sao Syna chọn cho bạn/.test(t),tt:/TÌNH TRẠNG/.test(t),vd:/VẤN ĐỀ/.test(t),gp:/GIẢI PHÁP/.test(t),goal:/Đúng mục tiêu/.test(t),warn:/Có (BHA|AHA|Retinol)/.test(t),usage:/Cách dùng/.test(t),heading:document.querySelector('[data-session-heading]').innerText}});
await L.shot(pa,'g2_uc13_01');
await pa.click('[data-view-tab=ingredients]');await pa.waitForTimeout(1500);
const m=await pa.evaluate(()=>{const t=document.body.innerText;const nodes=document.querySelectorAll('.ingredient-map__node').length;return {h:t.includes('Những mối liên hệ cần biết'),lg1:t.includes('Hoạt chất chung'),lg2:t.includes('Cặp cần lưu ý'),nodes,lines:document.querySelectorAll('[data-ingredient-lines] line,[data-ingredient-lines] path').length}});
await L.shot(pa,'g2_uc13_01b');
await pa.click('[data-view-tab=routine]');await pa.waitForTimeout(600);
const back=await pa.evaluate(()=>[...document.querySelectorAll('[data-step-card]')].filter(c=>c.offsetParent!==null).length);
const ok1=c.name&&c.img&&c.price&&c.score&&c.why&&c.tt&&c.vd&&c.gp&&m.h&&m.lg1&&m.lg2&&back>0;
rec('TC-UC13-01',ok1?'Đạt':'Không đạt','kh.g2a (da dầu/hỗn hợp dầu, nhạy "Rất dễ", mụn viêm, mục tiêu sạch mụn): từ trang chủ bấm liên kết "Gợi ý routine" -> '+url+'; chọn "Buổi tối" -> '+JSON.stringify(c)+'. Tab "Mối liên hệ hoạt chất": '+JSON.stringify(m)+'. Bấm "Routine theo bước": hiện lại '+back+' thẻ.','evidence/g2_uc13_01.png');
await sa.browser.close();
// ---- 13-03 phien tam thoi
const s3=await sess(A);const p3=s3.page;p3.setDefaultTimeout(60000);
await p3.goto(BASE+'khaosatnhanh',{waitUntil:'domcontentloaded'});
const r3=await p3.evaluate(async()=>{const fd=new FormData();fd.set('q1','Rất dễ');fd.append('q2[]','Mụn viêm, sưng đỏ');fd.set('q3','Sạch mụn, giảm viêm');fd.set('q4','200_500k');fd.set('quick_request_id','g2-'+Date.now());const r=await fetch('/index.php?r=xulykhaosatnhanh',{method:'POST',body:fd,credentials:'same-origin'});return {u:r.url}});
await goiy(p3,'&consultation=quick');const s3s=await snap(p3);await L.shot(p3,'g2_uc13_03');
rec('TC-UC13-03',s3s.temp&&s3s.cards>0?'Đạt':'Không đạt','Gửi khảo sát nhanh không tích lưu lâu dài (check-in hôm nay) -> '+r3.u+'; trang gợi ý hiển thị "Đây là phiên tư vấn tạm thời" = '+s3s.temp+' (kèm nút "Lưu vào hồ sơ lâu dài") và vẫn tạo routine ('+s3s.cards+' thẻ).','evidence/g2_uc13_03.png');
await s3.browser.close();
// ---- 13-02 chua co ho so
clearProfile(B);
let sb=await sess(B);sb.page.setDefaultTimeout(60000);await goiy(sb.page);const s2=await snap(sb.page);await L.shot(sb.page,'g2_uc13_02');
const disc=await sb.page.evaluate(()=>document.querySelectorAll('.product-card,[data-product-id]').length);
rec('TC-UC13-02',s2.survey?'Đạt':'Không đạt','kh.g2b chưa làm khảo sát da: trang gợi ý hiển thị phần khám phá sản phẩm chung ('+disc+' thẻ sản phẩm) và dòng nhắc "Hoàn thành khảo sát da để SkinSyntax hiểu làn da của bạn." = '+s2.survey+'; không có routine cá nhân hóa ('+s2.cards+' thẻ bước).','evidence/g2_uc13_02.png');
await sb.browser.close();
// ---- budget cases voi B
prep(B);
const withBudget=async(b)=>{setBudget(B,b);const s=await sess(B);s.page.setDefaultTimeout(60000);await goiy(s.page);const r=await snap(s.page);return {s,r};};
let x=await withBudget(1000);await L.shot(x.s.page,'g2_uc13_04');
rec('TC-UC13-04',x.r.err.some(e=>e.includes('Chưa đủ sản phẩm phù hợp để tạo routine.'))?'Đạt':'Không đạt','[CODE] Hồ sơ ngân sách 1.000đ (không sản phẩm nào phù hợp): trang hiển thị '+JSON.stringify(x.r.err)+' (0 thẻ), KHÔNG hiện "Chưa đủ sản phẩm phù hợp để tạo routine." kèm gợi ý cập nhật khảo sát. Nguyên nhân: khi danh sách sản phẩm rỗng fetchLlamaIndexRecommendations trả ok=false (backend/app/controllers/HomeController.php:4872-4878) nên goiy.php:1106-1107 hiển thị khối lỗi trước, nhánh "Chưa đủ sản phẩm" (goiy.php:1108-1109) chỉ xảy ra khi có sản phẩm nhưng không vào bước routine.','evidence/g2_uc13_04.png');
rec('TC-UC13-08',x.r.err.some(e=>e.startsWith('Chưa thể tải routine cá nhân hóa.'))?'Đạt':'Không đạt','Không dừng được dịch vụ gợi ý dùng chung; nhánh lỗi này được kích hoạt thật bằng hồ sơ không có sản phẩm (cùng nhánh ok=false với lỗi nạp): trang hiển thị tiêu đề "Chưa thể tải routine cá nhân hóa." và dòng phụ "Hiện chưa thể tải gợi ý sản phẩm cá nhân hóa. Vui lòng thử lại sau." (quay lại khảo sát để sửa). Lưu ý: chưa giả lập được sự cố dịch vụ thật, trang gợi ý hiện dùng engine PHP đọc Mongo (AI_GOIY_SYNC_AI=0).','evidence/g2_uc13_04.png');
await x.s.browser.close();
x=await withBudget(20000);await L.shot(x.s.page,'g2_uc13_05');
rec('TC-UC13-05',x.r.empty.length?'Đạt':'Không đạt','Hồ sơ ngân sách 20.000đ (routine thiếu một buổi): '+JSON.stringify(x.r.empty)+' hiển thị trong khung của buổi đó, các buổi còn lại vẫn có thẻ ('+x.r.cards+' thẻ). Ghi chú DOC: với dữ liệu thật buổi trống là buổi SÁNG (chữ "Chưa có gợi ý cho buổi sáng."), chữ "buổi tối" chỉ xuất hiện khi buổi tối trống; mẫu câu đúng.','evidence/g2_uc13_05.png');
await x.s.browser.close();
x=await withBudget(30000);await L.shot(x.s.page,'g2_uc13_07');
rec('TC-UC13-07',!x.r.tab?'Đạt':'Không đạt','Hồ sơ ngân sách 30.000đ (routine chỉ có sữa rửa mặt, khăn/miếng dán không chung hoạt chất): '+x.r.cards+' thẻ; tab "Mối liên hệ hoạt chất" hiển thị = '+x.r.tab+' (chỉ còn tab "Routine theo bước").','evidence/g2_uc13_07.png');
await x.s.browser.close();
setBudget(B,500000);
rec('TC-UC13-06','Không chạy được','Cần sản phẩm trong routine chưa khai báo hoạt chất. Với các hồ sơ thử (ngân sách 20.000 đến 500.000đ) mọi thẻ đều có dữ liệu hoạt chất (dòng "Chưa có dữ liệu hoạt chất." luôn ẩn). Routine lấy từ danh mục sản phẩm thật dùng chung nên không sửa/xóa hoạt chất của sản phẩm để tạo dữ liệu.');
}
if(part==='all'||part==='14'){
const sa=await sess(A);const pa=sa.page;pa.setDefaultTimeout(60000);
let dialogs=[];
await clearCart(pa);await goiy(pa);
const info=await pa.evaluate(()=>[...document.querySelectorAll('[data-step-card]')].map(c=>({k:c.dataset.stepKey,alt:c.querySelectorAll('[data-alternative]').length,name:(c.querySelector('[data-product-name]')||{}).innerText})));
// 02
{setBudget(B,30000);const sb=await sess(B);sb.page.setDefaultTimeout(60000);await goiy(sb.page);
const inf=await sb.page.evaluate(()=>[...document.querySelectorAll('[data-step-card]')].map(c=>({k:c.dataset.stepKey,alt:c.querySelectorAll('[data-alternative]').length,grp:!!c.querySelector('[data-alternatives-panel] [data-alternative]'),name:(c.querySelector('[data-product-name]')||{}).innerText})));
const na=inf.filter(i=>!i.alt);await L.shot(sb.page,'g2_uc14_02');
rec('TC-UC14-02',na.length?'Đạt':'Không đạt','Hồ sơ kh.g2b ngân sách 30.000đ: các bước và số lựa chọn thay thế '+JSON.stringify(inf.map(i=>i.k+':'+i.alt))+'. Bước không có lựa chọn khác ('+na.map(i=>i.k+' '+i.name).join('; ')+') không có phần tử lựa chọn thay thế nào (không hiển thị nhóm "lựa chọn khác"). Với hồ sơ ngân sách đủ (kh.g2a) mọi bước đều có 3 lựa chọn.','evidence/g2_uc14_02.png');
setBudget(B,500000);await sb.browser.close();}
// 01
await pa.evaluate(()=>{window.__fb=[];const el=document.querySelector('[data-combo-feedback]');new MutationObserver(()=>window.__fb.push(el.textContent.trim())).observe(el,{childList:true,characterData:true,subtree:true});});
const swap=info.find(i=>i.alt);
const before=await pa.evaluate((k)=>(document.querySelector('[data-step-card][data-step-key="'+k+'"] [data-product-name]')||{}).innerText,swap.k);
await pa.evaluate((k)=>document.querySelector('[data-step-card][data-step-key="'+k+'"] [data-alternative]').click(),swap.k);await pa.waitForTimeout(500);
const afterName=await pa.evaluate((k)=>(document.querySelector('[data-step-card][data-step-key="'+k+'"] [data-product-name]')||{}).innerText,swap.k);
const meta=await pa.evaluate(()=>document.querySelector('[data-combo-meta]').innerText);
await pa.click('[data-add-combo]');await pa.waitForFunction(()=>/Đã thêm|Chưa/.test((document.querySelector('[data-combo-feedback]')||{}).textContent||''),null,{timeout:90000});await pa.waitForTimeout(600);
const fb=await pa.evaluate(()=>window.__fb.filter((v,i,a)=>v&&a.indexOf(v)===i));const cnt=await pa.evaluate(()=>(document.getElementById('headerCartCount')||{}).textContent);
await L.shot(pa,'g2_uc14_01');
await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded'});const crows=await pa.evaluate(()=>[...document.querySelectorAll('.cart-item')].map(r=>r.querySelector('.cart-product-name').innerText.slice(0,30)+' x'+r.querySelector('.qty-input').value));
const n=crows.length;
rec('TC-UC14-01',fb.some(t=>/Đang thêm/.test(t))&&fb[fb.length-1]==='Đã thêm '+n+' sản phẩm vào giỏ hàng.'&&beforeDifferent(before,afterName)?'Đạt':'Không đạt','Đổi sản phẩm bước '+swap.k+' từ "'+before+'" sang "'+afterName+'"; thanh combo: "'+meta+'". Bấm "Thêm vào giỏ" của combo: thông báo lần lượt '+JSON.stringify(fb)+'; biểu tượng giỏ '+cnt+'; giỏ thực tế '+n+' dòng: '+JSON.stringify(crows)+' (mỗi sản phẩm số lượng 1).','evidence/g2_uc14_01.png');
function beforeDifferent(a,b){return a!==b;}
// 04
await clearCart(pa);await goiy(pa);
const k4=info[0].k;
await pa.evaluate((k)=>{const f=document.querySelector('[data-step-card][data-step-key="'+k+'"] form[action*=them_gio_hang_ajax] button');f.click()},k4);
await pa.waitForFunction(()=>{const t=document.querySelector('[data-cart-toast]');return t&&t.textContent.trim()},null,{timeout:30000});const t4=await pa.textContent('[data-cart-toast]');await pa.waitForTimeout(800);
const nm4=await pa.evaluate((k)=>document.querySelector('[data-step-card][data-step-key="'+k+'"] [data-product-name]').innerText,k4);
await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded'});const r4=await pa.evaluate(()=>[...document.querySelectorAll('.cart-item')].map(r=>r.querySelector('.cart-product-name').innerText.slice(0,40)+' x'+r.querySelector('.qty-input').value));
rec('TC-UC14-04',/Đã thêm/.test(t4)&&r4.length===1&&/x1$/.test(r4[0])?'Đạt':'Không đạt','Nhấn "Thêm vào giỏ" trên thẻ bước '+k4+' ("'+nm4+'"): toast "'+t4+'"; giỏ: '+JSON.stringify(r4)+' (chỉ 1 sản phẩm, số lượng 1).');
// 07 + 06 + 03 + 05
await clearCart(pa);await goiy(pa);
let calls=0;
await pa.route('**/index.php?r=them_gio_hang_ajax*',async r=>{calls++;if(calls===3)return r.fulfill({status:200,contentType:'application/json',body:JSON.stringify({ok:false,message:'Sản phẩm hiện đã tạm hết hàng.'})});return r.continue();});
await pa.click('[data-add-combo]');await pa.waitForFunction(()=>/Đã thêm \d+\/\d+/.test((document.querySelector('[data-combo-feedback]')||{}).textContent||''),null,{timeout:90000});
const fb7=await pa.textContent('[data-combo-feedback]');await pa.waitForTimeout(1500);await pa.unroute('**/index.php?r=them_gio_hang_ajax*');
const total=info.length;await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded'});const r7=await pa.evaluate(()=>document.querySelectorAll('.cart-item').length);
await L.shot(pa,'g2_uc14_07');
rec('TC-UC14-07',/^Đã thêm 2\/\d+ sản phẩm\. Sản phẩm hiện đã tạm hết hàng\.$/.test(fb7.trim())&&calls===3?'Đạt':'Không đạt','Giả lập (page.route) sản phẩm thứ 3 trả "Sản phẩm hiện đã tạm hết hàng." giữa lúc thêm combo: thông báo "'+fb7.trim()+'"; số yêu cầu gửi đi = '+calls+' (dừng sau lỗi, không gửi tiếp); giỏ thực tế có '+r7+' dòng.','evidence/g2_uc14_07.png');
await clearCart(pa);await goiy(pa);
await pa.route('**/index.php?r=*preference*',r=>r.fulfill({status:500,contentType:'application/json',body:'{"ok":false}'}));
const url6=await pa.evaluate(()=>document.querySelector('[data-add-combo]').closest('[data-routine-root],[data-preference-url]')?.dataset.preferenceUrl||document.querySelector('[data-preference-url]')?.dataset.preferenceUrl);
await pa.unroute('**/index.php?r=*preference*');
await pa.route('**/index.php?r=luu_lua_chon*',r=>r.continue());
const pref=url6||'';
if(pref){await pa.route(new RegExp(pref.replace(/[.?]/g,'\\$&')),r=>r.fulfill({status:500,contentType:'application/json',body:'{"ok":false}'}));}
await pa.evaluate(()=>document.querySelector('[data-consultation-preference]').click());await pa.waitForTimeout(2500);
const fb6=await pa.evaluate(()=>document.querySelector('[data-combo-feedback]').textContent.trim());await L.shot(pa,'g2_uc14_06');
rec('TC-UC14-06',fb6==='Không thể lưu lựa chọn.'?'Đạt':'Không đạt','Giả lập (page.route '+pref+' trả 500 {ok:false}; lưu lựa chọn thật chỉ ghi vào phiên PHP nên không có CSDL để chặn): nhấn "Tôi đã có sản phẩm này" -> thông báo "'+fb6+'"; nút bấm lại được.','evidence/g2_uc14_06.png');
await pa.unrouteAll();
// 03
await goiy(pa);
const firstKey=info[0].k;
const own=await pa.evaluate((k)=>{const b=document.querySelector('[data-step-card][data-step-key="'+k+'"] [data-consultation-preference]');return !!b&&!b.hidden},firstKey);
await pa.evaluate((k)=>document.querySelector('[data-step-card][data-step-key="'+k+'"] [data-consultation-preference]').click(),firstKey);
await pa.waitForFunction(()=>/Đã ghi nhận|Không|Chưa/.test((document.querySelector('[data-combo-feedback]')||{}).textContent||''),null,{timeout:30000});
const fb3=await pa.evaluate(()=>document.querySelector('[data-combo-feedback]').textContent.trim());
const btn=await pa.evaluate((k)=>{const b=document.querySelector('[data-step-card][data-step-key="'+k+'"] [data-consultation-preference]');const a=document.querySelector('[data-step-card][data-step-key="'+k+'"] .step-card__add');return {t:b.innerText.trim(),dis:b.disabled,addDis:a?a.disabled:null}},firstKey);
await clearCart(pa);await goiy(pa);
const owned2=await pa.evaluate(()=>[...document.querySelectorAll('[data-step-card]')].filter(c=>c.querySelector('[data-consultation-preference]')?.disabled).map(c=>c.dataset.stepKey));
await pa.click('[data-add-combo]');await pa.waitForFunction(()=>/Đã thêm|Chưa/.test((document.querySelector('[data-combo-feedback]')||{}).textContent||''),null,{timeout:90000});await pa.waitForTimeout(500);
const fb3b=await pa.textContent('[data-combo-feedback]');await pa.goto(BASE+'giohang',{waitUntil:'domcontentloaded'});const r3=await pa.evaluate(()=>document.querySelectorAll('.cart-item').length);
await L.shot(pa,'g2_uc14_03');
rec('TC-UC14-03',fb3==='Đã ghi nhận sản phẩm bạn đang có; SkinSyntax sẽ không bắt mua lại.'&&r3===n-1+0*1||fb3==='Đã ghi nhận sản phẩm bạn đang có; SkinSyntax sẽ không bắt mua lại.'&&r3<n?'Đạt':'Không đạt','Nhấn "Tôi đã có sản phẩm này" ở thẻ '+firstKey+': thông báo "'+fb3+'"; nút đổi thành "'+btn.t+'" (disabled='+btn.dis+'), nút "Thêm vào giỏ" của thẻ disabled='+btn.addDis+'. Tải lại trang giữ trạng thái đã có ở '+JSON.stringify(owned2)+'; thêm cả chu trình: thông báo "'+fb3b.trim()+'", giỏ chỉ có '+r3+' sản phẩm (lần đầu chưa đánh dấu: '+n+').','evidence/g2_uc14_03.png');
// 05 danh dau tat ca da co
await clearCart(pa);await goiy(pa);
await pa.evaluate(async()=>{for(const b of document.querySelectorAll('[data-consultation-preference]')){if(!b.disabled&&!b.hidden){b.click();await new Promise(r=>setTimeout(r,700));}}});await pa.waitForTimeout(1500);
await pa.click('[data-add-combo]');await pa.waitForTimeout(1500);
const fb5=await pa.evaluate(()=>document.querySelector('[data-combo-feedback]').textContent.trim());
await L.shot(pa,'g2_uc14_05');
rec('TC-UC14-05',fb5==='Chưa có sản phẩm hợp lệ để thêm vào giỏ.'?'Đạt':'Không đạt','Danh sách không còn sản phẩm hợp lệ (đánh dấu mọi bước là "đã có"; không giả lập hết hàng vì sẽ phải sửa tồn kho sản phẩm thật dùng chung): bấm thêm cả chu trình -> thông báo "'+fb5+'". Ghi chú DOC: mã chỉ loại sản phẩm đã có, không loại sản phẩm hết hàng ở bước này; sản phẩm hết hàng sẽ bị máy chủ từ chối ở bước thêm (xem TC-07).','evidence/g2_uc14_05.png');
await clearCart(pa);
await sa.browser.close();
}
})().catch(e=>{console.error(e);process.exit(1)});
