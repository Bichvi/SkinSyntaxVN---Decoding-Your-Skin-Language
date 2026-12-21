const {L,wait,open}=require('./h_g1.cjs');
const G='g1'; const rec=(c,s,a,e)=>L.record(G,c,s,a,e);
const only=process.argv[2]?process.argv[2].split(','):null;
const run=async(code,fn)=>{ if(only&&!only.includes(code))return; const o=await open(); try{await fn(o);}catch(e){rec(code,'Không chạy được','Lỗi script: '+String(e.message).split('\n')[0]);try{await L.shot(o.page,'g1_'+code+'_err');}catch(_){}}finally{await o.browser.close();}};
const J=JSON.stringify;
const text=(page)=>page.evaluate(()=>document.body.innerText.replace(/\s+/g,' '));
const getFs=()=>L.mongo('db.flash_sale_campaigns.find({},{_id:1,is_active:1,start_at:1,end_at:1,ten_campaign:1,ma_campaign:1}).toArray()');
const setFs=(set)=>L.mongo(`db.flash_sale_campaigns.updateMany({},{$set:${set}}).modifiedCount`);
const restore=(orig)=>{for(const d of orig){L.mongo(`db.flash_sale_campaigns.updateOne({ma_campaign:${d.ma_campaign}},{$set:{is_active:${d.is_active},start_at:new Date(${J(d.start_at.$date||d.start_at)}),end_at:new Date(${J(d.end_at.$date||d.end_at)})}})`);} L.flush();};
(async()=>{
L.flush();
await run('TC-UC05-01',async({page})=>{
 await page.goto(L.BASE+'/index.php?r=flash_sale',{waitUntil:'load'}); await wait(1500);
 const t0=await text(page);
 const lk=page.locator('a[href*="sort=price_asc"]').first(); const clicked=(await lk.textContent()).trim(); await Promise.all([page.waitForNavigation({waitUntil:'load'}),lk.click()]); await wait(1500);
 const url=page.url(); const prods=await page.evaluate(()=>[...document.querySelectorAll('a[href*="r=chitiet"]')].map(a=>a.getAttribute('href')));
 const prices=await page.evaluate(()=>[...document.querySelectorAll('main .price, .product-meta .price, [class*=flash] .price')].map(e=>parseInt(e.textContent.replace(/\D/g,''))||0).filter(Boolean));
 const sorted=prices.every((v,i)=>i===0||prices[i-1]<=v);
 await L.shot(page,'g1_UC05-01');
 const t1=await text(page);
 const href=prods[0]; await page.goto(L.BASE+'/'+href.replace(/^\//,''),{waitUntil:'load'}); await wait(1500);
 const td=await text(page); const priceDetail=(td.match(/\d{1,3}(?:\.\d{3})+ ?đ/g)||[]).slice(0,4);
 await L.shot(page,'g1_UC05-01_detail');
 const ok=/Siêu sao/.test(t0)&&/KẾT THÚC SAU/.test(t0)&&sorted&&prices.length>0;
 rec('TC-UC05-01',ok?'Đạt':'Không đạt',`Trang flash_sale: có tên chương trình "Siêu sao"=${/Siêu sao/.test(t0)}, "KẾT THÚC SAU"=${/KẾT THÚC SAU/.test(t0)}; bấm nút sắp xếp "${clicked}" -> ${url}; giá các thẻ ${prices.slice(0,10).join(',')} tăng dần=${sorted}; mở chi tiết ${href}: giá hiển thị ${J(priceDetail)}`,'evidence/g1_UC05-01.png');
});
const toggleTest=async(code,set,desc)=>run(code,async({page})=>{
 const orig=getFs(); let t,url;
 try{ setFs(set); L.flush(); await page.goto(L.BASE+'/index.php?r=flash_sale',{waitUntil:'load'}); await wait(1200); t=await text(page); await L.shot(page,'g1_'+code.replace('TC-','')); }
 finally{ restore(orig); }
 const now=await getFs();
 const ok=/Hiện chưa có chương trình Flash Sale đang diễn ra/.test(t)&&!/KẾT THÚC SAU/.test(t);
 rec(code,ok?'Đạt':'Không đạt',`${desc}; trang hiện "Hiện chưa có chương trình Flash Sale đang diễn ra"=${/Hiện chưa có chương trình Flash Sale đang diễn ra/.test(t)}, còn đồng hồ KẾT THÚC SAU=${/KẾT THÚC SAU/.test(t)}, có khối "CHƯƠNG TRÌNH TIẾP THEO SẮP DIỄN RA"=${/TIẾP THEO SẮP DIỄN RA/.test(t)}; đã khôi phục chương trình: ${J(now.map(d=>[d.ten_campaign,d.is_active]))}`,'evidence/g1_'+code.replace('TC-','')+'.png');
});
await toggleTest('TC-UC05-02',"{is_active:false}",'Tắt tạm cờ is_active của chương trình duy nhất');
await toggleTest('TC-UC05-03',"{end_at:new Date(Date.now()-86400000),start_at:new Date(Date.now()-3*86400000)}",'Đặt tạm thời gian kết thúc là hôm qua');
await run('TC-UC05-04',async()=>{
 rec('TC-UC05-04','Không chạy được','Cần làm CSDL ném lỗi khi đọc chương trình Flash Sale. Mongo dùng chung nhiều nhóm, không được tắt hay ngắt kết nối, và không có cách làm lệnh đọc thất bại chỉ riêng collection flash_sale_campaigns. Không mô phỏng được an toàn.');
});
})();
