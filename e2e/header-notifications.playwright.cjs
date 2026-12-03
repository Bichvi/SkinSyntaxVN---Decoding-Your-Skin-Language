const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = new URL(process.env.STOREFRONT_TEST_URL || 'http://127.0.0.1:8080');
const sessionId = process.env.NOTICE_TEST_SESSION_ID;

async function run() {
  assert.ok(['localhost', '127.0.0.1'].includes(base.hostname), 'Use the local storefront');
  assert.ok(sessionId, 'Provide a synthetic customer session using NOTICE_TEST_SESSION_ID');
  const browser = await chromium.launch({ channel: 'chrome' });
  try {
    const guest = await browser.newPage({ serviceWorkers: 'block' });
    await guest.goto(new URL('/index.php?r=home', base).href);
    assert.equal(await guest.locator('[data-header-notices]').count(), 0);
    assert.equal((await guest.request.get(new URL('/index.php?r=customer_notifications', base).href)).status(), 401);
    await guest.close();

    for (const width of [1440, 360]) {
      const page = await browser.newPage({ viewport: { width, height: 800 }, serviceWorkers: 'block' });
      await page.context().addCookies([{ name: 'PHPSESSID', value: sessionId, url: base.origin }]);
      await page.addInitScript(() => sessionStorage.setItem('skinsyntaxWelcomePopupClosedV1', '1'));
      let rewardStatus = 503;
      let ready = true;
      let requests = 0;
      let readRequests = 0;
      const read = new Set();
      const notification = {
        id: 'order:1001:confirmed:paid', type: 'order', title: 'Đơn #1001 đã được duyệt',
        message: 'Đơn hàng đã được xác nhận và đang chờ lấy hàng.',
        created_at: new Date().toISOString(), timestamp: Math.floor(Date.now() / 1000), href: '/index.php?r=hoso&tab=orders#tab-orders'
      };
      await page.route('**/index.php?r=customer_notifications', (route) => {
        requests++;
        const items = ready ? [{ ...notification, read: read.has(notification.id) }] : [];
        return route.fulfill({ status: rewardStatus, json: { ok: rewardStatus === 200, csrf: 'a'.repeat(64), items, unread_count: items.filter((item) => !item.read).length, window_days: 30 } });
      });
      await page.route('**/index.php?r=customer_notifications_read', async (route) => {
        readRequests++;
        const body = route.request().postDataJSON();
        for (const id of body.ids || []) read.add(id);
        return route.fulfill({ json: { ok: true, marked: (body.ids || []).length, unread_count: 0, csrf: 'a'.repeat(64) } });
      });
      await page.route('**/index.php?r=hoso*', (route) => route.fulfill({ body: 'Orders destination' }));
      const home = new URL('/index.php?r=home', base).href;
      await page.goto(home, { waitUntil: 'domcontentloaded' });
      assert.ok(requests >= 1, 'Notification badge loads without opening the menu');
      const desktop = width >= 992;
      const trigger = desktop ? page.locator('#headerNoticeToggle') : page.locator('.header-notice-mobile summary');
      const panel = desktop ? page.locator('#headerNoticeMenu') : page.locator('.header-notice-mobile');
      const inbox = page.getByRole('dialog', { name: 'Thông báo' });
      const notice = (container) => container.getByRole('link', { name: /Đơn #1001 đã được duyệt/ });
      const open = async () => {
        if (!desktop) await page.locator('#headerAccountDropdown').click();
        await trigger.focus();
        await page.keyboard.press('Enter');
      };

      await open();
      await panel.getByText('Không tải được thông báo.').waitFor();
      rewardStatus = 200;
      await panel.getByRole('button', { name: 'Thử lại' }).click();
      await panel.getByText('Chưa đọc', { exact: true }).waitFor();
      const rect = await panel.boundingBox();
      assert.ok(rect && rect.x >= 0 && rect.x + rect.width <= width + 1, 'Menu fits viewport');
      if (process.env.NOTICE_TEST_SCREENSHOTS === '1') {
        await panel.screenshot({ path: `output/playwright/header-notifications-${width}.png` });
      }

      const beforeViewAll = requests;
      await panel.getByRole('button', { name: 'Xem tất cả' }).click();
      await notice(inbox).waitFor();
      assert.ok(requests > beforeViewAll, 'Opening all notifications loads fresh data');
      assert.equal(await page.locator('.ai-chat-widget').first().isVisible(), false);
      await inbox.getByRole('button', { name: 'Chưa đọc', exact: true }).click();
      assert.equal(await notice(inbox).isVisible(), true);
      if (process.env.NOTICE_TEST_SCREENSHOTS === '1') {
        await inbox.screenshot({ path: `output/playwright/notification-inbox-${width}.png` });
      }
      const beforeMark = readRequests;
      await inbox.getByRole('button', { name: 'Đánh dấu tất cả đã đọc' }).click();
      await inbox.getByText('Bạn không có thông báo chưa đọc.').waitFor();
      assert.equal(readRequests, beforeMark + 1, 'Read state persists through the customer API');
      assert.equal(await page.locator('[data-notice-dot]:not([hidden])').count(), 0);
      assert.equal(page.url(), home);

      await inbox.getByRole('button', { name: 'Tất cả', exact: true }).click();
      await notice(inbox).waitFor();
      assert.equal(await inbox.locator('[data-notice-unread]').isVisible(), false);
      await page.keyboard.press('Escape');
      await inbox.waitFor({ state: 'hidden' });
      assert.equal(await page.locator(desktop ? '#headerNoticeToggle:focus' : '#headerAccountDropdown:focus').count(), 1);

      await page.goto(home, { waitUntil: 'domcontentloaded' });
      await open();
      await notice(panel).waitFor();
      assert.equal(await panel.locator('[data-notice-unread]').isVisible(), false);
      await notice(panel).click();
      await page.waitForURL('**/index.php?r=hoso*');

      ready = false;
      await page.goto(home, { waitUntil: 'domcontentloaded' });
      await open();
      await panel.getByText('Bạn chưa có thông báo.', { exact: true }).waitFor();
      await page.close();
      console.log(`PASS ${width}px: keyboard, retry, fresh inbox, unread filter, instant mark-all, focus return, persistence, destination, empty state`);
    }
    console.log('PASS guest: notification control absent, customer notifications API returns 401');
  } finally {
    await browser.close();
  }
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
