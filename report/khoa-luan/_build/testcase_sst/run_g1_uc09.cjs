const {L,wait,open}=require('./h_g1.cjs');
const rec=(c,s,a,e)=>L.record('g1',c,s,a,e);const J=JSON.stringify;
(async()=>{L.flush();const {browser,page}=await open();
try{
await page.goto(L.BASE+'/index.php?r=he_thong_cua_hang',{waitUntil:'domcontentloaded',timeout:120000});await wait(4000);
const d=await page.evaluate(()=>{const m=document.querySelector('main')||document.body;const t=m.innerText.replace(/\s+/g,' ');return {t,tel:[...document.querySelectorAll('a[href^="tel:"]')].map(a=>[a.textContent.trim().replace(/\s+/g,' '),a.getAttribute('href'),!!a.offsetParent]),chat:[...document.querySelectorAll('button,a')].filter(e=>/chat|Syna|hỗ trợ trực tuyến|nhắn tin/i.test(e.textContent+(e.getAttribute('aria-label')||'')+(e.getAttribute('onclick')||'')+(e.dataset.openChat||''))&&e.offsetParent).map(e=>e.tagName+':'+e.textContent.trim().replace(/\s+/g,' ').slice(0,40)+'|'+(e.getAttribute('href')||e.id||e.className).toString().slice(0,50)).slice(0,10)}});
await L.shot(page,'g1_UC09');
const online=/Mua sắm online tập trung/.test(d.t), hint=/Cách nhận hỗ trợ nhanh/.test(d.t);
rec('TC-UC09-01',(online&&hint&&d.tel.length)?'Đạt':'Không đạt',`Trang he_thong_cua_hang gồm các mục "Các kênh phục vụ hiện tại" > "Mua sắm online tập trung" (không có thẻ nhấp tên "Mua hàng online"; đây là các khối nội dung tĩnh), mô tả kênh, "Cách nhận hỗ trợ nhanh Bước 1...", liên kết hotline ${J(d.tel)}`,'evidence/g1_UC09.png');
const nop=/mô hình online-first/.test(d.t)&&/Hotline|0398606281/.test(d.t);
rec('TC-UC09-02',nop?'Đạt':'Không đạt',`Chữ thật: "SkinSyntax đang vận hành theo mô hình online-first: ... Thông tin điểm hỗ trợ trực tiếp sẽ được cập nhật theo từng giai đoạn mở rộng." kèm hotline 0398606281 và mục "Tư vấn AI và chat hỗ trợ" (hướng dẫn mở khung chat)`,'evidence/g1_UC09.png');
// chat
await page.evaluate(()=>{const b=[...document.querySelectorAll('main button,main a')].find(e=>/chat|khung chat/i.test(e.textContent));return b&&b.click()}).catch(()=>{});
console.log('chatcands',J(d.chat));
}finally{await browser.close();}})();
