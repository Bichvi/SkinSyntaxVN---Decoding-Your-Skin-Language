const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = 'http://127.0.0.1:18122';
const url = route => base + '/index.php?r=' + route;
const results = [];
(async () => {
  const browser = await chromium.launch({channel:'chrome'});
  const output = path.resolve('output/admin-categories');
  await fs.mkdir(output,{recursive:true});
  try {
    for (const width of [1440,390]) {
      const ctx = await browser.newContext({viewport:{width,height:950},serviceWorkers:'block'});
      await ctx.route('**/*',r=>new URL(r.request().url()).origin===base?r.continue():r.abort());
      const login = await ctx.request.post(url('xulydangnhap'),{maxRedirects:0,
        form:{email:'admin@category-fixture.test',mat_khau:'CategoryFixture#2026'}});
      assert.equal(login.status(),302);
      const page = await ctx.newPage();
      const errors = [];
      page.on('pageerror',e=>errors.push(e.message));
      await page.goto(url('admin_categories'),{waitUntil:'domcontentloaded'});
      const form = page.locator('form[action*="admin_category_save"]');
      assert.equal(await form.locator('[name=parent_id]').inputValue(),'');
      const key = 'Fixture ' + width + ' ' + Date.now();
      const rootName = 'Tóc ' + key;
      const root2Name = 'Cơ thể ' + key;
      const groupName = 'Làm sạch ' + key;
      const leafName = 'Dầu gội ' + key;
      const create = async (name,parent='') => {
        await form.locator('[name=ten_danh_muc]').fill(name);
        await form.locator('[name=parent_id]').selectOption(parent);
        await Promise.all([page.waitForURL(/r=admin_categories/,{waitUntil:'domcontentloaded'}),form.locator('[type=submit]').click()]);
        await page.waitForLoadState('domcontentloaded');
        const row = page.locator('#categoryResults tbody tr').filter({hasText:name}).first();
        await row.waitFor();
        const id = (await row.locator('td').first().innerText()).replace('#','').trim();
        assert.match(id,/^\d+$/);
        return id;
      };
      const root = await create(rootName);
      const root2 = await create(root2Name);
      await page.goto(url('admin_categories')+'&q='+encodeURIComponent('no match '+key),{waitUntil:'domcontentloaded'});
      assert.ok(await form.locator('[name=parent_id] option[value="'+root+'"]').count());
      await page.goto(url('admin_categories'),{waitUntil:'domcontentloaded'});
      const group = await create(groupName,root);
      const leaf = await create(leafName,group);
      await page.goto(url('admin_categories')+'&edit='+root,{waitUntil:'domcontentloaded'});
      assert.equal(await form.locator('[name=parent_id] option[value="'+group+'"]').count(),0);
      assert.equal(await form.locator('[name=parent_id] option[value="'+root2+'"]').count(),1);
      await page.goto(url('admin_sp_create'),{waitUntil:'domcontentloaded'});
      const productForm = page.locator('form[action*="admin_sp_create"]');
      const label = await page.locator('#category-options option[data-id="'+leaf+'"]').getAttribute('value');
      assert.ok(label);
      const productName = 'Shampoo '+key;
      await productForm.locator('[name=ten_san_pham]').fill(productName);
      await productForm.locator('[name=ten_danh_muc_input]').fill(label);
      await productForm.locator('[name=gia_ban]').fill('100000');
      await productForm.locator('[name=ten_danh_muc_input]').blur();
      assert.equal(await productForm.locator('[name=ma_danh_muc]').inputValue(),leaf);
      await Promise.all([page.waitForURL(/r=admin_sp(?:&|$)/,{waitUntil:'domcontentloaded'}),productForm.locator('[type=submit]').click()]);
      execFileSync('docker',['exec','skinsyntax-admin-category-web','php','tests/integration/AdminCategoryBrowserFixture.php','verify',rootName,productName],{stdio:'pipe'});
      await page.goto(url('admin_categories'),{waitUntil:'domcontentloaded'});
      assert.match(await page.locator('#categoryResults tbody tr').filter({hasText:leafName}).innerText(),/1/);
      const dims = await page.evaluate(()=>({w:innerWidth,doc:document.documentElement.scrollWidth}));
      assert.ok(dims.doc<=dims.w+1,'Page overflows viewport');
      await form.locator('[name=ten_danh_muc]').focus();
      assert.equal(await page.evaluate(()=>document.activeElement.id),'categoryName');
      await page.screenshot({path:path.join(output,'categories-'+width+'.png')});
      assert.deepEqual(errors,[]);
      results.push({width,status:'PASS',checks:'root/group/leaf creation, root default, search preserves parent choices, cycle exclusion, actual product form/persistence, mobile overflow and focus'});
      console.log('PASS '+width+'px dynamic categories and product assignment');
      await ctx.close();
    }
    for (const role of ['guest','staff']) {
      const ctx = await browser.newContext();
      if(role==='staff') await ctx.request.post(url('xulydangnhap'),{maxRedirects:0,
        form:{email:'staff@category-fixture.test',mat_khau:'CategoryFixture#2026'}});
      const save = await ctx.request.post(url('admin_category_save'),{maxRedirects:0,form:{ten_danh_muc:'Denied fixture',parent_id:''}});
      assert.equal(save.status(),role==='guest'?302:403);
      results.push({role,status:'PASS',check:'Unauthorized category creation denied'});
      await ctx.close();
    }
  } finally {
    await fs.writeFile(path.join(output,'browser-results.json'),JSON.stringify(results,null,2));
    await browser.close();
  }
})().catch(e=>{console.error(e);process.exitCode=1});
