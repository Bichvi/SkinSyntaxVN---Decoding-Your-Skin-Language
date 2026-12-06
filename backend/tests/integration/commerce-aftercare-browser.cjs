// Isolated commerceAudit fixture only. Uses the existing seeded browser accounts.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const http = require('node:http');
const net = require('node:net');
const path = require('node:path');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');

const fixture = 'http://127.0.0.1:18089';
const base = 'http://localhost:8080';
const width = [390,820,1440].includes(Number(process.env.COMMERCE_WIDTH)) ? Number(process.env.COMMERCE_WIDTH) : 1440;
const url = query => base + '/index.php?' + query;
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR5kAAAAASUVORK5CYII=', 'base64');
const photo = {name:'fixture.png', mimeType:'image/png', buffer:png};
const invalid = {name:'invalid.png', mimeType:'image/png', buffer:Buffer.from('Fixture text')};
const capture = (page,name) => process.env.COMMERCE_SCREENSHOTS
  ? page.screenshot({path:path.join(process.env.COMMERCE_SCREENSHOTS,width+'-'+name+'.png')}) : Promise.resolve();
const center = locator => locator.evaluate(element=>element.scrollIntoView({block:'center',behavior:'instant'}));

function fixtureCommand(script) {
  return execFileSync('docker', ['exec','commerce-audit-mongo','mongosh','--quiet','skinsyntax_commerce_audit','--eval',`
    if(db.hello().setName!=='commerceAudit' || !db.nguoidung.findOne({id:81,is_test_account:true})) quit(2);
    ${script}
  `], {encoding:'utf8'});
}

// Test proxy never connects to the normal IPv4 listener on 8080.
function fixtureProxy() {
  const proxy=http.createServer((request,response) => {
    const target=new URL(request.url,base);
    if (target.origin!==base) {response.writeHead(403).end();return;}
    const upstream=http.request(fixture+target.pathname+target.search,{
      method:request.method,headers:{...request.headers,host:target.host}
    },result=>{
      response.writeHead(result.statusCode,{...result.headers,'x-commerce-fixture':'isolated'});
      result.pipe(response);
    });
    upstream.on('error',()=>response.writeHead(502).end());
    request.pipe(upstream);
  });
  proxy.on('connect',(request,socket,head)=>{
    if (request.url!=='localhost:8080') {socket.end('HTTP/1.1 403 Forbidden\r\n\r\n');return;}
    const tunnel=net.connect(proxy.address().port,'127.0.0.1',()=>{
      socket.write('HTTP/1.1 200 Connection Established\r\n\r\n');
      if (head.length) tunnel.write(head);
      tunnel.pipe(socket);
      socket.pipe(tunnel);
    });
    tunnel.on('error',()=>socket.destroy());
    socket.on('error',()=>tunnel.destroy());
    socket.on('error',()=>tunnel.destroy());
    socket.on('close',()=>tunnel.destroy());
  });
  return proxy;
}

