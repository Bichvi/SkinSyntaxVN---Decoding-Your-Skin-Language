const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base = 'http://127.0.0.1:18121';
const url = r => base + '/index.php?r=' + r;
(async () => {
  const browser = await chromium.launch({channel:'chrome'});
  const results = [];
  await fs.mkdir('output/admin-demo',{recursive:true});
  try {
    for (const width of [1440,390]) {
      const ctx = await browser.newContext({viewport:{width,height:950},serviceWorkers:'block'});
      await ctx.route('**/*',r=>new URL(r.request().url()).origin===base?r.continue():r.abort());
      // This fixture runs a single-thread PHP server without the AI upstream.
      // Verify rendered shells here; live AI health is checked separately after deployment.
      await ctx.route('**/index.php?r=admin_ai_idol_*',r=>r.abort());
      const login = await ctx.request.post(url('xulydangnhap'),{maxRedirects:0,
        form:{email:'admin@admin-perf.test',mat_khau:'AdminPerfOnly#2026'}});
      assert.equal(login.status(),302);
      const page = await ctx.newPage();
      await page.goto(url('staff_reviews&keyword=Fixture'),{waitUntil:'domcontentloaded'});
      const badge = page.locator('#reviewList .status-pill').filter({hasText:'Đã trả lời'}).first();
      await badge.waitFor();
      const bounds = await badge.evaluate(e => {
        const a=e.getBoundingClientRect(),b=e.closest('.list-group-item').getBoundingClientRect();
        return {left:a.left,right:a.right,containerLeft:b.left,containerRight:b.right,scroll:e.scrollWidth,client:e.clientWidth};
      });
      assert.ok(bounds.left>=bounds.containerLeft && bounds.right<=bounds.containerRight && bounds.scroll<=bounds.client+1,JSON.stringify(bounds));
      await page.screenshot({path:`output/admin-demo/reviews-${width}.png`});
      await page.goto(url('admin_lives'),{waitUntil:'domcontentloaded'});
      const create = page.locator('button').filter({hasText:'Tạo phiên phát mới'});
      assert.equal(await create.count(),1, (await page.locator('body').innerText()).slice(0,1200));
      assert.equal(await page.getByRole('button',{name:'Khởi tạo phiên mới ngay',exact:true}).count(),0);
      await create.click();
      assert.ok(await page.locator('#pane_create').isVisible());
      await page.goto(url('admin_ai_idol'),{waitUntil:'domcontentloaded'});
      assert.match(await page.locator('body').innerText(),/Tự động tạo video/);
      assert.doesNotMatch(await page.content(),/Fatal error|Uncaught Error/);
      await page.goto(url('admin_ai_product_videos'),{waitUntil:'domcontentloaded'});
      assert.ok(await page.locator('#adminProductVideos').isVisible());
      await page.goto(url('staff_dashboard&__ss_home_fresh=1'),{waitUntil:'domcontentloaded'});
      assert.match(await page.locator('body').innerText(),/15 giây/);
      assert.doesNotMatch(await page.content(),/Fatal error|Uncaught Error/);
      results.push({width,reviewBadge:'PASS',liveCreation:'PASS',studioShell:'PASS',productVideoShell:'PASS',staffDashboard:'PASS'});
      await ctx.close();
    }
    const guest = await browser.newContext();
    const denied = await guest.request.get(url('staff_dashboard'),{maxRedirects:0});
    assert.ok([302,403].includes(denied.status()));
    await guest.close();
    console.log(JSON.stringify({results,guestAuthGuard:'PASS'}));
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
