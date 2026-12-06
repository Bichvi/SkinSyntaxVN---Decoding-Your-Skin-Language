const {chromium}=require('playwright');
const {spawn,execFileSync}=require('node:child_process');
const http=require('node:http'),fs=require('node:fs/promises'),path=require('node:path'),assert=require('node:assert/strict');
(async()=>{
 const root=process.cwd(),py=spawn(process.env.PYTHON_BINARY||'C:/Users/ACER/AppData/Local/Programs/Python/Python312/python.exe',['-u','tests/fixtures/checkout_browser.py'],{
  cwd:path.join(root,'ai-service-flask'),env:{...process.env,PYTHONDONTWRITEBYTECODE:'1',PYTHONPATH:path.join(root,'ai-service-flask')},stdio:['ignore','pipe','pipe']
 });
 let server,browser,activePage,upstream,stage='startup',stderr='';py.stderr.on('data',b=>{stderr=(stderr+b).slice(-2000);});
 try{
  const port=await new Promise((resolve,reject)=>{const timer=setTimeout(()=>reject(new Error('Python fixture readiness timeout: '+stderr)),60000);let output='';py.stdout.on('data',b=>{output+=b;const m=output.match(/FIXTURE_PORT=(\d+)/);if(m){clearTimeout(timer);resolve(Number(m[1]));}});py.on('exit',code=>{clearTimeout(timer);reject(new Error('Python fixture exited '+code+': '+stderr));});});
  upstream='http://127.0.0.1:'+port;
  const html=execFileSync(process.env.PHP_BINARY||'D:/xampp/php/php.exe',['backend/tests/fixtures/chat_widget_history.php'],{cwd:root,encoding:'utf8'});
  server=http.createServer(async(req,res)=>{
   try{
    const url=new URL(req.url,'http://fixture.test'),route=url.searchParams.get('r');
    if(url.pathname.startsWith('/assets/')){
     const file=path.resolve(root,'frontend/public','.'+url.pathname);
     if(!file.startsWith(path.resolve(root,'frontend/public')+path.sep)){res.writeHead(404);return res.end();}
     try{res.setHeader('Content-Type',file.endsWith('.js')?'application/javascript':file.endsWith('.css')?'text/css':'image/png');return res.end(await fs.readFile(file));}catch{res.writeHead(404);return res.end();}
    }
    if(route==='ai_chat_get_conversations'){res.setHeader('Content-Type','application/json');return res.end(JSON.stringify({ok:true,conversations:[{id:'A',title:'Checkout fixture'}]}));}
    let endpoint,body,headers={'Content-Type':'application/json'};
    if(route==='ai_chat_get_messages')endpoint='/fixture/messages';
    if(route==='chat_order_draft')endpoint='/fixture/draft?'+(url.searchParams.has('draft_ids')?'ids='+encodeURIComponent(url.searchParams.get('draft_ids')):'id='+encodeURIComponent(url.searchParams.get('draft_id')));
    if(['ai_chat_agent_stream','chat_order_otp','chat_order_confirm'].includes(route)){
     const chunks=[];for await(const c of req)chunks.push(c);body=JSON.parse(Buffer.concat(chunks).toString());
     if(route==='ai_chat_agent_stream'){
      endpoint='/api/agent/chat';body.cart_snapshot=[{id:'p1',name:'Sản phẩm mẫu',qty:2,unit_price:100000}];
      headers['X-Internal-Token']='fixture-internal';headers['X-Agent-Token']='fixture-token';
     }else endpoint=route==='chat_order_otp'?'/fixture/otp':'/fixture/confirm';
    }
    if(endpoint){const r=await fetch(upstream+endpoint,{method:body?'POST':'GET',headers,body:body?JSON.stringify(body):undefined});res.writeHead(r.status,{'Content-Type':r.headers.get('content-type')||'application/json'});return res.end(await r.text());}
    res.setHeader('Content-Type','text/html;charset=utf-8');res.end(html);
   }catch(e){res.writeHead(500);res.end('Fixture bridge error');}
  });
  await new Promise(r=>server.listen(0,'127.0.0.1',r));
  const base='http://127.0.0.1:'+server.address().port,results=[];
  browser=await chromium.launch({channel:'chrome'});
  for(const width of [1440,390]){
   await fetch(upstream+'/fixture/reset',{method:'POST'});
   const context=await browser.newContext({viewport:{width,height:1000}}),page=await context.newPage(),errors=[];activePage=page;
   page.on('pageerror',e=>errors.push(e.message));
   await context.addInitScript(()=>{sessionStorage.setItem('aiChatActiveConversationIdV4:history-example-test','A');sessionStorage.setItem('aiChatExpandedV4:history-example-test','1');window.__cartCount=2;window.updateSkinSyntaxCartCount=count=>{window.__cartCount=count;sessionStorage.setItem('fixtureCartCount',String(count));};});
   await page.goto(base,{waitUntil:'domcontentloaded'});await page.evaluate(()=>window.openSynaChat());
   stage='expired notice';await page.getByText(/Đơn nháp này không còn khả dụng/).waitFor();
   await page.locator('[data-ai-chat-input]').fill('Người Mẫu và 0900000000');await page.locator('[data-ai-chat-submit]').click();
   stage='new draft';await page.getByRole('button',{name:'Xác nhận đặt hàng',exact:true}).waitFor();
   let state=await(await fetch(upstream+'/fixture/state')).json();
   assert.equal(state.prepared,1);assert.equal(state.model_calls,0);assert.ok(state.persisted&&state.has_reference);
   await page.reload({waitUntil:'domcontentloaded'});
   await page.evaluate(()=>window.openSynaChat());
   stage='restored draft';await page.getByRole('button',{name:'Xác nhận đặt hàng',exact:true}).waitFor();
   state=await(await fetch(upstream+'/fixture/state')).json();assert.equal(state.otp_requests,0);assert.equal(state.orders,0);
   stage='mock OTP';await page.getByRole('button',{name:'Xác nhận đặt hàng',exact:true}).click();
   await page.getByRole('textbox',{name:'Mã xác nhận 6 số'}).fill('123456');
   await page.getByRole('button',{name:'Xác nhận',exact:true}).click();
   await page.getByText('Đặt hàng thành công',{exact:true}).waitFor();
   assert.equal(await page.evaluate(()=>window.__cartCount),0,'Successful confirm updates the header count immediately');
   state=await(await fetch(upstream+'/fixture/state')).json();
   assert.equal(state.otp_requests,1);assert.equal(state.orders,1);assert.equal(state.model_calls,0);assert.deepEqual(errors,[]);
   stage='tracking redirect';await page.waitForURL(u=>u.searchParams.get('r')==='hoso' && u.hash==='#tab-orders');
   await page.evaluate(()=>window.openSynaChat());
   stage='restored success';await page.getByText('Đặt hàng thành công',{exact:true}).waitFor();
   assert.equal(await page.getByText(/Đơn nháp này không còn khả dụng/).count(),0);
   assert.equal(await page.getByRole('button',{name:'Xác nhận đặt hàng',exact:true}).count(),0);
   await page.goto(base+'/?r=goiy',{waitUntil:'domcontentloaded'});await page.evaluate(()=>window.openSynaChat());
   await page.getByText('Đặt hàng thành công',{exact:true}).waitFor();await page.waitForTimeout(900);
   assert.equal(new URL(page.url()).searchParams.get('r'),'goiy','Restoring a receipt does not redirect the user again');
   state=await(await fetch(upstream+'/fixture/state')).json();assert.equal(state.orders,1);
   results.push({width,expiredDraftRecovered:true,receiverParsed:true,historyRestored:true,mockedOtpOrder:true,cartCountUpdated:true,ordersTabRedirect:true,successSurvivesReload:true,modelCalls:0});await context.close();
  }
  console.log(JSON.stringify(results));
 }catch(e){
  console.error('Stage: '+stage);
  if(upstream)console.error('Fixture state: '+JSON.stringify(await(await fetch(upstream+'/fixture/state')).json()));
  if(activePage)console.error('UI tail: '+(await activePage.locator('body').innerText()).slice(-900));
  throw e;
 }finally{if(browser)await browser.close();if(server){server.closeAllConnections();await new Promise(r=>server.close(r));}py.kill();}
})().catch(e=>{console.error(e.message);process.exitCode=1;});
