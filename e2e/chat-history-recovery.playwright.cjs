const {chromium}=require('playwright');
const assert=require('node:assert/strict'),fs=require('node:fs/promises'),http=require('node:http'),path=require('node:path');
const {execFileSync}=require('node:child_process');
(async()=>{
 const php=process.env.PHP_BINARY||'D:/xampp/php/php.exe';
 const html=execFileSync(php,['backend/tests/fixtures/chat_widget_history.php'],{encoding:'utf8'});
 let held=null,historyMode=null,draftReads=0,forbiddenCalls=0;
 const draftId='a'.repeat(32);
 const server=http.createServer(async(req,res)=>{
  const url=new URL(req.url,'http://fixture.test'),route=url.searchParams.get('r');
  if(url.pathname.startsWith('/assets/')){
   const file=path.resolve('frontend/public','.'+url.pathname),root=path.resolve('frontend/public')+path.sep;
   if(!file.startsWith(root)){res.writeHead(404);return res.end();}
   try{res.setHeader('Content-Type',file.endsWith('.js')?'application/javascript':file.endsWith('.css')?'text/css':'image/png');return res.end(await fs.readFile(file));}catch{res.writeHead(404);return res.end();}
  }
  if(route==='ai_chat_get_messages'){
   if(!historyMode){held=res;return;}
   res.setHeader('Content-Type','application/json');
   return res.end(JSON.stringify({ok:true,conversation:{messages:[{role:'user',content:'COD'},{role:'assistant',content:'Đơn nháp mẫu đã sẵn sàng để kiểm tra.',agent_ui:{kind:'draft_card',payload:{draft_id:draftId}}}]}}));
  }
  if(route==='chat_order_draft'){
   draftReads++;res.setHeader('Content-Type','application/json');
   if(historyMode==='expired'){res.writeHead(404);return res.end(JSON.stringify({error:'Not found'}));}
   const now=Math.floor(Date.now()/1000);
   return res.end(JSON.stringify({ok:true,card:{draft_id:draftId,expires_at:now+600,server_now:now,items:[{id:'p1',name:'Fixture product',qty:1,unit_price:100000}],receiver:{phone:'PRIVATE RECEIVER',address:'PRIVATE ADDRESS'},subtotal:100000,shipping:30000,total:130000,payment_method:'cod'}}));
  }
  if(route==='ai_chat_get_conversations'){res.setHeader('Content-Type','application/json');return res.end(JSON.stringify({ok:true,conversations:[{id:'A',title:'Fixture',last_message_preview:'Stored earlier'}]}));}
  if(route==='ai_chat_agent_stream'){
   req.resume();res.setHeader('Content-Type','text/event-stream');
   return res.end('event: meta\ndata: {"conversation_id":"A"}\n\nevent: token\ndata: {"text":"Đơn nháp mẫu đã sẵn sàng để kiểm tra."}\n\nevent: done\ndata: {}\n\n');
  }
  if(route==='chat_order_confirm'||route==='chat_order_otp'){forbiddenCalls++;res.writeHead(500);return res.end('No order/OTP in history tests');}
  res.setHeader('Content-Type','text/html; charset=utf-8');res.end(html);
 });
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
 const base='http://127.0.0.1:'+server.address().port,browser=await chromium.launch({channel:'chrome'}),results=[];
 const release=()=>{if(held){held.end(JSON.stringify({ok:true,conversation:{messages:[{role:'assistant',content:'OLD HISTORY SNAPSHOT'}]}}));held=null;}};
 try{for(const width of [1440,390])for(const mode of ['send','new-chat']){
  const context=await browser.newContext({viewport:{width,height:950}});
  await context.addInitScript(()=>{
   sessionStorage.setItem('aiChatActiveConversationIdV4:history-example-test','A');
   sessionStorage.setItem('aiChatExpandedV4:history-example-test','1');
  });
  const page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto(base,{waitUntil:'domcontentloaded'});
  await page.evaluate(()=>window.openSynaChat());
  const until=Date.now()+5000;while(!held&&Date.now()<until)await page.waitForTimeout(30);
  assert.ok(held,'Initial history request is outstanding');
  if(mode==='send'){
   await page.locator('[data-ai-chat-input]').fill('COD');await page.locator('[data-ai-chat-submit]').click();
   await page.getByText('Đơn nháp mẫu đã sẵn sàng để kiểm tra.',{exact:true}).waitFor();
   const saved=await page.evaluate(()=>JSON.parse(sessionStorage.getItem('aiChatMessagesV4:history-example-test')||'[]'));
   assert.ok(saved.some(m=>m.role==='user'&&m.content==='COD'),'Customer COD is retained');
   assert.ok(saved.some(m=>m.content==='Đơn nháp mẫu đã sẵn sàng để kiểm tra.'),'Completed assistant text is retained');
  }else await page.locator('[data-ai-chat-reset]').click();
  release();await page.waitForTimeout(200);
  assert.equal(await page.getByText('OLD HISTORY SNAPSHOT',{exact:true}).count(),0,'Late history cannot replace a newer turn or a new conversation');
  if(mode==='send')assert.equal(await page.getByText('COD',{exact:true}).count(),1);
  assert.deepEqual(errors,[]);results.push({width,mode,passed:true});await context.close();
 }
 for(const width of [1440,390])for(const mode of ['open','expired']){
  historyMode=mode;const before=draftReads;
  const context=await browser.newContext({viewport:{width,height:950}});
  await context.addInitScript(()=>{sessionStorage.setItem('aiChatActiveConversationIdV4:history-example-test','A');sessionStorage.setItem('aiChatExpandedV4:history-example-test','1');});
  const page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto(base,{waitUntil:'domcontentloaded'});await page.evaluate(()=>window.openSynaChat());
  if(mode==='open')await page.getByRole('button',{name:'Xác nhận đặt hàng',exact:true}).waitFor();
  else await page.getByText(/Đơn nháp này không còn khả dụng/).waitFor();
  assert.equal(await page.getByText('COD',{exact:true}).count(),1,'Reopened history retains COD');
  assert.equal(draftReads,before+1,'Card is checked against the server once');
  assert.equal(await page.getByRole('button',{name:'Xác nhận đặt hàng',exact:true}).count(),mode==='open'?1:0);
  const saved=await page.evaluate(()=>sessionStorage.getItem('aiChatMessagesV4:history-example-test'));
  assert.ok(!saved.includes('PRIVATE'),'Full card receiver is never saved in browser history');
  assert.deepEqual(errors,[]);results.push({width,mode,passed:true});await context.close();
 }
 assert.equal(forbiddenCalls,0,'History restoration never sends OTP or confirms an order');
 console.log(JSON.stringify(results));
 }finally{release();await browser.close();server.closeAllConnections();await new Promise(resolve=>server.close(resolve));}
})().catch(e=>{console.error(e);process.exitCode=1;});
