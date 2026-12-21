const X=require('./g4x.cjs');const L=require('./lib.cjs');
(async()=>{
 const s=await X.open(null);const p=s.p;
 await p.goto(X.B+'/index.php?r=home',{waitUntil:'domcontentloaded'});
 const r=await p.evaluate(async()=>{const fd=new URLSearchParams({email:'kh.g2a@example.com',mat_khau:'Abcd@1234'});const x=await fetch('/index.php?r=xulydangnhap',{method:'POST',body:fd,credentials:'same-origin'});const t=await x.text();return {u:x.url,s:x.status,has:t.includes('Không kết nối được cơ sở dữ liệu. Vui lòng thử lại sau ít giây.'),outage:t.includes('Dữ liệu đang tạm thời chưa kết nối được'),fatal:/Fatal error/.test(t)}});
 const ok=r.has&&!r.fatal;
 L.record('g1','TC-UC10-12',ok?'Đạt':'Không đạt',`PHP riêng cổng 8194 với MONGO_URI trỏ host không tồn tại (đã gỡ); gửi đăng nhập kh.g2a: HTTP ${r.s}, chuyển tới ${r.u}; trang hiển thị đúng câu "Không kết nối được cơ sở dữ liệu. Vui lòng thử lại sau ít giây."=${r.has}; Fatal error=${r.fatal}`);
 await s.browser.close();})();
