const X=require('./g4x.cjs');const L=require('./lib.cjs');
(async()=>{
 const A='kh.g2a@example.com';const s=await X.open(A);const p=s.p;
 X.mg(`db.product_favorites.deleteMany({account_key:"email:${A}"})`);
 // them yeu thich 920001 qua giao dien
 await s.go('chitiet','&id=920001');await p.waitForTimeout(1200);
 await p.evaluate(()=>{document.querySelectorAll('.modal.show,.modal-backdrop,[id*=survey i]').forEach(e=>e.remove());});
 await p.locator('[data-favorite-product-id="920001"]').first().click();await p.waitForTimeout(1200);
 const before=X.mg(`db.product_favorites.find({account_key:"email:${A}"}).toArray().map(x=>x.product_id)`);
 await s.go('favorite_list');await p.waitForTimeout(1000);
 const sel='.favorite-page-grid [data-favorite-product-id="920001"]';const cards=await p.locator(sel).count();
 X.run(`db.product_favorites.aggregate([{$out:'product_favorites_src'}]).toArray()`);X.mg(`db.product_favorites.drop()`);X.mg(`db.createView('product_favorites','product_favorites_src',[])`);
 let toast='',after,still;
 try{
  await p.locator(sel).first().click();await p.waitForTimeout(1200);
  toast=await p.evaluate(()=>{const e=document.querySelector('[data-favorite-toast]');return e?e.innerText.trim():''});
  still=await p.locator(sel).count();
 }finally{X.mg(`db.product_favorites.drop()`);X.run(`db.product_favorites_src.aggregate([{$out:'product_favorites'}]).toArray()`);X.mg(`db.product_favorites_src.drop()`);}
 after=X.mg(`db.product_favorites.find({account_key:"email:${A}"}).toArray().map(x=>x.product_id)`);
 await p.screenshot({path:'evidence/g2_uc15_2_05.png'});
 const ok=toast==='Chưa thể cập nhật yêu thích. Vui lòng thử lại.'&&JSON.stringify(after)==JSON.stringify(before)&&still>0;
 L.record('g2','TC-UC15.2-05',ok?'Đạt':'Không đạt',`CSDL riêng g4x, product_favorites là view (ghi/xóa lỗi, đã gỡ); yêu thích trước=${JSON.stringify(before)}, trang yêu thích có ${cards} thẻ; bấm trái tim: toast="${toast}"; thẻ còn trên trang=${still>0}; CSDL sau=${JSON.stringify(after)}`,'evidence/g2_uc15_2_05.png');
 await s.browser.close();
})();
