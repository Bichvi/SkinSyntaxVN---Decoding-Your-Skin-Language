const {chromium}=require('playwright'),{spawn}=require('node:child_process'),assert=require('node:assert/strict');
(async()=>{
 const base='http://127.0.0.1:18234',server=spawn(process.env.PHP_BINARY||'D:/xampp/php/php.exe',['-S','127.0.0.1:18234','backend/tests/fixtures/account_interactions.php'],{stdio:'ignore'});
 let browser;
 try{
  for(let i=0;i<50;i++){try{await fetch(base);break;}catch{await new Promise(r=>setTimeout(r,100));}}
  browser=await chromium.launch({channel:'chrome'});const results=[];
  for(const width of [1440,390]){
   const context=await browser.newContext({viewport:{width,height:850}}),page=await context.newPage(),errors=[];
   page.on('pageerror',e=>errors.push(e.message));
   await page.goto(base+'/index.php?auth=login');
   const form=page.locator('[data-auth-login]');
   await form.locator('[name="email"]').fill('staff@example.test');
   await form.locator('[name="mat_khau"]').fill('wrong-password');
   await page.evaluate(()=>window.sameDocumentMarker='retained');
   await form.locator('[type="submit"]').click();
   await form.locator('[data-login-error]').getByText('Email hoặc mật khẩu không đúng.',{exact:true}).waitFor();
   assert.equal(await page.evaluate(()=>window.sameDocumentMarker),'retained');
   assert.equal(await form.locator('[name="email"]').inputValue(),'staff@example.test');
   await form.locator('[name="mat_khau"]').fill('fixture-password');
   await form.locator('[type="submit"]').click();
   await page.locator('#destination').waitFor();
   await page.goto(base+'/index.php?r=staff_account');
   await page.getByRole('heading',{name:'Tài khoản nhân viên',exact:true}).waitFor();
   assert.equal(await page.locator('form[action*="account_avatar"]').count(),1);
   assert.equal(await page.locator('[data-staff-password] [autocomplete="current-password"]').count(),1);
   assert.ok(await page.getByText('staff@example.test',{exact:true}).count());
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Staff account fits viewport');
   await page.goto(base+'/index.php?r=admin_users');
   await page.getByRole('link',{name:'Xem danh sách nhân viên'}).click();
   await page.waitForFunction(()=>document.querySelector('#staff-list').getBoundingClientRect().top<innerHeight);
   assert.equal(new URL(page.url()).hash,'#staff-list');
   assert.deepEqual(errors,[]);results.push({width,inlineLogin:true,staffAccount:true,staffJump:true});
   await context.close();
  }
  console.log(JSON.stringify(results));
 }finally{await browser?.close();server.kill();}
})().catch(e=>{console.error(e);process.exitCode=1;});
