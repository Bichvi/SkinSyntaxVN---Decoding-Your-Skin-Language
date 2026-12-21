// UC04-03, 04-05, 05-04, 06-05, 15.2-05 tren ngan xep rieng g4x (cong 8194, CSDL skinsyntax_g4x, Redis db5)
const X=require('./g4x.cjs');const L=require('./lib.cjs');
const rec=(g,c,ok,txt)=>L.record(g,c,ok?'Đạt':'Không đạt',txt);
(async()=>{
 const s=await X.open(null);const p=s.p;
 // 04-03
 X.restore('san_pham');X.mg(`db.san_pham.updateMany({}, {$set:{trang_thai:'inactive',status:'inactive'}})`);X.flushx();
 let r=await s.go('danhmuc');await p.waitForTimeout(800);let t=await X.txt(p);
 const m3=t.includes('Chưa có danh mục nào đang có sản phẩm.'),link=await p.locator('a:has-text("Xem toàn bộ sản phẩm")').count();
 rec('g1','TC-UC04-03',r.status()===200&&m3&&link>0,`CSDL riêng g4x, toàn bộ san_pham trang_thai=inactive; trang danh mục HTTP ${r.status()}: hiển thị "Chưa có danh mục nào đang có sản phẩm."=${m3}; liên kết gợi ý "Xem toàn bộ sản phẩm"=${link>0}`);
 X.restore('san_pham');
 // 04-05 va 06-05: san_pham la view loi
 X.run(`db.san_pham.aggregate([{$out:'san_pham_src'}]).toArray()`);X.mg(`db.san_pham.drop()`);X.mg(`db.createView('san_pham','san_pham_src',[{$addFields:{boom:{$divide:[1,{$subtract:[1,1]}]}}}])`);X.flushx();
 try{
  r=await s.go('danhmuc');await p.waitForTimeout(800);t=await X.txt(p);
  const al=await p.locator('.alert').allInnerTexts();
  rec('g1','TC-UC04-05',r.status()===200&&al.some(a=>a.trim()==='Hiện chưa thể tải danh mục sản phẩm. Vui lòng thử lại sau.')&&!/Fatal error/.test(t),`CSDL riêng g4x, san_pham là view lỗi chia cho 0 (đã gỡ): trang danh mục HTTP ${r.status()}, cảnh báo=${JSON.stringify(al.map(a=>a.trim()))}, không Fatal error=${!/Fatal error/.test(t)}`);
  r=await s.go('chitiet','&id=6343');await p.waitForTimeout(800);t=await X.txt(p);
  const ok6=/Hiện chưa thể tải chi tiết sản phẩm\. Vui lòng thử lại sau\./.test(t);
  rec('g1','TC-UC06-05',r.status()===200&&ok6&&!/Fatal error/.test(t),`CSDL riêng g4x, san_pham là view lỗi (đã gỡ): chitiet&id=6343 HTTP ${r.status()}, hiển thị "Hiện chưa thể tải chi tiết sản phẩm. Vui lòng thử lại sau."=${ok6}, không Fatal error=${!/Fatal error/.test(t)}`);
 }finally{X.mg(`db.san_pham.drop()`);X.run(`db.san_pham_src.aggregate([{$out:'san_pham'}]).toArray()`);X.mg(`db.san_pham_src.drop()`);X.flushx();}
 // 05-04
 const col='flash_sale_campaigns';
 X.run(`db.${col}.aggregate([{$out:'${col}_src'}]).toArray()`);X.mg(`db.${col}.drop()`);X.mg(`db.createView('${col}','${col}_src',[{$addFields:{boom:{$divide:[1,{$subtract:[1,1]}]}}}])`);X.flushx();
 try{ r=await s.go('flash_sale');await p.waitForTimeout(800);t=await X.txt(p);
  const ok=t.includes('Hiện chưa có chương trình Flash Sale đang diễn ra');
  rec('g1','TC-UC05-04',r.status()===200&&ok&&!/Fatal error/.test(t),`CSDL riêng g4x, flash_sale_campaigns là view lỗi (đã gỡ): trang Flash Sale HTTP ${r.status()}, hiển thị "Hiện chưa có chương trình Flash Sale đang diễn ra"=${ok} (như chưa có chương trình), không Fatal error=${!/Fatal error/.test(t)}`);
 }finally{X.mg(`db.${col}.drop()`);X.run(`db.${col}_src.aggregate([{$out:'${col}'}]).toArray()`);X.mg(`db.${col}_src.drop()`);X.flushx();}
 await s.browser.close();
})();
