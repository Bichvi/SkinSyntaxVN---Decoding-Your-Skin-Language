const assert = require('node:assert/strict');
const { spawn, execFileSync } = require('node:child_process');
const http = require('node:http');
const { once } = require('node:events');
const { mkdir } = require('node:fs/promises');
const { chromium } = require('playwright');
const testContainer = process.env.ACCOUNT_TEST_CONTAINER || 'skinsyntax-php';
assert.ok(['skinsyntax-php', 'skinsyntax-account-session-test'].includes(testContainer));

// Reuses the isolated PHP 8.2/Mongo fixture. The bridge binds only loopback;
// neither credentials nor requests are logged. No production targets allowed.
const fixture = spawn('docker', ['exec', '-i', '-e', 'DB_MODE=local', '-e', 'ACCOUNT_ACCESS_BROWSER=1',
  testContainer, 'php', '/var/www/html/tests/integration/AccountDeactivationHttpTest.php'], { stdio: ['pipe','pipe','pipe'] });
let output = '', errors = '', browser, bridge, closed = false, stage = 'fixture readiness';
fixture.stdout.on('data', data => { output += data; });
fixture.stderr.on('data', data => { errors += data; });
fixture.on('close', () => { closed = true; });
async function waitFor(marker) {
  for (let i=0; i<300; i++) {
    const line = output.split(/\r?\n/).find(row => row.startsWith(marker));
    if (line) return line.slice(marker.length);
    if (closed) throw new Error('Isolated fixture exited before acknowledgement');
    await new Promise(resolve => setTimeout(resolve, 100));
  }
  throw new Error('Isolated fixture acknowledgement timed out');
}
async function command(value) { fixture.stdin.write(value + '\n'); await waitFor('ACCOUNT_BROWSER_' + value); }
function check(value, label) { assert.ok(value, label); console.log('PASS ' + label); }

