const {L,wait,open}=require('./h_g1.cjs');
const G='g1'; const rec=(c,s,a,e)=>L.record(G,c,s,a,e);
const only=process.argv[2]?process.argv[2].split(','):null;
const run=async(code,fn)=>{ if(only&&!only.includes(code))return; const o=await open(); try{await fn(o);}catch(e){rec(code,'Không chạy được','Lỗi script: '+String(e.message).split('\n')[0]);try{await L.shot(o.page,'g1_'+code+'_err');}catch(_){}}finally{await o.browser.close();}};
const J=JSON.stringify;
const room=async(page,id)=>{await page.goto(L.BASE+'/index.php?r=live&id='+id,{waitUntil:'domcontentloaded',timeout:120000}).catch(()=>{});await wait(5000);};
const info=(page)=>page.evaluate(()=>{const m=document.getElementById('ssLivePage');const T=(s)=>[...document.querySelectorAll(s)].map(e=>e.innerText.replace(/\s+/g,' ').trim()).filter(Boolean).slice(0,3);return {st:m&&m.dataset.liveStatus,badge:T('.ss-badge'),wait:T('#liveWaitingMessage, .ss-player__empty, .ss-player'),pinned:T('[class*=pinned], #livePinnedProduct, .ss-product'),chat:!!document.querySelector('#liveChatInput, textarea, input[name=message], [id*=hatInput]'),chatText:T('.ss-chat, #liveChat').join(' ').slice(0,160),video:!!document.querySelector('video')}});
(async()=>{
await run('TC-UC08-01',async({page})=>{
 L.mongo(`(function(){db.phien_live.deleteMany({ma_phong:910801});db.phien_live.insertOne({ma_phong:910801,tieu_de:'G1 Live dang phat',streamer:'G1 Streamer',khung_gio_bat_dau:'2026-12-01T08:00',khung_gio_ket_thuc:'2026-12-01T23:00',ma_san_pham_ghim:'112',gia_uu_dai_live:99000,bat_ai_cohost:false,server_livekit_url:'',trang_thai:'live',luot_xem:0,created_at:'2026-12-01 08:00:00',updated_at:'2026-12-01 08:00:00'});return 1})()`);
 try{
  await page.goto(L.BASE+'/index.php?r=live',{waitUntil:'domcontentloaded',timeout:120000}); await wait(4000);
  const filt=await page.evaluate(()=>{const b=[...document.querySelectorAll('[data-session-filter]')].find(x=>/Đang phát/.test(x.textContent));b.click();return [...document.querySelectorAll('.ss-session')].filter(a=>!a.hidden&&a.offsetParent).map(a=>a.dataset.status+'|'+a.querySelector('strong')?.textContent.trim().slice(0,30))});
  await room(page,910801); const i=await info(page); const t=await page.evaluate(()=>document.body.innerText.replace(/\s+/g,' '));
  const price=/99\.000/.test(t), pin=/Megaduo/.test(t); await L.shot(page,'g1_UC08-01');
  rec('TC-UC08-01',(i.st==='live'&&pin&&price&&i.chat)?'Đạt':'Không đạt',`Lọc "Đang phát" hiện: ${J(filt)}. Phiên thử G1 (DB trang_thai=live, ghim sản phẩm 112, giá ưu đãi 99.000): trạng thái trang=${i.st}, nhãn=${J(i.badge)}, thông báo vùng phát=${J(i.wait)}, hiện sản phẩm ghim "Megaduo"=${pin}, hiện giá ưu đãi 99.000=${price}, có khung bình luận=${i.chat} (${i.chatText}), thẻ video=${i.video}. Không phát được hình do không có LiveKit/streamer.`,'evidence/g1_UC08-01.png');
 } finally { L.mongo('db.phien_live.deleteMany({ma_phong:910801})'); }
});
await run('TC-UC08-02',async({page})=>{
 await room(page,13); const i=await info(page); const t=await page.evaluate(()=>document.body.innerText.replace(/\s+/g,' ')); const sch=L.mongo('db.phien_live.findOne({ma_phong:13},{khung_gio_bat_dau:1,_id:0})'); await L.shot(page,'g1_UC08-02');
 const hasTime=t.includes('2026')||/\d{1,2}:\d{2}/.test(i.wait.join(' '));
 rec('TC-UC08-02',(i.st==='scheduled'&&/Đã lên lịch/.test(i.badge.join(' ')))?'Đạt':'Không đạt',`Phiên 13 (CSDL khung_gio_bat_dau=${J(sch)}): trạng thái=${i.st}, nhãn=${J(i.badge)}, vùng phát=${J(i.wait)}; trang có hiển thị giờ/lịch phát=${hasTime}; quay lại danh sách còn liên kết=${await page.evaluate(()=>!!document.querySelector('a[href*="r=live"]'))}`,'evidence/g1_UC08-02.png');
});
await run('TC-UC08-03',async({page})=>{
 await room(page,6); const i=await info(page); await L.shot(page,'g1_UC08-03');
 rec('TC-UC08-03','Không chạy được',`Môi trường test không có bản ghi phát được: phiên replay_ready (ví dụ 6) chỉ hiện nhãn ${J(i.badge)} và "${i.wait.join(' | ').slice(0,120)}"; muốn có bản ghi cần tệp video cục bộ hoặc R2 cùng khóa ký phát lại (LiveController.php dòng 85-98 recordingAvailability), không tạo an toàn bằng dữ liệu nhóm. Phần hiển thị trạng thái "Xem lại" đã thấy đúng.`,'evidence/g1_UC08-03.png');
});
await run('TC-UC08-04',async({page})=>{
 await room(page,9); const a=await info(page); const ta=await page.evaluate(()=>document.body.innerText.replace(/\s+/g,' ').match(/(Buổi live đã kết thúc[^.]*\.|Bản ghi[^.]*\.)/g));
 await room(page,6); const b=await info(page); const tb=await page.evaluate(()=>document.body.innerText.replace(/\s+/g,' ').match(/(Bản ghi[^.]*\.)/g)); await L.shot(page,'g1_UC08-04');
 const ok=/Đã kết thúc/.test(a.badge.join(' '))&&/Bản ghi không khả dụng/.test((tb||[]).join(' '));
 rec('TC-UC08-04',ok?'Đạt':'Không đạt',`Phiên ended 9 (không có bản ghi): nhãn ${J(a.badge)}, thông điệp ${J(ta)}. Phiên replay_ready 6 (đã kết thúc, tệp bản ghi không có): nhãn ${J(b.badge)}, thông điệp ${J(tb)}`,'evidence/g1_UC08-04.png');
});
await run('TC-UC08-05',async({page,ctx})=>{
 await room(page,16); const before=await page.evaluate(()=>document.body.innerText.replace(/\s+/g,' '));
 await ctx.setOffline(true); await wait(15000); const off=await page.evaluate(()=>document.body.innerText.replace(/\s+/g,' ')); await L.shot(page,'g1_UC08-05');
 await ctx.setOffline(false); await wait(8000);
 const diff=['gián đoạn','Mất kết nối','mất kết nối','Tải lại','tải lại','Thử lại','ngoại tuyến','offline'].filter(k=>off.includes(k)&&!before.includes(k));
 const btn=await page.evaluate(()=>[...document.querySelectorAll('button,a')].filter(b=>/tải lại|thử lại|kết nối lại/i.test(b.textContent)&&b.offsetParent).map(b=>b.textContent.trim()).slice(0,3));
 rec('TC-UC08-05',diff.length&&btn.length?'Đạt':'Không đạt',`Phòng 16, ngắt mạng trình duyệt 15 giây: chữ mới xuất hiện=${J(diff)}; nút tải lại/thử lại hiển thị=${J(btn)}; phòng đang ở trạng thái "${(await info(page)).st}" (không có kết nối LiveKit thật nên không có luồng bị đứt)`,'evidence/g1_UC08-05.png');
});
})();
