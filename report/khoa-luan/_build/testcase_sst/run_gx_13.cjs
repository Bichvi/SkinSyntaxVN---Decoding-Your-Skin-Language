const X=require('./g4x.cjs');const L=require('./lib.cjs');
(async()=>{
 const A='kh.g2a@example.com';
 X.restore('san_pham');
 const keys=X.mg(`(function(){const k={};db.san_pham.find().limit(3000).forEach(d=>Object.keys(d).forEach(x=>{if(/thanh_phan|ingredient|hoat_chat|active/i.test(x))k[x]=1}));return Object.keys(k)})()`);
 const un={};keys.forEach(k=>un[k]=1);
 X.mg(`(function(){db.san_pham.updateMany({}, {$unset:${JSON.stringify(un)}});return 1})()`);X.flushx();
 const s=await X.open(A);const p=s.p;
 await p.goto(X.B+'/index.php?r=goiy',{waitUntil:'domcontentloaded',timeout:90000});await p.waitForTimeout(3500);
 await p.evaluate(()=>document.querySelectorAll('dialog.survey-dialog,.modal.show,.modal-backdrop,[id*=survey i]').forEach(e=>e.remove()));
 const info=await p.evaluate(()=>{const cards=[...document.querySelectorAll('[data-step-card]')].filter(c=>c.offsetParent!==null);return {n:cards.length,empties:cards.map(c=>{const e=c.querySelector('[data-product-ingredients-empty]');const i=c.querySelector('[data-product-ingredients]');return {empty:e&&e.offsetParent!==null?e.innerText.trim():null,chips:i&&i.offsetParent!==null?i.querySelectorAll('.ingredient-chip').length:0}})}});
 await p.screenshot({path:'evidence/g2_uc13_06.png'});
 const ok=info.n>0&&info.empties.every(e=>e.empty==='Chưa có dữ liệu hoạt chất.'&&e.chips===0);
 L.record('g2','TC-UC13-06',ok?'Đạt':'Không đạt',`CSDL riêng g4x, san_pham gỡ mọi trường thành phần/hoạt chất (${keys.join(', ')}); kh.g2a mở trang gợi ý: ${info.n} thẻ bước hiển thị, thẻ có dòng "Chưa có dữ liệu hoạt chất."=${info.empties.filter(e=>e.empty).length}, số chip hoạt chất=${info.empties.map(e=>e.chips).join(',')}`,'evidence/g2_uc13_06.png');
 X.restore('san_pham');await s.browser.close();
})();