(async () => {
  const ready = JSON.parse(await waitFor('ACCOUNT_BROWSER_READY '));
  stage='fixture validation';
  assert.match(ready.base, /^http:\/\/127\.0\.0\.1:\d+$/);
  assert.match(ready.fixture_file, /^\/tmp\/ss-account-fixture-[a-f0-9]+\/fixture\.json$/);
  // Capture synthetic fixture data in memory; never echo the file contents.
  const data = JSON.parse(execFileSync('docker', ['exec',testContainer,'php','-r',
    'echo file_get_contents($argv[1]);', ready.fixture_file], { encoding:'utf8' }));
  stage='bridge setup';
  const forward = '$s=stream_socket_client($argv[1],$e,$m,5);if(!$s)exit(2);stream_copy_to_stream(STDIN,$s);stream_copy_to_stream($s,STDOUT);';
  bridge = http.createServer((req,res) => {
    // Only fixture paths are accepted; all external assets are refused below.
    if (!['/index.php','/who'].includes(new URL(req.url,'http://fixture').pathname)) {res.writeHead(404);res.end();return;}
    const parts=[];req.on('data',chunk=>parts.push(chunk));req.on('end',()=>{
      const body=Buffer.concat(parts);
      const headers={...req.headers,host:new URL(ready.base).host,connection:'close','content-length':String(body.length)};
      delete headers['transfer-encoding'];
      const raw=Buffer.concat([Buffer.from(`${req.method} ${req.url} HTTP/1.0\r\n`+Object.entries(headers).map(([key,value])=>`${key}: ${value}`).join('\r\n')+'\r\n\r\n'),body]);
      const proxy=spawn('docker',['exec','-i',testContainer,'php','-r',forward,new URL(ready.base).host]);
      const response=[];proxy.stdout.on('data',chunk=>response.push(chunk));proxy.stderr.resume();proxy.stdin.on('error',()=>{});proxy.stdin.end(raw);
      proxy.on('close',code=>{
        const packet=Buffer.concat(response), cut=packet.indexOf('\r\n\r\n');
        if(code!==0||cut<0){res.writeHead(502);res.end();return;}
        const lines=packet.subarray(0,cut).toString().split('\r\n');const status=Number(lines.shift().split(' ')[1]);
        const mapped={};for(const line of lines){const i=line.indexOf(':');if(i<0)continue;const key=line.slice(0,i).toLowerCase(),value=line.slice(i+1).trim();if(key==='connection'||key==='transfer-encoding')continue; if(key==='set-cookie')mapped[key]=[...(mapped[key]||[]),value];else mapped[key]=value;}
        res.writeHead(status,mapped);res.end(packet.subarray(cut+4));
      });
    });
  });
  bridge.listen(0,'127.0.0.1');await once(bridge,'listening');const base='http://127.0.0.1:'+bridge.address().port;
  stage='Chromium launch';browser=await chromium.launch({channel:'chrome',headless:true});
  const context=await browser.newContext();
  await context.setExtraHTTPHeaders({'X-Requested-With':'account-fixture'});
  await context.route('**/*',route=>new URL(route.request().url()).origin===base?route.continue():route.abort());
  const page=await context.newPage();
  stage='application login page';const landing=await page.goto(base+'/index.php?r=dangnhap&__ss_home_fresh=1',{waitUntil:'domcontentloaded'});
  console.log('Browser preflight: HTTP '+landing.status()+', title '+(await page.title())+', forms '+await page.locator('form').count());
  const fields=await page.locator('input[name="email"]').count();check(fields>0,'real application login form renders in Chromium');
  const form=page.locator('form').filter({has:page.locator('input[name="mat_khau"]')}).first();
  await form.locator('input[name="email"]').fill(data.users.customer.email);
  await form.locator('input[name="mat_khau"]').fill(data.password);
  // Submit actual form to actual password controller; don't load its storefront redirect.
  const result=await context.request.post(base+'/index.php?r=xulydangnhap',{form:{email:data.users.customer.email,mat_khau:data.password},maxRedirects:0});
  check(result.status()===302,'browser context authenticates through actual password controller');
  await page.goto(base+'/who');check((await page.locator('body').innerText()).includes('"logged_in":true'),'browser cookie authenticates on next request');
  await command('LOCK');
  const denied=await context.request.get(base+'/index.php?r=hoso',{maxRedirects:0});
  check(denied.status()===302&&denied.headers().location.includes('dangnhap'),'old browser cookie cannot access protected profile after lock');
  await page.goto(base+'/index.php?r=dangnhap&__ss_home_fresh=1',{waitUntil:'domcontentloaded'});
  const blocked=await context.request.post(base+'/index.php?r=xulydangnhap',{form:{email:data.users.customer.email,mat_khau:data.password},maxRedirects:0});
  check(blocked.status()===302&&blocked.headers().location.includes('auth=login'),'disabled account cannot create new browser session');
  await page.goto(base+'/index.php?r=dangnhap&__ss_home_fresh=1',{waitUntil:'domcontentloaded'});
  const body=await page.locator('body').innerText();check(body.includes('tạm khóa')||body.includes('ngừng hoạt động'),'real login UI displays deactivation error');
  await mkdir('output/playwright',{recursive:true});
  await page.screenshot({path:'output/playwright/account-deactivation-disabled.png',fullPage:true});
  await command('UNLOCK');await page.goto(base+'/who');check((await page.locator('body').innerText()).includes('"logged_in":false'),'unlock does not revive stale browser cookie');
  const fresh=await context.request.post(base+'/index.php?r=xulydangnhap',{form:{email:data.users.customer.email,mat_khau:data.password},maxRedirects:0});
  await page.goto(base+'/who');const identity=JSON.parse(await page.locator('body').innerText());check(fresh.status()===302&&identity.logged_in&&identity.auth_context.auth_version===2,'fresh browser login succeeds at new auth version after unlock');
  console.log('AccountDeactivationBrowser: PASS (8 checks, Chromium, PHP 8.2 isolated fixture)');
})().catch(error=>{console.error('AccountDeactivationBrowser: FAIL at '+stage+' ('+error.name+'; no credentials logged)');process.exitCode=1;}).finally(async()=>{
  if(browser)await browser.close();if(bridge)await new Promise(resolve=>bridge.close(resolve));
  if(!closed){fixture.stdin.write('STOP\n');fixture.stdin.end();await once(fixture,'close');}
  if(!output.includes('Account browser fixture cleanup: PASS')||errors){console.error('Fixture cleanup/check: FAIL');process.exitCode=1;}
});
