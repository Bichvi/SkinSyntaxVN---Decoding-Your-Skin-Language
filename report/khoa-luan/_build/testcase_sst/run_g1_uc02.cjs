const {L,wait,openReg,fillReg,errs,hint,open}=require('./h_g1.cjs');
const G='g1'; const rec=(c,s,a,e)=>L.record(G,c,s,a,e);
const only=process.argv[2]?process.argv[2].split(','):null;
const run=async(code,fn)=>{ if(only&&!only.includes(code))return; const o=await open(); try{await fn(o);}catch(e){rec(code,'Không chạy được','Lỗi script: '+String(e.message).split('\n')[0]);try{await L.shot(o.page,'g1_'+code+'_err');}catch(_){}}finally{await o.browser.close();}};
const J=JSON.stringify;
async function regNew(page,tag){
 const em=`g1.${tag}.${Date.now().toString(36)}@example.com`;
 await openReg(page); await fillReg(page,{email:em,name:'Khảo Sát G1'}); await page.click('#authRegisterOtpButton'); await wait(2500);
 await page.fill('#authRegisterOtpInput',L.otp(em)); await page.click('#authRegisterForm .signup-submit'); await wait(4000);
 return em;
}
const pick=(page,name,val)=>page.locator(`label.choice-card:has(input[name="${name}"][value="${val}"])`).evaluate(e=>{const i=e.querySelector('input');if(!i.checked)e.click();});
const next=async(page)=>{await page.evaluate(()=>document.getElementById('btnNext').click());await wait(500);};
const stepErr=(page)=>page.evaluate(()=>[...document.querySelectorAll('[data-step-error]')].map(n=>n.textContent.trim()).filter(Boolean));
async function fillAll(page,o={}){
 await pick(page,'q1','Nữ'); await page.selectOption('select[name=q2]',o.year||'2001'); await next(page);
 await pick(page,'q3','Da dầu/Hỗn hợp dầu'); await pick(page,'q4','Rất dễ'); await pick(page,'q5[]','Mụn ẩn, mụn đầu đen'); await next(page);
 await pick(page,'q9[]','Fragrance/Parfum'); await page.locator('label.choice-card:has(input[name="q9[]"][value="KhongCo"])').evaluate(()=>{});
 const kc=page.locator('input[name="q9[]"][value="KhongCo"]'); if(await kc.isChecked()) await page.locator('label.choice-card:has(input[name="q9[]"][value="KhongCo"])').evaluate(e=>e.click());
 await pick(page,'q10','200_500k'); await next(page);
 if(o.confirm!==false) await page.locator('input[name=confirm_profile_save]').evaluate(e=>e.click());
}
const profile=(em)=>L.mongo(`(function(){const k=db.khach_hang.findOne({email:${J(em)}});if(!k)return null;const o={};for(const x in k){if(/da|skin|nhay|ngan|nam_sinh|gioi|thanh_phan/i.test(x)&&x!=='dia_chi')o[x]=k[x];}return o})()`);
(async()=>{
L.flush();
await run('TC-UC02-01',async({page,browser})=>{
 // nhánh A: đã đăng nhập (kh.g1b)
 const c2=await browser.newContext({locale:'vi-VN',viewport:{width:1366,height:900}}); const p2=await c2.newPage(); p2.setDefaultTimeout(20000);
 await c2.addInitScript(()=>{setInterval(()=>document.querySelectorAll('[data-welcome-backdrop],[class*=ss-welcome-popup]').forEach(e=>e.remove()),300)});
 await L.login(p2,'kh.g1b@example.com'); await p2.goto(L.BASE+'/index.php?r=khaosat'); await wait(1500);
 await fillAll(p2); await L.shot(p2,'g1_UC02-01_A'); await p2.evaluate(()=>document.getElementById('btnSubmit').click()); await p2.waitForURL(/goiy/,{timeout:15000}).catch(()=>{}); const bodyA=await p2.content().then(h=>h.replace(/<[^>]+>/g,' ')); const urlA=p2.url(); const msgA=/Cảm ơn bạn đã hoàn thành khảo sát\. Dữ liệu đã được lưu để cải thiện gợi ý\./.test(bodyA);
 const pa=profile('kh.g1b@example.com');
 // nhánh B: vừa đăng ký
 const em=await regNew(page,'sv1'); await wait(500); const urlB0=page.url();
 await fillAll(page); await page.evaluate(()=>document.getElementById('btnSubmit').click()); await wait(7000);
 const urlB=page.url(); const bodyB=await page.innerText('body'); const msgB=/Cảm ơn bạn đã hoàn thành khảo sát/.test(bodyB); const pb=profile(em);
 await L.shot(page,'g1_UC02-01_B');
 const ok=msgA&&/r=goiy/.test(urlA)&&pa&&pa.nam_sinh&&/auth=login|r=dangnhap/.test(urlB)&&pb&&pb.nam_sinh;
 rec('TC-UC02-01',ok?'Đạt':'Không đạt',`Đã đăng nhập: URL ${urlA}, hiện thông báo thành công=${msgA}, hồ sơ CSDL=${J(pa)}. Vừa đăng ký (${em}): trước khi lưu ở ${urlB0}, sau lưu URL ${urlB}, hiện thông báo thành công trên trang=${msgB}, hồ sơ CSDL=${J(pb)}`,'evidence/g1_UC02-01_A.png');
 await c2.close();
});
await run('TC-UC02-02',async({page})=>{
 const em=await regNew(page,'skip'); const before=profile(em);
 await page.click('.btn-skip-inline'); await wait(3500);
 const url=page.url(); const body=await page.innerText('body'); const msg=/Bạn đã bỏ qua khảo sát\. Có thể cập nhật lại sau bất kỳ lúc nào\./.test(body);
 const after=profile(em); await L.shot(page,'g1_UC02-02');
 rec('TC-UC02-02',(msg&&!(after&&after.loai_da))?'Đạt':'Không đạt',`Bấm Bỏ qua ở Phần 1 của ${em}: URL ${url}, thông báo "Bạn đã bỏ qua khảo sát. Có thể cập nhật lại sau bất kỳ lúc nào." hiển thị trên trang=${msg}; hồ sơ da trước=${J(before)} sau=${J(after)}`,'evidence/g1_UC02-02.png');
});
await run('TC-UC02-03',async({page})=>{
 await regNew(page,'req'); await pick(page,'q1','Nữ'); await next(page); // chưa chọn năm sinh
 const e1=await stepErr(page); await page.reload(); await wait(1500);
 await page.selectOption('select[name=q2]','2001'); await page.evaluate(()=>document.getElementById('btnNext').click()); await wait(500); const e2=await stepErr(page);
 const step=await page.textContent('#stepLabel'); await L.shot(page,'g1_UC02-03');
 const ok=[...e1,...e2].some(m=>m==='Vui lòng chọn giới tính và năm sinh trước khi tiếp tục.');
 rec('TC-UC02-03',ok?'Đạt':'Không đạt',`Phần 1 thiếu năm sinh, bấm Kế tiếp: ${J(e1)}; thiếu giới tính (sau tải lại, chỉ chọn năm sinh): ${J(e2)}; vẫn ở "${step.trim()}". Chuỗi "Vui lòng chọn giới tính và năm sinh trước khi tiếp tục." chỉ nằm trong hàm validateCurrentStep nhưng nút Kế tiếp luôn gọi kiểm tra isStepComplete trước nên chữ thật khác`,'evidence/g1_UC02-03.png');
});
await run('TC-UC02-04',async({page})=>{
 await regNew(page,'conf'); await fillAll(page,{confirm:false});
 const native=await page.evaluate(()=>{const f=document.getElementById('surveyWizardForm');return [f.checkValidity(),f.noValidate]});
 await page.click('#btnSubmit'); await wait(2500); const urlUi=page.url();
 const r=await page.evaluate(async()=>{const fd=new URLSearchParams({q1:'Nữ',q2:'2001',q3:'Da mụn',q4:'Rất dễ','q5[]':'Mụn viêm, sưng đỏ','q9[]':'Alcohol',q10:'200_500k'});const x=await fetch('/index.php?r=xulykhaosat',{method:'POST',body:fd,credentials:'same-origin'});return [x.url,await x.text()]});
 const m=/Vui lòng trả lời đầy đủ, xác nhận lại dữ liệu và bấm Bỏ qua nếu chưa muốn lưu hồ sơ\./.test(r[1]);
 await L.shot(page,'g1_UC02-04');
 rec('TC-UC02-04',m?'Đạt':'Không đạt',`UI: không tick xác nhận, form checkValidity=${native[0]}, bấm Lưu hồ sơ AI: trình duyệt chặn (URL vẫn ${urlUi}). Gửi thẳng POST không có confirm_profile_save: chuyển tới ${r[0]}, thông báo "Vui lòng trả lời đầy đủ, xác nhận lại dữ liệu và bấm Bỏ qua nếu chưa muốn lưu hồ sơ." hiển thị=${m}`,'evidence/g1_UC02-04.png');
});
await run('TC-UC02-05',async({page})=>{
 const em=await regNew(page,'year');
 const opts=await page.evaluate(()=>{const o=[...document.querySelectorAll('select[name=q2] option')].map(x=>x.value).filter(Boolean);return [o[0],o[o.length-1],o.length]});
 const r=await page.evaluate(async()=>{const fd=new URLSearchParams({q1:'Nữ',q2:'1850',q3:'Da mụn',q4:'Rất dễ','q5[]':'Mụn viêm, sưng đỏ','q9[]':'Alcohol',q10:'200_500k',confirm_profile_save:'1'});const x=await fetch('/index.php?r=xulykhaosat',{method:'POST',body:fd,credentials:'same-origin'});return [x.url,await x.text()]});
 const m=/Năm sinh không hợp lệ\. Vui lòng chọn lại\./.test(r[1]); const p=profile(em);
 rec('TC-UC02-05',(m&&!(p&&p.loai_da))?'Đạt':'Không đạt',`Danh sách năm sinh trên UI chỉ có ${opts[0]} đến ${opts[1]} (${opts[2]} mục) nên không chọn được 1850; POST năm 1850: chuyển tới ${r[0]}, thông báo "Năm sinh không hợp lệ. Vui lòng chọn lại." hiển thị=${m}; hồ sơ lưu=${J(p)}`,'');
});
await run('TC-UC02-06',async({page})=>{
 const em='kh.g1dbfail@example.com';
 L.mongo(`(function(){db.nguoidung.deleteMany({email:${J(em)}});db.khach_hang.deleteMany({email:${J(em)}});db.nguoidung.insertOne({ho_ten:'G1 Db Fail',email:${J(em)},mat_khau:'$2y$10$HocXaOaRzCerKafLyPrIdezHUtxBWsNR8VrS9a4AF60tp6k66XMtK',vai_tro:'khach_hang',id:NumberInt(990001),terms_agree:true,privacy_consent:true,created_at:new Date()});db.khach_hang.insertOne({ma_kh:NumberInt(990001),ho_ten:'G1 Db Fail',email:${J(em)},created_at:new Date()});return 1})()`);
 await L.login(page,em); await page.goto(L.BASE+'/index.php?r=khaosat'); await wait(1500); await fillAll(page);
 L.mongo(`db.runCommand({collMod:'khach_hang',validator:{email:{$not:/g1dbfail/}},validationLevel:'strict',validationAction:'error'})`);
 let url,body,p;
 try{ await page.evaluate(()=>document.getElementById('btnSubmit').click()); await wait(3500); url=page.url(); body=await page.innerText('body'); p=profile(em);}
 finally{ L.mongo(`db.runCommand({collMod:'khach_hang',validator:{},validationLevel:'off'})`); }
 const m=/Không thể lưu khảo sát\. Vui lòng thử lại\./.test(body); const still=/Skin Quiz|Bước \d \/ 4/.test(body);
 await L.shot(page,'g1_UC02-06');
 rec('TC-UC02-06',(m&&still)?'Đạt':'Không đạt',`Validator tạm trên khach_hang chặn khách g1dbfail (đã gỡ). Sau Lưu hồ sơ AI: URL ${url}, thông báo "Không thể lưu khảo sát. Vui lòng thử lại." hiển thị=${m}, vẫn ở trang khảo sát=${still}; hồ sơ lưu=${J(p)}; nội dung trang: ${body.replace(/s+/g," ").slice(0,300)}`,"evidence/g1_UC02-06.png");
});
})();
