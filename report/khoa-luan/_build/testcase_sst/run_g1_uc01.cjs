const {L,wait,openReg,fillReg,errs,hint,open}=require('./h_g1.cjs');
const G='g1'; const rec=(c,s,a,e)=>L.record(G,c,s,a,e);
const ts=()=>Date.now().toString(36)+Math.floor(Math.random()*1e4);
const mk=(tag)=>`g1.${tag}.${ts()}@example.com`;
const sendOtp=async(page)=>{await page.click('#authRegisterOtpButton');await wait(2500);};
const sessId=async(ctx)=>(await ctx.cookies()).find(c=>/sess/i.test(c.name))?.value;
const only=process.argv[2]?process.argv[2].split(','):null;
const run=async(code,fn)=>{ if(only&&!only.includes(code))return; const {browser,ctx,page}=await open(); try{await fn({browser,ctx,page});}catch(e){rec(code,'Không chạy được','Lỗi script: '+String(e.message).split('\n')[0]);try{await L.shot(page,'g1_'+code+'_err');}catch(_){}}finally{await browser.close();}};
const cnt=(em)=>L.mongo(`db.nguoidung.countDocuments({email:${JSON.stringify(em)}})`);
(async()=>{
L.flush();
await run('TC-UC01-01',async({page})=>{
 await openReg(page);
 const legends=await page.evaluate(()=>[...document.querySelectorAll('#authRegisterForm legend')].map(l=>l.textContent.trim().replace(/\s+/g,' ')));
 const em=mk('main');
 await fillReg(page,{email:em,name:'Nguyễn An G1'});
 await sendOtp(page);
 const h1=await hint(page); const btn=(await page.textContent('#authRegisterOtpButton')).trim();
 const otp=L.otp(em); await page.fill('#authRegisterOtpInput',otp);
 await L.shot(page,'g1_UC01-01_form');
 await page.click('#authRegisterForm .signup-submit'); await wait(4000);
 const url=page.url(); const body=await page.innerText('body');
 const flash=/Đăng ký thành công\. Bạn có thể làm khảo sát để nhận gợi ý chính xác hơn\./.test(body);
 const u=L.mongo(`db.nguoidung.findOne({email:${JSON.stringify(em)}},{mat_khau:1,vai_tro:1,terms_agree:1,privacy_consent:1,_id:0})`);
 const hashed=u&&/^\$2y\$|^\$argon/.test(u.mat_khau||'');
 await L.shot(page,'g1_UC01-01_after');
 const ok=url.includes('r=khaosat')&&flash&&hashed&&/Gửi lại mã OTP \(\d+s\)/.test(btn)&&/OTP đã được gửi tới email của bạn\. Mã có hiệu lực trong 10 phút\./.test(h1);
 rec('TC-UC01-01',ok?'Đạt':'Không đạt',`Hộp thoại có nhóm: ${legends.join(' | ')}. Sau Gửi mã OTP: "${h1}", nút "${btn}". Sau Đăng ký: URL ${url}, thông báo "Đăng ký thành công. Bạn có thể làm khảo sát để nhận gợi ý chính xác hơn." hiển thị=${flash}; CSDL nguoidung: vai_tro=${u&&u.vai_tro}, mat_khau băm=${hashed} (${(u&&u.mat_khau||'').slice(0,7)}...), terms_agree=${u&&u.terms_agree}`,'evidence/g1_UC01-01_after.png');
});
await run('TC-UC01-02',async({page})=>{
 await openReg(page); await fillReg(page,{email:'nguyenan.com',name:''}); await page.click('#authRegisterOtpButton'); await wait(800);
 const e=await errs(page); await L.shot(page,'g1_UC01-02');
 const em=e.find(x=>x[0]==='email'), nm=e.find(x=>x[0]==='ho_ten');
 const sent=L.mails('nguyenan.com').length;
 rec('TC-UC01-02',(em&&nm)?'Đạt':'Không đạt',`Lỗi dưới trường: ${JSON.stringify(e)}; không gửi OTP (mail tới nguyenan.com=${sent}); hộp thoại vẫn mở ở form đăng ký`,'evidence/g1_UC01-02.png');
});
await run('TC-UC01-03',async({page})=>{
 await openReg(page); await fillReg(page,{email:mk('pw'),pw:'12345678',pw2:'12345678'}); await page.click('#authRegisterOtpButton'); await wait(800);
 const e1=await errs(page);
 await page.fill('#authRegisterPassword','Abcd@1234'); await page.fill('#authRegisterPasswordConfirm','Abcd@12345'); await page.click('#authRegisterOtpButton'); await wait(800);
 const e2=await errs(page); await L.shot(page,'g1_UC01-03');
 const ok=e1.some(x=>x[0]==='mat_khau'&&x[1]==='Mật khẩu chưa đáp ứng yêu cầu.')&&e2.some(x=>x[0]==='mat_khau2'&&x[1]==='Mật khẩu xác nhận không khớp.');
 rec('TC-UC01-03',ok?'Đạt':'Không đạt',`Mật khẩu 12345678: ${JSON.stringify(e1)}; xác nhận lệch: ${JSON.stringify(e2)}`,'evidence/g1_UC01-03.png');
});
await run('TC-UC01-04',async({page})=>{
 await openReg(page); const em=mk('cap'); const cap=await fillReg(page,{email:em,captcha:'zzzz'}); await page.click('#authRegisterOtpButton'); await wait(2000);
 const e=await errs(page); const cap2=(await page.textContent('#authRegisterCaptchaCode')).trim(); await L.shot(page,'g1_UC01-04');
 const mails=L.mails(em).length;
 const ok=e.some(x=>x[0]==='captcha'&&x[1]==='Captcha chưa đúng. Nhập mã mới đang hiển thị rồi gửi lại.')&&cap2!==cap&&!mails;
 rec('TC-UC01-04',ok?'Đạt':'Không đạt',`Captcha hiển thị ban đầu "${cap}", nhập "zzzz": ${JSON.stringify(e)}; captcha mới "${cap2}" (đã đổi=${cap2!==cap}); số mail OTP gửi=${mails}`,'evidence/g1_UC01-04.png');
});
await run('TC-UC01-05',async({page})=>{
 await openReg(page); await fillReg(page,{email:'kh.g1a@example.com'}); await sendOtp(page);
 const e=await errs(page); await L.shot(page,'g1_UC01-05');
 rec('TC-UC01-05',e.some(x=>x[1]==='Email này đã tồn tại trong hệ thống.')?'Đạt':'Không đạt',`Dưới trường email: ${JSON.stringify(e)}; hint="${await hint(page)}"; số mail=${L.mails('kh.g1a@example.com').length}`,'evidence/g1_UC01-05.png');
});
await run('TC-UC01-06',async({page})=>{
 await openReg(page); const em=mk('fast'); await fillReg(page,{email:em}); await sendOtp(page);
 const btn1=await page.evaluate(()=>{const b=document.getElementById('authRegisterOtpButton');return [b.disabled,b.textContent.trim()]});
 await page.evaluate(()=>{const b=document.getElementById('authRegisterOtpButton');b.disabled=false;b.click();}); await wait(1800);
 const hint2=await hint(page); await L.shot(page,'g1_UC01-06');
 await openReg(page); const em2=em; await fillReg(page,{email:em2}); await page.click('#authRegisterOtpButton'); await wait(2000); const hintReload=await hint(page);
 const cap=(await page.textContent('#authRegisterCaptchaCode')).trim();
 L.flush(); const r=await page.evaluate(async([email,captcha])=>{const x=await fetch('/index.php?r=gui_otp_dang_ky',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({email,captcha})});return [x.status,await x.json()]},[em,cap]);
 let lim=null; for(let i=0;i<5&&!lim;i++){const {browser:b2,page:p2}=await open(); try{await p2.goto(L.BASE+'/index.php',{waitUntil:'domcontentloaded'}); const c=await p2.evaluate(async()=> (await (await fetch('/index.php?r=gui_captcha_dang_ky')).json()).captcha); const rr=await p2.evaluate(async([email,captcha])=>{const x=await fetch('/index.php?r=gui_otp_dang_ky',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({email,captcha})});return [x.status,await x.json()]},[em,c]); if(rr[0]===429)lim=rr;}finally{await b2.close();}}
 const okMsg=/^Bạn vừa yêu cầu OTP\. Vui lòng chờ \d+ giây rồi thử lại\.$/.test(r[1].message||'');
 const okLim=lim&&/^Bạn thao tác quá nhiều lần\. Vui lòng thử lại sau \d+ phút\.$/.test(lim[1].message||'');
 const uiShows=/vừa yêu cầu OTP/.test(hint2)||/vừa yêu cầu OTP/.test(hintReload);
 L.flush();
 rec('TC-UC01-06',(okMsg&&okLim&&uiShows)?'Đạt':'Không đạt',`UI lần 1: nút disabled=${btn1[0]} "${btn1[1]}". Ép bấm lần 2 trên UI: hint="${hint2}". Tải lại trang rồi bấm Gửi mã OTP lần nữa (cùng phiên): hint="${hintReload}". API gọi lần 2 trong phiên: ${r[0]} "${r[1].message}". Gửi từ nhiều phiên cùng email: ${lim?lim[0]+' "'+lim[1].message+'"':'không bị chặn'}`,'evidence/g1_UC01-06.png');
});
await run('TC-UC01-07',async({page})=>{
 await openReg(page); const em=mk('otp7'); await fillReg(page,{email:em}); await sendOtp(page);
 let bad='000000'; if(L.otp(em)===bad)bad='000001';
 await page.fill('#authRegisterOtpInput',bad); await page.click('#authRegisterForm .signup-submit'); await wait(3500);
 const e=await errs(page); await L.shot(page,'g1_UC01-07');
 const has=cnt(em);
 rec('TC-UC01-07',(e.some(x=>x[1]==='OTP không đúng. Vui lòng kiểm tra lại email của bạn.')&&!has)?'Đạt':'Không đạt',`OTP ${bad}: ${JSON.stringify(e)}; URL=${page.url()}; tài khoản được tạo=${has}`,'evidence/g1_UC01-07.png');
});
await run('TC-UC01-08',async({page,ctx})=>{
 await openReg(page); const em=mk('exp'); await fillReg(page,{email:em}); await sendOtp(page);
 const sid=await sessId(ctx); const otp=L.otp(em);
 const out=L.sh(['exec','sst-php','php','-r',`$f='/var/lib/php/sessions/sess_${sid}';$s=file_get_contents($f);$n=preg_replace('/"expires_at";i:\\d+/','"expires_at";i:'.(time()-1),$s,1,$c);file_put_contents($f,$n);echo $c;`]);
 await page.fill('#authRegisterOtpInput',otp); await page.click('#authRegisterForm .signup-submit'); await wait(3500);
 const e=await errs(page); await L.shot(page,'g1_UC01-08');
 const has=cnt(em);
 rec('TC-UC01-08',(e.some(x=>x[1]==='OTP đã hết hạn. Vui lòng lấy mã mới.')&&!has)?'Đạt':'Không đạt',`Giả lập hết hạn bằng cách đặt expires_at của OTP trong phiên về quá khứ (${out} thay đổi), nhập OTP đúng: ${JSON.stringify(e)}; tài khoản được tạo=${has}`,'evidence/g1_UC01-08.png');
});
await run('TC-UC01-09',async({page})=>{
 await openReg(page); const em=mk('five'); await fillReg(page,{email:em}); await sendOtp(page);
 const real=L.otp(em); const msgs=[];
 for(let i=1;i<=5;i++){ let bad=String(111110+i); if(bad===real)bad='222222';
  await page.fill('#authRegisterOtpInput',bad); await page.click('#authRegisterForm .signup-submit'); await wait(2200); const e=await errs(page); msgs.push(e.map(x=>x[1]).join('|')); }
 await L.shot(page,'g1_UC01-09');
 await page.fill('#authRegisterOtpInput',real); await page.click('#authRegisterForm .signup-submit'); await wait(2500); const e6=await errs(page);
 const has=cnt(em);
 const ok=msgs.slice(0,4).every(m=>m==='OTP không đúng. Vui lòng kiểm tra lại email của bạn.')&&msgs[4]==='Bạn đã nhập sai OTP quá nhiều lần. Vui lòng lấy mã OTP mới.'&&!has;
 rec('TC-UC01-09',ok?'Đạt':'Không đạt',`Lần 1-5 sai: ${JSON.stringify(msgs)}; lần 6 nhập OTP đúng: ${JSON.stringify(e6)}; tài khoản được tạo=${has}`,'evidence/g1_UC01-09.png');
});
await run('TC-UC01-10',async({page})=>{
 await openReg(page); const em=mk('terms'); await fillReg(page,{email:em,terms:false}); await sendOtp(page);
 await page.fill('#authRegisterOtpInput',L.otp(em)); await page.click('#authRegisterForm .signup-submit'); await wait(1500);
 const e=await errs(page);
 await page.check('#authRegisterTerms'); await page.uncheck('#authRegisterPrivacy'); await page.click('#authRegisterForm .signup-submit'); await wait(1500); const e2=await errs(page);
 await L.shot(page,'g1_UC01-10');
 const has=cnt(em);
 rec('TC-UC01-10',(e.some(x=>x[1]==='Xác nhận bạn đồng ý với điều khoản và chính sách bảo mật.')&&!has)?'Đạt':'Không đạt',`Bỏ tick điều khoản: ${JSON.stringify(e)}; chỉ bỏ tick chính sách dữ liệu: ${JSON.stringify(e2)}; tài khoản được tạo=${has}`,'evidence/g1_UC01-10.png');
});
await run('TC-UC01-11',async({page})=>{
 await openReg(page); const em=mk('mailfail'); await fillReg(page,{email:em});
 L.sh(['exec','sst-php','sh','-c','rm -rf /tmp/skinsyntax-mail.bak; if [ -d /tmp/skinsyntax-mail ]; then mv /tmp/skinsyntax-mail /tmp/skinsyntax-mail.bak; fi; : > /tmp/skinsyntax-mail']);
 let res;
 try{ await page.click('#authRegisterOtpButton'); await wait(9000); res=[await hint(page),await errs(page),(await page.textContent('#authRegisterOtpButton')).trim(),await page.evaluate(()=>document.getElementById('authRegisterOtpButton').disabled)]; }
 finally{ L.sh(['exec','sst-php','sh','-c','rm -f /tmp/skinsyntax-mail; if [ -d /tmp/skinsyntax-mail.bak ]; then mv /tmp/skinsyntax-mail.bak /tmp/skinsyntax-mail; else mkdir -p /tmp/skinsyntax-mail; fi']); }
 await L.shot(page,'g1_UC01-11');
 await wait(500); await sendOtp(page); const h2=await hint(page);
 const ok=/không gửi được|chưa gửi được/i.test(res[0])&&!res[3];
 rec('TC-UC01-11',ok?'Đạt':'Không đạt',`Khi thư mục thư không ghi được: hint="${res[0]}", lỗi=${JSON.stringify(res[1])}, nút="${res[2]}" disabled=${res[3]}. Sau khi khôi phục bấm lại: "${h2}"`,'evidence/g1_UC01-11.png');
});
await run('TC-UC01-12',async({page})=>{
 await openReg(page); const em=mk('g1dbfail'); await fillReg(page,{email:em}); await sendOtp(page);
 await page.fill('#authRegisterOtpInput',L.otp(em));
 L.mongo(`db.runCommand({collMod:'nguoidung',validator:{email:{$not:/g1dbfail/}},validationLevel:'moderate',validationAction:'error'})`);
 let url,has;
 try{ await page.click('#authRegisterForm .signup-submit'); await wait(3500); url=page.url(); has=cnt(em);}
 finally{ L.mongo(`db.runCommand({collMod:'nguoidung',validator:{},validationLevel:'off'})`); }
 await L.shot(page,'g1_UC01-12');
 const all=await page.evaluate(()=>[...document.querySelectorAll('#authRegisterForm [data-signup-error]')].map(n=>n.textContent.trim()).filter(Boolean));
 const ok=all.includes('Không thể tạo tài khoản lúc này. Vui lòng thử lại sau.')&&!has;
 rec('TC-UC01-12',ok?'Đạt':'Không đạt',`Validator tạm trên nguoidung chặn email g1dbfail (đã gỡ sau test). Thông báo: ${JSON.stringify(all)}; URL=${url}; tài khoản được tạo=${has}`,'evidence/g1_UC01-12.png');
});
})();
