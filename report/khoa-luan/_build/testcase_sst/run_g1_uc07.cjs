const {L,wait,open}=require('./h_g1.cjs');
const fs=require('fs'); const crypto=require('crypto');
const G='g1'; const rec=(c,s,a,e)=>L.record(G,c,s,a,e);
const only=process.argv[2]?process.argv[2].split(','):null;
const run=async(code,fn)=>{ if(only&&!only.includes(code))return; const o=await open(); try{await fn(o);}catch(e){rec(code,'Không chạy được','Lỗi script: '+String(e.message).split('\n')[0]);try{await L.shot(o.page,'g1_'+code+'_err');}catch(_){}}finally{await o.browser.close();}};
const J=JSON.stringify;
const D='g1files/';
fs.mkdirSync(D,{recursive:true});
if(!fs.existsSync(D+'x.gif'))fs.writeFileSync(D+'x.gif',Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7','base64'));
if(!fs.existsSync(D+'big8.png'))fs.writeFileSync(D+'big8.png',Buffer.concat([Buffer.from('89504E470D0A1A0A','hex'),crypto.randomBytes(8*1024*1024)]));
const chat=async(page)=>{await page.goto(L.BASE+'/index.php?r=home',{waitUntil:'domcontentloaded',timeout:120000}).catch(()=>{});await wait(6000);await page.evaluate(()=>window.openSynaChat&&window.openSynaChat());await wait(1500);};
const widgetText0=(page)=>page.evaluate(()=>{const w=document.querySelector('[data-chat-csrf]');return (w?w.innerText:'').replace(/\s+/g,' ')});
const widgetText=(page)=>page.evaluate(()=>{const w=document.querySelector('[data-chat-csrf]');return (w?w.innerText:'').replace(/\s+/g,' ')});
const lastCard=(page)=>page.evaluate(()=>{const c=[...document.querySelectorAll('.ai-label-card')].pop();return c?c.innerText.replace(/\s+/g,' '):null});
const api=(page,fields,file)=>page.evaluate(async([fields,file])=>{const fd=new FormData();fd.set('csrf',document.querySelector('[data-chat-csrf]').dataset.chatCsrf);for(const k in fields)fd.set(k,fields[k]);if(file){const b=await (await fetch(file.url)).blob();fd.set('image',new File([b],file.name,{type:file.type}))}const r=await fetch('/index.php?r=chat_label_scan',{method:'POST',body:fd,credentials:'same-origin'});let j=null;try{j=await r.json()}catch(e){}return [r.status,j]},[fields,file||null]);
const TXT='Aqua, Glycerin, Niacinamide, Butylene Glycol, Dimethicone, Parfum, Phenoxyethanol, Sodium Hyaluronate, Panthenol';
(async()=>{
L.flush();
await run('TC-UC07-01',async({page})=>{
 await chat(page); await page.setInputFiles('[data-ai-label-input]',D+'label.png'); await wait(22000);
 const c1=await lastCard(page);
 // chọn hồ sơ da: da dầu + nhạy cảm
 const picks=await page.evaluate(()=>[...document.querySelectorAll('.ai-label-card [data-ls-action=skin],.ai-label-card [data-ls-sensitive]')].map(b=>b.textContent.trim()));
 await page.evaluate(()=>{const c=[...document.querySelectorAll('.ai-label-card')].pop();c.querySelector('[data-ls-action=skin][data-ls-skin]')?.click()}); await wait(12000);
 const c2=await lastCard(page); await L.shot(page,'g1_UC07-01');
 const read=/Đã đọc (\d+) thành phần/.exec(c1||c2||'');
 rec('TC-UC07-01',(read&&c2)?'Đạt':'Không đạt',`Ảnh PNG nhãn tự tạo (khách vãng lai, giỏ trống). Thẻ kết quả ban đầu: "${(c1||'').slice(0,420)}". Nút chọn da/nhạy cảm: ${J(picks)}. Sau chọn loại da (nút đầu): "${(c2||'').slice(0,420)}"`,'evidence/g1_UC07-01.png');
});
await run('TC-UC07-02',async({page})=>{
 await chat(page); const r=await api(page,{ingredients_text:TXT});
 const j=r[1]||{}; const sum=j.result&&(j.result.summary_vi||'');
 rec('TC-UC07-02',(r[0]===200&&j.ok===true)?'Đạt':'Không đạt',`Gửi danh sách chữ ${TXT.length} ký tự (không ảnh) tới chat_label_scan: HTTP ${r[0]}, ok=${j.ok}, status=${j.result&&j.result.status}, tóm tắt "${String(sum).slice(0,200)}", mã lỗi=${j.code||''}`,'');
});
await run('TC-UC07-03',async({page})=>{
 await chat(page); await page.setInputFiles('[data-ai-label-input]',D+'x.gif'); await wait(1500); const t=await widgetText(page);
 const r=await api(page,{},{url:'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7',name:'x.gif',type:'image/gif'});
 await L.shot(page,'g1_UC07-03');
 const ok=/Chỉ nhận ảnh JPG, PNG hoặc WebP./i.test(t)&&r[1]&&/Chỉ nhận ảnh JPG, PNG hoặc WebP./i.test(r[1].message_vi||'');
 rec('TC-UC07-03',ok?'Đạt':'Không đạt',`Chọn tệp GIF trong khung chat: ${/Chỉ nhận ảnh JPG, PNG hoặc WebP./i.test(t)?'khung chat hiện "Chỉ nhận ảnh JPG, PNG hoặc WebP."':'không thấy thông báo, cuối khung: "'+t.slice(-200)+'"'}; gửi thẳng GIF lên máy chủ: HTTP ${r[0]} code=${r[1]&&r[1].code} message_vi="${r[1]&&r[1].message_vi}"`,'evidence/g1_UC07-03.png');
});
await run('TC-UC07-04',async({page})=>{
 await page.addInitScript(()=>{HTMLCanvasElement.prototype.toBlob=function(cb,t){cb(new Blob([new Uint8Array(5*1024*1024)],{type:t||'image/jpeg'}))}}); await chat(page); await page.setInputFiles('[data-ai-label-input]',D+'big8.png'); await wait(25000); const t=await widgetText(page);
 const r=await page.evaluate(async()=>{const fd=new FormData();fd.set('csrf',document.querySelector('[data-chat-csrf]').dataset.chatCsrf);const a=new Uint8Array(8*1024*1024);a.set([0x89,0x50,0x4e,0x47,0x0d,0x0a,0x1a,0x0a]);fd.set('image',new File([a],'big.png',{type:'image/png'}));const x=await fetch('/index.php?r=chat_label_scan',{method:'POST',body:fd,credentials:'same-origin'});let j=null;try{j=await x.json()}catch(e){j=await x.text().catch(()=>null)}return [x.status,j]});
 await L.shot(page,'g1_UC07-04');
 const exact='Ảnh quá lớn (tối đa 4 MB). Bạn chụp lại hoặc chọn ảnh nhỏ hơn nhé.';
 const uiMsg=(t.match(/Ảnh quá lớn[^.]*\.[^.]*nhé\./)||[''])[0];
 const srv=r[1]&&r[1].message_vi;
 rec('TC-UC07-04',(srv===exact&&uiMsg===exact)?'Đạt':'Không đạt',`${srv===exact&&uiMsg!==exact?'[DOC] ':''}Tệp 8 MB trong khung chat hiện: "${uiMsg||t.slice(-160)}". Gửi thẳng 8 MB lên máy chủ: HTTP ${r[0]} ${J(r[1]).slice(0,200)}`,'evidence/g1_UC07-04.png');
});
await run('TC-UC07-05',async({page})=>{
 await chat(page); const a=await api(page,{ingredients_text:'Aqua, Glyc'}); const b=await api(page,{}); const c=await api(page,{ingredients_text:'a'.repeat(6100)});
 const ok=a[1]&&a[1].message_vi==='Danh sách thành phần cần từ 20 đến 6000 ký tự.'&&b[1]&&b[1].message_vi==='Mình cần một ảnh bảng thành phần hoặc danh sách thành phần dạng chữ.';
 rec('TC-UC07-05',ok?'Đạt':'Không đạt',`10 ký tự: HTTP ${a[0]} "${a[1]&&a[1].message_vi}"; không gửi gì: HTTP ${b[0]} "${b[1]&&b[1].message_vi}"; 6100 ký tự: HTTP ${c[0]} "${c[1]&&c[1].message_vi}"`,'');
});
await run('TC-UC07-06',async({page})=>{
 await chat(page); const out=[]; for(let i=1;i<=8;i++){const r=await api(page,{ingredients_text:TXT+' '+i}); out.push([i,r[0],r[1]&&(r[1].message_vi||r[1].code||r[1].ok)]); if(r[0]===429)break;}
 L.flush();
 const last=out[out.length-1];
 rec('TC-UC07-06',(last[1]===429&&last[2]==='Bạn gửi hơi nhanh. Vui lòng đợi vài phút rồi thử lại nhé.')?'Đạt':'Không đạt',`Gửi liên tiếp cùng một phiên: ${J(out.map(o=>[o[0],o[1]]))}; lần bị chặn trả "${last[2]}"`,'');
});
await run('TC-UC07-07',async({page})=>{
 await chat(page); await page.setInputFiles('[data-ai-label-input]',D+'label.png'); await wait(22000);
 const before=await lastCard(page);
 await page.evaluate(()=>{const c=[...document.querySelectorAll('.ai-label-card')].pop();c.querySelector('[data-ls-action=edit-toggle]')?.click()}); await wait(500);
 const val=await page.evaluate(()=>{const t=[...document.querySelectorAll('.ai-label-card [data-ls-text]')].pop();return t?t.value:null});
 await page.evaluate(()=>{const t=[...document.querySelectorAll('.ai-label-card [data-ls-text]')].pop();t.value=t.value.replace(/Niacinamide/i,'Retinol')+', Salicylic Acid';t.dispatchEvent(new Event('input',{bubbles:true}))});
 await page.evaluate(()=>{const c=[...document.querySelectorAll('.ai-label-card')].pop();c.querySelector('[data-ls-action=reanalyze]')?.click()}); await wait(14000);
 const after=await lastCard(page); const n=await page.evaluate(()=>document.querySelectorAll('.ai-label-card').length);
 // ngắn dưới 20 ký tự
 await page.evaluate(()=>{const t=[...document.querySelectorAll('.ai-label-card [data-ls-text]')].pop();if(t){t.value='Aqua, Glyc';}const c=[...document.querySelectorAll('.ai-label-card')].pop();c.querySelector('[data-ls-action=edit-toggle]')?.click();}); await wait(300);
 await page.evaluate(()=>{const t=[...document.querySelectorAll('.ai-label-card [data-ls-text]')].pop();if(t){t.value='Aqua, Glyc';t.dispatchEvent(new Event('input',{bubbles:true}))};const c=[...document.querySelectorAll('.ai-label-card')].pop();c.querySelector('[data-ls-action=reanalyze]')?.click()}); await wait(2500);
 const short=await widgetText(page); await L.shot(page,'g1_UC07-07');
 rec('TC-UC07-07',(before&&after&&before!==after)?'Đạt':'Không đạt',`Văn bản trong ô sửa ban đầu: "${String(val).slice(0,100)}". Sau đổi Niacinamide thành Retinol và thêm Salicylic Acid rồi Phân tích lại: thẻ trước "${(before||'').slice(0,150)}" -> thẻ sau "${(after||'').slice(0,200)}" (số thẻ=${n}). Thử rút còn 10 ký tự: cuối khung chat "${short.slice(-160)}"`,'evidence/g1_UC07-07.png');
});
await run('TC-UC07-08',async({page})=>{
 await chat(page); await page.route('**r=chat_label_scan*',r=>r.abort());
 await page.setInputFiles('[data-ai-label-input]',D+'label.png'); await wait(6000); const t=await widgetText(page); const ta=await page.evaluate(()=>!!document.querySelector('.ai-label-card [data-ls-text]'));
 await L.shot(page,'g1_UC07-08');
 rec('TC-UC07-08',(/Syna tạm thời chưa đọc được ảnh\. Bạn có thể dán danh sách thành phần vào đây\./.test(t)&&ta)?'Đạt':'Không đạt',`Chặn lời gọi chat_label_scan bằng page.route (giả lập dịch vụ đọc ảnh ngừng): khung chat hiện thông báo=${/Syna tạm thời chưa đọc được ảnh\. Bạn có thể dán danh sách thành phần vào đây\./.test(t)}, có ô dán danh sách=${ta}; cuối khung: "${t.slice(-160)}"`,'evidence/g1_UC07-08.png');
});
})();
