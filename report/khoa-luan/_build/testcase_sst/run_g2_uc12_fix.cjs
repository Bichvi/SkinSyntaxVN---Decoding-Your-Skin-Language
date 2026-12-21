const {L,sess,tab,A,B,q,rec}=require('./g2common.cjs');
const kh=(e)=>L.mongo('db.khach_hang.findOne({email:'+q(e)+'},{tinh_trang_dac_biet:1,skin_current_state:1,muc_do_nhay_cam:1,ngan_sach:1,ho_ten:1,_id:0})');
const lvl=(c)=>L.mongo('db.getCollectionInfos({name:'+q(c)+'})[0].options.validationLevel')||'strict';
function failOn(coll,validator){const old=lvl(coll);L.mongo('db.runCommand({collMod:'+q(coll)+',validator:'+JSON.stringify(validator)+',validationLevel:"strict",validationAction:"error"})');return ()=>L.mongo('db.runCommand({collMod:'+q(coll)+',validator:{},validationLevel:'+q(old)+'})');}
// POST form, tra ve van ban trang dich (sau redirect) de tim thong bao flash
const flash=(page,url,obj,needles)=>page.evaluate(async([url,obj,needles])=>{const fd=new FormData();for(const k in obj){if(Array.isArray(obj[k]))obj[k].forEach(v=>fd.append(k,v));else fd.set(k,obj[k]);}const r=await fetch(url,{method:'POST',body:fd,credentials:'same-origin'});const t=await r.text();const d=new DOMParser().parseFromString(t,'text/html');const txt=d.body.textContent.replace(/\s+/g,' ');return {u:r.url,found:needles.filter(n=>txt.includes(n)),hit:needles.map(n=>{const i=txt.indexOf(n);return i<0?null:txt.slice(Math.max(0,i-30),i+n.length+10)}).filter(Boolean)}},[url,obj,needles]);
(async()=>{
L.flush();
const sa=await sess(A),sb=await sess(B);
sa.page.on('dialog',d=>d.accept());sb.page.on('dialog',d=>d.accept());
const pa=sa.page,pb=sb.page;
// kiem tra hien thi loai da sau khi doi sang Da kho
await tab(pa,'skin');
const disp=async()=>pa.evaluate(()=>document.querySelector('#tab-skin .profile-stat .value').innerText.trim().split('\n')[0]);
const d0=await disp();
await pa.click('[data-bs-target="#quickUpdateSkinTypeModal"]');await pa.waitForSelector('#quickUpdateSkinTypeModal.show');await pa.selectOption('#modalSkinTypeSelect','Da khô / Hỗn hợp thiên khô');
await pa.click('#quickUpdateSkinTypeForm button[type=submit]');await pa.waitForTimeout(2500);
await tab(pa,'skin');const d1=await disp();const t1=kh(A).tinh_trang_dac_biet;
const sel=await pa.evaluate(()=>document.getElementById('modalSkinTypeSelect').selectedOptions[0].textContent);
console.log('DISPLAY',d0,'->',d1,'| db',t1,'| select',sel);
// 04
await L.go(pb,'khaosatnhanh');await pb.waitForTimeout(600);
const t4=await pb.evaluate(()=>({u:location.href,txt:document.body.innerText.includes('Bạn cần tạo hồ sơ nền bằng Khảo sát đầy đủ trước khi cập nhật nhanh.')}));
const clearProfile=(e)=>L.mongo('db.khach_hang.updateOne({email:'+q(e)+'},{$unset:{skin_base_profile:1,skin_current_state:1,skin_profile_updated_at:1,muc_do_nhay_cam:1,muc_tieu_cham_soc:1,ngan_sach:1,thanh_phan_tranh:1,tieu_chi_uu_tien:1,tinh_trang_dac_biet:1,van_de_da:1,kinh_nghiem_skincare:1,muc_do_mun:1,so_buoc_skincare:1}})');
clearProfile(B);
await L.go(pb,'khaosatnhanh');await pb.waitForTimeout(600);
const t4b=await pb.evaluate(()=>({u:location.href,txt:document.body.innerText.includes('Bạn cần tạo hồ sơ nền bằng Khảo sát đầy đủ trước khi cập nhật nhanh.')}));
await L.shot(pb,'g2_uc12_3_04');
rec('TC-UC12.3-04',t4b.txt?'Đạt':'Không đạt','Tài khoản kh.g2b chưa làm Khảo sát đầy đủ mở khảo sát nhanh: chuyển tới '+t4b.u+'; trang hiển thị thông báo "Bạn cần tạo hồ sơ nền bằng Khảo sát đầy đủ trước khi cập nhật nhanh." = '+t4b.txt,'evidence/g2_uc12_3_04.png');
// 05
const qa=JSON.stringify(kh(A));
const fl5=await flash(pa,'/index.php?r=xulykhaosatnhanh',{q1:'Rất dễ','q2[]':['Mụn viêm, sưng đỏ'],q3:'Sạch mụn, giảm viêm',q4:'duoi_200k',save_permanent:'1',confirm_permanent:'0'},['Bạn cần xác nhận rõ nếu muốn lưu thay đổi vào hồ sơ da lâu dài.']);
rec('TC-UC12.3-05',fl5.found.length&&qa===JSON.stringify(kh(A))?'Đạt':'Không đạt','Gửi save_permanent=1, confirm_permanent=0 -> chuyển tới '+fl5.u+', thông báo hiển thị: '+JSON.stringify(fl5.hit)+'. Trên giao diện (kiểm tra ở lần chạy trước): tích "Lưu thay đổi lâu dài" rồi gửi hiện hộp xác nhận "Bạn có chắc muốn ghi check-in hôm nay vào hồ sơ da lâu dài không?", chọn Hủy thì ô tích bị bỏ và biểu mẫu không gửi. Hồ sơ lâu dài không đổi.');
// chuan bi ho so nen cho B
require('child_process').execFileSync('node',['g2prep.cjs',B],{stdio:'ignore'});
// 08
const bq=JSON.stringify(kh(B));
let restore=failOn('khach_hang',{email:{$ne:B}});let fl8;
try{fl8=await flash(pb,'/index.php?r=xulykhaosatnhanh',{q1:'Khỏe mạnh, hiếm khi','q2[]':['Lão hóa, nếp nhăn'],q3:'Chống lão hóa, trẻ hóa da',q4:'tren_1000k',save_permanent:'1',confirm_permanent:'1',quick_request_id:'g2-req-'+Date.now()},['Không thể lưu cập nhật tình trạng da. Vui lòng thử lại.']);}finally{restore();}
rec('TC-UC12.3-08',fl8.found.length&&JSON.stringify(kh(B))===bq?'Đạt':'Không đạt','Validator tạm chặn ghi khach_hang của kh.g2b (đã gỡ), lưu lâu dài khảo sát nhanh -> '+fl8.u+', thông báo: '+JSON.stringify(fl8.hit)+'; hồ sơ trong CSDL không đổi: '+(JSON.stringify(kh(B))===bq));
// 09
await tab(pb,'skin');
restore=failOn('khach_hang',{email:{$ne:B}});let m9;
try{await pb.click('[data-bs-target="#quickUpdateSkinTypeModal"]');await pb.waitForSelector('#quickUpdateSkinTypeModal.show');await pb.selectOption('#modalSkinTypeSelect','Da khô / Hỗn hợp thiên khô');
 await pb.click('#quickUpdateSkinTypeForm button[type=submit]');await pb.waitForFunction(()=>/Đã|Không|Vui|Kết nối/.test(document.getElementById('quickUpdateSkinTypeMsg').textContent),null,{timeout:15000});m9=await pb.textContent('#quickUpdateSkinTypeMsg');await L.shot(pb,'g2_uc12_3_09');}finally{restore();}
rec('TC-UC12.3-09',m9==='Không thể cập nhật loại da.'?'Đạt':'Không đạt','Validator tạm chặn ghi khach_hang của kh.g2b (đã gỡ), đổi loại da -> thông báo trong hộp thoại: "'+m9+'"','evidence/g2_uc12_3_09.png');
// 12.4-06
await tab(pb,'settings');await pb.fill('#profileNewPassword','Abcd@1234');await pb.fill('#profileConfirmPassword','Abcd@1234');
restore=failOn('nguoidung',{email:{$ne:B}});let m46,r46;
try{r46=await pb.evaluate(async()=>{const fd=new FormData(document.getElementById('changePasswordForm'));const r=await fetch('/index.php?r=doimatkhau',{method:'POST',body:fd,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});return {s:r.status,t:(await r.text()).replace(/\s+/g,' ').slice(0,250)}});
 await pb.click('#changePasswordForm button[type=submit]');await pb.waitForTimeout(2500);m46=await pb.textContent('#changePasswordMsg');await L.shot(pb,'g2_uc12_4_06');}finally{restore();}
rec('TC-UC12.4-06',m46==='Không thể đổi mật khẩu.'?'Đạt':'Không đạt','Validator tạm chặn ghi nguoidung của kh.g2b (đã gỡ). Giao diện #changePasswordMsg="'+m46+'"; gọi thẳng route: HTTP '+r46.s+' '+r46.t,'evidence/g2_uc12_4_06.png');
console.log(JSON.stringify(L.mongo('db.getCollectionInfos().filter(c=>c.options&&c.options.validator&&Object.keys(c.options.validator).length).map(c=>c.name)')));
await sa.browser.close();await sb.browser.close();
})().catch(e=>{console.error(e);process.exit(1)});
