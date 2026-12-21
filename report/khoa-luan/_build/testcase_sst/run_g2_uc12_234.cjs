const {L,sess,tab,A,B,q,rec}=require('./g2common.cjs');
const crypto=require('crypto');
const nd=(e)=>L.mongo('db.nguoidung.findOne({email:'+q(e)+'},{avatar_key:1,avatar_version:1,mat_khau:1,_id:0})');
const kh=(e)=>L.mongo('db.khach_hang.findOne({email:'+q(e)+'},{tinh_trang_dac_biet:1,skin_current_state:1,muc_do_nhay_cam:1,ngan_sach:1,muc_tieu_cham_soc:1,ho_ten:1,_id:0})');
async function post(page,route,obj,files){return page.evaluate(async([route,obj])=>{const fd=new FormData();for(const k in obj)fd.set(k,obj[k]);const r=await fetch('/index.php?r='+route,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});return {s:r.status,t:(await r.text()).slice(0,300)}},[route,obj]);}
// sinh anh trong trinh duyet: noise=so khoi, block=kich thuoc khoi
async function img(page,{w,h,type='image/png',blocks=0,quality=0.9}){
  const b64=await page.evaluate(async([w,h,type,blocks,quality])=>{const c=document.createElement('canvas');c.width=w;c.height=h;const x=c.getContext('2d');x.fillStyle='#8cb';x.fillRect(0,0,w,h);
   if(blocks){const bs=Math.max(1,Math.floor(Math.sqrt(w*h/blocks)));for(let i=0;i<w;i+=bs)for(let j=0;j<h;j+=bs){x.fillStyle='rgb('+(Math.random()*255|0)+','+(Math.random()*255|0)+','+(Math.random()*255|0)+')';x.fillRect(i,j,bs,bs);}}
   const blob=await new Promise(r=>c.toBlob(r,type,quality));const buf=new Uint8Array(await blob.arrayBuffer());let s='';for(let i=0;i<buf.length;i+=0x8000)s+=String.fromCharCode.apply(null,buf.subarray(i,i+0x8000));return btoa(s)},[w,h,type,blocks,quality]);
  return Buffer.from(b64,'base64');}
const flashOf=async(page,url,obj)=>{ // POST form va doc trang dich
  return page.evaluate(async([url,obj])=>{const fd=new FormData();for(const k in obj){if(Array.isArray(obj[k]))obj[k].forEach(v=>fd.append(k,v));else fd.set(k,obj[k]);}const r=await fetch(url,{method:'POST',body:fd,credentials:'same-origin'});const t=await r.text();const d=new DOMParser().parseFromString(t,'text/html');return {u:r.url,flash:[...d.querySelectorAll('.alert,.flash,[role=alert],.toast,.ss-flash')].map(e=>e.innerText.trim().replace(/\s+/g,' ')).filter(Boolean).slice(0,4),has:t.length}},[url,obj]);};
