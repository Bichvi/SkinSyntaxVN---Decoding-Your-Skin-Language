const {L,wait,open}=require('./h_g1.cjs');
const G='g1'; const rec=(c,s,a,e)=>L.record(G,c,s,a,e);
const only=process.argv[2]?process.argv[2].split(','):null;
const run=async(code,fn)=>{ if(only&&!only.includes(code))return; const o=await open(); try{await fn(o);}catch(e){rec(code,'Không chạy được','Lỗi script: '+String(e.message).split('\n')[0]);try{await L.shot(o.page,'g1_'+code+'_err');}catch(_){}}finally{await o.browser.close();}};
const J=JSON.stringify;
const go=async(page,q)=>{await page.goto(L.BASE+'/index.php?'+q,{waitUntil:'domcontentloaded',timeout:60000});await wait(1800);};
const cards=(page)=>page.evaluate(()=>[...document.querySelectorAll('#catalogResults .product-meta')].map(m=>({n:(m.querySelector('.name')||{}).textContent?.trim(),p:parseInt(((m.querySelector('.price')||{}).textContent||'').replace(/\D/g,''))||0})));
const summary=(page)=>page.evaluate(()=>(document.getElementById('catalogSummary')||{}).textContent?.trim());
const results=(page)=>page.evaluate(()=>(document.getElementById('catalogResults')||{innerText:''}).innerText.replace(/\s+/g,' ').trim());
const asc=(a)=>a.every((v,i)=>i===0||a[i-1]<=v);
(async()=>{
L.flush();
await run('TC-UC03-01',async({page})=>{
 await go(page,'r=home');
 await page.fill('#liveSearchForm input[name=q]','kem chống nắng'); await page.press('#liveSearchForm input[name=q]','Enter'); await page.waitForLoadState('domcontentloaded'); await wait(2500);
 await page.locator('label[for="catf-skin-dau"]').evaluate(e=>e.click()); await wait(2500);
 await page.selectOption('#catalogSortSelect','price_asc'); await wait(2500);
 const url=page.url(); const sum=await summary(page); const cs=await cards(page); const prices=cs.map(c=>c.p);
 const pager=await page.evaluate(()=>document.querySelectorAll('.pagination .page-link').length);
 const hist=await page.evaluate(async()=>await (await fetch('/index.php?r=api_smart_search&q=')).json());
 await L.shot(page,'g1_UC03-01');
 const inHist=JSON.stringify(hist.history||[]).toLowerCase().includes('kem chống nắng');
 const ok=/q=/.test(url)&&/price_asc/.test(url)&&/loai_da/.test(url)&&prices.length>0&&asc(prices)&&inHist&&pager>0;
 rec('TC-UC03-01',ok?'Đạt':'Không đạt',`URL ${url}; tóm tắt "${sum}"; ${cs.length} thẻ trên trang, giá ${prices.slice(0,8).join(',')} tăng dần=${asc(prices)}; nút phân trang=${pager}; lịch sử tìm kiếm phiên (api_smart_search q rỗng).history=${J(hist.history)} chứa từ khóa=${inHist}`,'evidence/g1_UC03-01.png');
});
await run('TC-UC03-02',async({page})=>{
 await go(page,'r=tatca&q=xyzabc'); const t=await results(page); const sum=await summary(page); await L.shot(page,'g1_UC03-02');
 rec('TC-UC03-02',/Không tìm thấy sản phẩm phù hợp/.test(t)?'Đạt':'Không đạt',`Tóm tắt "${sum}"; vùng kết quả: "${t.slice(0,400)}"`,'evidence/g1_UC03-02.png');
});
await run('TC-UC03-03',async({page})=>{
 await go(page,'r=tatca&q=kem'); await page.locator('summary:has-text("Khoảng giá")').click(); await page.fill('#catfPriceMin','500000'); await page.fill('#catfPriceMax','100000'); await page.press('#catfPriceMax','Enter'); await wait(3500);
 const url=page.url(); const cs=await cards(page); const ps=cs.map(c=>c.p); const mn=Math.min(...ps), mx=Math.max(...ps); const sum=await summary(page);
 const vals=await page.evaluate(()=>[document.getElementById('catfPriceMin')?.value,document.getElementById('catfPriceMax')?.value,document.getElementById('catfPriceNote')?.textContent.trim()]);
 await L.shot(page,'g1_UC03-03');
 const ok=ps.length>0&&mn>=100000&&mx<=500000;
 rec('TC-UC03-03',ok?'Đạt':'Không đạt',`Nhập từ 500000 đến 100000: URL ${url}; ô giá sau lọc=${J(vals)}; ${ps.length} thẻ, giá nhỏ nhất ${mn}, lớn nhất ${mx}; tóm tắt "${sum}"`,'evidence/g1_UC03-03.png');
});
await run('TC-UC03-04',async({page})=>{
 await go(page,'r=tatca&q='+encodeURIComponent('ceravee')); const dym=await page.evaluate(()=>{const e=document.querySelector('.search-did-you-mean');return e?[e.dataset.didYouMean,e.textContent.replace(/\s+/g,' ').trim(),[...e.querySelectorAll('a')].map(a=>a.getAttribute('href'))]:null}); const sum=await summary(page); await L.shot(page,'g1_UC03-04');
 const ok=dym&&/Có phải bạn muốn tìm/.test(dym[1]);
 const ex=dym&&dym[2].some(h=>/exact=1/.test(h)&&/ceravee/i.test(decodeURIComponent(h)));
 rec('TC-UC03-04',ok&&ex?'Đạt':'Không đạt',(dym&&!ok?'[CODE] ':'')+`Dữ liệu: từ khóa ceravee (gõ sai hãng CeraVe); liên kết tìm chính xác từ khóa gốc=${ex}. Tóm tắt "${sum}"; khối sửa từ khóa: ${J(dym)}`,'evidence/g1_UC03-04.png');
});
await run('TC-UC03-05',async({page})=>{
 await go(page,'r=home'); await page.route('**/index.php?r=api_smart_search*',r=>r.abort()); await page.route('**r=live_search*',r=>r.abort());
 await page.click('#liveSearchForm input[name=q], #liveSearchForm input[type=search], #liveSearchForm input[type=text]'); await page.keyboard.type('kem',{delay:80}); await wait(2500);
 const dd=await page.evaluate(()=>{const d=document.getElementById('smartSearchDropdown');return [d.hidden,d.textContent.trim()]}); await L.shot(page,'g1_UC03-05');
 rec('TC-UC03-05',/Không thể tải dữ liệu tìm kiếm\./.test(dd[1])?'Đạt':'Không đạt',`Chặn lời gọi api_smart_search bằng page.route; hộp gợi ý hidden=${dd[0]} nội dung="${dd[1]}"`,'evidence/g1_UC03-05.png');
});
await run('TC-UC03-06',async({page})=>{
 await page.route('**r=search_more*',r=>r.fulfill({status:500,body:'err'}));
 await page.goto(L.BASE+'/index.php?r=tatca&q=kem+ch%E1%BB%91ng+n%E1%BA%AFng',{waitUntil:'load'}).catch(()=>{}); await wait(3500);
 const sum=await summary(page); const cs=await cards(page); const more=await page.evaluate(()=>{const e=document.querySelector('[data-search-more]');return e?[e.getAttribute('aria-busy'),e.textContent.trim().slice(0,100),e.offsetHeight]:null});
 await L.shot(page,'g1_UC03-06');
 rec('TC-UC03-06',(cs.length>0&&(!more||more[1]===''))?'Đạt':'Không đạt',`Chặn tải khối "Gợi ý thêm" (search_more trả 500): tóm tắt "${sum}", ${cs.length} thẻ kết quả chính vẫn hiển thị; khối gợi ý thêm=${J(more)}; lỗi JS trang=${J(page.errors)}`,'evidence/g1_UC03-06.png');
});
// UC04
await run('TC-UC04-01',async({page})=>{
 await go(page,'r=danhmuc'); const info=await page.evaluate(()=>{const gs=[...document.querySelectorAll('.danhmuc-grid a')].map(a=>[a.textContent.replace(/\s+/g,' ').trim().slice(0,60),a.getAttribute('href')]);return gs.slice(0,40)});
 const parent=info.find(x=>/Chăm Sóc Da Mặt|Chăm sóc da mặt/i.test(x[0])&&/cap1|ma_danh_muc|tatca/.test(x[1]));
 const child=info.find(x=>/Sữa Rửa Mặt/i.test(x[0]));
 await L.shot(page,'g1_UC04-01_dm');
 if(!child){rec('TC-UC04-01','Không đạt',`Trang danh mục không có liên kết Sữa rửa mặt. Liên kết: ${J(info)}`);return;}
 await page.goto(L.BASE+'/'+child[1].replace(/^\//,''),{waitUntil:'domcontentloaded'}); await wait(2000);
 await page.selectOption('#catalogSortSelect','price_asc'); await wait(2500);
 const url=page.url(); const sum=await summary(page); const cs=await cards(page); const ps=cs.map(c=>c.p); const pager=await page.evaluate(()=>document.querySelectorAll('.pagination .page-link').length);
 const title=await page.evaluate(()=>document.querySelector('.catf-title')?.textContent.trim());
 await L.shot(page,'g1_UC04-01');
 rec('TC-UC04-01',(/tatca|timkiem/.test(url)&&ps.length>0&&asc(ps))?'Đạt':'Không đạt',`Danh mục: có ${info.length} liên kết (cha: ${J(parent)}; con: ${J(child)}); mở ${url}; tiêu đề "${title}", tóm tắt "${sum}", ${ps.length} thẻ giá ${ps.slice(0,6).join(',')} tăng dần=${asc(ps)}, nút phân trang=${pager}`,'evidence/g1_UC04-01.png');
});
await run('TC-UC04-02',async({page})=>{
 await go(page,'r=product_collection&type=best_seller');
 const t=await page.evaluate(()=>({h:[...document.querySelectorAll('h1,h2')].map(e=>e.textContent.trim()).slice(0,3),n:document.querySelectorAll('.product-meta, [class*=product-card]').length,names:[...document.querySelectorAll('.product-meta .name')].slice(0,3).map(e=>e.textContent.trim()),txt:document.body.innerText.includes('Bán chạy')}));
 await L.shot(page,'g1_UC04-02');
 rec('TC-UC04-02',t.n>0&&t.txt?'Đạt':'Không đạt',`Dữ liệu: nhóm sản phẩm thật "Bán chạy" (route product_collection&type=best_seller, thay cho tên giả "Chăm sóc da mùa hè"). Tiêu đề ${J(t.h)}, ${t.n} thẻ sản phẩm, ví dụ ${J(t.names)}; trang có chữ "Bán chạy"=${t.txt}`,'evidence/g1_UC04-02.png');
});
await run('TC-UC04-03',async({page})=>{
 L.flush(); L.mongo("db.san_pham.renameCollection('san_pham_g1tmp')");
 let t,url;
 try{ L.flush(); await go(page,'r=danhmuc'); t=await page.evaluate(()=>document.querySelector('.container .alert, main .alert')?.textContent.trim()||document.body.innerText.slice(0,300)); const link=await page.evaluate(()=>[...document.querySelectorAll('a')].filter(a=>/Xem toàn bộ sản phẩm/.test(a.textContent)).map(a=>a.getAttribute('href')));t=[t,link]; await L.shot(page,'g1_UC04-03'); }
 finally{ L.mongo("db.san_pham_g1tmp.renameCollection('san_pham')"); L.flush(); }
 const back=L.mongo('db.san_pham.countDocuments()');
 rec('TC-UC04-03',(/Chưa có danh mục nào đang có sản phẩm\./.test(t[0]))?'Đạt':'Không đạt',`Đổi tên tạm san_pham trong khoảng vài giây (đã khôi phục, ${back} sản phẩm) rồi mở trang danh mục: cảnh báo "${t[0]}", liên kết gợi ý xem toàn bộ: ${J(t[1])}`,'evidence/g1_UC04-03.png');
});
await run('TC-UC04-04',async({page})=>{
 const q=L.mongo('(function(){const cat=db.danh_muc.findOne({ma_danh_muc:9});const used=db.san_pham.distinct("ma_thuong_hieu",{ma_danh_muc:9});const th=db.thuong_hieu.findOne({ma_thuong_hieu:{$nin:used}});const tot=db.san_pham.countDocuments({ma_thuong_hieu:th.ma_thuong_hieu});return {cat:cat.ten_danh_muc,th:th.ten_thuong_hieu,tot:tot,inCat:db.san_pham.countDocuments({ma_danh_muc:9})}})()');
 await go(page,'r=tatca&loai[]=9&thuong_hieu[]='+encodeURIComponent(q.th)); const t=await results(page); const sum=await summary(page); await L.shot(page,'g1_UC04-04');
 rec('TC-UC04-04',/Không tìm thấy sản phẩm phù hợp|không có sản phẩm|0 sản phẩm/i.test(t+sum)?'Đạt':'Không đạt',`Danh mục "${q.cat}" (${q.inCat} sản phẩm) + thương hiệu "${q.th}" (${q.tot} sản phẩm ở danh mục khác, 0 ở danh mục này): tóm tắt "${sum}"; vùng kết quả "${t.slice(0,250)}"`,'evidence/g1_UC04-04.png');
});
await run('TC-UC04-05',async({page})=>{
 rec('TC-UC04-05','Không chạy được','Cần ngắt CSDL làm trang danh mục ném ngoại lệ (mới hiện "Hiện chưa thể tải danh mục sản phẩm. Vui lòng thử lại sau."). Mongo test dùng chung nhiều nhóm, không được tắt hay ngắt mạng; đổi tên collection chỉ cho kết quả rỗng chứ không ném lỗi nên không mô phỏng được. Mã thông báo tồn tại ở HomeController.php dòng 1915 (khối catch Throwable).');
});
})();
