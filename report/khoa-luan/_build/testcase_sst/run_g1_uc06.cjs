const {L,wait,open}=require('./h_g1.cjs');
const G='g1'; const rec=(c,s,a,e)=>L.record(G,c,s,a,e);
const only=process.argv[2]?process.argv[2].split(','):null;
const run=async(code,fn)=>{ if(only&&!only.includes(code))return; const o=await open(); try{await fn(o);}catch(e){rec(code,'Không chạy được','Lỗi script: '+String(e.message).split('\n')[0]);try{await L.shot(o.page,'g1_'+code+'_err');}catch(_){}}finally{await o.browser.close();}};
const J=JSON.stringify;
const pg=async(page,id,tab)=>{await page.goto(L.BASE+'/index.php?r=chitiet&id='+id,{waitUntil:'load',timeout:90000}).catch(()=>{});await wait(2500); await page.evaluate(()=>document.querySelector('[data-similar-products]')?.scrollIntoView()).catch(()=>{}); await wait(6000);};
(async()=>{
await run('TC-UC06-01',async({page})=>{
 await pg(page,6376);
 const h=await page.evaluate(()=>({name:document.querySelector('.product-title, h1, .detail-title')?.textContent.trim().slice(0,80),video:!!document.getElementById('synaVideoPlayer'),sim:(()=>{const r=document.querySelector('[data-similar-products]');return r?[r.getAttribute('aria-busy'),r.querySelectorAll('.ssim-card').length]:null})(),cart:!!document.querySelector('form [name=action][value=add_to_cart], button[class*=cart], [data-add-to-cart]')}));
 await page.click('#tab-thanh-phan'); await wait(600); const tp=await page.evaluate(()=>[document.getElementById('pane-thanh-phan').offsetHeight>0,document.getElementById('pane-thanh-phan').innerText.replace(/\s+/g,' ').slice(0,100)]);
 await L.shot(page,'g1_UC06-01');
 rec('TC-UC06-01',(h.video&&h.sim&&h.sim[1]>0&&tp[0])?'Đạt':'Không đạt',`Sản phẩm 6376 (có video): tên "${h.name}", khung video=${h.video}, khối sản phẩm tương tự (aria-busy, số thẻ)=${J(h.sim)}, có nút giỏ hàng=${h.cart}; bấm tab Thành phần hiện=${tp[0]} nội dung "${tp[1]}"`,'evidence/g1_UC06-01.png');
});
await run('TC-UC06-02',async({page})=>{
 await pg(page,'99999999'); const t=await page.evaluate(()=>document.body.innerText.replace(/\s+/g,' ')); const hasTab=await page.evaluate(()=>!!document.getElementById('tab-mo-ta'));
 await L.shot(page,'g1_UC06-02');
 const nf=/404|không tìm thấy|Không tìm thấy/i.test(t.slice(0,2500));
 rec('TC-UC06-02',(nf&&!hasTab)?'Đạt':'Không đạt',`id=99999999: có tab chi tiết=${hasTab}; văn bản trang (sau menu): "${t.slice(t.indexOf('Xem chính sách')>0?t.indexOf('Xem chính sách'):0).slice(0,200)}"`,'evidence/g1_UC06-02.png');
});
// sản phẩm thử rỗng
L.mongo(`(function(){db.san_pham.deleteMany({ma_san_pham:990601});const d=db.san_pham.findOne({ma_san_pham:112});delete d._id;d.ma_san_pham=990601;d.ten_san_pham='G1 San pham trong noi dung';d.mo_ta='';d.hdsd='';d.thanh_phan='';d.thanh_phan_full='';d.thanh_phan_sach=[];d.trang_thai='active';d.luot_xem=0;d.ma_danh_muc=999999;d.ma_thuong_hieu=999999;d.danh_muc_day_du='G1 rieng';d.loai_da='';d.ma_loai_da=999999;d.loai_da_keys=[];d.cong_dung_keys=[];d.van_de_da_keys=[];db.san_pham.insertOne(d);return 1})()`);
try{
await run('TC-UC06-03',async({page})=>{
 await pg(page,990601); const r=await page.evaluate(()=>{const o={};for(const t of ['mo-ta','thanh-phan','hdsd']){const p=document.getElementById('pane-'+t);o[t]=p?p.textContent.replace(/\s+/g,' ').trim().slice(0,120):null}return o});
 await L.shot(page,'g1_UC06-03');
 const ok=/Chưa có mô tả chi tiết cho sản phẩm này\./.test(r['mo-ta'])&&/Chưa có thông tin thành phần cho sản phẩm này\./.test(r['thanh-phan'])&&/Chưa có hướng dẫn sử dụng chi tiết cho sản phẩm này\./.test(r['hdsd']);
 rec('TC-UC06-03',ok?'Đạt':'Không đạt',`Sản phẩm thử 990601 (mô tả, thành phần, HDSD rỗng): ${J(r)}`,'evidence/g1_UC06-03.png');
});
await run('TC-UC06-04',async({page})=>{
 await pg(page,990601); const r=await page.evaluate(()=>({video:!!document.getElementById('synaVideoPlayer'),sim:(()=>{const x=document.querySelector('[data-similar-products]');return x?[x.offsetHeight,x.querySelectorAll('.ssim-card').length,x.getAttribute('aria-busy')]:null})(),price:/\d\.\d{3} ?đ/.test(document.body.innerText),tabs:document.querySelectorAll('[role=tab]').length}));
 await L.shot(page,'g1_UC06-04');
 rec('TC-UC06-04',(!r.video&&(!r.sim||r.sim[0]===0||r.sim[1]===0)&&r.price)?'Đạt':'Không đạt',`Sản phẩm thử không video: khung video=${r.video}; khối tương tự (cao, số thẻ, busy)=${J(r.sim)}; vẫn hiện giá=${r.price}, số tab=${r.tabs}`,'evidence/g1_UC06-04.png');
});
} finally { L.mongo('db.san_pham.deleteMany({ma_san_pham:990601})'); }
await run('TC-UC06-05',async()=>{
 rec('TC-UC06-05','Không chạy được','Cần CSDL ném ngoại lệ khi đọc sản phẩm. Mongo dùng chung nhiều nhóm, không được tắt hay chặn; không có cách làm riêng find() thất bại. Mã thông báo thật tại SanPhamController.php dòng 755: "Hiện chưa thể tải chi tiết sản phẩm. Vui lòng kiểm tra MongoDB hoặc thử lại sau." (khác testcase ở phần cuối câu).');
});
await run('TC-UC06-06',async({page})=>{
 await page.route(/r2\.dev|stream_product_video|product_video/i,r=>r.abort());
 await pg(page,6376);
 await page.evaluate(()=>{document.getElementById('synaVideoOverlay')?.click();document.getElementById('synaVideoPlayer')?.load();}).catch(()=>{}); await wait(3500);
 const r=await page.evaluate(()=>{const e=document.getElementById('synaVideoError');return [e?getComputedStyle(e).display:null,e?e.classList.value:null,document.getElementById('synaVideoErrorMsg')?.textContent.trim()]});
 await L.shot(page,'g1_UC06-06');
 rec('TC-UC06-06',(/Không thể phát video tại thời điểm này\./.test(r[2])&&r[0]!=='none')?'Đạt':'Không đạt',`Chặn tải tệp video (page.route): khung lỗi display=${r[0]} class="${r[1]}" nội dung="${r[2]}"`,'evidence/g1_UC06-06.png');
});
})();
