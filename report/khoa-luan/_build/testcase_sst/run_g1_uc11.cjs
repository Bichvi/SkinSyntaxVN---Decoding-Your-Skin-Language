const {L,wait,open}=require('./h_g1.cjs');
const rec=(c,s,a,e)=>L.record('g1',c,s,a,e);const J=JSON.stringify;
const body=async(p)=>{await p.waitForLoadState('load').catch(()=>{});await wait(2500);return p.content()}; const body2=(p)=>p.content().then(h=>h.replace(/<style[\s\S]*?<\/style>|<script[\s\S]*?<\/script>|<[^>]+>/g,' ').replace(/\s+/g,' '));
const who=async(p)=>{await p.waitForLoadState('load').catch(()=>{});await wait(2000);return who0(p)}; const who0=(p)=>p.evaluate(async()=>{const x=await fetch('/index.php?r=hoso',{credentials:'same-origin'});return x.url});
const clickLogout=async(p)=>{ // mở menu tài khoản rồi bấm Đăng xuất như người dùng
 await p.evaluate(()=>{const a=[...document.querySelectorAll('a[href*="r=dangxuat"],a[href*="dangxuat"]')];window.__lo=a.map(x=>x.textContent.trim().replace(/\s+/g,' ')+'|'+x.getAttribute('href')+'|'+!!x.offsetParent)});
 const info=await p.evaluate(()=>window.__lo);
 const vis=p.locator('a[href*="dangxuat"]:visible').first();
 if(await vis.count()){await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded',timeout:60000}).catch(()=>{}),vis.click()]);}
 else{ const trig=p.locator('.header-account, [class*=account-menu] button, [class*=header-account] ').first(); await trig.hover().catch(()=>{}); await wait(600); const v2=p.locator('a[href*="dangxuat"]:visible').first(); if(await v2.count()){await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded',timeout:60000}).catch(()=>{}),v2.click()]);} else {await p.evaluate(()=>document.querySelector('a[href*="dangxuat"]').click()); await p.waitForLoadState('domcontentloaded');} }
 await wait(2000); return info;};
(async()=>{
L.flush();
{const {browser,page}=await open();try{
 await L.login(page,'kh.g1a@example.com'); await page.goto(L.BASE+'/index.php?r=home',{waitUntil:'domcontentloaded',timeout:120000}); await wait(2500);
 const info=await clickLogout(page); const b=await body(page); const url=page.url(); const w=await who(page); await L.shot(page,'g1_UC11-01');
 rec('TC-UC11-01',(/Đã đăng xuất\./.test(b)&&/r=home|\/$|index\.php$/.test(url)&&/auth=login|dangnhap/.test(w))?'Đạt':'Không đạt',`Liên kết đăng xuất tìm thấy: ${J(info.slice(0,3))}; sau bấm: URL ${url}, hiện "Đã đăng xuất."=${/Đã đăng xuất\./.test(b)}; mở lại hoso -> ${w}`,'evidence/g1_UC11-01.png');
}catch(e){rec('TC-UC11-01','Không chạy được','Lỗi script: '+e.message.split('\n')[0])}finally{await browser.close()}}
{const {browser,ctx,page}=await open();try{
 await L.login(page,'kh.g1a@example.com'); const p2=await ctx.newPage(); p2.setDefaultTimeout(30000);
 await page.goto(L.BASE+'/index.php?r=home',{waitUntil:'domcontentloaded',timeout:120000}); await p2.goto(L.BASE+'/index.php?r=home',{waitUntil:'domcontentloaded',timeout:120000}); await wait(2000);
 await page.goto(L.BASE+'/index.php?r=dangxuat',{waitUntil:'domcontentloaded'}); await wait(1500);
 await p2.bringToFront(); const info=await clickLogout(p2); const b=await body(p2); const url=p2.url(); const w=await who(p2); await L.shot(p2,'g1_UC11-02');
 rec('TC-UC11-02',(/Đã đăng xuất\./.test(b)&&/home|index\.php$|\/$/.test(url)&&/auth=login|dangnhap/.test(w))?'Đạt':'Không đạt',`Tab 1 đã đăng xuất, bấm Đăng xuất ở tab 2 (menu ${J(info.slice(0,2))}): URL ${url}, hiện "Đã đăng xuất."=${/Đã đăng xuất\./.test(b)}, hoso -> ${w}`,'evidence/g1_UC11-02.png');
}catch(e){rec('TC-UC11-02','Không chạy được','Lỗi script: '+e.message.split('\n')[0])}finally{await browser.close()}}
{const {browser,ctx,page}=await open();try{
 await L.login(page,'kh.g1a@example.com'); await page.goto(L.BASE+'/index.php?r=home',{waitUntil:'domcontentloaded',timeout:120000}); await wait(2500);
 const pre=await who(page); const lk=page.locator('a[href*="dangxuat"]').first(); const href=await lk.getAttribute('href');
 await ctx.setOffline(true); let err=null; await page.goto(L.BASE+'/'+href.replace(/^\//,''),{timeout:15000}).catch(e=>{err=e.message.split('\n')[0]});
 await ctx.setOffline(false); await wait(1000);
 const w=await who(page); const logged=!/auth=login|dangnhap/.test(w); await L.shot(page,'g1_UC11-03');
 rec('TC-UC11-03',(!/auth=login|dangnhap/.test(pre))?(logged?'Không đạt':'Không chạy được'):(logged?'Không đạt':'Đạt'),`${logged?'[DOC] ':''}Trước khi ngắt mạng hoso -> ${pre}. Ngắt mạng rồi bấm Đăng xuất: yêu cầu thất bại (${err}), yêu cầu không tới máy chủ; bật lại mạng, mở hoso -> ${w} (${logged?'phiên vẫn còn đăng nhập vì lệnh đăng xuất chưa tới máy chủ':'đã đăng xuất'}); đăng xuất xảy ra hoàn toàn phía máy chủ nên không thể giữ trạng thái đã đăng xuất khi mạng đứt trước khi gửi`,'evidence/g1_UC11-03.png');
}catch(e){rec('TC-UC11-03','Không chạy được','Lỗi script: '+e.message.split('\n')[0])}finally{await browser.close()}}
})();
