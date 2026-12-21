const {L,sess,tab,A,B,q,rec}=require('./g2common.cjs');
const kh=(e)=>L.mongo('db.khach_hang.findOne({email:'+q(e)+'},{ho_ten:1,gioi_tinh:1,nam_sinh:1,dia_chi:1,so_dien_thoai:1,_id:0})');
async function post(page,route,obj){return page.evaluate(async([route,obj])=>{const fd=new FormData();for(const k in obj)fd.set(k,obj[k]);const r=await fetch('/index.php?r='+route,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});let t=await r.text();return {s:r.status,t:t.slice(0,300)}},[route,obj]);}
(async()=>{
L.flush();
const {browser,page}=await sess(A);
L.mongo('db.khach_hang.updateOne({email:'+q(A)+'},{$set:{ho_ten:"Khach Test g2a",gioi_tinh:null,nam_sinh:null,dia_chi:"12 Nguyen Van Bao"}})');
await tab(page,'settings');
// 01
await page.fill('#profileFullName','Nguyễn An');await page.selectOption('#profileGender','Nữ');await page.fill('#profileBirthYear','2001');await page.fill('#profileAddress','12 Nguyễn Trãi, Quận 1, TP. Hồ Chí Minh');
await page.click('#accountInfoForm button[type=submit]');await page.waitForFunction(()=>/Đã cập nhật|Không|Họ/.test(document.getElementById('accountInfoMsg').textContent),null,{timeout:15000});
const msg=await page.textContent('#accountInfoMsg');const cls=await page.getAttribute('#accountInfoMsg','class');
const db=kh(A);
const hdr=await page.evaluate(()=>({header:document.getElementById('headerAccountDropdown')?.innerText.replace(/\n/g,' '),inputName:document.getElementById('profileFullName').value,savedAddrEl:!!document.getElementById('profileSavedAddress'),hello:(document.body.innerText.match(/Xin chào\s*\n[^\n]+/)||[''])[0].replace(/\n/g,' ')}));
await L.shot(page,'g2_uc12_1_01');
const ok=msg==='Đã cập nhật thông tin tài khoản.'&&db.ho_ten==='Nguyễn An'&&db.gioi_tinh==='Nữ'&&db.nam_sinh==2001&&db.dia_chi.startsWith('12 Nguyễn Trãi');
rec('TC-UC12.1-01',ok?'Đạt':'Không đạt','Thông báo: "'+msg+'" ('+cls+'); CSDL khach_hang: '+JSON.stringify(db)+'; giao diện sau lưu (không tải lại): '+JSON.stringify(hdr),'evidence/g2_uc12_1_01.png');
// 02
const tok=await page.evaluate(()=>document.querySelector('#phoneOtpSendForm [name=security_token]').value);
const r02=await post(page,'gui_otp_dien_thoai',{security_token:tok,phone:'0912345678'});
const btnDis=await page.evaluate(()=>document.querySelector('#phoneOtpSendForm button[type=submit]').disabled);
rec('TC-UC12.1-02','Không chạy được','Môi trường sst chưa cấu hình dịch vụ SMS (Twilio Verify): nút "Gửi mã qua SMS" bị vô hiệu hóa (disabled='+btnDis+') kèm dòng "Dịch vụ gửi SMS hiện chưa sẵn sàng."; gọi gui_otp_dien_thoai với 0912345678 trả '+r02.s+' '+r02.t+'. Không nhận được OTP nên không thể kiểm tra bước nhập mã đúng.');
// 03
const r03=await post(page,'gui_otp_dien_thoai',{security_token:tok,phone:'12345'});
L.mongo('db.khach_hang.updateOne({email:'+q(B)+'},{$set:{so_dien_thoai:"0912340002"}})');
const r03b=await post(page,'gui_otp_dien_thoai',{security_token:tok,phone:'0912340002'});
const j3=JSON.parse(r03.t),j3b=JSON.parse(r03b.t);
rec('TC-UC12.1-03',j3.message==='Vui lòng nhập số di động Việt Nam hợp lệ.'&&j3b.message==='Số điện thoại này đã được dùng cho tài khoản khác.'?'Đạt':'Không đạt','Số 12345 (nút gửi trong giao diện bị khóa do SMS chưa cấu hình nên gọi thẳng route): HTTP '+r03.s+' "'+j3.message+'"; số 0912340002 đang thuộc tài khoản kh.g2b: HTTP '+r03b.s+' "'+j3b.message+'". Số điện thoại trong CSDL của tài khoản không đổi: '+kh(A).so_dien_thoai);
for(const [c,why] of [['TC-UC12.1-04','gửi lại mã sau khi vừa gửi'],['TC-UC12.1-05','nhập OTP 000000 (kiểm tra mã đúng/sai do Twilio Verify thực hiện)'],['TC-UC12.1-06','OTP hết hạn / sai 5 lần']])
 rec(c,'Không chạy được','Cần gửi SMS OTP thành công qua Twilio Verify trước ('+why+'); môi trường sst chưa cấu hình dịch vụ này ("Dịch vụ gửi SMS hiện chưa sẵn sàng.", HTTP '+r02.s+'), không thể tạo phiên OTP để kiểm tra.');
// 07
await tab(page,'settings');
await page.fill('#profileFullName','');
await page.click('#accountInfoForm button[type=submit]');await page.waitForTimeout(800);
const nat=await page.evaluate(()=>({v:document.getElementById('profileFullName').validationMessage,msg:document.getElementById('accountInfoMsg').textContent}));
const r07=await post(page,'capnhatthongtin',{ho_ten:'',gioi_tinh:'Nữ',nam_sinh:'2001',dia_chi:'x'});
await L.shot(page,'g2_uc12_1_07');
const j7=JSON.parse(r07.t);
rec('TC-UC12.1-07',j7.message==='Họ tên không được để trống.'?'Đạt':'Không đạt','Trên giao diện, để trống Họ tên rồi bấm "Lưu thông tin": trình duyệt chặn bằng thuộc tính required với lời nhắc gốc "'+nat.v+'", không gửi yêu cầu (#accountInfoMsg="'+nat.msg+'"). Gọi thẳng route (bỏ qua kiểm tra của trình duyệt): HTTP '+r07.s+' "'+j7.message+'". CSDL họ tên vẫn: '+kh(A).ho_ten+'. Ghi chú DOC: trên UI người dùng thấy lời nhắc của trình duyệt, chữ "Họ tên không được để trống." chỉ xuất hiện khi kiểm tra phía server.','evidence/g2_uc12_1_07.png');
// 08
await tab(page,'settings');
await page.fill('#profileBirthYear','1800');
await page.click('#accountInfoForm button[type=submit]');await page.waitForTimeout(800);
const nat8=await page.evaluate(()=>({v:document.getElementById('profileBirthYear').validationMessage,msg:document.getElementById('accountInfoMsg').textContent}));
const r08=await post(page,'capnhatthongtin',{ho_ten:'Nguyễn An',nam_sinh:'1800'});
const r08b=await post(page,'capnhatthongtin',{ho_ten:'Nguyễn An',nam_sinh:'abc'});
await L.shot(page,'g2_uc12_1_08');
const j8=JSON.parse(r08.t),j8b=JSON.parse(r08b.t);
rec('TC-UC12.1-08',j8.message==='Năm sinh không hợp lệ.'&&j8b.message==='Năm sinh không hợp lệ.'?'Đạt':'Không đạt','Trên giao diện, năm sinh 1800: trình duyệt chặn (min=1900) với lời nhắc gốc "'+nat8.v+'", không gửi yêu cầu. Gọi thẳng route: nam_sinh=1800 -> HTTP '+r08.s+' "'+j8.message+'"; nam_sinh=abc -> HTTP '+r08b.s+' "'+j8b.message+'". CSDL năm sinh vẫn: '+kh(A).nam_sinh+'. Ghi chú DOC: UI hiện lời nhắc của trình duyệt trước, thông báo "Năm sinh không hợp lệ." do server.','evidence/g2_uc12_1_08.png');
// 09
rec('TC-UC12.1-09','Không chạy được','Cần dịch vụ SMS đã cấu hình rồi mới giả lập được lỗi gửi; môi trường sst chưa cấu hình Twilio nên route trả "Dịch vụ gửi SMS hiện chưa sẵn sàng." (503) thay vì "Chưa thể gửi SMS đến số này. Vui lòng kiểm tra số điện thoại hoặc thử lại sau." (câu này chỉ sinh ra khi gọi Twilio thất bại). Không đổi cấu hình/mã nguồn dùng chung nên không giả lập được.');
// 10
L.mongo('db.runCommand({collMod:"khach_hang",validator:{ho_ten:{$ne:"G2-FAIL"}},validationLevel:"strict",validationAction:"error"})');
let r10,after;
try{ await tab(page,'settings');await page.fill('#profileFullName','G2-FAIL');await page.click('#accountInfoForm button[type=submit]');
 await page.waitForFunction(()=>!/Đang lưu/.test(document.getElementById('accountInfoMsg').textContent),null,{timeout:15000});
 r10=await page.textContent('#accountInfoMsg');after=kh(A);await L.shot(page,'g2_uc12_1_10');
}finally{L.mongo('db.runCommand({collMod:"khach_hang",validator:{}})');}
rec('TC-UC12.1-10',r10==='Không thể cập nhật thông tin tài khoản.'&&after.ho_ten==='Nguyễn An'?'Đạt':'Không đạt','Giả lập lỗi ghi CSDL bằng validator tạm trên khach_hang (đã gỡ ngay): thông báo "'+r10+'"; CSDL họ tên giữ nguyên: '+after.ho_ten,'evidence/g2_uc12_1_10.png');
console.log(JSON.stringify(L.mongo('db.getCollectionInfos({name:"khach_hang"})[0].options')));
await browser.close();})().catch(e=>{console.error(e);process.exit(1)});
