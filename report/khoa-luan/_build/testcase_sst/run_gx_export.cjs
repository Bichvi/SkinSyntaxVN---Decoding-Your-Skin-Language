const X=require('./g4x.cjs');const L=require('./lib.cjs');
const mode=process.argv[2];
(async()=>{
 const s=await X.open(mode==='xlsx'?'admin.g4@example.com':'admin.g6@example.com');const p=s.p;
 const route=mode==='xlsx'?'admin_reports':'admin_feature_feedback';
 const q=mode==='xlsx'?'&start_date=2026-01-01&end_date=2026-12-31':'';
 await p.goto(`${X.B}/index.php?r=${route}${q}`,{waitUntil:'domcontentloaded'});await p.evaluate(()=>document.querySelectorAll('.modal-backdrop,[id*=survey i]').forEach(e=>e.remove()));
 const before=await X.txt(p);
 const url=mode==='xlsx'?`${X.B}/index.php?r=admin_reports${q}&export=excel`:`${X.B}/index.php?r=admin_feature_feedback&format=csv&scope=responses`;
 const r=await p.evaluate(async(u)=>{const x=await fetch(u,{credentials:'same-origin'});const t=await x.text();const b={size:t.length};return {s:x.status,u:x.url,ct:x.headers.get('content-type'),cd:x.headers.get('content-disposition'),size:b.size,flash:(/class="alert[^"]*"[^>]*>([\s\S]*?)<\/div>/.exec(t)||[])[1]}},url);
 const msg=(r.flash||'').replace(/<[^>]+>/g,' ').replace(/\s+/g,' ').trim();
 console.log(JSON.stringify(r),msg);
 // UI: nhan nut xuat
 await p.goto(`${X.B}/index.php?r=${route}${q}`,{waitUntil:'domcontentloaded'});await p.evaluate(()=>document.querySelectorAll('.modal-backdrop,[id*=survey i]').forEach(e=>e.remove()));
 let ui=null;
 const btn=mode==='xlsx'?p.locator('button[name=export][value=excel]'):p.locator('a[href*="format=csv"]').first();
 if(await btn.count()){const nav=p.waitForNavigation({timeout:8000,waitUntil:'domcontentloaded'}).then(()=>true).catch(()=>false);const dl=p.waitForEvent('download',{timeout:8000}).then(()=>'download').catch(()=>null);await btn.click();const [n,d]=await Promise.all([nav,dl]);await p.waitForTimeout(500);ui={nav:n,download:d,alerts:await p.locator('.alert').allInnerTexts(),url:p.url()};}
 console.log(JSON.stringify(ui));
 const ok=ui&&!ui.download&&ui.alerts.some(a=>/Không thể (tạo tệp báo cáo|xuất dữ liệu)/.test(a));
 const code=mode==='xlsx'?'TC-UC34-07':'TC-UC45-06', g=mode==='xlsx'?'g4':'g6';
 L.record(g,code,ok?'Đạt':'Không đạt',`${ok?'':'[CODE] '}PHP riêng cổng 8194 (${mode==='xlsx'?'open_basedir loại thư mục tạm, không tạo được tệp Excel':'disable_functions=fputcsv, không ghi được CSV'}): bấm nút xuất trên giao diện: tải tệp=${ui&&ui.download}, điều hướng=${ui&&ui.nav}, cảnh báo=${JSON.stringify(ui&&ui.alerts)}; URL=${ui&&ui.url}; gọi trực tiếp: HTTP ${r.s}, content-type=${r.ct}, kích thước=${r.size}`);
 await s.browser.close();})();
