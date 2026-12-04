const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const {execFileSync} = require('node:child_process');
const {chromium,request} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const base='http://127.0.0.1:18122';
const endpoint=base+'/index.php?r=admin_ai_idol_campaigns&limit=100';
const container='skinsyntax-admin-category-ai';
const docker=(...args)=>execFileSync('docker',args,{encoding:'utf8'});
(async()=>{
  const browser=await chromium.launch({channel:'chrome'});
  const ctx=await browser.newContext({viewport:{width:1440,height:950},serviceWorkers:'block'});
  try {
    await ctx.route('**/*',r=>new URL(r.request().url()).origin===base?r.continue():r.abort());
    const signedIn=await ctx.request.post(base+'/index.php?r=xulydangnhap',{maxRedirects:0,
      form:{email:'admin@category-fixture.test',mat_khau:'CategoryFixture#2026'}});
    assert.equal(signedIn.status(),302);
    docker('stop',container);
    const missing=await ctx.request.get(endpoint);
    assert.equal(missing.status(),502);
    assert.equal((await missing.json()).ok,false);
    console.log('PASS missing API reproduces HTTP 502');
    docker('start',container);
    let recovered;
    for(let i=0;i<30;i++) {
      recovered=await ctx.request.get(endpoint);
      if(recovered.status()===200) break;
      await new Promise(r=>setTimeout(r,300));
    }
    assert.equal(recovered.status(),200);
    const body=await recovered.json();
    const campaign=body.campaigns.find(x=>x._id==='000000000000000000000001');
    assert.equal(campaign.status,'AWAITING_APPROVAL');
    assert.ok(Number.isFinite(new Date(campaign.scheduled_at).getTime()));
    console.log('PASS real Flask campaign API restores HTTP 200 and persisted IDs/dates');
    const page=await ctx.newPage();
    const response=page.waitForResponse(r=>r.url().includes('r=admin_ai_idol_campaigns'));
    await page.goto(base+'/index.php?r=admin_categories',{waitUntil:'domcontentloaded'});
    assert.equal((await response).status(),200);
    // The dropdown itself opens on click; read the generated notification link in its DOM.
    await page.locator('#aiIdolNotificationGroup a').filter({hasText:'Fixture script awaiting approval'}).waitFor({state:'attached'});
    assert.match(await page.locator('#aiIdolNotificationGroup').innerText(),/duyệt|giờ phát/);
    assert.ok(await page.locator('#adminNotificationBadge').count());
    const ports=JSON.parse(docker('inspect',container,'--format','{{json .HostConfig.PortBindings}}'));
    assert.ok(!ports || Object.keys(ports).length===0);
    console.log('PASS notification bell renders actual pending campaign; API publishes no host ports');
    for(const role of ['guest','staff']) {
      const client=await request.newContext();
      if(role==='staff') await client.post(base+'/index.php?r=xulydangnhap',{maxRedirects:0,
        form:{email:'staff@category-fixture.test',mat_khau:'CategoryFixture#2026'}});
      const denied=await client.get(endpoint,{maxRedirects:0});
      assert.equal(denied.status(),role==='guest'?302:403);
      await client.dispose();
      console.log('PASS '+role+' denied AI campaigns');
    }
    await fs.mkdir('output/admin-categories',{recursive:true});
    await fs.writeFile('output/admin-categories/ai-api-recovery.json',JSON.stringify({
      missingStatus:502,recoveredStatus:200,persistedCampaign:true,bellRendered:true,publishedHostPorts:0,roleGuards:'PASS'},null,2));
  } finally {
    docker('start',container);
    await ctx.close();
    await browser.close();
  }
})().catch(e=>{console.error(e);process.exitCode=1});