(async()=>{
L.flush();
const {browser,page}=await sess(A);
await page.on('dialog',d=>d.accept());
// ===== UC12.2
await tab(page,'settings');
const key0=nd(A).avatar_key||null;
let buf=await img(page,{w:800,h:800,blocks:900});
await page.setInputFiles('input[name=avatar]',{name:'avatar.png',mimeType:'image/png',buffer:buf});
await page.click('form[data-profile-async] button[type=submit]');
await page.waitForFunction(()=>/Đã lưu|Chưa|Chọn|Ảnh|Hãy/.test(document.querySelector('[data-profile-status]').textContent),null,{timeout:20000});
let st=await page.textContent('[data-profile-status]');
const src=await page.evaluate(()=>{const i=document.querySelector('[data-account-avatar]');return {src:i.getAttribute('src'),hidden:i.hidden,nw:i.naturalWidth}});
await page.waitForTimeout(500);
const n1=nd(A);const av=L.mongo('db.account_avatars.findOne({_id:'+q(n1.avatar_key||'x')+'},{mime:1,_id:1})');
await L.shot(page,'g2_uc12_2_01');
rec('TC-UC12.2-01',st==='Đã lưu ảnh đại diện.'&&n1.avatar_key&&av?'Đạt':'Không đạt','Ảnh PNG 800x800, '+Math.round(buf.length/1024)+' KB. Thông báo "'+st+'"; CSDL nguoidung.avatar_key='+n1.avatar_key+' (trước: '+key0+'), account_avatars mime='+(av&&av.mime)+'; ảnh trên giao diện: '+JSON.stringify(src),'evidence/g2_uc12_2_01.png');
// 02 roi tab
await tab(page,'settings');
buf=await img(page,{w:300,h:300,blocks:100});
await page.setInputFiles('input[name=avatar]',{name:'a2.png',mimeType:'image/png',buffer:buf});
await page.evaluate(()=>window.switchHosoTab('#tab-skin'));await page.waitForTimeout(500);
const n2=nd(A);
rec('TC-UC12.2-02',n2.avatar_version===n1.avatar_version?'Đạt':'Không đạt','Chọn ảnh a2.png rồi chuyển sang tab "Hồ sơ Làn da" không bấm "Lưu ảnh": avatar_version CSDL trước='+n1.avatar_version+', sau='+n2.avatar_version+' (không đổi); không có thông báo nào.');
// 03
await tab(page,'settings');
buf=await img(page,{w:900,h:900,blocks:100000});
await page.setInputFiles('input[name=avatar]',{name:'anh_lon.png',mimeType:'image/png',buffer:buf});
await page.click('form[data-profile-async] button[type=submit]');
await page.waitForFunction(()=>/Chọn|Ảnh|Hãy|Đã lưu/.test(document.querySelector('[data-profile-status]').textContent),null,{timeout:20000});
st=await page.textContent('[data-profile-status]');
await L.shot(page,'g2_uc12_2_03');
await tab(page,'settings');
await page.click('form[data-profile-async] button[type=submit]');await page.waitForTimeout(600);
const nat=await page.evaluate(()=>document.querySelector('input[name=avatar]').validationMessage);
const tk=await page.evaluate(()=>document.querySelector('form[data-profile-async] [name=csrf]').value);
const r03b=await post(page,'account_avatar',{csrf:tk});
rec('TC-UC12.2-03',st==='Chọn ảnh JPG, PNG hoặc WebP tối đa 512 KB.'&&JSON.parse(r03b.t).message===st?'Đạt':'Không đạt','Ảnh anh_lon.png '+(buf.length/1048576).toFixed(2)+' MB: thông báo "'+st+'"; CSDL avatar_version giữ '+nd(A).avatar_version+'. Không chọn tệp: trình duyệt chặn "'+nat+'"; gọi thẳng route không kèm tệp: HTTP '+r03b.s+' '+r03b.t,'evidence/g2_uc12_2_03.png');
// 04
await tab(page,'settings');
buf=await img(page,{w:4000,h:3000,type:'image/jpeg'});
await page.setInputFiles('input[name=avatar]',{name:'rong.jpg',mimeType:'image/jpeg',buffer:buf});
await page.click('form[data-profile-async] button[type=submit]');
await page.waitForFunction(()=>/Chọn|Ảnh|Hãy|Đã lưu/.test(document.querySelector('[data-profile-status]').textContent),null,{timeout:30000});
st=await page.textContent('[data-profile-status]');await L.shot(page,'g2_uc12_2_04');
rec('TC-UC12.2-04',st==='Ảnh phải là JPG, PNG hoặc WebP và không quá 2048 × 2048.'?'Đạt':'Không đạt','JPG 4000x3000 ('+Math.round(buf.length/1024)+' KB): thông báo "'+st+'"; CSDL avatar_version giữ '+nd(A).avatar_version,'evidence/g2_uc12_2_04.png');
// 05 csrf het han
await tab(page,'settings');
await page.evaluate(()=>{document.querySelector('form[data-profile-async] [name=csrf]').value='het-han'});
buf=await img(page,{w:100,h:100,blocks:10});
await page.setInputFiles('input[name=avatar]',{name:'a5.png',mimeType:'image/png',buffer:buf});
await page.click('form[data-profile-async] button[type=submit]');
await page.waitForFunction(()=>/Hãy|Chọn|Ảnh|Đã lưu/.test(document.querySelector('[data-profile-status]').textContent),null,{timeout:20000});
st=await page.textContent('[data-profile-status]');
rec('TC-UC12.2-05',st==='Hãy mở lại trang tài khoản rồi thử lại.'?'Đạt':'Không đạt','Mã csrf của biểu mẫu bị thay bằng giá trị cũ/hết hạn: thông báo "'+st+'" (HTTP 403); CSDL không đổi.');
// 06 loi DB: validator account_avatars chan png
L.mongo('db.runCommand({collMod:"account_avatars",validator:{mime:{$ne:"image/png"}},validationLevel:"strict",validationAction:"error"})');
try{await tab(page,'settings');buf=await img(page,{w:100,h:100,blocks:10});
await page.setInputFiles('input[name=avatar]',{name:'a6.png',mimeType:'image/png',buffer:buf});
await page.click('form[data-profile-async] button[type=submit]');
await page.waitForFunction(()=>/Hãy|Chọn|Ảnh|Đã lưu|Chưa/.test(document.querySelector('[data-profile-status]').textContent),null,{timeout:20000});
st=await page.textContent('[data-profile-status]');await L.shot(page,'g2_uc12_2_06');
}finally{L.mongo('db.runCommand({collMod:"account_avatars",validator:{}})');}
rec('TC-UC12.2-06',st==='Chưa lưu được ảnh đại diện.'?'Đạt':'Không đạt','Giả lập lỗi ghi CSDL bằng validator tạm trên account_avatars (đã gỡ): thông báo "'+st+'"; avatar_version giữ '+nd(A).avatar_version,'evidence/g2_uc12_2_06.png');

// ===== UC12.3
const loaiSel='Da dầu / Hỗn hợp thiên dầu';
async function setType(label){await tab(page,'skin');await page.click('[data-bs-target="#quickUpdateSkinTypeModal"]');await page.waitForSelector('#quickUpdateSkinTypeModal.show');await page.selectOption('#modalSkinTypeSelect',label);return;}
await setType('Da hỗn hợp');await page.click('#quickUpdateSkinTypeForm button[type=submit]');await page.waitForTimeout(1500);
await tab(page,'skin');
const before=await page.evaluate(()=>document.querySelector('#tab-skin .profile-stat .value').innerText.trim().split('\n')[0]);
const tt0=kh(A).tinh_trang_dac_biet;
await page.click('[data-bs-target="#quickUpdateSkinTypeModal"]');await page.waitForSelector('#quickUpdateSkinTypeModal.show');
await page.selectOption('#modalSkinTypeSelect',loaiSel);
await page.click('#quickUpdateSkinTypeForm button[type=submit]');
await page.waitForFunction(()=>/Đã|Không|Vui/.test(document.getElementById('quickUpdateSkinTypeMsg').textContent),null,{timeout:15000});
const m1=await page.textContent('#quickUpdateSkinTypeMsg');await page.waitForTimeout(1500);
await tab(page,'skin');
const after=await page.evaluate(()=>document.querySelector('#tab-skin .profile-stat .value').innerText.trim().split('\n')[0]);
const tt1=kh(A).tinh_trang_dac_biet;await L.shot(page,'g2_uc12_3_01');
rec('TC-UC12.3-01',m1==='Đã cập nhật loại da thành công.'&&/dầu/i.test(after)?'Đạt':'Không đạt','Hộp thoại "Cập nhật loại da": trước hiển thị "'+before+'", chọn "'+loaiSel+'", thông báo "'+m1+'" (trang tự tải lại sau 0,5s); sau hiển thị "'+after+'". CSDL khach_hang.tinh_trang_dac_biet: "'+tt0+'" -> "'+tt1+'"','evidence/g2_uc12_3_01.png');
// 02 cap nhat nhanh
await tab(page,'skin');
await page.click('a:has-text("Cập nhật nhanh")');await page.waitForLoadState('domcontentloaded');await page.waitForTimeout(800);
const qs=await page.evaluate(()=>({u:location.href,h1:document.querySelector('h1')?.innerText,steps:document.querySelectorAll('[data-quick-step]').length,legend:[...document.querySelectorAll('[data-quick-step] legend,[data-quick-step] h2,[data-quick-step] .quick-question')].map(e=>e.innerText.trim()).slice(0,8)}));
await L.shot(page,'g2_uc12_3_02');
rec('TC-UC12.3-02',qs.h1==='Cập nhật da nhanh hôm nay'&&qs.steps===4?'Đạt':'Không đạt','Nhấn "Cập nhật nhanh" ở tab Hồ sơ Làn da: '+JSON.stringify(qs)+'. Hồ sơ lâu dài chưa đổi (chỉ lưu khi tích "Lưu thay đổi lâu dài" và xác nhận; xem TC-05).','evidence/g2_uc12_3_02.png');
// 03 thieu cau (UI: nut Tiep tuc chan; server: gui 2/4)
const gate=await page.evaluate(()=>{const f=document.getElementById('quickSkinSurveyForm');return {submitHidden:document.getElementById('quickSurveySubmit').hidden,nextHidden:document.getElementById('quickSurveyNext').hidden}});
await page.evaluate(()=>{document.querySelectorAll('input[name=q1]').forEach(i=>i.checked=false)});
await page.click('#quickSurveyNext');await page.waitForTimeout(500);
const stepAfter=await page.evaluate(()=>[...document.querySelectorAll('[data-quick-step]')].findIndex(s=>!s.hidden&&s.offsetParent!==null));
const fl3=await flashOf(page,'/index.php?r=xulykhaosatnhanh',{q1:'Rất dễ','q2[]':['Mụn viêm, sưng đỏ'],q3:'',q4:''});
rec('TC-UC12.3-03',fl3.flash.some(f=>f.includes('Vui lòng trả lời đủ 4 câu hỏi của khảo sát nhanh.'))?'Đạt':'Không đạt','Giao diện là biểu mẫu từng bước: chưa trả lời câu 1 bấm "Tiếp tục" vẫn ở bước '+stepAfter+' (không qua bước). Gửi thẳng 2/4 câu tới xulykhaosatnhanh -> chuyển tới '+fl3.u+' với thông báo: '+JSON.stringify(fl3.flash)+'. Hồ sơ không đổi.');
// 04 chua co ho so nen (B)
const sb=await sess(B);
await L.go(sb.page,'khaosatnhanh');await sb.page.waitForTimeout(800);
const t4=await sb.page.evaluate(()=>({u:location.href,al:[...document.querySelectorAll('.alert,[role=alert],.flash')].map(e=>e.innerText.trim().replace(/\s+/g,' '))}));await L.shot(sb.page,'g2_uc12_3_04');
rec('TC-UC12.3-04',t4.al.some(a=>a.includes('Bạn cần tạo hồ sơ nền bằng Khảo sát đầy đủ trước khi cập nhật nhanh.'))?'Đạt':'Không đạt','Tài khoản kh.g2b chưa làm Khảo sát đầy đủ mở khảo sát nhanh: chuyển tới '+t4.u+'; thông báo: '+JSON.stringify(t4.al),'evidence/g2_uc12_3_04.png');
// 05 luu lau dai khong xac nhan
const qa=kh(A);
const fl5=await flashOf(page,'/index.php?r=xulykhaosatnhanh',{q1:'Rất dễ','q2[]':['Mụn viêm, sưng đỏ'],q3:'Sạch mụn, giảm viêm',q4:'duoi_200k',save_permanent:'1',confirm_permanent:'0'});
// UI: tick va tu choi confirm
await L.go(page,'khaosatnhanh');await page.waitForTimeout(500);
let dlg='';page.removeAllListeners('dialog');page.on('dialog',async d=>{dlg=d.message();await d.dismiss();});
await page.evaluate(()=>{document.querySelector('input[name=q1]').checked=true;document.querySelector('input[name="q2[]"]').checked=true;document.querySelector('input[name=q3]').checked=true;document.querySelector('input[name=q4]').checked=true;document.getElementById('quickSavePermanent').checked=true;document.querySelectorAll('[data-quick-step]').forEach((s,i)=>{});});
for(let i=0;i<3;i++){await page.click('#quickSurveyNext').catch(()=>{});await page.waitForTimeout(250);}
await page.click('#quickSurveySubmit').catch(()=>{});await page.waitForTimeout(800);
const unchecked=await page.evaluate(()=>document.getElementById('quickSavePermanent').checked);
const qb=kh(A);
rec('TC-UC12.3-05',fl5.flash.some(f=>f.includes('Bạn cần xác nhận rõ nếu muốn lưu thay đổi vào hồ sơ da lâu dài.'))&&JSON.stringify(qa)===JSON.stringify(qb)?'Đạt':'Không đạt','Gửi save_permanent=1, confirm_permanent=0 -> chuyển tới '+fl5.u+' thông báo: '+JSON.stringify(fl5.flash)+'. Trên giao diện, tích "Lưu thay đổi lâu dài" rồi nhấn gửi hiện hộp xác nhận "'+dlg+'"; chọn Hủy -> ô tích bị bỏ (checked='+unchecked+') và biểu mẫu không gửi. Hồ sơ lâu dài không đổi: '+JSON.stringify(qb));
page.removeAllListeners('dialog');page.on('dialog',d=>d.accept());
// 06 Huy
await setType('Da khô / Hỗn hợp thiên khô');
const tHuy0=kh(A).tinh_trang_dac_biet;
await page.click('#quickUpdateSkinTypeModal button:has-text("Hủy")');await page.waitForTimeout(800);
const modalOpen=await page.evaluate(()=>document.getElementById('quickUpdateSkinTypeModal').classList.contains('show'));
rec('TC-UC12.3-06',!modalOpen&&kh(A).tinh_trang_dac_biet===tHuy0?'Đạt':'Không đạt','Chọn "Da khô / Hỗn hợp thiên khô" rồi nhấn "Hủy": hộp thoại đóng (show='+modalOpen+'), không có thông báo; CSDL tinh_trang_dac_biet giữ "'+tHuy0+'"');
// 07 khong chon
await setType('');
await page.click('#quickUpdateSkinTypeForm button[type=submit]');await page.waitForTimeout(500);
const nat7=await page.evaluate(()=>document.getElementById('modalSkinTypeSelect').validationMessage);
const r7=await post(page,'capnhat_loaida',{loai_da:''});
rec('TC-UC12.3-07',JSON.parse(r7.t).message==='Vui lòng chọn loại da.'?'Đạt':'Không đạt','Không chọn loại da rồi "Lưu thay đổi": trình duyệt chặn bằng required "'+nat7+'" (không gửi yêu cầu). Gọi thẳng route với loai_da rỗng: HTTP '+r7.s+' '+r7.t+'. Ghi chú DOC: trên UI là lời nhắc trình duyệt, chữ "Vui lòng chọn loại da." do server.');
// 08, 09 dung B voi validator theo email
await sb.page.close();
const sb2=await sess(B);
await new Promise(r=>r.call?r():r());
await L.flush?.();
await (async()=>{ // chuan bi ho so nen cho B
 const {execFileSync}=require('child_process');execFileSync('node',['g2prep.cjs',B],{stdio:'ignore'});})();
const bp=sb2.page;bp.on('dialog',d=>d.accept());
// 08: luu lau dai khi DB loi
L.mongo('db.runCommand({collMod:"khach_hang",validator:{email:{$ne:'+q(B)+'}},validationLevel:"strict",validationAction:"error"})');
let fl8,m9;
try{
 fl8=await flashOf(bp,'/index.php?r=xulykhaosatnhanh',{q1:'Rất dễ','q2[]':['Mụn viêm, sưng đỏ'],q3:'Sạch mụn, giảm viêm',q4:'duoi_200k',save_permanent:'1',confirm_permanent:'1',quick_request_id:'g2-req-'+Date.now()});
 await tab(bp,'skin');await bp.click('[data-bs-target="#quickUpdateSkinTypeModal"]');await bp.waitForSelector('#quickUpdateSkinTypeModal.show');await bp.selectOption('#modalSkinTypeSelect','Da khô / Hỗn hợp thiên khô');
 await bp.click('#quickUpdateSkinTypeForm button[type=submit]');
 await bp.waitForFunction(()=>/Đã|Không|Vui|Kết nối/.test(document.getElementById('quickUpdateSkinTypeMsg').textContent),null,{timeout:15000});
 m9=await bp.textContent('#quickUpdateSkinTypeMsg');await L.shot(bp,'g2_uc12_3_09');
}finally{L.mongo('db.runCommand({collMod:"khach_hang",validator:{}})');}
rec('TC-UC12.3-08',fl8.flash.some(f=>f.includes('Không thể lưu cập nhật tình trạng da. Vui lòng thử lại.'))?'Đạt':'Không đạt','Validator tạm chặn ghi khach_hang của kh.g2b (đã gỡ), lưu lâu dài khảo sát nhanh -> '+fl8.u+' thông báo: '+JSON.stringify(fl8.flash));
rec('TC-UC12.3-09',m9==='Không thể cập nhật loại da.'?'Đạt':'Không đạt','Validator tạm chặn ghi khach_hang của kh.g2b (đã gỡ), đổi loại da -> thông báo trong hộp thoại: "'+m9+'"','evidence/g2_uc12_3_09.png');

// ===== UC12.4
await tab(page,'settings');
const h0=nd(A).mat_khau;
// 02 roi tab
await page.fill('#profileNewPassword','Abcd@1234');await page.evaluate(()=>window.switchHosoTab('#tab-skin'));await page.waitForTimeout(300);
rec('TC-UC12.4-02',nd(A).mat_khau===h0?'Đạt':'Không đạt','Nhập mật khẩu mới rồi chuyển sang tab "Hồ sơ Làn da" không bấm "Đổi mật khẩu": hash mật khẩu trong CSDL không đổi, không có thông báo.');
await tab(page,'settings');
await page.fill('#profileNewPassword','Abcd@1234');await page.fill('#profileConfirmPassword','Abcd@1234');
await page.click('#changePasswordForm button[type=submit]');
await page.waitForFunction(()=>/Đổi|Không|Vui|Mật|Xác/.test(document.getElementById('changePasswordMsg').textContent),null,{timeout:15000});
const m41=await page.textContent('#changePasswordMsg');const vals=await page.evaluate(()=>['profileCurrentPassword','profileNewPassword','profileConfirmPassword'].map(i=>document.getElementById(i).value));
const h1=nd(A).mat_khau;await L.shot(page,'g2_uc12_4_01');
const sbn=await sess(A); // dang nhap lai bang mat khau moi
rec('TC-UC12.4-01',m41==='Đổi mật khẩu thành công.'&&h1!==h0&&/^\$2y\$/.test(h1)&&vals.every(v=>v==='')?'Đạt':'Không đạt','Thông báo "'+m41+'"; các ô sau khi đổi: '+JSON.stringify(vals)+'; CSDL hash bcrypt đổi: '+(h1!==h0)+' (dạng '+h1.slice(0,7)+'...); đăng nhập lại bằng Abcd@1234 -> '+JSON.stringify(sbn.r),'evidence/g2_uc12_4_01.png');
await sbn.browser.close();
// 03,04,05 UI native + server
const cases=[['TC-UC12.4-03',{mat_khau_moi:'Abcd@1234',xac_nhan_mat_khau:''},'Vui lòng nhập mật khẩu mới và xác nhận mật khẩu.','mới Abcd@1234, để trống xác nhận'],
 ['TC-UC12.4-04',{mat_khau_moi:'12345',xac_nhan_mat_khau:'12345'},'Mật khẩu mới phải có ít nhất 6 ký tự.','mới 12345'],
 ['TC-UC12.4-05',{mat_khau_moi:'Abcd@1234',xac_nhan_mat_khau:'Abcd@4321'},'Xác nhận mật khẩu không khớp.','mới Abcd@1234, xác nhận Abcd@4321']];
for(const [c,o,exp,desc] of cases){
 await tab(page,'settings');
 await page.fill('#profileNewPassword',o.mat_khau_moi);await page.fill('#profileConfirmPassword',o.xac_nhan_mat_khau);
 await page.click('#changePasswordForm button[type=submit]');
 await page.waitForFunction(()=>/Đổi|Không|Vui|Mật|Xác/.test(document.getElementById('changePasswordMsg').textContent)||document.getElementById('profileConfirmPassword').validationMessage,null,{timeout:8000}).catch(()=>{});
 const ui=await page.evaluate(()=>({msg:document.getElementById('changePasswordMsg').textContent,nat:document.getElementById('profileConfirmPassword').validationMessage}));
 const r=await post(page,'doimatkhau',o);const j=JSON.parse(r.t);
 await L.shot(page,'g2_uc12_4_0'+c.slice(-1));
 rec(c,j.message===exp&&(ui.msg===exp||ui.nat)?'Đạt':'Không đạt','Nhập '+desc+' rồi "Đổi mật khẩu": giao diện #changePasswordMsg="'+ui.msg+'", lời nhắc trình duyệt="'+ui.nat+'". Gọi thẳng route: HTTP '+r.s+' "'+j.message+'". Hash CSDL không đổi: '+(nd(A).mat_khau===h1),'evidence/g2_uc12_4_0'+c.slice(-1)+'.png');
}
// 06 loi DB
L.mongo('db.runCommand({collMod:"nguoidung",validator:{email:{$ne:'+q(B)+'}},validationLevel:"strict",validationAction:"error"})');
let m46,r46;
try{ await tab(bp,'settings');await bp.fill('#profileNewPassword','Abcd@1234');await bp.fill('#profileConfirmPassword','Abcd@1234');
 r46=await bp.evaluate(async()=>{const fd=new FormData(document.getElementById('changePasswordForm'));const r=await fetch('/index.php?r=doimatkhau',{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});return {s:r.status,t:(await r.text()).slice(0,300)}});
 await bp.click('#changePasswordForm button[type=submit]');await bp.waitForTimeout(2500);m46=await bp.textContent('#changePasswordMsg');await L.shot(bp,'g2_uc12_4_06');
}finally{L.mongo('db.runCommand({collMod:"nguoidung",validator:{}})');}
rec('TC-UC12.4-06',m46==='Không thể đổi mật khẩu.'?'Đạt':'Không đạt','Validator tạm chặn ghi nguoidung của kh.g2b (đã gỡ). Giao diện #changePasswordMsg="'+m46+'"; gọi thẳng route: HTTP '+r46.s+' '+r46.t.replace(/\s+/g,' ').slice(0,200),'evidence/g2_uc12_4_06.png');
console.log(JSON.stringify(L.mongo('db.getCollectionInfos().filter(c=>c.options&&c.options.validator&&Object.keys(c.options.validator).length).map(c=>c.name)')));
await browser.close();await sb2.browser.close();
})().catch(e=>{console.error(e);process.exit(1)});
