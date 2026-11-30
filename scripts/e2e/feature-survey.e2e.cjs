const assert = require('node:assert/strict');
const fs = require('node:fs');
const { execFileSync } = require('node:child_process');
const { chromium } = require('playwright');

const base = new URL('http://127.0.0.1:' + (process.env.SURVEY_TEST_PORT || '8713') + '/frontend/public/index.php');
const url = (r, query = {}) => base + '?' + new URLSearchParams({ r, ...query });
const output = 'output/playwright/survey-v3';
const ajax = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' };

async function selectAnswers(dialog, notApplicable) {
  const payload = {};
  const questions = await dialog.locator('[data-survey-question]').all();
  assert.equal(questions.length, 5);
  assert.equal(await dialog.locator('input:checked').count(), 0);
  for (const question of questions) {
    assert.equal(await question.locator('input[value="4"]').count(), 1);
    const name = await question.locator('input[value="4"]').getAttribute('name');
    const value = name === `answers[${notApplicable}]` ? 'not_applicable' : '4';
    const id = await question.locator(`input[value="${value}"]`).getAttribute('id');
    await dialog.locator(`label[for="${id}"]`).click();
    payload[name] = value;
  }
  return payload;
}

async function run() {
  const browser = await chromium.launch({
    executablePath: process.env.SURVEY_CHROMIUM || undefined,
  });
  fs.mkdirSync(output, { recursive: true });
  try {
    const guest = await browser.newContext();
    assert.equal((await guest.request.get(url('admin_feature_feedback', { format: 'json' }))).status(), 403);
    await guest.close();
    for (const [role, route, width] of [['customer', 'goiy', 390], ['staff', 'staff_dashboard', 820], ['admin', 'admin_dashboard', 1440]]) {
      const context = await browser.newContext({ viewport: { width, height: 850 }, reducedMotion: 'reduce' });
      await context.route('**/*', request => new URL(request.request().url()).origin === base.origin
        ? request.continue() : request.abort());
      const login = await context.request.post(url('xulydangnhap'), {
        form: { email: role + '@skinsyntax.test', mat_khau: 'Survey-fixture-only-42' }, maxRedirects: 0,
      });
      assert.equal(login.status(), 302);
      assert.match(login.headers().location, /r=(home|staff_dashboard|admin_dashboard)$/);
      const page = await context.newPage();
      page.setDefaultTimeout(8000);
      await page.goto(url(route), { waitUntil: 'domcontentloaded' });
      const invitation = page.locator('[data-survey-invitation]:not([data-syna-survey])');
      const trigger = invitation.locator('[data-survey-open]');
      const dialog = invitation.locator('[data-survey-dialog]');
      if (role === 'customer') {
        await page.getByText('Sữa rửa mặt dịu nhẹ (fixture)', { exact: false }).first().waitFor();
        await trigger.scrollIntoViewIfNeeded();
        await dialog.waitFor();
      } else {
        await trigger.click();
      }
      assert.equal(await dialog.isVisible(), true);
      if (role === 'customer') assert.equal(await page.locator('[data-syna-survey]').isVisible(), false);
      assert.equal(await dialog.locator('input:checked').count(), 0);
      await page.keyboard.press('Escape');
      await dialog.waitFor({ state: 'hidden' });
      await trigger.click();
      await page.screenshot({ path: output + '/' + role + '.png' });
      await page.keyboard.press('Tab');
      assert.ok(await dialog.evaluate(element => element.contains(document.activeElement)));
      await dialog.locator('[data-survey-skip]').click();
      assert.equal(await dialog.isVisible(), false);
      await trigger.click();
      await dialog.locator('[data-survey-submit]').click();
      assert.equal(await dialog.locator('[data-survey-error]').isVisible(), true);
      const payload = {
        csrf: await dialog.locator('[name=csrf]').inputValue(),
        interaction_id: await dialog.locator('[name=interaction_id]').inputValue(),
      };
      const post = data => context.request.post(url('feature_feedback'), { form: data, headers: ajax });
      assert.equal((await post(payload)).status(), 422);
      Object.assign(payload, await selectAnswers(dialog, role === 'customer' ? 'REC03' : undefined));
      const first = Object.keys(payload).find(key => key.startsWith('answers'));
      assert.equal((await post({ ...payload, [first]: '6' })).status(), 422);
      assert.equal((await post({ ...payload, [first]: 'not_applicable' })).status(), 422);
      if (role === 'customer' && process.env.SURVEY_PARALLEL_SERVER === '1') {
        const secondWorker = new URL(url('feature_feedback'));
        secondWorker.port = '8714';
        const responses = await Promise.all([post(payload), context.request.post(secondWorker, { form: payload, headers: ajax })]);
        const writes = await Promise.all(responses.map(async result => {
          assert.equal(result.status(), 200);
          return (await result.json()).duplicate;
        }));
        assert.deepEqual(writes.sort(), [false, true]);
      }
      const response = page.waitForResponse(r => r.url() === url('feature_feedback') && r.request().method() === 'POST');
      await dialog.locator('[data-survey-submit]').click();
      assert.equal((await response).status(), 200);
      await dialog.locator('[data-survey-success]').waitFor();
      await dialog.locator('[data-survey-success] [data-survey-close]').click();
      assert.deepEqual(await (await post({ ...payload, role: 'admin', user_id: 'spoofed' })).json(), { ok: true, duplicate: true });
      for (const retry of await Promise.all([post(payload), post(payload), post(payload)])) {
        assert.deepEqual(await retry.json(), { ok: true, duplicate: true });
      }
      if (role !== 'admin') {
        assert.equal((await context.request.get(url('admin_feature_feedback', { format: 'json' }))).status(), 403);
        if (role === 'customer') {
          const widget = page.locator('[data-ai-chat-widget]');
          await widget.evaluate(element => element.dataset.agentV2 = '0');
          const replies = [
            [200, { ok: false, message: 'Dịch vụ tạm gián đoạn.' }, false],
            [503, { ok: true, answer: 'Không phải phản hồi thành công.' }, false],
            [200, { ok: true, answer: 'Phản hồi dự phòng.', fallback: true }, false],
            [200, { ok: true, answer: 'Thông tin cửa hàng.', intent_mode: 'STORE_SUPPORT' }, false],
            [200, { ok: true, answer: 'Xin chào!', intent_mode: 'GENERAL_CONVERSATION' }, false],
            [200, { ok: true, answer: 'Phản hồi tư vấn dùng để kiểm tra giao diện.', intent_mode: 'PERSONALIZED' }, true],
          ];
          let currentReply;
          await page.route(url('ai_chat_assistant'), request => request.fulfill({
            status: currentReply[0], json: currentReply[1],
          }));
          await widget.locator('[data-ai-chat-toggle]').click();
          for (const reply of replies) {
            currentReply = reply;
            await widget.locator('[data-ai-chat-input]').fill('Câu hỏi kiểm tra khảo sát.');
            await widget.locator('[data-ai-chat-submit]').click();
            if (reply[0] === 503) {
              await widget.getByText('AI hiện chưa phản hồi được. Vui lòng thử lại sau.', { exact: true }).waitFor();
            } else {
              await widget.getByText(reply[1].message || reply[1].answer, { exact: true }).waitFor();
            }
            assert.equal(await widget.locator('[data-syna-survey]').isVisible(), reply[2]);
          }
          await widget.locator('[data-syna-survey] [data-survey-open]').click();
          const synaDialog = widget.locator('[data-syna-survey] [data-survey-dialog]');
          await synaDialog.screenshot({ path: output + '/syna-mobile.png' });
          await selectAnswers(synaDialog, 'SYNA04');
          await synaDialog.locator('[data-survey-submit]').click();
          await synaDialog.locator('[data-survey-success]').waitFor();
          await synaDialog.locator('[data-survey-success] [data-survey-close]').click();
          await widget.locator('[data-ai-chat-reset]').press('Enter');
          assert.equal(await widget.locator('[data-syna-survey]').isVisible(), false);
          await widget.evaluate(element => element.dataset.agentV2 = '1');
          const streamReplies = [
            ['Tư vấn chưa hoàn tất.', null],
            ['Đây là thông tin hỗ trợ.', {}],
            ['Tư vấn đã hoàn tất qua luồng.', { survey_eligible: true }],
          ];
          let streamReply;
          await page.route(url('ai_chat_agent_stream'), request => request.fulfill({
            contentType: 'text/event-stream; charset=utf-8',
            body: 'event: token\ndata: ' + JSON.stringify({ text: streamReply[0] }) + '\n\n' +
              (streamReply[1] ? 'event: done\ndata: ' + JSON.stringify(streamReply[1]) + '\n\n' : ''),
          }));
          for (const reply of streamReplies) {
            streamReply = reply;
            await widget.locator('[data-ai-chat-input]').fill('Kiểm tra trạng thái luồng tư vấn.');
            await widget.locator('[data-ai-chat-submit]').click();
            await widget.getByText(reply[0], { exact: true }).waitFor();
            await page.waitForFunction(() => !document.querySelector('[data-ai-chat-submit]').disabled);
            assert.equal(await widget.locator('[data-syna-survey]').isVisible(), reply[1]?.survey_eligible === true);
          }
          const key = await invitation.getAttribute('data-survey-key');
          await page.setViewportSize({ width: 1440, height: 900 });
          await page.goto(url('hoso'), { waitUntil: 'domcontentloaded' });
          await invitation.locator('[data-survey-open]').click();
          assert.match(await dialog.innerText(), /Tôi có thể dễ dàng tìm và cập nhật thông tin tài khoản/);
          await page.screenshot({ path: output + '/account-desktop.png' });
          await selectAnswers(dialog, 'ACC03');
          await dialog.locator('[data-survey-submit]').click();
          await dialog.locator('[data-survey-success]').waitFor();
          await context.request.post(url('xulydangnhap'), {
            form: { email: 'customer2@skinsyntax.test', mat_khau: 'Survey-fixture-only-42' }, maxRedirects: 0,
          });
          const stale = await post(payload);
          assert.ok([403, 422].includes(stale.status()));
          await page.goto(url('goiy'), { waitUntil: 'domcontentloaded' });
          assert.notEqual(await invitation.getAttribute('data-survey-key'), key);
        }
      } else {
        await page.goto(url('admin_feature_feedback'), { waitUntil: 'domcontentloaded' });
        await page.getByRole('heading', { name: 'Khảo sát & đánh giá' }).waitFor();
        await page.screenshot({ path: output + '/dashboard.png', fullPage: true });
        await page.locator('#themeToggleBtn').click();
        await page.waitForFunction(() => document.documentElement.dataset.theme === 'dark');
        await page.screenshot({ path: output + '/dashboard-dark.png', fullPage: true });
        await page.locator('#themeToggleBtn').click();
        await page.setViewportSize({ width: 390, height: 850 });
        await page.waitForFunction(() => document.getElementById('adminSidebar').getBoundingClientRect().right <= 1);
        await page.screenshot({ path: output + '/dashboard-mobile.png' });
        const dimensions = await page.locator('.survey-dashboard').evaluate(element => [element.scrollWidth, element.clientWidth]);
        assert.ok(dimensions[0] <= dimensions[1] + 1, 'Survey dashboard overflows: ' + dimensions.join('/'));
        const json = await (await context.request.get(url('admin_feature_feedback', { format: 'json' }))).json();
        assert.equal(json.filters.version, 'all');
        assert.equal(json.summary.surveys, 6);
        assert.equal(json.summary.answers, 23);
        assert.equal(json.summary.not_applicable_count, 3);
        assert.equal(json.summary.average, null);
        const mongo = JSON.parse(execFileSync(process.env.SURVEY_PHP || 'php', ['scripts/e2e/survey-fixture.php', '--count'], { encoding: 'utf8' }));
        assert.equal(mongo.legacy, 1);
        for (const entry of mongo.by_question) {
          const id = entry._id;
          const row = json.summary.criteria.find(item => item.template_id === id.template && item.question_id === id.question);
          assert.ok(row);
          if (id.rating === null) {
            assert.equal(row.not_applicable_count, entry.count);
            assert.equal(row.count, 0);
            assert.equal(row.average, null);
          } else {
            assert.equal(row.distribution[id.rating], entry.count);
            assert.equal(row.median, 4);
            assert.equal(row.satisfaction_rate, 100);
          }
        }
        const recommendations = page.locator('details').filter({ hasText: 'recommendation-v3' });
        if (await recommendations.getAttribute('open') === null) await recommendations.locator('summary').click();
        const budget = page.locator('.survey-criterion').filter({ hasText: 'REC03' });
        assert.match(await budget.innerText(), /n = 0/);
        assert.match(await budget.innerText(), /Không áp dụng: 1/);
        await budget.screenshot({ path: output + '/dashboard-na-mobile.png' });
        const all = await (await context.request.get(url('admin_feature_feedback', { format: 'json', version: 'all' }))).json();
        assert.equal(all.summary.surveys, 6);
        assert.equal(all.summary.answers, 23);
        assert.equal(all.summary.legacy_surveys, 1);
        assert.equal(all.summary.criteria.find(row => row.question_id === 'LEGACY_OVERALL').median, 2);
        assert.equal(all.summary.groups.version.v1.surveys, 1);
        assert.equal(all.summary.groups.version.v2.surveys, 2);
        assert.equal(all.summary.groups.version.v3.surveys, 3);
        const filtered = await (await context.request.get(url('admin_feature_feedback', { format: 'json', role: 'nhanvien', version: '2', from: '2020-01-01' }))).json();
        assert.equal(filtered.summary.surveys, 1);
        await page.goto(url('admin_feature_feedback', { to: '2000-01-01' }), { waitUntil: 'domcontentloaded' });
        await page.getByRole('heading', { name: 'Chưa có phản hồi trong phạm vi đang lọc' }).waitFor();
        for (const scope of ['summary', 'responses']) {
          const csv = await context.request.get(url('admin_feature_feedback', { format: 'csv', scope, role: 'nhanvien' }));
          assert.equal(csv.status(), 200);
          assert.match(csv.headers()['content-type'], /text\/csv/);
          assert.equal((await csv.text()).trim().split(/\r?\n/).length, 6);
          const v3Csv = await context.request.get(url('admin_feature_feedback', { format: 'csv', scope, version: '3' }));
          assert.equal(v3Csv.status(), 200);
          const budgetCsv = (await v3Csv.text()).split(/\r?\n/).find(line => line.includes(',REC03,'));
          assert.match(budgetCsv, scope === 'summary' ? /,0,,,0,0,0,0,0,,0,1$/ : /,,.*?,0,not_applicable$/);
        }
      }
      await context.close();
      console.log(role + ' survey passed');
    }
  } finally {
    await browser.close();
  }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