async function main() {
  const id=Number(fixtureCommand(`
    const run=db.commerce_test_sequences.findOneAndUpdate({_id:'final-aftercare-browser'},
      {$inc:{value:1}},{upsert:true,returnDocument:'after'});
    print(1705000000+run.value*10);
  `).trim());
  assert.ok(Number.isSafeInteger(id) && id>1705000000,'Invalid isolated order sequence');
  fixtureCommand(`
    const common={ma_kh:81,trang_thai:'completed',trang_thai_normalized:'completed',ngay_dat:new Date(Date.now()-120000),
      hinh_thuc_thanh_toan:'cod',tong_tien:100000,tam_tinh:100000,phi_van_chuyen:0,payment_status:'paid',status_thanh_toan:'Đã thanh toán'};
    db.san_pham.insertOne({ma_san_pham:${id}+2,ten_san_pham:'Sản phẩm đổi thử nghiệm',trang_thai:'active',gia_ban:100000,so_luong_ton_kho:3});
    for(const offset of [0,1,2,3]){
      const shipping=offset===3?{trang_thai:'shipping',trang_thai_normalized:'shipping'}:{};
      db.hoa_don.insertOne({...common,...shipping,ma_hoa_don:${id}+offset,ngay_hoan_thanh:new Date(Date.now()-(offset===1?8:0)*86400000)});
      db.chi_tiet_hoa_don.insertOne({ma_hoa_don:${id}+offset,id:${id}+offset,ma_san_pham:offset===2?${id}+2:990001,so_luong:1,don_gia:100000});
    }
  `);
  const proxy=fixtureProxy();
  await new Promise((resolve,reject)=>proxy.listen(0,'127.0.0.1',resolve).once('error',reject));
  const server='http://127.0.0.1:'+proxy.address().port;
  const browser = await chromium.launch({channel:'chrome',headless:process.env.COMMERCE_HEADED!=='1'});
  try {
    const page = async () => {
      const context = await browser.newContext({viewport:{width,height:width===390?844:980},serviceWorkers:'block',
        proxy:{server,bypass:'<-loopback>,cdn.jsdelivr.net'},hasTouch:width===390});
      await context.route('**/*', route => {
        const request=route.request();
        const origin=new URL(request.url()).origin;
        return origin===base || (origin==='https://cdn.jsdelivr.net' && ['stylesheet','font','script'].includes(request.resourceType()))
          ? route.continue() : route.abort();
      });
      await context.addInitScript(() => sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1'));
      const tab = await context.newPage();
      tab.setDefaultTimeout(20000);
      return tab;
    };
    const go = (tab, query) => tab.goto(url(query), {waitUntil:'domcontentloaded'});
    const expectText = (tab, pattern) => tab.getByText(pattern).filter({visible:true}).first().waitFor();
    const clickPost = (tab, button) => Promise.all([tab.waitForNavigation({waitUntil:'commit'}),button.click()]);
    const login = async (tab, name, landing) => {
      const apiProbe=await tab.request.get(url('auth=login'),{maxRedirects:0});
      assert.equal(apiProbe.headers()['x-commerce-fixture'],'isolated','API must use the isolated proxy');
      const browserProbe=await go(tab,'auth=login');
      assert.equal(browserProbe.headers()['x-commerce-fixture'],'isolated','Chrome must use the isolated proxy');
      const form = tab.locator('form[action*="xulydangnhap"]').first();
      await form.locator('[name=email]').fill(name+'@audit.skinsyntax.test');
      await form.locator('[name=mat_khau]').fill('AuditOnly#82fixture');
      await clickPost(tab,form.locator('[type=submit]'));
      assert.match(tab.url(),landing);
    };
    const [buyer,staff,other,admin] = await Promise.all([page(),page(),page(),page()]);
    await login(buyer,'buyer',/r=home/);
    await login(staff,'nhanvien',/r=staff_dashboard/);
    await login(other,'other',/r=home/);
    await login(admin,'admin',/r=admin_dashboard/);
    const detail = 'r=order_aftercare&order_id='+id;
    const tracking='r=hoso&tab=aftercare';
    const layout = async tab => {
      assert.equal(await tab.evaluate(() => document.documentElement.scrollWidth > innerWidth + 2),false,'Page must fit the viewport');
    };
    const filtered = async (tab, code, state='all') => {
      await go(tab,tracking);
      await tab.locator('#aftercare-query').fill(String(code));
      await tab.locator('#aftercare-state').selectOption(state);
      await clickPost(tab,tab.getByRole('search',{name:'Tìm yêu cầu hậu mãi'}).getByRole('button',{name:'Tìm'}));
      await layout(tab);
    };
    await filtered(buyer,id);
    await expectText(buyer,/Không có yêu cầu khớp/);
    assert.equal(await buyer.locator('#btn-tab-aftercare').getAttribute('aria-selected'),'true');
    await go(other,tracking);
    await expectText(other,/Bạn chưa có yêu cầu đổi trả hoặc hoàn tiền/);
    await capture(other,'customer-empty');
    await go(buyer,'r=order_aftercare&order_id='+(id+3));
    await expectText(buyer,/sau khi đơn đã được giao và hoàn tất/);
    assert.equal(await buyer.locator('[data-review-request]').count(),0);
    await go(buyer,'r=doi_tra_hoan_tien');
    await buyer.getByRole('link',{name:'Chọn đơn để gửi yêu cầu'}).click();
    await go(buyer,'r=hoso&tab=orders&q_don='+id);
    await buyer.locator('a[href*="r=order_aftercare"][href$="order_id='+id+'"]').click();
    const form = buyer.locator('[data-review-request]');
    assert.equal(await form.locator('[data-product]').inputValue(),'1');
    await layout(buyer);
    const upload = async () => {
      const bytes = await buyer.evaluate(async () => {
        const canvas=document.createElement('canvas');
        canvas.width=32;canvas.height=32;
        const ctx=canvas.getContext('2d');
        ctx.fillRect(0,0,32,32);
        const recorder=new MediaRecorder(canvas.captureStream(10),{mimeType:'video/webm'});
        const data=[];
        recorder.ondataavailable=e=>data.push(e.data);
        const stopped=new Promise(resolve=>{recorder.onstop=resolve;});
        recorder.start();
        await new Promise(resolve=>setTimeout(resolve,150));
        recorder.stop();
        await stopped;
        return [...new Uint8Array(await new Blob(data).arrayBuffer())];
      });
      return {name:'fixture.webm',mimeType:'video/webm',buffer:Buffer.from(bytes)};
    };
    const token = await form.locator('[name=commerce_csrf]').inputValue();
    const input = {commerce_csrf:token,order_id:String(id),operation:'submit',
      request_key:await form.locator('[name=request_key]').inputValue(),['quantities['+id+']']:'1',
      reason:'defective',resolution:'refund',seal:'opened',description:'Mô tả sản phẩm lỗi dùng cho kiểm thử.'};
    const api = url('r=aftercare_save');
    const rejected = async (fields,message,multipart=false) => {
      const response = await buyer.request.post(api,multipart?{multipart:fields}:{form:fields});
      assert.match(await response.text(),message);
    };
    await rejected({...input,reason:''},/Chọn lý do/);
    await rejected({...input,description:''},/Chọn lý do/);
    await rejected({...input,'evidence[]':{name:invalid.name,mimeType:invalid.mimeType,buffer:invalid.buffer}},/ảnh JPG/,true);
    await rejected({...input,video:{name:'invalid.webm',mimeType:'video/webm',buffer:invalid.buffer}},/video MP4/,true);
    const late = {...input,order_id:String(id+1),['quantities['+(id+1)+']']:'1',reason:'changed_mind',seal:'sealed'};
    await rejected(late,/Đổi ý chỉ áp dụng trong 7 ngày/);
    await rejected({...input,order_id:String(id+3),['quantities['+(id+3)+']']:'1'},/Chỉ gửi đổi trả cho đơn đã hoàn tất/);
    assert.equal((await buyer.request.post(api,{form:{...input,commerce_csrf:'invalid'}})).status(),403);
    assert.equal((await other.request.get(url(detail))).status(),404);
    assert.equal((await other.request.get(url('r=admin_aftercare&tab=refunds'))).status(),403);
    console.log('PASS Support entry, ownership, role, CSRF, required fields, invalid media and late request');

    await form.locator('[name=reason]').selectOption(input.reason);
    await form.locator('[name=seal]').selectOption(input.seal);
    await form.locator('[name=description]').fill(input.description);
    await form.locator('[name="evidence[]"]').setInputFiles([photo,photo,photo,photo]);
    await form.getByRole('button',{name:'Xem lại yêu cầu'}).click();
    await expectText(buyer,/Chọn tối đa 3 ảnh/);
    await form.locator('[name="evidence[]"]').setInputFiles([photo,{...photo,name:'second.png'}]);
    await form.locator('[name=video]').setInputFiles(await upload());
    await form.getByRole('button',{name:'Xem lại yêu cầu'}).click();
    await expectText(buyer,/fixture.webm/);
    const title=await buyer.locator('#request-preview-title').boundingBox();
    assert.ok(title.y>=(width===390?166:74) && title.y+title.height<buyer.viewportSize().height,
      'Preview title must be below the sticky header');
    await capture(buyer,'customer-preview');
    await clickPost(buyer,form.getByRole('button',{name:'Gửi yêu cầu đổi trả'}));
    await expectText(buyer,/Đã gửi yêu cầu đổi trả/);
    assert.equal(new URL(buyer.url()).hash,'#aftercare-focus');
    const requestCode=new URL(buyer.url()).searchParams.get('request_id');
    assert.ok(requestCode.startsWith('return:'+id+':'));
    await expectText(buyer,/Chờ duyệt/);
    await expectText(buyer,/Duyệt hoàn\s+Chưa duyệt/);
    assert.equal(await buyer.locator('img[alt^="Ảnh minh chứng"]').count(),2);
    const imageUrl=await buyer.locator('img[alt="Ảnh minh chứng 1"]').evaluate(image=>image.src);
    assert.equal((await buyer.request.get(imageUrl)).headers()['content-type'],'image/png');
    assert.equal((await other.request.get(imageUrl)).status(),404);
    const videoUrl=await buyer.locator('video[aria-label="Video mở hộp"]').evaluate(video=>video.src);
    const videoResponse=await buyer.request.get(videoUrl);
    assert.equal(videoResponse.status(),200);
    assert.equal(videoResponse.headers()['content-type'],'video/webm');
    const range=await buyer.request.get(videoUrl,{headers:{Range:'bytes=0-7'}});
    assert.equal(range.status(),206);
    assert.equal((await range.body()).length,8);
    assert.equal((await other.request.get(videoUrl)).status(),404);
    assert.equal((await buyer.request.get(url('r=order_aftercare&order_id='+(id+1)+'&request_id='+encodeURIComponent(requestCode)))).status(),404);
    await filtered(other,requestCode);
    await expectText(other,/Không có yêu cầu khớp/);
    await filtered(buyer,requestCode,'active');
    await expectText(buyer,/Chờ duyệt/);
    assert.ok(Number(await buyer.locator('#btn-tab-aftercare .badge').innerText())>0);
    await capture(buyer,'customer-list');
    await buyer.getByRole('link',{name:'Xem yêu cầu '+requestCode}).click();
    await expectText(buyer,/Lịch sử yêu cầu/);
    console.log('PASS Customer review, upload of two images and video, private video');

    await go(staff,detail);
    const controls=staff.locator('form[data-aftercare-form]');
    const action = (name) => clickPost(staff,controls.locator('button[value="'+name+'"]'));
    const orderMismatch=await staff.request.post(api,{form:{operation:'accept',order_id:String(id+1),
      request_id:await controls.locator('[name=request_id]').inputValue(),
      commerce_csrf:await controls.locator('[name=commerce_csrf]').inputValue()}});
    assert.match(await orderMismatch.text(),/Phiếu hậu mãi không thuộc đơn hàng này/);
    const denied=await buyer.request.post(api,{form:{operation:'accept',order_id:String(id),commerce_csrf:token}});
    assert.equal(denied.status(),403);
    await action('accept');
    await controls.locator('[name=note]').fill('Đã đối chiếu hồ sơ yêu cầu.');
    await action('approve');
    await action('await_return');
    await buyer.reload({waitUntil:'domcontentloaded'});
    await expectText(buyer,/Shop đang chờ nhận hàng trả/);
    await controls.locator('[name=note]').fill('Đã đối chiếu hàng mở seal.');
    await controls.locator('[name=restock]').selectOption('no');
    await action('receive');
    await filtered(buyer,id,'received');
    await buyer.getByRole('link',{name:'Xem yêu cầu '+requestCode}).click();
    await expectText(buyer,/Khoản hoàn đang chờ đối chiếu và phê duyệt/);
    await action('refund');
    await expectText(staff,/Chờ hoàn tiền/);
    await center(controls.locator('[name=transferred_amount]'));
    await capture(staff,'staff-refund-form');
    const paid = async (amount,ref,file=photo) => {
      await controls.locator('[name=transaction_reference]').fill(ref);
      await controls.locator('[name=transferred_amount]').fill(String(amount));
      await controls.locator('[name=refund_account]').fill('Fixture bank 123456789');
      await controls.locator('[name=refund_at]').fill(new Date(Date.now()+7*3600000).toISOString().slice(0,16));
      await controls.locator('[name=evidence_confirmed]').check();
      await controls.locator('[name=refund_proof]').setInputFiles(file);
      await action('complete_refund');
    };
    await paid(40000,'AUDIT-FIRST-'+id,invalid);
    await expectText(staff,/ảnh JPG/);
    await paid(40000,'AUDIT-FIRST-'+id);
    await expectText(staff,/Đã cập nhật yêu cầu hậu mãi/);
    await expectText(staff,/Còn phải hoàn\s+60\.000/);
    await filtered(buyer,id,'refunded');
    await expectText(buyer,/Không có yêu cầu khớp/);
    await filtered(buyer,id,'active');
    await buyer.getByRole('link',{name:'Xem yêu cầu '+requestCode}).click();
    await expectText(buyer,/Còn phải hoàn\s+60\.000/);
    await capture(buyer,'customer-partial');
    await paid(60000,'AUDIT-SECOND-'+id);
    await expectText(staff,/Đã cập nhật yêu cầu hậu mãi/);
    const proof=await staff.getByRole('link',{name:'Xem chứng từ'}).first().evaluate(link=>link.href);
    assert.equal((await staff.request.get(proof)).status(),200);
    assert.equal((await buyer.request.get(proof)).status(),404);
    await go(staff,'r=admin_aftercare&tab=refunds&status=refunded&q=AUDIT-FIRST-'+id);
    await expectText(staff,new RegExp('#'+id));
    if(width===390) {
      await expectText(staff,/Còn\s+0\s+đ/);
      const button=await staff.getByRole('link',{name:'Xem chi tiết'}).first().boundingBox();
      assert.ok(button.x>=0 && button.x+button.width<=390,'Mobile details should be reachable without horizontal scrolling');
    }
    await capture(staff,'staff-refund-list');
    await staff.getByRole('link',{name:'Xem chi tiết'}).first().click();
    const proofLink=staff.getByRole('link',{name:'Xem chứng từ'}).first();
    await proofLink.waitFor();
    await center(proofLink);
    await capture(staff,'staff-refund-detail');
    const [proofTab]=await Promise.all([staff.waitForEvent('popup'),proofLink.click()]);
    await proofTab.locator('img').waitFor();
    assert.equal(await proofTab.locator('img').evaluate(img=>img.naturalWidth),1);
    await proofTab.close();
    await go(buyer,detail);
    await expectText(buyer,/Đã ghi nhận khoản chuyển gần nhất/);
    assert.equal(await buyer.evaluate(()=>document.documentElement.scrollWidth>innerWidth+2),false);
    await buyer.locator('article.card').first().scrollIntoViewIfNeeded();
    await capture(buyer,'customer-tracking');
    await go(buyer,'r=hoso&tab=orders&q_don='+id);
    await expectText(buyer,/Đã ghi nhận hoàn\s+100\.000/);
    const orderLink=buyer.locator('a[href*="request_id='+encodeURIComponent(requestCode)+'"]').filter({hasText:'Lịch sử và hậu mãi'});
    await orderLink.click();
    await expectText(buyer,/Đã hoàn tiền/);
    await filtered(buyer,id,'refunded');
    await buyer.getByRole('link',{name:'Xem yêu cầu '+requestCode}).waitFor();
    console.log('PASS Staff approval and inspection, two transfers, proof permissions, search and customer mobile tracking');

    const lateDetail='r=order_aftercare&order_id='+(id+1);
    const lateFault=await buyer.request.post(api,{form:{...late,reason:'defective',seal:'opened',
      request_key:'b'.repeat(32),['quantities['+id+']']:'0'}});
    assert.match(await lateFault.text(),/Đã gửi yêu cầu đổi trả/);
    await go(admin,lateDetail);
    await center(admin.locator('[name=note]'));
    await capture(admin,'admin-rejection');
    await admin.locator('[name=note]').fill('Hồ sơ ngoài hạn thông thường cần đối chiếu thêm với khách.');
    await clickPost(admin,admin.locator('button[value="reject"]'));
    await expectText(admin,/Đã từ chối/);
    await filtered(buyer,id+1,'rejected');
    await buyer.getByRole('link',{name:/Xem yêu cầu/}).click();
    await expectText(buyer,/Đã từ chối/);
    await expectText(buyer,/Lý do từ chối/);
    await layout(buyer);
    const reply=await buyer.request.post(url('r=ai_chat_assistant'),{data:{message:'Bao lâu tôi nhận được tiền hoàn?'}});
    const policy=await reply.json();
    assert.equal(policy.pipeline_mode,'verified_store_content');
    assert.ok(policy.sources.some(source=>source.url.includes('hoan-tien')));
    assert.match(policy.answer,/chưa công bố thời hạn/i);
    assert.doesNotMatch(policy.answer,/ngày làm việc/);
    assert.match(policy.answer,/Đổi trả & hoàn tiền/);
    console.log('PASS Admin rejection of a late case, customer tracking and official SYNA policy');

    const exchange='r=order_aftercare&order_id='+(id+2);
    await go(buyer,exchange);
    await form.locator('[data-product]').fill('1');
    await form.locator('[name=reason]').selectOption('defective');
    await form.locator('[name=seal]').selectOption('opened');
    await form.locator('[name=resolution]').selectOption('exchange');
    await form.locator('[name=description]').fill('Mô tả yêu cầu đổi cùng sản phẩm.');
    await form.getByRole('button',{name:'Xem lại yêu cầu'}).click();
    await clickPost(buyer,form.getByRole('button',{name:'Gửi yêu cầu đổi trả'}));
    await expectText(buyer,/Đã gửi yêu cầu đổi trả/);
    await go(admin,exchange);
    const exchangeForm=admin.locator('form[data-aftercare-form]');
    const adminAction=name=>clickPost(admin,exchangeForm.locator('button[value="'+name+'"]'));
    await adminAction('accept');
    await exchangeForm.locator('[name=note]').fill('Đủ điều kiện đổi sản phẩm.');
    await adminAction('approve');
    await exchangeForm.locator('[name=note]').fill('Đã kiểm tra hàng trả.');
    await exchangeForm.locator('[name=restock]').selectOption('no');
    await adminAction('receive');
    await center(exchangeForm.locator('[name=replacement_reference]'));
    await capture(admin,'admin-exchange');
    await exchangeForm.locator('[name=note]').fill('Đã xuất hàng đổi cùng sản phẩm.');
    await exchangeForm.locator('[name=replacement_reference]').fill('EXCHANGE-'+id);
    await exchangeForm.locator('[name=replacement_dispatched]').check();
    await adminAction('exchange');
    await expectText(admin,/Đã ghi nhận xuất hàng cùng sản phẩm/);
    await filtered(buyer,id+2,'received');
    await buyer.getByRole('link',{name:/Xem yêu cầu/}).click();
    await expectText(buyer,/Đã ghi nhận xuất hàng cùng sản phẩm/);
    await go(admin,'r=admin_aftercare&tab=refunds&status=refunded&q='+id);
    await expectText(admin,new RegExp('#'+id));
    await capture(admin,'admin-refund-list');
    const data=fixtureCommand(`
      const received=db.hoa_don.findOne({ma_hoa_don:${id}});
      const ticket=db.order_aftercare.findOne({order_id:${id}});
      const entries=db.order_refund_references.find({order_id:${id}}).toArray();
      const swapped=db.order_aftercare.findOne({order_id:${id}+2});
      if(received.payment_status!=='paid' || received.tong_tien!==100000 || received.commerce_refunded_amount!==100000 ||
         ticket.refund_recorded_amount!==100000 || entries.length!==2 || entries.reduce((n,x)=>n+x.amount,0)!==100000 ||
         entries.some(x=>!x.proof?.data) || swapped.status!=='closed' || swapped.refund_amount!==0 ||
         db.san_pham.findOne({ma_san_pham:${id}+2}).so_luong_ton_kho!==2) quit(3);
      print('Original payment retained; two proofs and exact refund sum; exchange stock 3 → 2');
    `);
    console.log('PASS '+width+'px Admin exchange and MongoDB reconciliation: '+data.trim());
  } finally {
    await browser.close();
    await new Promise(resolve=>proxy.close(resolve));
  }
}

main().catch(error => {console.error(error);process.exitCode=1;});
