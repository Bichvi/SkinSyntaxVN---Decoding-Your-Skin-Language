// Requires the isolated reviewPilotFixture and the local staging front controller.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');
const base = 'http://127.0.0.1:18983/index.php';
const account = base+'?r=hoso&tab=review-pending';
const product = base+'?r=chitiet&id=990001&tab=danh-gia';
async function run(){
 const browser = await chromium.launch({channel:'chrome'});
 try {
  const ctx = await browser.newContext({serviceWorkers:'block'});
  await ctx.route('**/*',r=>new URL(r.request().url()).origin==='http://127.0.0.1:18983'?r.continue():r.abort());
  const p = await ctx.newPage();
  p.setDefaultTimeout(10000);
  async function login(name){
    await p.goto(product+'&auth=login');
    const form=p.locator('form[action$="r=xulydangnhap"]');
    await form.getByLabel('NHẬP EMAIL').fill(name+'@review-staging.test');
    await form.getByLabel('NHẬP PASSWORD').fill(process.env.SS_REVIEW_FIXTURE_PASSWORD);
    await Promise.all([p.waitForURL(u=>!u.searchParams.has('auth')), form.locator('button[type=submit]').click()]);
  }
  await login('buyer');
  await p.goto(base+'?r=hoso&tab=orders&don=hoan_thanh');
  const returnHelp = p.getByRole('link',{name:'Hỗ trợ đổi trả',exact:true}).first();
  assert.equal(new URL(await returnHelp.getAttribute('href'),p.url()).searchParams.get('r'),'doi_tra_hoan_tien');
  for (const width of [1440,390]) {
   await p.setViewportSize({width,height:900});
   for (const [sku, heading, count, score, visible] of [
    [990002,'Đánh giá (1)','1 đánh giá','4,0',1],
    [990003,'Đánh giá','298 lượt đánh giá tổng hợp','4,8',0],
    [990004,'Đánh giá','Chưa có đánh giá',null,0],
    [990005,'Đánh giá (2)','2 đánh giá','5,0',2],
   ]) {
    await p.goto(base+'?r=chitiet&id='+sku+'&tab=danh-gia');
    assert.equal(await p.locator('#tab-danh-gia').innerText(),heading);
    await p.locator('#pane-danh-gia').getByRole('heading',{name:heading,exact:true}).waitFor();
    assert.equal(await p.locator('.review-summary-card__count').innerText(),count);
    const displayedScore = p.locator('.review-summary-card__score-value');
    if (score === null) assert.equal(await displayedScore.count(),0);
    else assert.equal(await displayedScore.innerText(),score);
    assert.equal(await p.locator('#product-review-results .review-item').count(),visible);
    assert.equal(await p.locator('.review-breakdown__row').count(),visible ? 5 : 0);
   }
   await p.goto(product);
   await p.locator('#tab-mo-ta').click();
   const description = p.locator('#pane-mo-ta');
   for (const label of ['Công dụng và đặc điểm','Bảo quản','Lưu ý']) {
    await description.getByRole('heading',{name:label,exact:true}).waitFor();
   }
   assert.equal(await description.getByText(/fixture-css|Làm theo nhãn fixture/).count(),0);
   await p.locator('#tab-thanh-phan').click();
   await p.locator('#pane-thanh-phan').getByText('Thành phần fixture.',{exact:true}).waitFor();
   await p.locator('#tab-hdsd').click();
   const usage = p.locator('#pane-hdsd');
   assert.equal(await usage.getByText('Làm theo nhãn fixture.',{exact:true}).count(),1);
   assert(await usage.evaluate(e=>e.scrollWidth<=e.clientWidth+1));
  }
  const panel=p.locator('#tab-review-pending');
  const card=id=>panel.locator('[data-pending-review-item]').filter({hasText:'Đơn #'+id});
  const displayed = p.waitForResponse(res=>res.request().method()==='POST' &&
    (res.request().postData() || '').includes('display') && res.status()===204);
  await p.goto(account);
  await card(881).locator('form[data-invite-state]').scrollIntoViewIfNeeded();
  await displayed;
  for(const [device,width,height] of [['desktop',1440,900],['tablet',768,1024],['mobile',390,844]]){
    await p.setViewportSize({width,height});
    await panel.waitFor();
    assert(await panel.evaluate(e=>e.scrollWidth<=e.clientWidth+1));
    await panel.screenshot({path:path.resolve('output/playwright/review-pilot-'+device+'.png')});
  }
  assert.equal(await card(884).count(),0);
  assert.equal(await card(885).count(),0);
  await card(882).getByRole('button',{name:'Bỏ qua'}).click();
  await card(882).getByText('Đã bỏ qua',{exact:true}).waitFor();
  await panel.getByRole('button',{name:'Tắt lời mời đánh giá'}).click();
  await panel.getByRole('button',{name:'Bật lời mời đánh giá'}).waitFor();
  assert.equal(await panel.getByText('Được mời đánh giá').count(),0);
  await panel.getByRole('button',{name:'Bật lời mời đánh giá'}).click();
  for (const [index,order] of [881,882,886,887,888].entries()){
   await p.goto(account);
   await card(order).getByRole(order===882?'link':'button',{name:/Viết đánh giá/}).click();
   const form=p.locator('form.review-form-shell');
   await form.waitFor();
   assert.equal(await form.locator('[name=tieu_de]').count(),0);
   await form.getByRole('link',{name:'Để sau'}).waitFor();
   assert.equal(await form.locator('[name=ma_hoa_don]').inputValue(),String(order));
   const stale= index===0 ? await ctx.newPage():null;
   if(stale) await stale.goto(p.url());
   async function fill(page){
    await page.locator('label[for="reviewStar'+(index+1)+'"]').click();
    const body = 'Nhận xét staging '+order;
    await page.locator('#reviewBody').fill(body);
    assert.equal(await page.locator('#reviewBodyCount').innerText(),body.length+' / 2.000 ký tự');
    if(index===0) await page.getByLabel('Ẩn tên trên trang sản phẩm').check();
    if(index===0) await page.locator('#reviewImages').setInputFiles(['stage-a.png','stage-b.png'].map(name=>({name,mimeType:'image/png',buffer:Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=','base64')})));
   }
   await fill(p);
   if (index === 0) {
    const input = p.locator('#reviewImages');
    await input.setInputFiles({name:'invalid.png',mimeType:'image/png',buffer:Buffer.from('not an image')});
    await form.getByRole('button',{name:'Gửi đánh giá'}).click();
    await form.locator('#reviewSubmitError').getByText(/Chỉ nhận ảnh JPG/).waitFor();
    assert.equal(await p.locator('#reviewBody').inputValue(),'Nhận xét staging '+order);
    assert.equal(await input.evaluate(e=>e.files.length),1);
    await fill(p);
    const marker = await form.elementHandle();
    for (const [label, key, value] of [['1 sao', 'review_star', '1'], ['2 sao', 'review_star', '2'], ['Có hình ảnh', 'review_filter', 'images']]) {
     const loaded = p.waitForResponse(response => {
      const query = new URL(response.url()).searchParams;
      return response.ok() && query.get('review_fragment') === '1' && query.get(key) === value;
     });
     await p.locator('.review-filter-tabs').getByRole('link', { name: label, exact: true }).click();
     await loaded;
     await p.waitForURL(url => url.searchParams.get(key) === value);
     assert.equal(await marker.evaluate(node => node.isConnected), true);
     assert.equal(await form.locator('[name=ma_hoa_don]').inputValue(), String(order));
     assert.equal(await p.locator('#reviewBody').inputValue(), 'Nhận xét staging '+order);
     assert.equal(await p.locator('#reviewImages').evaluate(input => input.files.length), 2);
    }
   }
   if(stale) await fill(stale);
   await form.getByRole('button',{name:'Gửi đánh giá'}).click();
   await p.locator('.review-item__content').getByText('Nhận xét staging '+order,{exact:true}).waitFor();
   assert.match(p.url(),/[?&]review_result=[a-f0-9]{16}/);
   await p.locator('#pane-danh-gia').getByText('Đã gửi đánh giá sản phẩm.', { exact: true }).waitFor();
   if(stale){
    await stale.locator('form.review-form-shell button[type=submit]').click();
    await stale.locator('#reviewSubmitError').getByText('Bạn đã đánh giá dòng sản phẩm này.',{exact:true}).waitFor();
    const saved = p.locator('.review-item').filter({hasText:'Nhận xét staging '+order});
    assert.equal(await saved.count(),1);
    assert.equal(await saved.locator('.review-item__name').innerText(),'Khách hàng ẩn danh');
    await stale.close();
    await p.locator('.review-item__images img').first().scrollIntoViewIfNeeded();
    await p.waitForFunction(()=>document.querySelector('.review-item__images img')?.naturalWidth>0);
    for (const width of [390,1440]) {
     await p.setViewportSize({width,height:900});
     const photo = p.getByRole('link',{name:'Xem ảnh đánh giá 2'});
     await photo.click();
     const dialog = p.getByRole('dialog',{name:'Ảnh đánh giá'});
     await dialog.waitFor();
     await p.waitForFunction(()=>document.querySelector('#product-review-photo img')?.naturalWidth>0);
     assert(await dialog.evaluate(e=>e.getBoundingClientRect().width<=innerWidth));
     if (width === 390) await dialog.getByRole('button',{name:'Đóng ảnh'}).click();
     else await p.keyboard.press('Escape');
     await dialog.waitFor({state:'hidden'});
    }
   }
  }
  await p.goto(product);
  const results = p.locator('#product-review-results');
  assert.equal(await results.locator('.review-item').count(),8);
  const advance = p.waitForResponse(response => {
   const query = new URL(response.url()).searchParams;
   return response.ok() && query.get('review_fragment') === '1' && query.get('review_page') === '2';
  });
  await results.getByRole('link',{name:'Trang đánh giá sau'}).click();
  await advance;
  await results.getByRole('heading',{name:'Nhận xét fixture phân trang 1'}).waitFor();
  assert.equal(await results.locator('.review-item').count(),1);
  assert.equal(await results.getByText('Đã mua hàng',{exact:true}).count(),0);
  await p.locator('.review-filter-tabs').getByRole('link',{name:'Có hình ảnh',exact:true}).click();
  await results.getByText('Nhận xét staging 881',{exact:true}).waitFor();
  assert.equal(await results.locator('.review-item').count(),1);
  assert.equal(await results.locator('[data-review-photo]').count(),2);
  await p.locator('.review-filter-tabs').getByRole('link',{name:'2 sao',exact:true}).click();
  await results.getByText('Nhận xét staging 882',{exact:true}).waitFor();
  assert.equal(await results.locator('.review-item').count(),1);
  assert.equal(await p.locator('#tab-danh-gia').innerText(),'Đánh giá (9)');
  await p.goto(account);
  await panel.getByText('Đã đánh giá (5)').waitFor();
  await p.goto(base+'?r=dangxuat'); await login('empty');
  await p.goto(product+'&review_order=889&review_item=8819');
  assert.equal(await p.locator('form.review-form-shell').count(),0);
  await p.goto(base+'?r=dangxuat'); await login('admin');
  await p.goto(base+'?r=staff_reviews&invite_metrics=1');
  const metrics=p.locator('#review-invitations');
  const total=()=>metrics.locator('[data-invite-metric=sent] dd').innerText();
  const before=await total(); assert.equal(before,'6');
  await metrics.getByLabel('Trạng thái lời mời').selectOption('reviewed');
  await metrics.getByRole('button',{name:'Lọc lời mời'}).click();
  assert.equal(await total(),before);
  await metrics.screenshot({path:path.resolve('output/playwright/review-pilot-admin.png')});
  await p.goto(base+'?r=staff_reviews&review_sku=990001');
  await p.locator('#reviewList a[href*="review_ref"]').first().click();
  const reply = 'Phản hồi của shop trong môi trường kiểm thử.';
  await p.locator('#reviewReply').fill(reply);
  await p.locator('[data-reply-submit]').click();
  await p.getByText(reply,{exact:true}).waitFor();
  await p.goto(product);
  await results.getByText(reply,{exact:true}).waitFor();
  console.log('PASS Chrome',browser.version(),'PDP content and unique usage on desktop/mobile, login, dismiss, opt-out/in, exact order, five ratings, two-image upload and zoom, filters retain form and files, pagination, stale submit, ownership, Admin cohort and shop reply on PDP');
 }finally{await browser.close();}
}
run().catch(e=>{console.error(e.message);process.exitCode=1;});
