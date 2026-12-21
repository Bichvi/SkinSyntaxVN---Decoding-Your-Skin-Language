const {L,wait,open}=require('./h_g1.cjs');
const G='g1'; const rec=(c,s,a,e)=>L.record(G,c,s,a,e);
const only=process.argv[2]?process.argv[2].split(','):null;
const run=async(code,fn)=>{ if(only&&!only.includes(code))return; const o=await open(); try{await fn(o);}catch(e){rec(code,'Không chạy được','Lỗi script: '+String(e.message).split('\n')[0]);try{await L.shot(o.page,'g1_'+code+'_err');}catch(_){}}finally{await o.browser.close();}};
const J=JSON.stringify;
const H='$2y$10$HocXaOaRzCerKafLyPrIdezHUtxBWsNR8VrS9a4AF60tp6k66XMtK';
const home=async(page)=>{await page.goto(L.BASE+'/index.php',{waitUntil:'domcontentloaded',timeout:120000});await wait(2500);};
// POST form và trả (url cuối, thông báo trong hộp thoại hoặc trang)
const post=(page,route,fields)=>page.evaluate(async([route,fields])=>{const r=await fetch('/index.php?r='+route,{method:'POST',body:new URLSearchParams(fields),credentials:'same-origin'});const h=await r.text();const d=new DOMParser().parseFromString(h,'text/html');const a=[...d.querySelectorAll('.auth-modal-alert,.alert')].map(e=>e.textContent.trim().replace(/\s+/g,' ')).filter(Boolean);return {url:r.url,status:r.status,alerts:a.slice(0,3),title:(d.querySelector('h1,h2,h3')||{}).textContent};},[route,fields]);
const sessUser=(page)=>page.evaluate(async()=>{const r=await fetch('/index.php?r=hoso',{credentials:'same-origin',redirect:'manual'});return r.type==='opaqueredirect'?'redirect':r.status});
const mkAcct=(em)=>L.mongo(`(function(){db.nguoidung.deleteMany({email:${J(em)}});db.nguoidung.insertOne({ho_ten:'G1 Reset',email:${J(em)},mat_khau:${J(H)},vai_tro:'khach_hang',id:NumberInt(990200+Math.floor(Math.random()*500)),terms_agree:true,privacy_consent:true,created_at:new Date()});return 1})()`);
const forgot=async(page,em)=>post(page,'gui_lien_ket_dat_lai',{email:em});
const tokenOf=(em)=>{for(const m of L.mails(em).slice(0,3)){let b=m;const q=m.match(/\n\r?\n([A-Za-z0-9+\/=\r\n]{80,})/);if(q)b+=Buffer.from(q[1].replace(/\s/g,''),'base64').toString('utf8');const x=b.match(/token=([a-f0-9]{64})/);if(x)return x[1];}return null;};
(async()=>{
L.flush();
await run('TC-UC10-01',async({page,browser})=>{
 await home(page);
 await page.evaluate(()=>{const a=[...document.querySelectorAll('[data-auth-tab="login"]')].find(e=>e.offsetParent!==null);a.click()}); await wait(1200);
 const sid0=(await page.context().cookies()).find(c=>/sess/i.test(c.name))?.value;
 await page.fill('#authModal [data-auth-panel="login"] input[type=email], #authModal [data-auth-panel="login"] input[name=email]','kh.g1a@example.com');
 await page.fill('#authModal [data-auth-panel="login"] input[type=password]','Abcd@1234');
 await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded',timeout:60000}).catch(()=>{}),page.locator('#authModal [data-auth-panel="login"] button[type=submit]').first().click()]); await wait(2500);
 const sid1=(await page.context().cookies()).find(c=>/sess/i.test(c.name))?.value;
 const body=await page.content().then(h=>h.replace(/<[^>]+>/g,' ').replace(/\s+/g,' '));
 const msg=/Đăng nhập thành công\./.test(body); const url=page.url(); await L.shot(page,'g1_UC10-01');
 const res=[];
 for(const [em,exp] of [['nv.g1@example.com','staff_dashboard'],['admin.g1@example.com','admin_dashboard']]){const c=await browser.newContext();const p=await c.newPage();p.setDefaultTimeout(30000);const r=await L.login(p,em);res.push([em,r.url.split('?')[1]]);await c.close();}
 rec('TC-UC10-01',(/r=home|index\.php$/.test(url)||url.endsWith('/'))&&msg&&sid0!==sid1?'Đạt':'Không đạt',`Khách kh.g1a đăng nhập bằng hộp thoại: URL sau ${url}, thông báo "Đăng nhập thành công." hiển thị=${msg}, mã phiên đổi=${sid0!==sid1}; nhân viên/quản trị: ${J(res)}`,'evidence/g1_UC10-01.png');
});
await run('TC-UC10-02',async({page})=>{
 const em='kh.g1reset@example.com'; mkAcct(em); L.flush(); await home(page);
 const r1=await forgot(page,em); const tok=tokenOf(em);
 let r2=null,r3=null,txt=null;
 if(tok){ await page.goto(L.BASE+'/index.php?r=dat_lai_mat_khau&token='+tok,{waitUntil:'domcontentloaded'}); txt=await page.evaluate(()=>document.querySelector('main')?.innerText.replace(/\s+/g,' ').slice(0,200)); r2=await post(page,'dat_lai_mat_khau',{token:tok,mat_khau_moi:'Matkhau@123',xac_nhan_mat_khau:'Matkhau@123'}); }
 const ctx2=await page.context().browser().newContext(); const p2=await ctx2.newPage(); const lg=await L.login(p2,em,'Matkhau@123'); await ctx2.close();
 const okLogin=!/auth=login/.test(lg.url);
 rec('TC-UC10-02',(r1.alerts.join('|').includes('Liên kết đặt lại mật khẩu đã được gửi tới email của bạn.')&&r2&&r2.alerts.join('|').includes('Đặt lại mật khẩu thành công. Bạn có thể đăng nhập ngay bây giờ.')&&okLogin)?'Đạt':'Không đạt',`Gửi yêu cầu cho ${em}: ${J(r1.alerts)}; trang đặt lại (token từ thư): "${txt}"; đặt mật khẩu Matkhau@123: ${J(r2&&r2.alerts)}; đăng nhập bằng mật khẩu mới thành công=${okLogin} (${lg.url})`,'');
});
await run('TC-UC10-03',async({page})=>{
 await home(page); const o={}; for(const p of ['google','facebook']){const r=await page.request.get(L.BASE+'/index.php?r=auth_social&provider='+p,{maxRedirects:0}); const loc=r.headers()['location']||''; o[p]=[r.status(),loc.replace(/client_id=[^&]*/,'client_id=***').replace(/state=[^&]*/,'state=***').replace(/nonce=[^&]*/,'nonce=***').replace(/code_challenge=[^&]*/,'code_challenge=***').slice(0,150)];}
 rec('TC-UC10-03','Không chạy được',`Cần tài khoản Google/Facebook thật để xác thực tại nhà cung cấp (và nhận email về); sst chuyển thẳng ra trang nhà cung cấp thật. Bấm nút Google/Facebook: ${J(o)}. Phần xác nhận mã liên kết đã thử ở TC-UC10-07 bằng phiên dựng sẵn.`);
});
await run('TC-UC10-04',async({page})=>{
 await home(page); const a=await post(page,'gui_lien_ket_dat_lai',{email:'nguyenan.com'}); const b=await post(page,'gui_lien_ket_dat_lai',{email:''});
 rec('TC-UC10-04',(a.alerts.join('|').includes('Vui lòng nhập email hợp lệ để nhận liên kết đặt lại mật khẩu.'))?'Đạt':'Không đạt',`Email nguyenan.com: ${J(a.alerts)} -> ${a.url}; email trống: ${J(b.alerts)}`,'');
});
await run('TC-UC10-05',async({page})=>{
 const em='kh.g1reset@example.com'; mkAcct(em); L.flush(); await home(page); await forgot(page,em); const tok=tokenOf(em);
 const cols=L.mongo('db.password_reset_tokens.findOne({},{_id:0})');
 L.mongo(`db.password_reset_tokens.updateMany({email:${J(em)}},{$set:{expires_at:new Date(Date.now()-3600000)}})`);
 const keys=L.mongo('Object.keys(db.password_reset_tokens.findOne({email:'+J(em)+'})||{})');
 await page.goto(L.BASE+'/index.php?r=dat_lai_mat_khau&token='+tok,{waitUntil:'domcontentloaded'}); const page1=await page.evaluate(()=>document.querySelector('main')?.innerText.replace(/\s+/g,' ').slice(0,200));
 const r=await post(page,'dat_lai_mat_khau',{token:tok,mat_khau_moi:'Matkhau@123',xac_nhan_mat_khau:'Matkhau@123'});
 // liên kết đã dùng
 await forgot(page,em); const t2=tokenOf(em); const u1=await post(page,'dat_lai_mat_khau',{token:t2,mat_khau_moi:'Matkhau@123',xac_nhan_mat_khau:'Matkhau@123'}); const u2=await post(page,'dat_lai_mat_khau',{token:t2,mat_khau_moi:'Matkhau@456',xac_nhan_mat_khau:'Matkhau@456'});
 const want='Liên kết đặt lại mật khẩu đã hết hạn hoặc đã được sử dụng.';
 rec('TC-UC10-05',(r.alerts.join('|').includes(want)&&u2.alerts.join('|').includes(want))?'Đạt':'Không đạt',`Token đặt hết hạn (khóa CSDL ${J(keys)}): trang mở link "${page1}"; gửi mật khẩu mới: ${J(r.alerts)}. Token đã dùng một lần: lần 1 ${J(u1.alerts)}, lần 2 ${J(u2.alerts)}`,'');
});
await run('TC-UC10-06',async({page})=>{
 const em='kh.g1reset@example.com'; mkAcct(em); L.flush(); await home(page); await forgot(page,em); const tok=tokenOf(em);
 const a=await post(page,'dat_lai_mat_khau',{token:tok,mat_khau_moi:'12345',xac_nhan_mat_khau:'12345'}); const b=await post(page,'dat_lai_mat_khau',{token:tok,mat_khau_moi:'Matkhau@123',xac_nhan_mat_khau:'Matkhau@124'});
 rec('TC-UC10-06',(a.alerts.join('|').includes('Mật khẩu mới phải có ít nhất 6 ký tự.')&&b.alerts.join('|').includes('Xác nhận mật khẩu không khớp.'))?'Đạt':'Không đạt',`Mật khẩu 12345: ${J(a.alerts)} -> ${a.url.split('?')[1]}; xác nhận lệch: ${J(b.alerts)}`,'');
});
await run('TC-UC10-07',async({page,ctx})=>{
 await home(page); const sid=(await ctx.cookies()).find(c=>/sess/i.test(c.name))?.value; const em='kh.g1a@example.com';
 const cid=L.mongo(`db.nguoidung.findOne({email:${J(em)}})._id.$oid||String(db.nguoidung.findOne({email:${J(em)}})._id)`);
 const php=`$f='/var/lib/php/sessions/sess_${sid}';$s=@file_get_contents($f);$p=['provider'=>'google','subject'=>'g1-test','email'=>'${em}','customer_id'=>'${cid}','form_token'=>'g1tok','expires'=>time()+600,'email_sent_at'=>time(),'email_challenge'=>['hash'=>password_hash('123456',PASSWORD_BCRYPT),'expires'=>time()+300,'failed_attempts'=>0]];file_put_contents($f,$s.'oauth_pending_link|'.serialize($p));echo 'ok';`;
 L.sh(['exec','sst-php','php','-r',php]);
 const r=await post(page,'auth_social',{oauth_link_action:'verify_code',oauth_link_code:'000000',oauth_link_token:'g1tok'});
 rec('TC-UC10-07',(r.alerts.join('|').includes('Mã không đúng, đã hết hạn hoặc đã dùng. Hãy thử lại hoặc lấy mã mới.'))?'Đạt':'Không đạt',`Dựng sẵn trạng thái chờ liên kết Google cho ${em} trong phiên (mã đúng là 123456), nhập 000000: ${J(r.alerts)} -> ${r.url.split('?')[1]}`,'');
});
await run('TC-UC10-08',async({page})=>{
 L.flush(); await home(page); const out=[]; const em='kh.g1b@example.com';
 for(let i=1;i<=11;i++){const r=await post(page,'xulydangnhap',{email:em,mat_khau:'Sai@'+i+'0000'});out.push([i,r.alerts.join('|')]);}
 const ok0=await post(page,'xulydangnhap',{email:em,mat_khau:'Abcd@1234'}); const s=await sessUser(page);
 L.flush();
 rec('TC-UC10-08',(/^Bạn thao tác quá nhiều lần\. Vui lòng thử lại sau \d+ phút\.$/.test(out[10][1])&&/Email hoặc mật khẩu không đúng\./.test(out[9][1]))?'Đạt':'Không đạt',`Lần 10: "${out[9][1]}"; lần 11: "${out[10][1]}"; sau đó thử mật khẩu ĐÚNG: ${J(ok0.alerts)} (không đăng nhập được, hoso=${s})`,'');
});
await run('TC-UC10-09',async({page})=>{
 L.flush(); await home(page); const r=await post(page,'xulydangnhap',{email:'kh.g1a@example.com',mat_khau:'Sai@12345'}); const s=await page.evaluate(async()=>{const x=await fetch('/index.php?r=hoso',{credentials:'same-origin'});return x.url});
 rec('TC-UC10-09',(r.alerts.join('|').includes('Email hoặc mật khẩu không đúng.')&&/auth=login|dangnhap/.test(s))?'Đạt':'Không đạt',`Mật khẩu Sai@12345: ${J(r.alerts)}; mở hoso sau đó chuyển tới ${s} (không có phiên)`,'');
});
await run('TC-UC10-10',async({page})=>{
 L.mongo(`(function(){db.nhan_vien.deleteMany({email:'nv.g1lock@example.com'});const d=db.nhan_vien.findOne({email:'nv.g1@example.com'});delete d._id;d.email='nv.g1lock@example.com';d.ma_nv=NumberInt(990301);d.trang_thai='locked';db.nhan_vien.insertOne(d);return 1})()`);
 try{ L.flush(); await home(page); const r=await post(page,'xulydangnhap',{email:'nv.g1lock@example.com',mat_khau:'Abcd@1234'}); const s=await page.evaluate(async()=>(await fetch('/index.php?r=staff_dashboard',{credentials:'same-origin'})).url);
  rec('TC-UC10-10',(r.alerts.join('|').includes('Tài khoản nhân viên hiện đang bị tạm khóa hoặc ngừng hoạt động.')&&!/staff_dashboard/.test(s))?'Đạt':'Không đạt',`Nhân viên trang_thai=locked: ${J(r.alerts)}; mở staff_dashboard sau đó -> ${s}`,'');
 } finally { L.mongo(`db.nhan_vien.deleteMany({email:'nv.g1lock@example.com'})`); }
});
await run('TC-UC10-11',async({page})=>{
 const em='kh.g1reset@example.com'; mkAcct(em); L.flush(); await home(page);
 L.sh(['exec','sst-php','sh','-c','rm -rf /tmp/skinsyntax-mail.bak; if [ -d /tmp/skinsyntax-mail ]; then mv /tmp/skinsyntax-mail /tmp/skinsyntax-mail.bak; fi; : > /tmp/skinsyntax-mail']);
 let r; try{ r=await forgot(page,em); } finally { L.sh(['exec','sst-php','sh','-c','rm -f /tmp/skinsyntax-mail; if [ -d /tmp/skinsyntax-mail.bak ]; then mv /tmp/skinsyntax-mail.bak /tmp/skinsyntax-mail; else mkdir -p /tmp/skinsyntax-mail; fi']); }
 const again=await forgot(page,em);
 rec('TC-UC10-11',/chưa gửi được|Không gửi được/.test(r.alerts.join('|'))?'Đạt':'Không đạt',`Dịch vụ thư lỗi: ${J(r.alerts)} -> ${r.url.split('?')[1]}; thử lại sau khi khôi phục: ${J(again.alerts)}. Chữ thật dài hơn testcase ("...Vui lòng cấu hình máy chủ mail cho PHP/XAMPP để sử dụng chức năng này.", AuthController.php dòng 458)`,'');
});
await run('TC-UC10-12',async()=>{
 rec('TC-UC10-12','Không chạy được','Thông báo "Không kết nối được cơ sở dữ liệu. Vui lòng thử lại sau ít giây." chỉ phát sinh khi MongoDB\\Driver ConnectionException (AuthController.php dòng 341-348). Mongo sst dùng chung nhiều nhóm, không được tắt hay ngắt kết nối nên không mô phỏng được.');
});
})();
