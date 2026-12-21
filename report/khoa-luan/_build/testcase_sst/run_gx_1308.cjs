const X=require('./g4x.cjs');const L=require('./lib.cjs');
(async()=>{
 const A='kh.g2a@example.com';X.restore('san_pham');
 const s=await X.open(A);const p=s.p;
 X.run(`db.san_pham.aggregate([{$out:'san_pham_src'}]).toArray()`);X.mg(`db.san_pham.drop()`);X.mg(`db.createView('san_pham','san_pham_src',[{$addFields:{boom:{$divide:[1,{$subtract:[1,1]}]}}}])`);X.flushx();
 let t,st,al,txt;
 try{const r=await p.goto(X.B+'/index.php?r=goiy',{waitUntil:'domcontentloaded',timeout:90000});await p.waitForTimeout(3500);st=r.status();
  al=await p.locator('.recommendation-message--error').allInnerTexts();txt=(await X.txt(p)).slice(0,200);await p.screenshot({path:'evidence/g2_uc13_08.png'});
 }finally{X.mg(`db.san_pham.drop()`);X.run(`db.san_pham_src.aggregate([{$out:'san_pham'}]).toArray()`);X.mg(`db.san_pham_src.drop()`);X.flushx();}
 const ok=st===200&&al.some(a=>a.includes('Chưa thể tải routine cá nhân hóa.'));
 L.record('g2','TC-UC13-08',ok?'Đạt':'Không đạt',`${ok?'':'[CODE] '}CSDL riêng g4x, san_pham là view lỗi (nguồn gợi ý hỏng, đã gỡ); kh.g2a mở trang gợi ý: HTTP ${st}, khung lỗi=${JSON.stringify(al.map(a=>a.replace(/\s+/g,' ')))}; đầu trang="${txt.slice(0,120)}"`,'evidence/g2_uc13_08.png');
 await s.browser.close();})();
