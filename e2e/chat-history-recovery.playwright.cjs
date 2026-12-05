const {chromium}=require('playwright');
const assert=require('node:assert/strict'),fs=require('node:fs/promises'),http=require('node:http'),path=require('node:path');
const {execFileSync}=require('node:child_process');
(async()=>{
 const php=process.env.PHP_BINARY||'D:/xampp/php/php.exe';
 const html=execFileSync(php,['backend/tests/fixtures/chat_widget_history.php'],{encoding:'utf8'});
 let held=null,historyMode=null,draftReads=0,forbiddenCalls=0,readyHistory=false,heldLegacy=null,createdNew=false,chatRequests=[];
 const draftId='a'.repeat(32);
 const server=http.createServer(async(req,res)=>{
  const url=new URL(req.url,'http://fixture.test'),route=url.searchParams.get('r');
  if(url.pathname.startsWith('/assets/')){
   const file=path.resolve('frontend/public','.'+url.pathname),root=path.resolve('frontend/public')+path.sep;
   if(!file.startsWith(root)){res.writeHead(404);return res.end();}
   try{res.setHeader('Content-Type',file.endsWith('.js')?'application/javascript':file.endsWith('.css')?'text/css':'image/png');return res.end(await fs.readFile(file));}catch{res.writeHead(404);return res.end();}
  }
  if(route==='ai_chat_get_messages'){
   if(readyHistory){res.setHeader('Content-Type','application/json');return res.end(JSON.stringify({ok:true,conversation:{messages:[{role:'user',content:'OLD QUESTION'},{role:'assistant',content:'OLD ANSWER\n\n- One\n\n- Two\n\n- Three\n\nClosing paragraph'}]}}));}
   if(!historyMode){held=res;return;}
   res.setHeader('Content-Type','application/json');
   return res.end(JSON.stringify({ok:true,conversation:{messages:[{role:'user',content:'COD'},{role:'assistant',content:'Đơn nháp mẫu đã sẵn sàng để kiểm tra.',agent_ui:{kind:'draft_card',payload:{draft_id:draftId}}}]}}));
  }
  if(route==='chat_order_draft'){
   draftReads++;res.setHeader('Content-Type','application/json');
   if(historyMode==='created')return res.end(JSON.stringify({ok:true,status:'created',receipt:{status:'created',draft_id:draftId,order_id:701,total:130000,payment_method:'cod',payment_status:'pending',tracking_url:'index.php?r=hoso#tab-orders'}}));
   if(historyMode==='expired'){res.writeHead(404);return res.end(JSON.stringify({error:'Not found'}));}
   const now=Math.floor(Date.now()/1000);
   return res.end(JSON.stringify({ok:true,card:{draft_id:draftId,expires_at:now+600,server_now:now,items:[{id:'p1',name:'Fixture product',qty:1,unit_price:100000}],receiver:{phone:'PRIVATE RECEIVER',address:'PRIVATE ADDRESS'},subtotal:100000,shipping:30000,total:130000,payment_method:'cod'}}));
  }
  if(route==='ai_chat_get_conversations'){res.setHeader('Content-Type','application/json');return res.end(JSON.stringify({ok:true,conversations:[{id:'A',title:'Fixture',last_message_preview:'Stored earlier'},...(createdNew?[{id:'B',title:'New conversation',last_message_preview:'NEW ANSWER'}]:[])]}));}
  if(route==='ai_chat_assistant'){
   const parts=[];for await(const part of req)parts.push(part);const body=JSON.parse(Buffer.concat(parts).toString());chatRequests.push(body);
   if(body.message==='OLD PENDING'){heldLegacy=res;return;}
   createdNew=true;res.setHeader('Content-Type','application/json');return res.end(JSON.stringify({ok:true,conversation_id:'B',answer:'NEW ANSWER'}));
  }
  if(route==='ai_chat_agent_stream'){
   const parts=[];for await(const part of req)parts.push(part);const body=JSON.parse(Buffer.concat(parts).toString());chatRequests.push(body);res.setHeader('Content-Type','text/event-stream');
   if(body.message==='NEW QUESTION'){createdNew=true;return res.end('event: meta\ndata: {"conversation_id":"B"}\n\nevent: token\ndata: {"text":"NEW ANSWER"}\n\nevent: done\ndata: {}\n\n');}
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
 for(const width of [1440,390])for(const mode of ['created','open','expired']){
  historyMode=mode;const before=draftReads;
  const context=await browser.newContext({viewport:{width,height:950}});
  await context.addInitScript(()=>{sessionStorage.setItem('aiChatActiveConversationIdV4:history-example-test','A');sessionStorage.setItem('aiChatExpandedV4:history-example-test','1');});
  const page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto(base,{waitUntil:'domcontentloaded'});await page.evaluate(()=>window.openSynaChat());
  await page.waitForFunction(()=>document.querySelector('[data-ai-chat-widget]').classList.contains('is-open'));
  if(width>=768 && !await page.locator('[data-ai-chat-widget]').evaluate(el=>el.classList.contains('is-expanded')))await page.locator('[data-ai-chat-expand]').click();
  if(mode==='created'){
   await page.getByText('Đặt hàng thành công',{exact:true}).waitFor({timeout:4000});
   assert.equal(await page.getByText(/Đơn nháp này không còn khả dụng/).count(),0,'Created orders never become expired drafts');
   assert.ok((await page.getByRole('link',{name:'Xem đơn hàng của tôi'}).getAttribute('href')).endsWith('index.php?r=hoso#tab-orders'));
  }
  else if(mode==='open')await page.getByRole('button',{name:'Xác nhận đặt hàng',exact:true}).waitFor();
  else await page.getByText(/Đơn nháp này không còn khả dụng/).waitFor();
  assert.equal(await page.getByText('COD',{exact:true}).count(),1,'Reopened history retains COD');
  assert.equal(draftReads,before+1,'Card is checked against the server once');
  assert.equal(await page.getByRole('button',{name:'Xác nhận đặt hàng',exact:true}).count(),mode==='open'?1:0);
  const saved=await page.evaluate(()=>sessionStorage.getItem('aiChatMessagesV4:history-example-test'));
  assert.ok(!saved.includes('PRIVATE'),'Full card receiver is never saved in browser history');
  if(mode==='open'){
   await page.locator('[data-ai-chat-reset]').click();
   assert.equal(await page.getByRole('button',{name:'Xác nhận đặt hàng',exact:true}).count(),0,'A new chat removes the previous draft card');
  }
  assert.deepEqual(errors,[]);results.push({width,mode,passed:true});await context.close();
 }
 for(const width of [1440,390])for(const mode of ['loaded','pending-history','pending-legacy']){
  readyHistory=mode!=='pending-history';historyMode=null;createdNew=false;chatRequests=[];
  const context=await browser.newContext({viewport:{width,height:950}});
  await context.addInitScript(()=>{sessionStorage.setItem('aiChatActiveConversationIdV4:history-example-test','A');sessionStorage.setItem('aiChatExpandedV4:history-example-test','1');sessionStorage.setItem('aiChatGreeting:history-example-test','1');});
  const page=await context.newPage(),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto(base,{waitUntil:'domcontentloaded'});await page.evaluate(()=>window.openSynaChat());
  if(mode!=='pending-history'){
   await page.getByText('OLD ANSWER',{exact:true}).waitFor();
   const list=page.locator('[data-ai-chat-stream] ul').first();
   assert.equal(await list.locator('li').count(),3,'Markdown list keeps all items');
   assert.equal(await list.locator('br').count(),0,'List source newlines never create blank rows');
   assert.ok(await page.getByText('Closing paragraph',{exact:true}).count(),'Text after the list remains readable');
  }
  else {const until=Date.now()+5000;while(!held&&Date.now()<until)await page.waitForTimeout(30);assert.ok(held);}
  await page.waitForFunction(()=>document.querySelector('[data-ai-chat-widget]').classList.contains('is-open'));
  if(width>=768 && !await page.locator('[data-ai-chat-widget]').evaluate(el=>el.classList.contains('is-expanded')))await page.locator('[data-ai-chat-expand]').click();
  if(mode==='pending-legacy'){
   await page.evaluate(()=>{document.querySelector('[data-ai-chat-widget]').dataset.agentV2='0';});
   await page.locator('[data-ai-chat-input]').fill('OLD PENDING');await page.locator('[data-ai-chat-submit]').click();
   const until=Date.now()+5000;while(!heldLegacy&&Date.now()<until)await page.waitForTimeout(30);assert.ok(heldLegacy);
  }
  await page.locator('[data-ai-chat-input]').fill('UNSENT OLD TEXT');
  const button=page.locator(width>=768?'[data-ai-new-chat]':'[data-ai-chat-reset]');
  await button.click();
  assert.equal(await page.getByText('OLD ANSWER',{exact:true}).count(),0,'New conversation clears old rendered answers');
  assert.equal(await page.getByText('OLD QUESTION',{exact:true}).count(),0,'New conversation clears old rendered questions');
  assert.equal(await page.locator('[data-ai-chat-input]').inputValue(),'','New composer does not carry old unsent text');
  assert.equal(await page.locator('[data-ai-chat-input]').evaluate(el=>document.activeElement===el),true,'New conversation focuses composer');
  assert.equal(await page.evaluate(()=>sessionStorage.getItem('aiChatActiveConversationIdV4:history-example-test')),null);
  assert.equal(await page.locator('.ai-chat-widget__history-item.is-active').count(),0);
  assert.ok((await page.locator('[data-ai-chat-stream]').innerText()).trim().length>0,'New conversation shows welcome feedback');
  if(held){release();await page.waitForTimeout(100);}
  await page.locator('[data-ai-chat-input]').fill('NEW QUESTION');await page.locator('[data-ai-chat-submit]').click();
  await page.locator('[data-ai-chat-stream]').getByText('NEW ANSWER',{exact:true}).waitFor();
  assert.equal(chatRequests.find(r=>r.message==='NEW QUESTION').conversation_id ?? null,null,'First send has no previous conversation id');
  if(heldLegacy){heldLegacy.end(JSON.stringify({ok:true,conversation_id:'A',answer:'OLD PENDING ANSWER'}));heldLegacy=null;await page.waitForTimeout(150);}
  assert.equal(await page.getByText('OLD PENDING ANSWER',{exact:true}).count(),0,'Late legacy reply cannot repopulate a new conversation');
  assert.equal(await page.evaluate(()=>sessionStorage.getItem('aiChatActiveConversationIdV4:history-example-test')),'B');
  assert.deepEqual(errors,[]);results.push({width,mode,passed:true});await context.close();
 }
 assert.equal(forbiddenCalls,0,'History restoration never sends OTP or confirms an order');
 console.log(JSON.stringify(results));
 }finally{release();if(heldLegacy)heldLegacy.end();await browser.close();server.closeAllConnections();await new Promise(resolve=>server.close(resolve));}
})().catch(e=>{console.error(e);process.exitCode=1;});
