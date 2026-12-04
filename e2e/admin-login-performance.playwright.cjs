// Dedicated local fixture only. No production accounts, services, or credentials.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const {chromium, request} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = process.env.ADMIN_PERF_BASE || 'http://127.0.0.1:18119';
const beforeBase = process.env.ADMIN_PERF_BEFORE_BASE || 'http://127.0.0.1:18120';
assert.ok(['http://127.0.0.1:18119','http://127.0.0.1:18121'].includes(base));
assert.ok(['http://127.0.0.1:18119','http://127.0.0.1:18120'].includes(beforeBase));
const output = path.resolve('output/admin-performance');
const results = [];
const endpoint = (origin, route) => origin + '/index.php?r=' + route;

async function main() {
  await fs.mkdir(output, {recursive:true});
  const browser = await chromium.launch({channel:'chrome'});
  const api = await request.newContext();
  // Use the exact existing CDN dependency for chart behavior checks.
  const chart = await api.get('https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js');
  assert.equal(chart.status(), 200);
  const chartBody = await chart.body();
  try {
    for (const width of [1440,390]) {
      const context = await browser.newContext({viewport:{width,height:950},serviceWorkers:'block'});
      await context.route('**/*', route => new URL(route.request().url()).origin === base
        ? route.continue() : route.abort());
      let release;
      let chartRequested = false;
      const gate = new Promise(resolve => {release = resolve;});
      await context.route('**/chart.umd.min.js', async route => {
        chartRequested = true;
        await gate;
        await route.fulfill({status:200,contentType:'application/javascript',body:chartBody});
      });
      await context.addInitScript(() => sessionStorage.setItem('skinsyntaxWelcomePopupShownV1','1'));
      const page = await context.newPage();
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      await page.goto(base + '/index.php?auth=login', {waitUntil:'domcontentloaded'});
      const form = page.locator('form[action*="xulydangnhap"]').first();
      await form.locator('[name=email]').fill('admin@admin-perf.test');
      await form.locator('[name=mat_khau]').fill('AdminPerfOnly#2026');
      await Promise.all([page.waitForURL(/r=admin_dashboard/, {waitUntil:'commit'}), form.locator('[type=submit]').click({noWaitAfter:true})]);
      await page.locator('#adminSalesChart').waitFor({state:'visible'});
      assert.ok(chartRequested);
      assert.equal(await page.evaluate(() => typeof Chart), 'undefined');
      assert.ok(await page.locator('.admin-main').isVisible());
      results.push({width,check:'Admin content renders while Chart.js response is held',status:'PASS'});
      release();
      await page.waitForLoadState('domcontentloaded');
      await page.waitForFunction(() => typeof Chart !== 'undefined'
        && Chart.getChart(document.getElementById('adminSalesChart'))
        && Chart.getChart(document.getElementById('adminCategoryChart')));
      assert.equal(await page.locator('link[href*="fonts.googleapis.com"]').count(),0);
      assert.ok(await page.evaluate(async () => (await document.fonts.load('600 16px Quicksand','Quản trị SkinSyntaxVN')).length > 0));
      results.push({width,check:'Vietnamese Quicksand loads locally without a Google Fonts stylesheet',status:'PASS'});
      await page.screenshot({path:path.join(output,`admin-${width}.png`),fullPage:false});
      results.push({width,check:'Real admin form login and both charts initialize',status:'PASS'});

      chartRequested = false;
      await page.goto(endpoint(base,'admin_sp'), {waitUntil:'domcontentloaded'});
      assert.equal(await page.locator('script[src*="chart.umd.min.js"]').count(),0);
      assert.equal(chartRequested,false);
      results.push({width,check:'Admin product page does not request Chart.js',status:'PASS'});
      await page.goto(endpoint(base,'admin'), {waitUntil:'domcontentloaded'});
      await page.waitForFunction(() => typeof Chart !== 'undefined' && Chart.getChart(document.getElementById('adminSalesChart')));
      await page.goto(endpoint(base,'admin_reports'), {waitUntil:'domcontentloaded'});
      await page.waitForFunction(() => typeof Chart !== 'undefined' && Object.keys(Chart.instances).length > 0);
      assert.deepEqual(errors,[]);
      results.push({width,check:'Legacy admin route and report charts remain functional; no JS exceptions',status:'PASS'});
      await context.close();
    }

    // Password login takes the same optimized route for customers; the guest cart
    // shutdown merge must still run after AuthController exits.
    const customer = await request.newContext();
    const added = await customer.post(endpoint(base,'them_gio_hang_ajax'), {
      headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}, form:{id:'2',so_luong:'1'}});
    assert.equal((await added.json()).ok,true);
    const signedIn = await customer.post(endpoint(base,'xulydangnhap'), {maxRedirects:0,
      form:{email:'buyer1@admin-perf.test',mat_khau:'AdminPerfOnly#2026'}});
    assert.equal(signedIn.status(),302);
    assert.match(signedIn.headers().location,/r=home/);
    const cart = await customer.get(endpoint(base,'giohang'));
    assert.equal(cart.status(),200);
    assert.match(await cart.text(),/Fixture product 2/);
    await customer.dispose();
    results.push({check:'Customer password login preserves guest cart merge',status:'PASS'});

    for (const role of ['guest','wrong-password','locked','staff']) {
      const context = await browser.newContext();
      await context.route('**/*', route => new URL(route.request().url()).origin === base
        ? route.continue() : route.abort());
      const page = await context.newPage();
      if (role !== 'guest') {
        const email = role === 'wrong-password' ? 'admin' : role;
        const response = await context.request.post(endpoint(base,'xulydangnhap'), {maxRedirects:0,
          form:{email:email+'@admin-perf.test',mat_khau:role==='wrong-password'?'invalid':'AdminPerfOnly#2026'}});
        assert.equal(response.status(),302);
        assert.match(response.headers().location, role==='staff'?/r=staff_dashboard/:/auth=login/);
        if (role === 'staff') {
          await context.route('**/chart.umd.min.js', route=>route.fulfill({status:200,contentType:'application/javascript',body:chartBody}));
          await page.goto(endpoint(base,'staff_dashboard'),{waitUntil:'domcontentloaded'});
          await page.waitForFunction(() => typeof Chart !== 'undefined' && Object.keys(Chart.instances).length===2);
          await page.screenshot({path:path.join(output,'staff-1440.png')});
        }
      }
      const denied = await page.goto(endpoint(base,'admin_dashboard'),{waitUntil:'domcontentloaded'});
      if (role==='staff') assert.equal(denied.status(),403);
      else assert.match(page.url(),/auth=login/);
      results.push({check:`${role} cannot access admin dashboard`,status:'PASS'});
      await context.close();
    }

    const timings = {};
    for (const [name,origin] of [['before',beforeBase],['after',base]]) {
      const client = await request.newContext();
      const login = [], dashboard = [];
      for (let i=0;i<8;i++) {
        let started=performance.now();
        const response=await client.post(endpoint(origin,'xulydangnhap'), {maxRedirects:0,
          form:{email:'admin@admin-perf.test',mat_khau:'AdminPerfOnly#2026'}});
        assert.equal(response.status(),302);
        assert.match(response.headers().location,/r=admin_dashboard/);
        if(i>0) login.push(performance.now()-started);
        started=performance.now();
        const rendered=await client.get(endpoint(origin,'admin_dashboard'));
        assert.equal(rendered.status(),200);
        assert.match(await rendered.text(),/adminSalesChart/);
        if(i>0) dashboard.push(performance.now()-started);
      }
      const median = values => Math.round(values.sort((a,b)=>a-b)[Math.floor(values.length/2)]*100)/100;
      timings[name]={loginMedianMs:median(login),dashboardMedianMs:median(dashboard),samples:7};
      await client.dispose();
    }
    await fs.writeFile(path.join(output,'http-timings.json'),JSON.stringify(timings,null,2));
    console.log(JSON.stringify({results,timings},null,2));
  } finally {
    await fs.writeFile(path.join(output,'browser-results.json'),JSON.stringify(results,null,2));
    await browser.close();
    await api.dispose();
  }
}
main().catch(error => {console.error(error);process.exitCode=1;});
